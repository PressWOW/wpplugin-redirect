<?php
/**
 * Integration tests for plugin lifecycle, lazy REST wiring, and feature-list security.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Feature_List_Page;
use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Plugin;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;
use WP_REST_Server;

final class PluginCompositionIntegrationTest extends Redirect_Test_Case {

	public function test_init_is_idempotent_skips_textdomain_and_registers_rest_route_lazily(): void {
		$original_rest_server = $GLOBALS['wp_rest_server'] ?? null;
		$loaded_domains       = array();
		$tracker              = static function ( string $domain ) use ( &$loaded_domains ): void {
			$loaded_domains[] = $domain;
		};

		add_action( 'load_textdomain', $tracker );

		try {
			$plugin = Plugin::instance();
			$plugin->init();
			$plugin->init();

			self::assertNotContains( 'presswow-redirect', $loaded_domains );

			$GLOBALS['wp_rest_server'] = new WP_REST_Server();
			$plugin->register_rest_hooks();
			$plugin->register_rest_hooks();

			do_action( 'rest_api_init' );
			self::assertArrayHasKey( '/pwredir/v1/post-search', rest_get_server()->get_routes() );
		} finally {
			remove_action( 'load_textdomain', $tracker );
			$GLOBALS['wp_rest_server'] = $original_rest_server;
		}
	}

	public function test_deactivate_unschedules_404_cleanup_cron(): void {
		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwredir_404_cleanup' );
		self::assertNotFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );

		pwredir_deactivate();

		self::assertFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );
	}

	public function test_feature_list_actions_enforce_capability_before_nonce_and_guard_superglobals(): void {
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin_id      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$original_get  = $_GET;
		$original_post = $_POST;

		try {
			update_option( 'pwredir_active_features', array( '404-log' ), true );
			$manager = new Feature_Manager();
			$page    = new Feature_List_Page( $manager );

			// Subscriber blocked even with valid nonce and never dies on invalid nonce.
			wp_set_current_user( $subscriber_id );
			$_GET = array( 'pwredir_action' => 'deactivate', 'pwredir_feature' => '404-log', '_wpnonce' => wp_create_nonce( 'pwredir_deactivate_404-log' ) );
			$page->handle_actions();
			self::assertTrue( $manager->is_active( '404-log' ) );

			$_GET  = array();
			$_POST = array( 'pwredir_save_settings' => '1', 'pwredir_feature' => '404-log', '_wpnonce' => 'bad-nonce', 'settings' => array( 'pwredir_404_log_retention_days' => '7' ) );
			$page->handle_actions();
			self::assertFalse( get_option( 'pwredir_feature_404_log_settings' ) );

			// Non-string superglobal arrays for admin users return cleanly without error.
			wp_set_current_user( $admin_id );
			$_POST = array();
			$_GET  = array( 'pwredir_action' => array( 'deactivate' ), 'pwredir_feature' => array( '404-log' ), '_wpnonce' => array( 'bad' ) );
			$page->handle_actions();

			$_GET  = array();
			$_POST = array( 'pwredir_save_settings' => '1', 'pwredir_feature' => array( '404-log' ) );
			$page->handle_actions();
			self::assertTrue( $manager->is_active( '404-log' ) );
		} finally {
			$_GET  = $original_get;
			$_POST = $original_post;
			wp_set_current_user( 0 );
		}
	}
}
