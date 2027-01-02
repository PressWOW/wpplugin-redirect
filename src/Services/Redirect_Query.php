<?php
/**
 * Redirect query service.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Shared service for redirect CPT queries, matching, and cache invalidation.
 *
 * @phpstan-type RedirectEntry array{id: int, source: string, target: string, code: int, auto: bool}
 * @phpstan-type RedirectIndex array{
 *     origin: string,
 *     exact: array<int, RedirectEntry>,
 *     exact_map: array<string, array<int, int>>,
 *     wildcards: array<int, RedirectEntry>,
 *     patterns: array<int, string>
 * }
 */
class Redirect_Query {

	public const CACHE_TRANSIENT     = 'pwredir_redirect_index';
	public const POST_TYPE           = 'pwredir_redirect';
	public const TAXONOMY            = 'pwredir_category';
	public const STATUS_REVIEW       = 'pwredir_review';
	public const META_SOURCE         = '_pwredir_source_path';
	public const META_TARGET         = '_pwredir_target_url';
	public const META_CODE           = '_pwredir_http_code';
	public const META_AUTO           = '_pwredir_auto_created';
	public const META_SOURCE_POST_ID = '_pwredir_source_post_id';

	private const CACHE_TTL = 86400;

	/** @var array<int, string> */
	private const CACHE_META_KEYS = array(
		self::META_SOURCE,
		self::META_TARGET,
		self::META_CODE,
		self::META_AUTO,
	);

	/** @var RedirectIndex|null */
	private static ?array $index_cache   = null;
	private static int $index_cache_blog = 0;

	private Redirect_Pattern $redirect_pattern;

	public function __construct( ?Redirect_Pattern $redirect_pattern = null ) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	/**
	 * Ensure a relative path starts with `/`, leaving full HTTP(S) URLs intact.
	 */
	public static function normalize_path( string $path ): string {
		$path = trim( $path );
		if ( '' === $path || 1 === preg_match( '#^https?://#i', $path ) ) {
			return $path;
		}

		return str_starts_with( $path, '/' ) ? $path : '/' . $path;
	}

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
			'deleted_transient'               => array( array( self::class, 'invalidate_memory_on_transient_delete' ), 1 ),
			'switch_blog'                     => array( array( self::class, 'clear_memory_cache' ), 0 ),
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

	public static function clear_memory_cache(): void {
		self::$index_cache      = null;
		self::$index_cache_blog = 0;
	}

	public static function invalidate_cache(): void {
		self::clear_memory_cache();
		delete_transient( self::CACHE_TRANSIENT );
	}

	public static function invalidate_memory_on_transient_delete( mixed $transient ): void {
		if ( self::CACHE_TRANSIENT === $transient ) {
			self::clear_memory_cache();
		}
	}

