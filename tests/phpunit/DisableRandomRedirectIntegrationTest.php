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
		Plugin::instance()->init();
	}

	public function tear_down(): void {
		Feature::remove_filter();
		remove_all_filters( 'wp_enable_random_content_redirect' );
		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );

		parent::tear_down();
	}

	public function test_option_toggles_and_plugin_lifecycle_sync_random_redirect_filter_and_rewrites(): void {
		$feature = new Feature();
		$feature->register_hooks();
		self::assertFalse( wp_is_random_content_redirect_enabled() );

		Feature::remove_filter();

		// Real option update hooks must toggle filter and flush rewrite rules automatically.
		delete_option( 'rewrite_rules' );
		update_option( 'pwredir_active_features', array( Feature::SLUG ), true );
		self::assertFalse( wp_is_random_content_redirect_enabled() );
		self::assertIsArray( get_option( 'rewrite_rules' ) );

		delete_option( 'rewrite_rules' );
		update_option( 'pwredir_active_features', array(), true );
		self::assertTrue( wp_is_random_content_redirect_enabled() );
		self::assertIsArray( get_option( 'rewrite_rules' ) );

		$manager = new Feature_Manager();
		$manager->activate( Feature::SLUG );
		pwredir_activate();
		self::assertFalse( wp_is_random_content_redirect_enabled() );

		pwredir_deactivate();
		self::assertTrue( wp_is_random_content_redirect_enabled() );
	}
}
