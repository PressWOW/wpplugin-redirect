<?php
/**
 * Custom database table service for 404 logs.
 *
 * Handles table creation, logging, cleanup, and query operations
 * for the 404 error log.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Database table service for 404 log entries.
 */
class Log_404_Table {

	/**
	 * Table name without prefix.
	 */
	public const TABLE_NAME = 'pwredir_404_log';

	/**
	 * Current schema version for the 404 log table.
	 */
	public const SCHEMA_VERSION = '1.0';

	/**
	 * Option name tracking the installed 404 log schema version.
	 */
	public const SCHEMA_VERSION_OPTION = 'pwredir_404_log_db_version';

	/**
	 * Allowed columns for ordering.
	 */
	private const ALLOWED_ORDERBY = array(
		'id',
		'url',
		'referrer',
		'user_agent',
		'created_at',
	);

	/**
	 * Create or update the database table when the schema version changes.
	 *
	 * @return void
	 */
	public static function maybe_create_table(): void {
		if ( self::SCHEMA_VERSION === get_option( self::SCHEMA_VERSION_OPTION, '0' ) ) {
			return;
		}

		self::create_table();
		update_option( self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION, false );
	}

	/**
	 * Create the table using dbDelta.
	 *
	 * @return void
	 */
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

	/**
	 * Log a 404 entry.
	 *
	 * No IP address is stored for privacy.
	 *
	 * @param string $url        The requested URL.
	 * @param string $referrer   The HTTP referrer.
	 * @param string $user_agent The user agent string.
	 * @return void
	 */
	public function log( string $url, string $referrer, string $user_agent ): void {
		global $wpdb;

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

	/**
	 * Delete entries older than the given number of days.
	 *
	 * @param int $days Number of days to retain.
	 * @return int Number of deleted rows.
	 */
	public function cleanup( int $days ): int {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		return (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < DATE_SUB(%s, INTERVAL %d DAY)',
				$table,
				current_time( 'mysql' ),
				$days
			)
		);
	}

	/**
	 * Get paginated log entries ordered by the given column.
	 *
	 * @param int    $page     Page number (1-based).
	 * @param int    $per_page Items per page.
	 * @param string $orderby  Column to order by.
	 * @param string $order    Order direction (ASC or DESC).
	 * @return array{items: array<object>, total: int}
	 */
	public function get_entries( int $page = 1, int $per_page = 50, string $orderby = 'created_at', string $order = 'DESC' ): array {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		// Validate orderby against allowed columns.
		if ( ! in_array( $orderby, self::ALLOWED_ORDERBY, true ) ) {
			$orderby = 'created_at';
		}

		// Validate order direction.
		$order = strtoupper( $order );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'DESC';
		}

		$offset = max( 0, ( $page - 1 ) * $per_page );

		if ( 'ASC' === $order ) {
			$items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY %i ASC LIMIT %d OFFSET %d',
					$table,
					$orderby,
					$per_page,
					$offset
				)
			);
		} else {
			$items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY %i DESC LIMIT %d OFFSET %d',
					$table,
					$orderby,
					$per_page,
					$offset
				)
			);
		}

		$total = $this->get_total_count();

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Get the total number of log entries.
	 *
	 * @return int
	 */
	public function get_total_count(): int {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i',
				$table
			)
		);
	}

	/**
	 * Delete a single log entry by ID.
	 *
	 * @param int $id Entry ID.
	 * @return bool True if a row was deleted.
	 */
	public function delete_entry( int $id ): bool {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		$deleted = $wpdb->delete(
			$table,
			array( 'id' => $id ),
			array( '%d' )
		);

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Delete multiple log entries by ID in bounded batches.
	 *
	 * @param array<int, mixed> $ids Entry IDs.
	 * @return int Number of deleted rows.
	 */
	public function delete_entries( array $ids ): int {
		global $wpdb;

		$clean_ids = array();
		foreach ( $ids as $id ) {
			$int_id = is_numeric( $id ) ? (int) $id : 0;
			if ( $int_id > 0 ) {
				$clean_ids[] = $int_id;
			}
		}

		$clean_ids = array_values( array_unique( $clean_ids ) );
		if ( array() === $clean_ids ) {
			return 0;
		}

		$table   = $wpdb->prefix . self::TABLE_NAME;
		$deleted = 0;

		foreach ( array_chunk( $clean_ids, 100 ) as $batch ) {
			$placeholders = implode( ', ', array_fill( 0, count( $batch ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic %d placeholder list matches $batch length.
			$query = $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", $table, ...$batch );
			if ( is_string( $query ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above.
				$deleted += (int) $wpdb->query( $query );
			}
		}

		return $deleted;
	}

	/**
	 * Delete all log entries.
	 *
	 * @return bool True on success.
	 */
	public function delete_all(): bool {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		return false !== $wpdb->query(
			$wpdb->prepare(
				'TRUNCATE TABLE %i',
				$table
			)
		);
	}

	/**
	 * Drop the table entirely.
	 *
	 * @return void
	 */
	public static function drop_table(): void {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
}
