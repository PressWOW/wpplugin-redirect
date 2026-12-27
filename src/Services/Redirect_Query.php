<?php
/**
 * Redirect query service.
 *
 * Provides CPT/taxonomy registration and query helpers for redirects.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Shared service for redirect CPT operations.
 */
class Redirect_Query {

	/**
	 * Batch size for paginated redirect queries.
	 */
	private const QUERY_BATCH_SIZE = 100;

	/**
	 * Transient key storing the pre-sorted redirect lookup index.
	 */
	public const CACHE_TRANSIENT = 'pwredir_redirect_index';

	/**
	 * Lifetime in seconds for the cached redirect lookup index (24 hours).
	 */
	private const CACHE_TTL = 86400;

	/**
	 * Redirect meta keys that affect cached redirect matching.
	 *
	 * @var array<int, string>
	 */
	private const CACHE_META_KEYS = array(
		self::META_SOURCE,
		self::META_TARGET,
		self::META_CODE,
	);

	/**
	 * Redirect source pattern service.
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
	 * Redirect custom post type slug.
	 */
	public const POST_TYPE = 'pwredir_redirect';

	/**
	 * Redirect category taxonomy slug.
	 */
	public const TAXONOMY = 'pwredir_category';

	/**
	 * Meta key for the source path.
	 */
	public const META_SOURCE = '_pwredir_source_path';

	/**
	 * Meta key for the target URL.
	 */
	public const META_TARGET = '_pwredir_target_url';

	/**
	 * Meta key for the HTTP status code.
	 */
	public const META_CODE = '_pwredir_http_code';

	/**
	 * Meta key for auto-created flag.
	 */
	public const META_AUTO = '_pwredir_auto_created';

	/**
	 * Meta key storing the source post ID that triggered an auto-redirect.
	 */
	public const META_SOURCE_POST_ID = '_pwredir_source_post_id';

	/**
	 * Normalize a path by ensuring it starts with a leading slash.
	 *
	 * Full URLs (starting with http:// or https://) are returned unchanged.
	 * Relative paths get a leading slash prepended if missing.
	 *
	 * @param string $path The path or URL to normalize.
	 * @return string Normalized path.
	 */
	public static function normalize_path( string $path ): string {
		$path = trim( $path );

		if ( '' === $path ) {
			return $path;
		}

		// Full URLs are left unchanged.
		if ( 1 === preg_match( '#^https?://#i', $path ) ) {
			return $path;
		}

		// Ensure leading slash.
		if ( ! str_starts_with( $path, '/' ) ) {
			$path = '/' . $path;
		}

		return $path;
	}

	/**
	 * Register post, meta, and option hooks that invalidate the cached redirect index.
	 *
	 * @return void
	 */
	public static function register_cache_invalidation_hooks(): void {
		if ( ! function_exists( 'has_action' ) || ! function_exists( 'add_action' ) ) {
			return;
		}

		$hooks = array(
			'save_post_' . self::POST_TYPE    => array( array( self::class, 'invalidate_cache' ), 0 ),
			'deleted_post_' . self::POST_TYPE => array( array( self::class, 'invalidate_cache' ), 0 ),
			'trashed_post'                    => array( array( self::class, 'invalidate_cache_for_post_id' ), 1 ),
			'untrashed_post'                  => array( array( self::class, 'invalidate_cache_for_post_id' ), 1 ),
			'transition_post_status'          => array( array( self::class, 'invalidate_cache_for_post_status' ), 3 ),
			'added_post_meta'                 => array( array( self::class, 'invalidate_cache_for_meta' ), 4 ),
			'updated_post_meta'               => array( array( self::class, 'invalidate_cache_for_meta' ), 4 ),
			'deleted_post_meta'               => array( array( self::class, 'invalidate_cache_for_meta' ), 4 ),
			'update_option_home'              => array( array( self::class, 'invalidate_cache' ), 0 ),
			'update_option_siteurl'           => array( array( self::class, 'invalidate_cache' ), 0 ),
			'add_option_home'                 => array( array( self::class, 'invalidate_cache' ), 0 ),
			'add_option_siteurl'              => array( array( self::class, 'invalidate_cache' ), 0 ),
		);

		foreach ( $hooks as $hook => list( $callback, $accepted_args ) ) {
			if ( false === has_action( $hook, $callback ) ) {
				add_action( $hook, $callback, 5, $accepted_args );
			}
		}
	}

