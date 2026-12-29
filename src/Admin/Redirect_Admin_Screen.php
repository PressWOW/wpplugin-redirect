<?php
/**
 * Admin UI controller for the Manual Redirects CPT screen.
 *
 * @package PressWOW\Redirect\Admin
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Admin;

use PressWOW\Redirect\Services\Redirect_Pattern;
use PressWOW\Redirect\Services\Redirect_Query;

/**
 * Admin screen controller for redirect posts.
 */
final class Redirect_Admin_Screen {

	private const NONCE_ACTION = 'pwredir_redirect_meta';
	private const NONCE_NAME   = '_pwredir_redirect_nonce';

	private Redirect_Pattern $redirect_pattern;

	public function __construct( ?Redirect_Pattern $redirect_pattern = null ) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	public function register_hooks(): void {
		$post_type = Redirect_Query::POST_TYPE;
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . $post_type, array( $this, 'save_meta_boxes' ), 10, 2 );
		add_filter( 'manage_' . $post_type . '_posts_columns', array( $this, 'add_columns' ) );
		add_action( 'manage_' . $post_type . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_filter( 'list_table_primary_column', array( $this, 'set_primary_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'filter_row_actions' ), 10, 2 );
		add_filter( 'views_edit-' . $post_type, array( $this, 'add_views_links' ) );
		add_action( 'admin_notices', array( $this, 'show_blocked_source_notice' ) );
		add_action( 'admin_notices', array( $this, 'show_review_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'post_updated_messages', array( $this, 'filter_post_messages' ) );
		add_filter( 'bulk_post_updated_messages', array( $this, 'filter_bulk_messages' ), 10, 2 );
	}

	public function add_meta_boxes(): void {
		add_meta_box( 'pwredir_redirect_details', __( 'Redirect Details', 'presswow-redirect' ), array( $this, 'render_meta_box' ), Redirect_Query::POST_TYPE, 'normal', 'high' );
	}

	public function render_meta_box( mixed $post ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$raw_source  = get_post_meta( $post->ID, Redirect_Query::META_SOURCE, true );
		$source_path = is_string( $raw_source ) ? $raw_source : '';
		$raw_target  = get_post_meta( $post->ID, Redirect_Query::META_TARGET, true );
		$target_url  = is_string( $raw_target ) ? $raw_target : '';
		$raw_code    = get_post_meta( $post->ID, Redirect_Query::META_CODE, true );
		$http_codes  = $this->get_http_codes();
		$http_code   = is_numeric( $raw_code ) && isset( $http_codes[ (int) $raw_code ] ) ? (int) $raw_code : 301;

		if ( 'auto-draft' === $post->post_status && '' === $source_path ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL prefill for new redirect form.
			$prefill     = $_GET['source_path'] ?? '';
			$source_path = is_string( $prefill ) ? sanitize_text_field( wp_unslash( $prefill ) ) : '';
		}

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="pwredir-source-path"><?php esc_html_e( 'Source Path', 'presswow-redirect' ); ?> <span class="required" aria-hidden="true">*</span></label></th>
				<td>
					<input type="text" id="pwredir-source-path" name="pwredir_source_path" value="<?php echo esc_attr( $source_path ); ?>" class="large-text" placeholder="/old-page" required />
					<p class="description"><?php esc_html_e( 'Enter the path to redirect from. Use * to match zero or more path characters, including slashes. For example, /old-section/*.', 'presswow-redirect' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pwredir-target-url"><?php esc_html_e( 'Target URL', 'presswow-redirect' ); ?></label></th>
				<td>
					<div class="pwredir-autocomplete-wrap">
						<input type="text" id="pwredir-target-url" name="pwredir_target_url" value="<?php echo esc_attr( $target_url ); ?>" class="large-text" placeholder="/new-page" autocomplete="off" />
					</div>
					<p class="description"><?php esc_html_e( 'The URL to redirect to. Use a relative path (/new-page) or full URL (https://example.com/page).', 'presswow-redirect' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pwredir-http-code"><?php esc_html_e( 'HTTP Status Code', 'presswow-redirect' ); ?></label></th>
				<td>
					<select id="pwredir-http-code" name="pwredir_http_code">
		<?php foreach ( $http_codes as $code => $details ) : ?>
							<option value="<?php echo esc_attr( (string) $code ); ?>" data-description="<?php echo esc_attr( $details['description'] ); ?>" <?php selected( $http_code, $code ); ?>><?php echo esc_html( $details['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description" id="pwredir-http-code-description"><?php echo esc_html( $http_codes[ $http_code ]['description'] ); ?></p>
				</td>
			</tr>
		</table>
		<?php if ( '1' === get_post_meta( $post->ID, Redirect_Query::META_AUTO, true ) ) : ?>
			<p class="description"><em><?php esc_html_e( 'This redirect was auto-created when a post slug was changed.', 'presswow-redirect' ); ?></em></p>
		<?php endif; ?>
		<?php
	}

	public function save_meta_boxes( mixed $post_id, mixed $post = null ): void {
		unset( $post );

		$post_id   = is_numeric( $post_id ) ? (int) $post_id : 0;
		$raw_nonce = $_POST[ self::NONCE_NAME ] ?? '';
		if (
			$post_id <= 0
			|| ! is_string( $raw_nonce )
			|| '' === $raw_nonce
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $raw_nonce ) ), self::NONCE_ACTION )
			|| ! current_user_can( 'manage_options' )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| wp_is_post_revision( $post_id )
		) {
			return;
		}

		if ( isset( $_POST['pwredir_source_path'] ) && is_string( $_POST['pwredir_source_path'] ) ) {
			$source_path = sanitize_text_field( wp_unslash( $_POST['pwredir_source_path'] ) );

			if ( $this->redirect_pattern->is_absolute_url( $source_path ) ) {
				set_transient( 'pwredir_blocked_source_' . get_current_user_id(), __( 'Source Path must be a path beginning with /, not a full URL.', 'presswow-redirect' ), 30 );
				return;
			}

			$source_path = Redirect_Query::normalize_path( $source_path );
			if ( $this->redirect_pattern->is_protected_path( $source_path ) ) {
				set_transient( 'pwredir_blocked_source_' . get_current_user_id(), __( 'Redirects from WordPress core paths (wp-login.php, wp-admin, wp-includes) are not allowed.', 'presswow-redirect' ), 30 );
				return;
			}

			update_post_meta( $post_id, Redirect_Query::META_SOURCE, wp_slash( $source_path ) );
			$this->sync_post_title( $post_id, $source_path );
		}

		if ( isset( $_POST['pwredir_target_url'] ) && is_string( $_POST['pwredir_target_url'] ) ) {
			$target_url = Redirect_Query::normalize_path( sanitize_text_field( wp_unslash( $_POST['pwredir_target_url'] ) ) );
			if ( 1 === preg_match( '#^https?://#i', $target_url ) ) {
				$target_url = esc_url_raw( $target_url );
			}
			update_post_meta( $post_id, Redirect_Query::META_TARGET, wp_slash( $target_url ) );
		}

		if ( isset( $_POST['pwredir_http_code'] ) && is_scalar( $_POST['pwredir_http_code'] ) ) {
			$http_code = absint( $_POST['pwredir_http_code'] );
			update_post_meta( $post_id, Redirect_Query::META_CODE, array_key_exists( $http_code, $this->get_http_codes() ) ? $http_code : 301 );
		}
	}

	/**
	 * @param mixed $columns Existing columns.
	 * @return array<mixed>
	 */
	public function add_columns( mixed $columns ): array {
		if ( ! is_array( $columns ) ) {
			return array();
		}

		$new_columns = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$new_columns['pwredir_source'] = __( 'Source Path', 'presswow-redirect' );
				$new_columns['pwredir_target'] = __( 'Target URL', 'presswow-redirect' );
				$new_columns['pwredir_code']   = __( 'HTTP Code', 'presswow-redirect' );
				continue;
			}
			$new_columns[ $key ] = $label;
		}

		return $new_columns;
	}

	/**
	 * @param mixed $views Existing view links.
	 * @return array<mixed>
	 */
	public function add_views_links( mixed $views ): array {
		$views               = is_array( $views ) ? $views : array();
		$url                 = admin_url( 'edit-tags.php?taxonomy=' . Redirect_Query::TAXONOMY . '&post_type=' . Redirect_Query::POST_TYPE );
		$views['categories'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Categories', 'presswow-redirect' ) );
		return $views;
	}

	public function render_column( mixed $column, mixed $post_id ): void {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( ! is_string( $column ) || $post_id <= 0 ) {
			return;
		}

		match ( $column ) {
			'pwredir_source' => $this->render_source_column( $post_id ),
			'pwredir_target' => $this->render_target_column( $post_id ),
			'pwredir_code'   => $this->render_code_column( $post_id ),
			default          => null,
		};
	}

	public function set_primary_column( mixed $column, mixed $screen_id ): string {
		if ( 'edit-' . Redirect_Query::POST_TYPE === $screen_id ) {
			return 'pwredir_source';
		}

		return is_string( $column ) ? $column : '';
	}

	/**
	 * @param mixed $actions Row actions.
	 * @param mixed $post    Current post.
	 * @return array<mixed>
	 */
	public function filter_row_actions( mixed $actions, mixed $post ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( $post instanceof \WP_Post && Redirect_Query::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}

		return $actions;
	}

	public function enqueue_admin_assets( mixed $hook ): void {
		$screen = is_string( $hook ) ? get_current_screen() : null;
		if ( null === $screen || Redirect_Query::POST_TYPE !== $screen->post_type ) {
			return;
		}

		if ( 'edit.php' === $hook ) {
			wp_enqueue_style( 'list-tables' );
			wp_enqueue_style( 'wp-theme' );
			wp_add_inline_style(
				'list-tables',
				'.column-pwredir_code .pwredir-code-cell{display:inline-flex;align-items:center;gap:6px;white-space:nowrap;}' .
				'.column-pwredir_code .pwredir-code-cell .dashicons{font-size:16px;width:16px;height:16px;line-height:1;color:var(--wpds-color-foreground-content-neutral-weak);flex-shrink:0;}'
			);
			return;
		}

		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'pwredir-target-url-autocomplete', PWREDIR_URL . 'assets/css/target-url-autocomplete.css', array( 'wp-theme' ), PWREDIR_VERSION );
		wp_enqueue_script(
			'pwredir-target-url-autocomplete',
			PWREDIR_URL . 'assets/js/target-url-autocomplete.js',
			array(),
			PWREDIR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'pwredir-target-url-autocomplete',
			'pwredirAutocomplete',
			array(
				'restUrl'      => rest_url( 'pwredir/v1/' ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'reviewStatus' => Redirect_Query::STATUS_REVIEW,
				'reviewLabel'  => _x( 'Review', 'post status', 'presswow-redirect' ),
				'i18n'         => array(
					'loading'      => __( 'Searching…', 'presswow-redirect' ),
					'noResults'    => __( 'No pages or posts found.', 'presswow-redirect' ),
					'listboxLabel' => __( 'Target URL suggestions', 'presswow-redirect' ),
				),
			)
		);
	}

	public function show_blocked_source_notice(): void {
		$transient_key = 'pwredir_blocked_source_' . get_current_user_id();
		$message       = get_transient( $transient_key );
		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}

		delete_transient( $transient_key );
		wp_admin_notice(
			esc_html( $message ),
			array(
				'type'        => 'error',
				'dismissible' => true,
			)
		);
	}

	public function show_review_notice(): void {
		$screen = get_current_screen();
		if ( null === $screen || 'edit-' . Redirect_Query::POST_TYPE !== $screen->id ) {
			return;
		}

		$counts = wp_count_posts( Redirect_Query::POST_TYPE );
		$count  = (int) ( $counts->{Redirect_Query::STATUS_REVIEW} ?? 0 );
		if ( 0 === $count ) {
			return;
		}

		$url = add_query_arg(
			array(
				'post_type'   => Redirect_Query::POST_TYPE,
				'post_status' => Redirect_Query::STATUS_REVIEW,
			),
			admin_url( 'edit.php' )
		);

		$message = sprintf(
			'%s <a href="%s">%s</a>',
			esc_html(
				sprintf(
					/* translators: %d: number of redirects needing review */
					_n(
						'%d redirect needs review — a post was published at the same URL as the redirect source.',
						'%d redirects need review — posts were published at the same URLs as redirect sources.',
						$count,
						'presswow-redirect'
					),
					$count
				)
			),
			esc_url( $url ),
			esc_html__( 'View', 'presswow-redirect' )
		);

		wp_admin_notice(
			$message,
			array(
				'type'        => 'warning',
				'dismissible' => true,
			)
		);
	}

	/**
	 * @param mixed $messages Messages per post type.
	 * @return array<mixed>
	 */
	public function filter_post_messages( mixed $messages ): array {
		$messages                              = is_array( $messages ) ? $messages : array();
		$messages[ Redirect_Query::POST_TYPE ] = array(
			0  => '',
			1  => __( 'Redirect updated.', 'presswow-redirect' ),
			2  => __( 'Custom field updated.', 'presswow-redirect' ),
			3  => __( 'Custom field deleted.', 'presswow-redirect' ),
			4  => __( 'Redirect updated.', 'presswow-redirect' ),
			5  => __( 'Redirect restored to revision.', 'presswow-redirect' ),
			6  => __( 'Redirect published.', 'presswow-redirect' ),
			7  => __( 'Redirect saved.', 'presswow-redirect' ),
			8  => __( 'Redirect submitted.', 'presswow-redirect' ),
			9  => __( 'Redirect scheduled.', 'presswow-redirect' ),
			10 => __( 'Redirect draft updated.', 'presswow-redirect' ),
		);

		return $messages;
	}

	/**
	 * @param mixed $messages Bulk messages per post type.
	 * @param mixed $counts   Counts per action.
	 * @return array<mixed>
	 */
	public function filter_bulk_messages( mixed $messages, mixed $counts ): array {
		$messages = is_array( $messages ) ? $messages : array();
		$counts   = is_array( $counts ) ? $counts : array();
		$count    = static fn( string $key ): int => is_numeric( $counts[ $key ] ?? null ) ? (int) $counts[ $key ] : 0;

		$messages[ Redirect_Query::POST_TYPE ] = array(
			/* translators: %s: number of redirects */
			'updated'   => _n( '%s redirect updated.', '%s redirects updated.', $count( 'updated' ), 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'locked'    => _n( '%s redirect not updated, somebody is editing it.', '%s redirects not updated, somebody is editing them.', $count( 'locked' ), 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'deleted'   => _n( '%s redirect permanently deleted.', '%s redirects permanently deleted.', $count( 'deleted' ), 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'trashed'   => _n( '%s redirect moved to the Trash.', '%s redirects moved to the Trash.', $count( 'trashed' ), 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'untrashed' => _n( '%s redirect restored from the Trash.', '%s redirects restored from the Trash.', $count( 'untrashed' ), 'presswow-redirect' ),
		);

		return $messages;
	}

	/**
	 * Update post_title directly to avoid nested save_post hooks and duplicate .htaccess syncs.
	 */
	private function sync_post_title( int $post_id, string $title ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Avoids recursive save_post and duplicate .htaccess sync; cache cleared immediately below.
		$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $post_id ), array( '%s' ), array( '%d' ) );
		clean_post_cache( $post_id );
	}

	private function render_source_column( int $post_id ): void {
		$raw_source = get_post_meta( $post_id, Redirect_Query::META_SOURCE, true );
		$edit_url   = get_edit_post_link( $post_id );
		printf( '<a class="row-title" href="%s"><code>%s</code></a>', esc_url( is_string( $edit_url ) ? $edit_url : '' ), esc_html( is_string( $raw_source ) ? $raw_source : '' ) );
	}

	private function render_target_column( int $post_id ): void {
		$target = get_post_meta( $post_id, Redirect_Query::META_TARGET, true );
		echo '<code>' . esc_html( is_string( $target ) ? $target : '' ) . '</code>';
	}

	private function render_code_column( int $post_id ): void {
		$raw_code = get_post_meta( $post_id, Redirect_Query::META_CODE, true );
		$code     = is_numeric( $raw_code ) ? (int) $raw_code : 0;
		$codes    = $this->get_http_codes();
		echo '<span class="pwredir-code-cell">' . esc_html( $codes[ $code ]['label'] ?? (string) $code );

		if ( '1' === get_post_meta( $post_id, Redirect_Query::META_AUTO, true ) ) {
			printf(
				' <span class="dashicons dashicons-update" aria-hidden="true" title="%s"></span> <span class="screen-reader-text">%s</span>',
				esc_attr__( 'Auto-created', 'presswow-redirect' ),
				esc_html__( 'Auto-created', 'presswow-redirect' )
			);
		}
		echo '</span>';
	}

	/**
	 * @return array<int, array{label: string, description: string}>
	 */
	private function get_http_codes(): array {
		return array(
			301 => array(
				'label'       => __( '301 Moved Permanently', 'presswow-redirect' ),
				'description' => __( 'The old URL has moved permanently. Search engines transfer ranking to the new URL. Use for most redirects.', 'presswow-redirect' ),
			),
			302 => array(
				'label'       => __( '302 Found (Temporary)', 'presswow-redirect' ),
				'description' => __( 'The old URL will come back later. Search engines keep the old URL indexed. Use for maintenance or A/B tests.', 'presswow-redirect' ),
			),
			307 => array(
				'label'       => __( '307 Temporary Redirect', 'presswow-redirect' ),
				'description' => __( 'Like 302, but preserves the request method (POST stays POST). Use for API endpoints or form submissions.', 'presswow-redirect' ),
			),
			308 => array(
				'label'       => __( '308 Permanent Redirect', 'presswow-redirect' ),
				'description' => __( 'Like 301, but preserves the request method. Use for API endpoints that moved permanently.', 'presswow-redirect' ),
			),
		);
	}
}
