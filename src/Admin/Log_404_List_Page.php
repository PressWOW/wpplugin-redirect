<?php
/**
 * Admin page for the 404 error log.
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

	private const MENU_SLUG        = 'pwredir-404-log';
	private const NONCE_DELETE     = 'pwredir_delete_404';
	private const NONCE_DELETE_ALL = 'pwredir_delete_all_404';
	private const NONCE_BULK       = 'bulk-log_entries';

	public function __construct(
		private Log_404_Table $log_table,
	) {}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu_page' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}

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
	 * Handle single, bulk, and delete-all actions before output.
	 */
	public function handle_actions(): void {
		if ( isset( $_GET['pwredir_delete_404'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified immediately below using entry ID.
			$raw_id    = $_GET['pwredir_delete_404'];
			$id        = is_scalar( $raw_id ) ? absint( $raw_id ) : 0;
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

		if ( 'delete' === $this->get_bulk_action() ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$raw_nonce = $_POST['_wpnonce'] ?? '';
			$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';
			if ( ! wp_verify_nonce( $nonce, self::NONCE_BULK ) ) {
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

	public function render_page(): void {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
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
		<?php $list_table->display(); ?>
			</form>
		</div>
		<?php
	}

	private function get_bulk_action(): string {
		foreach ( array( 'action', 'action2' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by handle_actions() immediately after capability check.
			$value = $_POST[ $key ] ?? '';
			if ( is_string( $value ) && '' !== $value && '-1' !== $value ) {
				return sanitize_key( wp_unslash( $value ) );
			}
		}

		return '';
	}

	private function get_page_url(): string {
		return admin_url( 'tools.php?page=' . self::MENU_SLUG );
	}

	private function get_delete_all_url(): string {
		return wp_nonce_url(
			add_query_arg( array( 'pwredir_delete_all_404' => '1' ), $this->get_page_url() ),
			self::NONCE_DELETE_ALL
		);
	}
}
