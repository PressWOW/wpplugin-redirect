<?php
/**
 * Manual Redirects feature.
 *
 * @package PressWOW\Redirect\Features\ManualRedirects
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\ManualRedirects;

use PressWOW\Redirect\Admin\Redirect_Admin_Screen;
use PressWOW\Redirect\Contracts\Admin_Feature_Interface;
use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Plugin;
use PressWOW\Redirect\PostTypes\Redirect_Post_Type;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Pattern;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Taxonomies\Redirect_Category_Taxonomy;

/**
 * Manual Redirects feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	private Redirect_Pattern $redirect_pattern;
	private Redirect_Query $redirect_query;
	private Htaccess_Manager $htaccess_manager;

	public function __construct(
		?Redirect_Query $redirect_query = null,
		?Redirect_Pattern $redirect_pattern = null,
		?Htaccess_Manager $htaccess_manager = null,
	) {
		$plugin = Plugin::instance();

		$shared_pattern = $plugin->get_service( 'redirect_pattern' );
		$shared_query   = $plugin->get_service( 'redirect_query' );
		$shared_ht      = $plugin->get_service( 'htaccess_manager' );

		$this->redirect_pattern = $redirect_pattern ?? ( $shared_pattern instanceof Redirect_Pattern ? $shared_pattern : new Redirect_Pattern() );
		$this->redirect_query   = $redirect_query ?? ( $shared_query instanceof Redirect_Query ? $shared_query : new Redirect_Query( $this->redirect_pattern ) );
		$this->htaccess_manager = $htaccess_manager ?? (
			null === $redirect_query && null === $redirect_pattern && $shared_ht instanceof Htaccess_Manager
				? $shared_ht
				: new Htaccess_Manager( $this->redirect_query, $this->redirect_pattern )
		);
	}

	public function register_hooks(): void {
		( new Redirect_Category_Taxonomy() )->register_hooks();
		( new Redirect_Post_Type() )->register_hooks();

		// Priority 1: before trailing-segment (5) and 404-log (10).
		add_action( 'template_redirect', array( $this, 'match_request' ), 1 );
		add_action( 'admin_bar_menu', array( $this, 'add_404_toolbar_node' ), 100 );

		// Priority 20 on save_post: runs after save_meta_boxes (10).
		add_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $this, 'sync_htaccess' ), 20 );
		add_action( 'deleted_post_' . Redirect_Query::POST_TYPE, array( $this, 'sync_htaccess_on_deleted_redirect' ), 10, 2 );
		add_action( 'trashed_post', array( $this, 'sync_htaccess_on_status_change' ) );
		add_action( 'untrashed_post', array( $this, 'sync_htaccess_on_status_change' ) );
		add_action( 'transition_post_status', array( $this, 'sync_htaccess_on_scheduled_publish' ), 10, 3 );
		add_action( 'update_option_home', array( $this->htaccess_manager, 'sync' ) );
		add_action( 'update_option_siteurl', array( $this->htaccess_manager, 'sync' ) );
	}

	public function register_admin_hooks(): void {
		( new Redirect_Admin_Screen( $this->redirect_pattern ) )->register_hooks();
	}

	public function add_404_toolbar_node( mixed $admin_bar ): void {
		if ( ! $admin_bar instanceof \WP_Admin_Bar || is_admin() || ! is_404() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$raw_uri     = $_SERVER['REQUEST_URI'] ?? '';
		$source_path = is_string( $raw_uri ) ? wp_parse_url( wp_unslash( $raw_uri ), PHP_URL_PATH ) : null;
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

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Manual redirect rules may intentionally target external URLs.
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
