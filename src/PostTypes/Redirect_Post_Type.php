<?php
/**
 * Redirect custom post type registration.
 *
 * @package PressWOW\Redirect\PostTypes
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\PostTypes;

use PressWOW\Redirect\Services\Redirect_Query;

/**
 * Registers the redirect custom post type.
 */
final class Redirect_Post_Type {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the redirect custom post type.
	 *
	 * @return void
	 */
	public function register(): void {
		$labels = array(
			'name'                  => _x( 'Redirects', 'Post type general name', 'presswow-redirect' ),
			'singular_name'         => _x( 'Redirect', 'Post type singular name', 'presswow-redirect' ),
			'menu_name'             => _x( 'Redirects', 'Admin menu', 'presswow-redirect' ),
			'name_admin_bar'        => _x( 'Redirect', 'Add New on toolbar', 'presswow-redirect' ),
			'add_new'               => __( 'Add New', 'presswow-redirect' ),
			'add_new_item'          => __( 'Add New Redirect', 'presswow-redirect' ),
			'new_item'              => __( 'New Redirect', 'presswow-redirect' ),
			'edit_item'             => __( 'Edit Redirect', 'presswow-redirect' ),
			'view_item'             => __( 'View Redirect', 'presswow-redirect' ),
			'all_items'             => __( 'Redirects', 'presswow-redirect' ),
			'search_items'          => __( 'Search Redirects', 'presswow-redirect' ),
			'not_found'             => __( 'No redirects found.', 'presswow-redirect' ),
			'not_found_in_trash'    => __( 'No redirects found in Trash.', 'presswow-redirect' ),
			'filter_items_list'     => __( 'Filter redirects list', 'presswow-redirect' ),
			'items_list_navigation' => __( 'Redirects list navigation', 'presswow-redirect' ),
			'items_list'            => __( 'Redirects list', 'presswow-redirect' ),
		);

		$args = array(
			'labels'              => $labels,
			'description'         => __( 'Manual and automatically created redirects.', 'presswow-redirect' ),
			'public'              => false,
			'hierarchical'        => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'show_ui'             => true,
			'show_in_menu'        => 'tools.php',
			'show_in_admin_bar'   => false,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => false,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'capabilities'        => array(
				'edit_posts'             => 'manage_options',
				'edit_others_posts'      => 'manage_options',
				'publish_posts'          => 'manage_options',
				'read_private_posts'     => 'manage_options',
				'delete_posts'           => 'manage_options',
				'delete_private_posts'   => 'manage_options',
				'delete_published_posts' => 'manage_options',
				'delete_others_posts'    => 'manage_options',
				'edit_private_posts'     => 'manage_options',
				'edit_published_posts'   => 'manage_options',
				'create_posts'           => 'manage_options',
			),
			'supports'            => false,
			'taxonomies'          => array( Redirect_Query::TAXONOMY ),
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'can_export'          => true,
			'delete_with_user'    => false,
		);

		register_post_type( Redirect_Query::POST_TYPE, $args );
	}
}
