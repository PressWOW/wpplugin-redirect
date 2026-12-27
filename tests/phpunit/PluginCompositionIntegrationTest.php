<?php
/**
 * Integration tests for request-audience composition in Plugin.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Abilities\Abilities_Registrar;
use PressWOW\Redirect\Admin\Feature_List_Page;
use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Features\Feature_Loader;
use PressWOW\Redirect\Plugin;
use PressWOW\Redirect\REST\Post_Search_Controller;
use PressWOW\Redirect\Services\Conflict_Monitor;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;
use WP_REST_Server;

final class PluginCompositionIntegrationTest extends Redirect_Test_Case {

	public function test_frontend_boot_defers_admin_and_rest_services_until_rest_api_init(): void {
		$original_screen      = $GLOBALS['current_screen'] ?? null;
		$original_rest_server = $GLOBALS['wp_rest_server'] ?? null;
		$original_filters     = $this->snapshot_hooks();
		$instance_property    = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance    = $instance_property->getValue();

		try {
			$GLOBALS['current_screen'] = null;
			unset( $GLOBALS['wp_filter']['rest_api_init'] );
			$instance_property->setValue( null, null );

			$plugin = Plugin::instance();
			$plugin->init();

			self::assertInstanceOf( Feature_Manager::class, $plugin->get_service( 'feature_manager' ) );
			self::assertInstanceOf( Redirect_Query::class, $plugin->get_service( 'redirect_query' ) );
			self::assertInstanceOf( Conflict_Monitor::class, $plugin->get_service( 'conflict_monitor' ) );
			self::assertInstanceOf( Feature_Loader::class, $plugin->get_service( 'feature_loader' ) );
			self::assertInstanceOf( Abilities_Registrar::class, $plugin->get_service( 'abilities' ) );
			self::assertNull( $plugin->get_service( 'feature_list_page' ) );
			self::assertNull( $plugin->get_service( 'post_search_controller' ) );
			self::assertSame( 5, has_action( 'rest_api_init', array( $plugin, 'register_rest_hooks' ) ) );

			$GLOBALS['wp_rest_server'] = new WP_REST_Server();
			do_action( 'rest_api_init' );

			self::assertInstanceOf( Post_Search_Controller::class, $plugin->get_service( 'post_search_controller' ) );
			self::assertArrayHasKey( '/pwredir/v1/post-search', rest_get_server()->get_routes() );
		} finally {
			$instance_property->setValue( null, $original_instance );
			$GLOBALS['current_screen'] = $original_screen;
			$GLOBALS['wp_rest_server'] = $original_rest_server;
			$this->restore_hooks( $original_filters );
		}
	}

	public function test_admin_boot_composes_feature_list_page_without_eager_rest_controller(): void {
		$original_screen   = $GLOBALS['current_screen'] ?? null;
		$original_filters  = $this->snapshot_hooks();
		$instance_property = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance = $instance_property->getValue();

		try {
			set_current_screen( 'tools' );
			unset( $GLOBALS['wp_filter']['rest_api_init'], $GLOBALS['wp_filter']['tool_box'] );
			$instance_property->setValue( null, null );

			$plugin = Plugin::instance();
			$plugin->init();

			$feature_list_page = $plugin->get_service( 'feature_list_page' );
			self::assertInstanceOf( Feature_List_Page::class, $feature_list_page );
			self::assertNotFalse( has_action( 'tool_box', array( $feature_list_page, 'render_tool_box' ) ) );
			self::assertNull( $plugin->get_service( 'post_search_controller' ) );
		} finally {
			$instance_property->setValue( null, $original_instance );
			$GLOBALS['current_screen'] = $original_screen;
			$this->restore_hooks( $original_filters );
		}
	}

	public function test_init_is_idempotent_and_skips_textdomain_loading(): void {
		$original_screen      = $GLOBALS['current_screen'] ?? null;
		$original_rest_server = $GLOBALS['wp_rest_server'] ?? null;
		$original_filters     = $this->snapshot_hooks();
		$instance_property    = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance    = $instance_property->getValue();

		try {
			$GLOBALS['current_screen'] = null;
			unset( $GLOBALS['wp_filter']['rest_api_init'], $GLOBALS['wp_filter']['load_textdomain'] );
			$instance_property->setValue( null, null );

			$loaded_domains = array();
			add_action(
				'load_textdomain',
				static function ( string $domain ) use ( &$loaded_domains ): void {
					$loaded_domains[] = $domain;
				}
			);

			$plugin = Plugin::instance();
			$plugin->init();

			$first_query   = $plugin->get_service( 'redirect_query' );
			$first_monitor = $plugin->get_service( 'conflict_monitor' );
			$first_loader  = $plugin->get_service( 'feature_loader' );

			$plugin->init();

			self::assertSame( $first_query, $plugin->get_service( 'redirect_query' ) );
			self::assertSame( $first_monitor, $plugin->get_service( 'conflict_monitor' ) );
			self::assertSame( $first_loader, $plugin->get_service( 'feature_loader' ) );
			self::assertNotContains( 'presswow-redirect', $loaded_domains );

			$rest_callbacks = $GLOBALS['wp_filter']['rest_api_init']->callbacks[5] ?? array();
			self::assertCount( 1, $rest_callbacks );

			$GLOBALS['wp_rest_server'] = new WP_REST_Server();
			$plugin->register_rest_hooks();
			$plugin->register_rest_hooks();

			$controller = $plugin->get_service( 'post_search_controller' );
			self::assertInstanceOf( Post_Search_Controller::class, $controller );
			self::assertCount( 1, $GLOBALS['wp_filter']['rest_api_init']->callbacks[10] ?? array() );
		} finally {
			$instance_property->setValue( null, $original_instance );
			$GLOBALS['current_screen'] = $original_screen;
			$GLOBALS['wp_rest_server'] = $original_rest_server;
			$this->restore_hooks( $original_filters );
		}
	}

	public function test_init_gates_conflict_monitor_hooks_by_active_redirect_features(): void {
		$original_screen   = $GLOBALS['current_screen'] ?? null;
		$original_filters  = $this->snapshot_hooks();
		$instance_property = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance = $instance_property->getValue();

		try {
			$GLOBALS['current_screen'] = null;
			unset( $GLOBALS['wp_filter']['transition_post_status'], $GLOBALS['wp_filter'][ 'save_post_' . Redirect_Query::POST_TYPE ] );

			update_option( 'pwredir_active_features', array( '404-log' ), false );
			$instance_property->setValue( null, null );

			$plugin = Plugin::instance();
			$plugin->init();
			$monitor = $plugin->get_service( 'conflict_monitor' );
			self::assertInstanceOf( Conflict_Monitor::class, $monitor );
			self::assertFalse( has_action( 'transition_post_status', array( $monitor, 'check_for_conflicts' ) ) );
			self::assertFalse( has_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $monitor, 'check_redirect_for_existing_conflicts' ) ) );

			update_option( 'pwredir_active_features', array( 'manual-redirects' ), false );
			$instance_property->setValue( null, null );

			$active_plugin = Plugin::instance();
			$active_plugin->init();
			$active_monitor = $active_plugin->get_service( 'conflict_monitor' );
			self::assertInstanceOf( Conflict_Monitor::class, $active_monitor );
			self::assertSame( 20, has_action( 'transition_post_status', array( $active_monitor, 'check_for_conflicts' ) ) );
			self::assertSame( 30, has_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $active_monitor, 'check_redirect_for_existing_conflicts' ) ) );
		} finally {
			$instance_property->setValue( null, $original_instance );
			$GLOBALS['current_screen'] = $original_screen;
			$this->restore_hooks( $original_filters );
		}
	}

	public function test_deactivate_unschedules_404_cleanup_cron(): void {
		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwredir_404_cleanup' );
		self::assertNotFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );

		pwredir_deactivate();

		self::assertFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function snapshot_hooks(): array {
		$snapshot = array();
		foreach ( $GLOBALS['wp_filter'] ?? array() as $hook_name => $hook ) {
			$snapshot[ $hook_name ] = $hook instanceof \WP_Hook ? clone $hook : $hook;
		}

		return $snapshot;
	}

	/**
	 * @param array<string, mixed> $snapshot Saved hooks.
	 */
	private function restore_hooks( array $snapshot ): void {
		$GLOBALS['wp_filter'] = array();
		foreach ( $snapshot as $hook_name => $hook ) {
			$GLOBALS['wp_filter'][ $hook_name ] = $hook instanceof \WP_Hook ? clone $hook : $hook;
		}
	}
}
