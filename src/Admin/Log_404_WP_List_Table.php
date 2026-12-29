<?php
/**
 * WP_List_Table subclass for 404 log entries.
 *
 * @package PressWOW\Redirect\Admin
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Admin;

use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Query;

/**
 * WP_List_Table implementation for 404 log entries.
 */
class Log_404_WP_List_Table extends \WP_List_Table {

	private const NONCE_DELETE = 'pwredir_delete_404';

	private ?\DateTimeZone $timezone  = null;
	private ?string $date_time_format = null;

	public function __construct(
		private Log_404_Table $log_table,
	) {
		parent::__construct(
			array(
				'singular' => 'log_entry',
				'plural'   => 'log_entries',
				'ajax'     => false,
			)
		);
	}

	/**
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'         => '<input type="checkbox" />',
			'url'        => __( 'URL', 'presswow-redirect' ),
			'referrer'   => __( 'Referrer', 'presswow-redirect' ),
			'created_at' => __( 'Date', 'presswow-redirect' ),
		);
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function get_sortable_columns(): array {
		return array(
			'url'        => array( 'url', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	public function prepare_items(): void {
		$per_page = 50;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_orderby = $_GET['orderby'] ?? 'created_at';
		$orderby     = is_string( $raw_orderby ) ? sanitize_text_field( wp_unslash( $raw_orderby ) ) : 'created_at';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_order = $_GET['order'] ?? 'DESC';
		$order     = is_string( $raw_order ) ? sanitize_text_field( wp_unslash( $raw_order ) ) : 'DESC';

		$result      = $this->log_table->get_entries( $this->get_pagenum(), $per_page, $orderby, $order );
		$this->items = $result['items'];

		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $result['total'] / $per_page ),
			)
		);

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);
	}

	protected function get_default_primary_column_name(): string {
		return 'url';
	}

	/**
	 * @param object $item Log entry row.
	 */
	public function column_cb( $item ): string {
		$id    = absint( $item->id );
		$label = sprintf(
			/* translators: %s: 404 request URL. */
			__( 'Select %s', 'presswow-redirect' ),
			(string) $item->url
		);

		return sprintf(
			'<label class="screen-reader-text" for="cb-select-%1$d">%2$s</label><input id="cb-select-%1$d" type="checkbox" name="log_entry[]" value="%1$d" />',
			$id,
			esc_html( $label )
		);
	}

	/**
	 * @param object $item Log entry row.
	 */
	public function column_url( $item ): string {
		$actions = array();

		if ( post_type_exists( Redirect_Query::POST_TYPE ) ) {
			$create_url = add_query_arg(
				array(
					'post_type'   => Redirect_Query::POST_TYPE,
					'source_path' => $item->url,
				),
				admin_url( 'post-new.php' )
			);

			$actions['create_redirect'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $create_url ),
				esc_html__( 'Create Redirect', 'presswow-redirect' )
			);
		}

		$delete_url = wp_nonce_url(
			add_query_arg(
				array( 'pwredir_delete_404' => $item->id ),
				admin_url( 'tools.php?page=pwredir-404-log' )
			),
			self::NONCE_DELETE . '_' . $item->id
		);

		$actions['delete'] = sprintf(
			'<a href="%s" onclick="return confirm(\'%s\');">%s</a>',
			esc_url( $delete_url ),
			esc_js( __( 'Are you sure you want to delete this entry?', 'presswow-redirect' ) ),
			esc_html__( 'Delete', 'presswow-redirect' )
		);

		return '<code>' . esc_html( $item->url ) . '</code>' . $this->row_actions( $actions );
	}

	/**
	 * @param object $item Log entry row.
	 */
	public function column_referrer( $item ): string {
		$referrer = $item->referrer ?? '';
		if ( '' === $referrer ) {
			return '<em>' . esc_html__( '(direct)', 'presswow-redirect' ) . '</em>';
		}

		return '<code>' . esc_html( $referrer ) . '</code>';
	}

	/**
	 * @param object $item Log entry row.
	 */
	public function column_created_at( $item ): string {
		$created_at = is_string( $item->created_at ?? null ) ? $item->created_at : '';
		if ( '' === $created_at ) {
			return '';
		}

		$this->timezone ??= wp_timezone();
		$datetime         = date_create_immutable( $created_at, $this->timezone );
		if ( false === $datetime ) {
			return esc_html( $created_at );
		}

		if ( null === $this->date_time_format ) {
			$date_format            = get_option( 'date_format' );
			$time_format            = get_option( 'time_format' );
			$this->date_time_format = ( is_string( $date_format ) ? $date_format : 'Y-m-d' ) . ' ' . ( is_string( $time_format ) ? $time_format : 'H:i' );
		}

		$formatted = wp_date( $this->date_time_format, $datetime->getTimestamp(), $this->timezone );

		return esc_html( is_string( $formatted ) ? $formatted : $created_at );
	}

	/**
	 * @param object $item        Log entry row.
	 * @param string $column_name Column key.
	 */
	public function column_default( $item, $column_name ): string {
		return esc_html( $item->$column_name ?? '' );
	}

	/**
	 * @return array<string, string>
	 */
	public function get_bulk_actions(): array {
		return array(
			'delete' => __( 'Delete', 'presswow-redirect' ),
		);
	}

	public function no_items(): void {
		esc_html_e( 'No 404 errors have been logged yet.', 'presswow-redirect' );
	}
}