	/**
	 * Invalidate the cached redirect lookup index.
	 *
	 * @return void
	 */
	public static function invalidate_cache(): void {
		delete_transient( self::CACHE_TRANSIENT );
	}

	/**
	 * Invalidate the cached redirect index when a redirect post is trashed or untrashed.
	 *
	 * @param mixed $post_id Post ID passed by WordPress hook.
	 * @return void
	 */
	public static function invalidate_cache_for_post_id( mixed $post_id ): void {
		$id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $id > 0 && self::POST_TYPE === get_post_type( $id ) ) {
			self::invalidate_cache();
		}
	}

	/**
	 * Invalidate the cached redirect index when a redirect post changes status.
	 *
	 * @param mixed $new_status New post status.
	 * @param mixed $old_status Previous post status.
	 * @param mixed $post       Post object.
	 * @return void
	 */
	public static function invalidate_cache_for_post_status( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( $new_status !== $old_status && $post instanceof \WP_Post && self::POST_TYPE === $post->post_type ) {
			self::invalidate_cache();
		}
	}

	/**
	 * Invalidate the cached redirect index when relevant redirect meta changes.
	 *
	 * @param mixed $meta_id    Meta ID (or array of IDs on deleted_post_meta).
	 * @param mixed $object_id  Post ID.
	 * @param mixed $meta_key   Meta key.
	 * @param mixed $meta_value Meta value.
	 * @return void
	 */
	public static function invalidate_cache_for_meta( mixed $meta_id, mixed $object_id, mixed $meta_key, mixed $meta_value = null ): void {
		unset( $meta_id, $object_id, $meta_value );

		if ( is_string( $meta_key ) && in_array( $meta_key, self::CACHE_META_KEYS, true ) ) {
			self::invalidate_cache();
		}
	}

	/**
	 * Check whether a source path is a blocked WordPress core path.
	 *
	 * Blocks paths starting with /wp-login.php, /wp-admin, or /wp-includes
	 * to prevent redirects that would break WordPress core functionality.
	 * Comparison is case-insensitive because .htaccess rules use the [NC] flag.
	 *
	 * @param string $source_path The source path to validate.
	 * @return bool True if the path is blocked and must not be used.
	 */
	public static function is_blocked_source( string $source_path ): bool {
		return ( new Redirect_Pattern() )->is_protected_path( $source_path );
	}

	/**
	 * Custom post status slug for redirects that need review.
	 */
	public const STATUS_REVIEW = 'pwredir_review';

	/**
	 * Register the "Review" custom post status.
	 *
	 * Redirects are set to this status when a real post is published at
	 * the same URL as the redirect source. The redirect is deactivated
	 * until an admin resolves the conflict.
	 *
	 * @return void
	 */
	public function register_review_status(): void {
		register_post_status(
			self::STATUS_REVIEW,
			array(
				'label'                     => _x( 'Review', 'post status', 'presswow-redirect' ),
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of redirects needing review */
				'label_count'               => _n_noop(
					'Review <span class="count">(%s)</span>',
					'Review <span class="count">(%s)</span>',
					'presswow-redirect'
				),
			)
		);
	}

	/**
	 * Get all published redirects.
	 *
	 * @return array<int, array{id: int, source: string, target: string, code: int}>
	 */
	public function get_all_redirects(): array {
		return $this->get_cached_index()['all'];
	}

	/**
	 * Retrieve or build the cached pre-sorted redirect lookup index.
	 *
	 * @return array{
	 *     origin: string,
	 *     all: array<int, array{id: int, source: string, target: string, code: int}>,
	 *     exact: array<string, array<int, array{id: int, source: string, target: string, code: int}>>,
	 *     wildcards: array<int, array{id: int, source: string, target: string, code: int}>
	 * }
	 */
	private function get_cached_index(): array {
		self::register_cache_invalidation_hooks();

		$home       = get_option( 'home' );
		$siteurl    = get_option( 'siteurl' );
		$origin_key = ( is_string( $home ) ? $home : '' ) . "\n" . ( is_string( $siteurl ) ? $siteurl : '' );
		$cached     = get_transient( self::CACHE_TRANSIENT );

		if (
			is_array( $cached )
			&& ( $cached['origin'] ?? null ) === $origin_key
			&& is_array( $cached['all'] ?? null )
			&& is_array( $cached['exact'] ?? null )
			&& is_array( $cached['wildcards'] ?? null )
		) {
			/**
			 * Validated transient index payload.
			 *
			 * @var array{
			 *     origin: string,
			 *     all: array<int, array{id: int, source: string, target: string, code: int}>,
			 *     exact: array<string, array<int, array{id: int, source: string, target: string, code: int}>>,
			 *     wildcards: array<int, array{id: int, source: string, target: string, code: int}>
			 * } $cached
			 */
			return $cached;
		}

		$exact_list      = array();
		$exact_map       = array();
		$wildcards       = array();
		$redirect_target = new Redirect_Target();
		$page            = 1;

		do {
			$batch_ids = get_posts(
				array(
					'post_type'              => self::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => self::QUERY_BATCH_SIZE,
					'paged'                  => $page,
					'no_found_rows'          => true,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'update_post_term_cache' => false,
					'cache_results'          => false,
				)
			);

			$int_ids = array();
			foreach ( $batch_ids as $batch_item ) {
				if ( is_numeric( $batch_item ) ) {
					$int_id = (int) $batch_item;
					if ( $int_id > 0 ) {
						$int_ids[] = $int_id;
					}
				}
			}

			if ( array() !== $int_ids ) {
				update_postmeta_cache( $int_ids );
			}

			foreach ( $int_ids as $post_id ) {
				$raw_source = get_post_meta( $post_id, self::META_SOURCE, true );
				$raw_target = get_post_meta( $post_id, self::META_TARGET, true );
				$raw_code   = get_post_meta( $post_id, self::META_CODE, true );

				$source = is_string( $raw_source ) ? $raw_source : '';
				if ( '' === $source ) {
					continue;
				}

				$target = is_string( $raw_target ) ? $raw_target : '';
				$code   = is_numeric( $raw_code ) ? (int) $raw_code : 0;

				$entry = array(
					'id'     => $post_id,
					'source' => $source,
					'target' => $redirect_target->normalize( $target ),
					'code'   => 0 !== $code ? $code : 301,
				);

				if ( $this->redirect_pattern->is_wildcard( $source ) ) {
					$wildcards[] = $entry;
					continue;
				}

				$exact_list[] = $entry;

				if ( ! $this->redirect_pattern->is_absolute_url( $source ) ) {
					$exact_key = $this->exact_match_key( $source );
					if ( '' !== $exact_key ) {
						$exact_map[ $exact_key ][] = $entry;
					}
				}
			}

			$batch_count = count( $batch_ids );
			++$page;
		} while ( self::QUERY_BATCH_SIZE === $batch_count );

		usort(
			$wildcards,
			function ( array $left, array $right ): int {
				$comparison = $this->redirect_pattern->specificity( $right['source'] )
					<=> $this->redirect_pattern->specificity( $left['source'] );

				if ( 0 !== $comparison ) {
					return $comparison;
				}

				return $left['id'] <=> $right['id'];
			}
		);

		$index = array(
			'origin'    => $origin_key,
			'all'       => array_merge( $exact_list, $wildcards ),
			'exact'     => $exact_map,
			'wildcards' => $wildcards,
		);

		set_transient( self::CACHE_TRANSIENT, $index, self::CACHE_TTL );

		return $index;
	}

	/**
	 * Build a case- and trailing-slash-normalized lookup key for exact paths.
	 *
	 * @param string $path Source or request path.
	 * @return string Lowercase normalized key without trailing slash, or empty string.
	 */
	private function exact_match_key( string $path ): string {
		$normalized = $this->redirect_pattern->normalize( $path );

		if ( '' === $normalized || '/' === $normalized ) {
			return '';
		}

		$trimmed = rtrim( $normalized, '/' );
		if ( '' === $trimmed ) {
			return '';
		}

		return mb_strtolower( $trimmed, 'UTF-8' );
	}

	/**
	 * Build a normalized comparison key for redirect targets.
	 *
	 * Normalizes local origins, trailing slashes, and path casing while keeping
	 * external hosts, query strings, and fragments distinct.
	 *
	 * @param string          $url             Target URL or path.
	 * @param Redirect_Target $redirect_target Origin normalizer.
	 * @return string Normalized target comparison key.
	 */
	private function target_comparison_key( string $url, Redirect_Target $redirect_target ): string {
		$normalized = $redirect_target->normalize( self::normalize_path( $url ) );
		if ( '' === $normalized ) {
			return '';
		}

		$parts = wp_parse_url( $normalized );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		$origin = '';
		if ( ! empty( $parts['host'] ) ) {
			$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'http';
			$origin = $scheme . '://' . strtolower( $parts['host'] )
			. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		}

		$path = $parts['path'] ?? '/';
		$path = '/' === $path ? '/' : $this->redirect_pattern->normalize( $path );
		if ( '/' !== $path && '' !== $path ) {
			$trimmed = rtrim( $path, '/' );
			$path    = '' === $trimmed ? '/' : mb_strtolower( $trimmed, 'UTF-8' );
		}

		$query    = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';
		$fragment = isset( $parts['fragment'] ) && '' !== $parts['fragment'] ? '#' . $parts['fragment'] : '';

		return $origin . $path . $query . $fragment;
	}

	/**
	 * Create a redirect CPT entry.
	 *
	 * @param string $source_path  The source path to redirect from.
	 * @param string $target_url   The target URL to redirect to.
	 * @param int    $http_code    HTTP status code (default 301).
	 * @param bool   $auto_created Whether this redirect was auto-created.
	 * @param int    $category_id  Taxonomy term ID to assign (0 = none).
	 * @return int|\WP_Error Post ID on success, WP_Error on failure.
	 */
	public function create_redirect(
		string $source_path,
		string $target_url,
		int $http_code = 301,
		bool $auto_created = false,
		int $category_id = 0,
	): int|\WP_Error {
		if ( $this->redirect_pattern->is_absolute_url( $source_path ) ) {
			return new \WP_Error(
				'pwredir_invalid_source',
				__( 'Source Path must be a path beginning with /, not a full URL.', 'presswow-redirect' )
			);
		}

		$source_path = self::normalize_path( $source_path );
		$target_url  = self::normalize_path( $target_url );

		if ( $this->redirect_pattern->is_protected_path( $source_path ) ) {
			return new \WP_Error(
				'pwredir_blocked_source',
				__( 'Redirects from WordPress core paths (wp-login.php, wp-admin, wp-includes) are not allowed.', 'presswow-redirect' )
			);
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => wp_slash( $source_path ),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, self::META_SOURCE, wp_slash( sanitize_text_field( $source_path ) ) );

		// Use esc_url_raw for full URLs, keep relative paths as-is.
		if ( 1 === preg_match( '#^https?://#i', $target_url ) ) {
			$target_url = esc_url_raw( $target_url );
		} else {
			$target_url = sanitize_text_field( $target_url );
		}
		update_post_meta( $post_id, self::META_TARGET, wp_slash( $target_url ) );
		update_post_meta( $post_id, self::META_CODE, $http_code );
		update_post_meta( $post_id, self::META_AUTO, $auto_created ? '1' : '0' );

		if ( $category_id > 0 ) {
			wp_set_post_terms( $post_id, array( $category_id ), self::TAXONOMY );
		}

		self::invalidate_cache();

		return $post_id;
	}

	/**
	 * Update all redirects whose target matches the old URL to point to the new URL.
	 *
	 * This prevents redirect chains. For example, if /foo -> /bar exists and
	 * /bar is renamed to /baz, this updates /foo to point directly to /baz.
	 *
	 * @param string $old_target The old target URL or path to match.
	 * @param string $new_target The new target URL or path to set.
	 * @return int Number of redirects updated.
	 */
	public function update_targets( string $old_target, string $new_target ): int {
		$redirect_target = new Redirect_Target();
		$old_key         = $this->target_comparison_key( $old_target, $redirect_target );

		if ( '' === $old_key ) {
			return 0;
		}

		$post_ids = array();
		foreach ( $this->get_all_redirects() as $redirect ) {
			if ( $this->target_comparison_key( $redirect['target'], $redirect_target ) === $old_key ) {
				$post_ids[] = $redirect['id'];
			}
		}

		if ( array() === $post_ids ) {
			return 0;
		}

		$new_normalized   = self::normalize_path( $new_target );
		$sanitized_target = 1 === preg_match( '#^https?://#i', $new_normalized )
		? esc_url_raw( $new_normalized )
		: sanitize_text_field( $new_normalized );

		foreach ( $post_ids as $post_id ) {
			update_post_meta( $post_id, self::META_TARGET, wp_slash( $sanitized_target ) );
		}

		self::invalidate_cache();

		return count( $post_ids );
	}

	/**
	 * Check if a redirect exists for a given source path.
	 *
	 * @param string $source_path The source path to check.
	 * @return bool True if a redirect exists.
	 */
	public function redirect_exists( string $source_path ): bool {
		if ( $this->redirect_pattern->is_absolute_url( $source_path ) ) {
			return false;
		}

		$normalized = $this->redirect_pattern->normalize( $source_path );
		if ( '' === $normalized || '/' === $normalized ) {
			return false;
		}

		$index = $this->get_cached_index();

		if ( ! $this->redirect_pattern->is_wildcard( $source_path ) ) {
			$exact_key = $this->exact_match_key( $source_path );
			return '' !== $exact_key && isset( $index['exact'][ $exact_key ] );
		}

		$normalized_lower = mb_strtolower( $normalized, 'UTF-8' );
		foreach ( $index['wildcards'] as $redirect ) {
			if ( mb_strtolower( $this->redirect_pattern->normalize( $redirect['source'] ), 'UTF-8' ) === $normalized_lower ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Find published redirects whose source path matches a given path.
	 *
	 * Matches with and without trailing slash to catch both variants.
	 *
	 * @param string $path The path to search for (e.g. /about-us).
	 * @return array<int> Post IDs of matching redirects.
	 */
	public function find_published_by_source( string $path ): array {
		$normalized = $this->redirect_pattern->normalize( $path );
		if ( '' === $normalized || '/' === $normalized ) {
			return array();
		}

		$index        = $this->get_cached_index();
		$matching_ids = array();

		$exact_key = $this->exact_match_key( $path );
		if ( '' !== $exact_key && isset( $index['exact'][ $exact_key ] ) ) {
			foreach ( $index['exact'][ $exact_key ] as $redirect ) {
				$matching_ids[] = $redirect['id'];
			}
		}

		foreach ( $index['wildcards'] as $redirect ) {
			if ( $this->redirect_pattern->matches( $redirect['source'], $path ) ) {
				$matching_ids[] = $redirect['id'];
			}
		}

		return $matching_ids;
	}

	/**
	 * Find the first ordered published redirect that matches a request path.
	 *
	 * @param string $request_path Request path without its query string.
	 * @return array{id: int, source: string, target: string, code: int}|null
	 */
	public function match_path( string $request_path ): ?array {
		$normalized = $this->redirect_pattern->normalize( $request_path );
		if ( '' === $normalized || '/' === $normalized || $this->redirect_pattern->is_protected_path( $request_path ) ) {
			return null;
		}

		$index     = $this->get_cached_index();
		$exact_key = $this->exact_match_key( $request_path );

		if ( '' !== $exact_key && isset( $index['exact'][ $exact_key ][0] ) ) {
			return $index['exact'][ $exact_key ][0];
		}

		foreach ( $index['wildcards'] as $redirect ) {
			if ( $this->redirect_pattern->matches( $redirect['source'], $request_path ) ) {
				return $redirect;
			}
		}

		return null;
	}
}
