<?php
/**
 * Conflict monitor service.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

use PressWOW\Redirect\Admin\Feature_Manager;

/**
 * Monitors post saves for redirect source conflicts and `/random/` shadowing.
 */
class Conflict_Monitor {

	private const QUERY_BATCH_SIZE = 100;

	private Redirect_Pattern $redirect_pattern;
	private bool $updating_status = false;

	public function __construct(
		private Redirect_Query $redirect_query,
		private Htaccess_Manager $htaccess_manager,
		?Redirect_Pattern $redirect_pattern = null,
		private ?Feature_Manager $feature_manager = null,
	) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	public function register_hooks(): void {
		$feature_manager = $this->feature_manager ?? new Feature_Manager();
		if ( ! $feature_manager->is_active( 'manual-redirects' ) && ! $feature_manager->is_active( 'auto-redirects' ) ) {
			return;
		}

		add_action( 'transition_post_status', array( $this, 'check_for_conflicts' ), 20, 3 );
		add_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $this, 'check_redirect_for_existing_conflicts' ), 30, 2 );

		if ( is_admin() ) {
			add_action( 'admin_notices', array( $this, 'show_random_shadow_notice' ) );
		}
	}

	public function check_for_conflicts( mixed $new_status, mixed $old_status, mixed $post ): void {
		unset( $old_status );

		if ( 'publish' !== $new_status || ! $post instanceof \WP_Post || Redirect_Query::POST_TYPE === $post->post_type || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		$permalink = get_permalink( $post );
		$path      = is_string( $permalink ) ? wp_parse_url( $permalink, PHP_URL_PATH ) : null;
		if ( ! is_string( $path ) || '' === $path ) {
			return;
		}

		$matching_ids = $this->redirect_query->find_published_by_source( $path );
		if ( array() === $matching_ids ) {
			return;
		}

		$this->htaccess_manager->batch(
			static function () use ( $matching_ids ): void {
				foreach ( $matching_ids as $redirect_id ) {
					wp_update_post(
						array(
							'ID'          => $redirect_id,
							'post_status' => Redirect_Query::STATUS_REVIEW,
						)
					);
				}
			}
		);
	}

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

		$post_types = array_values(
			array_filter(
				get_post_types( array( 'public' => true ), 'names' ),
				static fn ( string $post_type ): bool => is_post_type_viewable( $post_type )
			)
		);

		if ( array() === $post_types ) {
			return;
		}

		$regex = $this->redirect_pattern->compile_regex( $this->redirect_pattern->normalize( $source ) );
		$page  = 1;

		do {
			$content_posts = get_posts(
				array(
					'post_type'              => $post_types,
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
				$path      = is_string( $permalink ) ? wp_parse_url( $permalink, PHP_URL_PATH ) : null;
				if ( ! is_string( $path ) ) {
					continue;
				}

				$normalized = $this->redirect_pattern->normalize( $path );
				if ( '' === $normalized || '/' === $normalized || 1 !== preg_match( $regex, $normalized ) ) {
					continue;
				}

				$this->updating_status = true;
				try {
					$this->htaccess_manager->batch(
						static function () use ( $redirect_id ): void {
							wp_update_post(
								array(
									'ID'          => $redirect_id,
									'post_status' => Redirect_Query::STATUS_REVIEW,
								)
							);
						}
					);
				} finally {
					$this->updating_status = false;
				}
				return;
			}

			$batch_count = count( $content_posts );
			++$page;
		} while ( self::QUERY_BATCH_SIZE === $batch_count );
	}

	public function get_random_redirect_base_path(): string {
		$custom_base = get_option( 'wp_random_base', '' );
		if ( is_string( $custom_base ) && '' !== trim( $custom_base, '/' ) ) {
			return '/' . trim( $custom_base, '/' ) . '/';
		}

		$base = isset( $GLOBALS['wp_rewrite'] ) && $GLOBALS['wp_rewrite'] instanceof \WP_Rewrite
		? trim( $GLOBALS['wp_rewrite']->get_random_base(), '/' )
		: '';

		return '/' . ( '' !== $base ? $base : 'random' ) . '/';
	}

	public function shadows_random_redirect( string $source_path ): bool {
		return wp_is_random_content_redirect_enabled()
		&& $this->redirect_pattern->matches( $source_path, $this->get_random_redirect_base_path() );
	}

	/**
	 * @return array<int, array{id: int, source: string, target: string, code: int, auto: bool}>
	 */
	public function get_random_shadowing_redirects(): array {
		if ( ! wp_is_random_content_redirect_enabled() ) {
			return array();
		}

		$base_path = $this->get_random_redirect_base_path();

		return array_values(
			array_filter(
				$this->redirect_query->get_all_redirects(),
				fn ( array $redirect ): bool => $this->redirect_pattern->matches( $redirect['source'], $base_path )
			)
		);
	}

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
			$screen = get_current_screen();
			if ( null === $screen || ( 'edit-' . Redirect_Query::POST_TYPE !== $screen->id && Redirect_Query::POST_TYPE !== $screen->post_type ) ) {
				return;
			}

			if ( array() === $this->get_random_shadowing_redirects() ) {
				return;
			}

			$base_path = $this->get_random_redirect_base_path();
		}

		$message = sprintf(
			'%s <a href="%s">%s</a>',
			esc_html(
				sprintf(
					/* translators: %s: random redirect endpoint path such as /random/ */
					__( 'A published redirect matches WordPress’s built-in random content endpoint (%s). Query-based ?s= searches on that URL still redirect before template redirects run unless Disable Random Redirect is active.', 'presswow-redirect' ),
					$base_path
				)
			),
			esc_url( admin_url( 'tools.php#pwredir-feature-disable-random-redirect' ) ),
			esc_html__( 'Manage Disable Random Redirect', 'presswow-redirect' )
		);

		wp_admin_notice(
			$message,
			array(
				'type'        => 'warning',
				'dismissible' => true,
			)
		);
	}
}
