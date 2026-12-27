<?php
/**
 * Integration tests for redirect CPT query behavior.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class RedirectQueryIntegrationTest extends Redirect_Test_Case {

	public function test_targets_use_the_public_origin_without_mutating_stored_rules(): void {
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

		// An arbitrary request host must not turn an external destination into a local one.
		$old_host = $_SERVER['HTTP_HOST'] ?? null;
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

	public function test_create_redirect_normalizes_and_persists_meta(): void {
		$query = new Redirect_Query();

		$post_id = $query->create_redirect( 'old-page', 'new-page' );

		self::assertIsInt( $post_id );
		self::assertSame( '/old-page', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '/new-page', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '301', get_post_meta( $post_id, Redirect_Query::META_CODE, true ) );

		$redirects = $query->get_all_redirects();
		self::assertSame(
			array(
				array(
					'id'     => $post_id,
					'source' => '/old-page',
					'target' => home_url( '/new-page' ),
					'code'   => 301,
				),
			),
			$redirects
		);
	}

	public function test_create_redirect_rejects_wordpress_core_paths(): void {
		$result = ( new Redirect_Query() )->create_redirect( '/wp-admin/options.php', '/safe-target/' );

		self::assertWPError( $result );
		self::assertSame( 'pwredir_blocked_source', $result->get_error_code() );
	}

	public function test_create_redirect_rejects_absolute_url_sources_case_insensitively(): void {
		$query = new Redirect_Query();

		foreach ( array( 'https://example.com/source', 'HTTP://EXAMPLE.COM/source' ) as $source ) {
			$result = $query->create_redirect( $source, '/safe-target/' );

			self::assertWPError( $result );
			self::assertSame( 'pwredir_invalid_source', $result->get_error_code() );
		}
	}

	public function test_get_all_redirects_orders_exact_then_specific_wildcards_then_post_id(): void {
		$query = new Redirect_Query();

		$broad_id       = $query->create_redirect( '/xyz/*', '/broad/' );
		$first_tie_id  = $query->create_redirect( '/alpha/*', '/first-tie/' );
		$exact_id      = $query->create_redirect( '/xyz/item', '/exact/' );
		$narrow_id     = $query->create_redirect( '/xyz/special/*', '/narrow/' );
		$second_tie_id = $query->create_redirect( '/bravo/*', '/second-tie/' );

		self::assertIsInt( $broad_id );
		self::assertIsInt( $first_tie_id );
		self::assertIsInt( $exact_id );
		self::assertIsInt( $narrow_id );
		self::assertIsInt( $second_tie_id );

		self::assertSame(
			array( $exact_id, $narrow_id, $first_tie_id, $second_tie_id, $broad_id ),
			array_column( $query->get_all_redirects(), 'id' )
		);
	}

	public function test_find_published_by_source_matches_trailing_slash_variants(): void {
		$query   = new Redirect_Query();
		$post_id = $query->create_redirect( '/source-path/', '/target-path/' );

		self::assertIsInt( $post_id );
		self::assertSame( array( $post_id ), $query->find_published_by_source( '/source-path' ) );
		self::assertSame( array( $post_id ), $query->find_published_by_source( '/source-path/' ) );
	}

	public function test_update_targets_repoints_existing_redirect_chains_to_new_path(): void {
		$query   = new Redirect_Query();
		$post_id = $query->create_redirect( '/first-path/', '/middle-path/' );

		self::assertIsInt( $post_id );

		$updated = $query->update_targets( home_url( '/middle-path/' ), '/final-path/' );

		self::assertSame( 1, $updated );
		self::assertSame( '/final-path/', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
	}

	public function test_get_all_redirects_and_update_targets_handle_more_than_one_batch(): void {
		$query        = new Redirect_Query();
		$created_ids  = array();

		for ( $i = 1; $i <= 105; ++$i ) {
			$post_id = $query->create_redirect( '/batch-source-' . $i . '/', '/batch-old/' );
			self::assertIsInt( $post_id );
			$created_ids[] = $post_id;
		}

		$all_redirects = $query->get_all_redirects();
		self::assertCount( 105, $all_redirects );

		$updated = $query->update_targets( home_url( '/batch-old/' ), '/batch-new/' );
		self::assertSame( 105, $updated );

		foreach ( $created_ids as $post_id ) {
			self::assertSame( '/batch-new/', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
		}
	}

	public function test_match_path_short_circuits_root_without_database_queries(): void {
		global $wpdb;

		$query = new Redirect_Query();
		self::assertIsInt( $query->create_redirect( '/about', '/new-about/' ) );
		Redirect_Query::invalidate_cache();

		$before = $wpdb->num_queries;
		self::assertNull( $query->match_path( '/' ) );
		self::assertNull( $query->match_path( '' ) );
		self::assertSame( array(), $query->find_published_by_source( '/' ) );
		self::assertFalse( $query->redirect_exists( '/' ) );
		$after = $wpdb->num_queries;

		self::assertSame( 0, $after - $before );
	}

	public function test_cached_index_serves_sorted_matches_with_zero_post_queries_and_invalidates_on_mutations(): void {
		global $wpdb;

		$query    = new Redirect_Query();
		$exact_id = $query->create_redirect( '/exact', '/e/' );
		$wild_id  = $query->create_redirect( '/broad/*', '/b/' );

		self::assertIsInt( $exact_id );
		self::assertIsInt( $wild_id );

		// Warm cache once.
		$warmed = $query->match_path( '/exact' );
		self::assertSame( $exact_id, $warmed['id'] ?? null );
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
			self::assertSame( $exact_id, $query->match_path( '/EXACT/' )['id'] ?? null );
			self::assertSame( $wild_id, $query->match_path( '/broad/sub' )['id'] ?? null );
			self::assertTrue( $query->redirect_exists( '/Exact/' ) );
			self::assertCount( 2, $query->get_all_redirects() );
		} finally {
			remove_filter( 'query', $counter );
		}

		self::assertSame( 0, $post_queries );

		// Meta updates invalidate cached index.
		update_post_meta( $exact_id, Redirect_Query::META_SOURCE, '/updated-exact' );
		self::assertFalse( get_transient( Redirect_Query::CACHE_TRANSIENT ) );
		self::assertNull( $query->match_path( '/exact' ) );
		self::assertSame( $exact_id, $query->match_path( '/updated-exact' )['id'] ?? null );

		update_post_meta( $exact_id, Redirect_Query::META_TARGET, '/updated-target/' );
		self::assertSame( home_url( '/updated-target/' ), $query->match_path( '/updated-exact' )['target'] ?? null );

		update_post_meta( $exact_id, Redirect_Query::META_CODE, 302 );
		self::assertSame( 302, $query->match_path( '/updated-exact' )['code'] ?? null );

		// Trash and untrash invalidate cached index.
		wp_trash_post( $exact_id );
		self::assertNull( $query->match_path( '/updated-exact' ) );

		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		try {
			wp_untrash_post( $exact_id );
		} finally {
			remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
		}
		self::assertSame( $exact_id, $query->match_path( '/updated-exact' )['id'] ?? null );

		// Option home update invalidates cached index and updates normalized targets.
		remove_filter( 'option_home', '_config_wp_home' );
		update_option( 'home', 'https://changed.example.com' );
		self::assertSame( 'https://changed.example.com/updated-target/', $query->match_path( '/updated-exact' )['target'] ?? null );

		// Delete invalidates cached index.
		wp_delete_post( $exact_id, true );
		self::assertNull( $query->match_path( '/updated-exact' ) );
	}

	public function test_slash_and_case_normalization_across_query_methods(): void {
		$query        = new Redirect_Query();
		$local_id     = $query->create_redirect( '/Mixed-Case/', '/Dest-Path/' );
		$external_id  = $query->create_redirect( '/external-keep', 'https://external.test/dest-path/' );

		self::assertIsInt( $local_id );
		self::assertIsInt( $external_id );

		self::assertTrue( $query->redirect_exists( '/mixed-case' ) );
		self::assertTrue( $query->redirect_exists( 'MIXED-CASE/' ) );
		self::assertSame( $local_id, $query->match_path( '/MIXED-CASE' )['id'] ?? null );
		self::assertSame( array( $local_id ), $query->find_published_by_source( '/mixed-case' ) );

		$updated = $query->update_targets( home_url( '/dest-path' ), '/final-path/' );
		self::assertSame( 1, $updated );
		self::assertSame( '/final-path/', get_post_meta( $local_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( 'https://external.test/dest-path/', get_post_meta( $external_id, Redirect_Query::META_TARGET, true ) );
	}
}
