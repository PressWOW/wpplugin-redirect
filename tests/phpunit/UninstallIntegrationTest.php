<?php
/**
 * Integration tests for complete plugin uninstall cleanup.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class UninstallIntegrationTest extends Redirect_Test_Case {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		Log_404_Table::drop_table();
	}

	public function test_uninstall_deletes_all_redirect_statuses_terms_table_options_transients_and_cron(): void {
		global $wpdb;

		Log_404_Table::create_table();
		( new Log_404_Table() )->log( '/uninstall-missing/', 'https://example.org/', 'PressWOW Test Browser' );

		$term_result = wp_insert_term( 'Uninstall Group', Redirect_Query::TAXONOMY );
		self::assertIsArray( $term_result );
		$term_id = (int) $term_result['term_id'];

		foreach ( array( 'publish', 'draft', 'auto-draft', 'trash', Redirect_Query::STATUS_REVIEW ) as $index => $status ) {
			$post_id = wp_insert_post(
				array(
					'post_type'   => Redirect_Query::POST_TYPE,
					'post_status' => $status,
					'post_title'  => '/uninstall-src-' . $index,
				)
			);
			update_post_meta( $post_id, Redirect_Query::META_SOURCE, '/uninstall-src-' . $index );
			update_post_meta( $post_id, Redirect_Query::META_TARGET, '/uninstall-dst-' . $index );
			wp_set_post_terms( $post_id, array( $term_id ), Redirect_Query::TAXONOMY );
		}

		update_option( 'pwredir_active_features', array( 'manual-redirects', '404-log' ), true );
		update_option( 'pwredir_404_log_db_version', Log_404_Table::SCHEMA_VERSION, false );
		update_option( 'pwredir_feature_404_log_settings', array( 'pwredir_404_log_retention_days' => 15 ), false );
		set_transient( 'pwredir_blocked_source_1', 'Test notice', 30 );
		( new Redirect_Query() )->get_all_redirects();
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwredir_404_cleanup' );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'presswow-redirect/presswow-redirect.php' );
		}

		$executed_queries = array();
		$query_recorder   = static function ( string $sql ) use ( &$executed_queries ): string {
			$executed_queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $query_recorder, 5 );
		try {
			include dirname( __DIR__, 2 ) . '/uninstall.php';
		} finally {
			remove_filter( 'query', $query_recorder, 5 );
		}

		self::assertContains( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . Log_404_Table::TABLE_NAME, $executed_queries );
		self::assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", Redirect_Query::POST_TYPE ) ) );
		self::assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . Log_404_Table::TABLE_NAME ) ) );
		self::assertSame( array(), get_terms( array( 'taxonomy' => Redirect_Query::TAXONOMY, 'hide_empty' => false, 'fields' => 'ids' ) ) );

		self::assertFalse( get_option( 'pwredir_active_features' ) );
		self::assertFalse( get_option( 'pwredir_404_log_db_version' ) );
		self::assertFalse( get_option( 'pwredir_feature_404_log_settings' ) );
		self::assertFalse( get_transient( Redirect_Query::CACHE_TRANSIENT ) );
		self::assertFalse( get_transient( 'pwredir_blocked_source_1' ) );
		self::assertFalse( wp_next_scheduled( 'pwredir_404_cleanup' ) );
	}
}
