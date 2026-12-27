<?php
/**
 * WP_List_Table subclass for 404 log entries.
 *
 * This file must only be loaded after WP_List_Table is available.
 * It is require_once'd by Log_404_List_Page::render_page().
 *
 * @package PressWOW\Redirect\Admin
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Admin;

use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Query;

/**
 * WP_List_Table implementation for 404 log entries.
 *
 * Provides sortable columns, pagination, row actions, and bulk delete.
 */
class Log_404_WP_List_Table extends \WP_List_Table {

	/**
	 * Nonce action for single entry deletion.
	 */
	private const NONCE_DELETE = 'pwredir_delete_404';

	/**
	 * Log table service.
	 *
	 * @var Log_404_Table
	 */
	private Log_404_Table $log_table;

	/**
	 * Constructor.
	 *
	 * @param Log_404_Table $log_table Log table service.
	 */
	public function __construct( Log_404_Table $log_table ) {
		$this->log_table = $log_table;

		parent::__construct(
			array(
				'singular' => 'log_entry',
				'plural'   => 'log_entries',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Define columns.
	 *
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
	 * Define sortable columns.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function get_sortable_columns(): array {
		return array(
			'url'        => array( 'url', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Prepare items for display.
	 *
	 * @return void
	 */
	public function prepare_items(): void {
		$per_page = 50;

		$current_page = $this->get_pagenum();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_orderby = $_GET['orderby'] ?? 'created_at';
		$orderby     = is_string( $raw_orderby ) ? sanitize_text_field( wp_unslash( $raw_orderby ) ) : 'created_at';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_order = $_GET['order'] ?? 'DESC';
		$order     = is_string( $raw_order ) ? sanitize_text_field( wp_unslash( $raw_order ) ) : 'DESC';

		$result = $this->log_table->get_entries( $current_page, $per_page, $orderby, $order );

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

	/**
	 * Name of the default primary column for responsive list table rows.
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name(): string {
		return 'url';
	}

	/**
	 * Render the checkbox column.
	 *
	 * @param object $item Log entry row.
	 * @return string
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
	 * Render the URL column with row actions.
	 *
	 * @param object $item Log entry row.
	 * @return string
	 */
	public function column_url( $item ): string {
		$url = esc_html( $item->url );

		$actions = array();

		// "Create Redirect" action — only if the CPT is registered.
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

		// "Delete" action.
		$delete_url = wp_nonce_url(
			add_query_arg(
				array( 'pwredir_delete_404' => $item->id ),
				$this->get_page_url()
			),
			self::NONCE_DELETE . '_' . $item->id
		);

		$actions['delete'] = sprintf(
			'<a href="%s" onclick="return confirm(\'%s\');">%s</a>',
			esc_url( $delete_url ),
			esc_js( __( 'Are you sure you want to delete this entry?', 'presswow-redirect' ) ),
			esc_html__( 'Delete', 'presswow-redirect' )
		);

		return '<code>' . $url . '</code>' . $this->row_actions( $actions );
	}

	/**
	 * Render the referrer column.
	 *
	 * @param object $item Log entry row.
	 * @return string
	 */
	public function column_referrer( $item ): string {
		$referrer = $item->referrer ?? '';

		if ( '' === $referrer ) {
			return '<em>' . esc_html__( '(direct)', 'presswow-redirect' ) . '</em>';
		}

		return '<code>' . esc_html( $referrer ) . '</code>';
	}

	/**
	 * Render the date column.
	 *
	 * @param object $item Log entry row.
	 * @return string
	 */
	public function column_created_at( $item ): string {
		$created_at = is_string( $item->created_at ?? null ) ? $item->created_at : '';
		if ( '' === $created_at ) {
			return '';
		}

		$timezone = wp_timezone();
		$datetime = date_create_immutable( $created_at, $timezone );
		if ( false === $datetime ) {
			return esc_html( $created_at );
		}

		$date_format = get_option( 'date_format' );
		$time_format = get_option( 'time_format' );
		$format      = ( is_string( $date_format ) ? $date_format : 'Y-m-d' ) . ' ' . ( is_string( $time_format ) ? $time_format : 'H:i' );
		$formatted   = wp_date( $format, $datetime->getTimestamp(), $timezone );

		return esc_html( is_string( $formatted ) ? $formatted : $created_at );
	}

	/**
	 * Default column renderer.
	 *
	 * @param object $item        Log entry row.
	 * @param string $column_name Column key.
	 * @return string
	 */
	public function column_default( $item, $column_name ): string {
		return esc_html( $item->$column_name ?? '' );
	}

	/**
	 * Define bulk actions.
	 *
	 * @return array<string, string>
	 */
	public function get_bulk_actions(): array {
		return array(
			'delete' => __( 'Delete', 'presswow-redirect' ),
		);
	}

	/**
	 * Message displayed when there are no log entries.
	 *
	 * @return void
	 */
	public function no_items(): void {
		esc_html_e( 'No 404 errors have been logged yet.', 'presswow-redirect' );
	}

	/**
	 * Override the parent display method to include bulk action field.
	 *
	 * @return void
	 */
	public function display(): void {
		$this->display_tablenav( 'top' );

		printf( '<table class="wp-list-table %s">', esc_attr( implode( ' ', $this->get_table_classes() ) ) );
		echo '<thead><tr>';
		$this->print_column_headers();
		echo '</tr></thead>';
		echo '<tbody id="the-list">';
		$this->display_rows_or_placeholder();
		echo '</tbody>';
		echo '<tfoot><tr>';
		$this->print_column_headers( false );
		echo '</tr></tfoot>';
		echo '</table>';

		$this->display_tablenav( 'bottom' );
	}

	/**
	 * Render the tablenav with bulk action dropdown.
	 *
	 * @param string $which Top or bottom.
	 * @return void
	 */
	protected function display_tablenav( $which ): void {
		?>
		<div class="tablenav <?php echo esc_attr( $which ); ?>">
		<?php if ( 'top' === $which ) : ?>
				<div class="alignleft actions bulkactions">
					<label for="bulk-action-selector-<?php echo esc_attr( $which ); ?>" class="screen-reader-text">
			<?php esc_html_e( 'Select bulk action', 'presswow-redirect' ); ?>
					</label>
					<select name="pwredir_bulk_action" id="bulk-action-selector-<?php echo esc_attr( $which ); ?>">
						<option value="-1"><?php esc_html_e( 'Bulk actions', 'presswow-redirect' ); ?></option>
			<?php foreach ( $this->get_bulk_actions() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
			<?php submit_button( __( 'Apply', 'presswow-redirect' ), 'action', '', false ); ?>
				</div>
			<?php endif; ?>
		<?php $this->pagination( $which ); ?>
			<br class="clear" />
		</div>
		<?php
	}

	/**
	 * Get the page URL for the 404 log.
	 *
	 * @return string
	 */
	private function get_page_url(): string {
		return admin_url( 'tools.php?page=pwredir-404-log' );
	}
}
