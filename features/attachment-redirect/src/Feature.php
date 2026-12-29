<?php
/**
 * Attachment Redirect feature.
 *
 * @package PressWOW\Redirect\Features\AttachmentRedirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\AttachmentRedirect;

use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Redirect_Target;

/**
 * Redirects attachment pages to the published viewable parent post or homepage.
 */
class Feature implements Feature_Interface {

	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'redirect_attachment' ), 5 );
		add_filter( 'redirect_canonical', array( $this, 'prevent_core_attachment_redirect' ), 10, 2 );
	}

	public function redirect_attachment(): void {
		if ( ! is_attachment() ) {
			return;
		}

		$post   = get_queried_object();
		$parent = $post instanceof \WP_Post && $post->post_parent > 0 ? get_post( $post->post_parent ) : null;
		$target = $parent instanceof \WP_Post && 'publish' === $parent->post_status && is_post_type_viewable( $parent->post_type )
		? (string) get_permalink( $parent->ID )
		: home_url( '/' );

		wp_safe_redirect( ( new Redirect_Target() )->normalize( $target ), 301, 'PressWOW Redirect' );
		exit;
	}

	public function prevent_core_attachment_redirect( mixed $redirect_url, mixed $requested_url = '' ): mixed {
		unset( $requested_url );

		return is_attachment() ? false : $redirect_url;
	}
}
