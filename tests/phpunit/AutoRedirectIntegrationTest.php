<?php
/**
 * Integration tests for automatic redirect creation, chain updates, and _wp_old_slug pruning.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Features\AutoRedirects\Feature as AutoRedirectFeature;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class AutoRedirectIntegrationTest extends Redirect_Test_Case {
	private AutoRedirectFeature $feature;

	public function set_up(): void {
		parent::set_up();

		$this->feature = new AutoRedirectFeature();
		$this->feature->register_hooks();
		$this->feature->ensure_post_type();
	}

	public function tear_down(): void {
		$this->unhook_feature( $this->feature );

		parent::tear_down();
	}

	public function test_slug_change_creates_auto_redirect_for_published_posts_and_skips_drafts_non_viewables_and_same_permalink(): void {
		$draft_id = self::factory()->post->create( array( 'post_name' => 'draft-source', 'post_status' => 'draft' ) );
		wp_update_post( array( 'ID' => $draft_id, 'post_name' => 'draft-target' ) );

		register_post_type( 'pwredir_hidden_auto', array( 'public' => false, 'publicly_queryable' => false ) );
		try {
			$hidden_id = self::factory()->post->create( array( 'post_type' => 'pwredir_hidden_auto', 'post_name' => 'hid-a', 'post_status' => 'publish' ) );
			wp_update_post( array( 'ID' => $hidden_id, 'post_name' => 'hid-b' ) );
		} finally {
			unregister_post_type( 'pwredir_hidden_auto' );
		}

		$post_id = self::factory()->post->create( array( 'post_name' => 'auto-redirect-source', 'post_status' => 'publish' ) );
		wp_update_post( array( 'ID' => $post_id, 'post_title' => 'Title Only Edit' ) );
		self::assertSame( array(), $this->get_auto_redirects() );

		wp_update_post( array( 'ID' => $post_id, 'post_name' => 'auto-redirect-target' ) );

		$redirects = $this->get_auto_redirects();
		self::assertCount( 1, $redirects );

		$redirect_id = $redirects[0]->ID;
		self::assertSame( '/auto-redirect-source/', get_post_meta( $redirect_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '/auto-redirect-target/', get_post_meta( $redirect_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '301', get_post_meta( $redirect_id, Redirect_Query::META_CODE, true ) );
		self::assertSame( '1', get_post_meta( $redirect_id, Redirect_Query::META_AUTO, true ) );
		self::assertSame( (string) $post_id, (string) get_post_meta( $redirect_id, Redirect_Query::META_SOURCE_POST_ID, true ) );
		self::assertNotEmpty( wp_get_object_terms( $redirect_id, Redirect_Query::TAXONOMY, array( 'fields' => 'ids' ) ) );
	}

	public function test_parent_page_change_creates_auto_redirect_and_frontend_skips_default_term(): void {
		$term = get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY );
		if ( $term instanceof \WP_Term ) {
			wp_delete_term( $term->term_id, Redirect_Query::TAXONOMY );
		}
		$previous_screen           = $GLOBALS['current_screen'] ?? null;
		$GLOBALS['current_screen'] = null;
		$this->feature->ensure_post_type();
		$GLOBALS['current_screen'] = $previous_screen;
		self::assertFalse( get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY ) );

		$first_parent  = self::factory()->post->create( array( 'post_name' => 'first-parent', 'post_status' => 'publish', 'post_type' => 'page' ) );
		$second_parent = self::factory()->post->create( array( 'post_name' => 'second-parent', 'post_status' => 'publish', 'post_type' => 'page' ) );
		$child_id      = self::factory()->post->create(
			array( 'post_name' => 'child-page', 'post_parent' => $first_parent, 'post_status' => 'publish', 'post_type' => 'page' )
		);

		wp_update_post( array( 'ID' => $child_id, 'post_parent' => $second_parent ) );

		$redirects = $this->get_auto_redirects();
		self::assertCount( 1, $redirects );
		self::assertSame( '/first-parent/child-page/', get_post_meta( $redirects[0]->ID, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '/second-parent/child-page/', get_post_meta( $redirects[0]->ID, Redirect_Query::META_TARGET, true ) );
	}

	public function test_prunes_matching_wp_old_slug_on_trash_review_and_force_delete(): void {
		$query   = new Redirect_Query();
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish', 'post_name' => 'new-slug' ) );

		foreach ( array( 'old-slug', 'review-old-slug', 'deleted-old-slug', 'untouched-slug' ) as $slug ) {
			add_post_meta( $post_id, '_wp_old_slug', $slug );
		}

		$trash_id = $query->create_redirect( '/old-slug', '/new-slug/', 301, true, 0, $post_id );
		wp_trash_post( (int) $trash_id );

		$review_id = $query->create_redirect( '/review-old-slug', '/new-slug/', 301, true, 0, $post_id );
		wp_update_post( array( 'ID' => (int) $review_id, 'post_status' => Redirect_Query::STATUS_REVIEW ) );

		$delete_id = $query->create_redirect( '/deleted-old-slug', '/new-slug/', 301, true, 0, $post_id );
		wp_delete_post( (int) $delete_id, true );

		self::assertSame( array( 'untouched-slug' ), get_post_meta( $post_id, '_wp_old_slug', false ) );
	}

	public function test_resyncs_htaccess_when_updating_chain_targets_even_if_redirect_exists(): void {
		$htaccess = wp_tempnam( 'pwredir-auto-sync' );
		self::assertIsString( $htaccess );

		$this->unhook_feature( $this->feature );
		$query         = new Redirect_Query();
		$this->feature = new AutoRedirectFeature( $query, new Htaccess_Manager( $query, null, $htaccess ) );
		$this->feature->register_hooks();

		try {
			file_put_contents( $htaccess, "# BEGIN WordPress\n# END WordPress\n" );

			$chain_id = $query->create_redirect( '/legacy-in', '/post-v1/' );
			self::assertIsInt( $chain_id );
			self::assertIsInt( $query->create_redirect( '/post-v1/', '/existing-target/' ) );

			$post_id = self::factory()->post->create( array( 'post_name' => 'post-v1', 'post_status' => 'publish' ) );
			wp_update_post( array( 'ID' => $post_id, 'post_name' => 'post-v2' ) );

			self::assertSame( '/post-v2/', get_post_meta( $chain_id, Redirect_Query::META_TARGET, true ) );
			self::assertStringContainsString( 'RewriteRule ^legacy\-in/?$ ' . home_url( '/post-v2/' ), (string) file_get_contents( $htaccess ) );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
	}

	/**
	 * @return array<int, \WP_Post>
	 */
	private function get_auto_redirects(): array {
		return get_posts(
			array(
				'post_type'      => Redirect_Query::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'meta_key'       => Redirect_Query::META_AUTO,
				'meta_value'     => '1',
			)
		);
	}

	private function unhook_feature( AutoRedirectFeature $feature ): void {
		remove_action( 'init', array( $feature, 'ensure_post_type' ) );
		remove_action( 'pre_post_update', array( $feature, 'capture_old_permalink' ), 10 );
		remove_action( 'post_updated', array( $feature, 'maybe_create_redirect' ), 10 );
		remove_action( 'wp_trash_post', array( $feature, 'prune_old_slug_for_redirect' ) );
		remove_action( 'before_delete_post', array( $feature, 'prune_old_slug_for_redirect' ) );
		remove_action( 'transition_post_status', array( $feature, 'prune_old_slug_on_review' ), 10 );
	}
}
