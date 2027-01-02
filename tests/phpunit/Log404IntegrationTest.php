<?php
/**
 * Integration tests for 404 logging, filtering, retention cleanup, and admin actions.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Feature_Settings;
use PressWOW\Redirect\Admin\Log_404_List_Page;
use PressWOW\Redirect\Admin\Log_404_WP_List_Table;
use PressWOW\Redirect\Features\Log404\Feature as Log404Feature;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class Log404IntegrationTest extends Redirect_Test_Case {
	private Log404Feature $feature;
	private Log_404_Table $table;

	public function set_up(): void {
		parent::set_up();

		$this->feature = new Log404Feature();
		$this->feature->register_hooks();
		Log_404_Table::create_table();
		$this->table = new Log_404_Table();
		$this->table->delete_all();
	}

	public function tear_down(): void {
		remove_action( 'admin_init', array( Log_404_Table::class, 'maybe_create_table' ) );
		remove_action( 'template_redirect', array( $this->feature, 'log_404' ) );
		remove_action( 'pwredir_404_cleanup', array( $this->feature, 'run_cleanup' ) );
		remove_action( 'admin_init', array( $this->feature, 'maybe_schedule_cleanup' ) );
		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );

		parent::tear_down();
	}

	public function test_logs_valid_404_without_ip_and_ignores_non_404_empty_ua_and_all_scanners(): void {
		$this->hit_404( '/not-a-404/', false );
		self::assertSame( 0, $this->table->get_total_count() );

		$this->hit_404( '/ordinary-missing/', true, '', '' );

		$ignored = array(
			'/wp-config.php', '/app/config.yaml', '/docs/swagger-ui', '/v1/api/users',
			'/cgi-bin/test', '/.vscode/settings', '/@vite/client', '/graphql',
			'/.env', '/public/.env', '/.git/config', '/public/.cache/',
			'/%2Eenv', '/public%2F.env', '/wp-content/plugins/example/readme.html',
			'/wp-content/themes/example/style.css', '/wp-admin/network/', '/WP-Admin/file',
			'/wp-includes/assets/script.js', '/export.json', '/SECRETS.JSON?download=1',
			'/secrets.txt', '/README.md', '/sitemap.xml',
		);
		foreach ( $ignored as $uri ) {
			$this->hit_404( $uri, true, '', 'Scanner' );
		}
		self::assertSame( 0, $this->table->get_total_count() );

		$loggable = array(
			'/missing-page/?from=e2e', '/wp-admin-guide/', '/section/wp-admin/file',
			'/wp-content/plugins-pro/file', '/section/wp-content/plugins/file',
			'/missing.json/', '/missing.json/child', '/missing?target=file.json',
			'/%252Eenv', '/missing%2Gfile',
		);
		foreach ( $loggable as $uri ) {
			$this->hit_404( $uri, true, 'https://referrer.example/source' );
		}

		$entries = $this->table->get_entries( page: 1, per_page: 20, orderby: 'id', order: 'ASC' );
		self::assertSame( count( $loggable ), $entries['total'] );
		self::assertSame( '/missing-page/?from=e2e', $entries['items'][0]->url );
		self::assertSame( 'https://referrer.example/source', $entries['items'][0]->referrer );
		self::assertSame( 'PressWOW Test Browser', $entries['items'][0]->user_agent );
		self::assertFalse( property_exists( $entries['items'][0], 'ip_address' ) );
	}

	public function test_referrer_filtering_wires_admin_url_subdirectory_and_filter(): void {
		$this->hit_404( '/from-admin/', true, admin_url( 'post.php?post=123&action=edit' ) );
		self::assertSame( 0, $this->table->get_total_count() );

		$this->hit_404( '/from-external/', true, 'https://evil.example/wp-admin/post.php' );
		self::assertSame( 1, $this->table->get_total_count() );

		$original_siteurl = get_option( 'siteurl' );
		$priority         = has_filter( 'option_siteurl', '_config_wp_siteurl' );
		if ( false !== $priority ) {
			remove_filter( 'option_siteurl', '_config_wp_siteurl', (int) $priority );
		}

		try {
			update_option( 'siteurl', 'https://example.org/subdir' );
			$this->hit_404( '/subdir-admin-ignored/', true, 'https://example.org/subdir/wp-admin/edit.php' );
			self::assertSame( 1, $this->table->get_total_count() );

			$this->hit_404( '/root-admin-logged/', true, 'https://example.org/wp-admin/edit.php' );
			self::assertSame( 2, $this->table->get_total_count() );
		} finally {
			update_option( 'siteurl', $original_siteurl );
			if ( false !== $priority ) {
				add_filter( 'option_siteurl', '_config_wp_siteurl', (int) $priority );
			}
		}

		$filter = static fn (): string => 'https://example.org/custom-admin/';
		add_filter( 'admin_url', $filter );
		try {
			$this->hit_404( '/filtered-ignored/', true, 'https://example.org/custom-admin/tools.php' );
			self::assertSame( 2, $this->table->get_total_count() );
		} finally {
			remove_filter( 'admin_url', $filter );
		}
	}

	public function test_cron_scheduling_and_retention_cleanup_respect_local_timezone_and_zero(): void {
		global $wpdb;

		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );
		$this->feature->maybe_schedule_cleanup();
		self::assertNotFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );

		$this->table->log( '/old-entry/', '', 'PressWOW Test Browser' );
		$this->table->log( '/fresh-entry/', '', 'PressWOW Test Browser' );

		$expired_local = date_create_immutable( 'now', wp_timezone() )->modify( '-31 days' )->format( 'Y-m-d H:i:s' );
		$wpdb->update(
			$wpdb->prefix . Log_404_Table::TABLE_NAME,
			array( 'created_at' => $expired_local ),
			array( 'url' => '/old-entry/' )
		);

		Feature_Settings::set_value( 'pwredir_feature_404_log_settings', 'pwredir_404_log_retention_days', 0 );
		$this->feature->run_cleanup();
		self::assertSame( 2, $this->table->get_total_count() );

		Feature_Settings::set_value( 'pwredir_feature_404_log_settings', 'pwredir_404_log_retention_days', 30 );
		$this->feature->run_cleanup();
		$remaining = $this->table->get_entries( page: 1, per_page: 10 );
		self::assertSame( 1, $remaining['total'] );
		self::assertSame( '/fresh-entry/', $remaining['items'][0]->url );
	}

	public function test_schema_option_list_table_rendering_batched_delete_and_single_count_query(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		delete_option( Log_404_Table::SCHEMA_VERSION_OPTION );
		Log_404_Table::maybe_create_table();
		self::assertSame( Log_404_Table::SCHEMA_VERSION, get_option( Log_404_Table::SCHEMA_VERSION_OPTION ) );
		self::assertArrayNotHasKey( Log_404_Table::SCHEMA_VERSION_OPTION, wp_load_alloptions() );

		$this->table->log( '/missing-from-log/?q=one two', '', 'PressWOW Test Browser' );
		$list_table = new Log_404_WP_List_Table( $this->table );
		self::assertSame( 'url', $list_table->get_primary_column() );

		$row_html = $list_table->column_url( $this->table->get_entries( page: 1, per_page: 1 )['items'][0] );
		self::assertStringContainsString( '<code>/missing-from-log/?q=one two</code>', $row_html );
		self::assertSame( 1, preg_match( '/href="([^"]+)"/', $row_html, $matches ) );
		parse_str( (string) wp_parse_url( html_entity_decode( $matches[1], ENT_QUOTES ), PHP_URL_QUERY ), $query );
		self::assertSame( '/missing-from-log/', $query['source_path'] ?? null );

		$orig = array( get_option( 'timezone_string' ), get_option( 'date_format' ), get_option( 'time_format' ) );
		try {
			update_option( 'timezone_string', 'Europe/Zurich' );
			update_option( 'date_format', 'Y-m-d' );
			update_option( 'time_format', 'H:i' );
			$tz_table = new Log_404_WP_List_Table( $this->table );
			self::assertSame( '2026-06-15 14:30', $tz_table->column_created_at( (object) array( 'created_at' => '2026-06-15 14:30:00' ) ) );
		} finally {
			update_option( 'timezone_string', $orig[0] );
			update_option( 'date_format', $orig[1] );
			update_option( 'time_format', $orig[2] );
		}

		for ( $i = 1; $i <= 4; ++$i ) {
			$this->table->log( '/bulk-missing-' . $i . '/', '', 'PressWOW Test Agent' );
		}

		$original_screen = $GLOBALS['current_screen'] ?? null;
		set_current_screen( 'tools_page_pwredir-404-log' );
		try {
			$count_queries = $this->count_table_queries(
				'COUNT(*)',
				function (): void {
					ob_start();
					( new Log_404_List_Page( $this->table ) )->render_page();
					ob_end_clean();
				}
			);
		} finally {
			$GLOBALS['current_screen'] = $original_screen;
		}
		self::assertSame( 1, $count_queries );

		$ids            = array_map( static fn ( object $row ): int => (int) $row->id, $this->table->get_entries( page: 1, per_page: 10 )['items'] );
		$deleted        = 0;
		$delete_queries = $this->count_table_queries(
			'DELETE FROM',
			function () use ( $ids, &$deleted ): void {
				$deleted = $this->table->delete_entries( $ids );
			}
		);
		self::assertSame( 5, $deleted );
		self::assertSame( 1, $delete_queries );
		self::assertSame( 0, $this->table->get_total_count() );
	}

	public function test_list_table_create_redirect_action_strips_query_and_skips_unredirectable_paths(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		$list_table = new Log_404_WP_List_Table( $this->table );

		foreach (
			array(
				'/archived-announcement/?utm_source=partner' => '/archived-announcement/',
				'/safe/wp-admin/?ref=1'                      => '/safe/wp-admin/',
			) as $logged_url => $expected_source
		) {
			$row_html = $list_table->column_url(
				(object) array(
					'id'  => 10,
					'url' => $logged_url,
				)
			);
			self::assertStringContainsString( '<code>' . esc_html( $logged_url ) . '</code>', $row_html );
			self::assertSame( 1, preg_match( '/class=["\']create_redirect["\']><a href="([^"]+)"/', $row_html, $matches ) );
			parse_str( (string) wp_parse_url( html_entity_decode( $matches[1], ENT_QUOTES ), PHP_URL_QUERY ), $query );
			self::assertSame( $expected_source, $query['source_path'] ?? null );
		}

		foreach (
			array(
				'',
				'/',
				'/?p=999999',
				'///?foo=bar',
				'/%2F',
				'/wp-admin-guide/?ref=1',
				'/WP-ADMIN/missing?x=1',
				'/wp-includes/missing.js',
				'/wp-login.php?action=lost',
				'/wp%2Dlogin.php',
			) as $unredirectable_url
		) {
			$row_html = $list_table->column_url(
				(object) array(
					'id'  => 11,
					'url' => $unredirectable_url,
				)
			);
			self::assertStringNotContainsString( 'create_redirect', $row_html, $unredirectable_url );
			self::assertStringNotContainsString( 'post-new.php', $row_html, $unredirectable_url );
			self::assertStringContainsString( 'pwredir_delete_404=11', $row_html, $unredirectable_url );
		}
	}

	public function test_list_page_handle_actions_enforces_capability_nonce_and_core_bulk_actions(): void {
		$this->table->log( '/protected-log/', '', 'PressWOW Test Agent' );
		$entry_id      = (int) $this->table->get_entries( page: 1, per_page: 1 )['items'][0]->id;
		$original_get  = $_GET;
		$original_post = $_POST;

		try {
			$page = new Log_404_List_Page( $this->table );

			// Subscriber blocked even with valid nonces.
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			foreach (
				array(
					array( array( 'pwredir_delete_404' => (string) $entry_id, '_wpnonce' => wp_create_nonce( 'pwredir_delete_404_' . $entry_id ) ), array() ),
					array( array( 'pwredir_delete_all_404' => '1', '_wpnonce' => wp_create_nonce( 'pwredir_delete_all_404' ) ), array() ),
					array( array(), array( 'action' => 'delete', '_wpnonce' => wp_create_nonce( 'bulk-log_entries' ), 'log_entry' => array( $entry_id ) ) ),
				) as list( $_GET, $_POST )
			) {
				$page->handle_actions();
			}

			// Admin with invalid scalar or non-string nonces is rejected cleanly.
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			foreach (
				array(
					array( array( 'pwredir_delete_404' => (string) $entry_id, '_wpnonce' => 'bad' ), array() ),
					array( array( 'pwredir_delete_404' => array( (string) $entry_id ), '_wpnonce' => array( 'bad' ) ), array() ),
					array( array(), array( 'action' => 'delete', '_wpnonce' => 'bad', 'log_entry' => array( $entry_id ) ) ),
					array( array(), array( 'action' => array( 'delete' ), 'action2' => array( 'delete' ), '_wpnonce' => array( 'bad' ), 'log_entry' => array( array( 'nested' ) ) ) ),
				) as list( $_GET, $_POST )
			) {
				$page->handle_actions();
			}
			self::assertSame( 1, $this->table->get_total_count() );

			// Valid bottom bulk action2 + core bulk-log_entries nonce deletes the selected row.
			$_GET  = array();
			$_POST = array(
				'action'    => '-1',
				'action2'   => 'delete',
				'_wpnonce'  => wp_create_nonce( 'bulk-log_entries' ),
				'log_entry' => array( (string) $entry_id ),
			);
			self::assertNotNull( $this->run_trapped_redirect( array( $page, 'handle_actions' ) ) );
			self::assertSame( 0, $this->table->get_total_count() );
		} finally {
			$_GET  = $original_get;
			$_POST = $original_post;
			wp_set_current_user( 0 );
		}
	}

	private function hit_404( string $uri, bool $is_404 = true, string $referrer = '', string $ua = 'PressWOW Test Browser' ): void {
		global $wp_query;

		$wp_query->is_404           = $is_404;
		$_SERVER['REQUEST_URI']     = $uri;
		$_SERVER['HTTP_REFERER']    = $referrer;
		$_SERVER['HTTP_USER_AGENT'] = $ua;
		$this->feature->log_404();
	}

	private function count_table_queries( string $needle, callable $callback ): int {
		$count = 0;
		$spy   = static function ( string $sql ) use ( $needle, &$count ): string {
			if ( str_contains( $sql, $needle ) && str_contains( $sql, Log_404_Table::TABLE_NAME ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		try {
			$callback();
		} finally {
			remove_filter( 'query', $spy );
		}

		return $count;
	}
}
