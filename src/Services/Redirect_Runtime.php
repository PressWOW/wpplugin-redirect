<?php
/**
 * Shared redirect runtime for manual and automatic redirects.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Admin\Redirect_Admin_Screen;
use PressWOW\Redirect\PostTypes\Redirect_Post_Type;
use PressWOW\Redirect\Taxonomies\Redirect_Category_Taxonomy;

/**
 * Registers shared redirect CPT, admin UI, PHP fallback matching, and `.htaccess` sync hooks.
 */
final class Redirect_Runtime {

	/** @var list<string> */
	public const FEATURE_SLUGS = array(
		'manual-redirects',
		'auto-redirects',
	);

	private Redirect_Pattern $redirect_pattern;

	public function __construct(
		private Redirect_Query $redirect_query,
		private Htaccess_Manager $htaccess_manager,
		?Redirect_Pattern $redirect_pattern = null,
		private ?Feature_Manager $feature_manager = null,
	) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	public static function is_enabled( Feature_Manager $feature_manager ): bool {
		return self::has_redirect_slug( $feature_manager->get_active_slugs() );
	}

	/**
	 * @param array<mixed> $slugs Active feature slugs.
	 */
	public static function has_redirect_slug( array $slugs ): bool {
		return array_any(
			self::FEATURE_SLUGS,
			static fn ( string $slug ): bool => in_array( $slug, $slugs, true )
		);
	}

	public function register_hooks(): void {
		$feature_manager = $this->feature_manager ?? new Feature_Manager();
		if ( ! self::is_enabled( $feature_manager ) ) {
			return;
		}

		( new Redirect_Category_Taxonomy() )->register_hooks();
		( new Redirect_Post_Type() )->register_hooks();

		// Priority 1: before trailing-segment (5) and 404-log (10).
		add_action( 'template_redirect', array( $this, 'match_request' ), 1 );

		// Priority 20 on save_post: runs after save_meta_boxes (10).
		add_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $this, 'sync_htaccess' ), 20 );
		add_action( 'deleted_post_' . Redirect_Query::POST_TYPE, array( $this, 'sync_htaccess_on_deleted_redirect' ), 10, 2 );
		add_action( 'trashed_post', array( $this, 'sync_htaccess_on_status_change' ) );
		add_action( 'untrashed_post', array( $this, 'sync_htaccess_on_status_change' ) );
		add_action( 'transition_post_status', array( $this, 'sync_htaccess_on_scheduled_publish' ), 10, 3 );
		add_action( 'update_option_home', array( $this->htaccess_manager, 'sync' ) );
		add_action( 'update_option_siteurl', array( $this->htaccess_manager, 'sync' ) );

		if ( is_admin() ) {
			( new Redirect_Admin_Screen( $this->redirect_pattern ) )->register_hooks();
		}
	}

	/**
	 * Sync `.htaccess` when redirect serving turns on and clear it when the last redirect feature turns off.
	 *
	 * @param array<mixed> $old_slugs Previous active feature slugs.
	 * @param array<mixed> $new_slugs Updated active feature slugs.
	 */
	public function sync_htaccess_on_feature_toggle( array $old_slugs, array $new_slugs ): void {
		$had_redirects = self::has_redirect_slug( $old_slugs );
		$has_redirects = self::has_redirect_slug( $new_slugs );

		if ( ! $had_redirects && $has_redirects ) {
			$this->htaccess_manager->sync();
		} elseif ( $had_redirects && ! $has_redirects ) {
			$this->htaccess_manager->clear();
		}
	}

	public function match_request(): void {
		$raw_uri     = $_SERVER['REQUEST_URI'] ?? '';
		$request_uri = is_string( $raw_uri ) ? wp_unslash( $raw_uri ) : '';
		if ( '' === $request_uri || '/' === $request_uri ) {
			return;
		}

		$parts        = explode( '?', $request_uri, 2 );
		$path         = $parts[0];
		$query_string = $parts[1] ?? '';

		$redirect = $this->redirect_query->match_path( $path );
		if ( null === $redirect || '' === $redirect['target'] ) {
			return;
		}

		$target_url = $redirect['target'];
		if ( '' !== $query_string ) {
			$target_url = $this->append_query_string( $target_url, $query_string );
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirect rules may intentionally target external URLs.
		wp_redirect( $target_url, $redirect['code'], 'PressWOW Redirect' );
		exit;
	}

	private function append_query_string( string $target_url, string $query_string ): string {
		$fragment = '';
		if ( str_contains( $target_url, '#' ) ) {
			list( $target_url, $fragment ) = explode( '#', $target_url, 2 );
			$fragment                      = '#' . $fragment;
		}

		return $target_url . ( str_contains( $target_url, '?' ) ? '&' : '?' ) . $query_string . $fragment;
	}

	public function sync_htaccess( mixed $post_id ): void {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id <= 0 || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$this->htaccess_manager->sync();
	}

	public function sync_htaccess_on_status_change( mixed $post_id ): void {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id > 0 && Redirect_Query::POST_TYPE === get_post_type( $post_id ) ) {
			$this->htaccess_manager->sync();
		}
	}

	public function sync_htaccess_on_deleted_redirect( mixed $post_id = 0, mixed $post = null ): void {
		unset( $post_id, $post );
		$this->htaccess_manager->sync();
	}

	public function sync_htaccess_on_scheduled_publish( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( $post instanceof \WP_Post && Redirect_Query::POST_TYPE === $post->post_type && 'publish' === $new_status && 'future' === $old_status ) {
			$this->htaccess_manager->sync();
		}
	}
}
