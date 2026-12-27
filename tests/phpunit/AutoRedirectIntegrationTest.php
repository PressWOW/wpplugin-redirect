<?php
/**
 * Integration tests for automatic redirect creation.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Feature_Settings;
use PressWOW\Redirect\Contracts\Admin_Feature_Interface;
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
		remove_action( 'init', array( $this->feature, 'ensure_post_type' ) );
		remove_action( 'pre_post_update', array( $this->feature, 'capture_old_permalink' ), 10 );
		remove_action( 'post_updated', array( $this->feature, 'maybe_create_redirect' ), 10 );
		remove_action( 'wp_trash_post', array( $this->feature, 'prune_old_slug_for_redirect' ) );
		remove_action( 'before_delete_post', array( $this->feature, 'prune_old_slug_for_redirect' ) );
		remove_action( 'transition_post_status', array( $this->feature, 'prune_old_slug_on_review' ), 10 );

		parent::tear_down();
	}

	public function test_settings_boundary_preserves_values_and_invalidates_typed_reads(): void {
		$option = 'pwredir_feature_auto_redirects_settings';
		self::assertFalse( Feature_Settings::has_value( $option, 'category' ) );
		self::assertTrue( Feature_Settings::set_value( $option, 'category', 41 ) );
		self::assertSame( 41, Feature_Settings::get_int( $option, 'category' ) );

		update_option(
			$option,
			array(
				'category'   => 43,
				'future_key' => 'keep',
			),
			false
		);
		self::assertSame( 43, Feature_Settings::get_int( $option, 'category' ) );
		Feature_Settings::set_value( $option, 'category', 47 );
		self::assertSame( 'keep', get_option( $option )['future_key'] );
		self::assertArrayNotHasKey( $option, wp_load_alloptions() );
	}

	public function test_active_feature_autoload_migration_preserves_values(): void {
		global $wpdb;
		update_option( 'pwredir_active_features', array( 'auto-redirects' ), false );
		wp_set_option_autoload( 'pwredir_active_features', false );
		$manager = new \PressWOW\Redirect\Admin\Feature_Manager();
		$manager->migrate_autoload_policy();

		self::assertSame( array( 'auto-redirects' ), get_option( 'pwredir_active_features' ) );
		self::assertSame( 'on', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'pwredir_active_features' ) ) );
	}

	public function test_slug_change_creates_auto_redirect_and_default_category(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Auto Redirect Source',
				'post_name'   => 'auto-redirect-source',
				'post_status' => 'publish',
			)
		);

		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => 'auto-redirect-target',
			)
		);

		$redirects = $this->get_auto_redirects();

		self::assertCount( 1, $redirects );

		$redirect_id = $redirects[0]->ID;
		self::assertSame( '/auto-redirect-source/', get_post_meta( $redirect_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '/auto-redirect-target/', get_post_meta( $redirect_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '301', get_post_meta( $redirect_id, Redirect_Query::META_CODE, true ) );
		self::assertSame( '1', get_post_meta( $redirect_id, Redirect_Query::META_AUTO, true ) );
		self::assertNotEmpty( wp_get_object_terms( $redirect_id, Redirect_Query::TAXONOMY, array( 'fields' => 'ids' ) ) );
	}

	public function test_parent_change_creates_auto_redirect(): void {
		$first_parent_id = self::factory()->post->create(
			array(
				'post_title'  => 'First Parent',
				'post_name'   => 'first-parent',
				'post_status' => 'publish',
				'post_type'   => 'page',
			)
		);
		$second_parent_id = self::factory()->post->create(
			array(
				'post_title'  => 'Second Parent',
				'post_name'   => 'second-parent',
				'post_status' => 'publish',
				'post_type'   => 'page',
			)
		);
		$child_id = self::factory()->post->create(
			array(
				'post_title'  => 'Child Page',
				'post_name'   => 'child-page',
				'post_parent' => $first_parent_id,
				'post_status' => 'publish',
				'post_type'   => 'page',
			)
		);

		wp_update_post(
			array(
				'ID'          => $child_id,
				'post_parent' => $second_parent_id,
			)
		);

		$redirects = $this->get_auto_redirects();

		self::assertCount( 1, $redirects );

		$redirect_id = $redirects[0]->ID;
		self::assertSame( '/first-parent/child-page/', get_post_meta( $redirect_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '/second-parent/child-page/', get_post_meta( $redirect_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '301', get_post_meta( $redirect_id, Redirect_Query::META_CODE, true ) );
		self::assertSame( '1', get_post_meta( $redirect_id, Redirect_Query::META_AUTO, true ) );
	}

	/**
	 * Get published redirects created by the Auto Redirects feature.
	 *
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

	public function test_ensure_post_type_skips_default_term_creation_on_frontend_requests(): void {
		$term = get_term_by( 'name', 'Auto Redirects', Redirect_Query::TAXONOMY );
		if ( $term instanceof \WP_Term ) {
			wp_delete_term( $term->term_id, Redirect_Query::TAXONOMY );
		}

		$previous_screen           = $GLOBALS['current_screen'] ?? null;
		$GLOBALS['current_screen'] = null;

		$this->feature->ensure_post_type();

		$GLOBALS['current_screen'] = $previous_screen;

		self::assertFalse( get_term_by( 'name', 'Auto Redirects', Redirect_Query::TAXONOMY ) );
	}

	public function test_prune_old_slug_removes_matching_wp_old_slug_on_trash_and_review(): void {
		$query   = new Redirect_Query();
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_name'   => 'new-slug',
			)
		);

		add_post_meta( $post_id, '_wp_old_slug', 'old-slug' );
		add_post_meta( $post_id, '_wp_old_slug', 'another-old-slug' );
		add_post_meta( $post_id, '_wp_old_slug', 'untouched-slug' );

		$trash_redirect_id = $query->create_redirect( '/old-slug', '/new-slug/' );
		self::assertIsInt( $trash_redirect_id );
		update_post_meta( $trash_redirect_id, Redirect_Query::META_AUTO, '1' );
		update_post_meta( $trash_redirect_id, Redirect_Query::META_SOURCE_POST_ID, $post_id );

		wp_trash_post( $trash_redirect_id );

		self::assertSame(
			array( 'another-old-slug', 'untouched-slug' ),
			get_post_meta( $post_id, '_wp_old_slug', false )
		);

		$review_redirect_id = $query->create_redirect( '/another-old-slug', '/new-slug/' );
		self::assertIsInt( $review_redirect_id );
		update_post_meta( $review_redirect_id, Redirect_Query::META_AUTO, '1' );
		update_post_meta( $review_redirect_id, Redirect_Query::META_SOURCE_POST_ID, $post_id );

		wp_update_post(
			array(
				'ID'          => $review_redirect_id,
				'post_status' => Redirect_Query::STATUS_REVIEW,
			)
		);

		self::assertSame(
			array( 'untouched-slug' ),
			get_post_meta( $post_id, '_wp_old_slug', false )
		);
	}

	public function test_resyncs_htaccess_when_updating_existing_targets_even_if_redirect_exists(): void {
		$htaccess = wp_tempnam( 'pwredir-auto-sync' );
		self::assertIsString( $htaccess );

		try {
			file_put_contents( $htaccess, "# BEGIN WordPress\n# END WordPress\n" );

			$query    = new Redirect_Query();
			$manager  = new Htaccess_Manager( $query, null, $htaccess );
			$property = new \ReflectionProperty( AutoRedirectFeature::class, 'htaccess_manager' );
			$property->setValue( $this->feature, $manager );

			$chain_id = $query->create_redirect( '/legacy-in', '/post-v1/' );
			$dup_id   = $query->create_redirect( '/post-v1/', '/existing-target/' );
			self::assertIsInt( $chain_id );
			self::assertIsInt( $dup_id );

			$post_id = self::factory()->post->create(
				array(
					'post_title'  => 'Versioned Post',
					'post_name'   => 'post-v1',
					'post_status' => 'publish',
				)
			);

			wp_update_post(
				array(
					'ID'        => $post_id,
					'post_name' => 'post-v2',
				)
			);

			self::assertSame( '/post-v2/', get_post_meta( $chain_id, Redirect_Query::META_TARGET, true ) );
			$contents = (string) file_get_contents( $htaccess );
			self::assertStringContainsString( 'RewriteRule ^legacy\-in/?$ ' . home_url( '/post-v2/' ), $contents );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
	}

	public function test_does_not_register_admin_init_default_term_hook(): void {
		self::assertNotInstanceOf( Admin_Feature_Interface::class, $this->feature );
		self::assertFalse( has_action( 'admin_init', array( $this->feature, 'ensure_default_term' ) ) );
	}
}
