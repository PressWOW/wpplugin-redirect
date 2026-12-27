<?php
/**
 * Integration tests for 404 logging behavior.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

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

	public function test_log_404_persists_request_without_ip_address(): void {
		$this->mark_current_query_as_404();

		$_SERVER['REQUEST_URI']     = '/missing-page/?from=e2e';
		$_SERVER['HTTP_REFERER']    = 'https://referrer.example/source';
		$_SERVER['HTTP_USER_AGENT'] = 'PressWOW Test Browser';

		$this->feature->log_404();

		$entries = $this->table->get_entries( page: 1, per_page: 10 );

		self::assertSame( 1, $entries['total'] );
		self::assertCount( 1, $entries['items'] );
		self::assertSame( '/missing-page/?from=e2e', $entries['items'][0]->url );
		self::assertSame( 'https://referrer.example/source', $entries['items'][0]->referrer );
		self::assertSame( 'PressWOW Test Browser', $entries['items'][0]->user_agent );
		self::assertFalse( property_exists( $entries['items'][0], 'ip_address' ) );
	}

	public function test_log_404_ignores_empty_user_agents_and_scanner_urls(): void {
		$this->mark_current_query_as_404();

		$_SERVER['REQUEST_URI']     = '/ordinary-missing-page/';
		$_SERVER['HTTP_USER_AGENT'] = '';
		$this->feature->log_404();

		$_SERVER['REQUEST_URI']     = '/wp-config.php';
		$_SERVER['HTTP_USER_AGENT'] = 'Scanner';
		$this->feature->log_404();

		$entries = $this->table->get_entries( page: 1, per_page: 10 );

		self::assertSame( 0, $entries['total'] );
		self::assertSame( array(), $entries['items'] );
	}

	/**
	 * @dataProvider obvious_hack_attempt_path_provider
	 */
	public function test_log_404_ignores_obvious_hack_attempt_paths( string $url ): void {
		$this->mark_current_query_as_404();

		$_SERVER['REQUEST_URI']     = $url;
		$_SERVER['HTTP_USER_AGENT'] = 'Scanner';

		$this->feature->log_404();

		self::assertSame( 0, $this->table->get_total_count() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function obvious_hack_attempt_path_provider(): array {
		return array(
			'root dotfile'                 => array( '/.env' ),
			'nested dotfile'               => array( '/public/.env' ),
			'root dot directory'           => array( '/.git/config' ),
			'nested dot directory'         => array( '/public/.cache/item' ),
			'dot directory trailing slash' => array( '/public/.cache/' ),
			'encoded dotfile'              => array( '/%2Eenv' ),
			'encoded separator'            => array( '/public%2F.env' ),
			'path inside plugins directory' => array( '/wp-content/plugins/example/readme.html' ),
			'path inside themes directory' => array( '/wp-content/themes/example/style.css' ),
			'path inside admin directory'  => array( '/wp-admin/network/' ),
			'mixed-case admin directory'   => array( '/WP-Admin/file' ),
			'path inside includes directory' => array( '/wp-includes/assets/script.js' ),
			'.json extension'              => array( '/export.json' ),
			'extension with query string'  => array( '/SECRETS.JSON?download=1' ),
			'.txt extension'               => array( '/secrets.txt' ),
			'.md extension'                => array( '/README.md' ),
			'.xml extension'               => array( '/sitemap.xml' ),
		);
	}

	/**
	 * @dataProvider loggable_path_provider
	 */
	public function test_log_404_keeps_paths_outside_the_hack_attempt_rules( string $url ): void {
		$this->mark_current_query_as_404();

		$_SERVER['REQUEST_URI']     = $url;
		$_SERVER['HTTP_USER_AGENT'] = 'PressWOW Test Browser';

		$this->feature->log_404();

		self::assertSame( 1, $this->table->get_total_count() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function loggable_path_provider(): array {
		return array(
			'protected directory prefix near miss' => array( '/wp-admin-guide/' ),
			'protected directory name below root' => array( '/section/wp-admin/file' ),
			'plugins directory prefix near miss' => array( '/wp-content/plugins-pro/file' ),
			'nested plugin directory name' => array( '/section/wp-content/plugins/file' ),
			'extension with trailing slash' => array( '/missing.json/' ),
			'extension in parent segment' => array( '/missing.json/child' ),
			'extension in query string'   => array( '/missing?target=file.json' ),
			'double-encoded dot'           => array( '/%252Eenv' ),
			'malformed percent escape'     => array( '/missing%2Gfile' ),
		);
	}

	public function test_log_404_does_not_log_non_404_requests(): void {
		$_SERVER['REQUEST_URI']     = '/not-actually-missing/';
		$_SERVER['HTTP_USER_AGENT'] = 'PressWOW Test Browser';

		$this->feature->log_404();

		self::assertSame( 0, $this->table->get_total_count() );
	}

	public function test_log_404_ignores_same_site_wp_admin_referrers(): void {
		$this->mark_current_query_as_404();

		$admin_edit_url = admin_url( 'edit.php' );
		$admin_host     = (string) wp_parse_url( $admin_edit_url, PHP_URL_HOST );
		$mixed_case_url = str_replace(
			array( $admin_host, 'wp-admin', 'edit.php' ),
			array( strtoupper( $admin_host ), 'WP-Admin', 'Edit.php' ),
			$admin_edit_url
		);

		$referrers = array(
			admin_url(),
			untrailingslashit( admin_url() ),
			admin_url( 'post.php?post=123&action=edit' ),
			admin_url( 'network/sites.php' ),
			$mixed_case_url,
		);

		foreach ( $referrers as $index => $referrer ) {
			$_SERVER['REQUEST_URI']     = '/missing-from-admin-' . $index . '/';
			$_SERVER['HTTP_REFERER']    = $referrer;
			$_SERVER['HTTP_USER_AGENT'] = 'PressWOW Test Browser';

			$this->feature->log_404();
		}

		self::assertSame( 0, $this->table->get_total_count() );
	}

	public function test_log_404_keeps_non_admin_and_external_referrers(): void {
		$this->mark_current_query_as_404();

		$referrers = array(
			home_url( '/about/' ),
			home_url( '/wp-admin-fake/' ),
			home_url( '/about/?redirect_to=' . rawurlencode( admin_url() ) ),
			'https://evil.example/wp-admin/post.php',
			'',
		);

		foreach ( $referrers as $index => $referrer ) {
			$_SERVER['REQUEST_URI']     = '/missing-keep-' . $index . '/';
			$_SERVER['HTTP_REFERER']    = $referrer;
			$_SERVER['HTTP_USER_AGENT'] = 'PressWOW Test Browser';

			$this->feature->log_404();
		}

		self::assertSame( count( $referrers ), $this->table->get_total_count() );
	}

	public function test_log_404_respects_subdirectory_install_admin_url(): void {
		$this->mark_current_query_as_404();

		$original_siteurl        = get_option( 'siteurl' );
		$config_siteurl_priority = has_filter( 'option_siteurl', '_config_wp_siteurl' );

		if ( false !== $config_siteurl_priority ) {
			remove_filter( 'option_siteurl', '_config_wp_siteurl', (int) $config_siteurl_priority );
		}

		try {
			update_option( 'siteurl', 'https://example.org/subdir' );

			$_SERVER['HTTP_USER_AGENT'] = 'PressWOW Test Browser';

			foreach (
				array(
					'https://example.org/subdir/wp-admin/edit.php?post_type=page',
					'https://example.org/subdir/wp-admin',
				) as $index => $ignored_referrer
			) {
				$_SERVER['REQUEST_URI']  = '/subdir-ignored-' . $index . '/';
				$_SERVER['HTTP_REFERER'] = $ignored_referrer;
				$this->feature->log_404();
			}

			self::assertSame( 0, $this->table->get_total_count() );

			foreach (
				array(
					'https://example.org/wp-admin/edit.php',
					'https://example.org/subdir/wp-admin-fake/',
				) as $index => $logged_referrer
			) {
				$_SERVER['REQUEST_URI']  = '/subdir-logged-' . $index . '/';
				$_SERVER['HTTP_REFERER'] = $logged_referrer;
				$this->feature->log_404();
			}

			self::assertSame( 2, $this->table->get_total_count() );
		} finally {
			update_option( 'siteurl', $original_siteurl );
			if ( false !== $config_siteurl_priority ) {
				add_filter( 'option_siteurl', '_config_wp_siteurl', (int) $config_siteurl_priority );
			}
		}
	}

	public function test_log_404_respects_filtered_admin_url(): void {
		$this->mark_current_query_as_404();

		$filter = static fn (): string => 'https://example.org/custom-admin/';
		add_filter( 'admin_url', $filter );

		try {
			$_SERVER['HTTP_USER_AGENT'] = 'PressWOW Test Browser';

			$_SERVER['REQUEST_URI']  = '/filtered-admin-ignored/';
			$_SERVER['HTTP_REFERER'] = 'https://example.org/custom-admin/tools.php';
			$this->feature->log_404();
			self::assertSame( 0, $this->table->get_total_count() );

			$_SERVER['REQUEST_URI']  = '/filtered-admin-logged/';
			$_SERVER['HTTP_REFERER'] = 'https://example.org/wp-admin/tools.php';
			$this->feature->log_404();
			self::assertSame( 1, $this->table->get_total_count() );
		} finally {
			remove_filter( 'admin_url', $filter );
		}
	}

	public function test_maybe_create_table_stores_schema_version_without_autoload(): void {
		delete_option( Log_404_Table::SCHEMA_VERSION_OPTION );

		Log_404_Table::maybe_create_table();

		self::assertSame( Log_404_Table::SCHEMA_VERSION, get_option( Log_404_Table::SCHEMA_VERSION_OPTION ) );
		self::assertArrayNotHasKey( Log_404_Table::SCHEMA_VERSION_OPTION, wp_load_alloptions() );
	}

	public function test_list_table_displays_local_created_at_without_double_timezone_shift(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		$original_tz          = get_option( 'timezone_string' );
		$original_date_format = get_option( 'date_format' );
		$original_time_format = get_option( 'time_format' );

		try {
			update_option( 'timezone_string', 'Europe/Zurich' );
			update_option( 'date_format', 'Y-m-d' );
			update_option( 'time_format', 'H:i' );

			$list_table = new Log_404_WP_List_Table( $this->table );
			$rendered   = $list_table->column_created_at(
				(object) array( 'created_at' => '2026-06-15 14:30:00' )
			);

			self::assertSame( '2026-06-15 14:30', $rendered );
		} finally {
			update_option( 'timezone_string', $original_tz );
			update_option( 'date_format', $original_date_format );
			update_option( 'time_format', $original_time_format );
		}
	}

	public function test_delete_entries_batches_bulk_deletes_in_single_query(): void {
		for ( $i = 1; $i <= 5; ++$i ) {
			$this->table->log( '/bulk-missing-' . $i . '/', '', 'PressWOW Test Agent' );
		}

		$entries = $this->table->get_entries( page: 1, per_page: 10 );
		$ids     = array_map( static fn ( object $row ): int => (int) $row->id, $entries['items'] );
		self::assertCount( 5, $ids );

		$delete_queries = 0;
		$counter        = static function ( string $sql ) use ( &$delete_queries ): string {
			if ( str_contains( $sql, 'DELETE FROM' ) && str_contains( $sql, Log_404_Table::TABLE_NAME ) ) {
				++$delete_queries;
			}
			return $sql;
		};
		add_filter( 'query', $counter );
		try {
			$deleted = $this->table->delete_entries( $ids );
		} finally {
			remove_filter( 'query', $counter );
		}

		self::assertSame( 5, $deleted );
		self::assertSame( 1, $delete_queries );
		self::assertSame( 0, $this->table->get_total_count() );
	}

	public function test_render_page_executes_count_star_only_once(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		$this->table->log( '/count-check-1/', '', 'PressWOW Test Agent' );
		$this->table->log( '/count-check-2/', '', 'PressWOW Test Agent' );

		$original_screen = $GLOBALS['current_screen'] ?? null;
		set_current_screen( 'tools_page_pwredir-404-log' );

		$count_queries = 0;
		$counter       = static function ( string $sql ) use ( &$count_queries ): string {
			if ( str_contains( $sql, 'COUNT(*)' ) && str_contains( $sql, Log_404_Table::TABLE_NAME ) ) {
				++$count_queries;
			}
			return $sql;
		};
		add_filter( 'query', $counter );

		try {
			$page = new Log_404_List_Page( $this->table );
			ob_start();
			$page->render_page();
			$html = (string) ob_get_clean();
		} finally {
			remove_filter( 'query', $counter );
			$GLOBALS['current_screen'] = $original_screen;
		}

		self::assertSame( 1, $count_queries );
		self::assertStringContainsString( 'Delete All', $html );
	}

	public function test_list_page_handle_actions_checks_capability_before_nonce_and_guards_superglobals(): void {
		$this->table->log( '/protected-log/', '', 'PressWOW Test Agent' );
		$entries = $this->table->get_entries( page: 1, per_page: 1 );
		$entry_id = (int) $entries['items'][0]->id;

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin_id      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$original_get  = $_GET;
		$original_post = $_POST;

		try {
			$page = new Log_404_List_Page( $this->table );

			wp_set_current_user( $subscriber_id );
			$_GET = array(
				'pwredir_delete_404' => (string) $entry_id,
				'_wpnonce'           => 'invalid',
			);
			$page->handle_actions();

			$_GET = array(
				'pwredir_delete_all_404' => '1',
				'_wpnonce'               => 'invalid',
			);
			$page->handle_actions();

			$_GET  = array();
			$_POST = array(
				'pwredir_bulk_action' => 'delete',
				'_wpnonce_bulk'       => 'invalid',
				'log_entry'           => array( $entry_id ),
			);
			$page->handle_actions();

			wp_set_current_user( $admin_id );
			$_GET = array(
				'pwredir_delete_404' => array( (string) $entry_id ),
				'_wpnonce'           => array( 'invalid' ),
			);
			$page->handle_actions();

			$_GET  = array();
			$_POST = array(
				'pwredir_bulk_action' => array( 'delete' ),
				'_wpnonce_bulk'       => array( 'invalid' ),
				'log_entry'           => array( array( 'nested' ) ),
			);
			$page->handle_actions();

			self::assertSame( 1, $this->table->get_total_count() );
		} finally {
			$_GET  = $original_get;
			$_POST = $original_post;
			wp_set_current_user( 0 );
		}
	}

	private function mark_current_query_as_404(): void {
		global $wp_query;

		$wp_query->set_404();
		status_header( 404 );
	}
}
