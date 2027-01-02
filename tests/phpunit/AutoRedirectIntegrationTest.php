<?php
/**
 * Integration tests for automatic redirect creation, chain updates, and _wp_old_slug pruning.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Feature_Settings;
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
		delete_option( 'pwredir_feature_auto_redirects_settings' );

		// Frontend boot registers only register_hooks() and must not create the default term.
		$previous_screen           = $GLOBALS['current_screen'] ?? null;
		$GLOBALS['current_screen'] = null;
		$frontend_feature          = new AutoRedirectFeature();
		$frontend_feature->register_hooks();
		$GLOBALS['current_screen'] = $previous_screen;
		$this->unhook_feature( $frontend_feature );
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

	public function test_admin_hooks_ensure_default_term_once_without_overwriting_saved_setting(): void {
		$term = get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY );
		if ( $term instanceof \WP_Term ) {
			wp_delete_term( $term->term_id, Redirect_Query::TAXONOMY );
		}
		delete_option( 'pwredir_feature_auto_redirects_settings' );

		$this->feature->register_admin_hooks();
		self::assertNotFalse( has_action( 'admin_init', array( $this->feature, 'maybe_ensure_default_term' ) ) );

		$this->feature->maybe_ensure_default_term();

		$created = get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY );
		self::assertInstanceOf( \WP_Term::class, $created );
		self::assertSame( $created->term_id, Feature_Settings::get_int( 'pwredir_feature_auto_redirects_settings', 'pwredir_auto_redirect_category' ) );

		// Once a user explicitly saves None (0) and removes the term, admin_init must not recreate it.
		Feature_Settings::set_value( 'pwredir_feature_auto_redirects_settings', 'pwredir_auto_redirect_category', 0 );
		wp_delete_term( $created->term_id, Redirect_Query::TAXONOMY );
		$this->feature->maybe_ensure_default_term();

		self::assertFalse( get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY ) );
		self::assertSame( 0, Feature_Settings::get_int( 'pwredir_feature_auto_redirects_settings', 'pwredir_auto_redirect_category' ) );
	}

	public function test_explicit_none_category_leaves_auto_redirect_uncategorized_without_recreating_default_term(): void {
		$this->feature->ensure_default_term();
		$default_term = get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY );
		self::assertInstanceOf( \WP_Term::class, $default_term );

		Feature_Settings::set_value( 'pwredir_feature_auto_redirects_settings', 'pwredir_auto_redirect_category', 0 );

		$first_post = self::factory()->post->create( array( 'post_name' => 'none-cat-first-old', 'post_status' => 'publish' ) );
		wp_update_post( array( 'ID' => $first_post, 'post_name' => 'none-cat-first-new' ) );

		$redirects = $this->get_auto_redirects();
		self::assertCount( 1, $redirects );
		self::assertSame( array(), wp_get_object_terms( $redirects[0]->ID, Redirect_Query::TAXONOMY, array( 'fields' => 'ids' ) ) );

		wp_delete_term( $default_term->term_id, Redirect_Query::TAXONOMY );
		self::assertFalse( get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY ) );

		$second_post = self::factory()->post->create( array( 'post_name' => 'none-cat-second-old', 'post_status' => 'publish' ) );
		wp_update_post( array( 'ID' => $second_post, 'post_name' => 'none-cat-second-new' ) );

		$redirects = $this->get_auto_redirects();
		self::assertCount( 2, $redirects );
		foreach ( $redirects as $redirect ) {
			self::assertSame( array(), wp_get_object_terms( $redirect->ID, Redirect_Query::TAXONOMY, array( 'fields' => 'ids' ) ) );
		}
		self::assertFalse( get_term_by( 'slug', 'auto-redirect', Redirect_Query::TAXONOMY ) );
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
		remove_action( 'admin_init', array( $feature, 'maybe_ensure_default_term' ) );
		remove_action( 'pre_post_update', array( $feature, 'capture_old_permalink' ), 10 );
		remove_action( 'post_updated', array( $feature, 'maybe_create_redirect' ), 10 );
		remove_action( 'wp_trash_post', array( $feature, 'prune_old_slug_for_redirect' ) );
		remove_action( 'before_delete_post', array( $feature, 'prune_old_slug_for_redirect' ) );
		remove_action( 'transition_post_status', array( $feature, 'prune_old_slug_on_review' ), 10 );
	}
}
