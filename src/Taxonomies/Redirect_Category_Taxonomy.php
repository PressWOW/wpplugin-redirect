<?php
/**
 * Redirect category taxonomy registration.
 *
 * @package PressWOW\Redirect\Taxonomies
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Taxonomies;

use PressWOW\Redirect\Services\Redirect_Query;

/**
 * Registers the redirect category taxonomy.
 */
final class Redirect_Category_Taxonomy {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ), 5 );
	}

	/**
	 * Register the redirect category taxonomy.
	 *
	 * @return void
	 */
	public function register(): void {
		$labels = array(
			'name'                  => _x( 'Redirect Categories', 'Taxonomy general name', 'presswow-redirect' ),
			'singular_name'         => _x( 'Redirect Category', 'Taxonomy singular name', 'presswow-redirect' ),
			'search_items'          => __( 'Search Redirect Categories', 'presswow-redirect' ),
			'all_items'             => __( 'All Redirect Categories', 'presswow-redirect' ),
			'parent_item'           => __( 'Parent Redirect Category', 'presswow-redirect' ),
			'parent_item_colon'     => __( 'Parent Redirect Category:', 'presswow-redirect' ),
			'edit_item'             => __( 'Edit Redirect Category', 'presswow-redirect' ),
			'update_item'           => __( 'Update Redirect Category', 'presswow-redirect' ),
			'add_new_item'          => __( 'Add New Redirect Category', 'presswow-redirect' ),
			'new_item_name'         => __( 'New Redirect Category Name', 'presswow-redirect' ),
			'menu_name'             => __( 'Categories', 'presswow-redirect' ),
			'not_found'             => __( 'No redirect categories found.', 'presswow-redirect' ),
			'no_terms'              => __( 'No redirect categories', 'presswow-redirect' ),
			'items_list_navigation' => __( 'Redirect categories list navigation', 'presswow-redirect' ),
			'items_list'            => __( 'Redirect categories list', 'presswow-redirect' ),
			'back_to_items'         => __( '&larr; Go to Redirect Categories', 'presswow-redirect' ),
		);

		$args = array(
			'labels'             => $labels,
			'hierarchical'       => true,
			'public'             => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_nav_menus'  => false,
			'show_in_rest'       => false,
			'show_admin_column'  => true,
			'show_in_quick_edit' => true,
			'rewrite'            => false,
			'query_var'          => false,
		);

		register_taxonomy( Redirect_Query::TAXONOMY, Redirect_Query::POST_TYPE, $args );
	}
}
