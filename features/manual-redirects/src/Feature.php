<?php
/**
 * Manual Redirects feature.
 *
 * Registers the redirect CPT and taxonomy, evaluates PHP fallback matches,
 * exposes the 404 Toolbar shortcut, and syncs rules to .htaccess on changes.
 *
 * @package PressWOW\Redirect\Features\ManualRedirects
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\ManualRedirects;

use PressWOW\Redirect\Admin\Redirect_Admin_Screen;
use PressWOW\Redirect\Contracts\Admin_Feature_Interface;
use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\PostTypes\Redirect_Post_Type;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Pattern;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Taxonomies\Redirect_Category_Taxonomy;

/**
 * Manual Redirects feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Option name recording the current Apache target-rule migration state.
	 */
	private const TARGET_RULES_VERSION_OPTION = 'pwredir_target_rules_version';

	/**
	 * Prefix for hashed Apache target-rule migration stamps.
	 */
	private const TARGET_RULES_VERSION_PREFIX = '2:';

	/**
	 * Redirect query service.
	 *
	 * @var Redirect_Query
	 */
	private Redirect_Query $redirect_query;

	/**
	 * Redirect source pattern service.
	 *
	 * @var Redirect_Pattern
	 */
	private Redirect_Pattern $redirect_pattern;

	/**
	 * Htaccess manager service.
	 *
	 * @var Htaccess_Manager
	 */
	private Htaccess_Manager $htaccess_manager;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->redirect_pattern = new Redirect_Pattern();
		$this->redirect_query   = new Redirect_Query( $this->redirect_pattern );
		$this->htaccess_manager = new Htaccess_Manager( $this->redirect_query, $this->redirect_pattern );
	}

	/**
	 * Register WordPress hooks.
	 *
	 * Called on both admin and frontend for active features.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// Register CPT and taxonomy on init.
		( new Redirect_Category_Taxonomy() )->register_hooks();
		( new Redirect_Post_Type() )->register_hooks();

		// PHP-level redirect matching (priority 1: before trailing-segment at 5, 404-log at 10).
		// Works on all servers including nginx where .htaccess is ignored.
		add_action( 'template_redirect', array( $this, 'match_request' ), 1 );

		// Offer authorized users a direct path from a frontend 404 to the redirect form.
		add_action( 'admin_bar_menu', array( $this, 'add_404_toolbar_node' ), 100 );

		// Sync .htaccess when redirects change (priority 20: must run after save_meta_boxes at 10).
		add_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $this, 'sync_htaccess' ), 20 );
		add_action( 'deleted_post_' . Redirect_Query::POST_TYPE, array( $this, 'sync_htaccess_on_deleted_redirect' ), 10, 2 );
		add_action( 'trashed_post', array( $this, 'sync_htaccess_on_status_change' ) );
		add_action( 'untrashed_post', array( $this, 'sync_htaccess_on_status_change' ) );

		// Sync .htaccess when a scheduled redirect auto-publishes via WP cron.
		add_action( 'transition_post_status', array( $this, 'sync_htaccess_on_scheduled_publish' ), 10, 3 );

		// Absolute Apache destinations must follow address-setting changes.
		add_action( 'update_option_home', array( $this->htaccess_manager, 'sync' ) );
		add_action( 'update_option_siteurl', array( $this->htaccess_manager, 'sync' ) );
		add_action( 'admin_init', array( $this, 'upgrade_target_rules' ) );
	}

	/**
	 * Replace rules generated before destinations used the configured origin.
	 *
	 * Including the addresses also catches changes made while this feature was off.
	 * A failed write is retried on the next administration request.
	 */
	public function upgrade_target_rules(): void {
		$version = self::TARGET_RULES_VERSION_PREFIX . hash( 'sha256', (string) get_option( 'home' ) . "\n" . (string) get_option( 'siteurl' ) );
		if ( get_option( self::TARGET_RULES_VERSION_OPTION ) === $version ) {
			return;
		}

		if ( $this->htaccess_manager->sync() ) {
			update_option( self::TARGET_RULES_VERSION_OPTION, $version, false );
		}
	}

	/**
	 * Add a manual redirect shortcut to the Toolbar on frontend 404 pages.
	 *
	 * @param mixed $admin_bar WordPress Toolbar instance.
	 * @return void
	 */
	public function add_404_toolbar_node( mixed $admin_bar ): void {
		if ( ! $admin_bar instanceof \WP_Admin_Bar || is_admin() || ! is_404() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$raw_uri     = $_SERVER['REQUEST_URI'] ?? '';
		$request_uri = is_string( $raw_uri ) ? wp_unslash( $raw_uri ) : '';
		$source_path = wp_parse_url( $request_uri, PHP_URL_PATH );

		if ( ! is_string( $source_path ) || '' === $source_path ) {
			return;
		}

		$menu_title = __( 'Create a redirect for this 404 page', 'presswow-redirect' );

		$admin_bar->add_node(
			array(
				'id'    => 'pwredir-create-redirect',
				'title' => __( 'Create Redirect', 'presswow-redirect' ),
				'href'  => add_query_arg(
					array(
						'post_type'   => Redirect_Query::POST_TYPE,
						'source_path' => $source_path,
					),
					admin_url( 'post-new.php' )
				),
				'meta'  => array(
					'title'      => $menu_title,
					'menu_title' => $menu_title,
				),
			)
		);
	}

	/**
	 * Match the current request against stored redirects.
	 *
	 * PHP-level fallback for servers that don't process .htaccess
	 * (e.g. nginx). On Apache, .htaccess handles redirects before
	 * PHP boots, so this method exits early.
	 *
	 * @return void
	 */
	public function match_request(): void {
		$raw_uri     = $_SERVER['REQUEST_URI'] ?? '';
		$request_uri = is_string( $raw_uri ) ? wp_unslash( $raw_uri ) : '';

		if ( '' === $request_uri || '/' === $request_uri ) {
			return;
		}

		// Separate path from query string.
		$parts        = explode( '?', $request_uri, 2 );
		$path         = $parts[0];
		$query_string = $parts[1] ?? '';

		if ( '' === $path || '/' === $path ) {
			return;
		}

		$normalized = $this->redirect_pattern->normalize( $path );
		if ( '' === $normalized || '/' === $normalized || $this->redirect_pattern->is_protected_path( $path ) ) {
			return;
		}

		$redirect = $this->redirect_query->match_path( $path );

		if ( null === $redirect ) {
			return;
		}

		$target_url = $redirect['target'];
		$http_code  = $redirect['code'];

		if ( '' === $target_url ) {
			return;
		}

		// Preserve query string.
		if ( '' !== $query_string ) {
			$target_url = $this->append_query_string( $target_url, $query_string );
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Manual redirect rules may intentionally target external URLs.
		wp_redirect( $target_url, $http_code, 'PressWOW Redirect' );
		exit;
	}

	/**
	 * Append an incoming query string before an optional target fragment.
	 *
	 * @param string $target_url   Fixed redirect target.
	 * @param string $query_string Incoming query string without its question mark.
	 * @return string Target containing the merged query string.
	 */
	private function append_query_string( string $target_url, string $query_string ): string {
		$fragment = '';

		if ( str_contains( $target_url, '#' ) ) {
			list( $target_url, $fragment ) = explode( '#', $target_url, 2 );
			$fragment                      = '#' . $fragment;
		}

		$target_url .= ( str_contains( $target_url, '?' ) ? '&' : '?' ) . $query_string;

		return $target_url . $fragment;
	}

	/**
	 * Register admin-only hooks.
	 *
	 * Called by Feature_Loader only on admin requests.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		( new Redirect_Admin_Screen( $this->redirect_pattern ) )->register_hooks();
	}

	/**
	 * Sync .htaccess after a redirect post is saved.
	 *
	 * Hooked to save_post_{post_type}.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function sync_htaccess( mixed $post_id ): void {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id <= 0 ) {
			return;
		}

		// Skip autosaves and revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		$this->htaccess_manager->sync();
	}

	/**
	 * Sync .htaccess after a redirect post is trashed or restored.
	 *
	 * Hooked to trashed_post and untrashed_post.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function sync_htaccess_on_status_change( mixed $post_id ): void {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id <= 0 || Redirect_Query::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		$this->htaccess_manager->sync();
	}

	/**
	 * Sync .htaccess after a redirect post has been permanently deleted.
	 *
	 * Hooked to deleted_post_{post_type}, so the post is already removed from
	 * the database and does not need a post-type lookup.
	 *
	 * @param mixed $post_id Deleted post ID.
	 * @param mixed $post    Deleted post object.
	 * @return void
	 */
	public function sync_htaccess_on_deleted_redirect( mixed $post_id = 0, mixed $post = null ): void {
		unset( $post_id, $post );
		$this->htaccess_manager->sync();
	}

	/**
	 * Sync .htaccess when a scheduled redirect auto-publishes via WP cron.
	 *
	 * When WordPress cron transitions a future-dated post to publish,
	 * save_post does not fire. This hook catches that transition.
	 *
	 * @param mixed $new_status New post status.
	 * @param mixed $old_status Old post status.
	 * @param mixed $post       Post object.
	 * @return void
	 */
	public function sync_htaccess_on_scheduled_publish( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( ! $post instanceof \WP_Post || Redirect_Query::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( 'publish' !== $new_status || 'future' !== $old_status ) {
			return;
		}

		$this->htaccess_manager->sync();
	}
}
