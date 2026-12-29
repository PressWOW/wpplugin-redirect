<?php
/**
 * Custom database table service for 404 logs.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Database table service for 404 log entries.
 */
class Log_404_Table {

	public const TABLE_NAME            = 'pwredir_404_log';
	public const SCHEMA_VERSION        = '1.0';
	public const SCHEMA_VERSION_OPTION = 'pwredir_404_log_db_version';

	/** @var array<int, string> */
	private const ALLOWED_ORDERBY = array( 'id', 'url', 'referrer', 'user_agent', 'created_at' );

	public static function maybe_create_table(): void {
		if ( self::SCHEMA_VERSION === get_option( self::SCHEMA_VERSION_OPTION, '0' ) ) {
			return;
		}

		self::create_table();
		update_option( self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION, false );
	}

	public static function create_table(): void {
		global $wpdb;

		$table   = $wpdb->prefix . self::TABLE_NAME;
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url varchar(2048) NOT NULL,
			referrer varchar(2048) DEFAULT '' NOT NULL,
			user_agent varchar(512) DEFAULT '' NOT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_url (url(191)),
			KEY idx_created_at (created_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function log( string $url, string $referrer, string $user_agent ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom log table insert.
		$wpdb->insert(
			$wpdb->prefix . self::TABLE_NAME,
			array(
				'url'        => mb_substr( $url, 0, 2048 ),
				'referrer'   => mb_substr( $referrer, 0, 2048 ),
				'user_agent' => mb_substr( $user_agent, 0, 512 ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
	}

	public function cleanup( int $days ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled log cleanup.
		return (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < DATE_SUB(%s, INTERVAL %d DAY)',
				$wpdb->prefix . self::TABLE_NAME,
				current_time( 'mysql' ),
				$days
			)
		);
	}

	/**
	 * @return array{items: array<object>, total: int}
	 */
	public function get_entries( int $page = 1, int $per_page = 50, string $orderby = 'created_at', string $order = 'DESC' ): array {
		global $wpdb;

		$table   = $wpdb->prefix . self::TABLE_NAME;
		$orderby = in_array( $orderby, self::ALLOWED_ORDERBY, true ) ? $orderby : 'created_at';
		$sql     = 'ASC' === strtoupper( $order )
		? 'SELECT * FROM %i ORDER BY %i ASC LIMIT %d OFFSET %d'
		: 'SELECT * FROM %i ORDER BY %i DESC LIMIT %d OFFSET %d';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL template prepared immediately below.
		$items = $wpdb->get_results( $wpdb->prepare( $sql, $table, $orderby, $per_page, max( 0, ( $page - 1 ) * $per_page ) ) );

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $this->get_total_count(),
		);
	}

	public function get_total_count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live row count for pagination.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . self::TABLE_NAME ) );
	}

	public function delete_entry( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table delete.
		$deleted = $wpdb->delete( $wpdb->prefix . self::TABLE_NAME, array( 'id' => $id ), array( '%d' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * @param array<int, mixed> $ids
	 */
	public function delete_entries( array $ids ): int {
		global $wpdb;

		$clean_ids = array_values(
			array_unique(
				array_filter(
					array_map( static fn ( mixed $id ): int => is_numeric( $id ) ? (int) $id : 0, $ids ),
					static fn ( int $id ): bool => $id > 0
				)
			)
		);

		if ( array() === $clean_ids ) {
			return 0;
		}

		$table   = $wpdb->prefix . self::TABLE_NAME;
		$deleted = 0;

		foreach ( array_chunk( $clean_ids, 100 ) as $batch ) {
			$placeholders = implode( ', ', array_fill( 0, count( $batch ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic %d list matches $batch length.
			$query = $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", $table, ...$batch );
			if ( is_string( $query ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
				$deleted += (int) $wpdb->query( $query );
			}
		}

		return $deleted;
	}

	public function delete_all(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clear custom log table.
		return false !== $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $wpdb->prefix . self::TABLE_NAME ) );
	}

	public static function drop_table(): void {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin uninstall / test cleanup.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
}
