<?php
/**
 * Admin UI controller for the Manual Redirects CPT screen.
 *
 * Manages meta boxes, list table columns, target URL autocomplete assets,
 * admin notices, status options, and updated messages for `pwredir_redirect`.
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

	/**
	 * Nonce action for meta box saving.
	 */
	private const NONCE_ACTION = 'pwredir_redirect_meta';

	/**
	 * Nonce field name.
	 */
	private const NONCE_NAME = '_pwredir_redirect_nonce';

	/**
	 * Allowed HTTP status codes for redirects.
	 */
	private const HTTP_CODES = array(
		301 => '301 Moved Permanently',
		302 => '302 Found (Temporary)',
		307 => '307 Temporary Redirect',
		308 => '308 Permanent Redirect',
	);

	/**
	 * Plain-language descriptions for each HTTP status code.
	 */
	private const HTTP_CODE_DESCRIPTIONS = array(
		301 => 'The old URL has moved permanently. Search engines transfer ranking to the new URL. Use for most redirects.',
		302 => 'The old URL will come back later. Search engines keep the old URL indexed. Use for maintenance or A/B tests.',
		307 => 'Like 302, but preserves the request method (POST stays POST). Use for API endpoints or form submissions.',
		308 => 'Like 301, but preserves the request method. Use for API endpoints that moved permanently.',
	);

	/**
	 * Redirect source pattern service.
	 *
	 * @var Redirect_Pattern
	 */
	private Redirect_Pattern $redirect_pattern;

	/**
	 * Constructor.
	 *
	 * @param Redirect_Pattern|null $redirect_pattern Redirect source pattern service.
	 */
	public function __construct( ?Redirect_Pattern $redirect_pattern = null ) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	/**
	 * Register admin-only hooks for the redirect CPT screen.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $this, 'save_meta_boxes' ), 10, 2 );
		add_filter( 'manage_' . Redirect_Query::POST_TYPE . '_posts_columns', array( $this, 'add_columns' ) );
		add_action( 'manage_' . Redirect_Query::POST_TYPE . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_filter( 'list_table_primary_column', array( $this, 'set_primary_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'filter_row_actions' ), 10, 2 );
		add_filter( 'views_edit-' . Redirect_Query::POST_TYPE, array( $this, 'add_views_links' ) );

		// Pre-fill source path from URL param (for 404 log "Create Redirect" action).
		add_action( 'edit_form_after_title', array( $this, 'prefill_from_url_param' ) );

		// Show admin notice when a blocked source path was submitted.
		add_action( 'admin_notices', array( $this, 'show_blocked_source_notice' ) );

		// Show admin notice when redirects need review.
		add_action( 'admin_notices', array( $this, 'show_review_notice' ) );

		// Enqueue autocomplete assets on redirect edit screen.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Simplify post status options: remove Pending Review, Private, Password.
		add_action( 'admin_enqueue_scripts', array( $this, 'simplify_post_statuses' ), 20 );

		// Custom admin notices for redirect CPT.
		add_filter( 'post_updated_messages', array( $this, 'filter_post_messages' ) );
		add_filter( 'bulk_post_updated_messages', array( $this, 'filter_bulk_messages' ), 10, 2 );
	}

	/**
	 * Register meta boxes for the redirect edit screen.
	 *
	 * @return void
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'pwredir_redirect_details',
			__( 'Redirect Details', 'presswow-redirect' ),
			array( $this, 'render_meta_box' ),
			Redirect_Query::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the Redirect Details meta box.
	 *
	 * @param mixed $post Current post object.
	 * @return void
	 */
	public function render_meta_box( mixed $post ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$source_path = get_post_meta( $post->ID, Redirect_Query::META_SOURCE, true );
		$target_url  = get_post_meta( $post->ID, Redirect_Query::META_TARGET, true );
		$raw_code    = get_post_meta( $post->ID, Redirect_Query::META_CODE, true );
		$http_code   = is_numeric( $raw_code ) ? (int) $raw_code : 0;
		$auto        = get_post_meta( $post->ID, Redirect_Query::META_AUTO, true );

		if ( 0 === $http_code ) {
			$http_code = 301;
		}

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="pwredir-source-path">
		<?php esc_html_e( 'Source Path', 'presswow-redirect' ); ?>
						<span class="required">*</span>
					</label>
				</th>
				<td>
					<input
						type="text"
						id="pwredir-source-path"
						name="pwredir_source_path"
						value="<?php echo esc_attr( is_string( $source_path ) ? $source_path : '' ); ?>"
						class="large-text"
						placeholder="/old-page"
						required
					/>
					<p class="description">
		<?php esc_html_e( 'Enter the path to redirect from. Use * to match zero or more path characters, including slashes. For example, /old-section/*.', 'presswow-redirect' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="pwredir-target-url">
		<?php esc_html_e( 'Target URL', 'presswow-redirect' ); ?>
					</label>
				</th>
				<td>
					<div class="pwredir-autocomplete-wrap">
						<input
							type="text"
							id="pwredir-target-url"
							name="pwredir_target_url"
							value="<?php echo esc_attr( is_string( $target_url ) ? $target_url : '' ); ?>"
							class="large-text"
							placeholder="/new-page"
							autocomplete="off"
						/>
					</div>
					<p class="description">
		<?php esc_html_e( 'The URL to redirect to. Use a relative path (/new-page) or full URL (https://example.com/page).', 'presswow-redirect' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="pwredir-http-code">
		<?php esc_html_e( 'HTTP Status Code', 'presswow-redirect' ); ?>
					</label>
				</th>
				<td>
					<select id="pwredir-http-code" name="pwredir_http_code">
		<?php foreach ( self::HTTP_CODES as $code => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( $http_code, $code ); ?>>
			<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description" id="pwredir-http-code-description">
		<?php echo esc_html( self::HTTP_CODE_DESCRIPTIONS[ $http_code ] ?? '' ); ?>
					</p>
					<script>
						document.getElementById( 'pwredir-http-code' ).addEventListener( 'change', function() {
							var descriptions = <?php echo wp_json_encode( self::HTTP_CODE_DESCRIPTIONS, JSON_HEX_TAG ); ?>;
							var el = document.getElementById( 'pwredir-http-code-description' );
							if ( el ) {
								el.textContent = descriptions[ this.value ] || '';
							}
						} );
					</script>
				</td>
			</tr>
		</table>
		<?php if ( '1' === $auto ) : ?>
			<p class="description">
				<em><?php esc_html_e( 'This redirect was auto-created when a post slug was changed.', 'presswow-redirect' ); ?></em>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save meta box data.
	 *
	 * Hooked to save_post_{post_type} at priority 10.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Post object.
	 * @return void
	 */
	public function save_meta_boxes( mixed $post_id, mixed $post = null ): void {
		unset( $post );

		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id <= 0 ) {
			return;
		}

		// Verify nonce.
		$raw_nonce = $_POST[ self::NONCE_NAME ] ?? '';
		if ( ! is_string( $raw_nonce ) || '' === $raw_nonce ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $raw_nonce ) ), self::NONCE_ACTION ) ) {
			return;
		}

		// Check capabilities — require manage_options since redirects write to .htaccess.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Skip autosaves and revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Sanitize and save meta values.
		if ( isset( $_POST['pwredir_source_path'] ) && is_string( $_POST['pwredir_source_path'] ) ) {
			$source_path = sanitize_text_field( wp_unslash( $_POST['pwredir_source_path'] ) );

			if ( $this->redirect_pattern->is_absolute_url( $source_path ) ) {
				set_transient(
					'pwredir_blocked_source_' . get_current_user_id(),
					__( 'Source Path must be a path beginning with /, not a full URL.', 'presswow-redirect' ),
					30
				);
				return;
			}

			$source_path = Redirect_Query::normalize_path( $source_path );

			// Block WordPress core paths.
			if ( $this->redirect_pattern->is_protected_path( $source_path ) ) {
				set_transient(
					'pwredir_blocked_source_' . get_current_user_id(),
					__( 'Redirects from WordPress core paths (wp-login.php, wp-admin, wp-includes) are not allowed.', 'presswow-redirect' ),
					30
				);
				return;
			}

			update_post_meta( $post_id, Redirect_Query::META_SOURCE, wp_slash( $source_path ) );

			// Auto-set post title to source path for the list table.
			remove_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $this, 'save_meta_boxes' ), 10 );
			wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => wp_slash( $source_path ),
				)
			);
			add_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $this, 'save_meta_boxes' ), 10, 2 );
		}

		if ( isset( $_POST['pwredir_target_url'] ) && is_string( $_POST['pwredir_target_url'] ) ) {
			$target_url = Redirect_Query::normalize_path(
				sanitize_text_field( wp_unslash( $_POST['pwredir_target_url'] ) )
			);

			// Use esc_url_raw for full URLs, keep relative paths as-is.
			if ( 1 === preg_match( '#^https?://#i', $target_url ) ) {
				$target_url = esc_url_raw( $target_url );
			}

			update_post_meta( $post_id, Redirect_Query::META_TARGET, wp_slash( $target_url ) );
		}

		if ( isset( $_POST['pwredir_http_code'] ) && is_scalar( $_POST['pwredir_http_code'] ) ) {
			$http_code = absint( $_POST['pwredir_http_code'] );

			// Validate against allowed codes.
			if ( ! array_key_exists( $http_code, self::HTTP_CODES ) ) {
				$http_code = 301;
			}

			update_post_meta( $post_id, Redirect_Query::META_CODE, $http_code );
		}
	}

	/**
	 * Add custom columns to the redirect list table.
	 *
	 * @param mixed $columns Existing columns.
	 * @return array<mixed> Modified columns.
	 */
	public function add_columns( mixed $columns ): array {
		if ( ! is_array( $columns ) ) {
			return array();
		}

		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			// Replace the title column with our custom columns.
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
	 * Add a "Categories" link to the views bar above the list table.
	 *
	 * @param mixed $views Existing view links.
	 * @return array<mixed>
	 */
	public function add_views_links( mixed $views ): array {
		if ( ! is_array( $views ) ) {
			$views = array();
		}

		$url = admin_url( 'edit-tags.php?taxonomy=' . Redirect_Query::TAXONOMY . '&post_type=' . Redirect_Query::POST_TYPE );

		$views['categories'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			esc_html__( 'Categories', 'presswow-redirect' )
		);

		return $views;
	}

	/**
	 * Render custom column content.
	 *
	 * @param mixed $column  Column name.
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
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

	/**
	 * Render the source path column with edit link.
	 *
	 * This is the primary column; WordPress adds row actions automatically.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function render_source_column( int $post_id ): void {
		$raw_source = get_post_meta( $post_id, Redirect_Query::META_SOURCE, true );
		$source     = is_string( $raw_source ) ? $raw_source : '';
		$edit_url   = get_edit_post_link( $post_id );

		printf(
			'<a class="row-title" href="%s"><code>%s</code></a>',
			esc_url( is_string( $edit_url ) ? $edit_url : '' ),
			esc_html( $source )
		);
	}

	/**
	 * Set Source Path as the primary column for row actions.
	 *
	 * @param mixed $column    Current primary column.
	 * @param mixed $screen_id Screen ID.
	 * @return string
	 */
	public function set_primary_column( mixed $column, mixed $screen_id ): string {
		if ( 'edit-' . Redirect_Query::POST_TYPE === $screen_id ) {
			return 'pwredir_source';
		}

		return is_string( $column ) ? $column : '';
	}

	/**
	 * Remove Quick Edit from redirect row actions.
	 *
	 * @param mixed $actions Row actions.
	 * @param mixed $post    Current post.
	 * @return array<mixed>
	 */
	public function filter_row_actions( mixed $actions, mixed $post ): array {
		if ( ! is_array( $actions ) ) {
			$actions = array();
		}

		if ( $post instanceof \WP_Post && Redirect_Query::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}

		return $actions;
	}

	/**
	 * Render the target URL column.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function render_target_column( int $post_id ): void {
		$target = get_post_meta( $post_id, Redirect_Query::META_TARGET, true );
		echo '<code>' . esc_html( is_string( $target ) ? $target : '' ) . '</code>';
	}

	/**
	 * Render the HTTP code column.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function render_code_column( int $post_id ): void {
		$raw_code = get_post_meta( $post_id, Redirect_Query::META_CODE, true );
		$code     = is_numeric( $raw_code ) ? (int) $raw_code : 0;
		$label    = self::HTTP_CODES[ $code ] ?? (string) $code;

		echo '<span class="pwredir-code-cell">';
		echo esc_html( $label );

		$auto = get_post_meta( $post_id, Redirect_Query::META_AUTO, true );
		if ( '1' === $auto ) {
			printf(
				' <span class="dashicons dashicons-update" aria-hidden="true" title="%s"></span> <span class="screen-reader-text">%s</span>',
				esc_attr__( 'Auto-created', 'presswow-redirect' ),
				esc_html__( 'Auto-created', 'presswow-redirect' )
			);
		}
		echo '</span>';
	}

	/**
	 * Pre-fill the source path from a URL parameter.
	 *
	 * When coming from the 404 log's "Create Redirect" action, the source
	 * path is passed as a GET parameter so it can be pre-filled.
	 *
	 * @param mixed $post Current post object.
	 * @return void
	 */
	public function prefill_from_url_param( mixed $post ): void {
		if ( ! $post instanceof \WP_Post || Redirect_Query::POST_TYPE !== $post->post_type ) {
			return;
		}

		// Only prefill on new posts.
		if ( 'auto-draft' !== $post->post_status ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_source = $_GET['source_path'] ?? '';
		if ( ! is_string( $raw_source ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$source_path = sanitize_text_field( wp_unslash( $raw_source ) );

		if ( '' === $source_path ) {
			return;
		}

		?>
		<script>
			document.addEventListener( 'DOMContentLoaded', function() {
				var sourceField = document.getElementById( 'pwredir-source-path' );
				var sourcePath  = <?php echo wp_json_encode( $source_path, JSON_HEX_TAG ); ?>;

				if ( sourceField && '' === sourceField.value ) {
					sourceField.value = sourcePath;
				}
			} );
		</script>
		<?php
	}

	/**
	 * Enqueue autocomplete and list-table styles on redirect admin screens.
	 *
	 * @param mixed $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( mixed $hook ): void {
		if ( ! is_string( $hook ) ) {
			return;
		}

		$screen = get_current_screen();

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

		wp_enqueue_style(
			'pwredir-target-url-autocomplete',
			PWREDIR_URL . 'assets/css/target-url-autocomplete.css',
			array( 'wp-theme' ),
			PWREDIR_VERSION
		);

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
				'restUrl' => rest_url( 'pwredir/v1/' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'loading'   => __( 'Searching…', 'presswow-redirect' ),
					'noResults' => __( 'No pages or posts found.', 'presswow-redirect' ),
				),
			)
		);
	}

	/**
	 * Show admin notice when a blocked source path was submitted.
	 *
	 * @return void
	 */
	public function show_blocked_source_notice(): void {
		$transient_key = 'pwredir_blocked_source_' . get_current_user_id();
		$message       = get_transient( $transient_key );

		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}

		delete_transient( $transient_key );

		printf(
			'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
			esc_html( $message )
		);
	}

	/**
	 * Show admin notice on the redirect list page when redirects need review.
	 *
	 * @return void
	 */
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

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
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
	}

	/**
	 * Simplify post status options on the redirect edit screen.
	 *
	 * Removes Pending Review, Private, and Password Protected
	 * since they have no meaning for redirects. Keeps Draft,
	 * Scheduled, Published, and Review.
	 *
	 * @param mixed $hook Current admin page hook.
	 * @return void
	 */
	public function simplify_post_statuses( mixed $hook ): void {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen || Redirect_Query::POST_TYPE !== $screen->post_type ) {
			return;
		}

		if ( ! wp_script_is( 'pwredir-target-url-autocomplete', 'enqueued' ) ) {
			$this->enqueue_admin_assets( $hook );
		}

		$review_status = Redirect_Query::STATUS_REVIEW;
		$review_label  = _x( 'Review', 'post status', 'presswow-redirect' );
		$inline_script = sprintf(
			<<<'JS'
document.addEventListener( 'DOMContentLoaded', function() {
	var statusSelect = document.getElementById( 'post_status' );
	if ( statusSelect ) {
		var pending = statusSelect.querySelector( 'option[value="pending"]' );
		if ( pending ) {
			pending.remove();
		}
		var reviewSlug = %1$s;
		var reviewLabel = %2$s;
		var reviewOption = statusSelect.querySelector( 'option[value="' + reviewSlug + '"]' );
		if ( ! reviewOption ) {
			reviewOption = document.createElement( 'option' );
			reviewOption.value = reviewSlug;
			reviewOption.textContent = reviewLabel;
			statusSelect.appendChild( reviewOption );
		}
		var hiddenStatus = document.getElementById( 'hidden_post_status' );
		var isReview = hiddenStatus ? hiddenStatus.value === reviewSlug : statusSelect.value === reviewSlug;
		if ( isReview ) {
			reviewOption.selected = true;
			statusSelect.value = reviewSlug;
			var postStatusDisplay = document.getElementById( 'post-status-display' );
			if ( postStatusDisplay ) {
				postStatusDisplay.textContent = reviewLabel;
			}
		}
	}
	var visibilityEdit = document.querySelector( '.edit-visibility' );
	if ( visibilityEdit ) {
		visibilityEdit.style.display = 'none';
	}
} );
JS,
			(string) wp_json_encode( $review_status, JSON_HEX_TAG ),
			(string) wp_json_encode( $review_label, JSON_HEX_TAG )
		);

		wp_add_inline_script( 'pwredir-target-url-autocomplete', $inline_script, 'after' );
	}

	/**
	 * Customize post updated messages for the redirect CPT.
	 *
	 * @param mixed $messages Messages per post type.
	 * @return array<mixed>
	 */
	public function filter_post_messages( mixed $messages ): array {
		if ( ! is_array( $messages ) ) {
			$messages = array();
		}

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
	 * Customize bulk action messages for the redirect CPT.
	 *
	 * @param mixed $messages Bulk messages per post type.
	 * @param mixed $counts   Counts per action.
	 * @return array<mixed>
	 */
	public function filter_bulk_messages( mixed $messages, mixed $counts ): array {
		if ( ! is_array( $messages ) ) {
			$messages = array();
		}
		if ( ! is_array( $counts ) ) {
			$counts = array();
		}

		$updated   = is_numeric( $counts['updated'] ?? null ) ? (int) $counts['updated'] : 0;
		$locked    = is_numeric( $counts['locked'] ?? null ) ? (int) $counts['locked'] : 0;
		$deleted   = is_numeric( $counts['deleted'] ?? null ) ? (int) $counts['deleted'] : 0;
		$trashed   = is_numeric( $counts['trashed'] ?? null ) ? (int) $counts['trashed'] : 0;
		$untrashed = is_numeric( $counts['untrashed'] ?? null ) ? (int) $counts['untrashed'] : 0;

		$messages[ Redirect_Query::POST_TYPE ] = array(
			/* translators: %s: number of redirects */
			'updated'   => _n( '%s redirect updated.', '%s redirects updated.', $updated, 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'locked'    => _n( '%s redirect not updated, somebody is editing it.', '%s redirects not updated, somebody is editing them.', $locked, 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'deleted'   => _n( '%s redirect permanently deleted.', '%s redirects permanently deleted.', $deleted, 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'trashed'   => _n( '%s redirect moved to the Trash.', '%s redirects moved to the Trash.', $trashed, 'presswow-redirect' ),
			/* translators: %s: number of redirects */
			'untrashed' => _n( '%s redirect restored from the Trash.', '%s redirects restored from the Trash.', $untrashed, 'presswow-redirect' ),
		);

		return $messages;
	}
}
