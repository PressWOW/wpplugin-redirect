<?php
/**
 * Conflict monitor service.
 *
 * Watches post saves across all public post types and flags redirects
 * whose source path matches a newly published permalink.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

use PressWOW\Redirect\Admin\Feature_Manager;

/**
 * Monitors post saves for redirect source conflicts.
 */
class Conflict_Monitor {

	/**
	 * Batch size for paginated WordPress post queries.
	 */
	private const QUERY_BATCH_SIZE = 100;

	/**
	 * Redirect source pattern service.
	 */
	private Redirect_Pattern $redirect_pattern;

	/**
	 * Prevent recursive existing-content scans during status changes.
	 */
	private bool $updating_status = false;

	/**
	 * Constructor.
	 *
	 * @param Redirect_Query        $redirect_query   Redirect query service.
	 * @param Htaccess_Manager      $htaccess_manager Htaccess manager service.
	 * @param Redirect_Pattern|null $redirect_pattern Redirect source pattern service.
	 * @param Feature_Manager|null  $feature_manager  Feature manager instance.
	 */
	public function __construct(
		private Redirect_Query $redirect_query,
		private Htaccess_Manager $htaccess_manager,
		?Redirect_Pattern $redirect_pattern = null,
		private ?Feature_Manager $feature_manager = null,
	) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	/**
	 * Register WordPress hooks when redirect features are active.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		$feature_manager = $this->feature_manager ?? new Feature_Manager();
		if ( ! $feature_manager->is_active( 'manual-redirects' ) && ! $feature_manager->is_active( 'auto-redirects' ) ) {
			return;
		}

		add_action( 'transition_post_status', array( $this, 'check_for_conflicts' ), 20, 3 );
		add_action(
			'save_post_' . Redirect_Query::POST_TYPE,
			array( $this, 'check_redirect_for_existing_conflicts' ),
			30,
			2
		);
		if ( is_admin() ) {
			add_action( 'admin_notices', array( $this, 'show_random_shadow_notice' ) );
		}
	}

	/**
	 * Check if a newly published post conflicts with existing redirect sources.
	 *
	 * Fires on any post status transition. Only acts when the new status is
	 * "publish" and the post type is a public, viewable type (not the redirect
	 * CPT itself).
	 *
	 * @param mixed $new_status New post status.
	 * @param mixed $old_status Old post status.
	 * @param mixed $post       Post object.
	 * @return void
	 */
	public function check_for_conflicts( mixed $new_status, mixed $old_status, mixed $post ): void {
		unset( $old_status );

		if ( 'publish' !== $new_status || ! $post instanceof \WP_Post ) {
			return;
		}

		// Skip the redirect CPT itself.
		if ( Redirect_Query::POST_TYPE === $post->post_type ) {
			return;
		}

		// Only check public, viewable post types.
		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		$permalink = get_permalink( $post );

		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return;
		}

		$path = wp_parse_url( $permalink, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			return;
		}

		$matching_ids = $this->redirect_query->find_published_by_source( $path );

		if ( empty( $matching_ids ) ) {
			return;
		}

		foreach ( $matching_ids as $redirect_id ) {
			wp_update_post(
				array(
					'ID'          => $redirect_id,
					'post_status' => Redirect_Query::STATUS_REVIEW,
				)
			);
		}

