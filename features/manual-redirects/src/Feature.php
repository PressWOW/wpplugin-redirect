<?php
/**
 * Manual Redirects feature.
 *
 * @package PressWOW\Redirect\Features\ManualRedirects
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\ManualRedirects;

use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Redirect_Query;

/**
 * Manual Redirects feature implementation.
 */
class Feature implements Feature_Interface {

	public function register_hooks(): void {
		add_action( 'admin_bar_menu', array( $this, 'add_404_toolbar_node' ), 100 );
	}

	public function add_404_toolbar_node( mixed $admin_bar ): void {
		if ( ! $admin_bar instanceof \WP_Admin_Bar || is_admin() || ! is_404() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$raw_uri    = $_SERVER['REQUEST_URI'] ?? '';
		$create_url = is_string( $raw_uri ) ? Redirect_Query::create_redirect_url( wp_unslash( $raw_uri ) ) : null;
		if ( null === $create_url ) {
			return;
		}

		$menu_title = __( 'Create a redirect for this 404 page', 'presswow-redirect' );

		$admin_bar->add_node(
			array(
				'id'    => 'pwredir-create-redirect',
				'title' => __( 'Create Redirect', 'presswow-redirect' ),
				'href'  => $create_url,
				'meta'  => array(
					'title'      => $menu_title,
					'menu_title' => $menu_title,
				),
			)
		);
	}
}
