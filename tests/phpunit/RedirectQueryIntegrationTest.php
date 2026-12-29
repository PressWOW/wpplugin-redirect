<?php
/**
 * Integration tests for redirect CPT query, caching, ordering, and target normalization.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class RedirectQueryIntegrationTest extends Redirect_Test_Case {

	public function test_targets_use_public_origin_ignoring_request_host_without_mutating_meta(): void {
		remove_filter( 'option_home', '_config_wp_home' );
		remove_filter( 'option_siteurl', '_config_wp_siteurl' );
		update_option( 'home', 'https://www.example.com:8443/blog' );
		update_option( 'siteurl', 'http://wordpress.example.com/wp' );

		$query = new Redirect_Query();
		$local = $query->create_redirect( '/old-local', 'http://example.com/new/?x=1#part' );
		$admin = $query->create_redirect( '/old-admin', 'http://wordpress.example.com/wp/login.php' );
		$other = $query->create_redirect( '/old-other', 'https://external.test/new/' );
		self::assertIsInt( $local );
		self::assertIsInt( $admin );
		self::assertIsInt( $other );

		$old_host             = $_SERVER['HTTP_HOST'] ?? null;
		$_SERVER['HTTP_HOST'] = 'external.test';
		try {
			self::assertSame(
				array(
					'https://www.example.com:8443/new/?x=1#part',
					'https://www.example.com:8443/wp/login.php',
					'https://external.test/new/',
				),
				array_column( $query->get_all_redirects(), 'target' )
			);
		} finally {
			if ( null === $old_host ) {
				unset( $_SERVER['HTTP_HOST'] );
			} else {
				$_SERVER['HTTP_HOST'] = $old_host;
			}
		}

		self::assertSame( 'http://example.com/new/?x=1#part', get_post_meta( $local, Redirect_Query::META_TARGET, true ) );
	}

	public function test_create_redirect_normalizes_validates_and_sorts_deterministically(): void {
		$query = new Redirect_Query();

		$blocked = $query->create_redirect( '/wp-admin/options.php', '/safe-target/' );
		self::assertWPError( $blocked );
		self::assertSame( 'pwredir_blocked_source', $blocked->get_error_code() );

		foreach ( array( 'https://example.com/source', 'HTTP://EXAMPLE.COM/source' ) as $abs ) {
			$invalid = $query->create_redirect( $abs, '/safe-target/' );
			self::assertWPError( $invalid );
			self::assertSame( 'pwredir_invalid_source', $invalid->get_error_code() );
		}

		$broad_id      = $query->create_redirect( 'xyz/*', 'broad' );
		$first_tie_id  = $query->create_redirect( '/alpha/*', '/first-tie/' );
		$exact_id      = $query->create_redirect( '/xyz/item', '/exact/' );
		$narrow_id     = $query->create_redirect( '/xyz/special/*', '/narrow/' );
		$second_tie_id = $query->create_redirect( '/bravo/*', '/second-tie/' );

		self::assertSame( '/xyz/*', get_post_meta( (int) $broad_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '/broad', get_post_meta( (int) $broad_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '301', get_post_meta( (int) $broad_id, Redirect_Query::META_CODE, true ) );
		self::assertSame(
			array( $exact_id, $narrow_id, $first_tie_id, $second_tie_id, $broad_id ),
			array_column( $query->get_all_redirects(), 'id' )
		);
	}

	public function test_handles_pagination_beyond_one_batch_and_updates_chain_targets(): void {
		$query       = new Redirect_Query();
		$created_ids = array();

		for ( $i = 1; $i <= 101; ++$i ) {
			$post_id = $query->create_redirect( '/batch-source-' . $i . '/', '/batch-old/' );
			self::assertIsInt( $post_id );
			$created_ids[] = $post_id;
		}
		$external_id = $query->create_redirect( '/external-keep', 'https://external.test/batch-old/' );

		self::assertCount( 102, $query->get_all_redirects() );
		self::assertSame( 101, $query->update_targets( home_url( '/batch-old' ), '/batch-new/' ) );
		self::assertSame( '/batch-new/', get_post_meta( $created_ids[0], Redirect_Query::META_TARGET, true ) );
		self::assertSame( '/batch-new/', get_post_meta( $created_ids[100], Redirect_Query::META_TARGET, true ) );
		self::assertSame( 'https://external.test/batch-old/', get_post_meta( (int) $external_id, Redirect_Query::META_TARGET, true ) );
	}

	public function test_root_short_circuits_and_cached_index_invalidates_on_all_mutations(): void {
		global $wpdb;

		$query    = new Redirect_Query();
		$exact_id = $query->create_redirect( '/Mixed-Case/', '/e/' );
		$wild_id  = $query->create_redirect( '/broad/*', '/b/' );
		self::assertIsInt( $exact_id );
		self::assertIsInt( $wild_id );

		Redirect_Query::invalidate_cache();
		$before = $wpdb->num_queries;
		self::assertNull( $query->match_path( '/' ) );
		self::assertNull( $query->match_path( '' ) );
		self::assertSame( array(), $query->find_published_by_source( '/' ) );
		self::assertFalse( $query->redirect_exists( '/' ) );
		self::assertSame( 0, $wpdb->num_queries - $before );

		// Warm cache, then verify 0 post-table queries across all read helpers.
		self::assertSame( $exact_id, $query->match_path( '/mixed-case' )['id'] ?? null );
		self::assertIsArray( get_transient( Redirect_Query::CACHE_TRANSIENT ) );

		$post_queries = 0;
		$counter      = static function ( string $sql ) use ( &$post_queries, $wpdb ): string {
			if ( str_contains( $sql, "FROM {$wpdb->posts}" ) ) {
				++$post_queries;
			}
			return $sql;
		};
		add_filter( 'query', $counter );
		try {
			self::assertSame( $exact_id, $query->match_path( '/MIXED-CASE/' )['id'] ?? null );
			self::assertSame( $wild_id, $query->match_path( '/broad/sub' )['id'] ?? null );
			self::assertTrue( $query->redirect_exists( 'MIXED-CASE/' ) );
			self::assertSame( array( $exact_id ), $query->find_published_by_source( '/mixed-case' ) );
			self::assertCount( 2, $query->get_all_redirects() );
		} finally {
			remove_filter( 'query', $counter );
		}
		self::assertSame( 0, $post_queries );

		// Meta, trash/untrash, home option, and delete all invalidate cache.
		update_post_meta( $exact_id, Redirect_Query::META_SOURCE, '/updated-exact' );
		self::assertFalse( get_transient( Redirect_Query::CACHE_TRANSIENT ) );
		self::assertNull( $query->match_path( '/mixed-case' ) );
		self::assertSame( $exact_id, $query->match_path( '/updated-exact' )['id'] ?? null );

		update_post_meta( $exact_id, Redirect_Query::META_TARGET, '/updated-target/' );
		update_post_meta( $exact_id, Redirect_Query::META_CODE, 302 );
		$updated = $query->match_path( '/updated-exact' );
		self::assertSame( home_url( '/updated-target/' ), $updated['target'] ?? null );
		self::assertSame( 302, $updated['code'] ?? null );

		wp_trash_post( $exact_id );
		self::assertNull( $query->match_path( '/updated-exact' ) );

		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		try {
			wp_untrash_post( $exact_id );
		} finally {
			remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
		}
		self::assertSame( $exact_id, $query->match_path( '/updated-exact' )['id'] ?? null );

		remove_filter( 'option_home', '_config_wp_home' );
		update_option( 'home', 'https://changed.example.com' );
		self::assertSame( 'https://changed.example.com/updated-target/', $query->match_path( '/updated-exact' )['target'] ?? null );

		wp_delete_post( $exact_id, true );
		self::assertNull( $query->match_path( '/updated-exact' ) );
	}
}