		$this->htaccess_manager->sync();
	}

	/**
	 * Review a wildcard redirect when it matches already published content.
	 *
	 * Runs after the manual feature has saved source meta and synchronized its
	 * initial rules. Status updates trigger nested save hooks, so a guard keeps
	 * this scan from recurring.
	 *
	 * @param mixed $redirect_id Redirect post ID.
	 * @param mixed $redirect    Redirect post.
	 * @return void
	 */
	public function check_redirect_for_existing_conflicts( mixed $redirect_id, mixed $redirect ): void {
		$redirect_id = is_numeric( $redirect_id ) ? (int) $redirect_id : 0;

		if ( $redirect_id <= 0 || ! $redirect instanceof \WP_Post || $this->updating_status || 'publish' !== $redirect->post_status ) {
			return;
		}

		$raw_source = get_post_meta( $redirect_id, Redirect_Query::META_SOURCE, true );
		$source     = is_string( $raw_source ) ? $raw_source : '';

		if ( $this->shadows_random_redirect( $source ) && get_current_user_id() > 0 ) {
			set_transient(
				'pwredir_random_shadow_warning_' . get_current_user_id(),
				$this->get_random_redirect_base_path(),
				MINUTE_IN_SECONDS
			);
		}

		if ( ! $this->redirect_pattern->is_wildcard( $source ) ) {
			return;
		}

		$post_types = array_filter(
			get_post_types( array( 'public' => true ), 'names' ),
			static fn ( string $post_type ): bool => is_post_type_viewable( $post_type )
		);

		if ( empty( $post_types ) ) {
			return;
		}

		$page = 1;

		do {
			$content_posts = get_posts(
				array(
					'post_type'              => array_values( $post_types ),
					'post_status'            => 'publish',
					'posts_per_page'         => self::QUERY_BATCH_SIZE,
					'paged'                  => $page,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
				)
			);

			foreach ( $content_posts as $content_post ) {
				if ( ! $content_post instanceof \WP_Post ) {
					continue;
				}

				$permalink = get_permalink( $content_post );

				if ( ! is_string( $permalink ) || '' === $permalink ) {
					continue;
				}

				$path = wp_parse_url( $permalink, PHP_URL_PATH );

				if ( ! is_string( $path ) || ! $this->redirect_pattern->matches( $source, $path ) ) {
					continue;
				}

				$this->updating_status = true;
				try {
					wp_update_post(
						array(
							'ID'          => $redirect_id,
							'post_status' => Redirect_Query::STATUS_REVIEW,
						)
					);
				} finally {
					$this->updating_status = false;
				}

				$this->htaccess_manager->sync();
				return;
			}

			$batch_count = count( $content_posts );
			++$page;
		} while ( self::QUERY_BATCH_SIZE === $batch_count );
	}

	/**
	 * Resolve the configured WordPress `/random/` base path.
	 *
	 * @return string Root-relative path with leading and trailing slashes.
	 */
	public function get_random_redirect_base_path(): string {
		$custom_base = get_option( 'wp_random_base', '' );

		if ( is_string( $custom_base ) && '' !== trim( $custom_base, '/' ) ) {
			return '/' . trim( $custom_base, '/' ) . '/';
		}

		$base = '';
		if ( isset( $GLOBALS['wp_rewrite'] ) && $GLOBALS['wp_rewrite'] instanceof \WP_Rewrite ) {
			$base = $GLOBALS['wp_rewrite']->get_random_base();
		}

		if ( '' === trim( $base, '/' ) ) {
			$base = 'random';
		}

		return '/' . trim( $base, '/' ) . '/';
	}

	/**
	 * Determine whether a redirect source shadows WordPress core's `/random/` route.
	 *
	 * @param string $source_path Redirect source pattern.
	 * @return bool
	 */
	public function shadows_random_redirect( string $source_path ): bool {
		if ( function_exists( 'wp_is_random_content_redirect_enabled' ) && ! wp_is_random_content_redirect_enabled() ) {
			return false;
		}

		return $this->redirect_pattern->matches( $source_path, $this->get_random_redirect_base_path() );
	}

	/**
	 * Return published redirects that shadow WordPress core's `/random/` route.
	 *
	 * @return array<int, array{id: int, source: string, target: string, code: int}>
	 */
	public function get_random_shadowing_redirects(): array {
		if ( function_exists( 'wp_is_random_content_redirect_enabled' ) && ! wp_is_random_content_redirect_enabled() ) {
			return array();
		}

		$base_path = $this->get_random_redirect_base_path();

		return array_values(
			array_filter(
				$this->redirect_query->get_all_redirects(),
				fn( array $redirect ): bool => $this->redirect_pattern->matches( $redirect['source'], $base_path )
			)
		);
	}

	/**
	 * Render an admin warning when a manual redirect shadows core's active `/random/` endpoint.
	 *
	 * @return void
	 */
	public function show_random_shadow_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$base_path = '';
		$user_id   = get_current_user_id();

		if ( $user_id > 0 ) {
			$transient_key = 'pwredir_random_shadow_warning_' . $user_id;
			$saved_path    = get_transient( $transient_key );

			if ( is_string( $saved_path ) && '' !== $saved_path ) {
				delete_transient( $transient_key );
				$base_path = $saved_path;
			}
		}

		if ( '' === $base_path ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( null === $screen || ( 'edit-' . Redirect_Query::POST_TYPE !== $screen->id && Redirect_Query::POST_TYPE !== $screen->post_type ) ) {
				return;
			}

			if ( empty( $this->get_random_shadowing_redirects() ) ) {
				return;
			}

			$base_path = $this->get_random_redirect_base_path();
		}

		$settings_url = admin_url( 'tools.php#pwredir-feature-disable-random-redirect' );

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %s: random redirect endpoint path such as /random/ */
					__( 'A published redirect matches WordPress’s built-in random content endpoint (%s). Query-based ?s= searches on that URL still redirect before template redirects run unless Disable Random Redirect is active.', 'presswow-redirect' ),
					$base_path
				)
			),
			esc_url( $settings_url ),
			esc_html__( 'Manage Disable Random Redirect', 'presswow-redirect' )
		);
	}
}
