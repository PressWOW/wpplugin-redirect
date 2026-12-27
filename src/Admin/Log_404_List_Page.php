<?php
/**
 * Admin page for the 404 error log.
 *
 * Renders a WP_List_Table with sortable columns, pagination,
 * row actions, and bulk delete support.
 *
 * @package PressWOW\Redirect\Admin
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Admin;

use PressWOW\Redirect\Services\Log_404_Table;

/**
 * Admin page controller for the 404 log list table.
 */
class Log_404_List_Page {

	/**
	 * Menu slug for the admin page.
	 */
	private const MENU_SLUG = 'pwredir-404-log';

	/**
	 * Nonce action for single entry deletion.
	 */
	private const NONCE_DELETE = 'pwredir_delete_404';

	/**
	 * Nonce action for deleting all entries.
	 */
	private const NONCE_DELETE_ALL = 'pwredir_delete_all_404';

	/**
	 * Constructor.
	 *
	 * @param Log_404_Table $log_table Log table service.
	 */
	public function __construct(
		private Log_404_Table $log_table,
	) {}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu_page' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}

	/**
	 * Register the submenu page under Tools.
	 *
	 * @return void
	 */
	public function register_menu_page(): void {
		add_management_page(
			__( '404 Log', 'presswow-redirect' ),
			__( '404 Log', 'presswow-redirect' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Handle delete and bulk delete actions.
	 *
	 * Runs on admin_init before page output.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		// Single entry delete.
		if ( isset( $_GET['pwredir_delete_404'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified immediately below using entry ID.
			$raw_id = $_GET['pwredir_delete_404'];
			$id     = is_scalar( $raw_id ) ? absint( $raw_id ) : 0;

			$raw_nonce = $_GET['_wpnonce'] ?? '';
			$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';
			if ( ! wp_verify_nonce( $nonce, self::NONCE_DELETE . '_' . $id ) ) {
				return;
			}

			if ( $id > 0 ) {
				$this->log_table->delete_entry( $id );
			}
			wp_safe_redirect( $this->get_page_url() );
			exit;
		}

		// Delete all entries.
		if ( isset( $_GET['pwredir_delete_all_404'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$raw_nonce = $_GET['_wpnonce'] ?? '';
			$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';
			if ( ! wp_verify_nonce( $nonce, self::NONCE_DELETE_ALL ) ) {
				return;
			}

			$this->log_table->delete_all();
			wp_safe_redirect( $this->get_page_url() );
			exit;
		}

		// Bulk actions (from WP_List_Table form).
		$raw_bulk_action = $_POST['pwredir_bulk_action'] ?? '';
		if ( is_string( $raw_bulk_action ) && 'delete' === $raw_bulk_action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$raw_nonce = $_POST['_wpnonce_bulk'] ?? '';
			$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pwredir_bulk_404' ) ) {
				return;
			}

			$raw_entries = isset( $_POST['log_entry'] ) && is_array( $_POST['log_entry'] ) ? $_POST['log_entry'] : array();
			$ids         = array();
			foreach ( $raw_entries as $entry ) {
				if ( is_scalar( $entry ) ) {
					$ids[] = absint( $entry );
				}
			}

			$this->log_table->delete_entries( $ids );

			wp_safe_redirect( $this->get_page_url() );
			exit;
		}
	}

	/**
	 * Render the 404 log admin page.
	 *
	 * Loads WP_List_Table and the custom subclass before rendering.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		if ( ! class_exists( Log_404_WP_List_Table::class ) ) {
			require_once __DIR__ . '/Log_404_WP_List_Table.php';
		}

		$list_table = new Log_404_WP_List_Table( $this->log_table );
		$list_table->prepare_items();

		$total_entries = (int) $list_table->get_pagination_arg( 'total_items' );

		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">
		<?php esc_html_e( '404 Log', 'presswow-redirect' ); ?>
			</h1>

		<?php if ( $total_entries > 0 ) : ?>
				<a
					href="<?php echo esc_url( $this->get_delete_all_url() ); ?>"
					class="page-title-action"
					onclick="return confirm('<?php echo esc_js( __( 'Are you sure you want to delete all log entries?', 'presswow-redirect' ) ); ?>');"
				>
			<?php esc_html_e( 'Delete All', 'presswow-redirect' ); ?>
				</a>
			<?php endif; ?>

			<hr class="wp-header-end" />

			<form method="post">
		<?php wp_nonce_field( 'pwredir_bulk_404', '_wpnonce_bulk' ); ?>
		<?php $list_table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Get the page URL for the 404 log.
	 *
	 * @return string
	 */
	private function get_page_url(): string {
		return admin_url( 'tools.php?page=' . self::MENU_SLUG );
	}

	/**
	 * Get the nonce-protected URL for deleting all entries.
	 *
	 * @return string
	 */
	private function get_delete_all_url(): string {
		return wp_nonce_url(
			add_query_arg(
				array( 'pwredir_delete_all_404' => '1' ),
				$this->get_page_url()
			),
			self::NONCE_DELETE_ALL
		);
	}
}
