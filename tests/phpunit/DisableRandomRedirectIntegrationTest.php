<?php
/**
 * Integration tests for the Disable Random Redirect feature.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Features\DisableRandomRedirect\Feature;
use PressWOW\Redirect\Plugin;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class DisableRandomRedirectIntegrationTest extends Redirect_Test_Case {

	public function set_up(): void {
		parent::set_up();
		Feature::remove_filter();
	}

	public function tear_down(): void {
		Feature::remove_filter();
		remove_all_filters( 'wp_enable_random_content_redirect' );
		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );

		parent::tear_down();
	}

	public function test_register_hooks_disables_wp_random_content_redirect_at_priority_999(): void {
		$feature = new Feature();
		$feature->register_hooks();

		self::assertSame(
			Feature::FILTER_PRIORITY,
			has_filter( 'wp_enable_random_content_redirect', '__return_false' )
		);
		self::assertFalse( apply_filters( 'wp_enable_random_content_redirect', true ) );

		if ( function_exists( 'wp_is_random_content_redirect_enabled' ) ) {
			self::assertFalse( wp_is_random_content_redirect_enabled() );
		}
	}

	public function test_toggling_feature_syncs_filter_and_flushes_rewrite_rules(): void {
		$plugin = Plugin::instance();

		delete_option( 'rewrite_rules' );
		$plugin->maybe_flush_rewrites_on_random_redirect_toggle( array(), array( Feature::SLUG ) );

		self::assertSame(
			Feature::FILTER_PRIORITY,
			has_filter( 'wp_enable_random_content_redirect', '__return_false' )
		);
		self::assertIsArray( get_option( 'rewrite_rules' ) );

		delete_option( 'rewrite_rules' );
		$plugin->maybe_flush_rewrites_on_random_redirect_toggle( array( Feature::SLUG ), array() );

		self::assertFalse( has_filter( 'wp_enable_random_content_redirect', '__return_false' ) );
		self::assertIsArray( get_option( 'rewrite_rules' ) );
	}

	public function test_feature_manager_toggle_and_plugin_lifecycle_sync_filter_state(): void {
		$manager = new Feature_Manager();
		$manager->activate( Feature::SLUG );

		self::assertTrue( $manager->is_active( Feature::SLUG ) );

		pwredir_activate();
		self::assertSame(
			Feature::FILTER_PRIORITY,
			has_filter( 'wp_enable_random_content_redirect', '__return_false' )
		);

		pwredir_deactivate();
		self::assertFalse( has_filter( 'wp_enable_random_content_redirect', '__return_false' ) );

		$manager->deactivate( Feature::SLUG );
		self::assertFalse( $manager->is_active( Feature::SLUG ) );
	}
}
