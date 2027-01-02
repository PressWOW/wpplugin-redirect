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
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Services\Redirect_Runtime;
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

	public function test_deactivating_404_log_feature_unschedules_cleanup_cron(): void {
		update_option( 'pwredir_active_features', array( '404-log' ), true );
		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwredir_404_cleanup' );
		self::assertNotFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );

		( new Feature_Manager() )->deactivate( '404-log' );

		self::assertFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );
	}

	public function test_redirect_feature_toggles_sync_and_clear_htaccess(): void {
		$htaccess = wp_tempnam( 'pwredir-toggle-sync' );
		self::assertIsString( $htaccess );

		$query   = new Redirect_Query();
		$manager = new Htaccess_Manager( $query, null, $htaccess );
		$runtime = new Redirect_Runtime( $query, $manager );

		try {
			file_put_contents( $htaccess, "# BEGIN WordPress\n# END WordPress\n" );
			self::assertIsInt( $query->create_redirect( '/toggle-rule', '/target/', 301 ) );

			// Activating auto-redirects alone syncs published redirects.
			$runtime->sync_htaccess_on_feature_toggle( array(), array( 'auto-redirects' ) );
			self::assertStringContainsString( 'RewriteRule ^toggle\-rule/?$', (string) file_get_contents( $htaccess ) );

			// Adding manual-redirects keeps rules active.
			$runtime->sync_htaccess_on_feature_toggle( array( 'auto-redirects' ), array( 'auto-redirects', 'manual-redirects' ) );
			self::assertStringContainsString( 'RewriteRule ^toggle\-rule/?$', (string) file_get_contents( $htaccess ) );

			// Deactivating auto-redirects while manual-redirects stays active keeps rules.
			$runtime->sync_htaccess_on_feature_toggle( array( 'auto-redirects', 'manual-redirects' ), array( 'manual-redirects' ) );
			self::assertStringContainsString( 'RewriteRule ^toggle\-rule/?$', (string) file_get_contents( $htaccess ) );

			// Deactivating the last redirect feature (manual-redirects) clears rules.
			$runtime->sync_htaccess_on_feature_toggle( array( 'manual-redirects' ), array() );
			self::assertStringNotContainsString( 'RewriteRule ^toggle\-rule/?$', (string) file_get_contents( $htaccess ) );

			// Re-activating manual-redirects syncs rules, then deactivating auto-redirects alone clears them.
			$runtime->sync_htaccess_on_feature_toggle( array(), array( 'manual-redirects' ) );
			self::assertStringContainsString( 'RewriteRule ^toggle\-rule/?$', (string) file_get_contents( $htaccess ) );

			$runtime->sync_htaccess_on_feature_toggle( array( 'auto-redirects' ), array( '404-log' ) );
			self::assertStringNotContainsString( 'RewriteRule ^toggle\-rule/?$', (string) file_get_contents( $htaccess ) );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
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