	public static function invalidate_cache_for_post_id( mixed $post_id ): void {
		$id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $id > 0 && self::POST_TYPE === get_post_type( $id ) ) {
			self::invalidate_cache();
		}
	}

	public static function invalidate_cache_for_post_status( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( $new_status !== $old_status && $post instanceof \WP_Post && self::POST_TYPE === $post->post_type ) {
			self::invalidate_cache();
		}
	}

	public static function invalidate_cache_for_meta( mixed $meta_id, mixed $object_id, mixed $meta_key, mixed $meta_value = null ): void {
		unset( $meta_id, $object_id, $meta_value );

		if ( is_string( $meta_key ) && in_array( $meta_key, self::CACHE_META_KEYS, true ) ) {
			self::invalidate_cache();
		}
	}

	public static function is_blocked_source( string $source_path ): bool {
		return ( new Redirect_Pattern() )->is_protected_path( $source_path );
	}

	/**
	 * Build a prefilled "Create Redirect" admin URL for a logged or current 404 request URI.
	 *
	 * Returns null when the URI has no redirectable path (empty, root `/`, or protected WordPress core prefix).
	 */
	public static function create_redirect_url( string $request_uri ): ?string {
		$path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return null;
		}

		$pattern    = new Redirect_Pattern();
		$normalized = $pattern->normalize( $path );
		if ( '' === $normalized || '' === trim( $normalized, '/' ) || $pattern->is_protected_path( $path ) ) {
			return null;
		}

		return add_query_arg(
			array(
				'post_type'   => self::POST_TYPE,
				'source_path' => self::normalize_path( $path ),
			),
			admin_url( 'post-new.php' )
		);
	}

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
	 * @return array<int, RedirectEntry>
	 */
	public function get_all_redirects(): array {
		$index = $this->get_cached_index();

		return array_merge( $index['exact'], $index['wildcards'] );
	}

	/**
	 * @return RedirectIndex
	 */
	private function get_cached_index(): array {
		self::register_cache_invalidation_hooks();

		$blog_id    = get_current_blog_id();
		$home       = get_option( 'home' );
		$siteurl    = get_option( 'siteurl' );
		$origin_key = ( is_string( $home ) ? $home : '' ) . "\n" . ( is_string( $siteurl ) ? $siteurl : '' );

		if ( null !== self::$index_cache && self::$index_cache_blog === $blog_id && self::$index_cache['origin'] === $origin_key ) {
			return self::$index_cache;
		}

		$cached = get_transient( self::CACHE_TRANSIENT );
		if (
			is_array( $cached )
			&& ( $cached['origin'] ?? null ) === $origin_key
			&& is_array( $cached['exact'] ?? null )
			&& is_array( $cached['exact_map'] ?? null )
			&& is_array( $cached['wildcards'] ?? null )
			&& is_array( $cached['patterns'] ?? null )
		) {
			/** @var RedirectIndex $cached */
			self::$index_cache      = $cached;
			self::$index_cache_blog = $blog_id;
			return $cached;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in transient and static request cache.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, pm.meta_key, pm.meta_value
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
				WHERE p.post_type = %s
					AND p.post_status = 'publish'
					AND pm.meta_key IN ( %s, %s, %s, %s )
				ORDER BY p.ID ASC, pm.meta_id ASC",
				self::POST_TYPE,
				self::META_SOURCE,
				self::META_TARGET,
				self::META_CODE,
				self::META_AUTO
			)
		);

		$by_post = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$post_id                            = (int) $row->ID;
			$meta_key                           = (string) $row->meta_key;
			$by_post[ $post_id ][ $meta_key ] ??= (string) $row->meta_value;
		}

		$exact           = array();
		$exact_map       = array();
		$wildcards       = array();
		$redirect_target = new Redirect_Target(
			is_string( $home ) ? $home : '',
			is_string( $siteurl ) ? $siteurl : ''
		);

		foreach ( $by_post as $post_id => $meta ) {
			$source = $meta[ self::META_SOURCE ] ?? '';
			if ( '' === $source ) {
				continue;
			}

			$raw_code = $meta[ self::META_CODE ] ?? '';
			$code     = is_numeric( $raw_code ) ? (int) $raw_code : 0;
			$entry    = array(
				'id'     => $post_id,
				'source' => $source,
				'target' => $redirect_target->normalize( $meta[ self::META_TARGET ] ?? '' ),
				'code'   => 0 !== $code ? $code : 301,
				'auto'   => '1' === ( $meta[ self::META_AUTO ] ?? '' ),
			);

			if ( $this->redirect_pattern->is_wildcard( $source ) ) {
				$wildcards[] = $entry;
				continue;
			}

			$exact_idx = count( $exact );
			$exact[]   = $entry;

			if ( ! $this->redirect_pattern->is_absolute_url( $source ) ) {
				$exact_key = $this->redirect_pattern->exact_key( $this->redirect_pattern->normalize( $source ) );
				if ( '' !== $exact_key ) {
					$exact_map[ $exact_key ][] = $exact_idx;
				}
			}
		}

		usort(
			$wildcards,
			function ( array $left, array $right ): int {
				$comparison = $this->redirect_pattern->specificity( $right['source'] ) <=> $this->redirect_pattern->specificity( $left['source'] );

				return 0 !== $comparison ? $comparison : ( $left['id'] <=> $right['id'] );
			}
		);

		$patterns = array_map(
			fn ( array $entry ): string => $this->redirect_pattern->compile_regex( $this->redirect_pattern->normalize( $entry['source'] ) ),
			$wildcards
		);

		$index = array(
			'origin'    => $origin_key,
			'exact'     => $exact,
			'exact_map' => $exact_map,
			'wildcards' => $wildcards,
			'patterns'  => $patterns,
		);

		self::$index_cache      = $index;
		self::$index_cache_blog = $blog_id;
		set_transient( self::CACHE_TRANSIENT, $index, self::CACHE_TTL );

		return $index;
	}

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
		if ( '/' !== $path ) {
			$key  = $this->redirect_pattern->exact_key( $this->redirect_pattern->normalize( $path ) );
			$path = '' === $key ? '/' : $key;
		}

		$query    = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';
		$fragment = isset( $parts['fragment'] ) && '' !== $parts['fragment'] ? '#' . $parts['fragment'] : '';

		return $origin . $path . $query . $fragment;
	}

	public function create_redirect(
		string $source_path,
		string $target_url,
		int $http_code = 301,
		bool $auto_created = false,
		int $category_id = 0,
		int $source_post_id = 0,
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

		$sanitized_target = $this->redirect_pattern->is_absolute_url( $target_url )
		? esc_url_raw( $target_url )
		: sanitize_text_field( $target_url );

		$meta_input = array(
			self::META_SOURCE => wp_slash( sanitize_text_field( $source_path ) ),
			self::META_TARGET => wp_slash( $sanitized_target ),
			self::META_CODE   => $http_code,
			self::META_AUTO   => $auto_created ? '1' : '0',
		);

		if ( $source_post_id > 0 ) {
			$meta_input[ self::META_SOURCE_POST_ID ] = $source_post_id;
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => wp_slash( $source_path ),
				'meta_input'  => $meta_input,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( $category_id > 0 ) {
			wp_set_post_terms( $post_id, array( $category_id ), self::TAXONOMY );
		}

		self::invalidate_cache();

		return $post_id;
	}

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
		$sanitized_target = $this->redirect_pattern->is_absolute_url( $new_normalized )
		? esc_url_raw( $new_normalized )
		: sanitize_text_field( $new_normalized );

		foreach ( $post_ids as $post_id ) {
			update_post_meta( $post_id, self::META_TARGET, wp_slash( $sanitized_target ) );
		}

		self::invalidate_cache();

		return count( $post_ids );
	}

	public function redirect_exists( string $source_path ): bool {
		if ( $this->redirect_pattern->is_absolute_url( $source_path ) ) {
			return false;
		}

		$normalized = $this->redirect_pattern->normalize( $source_path );
		if ( '' === $normalized || '/' === $normalized ) {
			return false;
		}

		$index = $this->get_cached_index();

		if ( ! str_contains( $normalized, '*' ) ) {
			$exact_key = $this->redirect_pattern->exact_key( $normalized );
			return '' !== $exact_key && isset( $index['exact_map'][ $exact_key ] );
		}

		$normalized_lower = mb_strtolower( $normalized, 'UTF-8' );

		return array_any(
			$index['wildcards'],
			fn ( array $redirect ): bool => mb_strtolower( $this->redirect_pattern->normalize( $redirect['source'] ), 'UTF-8' ) === $normalized_lower
		);
	}

	/**
	 * @return array<int, int>
	 */
	public function find_published_by_source( string $path ): array {
		$normalized = $this->redirect_pattern->normalize( $path );
		if ( '' === $normalized || '/' === $normalized ) {
			return array();
		}

		$index        = $this->get_cached_index();
		$matching_ids = array();
		$exact_key    = $this->redirect_pattern->exact_key( $normalized );

		if ( '' !== $exact_key && isset( $index['exact_map'][ $exact_key ] ) ) {
			foreach ( $index['exact_map'][ $exact_key ] as $exact_idx ) {
				$matching_ids[] = $index['exact'][ $exact_idx ]['id'];
			}
		}

		foreach ( $index['patterns'] as $i => $pattern ) {
			if ( 1 === preg_match( $pattern, $normalized ) ) {
				$matching_ids[] = $index['wildcards'][ $i ]['id'];
			}
		}

		return $matching_ids;
	}

	/**
	 * @return RedirectEntry|null
	 */
	public function match_path( string $request_path ): ?array {
		$normalized = $this->redirect_pattern->normalize( $request_path );
		if ( '' === $normalized || '/' === $normalized || $this->redirect_pattern->is_protected_path( $request_path ) ) {
			return null;
		}

		$index     = $this->get_cached_index();
		$exact_key = $this->redirect_pattern->exact_key( $normalized );

		if ( '' !== $exact_key && isset( $index['exact_map'][ $exact_key ][0] ) ) {
			return $index['exact'][ $index['exact_map'][ $exact_key ][0] ];
		}

		foreach ( $index['patterns'] as $i => $pattern ) {
			if ( 1 === preg_match( $pattern, $normalized ) ) {
				return $index['wildcards'][ $i ];
			}
		}

		return null;
	}
}
