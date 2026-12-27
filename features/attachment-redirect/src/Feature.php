<?php
/**
 * Attachment Redirect feature.
 *
 * Redirects attachment pages to the parent post (if published)
 * or to the homepage with a 301 permanent redirect.
 *
 * @package PressWOW\Redirect\Features\AttachmentRedirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\AttachmentRedirect;

use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Redirect_Target;

/**
 * Attachment Redirect feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'redirect_attachment' ), 5 );
		add_filter( 'redirect_canonical', array( $this, 'prevent_core_attachment_redirect' ), 10, 2 );
	}

	/**
	 * Redirect attachment pages to the parent post or homepage.
	 *
	 * Runs at priority 5, before WordPress core's redirect_canonical (priority 10),
	 * to ensure our parent-post redirect takes precedence over core's file-URL redirect.
	 *
	 * @return void
	 */
	public function redirect_attachment(): void {
		if ( ! is_attachment() ) {
			return;
		}

		$post = get_queried_object();

		if ( $post instanceof \WP_Post && 0 < $post->post_parent ) {
			$parent = get_post( $post->post_parent );

			if ( $parent instanceof \WP_Post
				&& 'publish' === $parent->post_status
				&& is_post_type_viewable( $parent->post_type )
			) {
				wp_safe_redirect( ( new Redirect_Target() )->normalize( (string) get_permalink( $parent->ID ) ), 301, 'PressWOW Redirect' );
				exit;
			}
		}

		wp_safe_redirect( ( new Redirect_Target() )->normalize( home_url( '/' ) ), 301, 'PressWOW Redirect' );
		exit;
	}

	/**
	 * Prevent WordPress core from redirecting attachments to the file URL.
	 *
	 * Since WP 6.4, core redirects attachment pages to the media file when
	 * attachment pages are disabled. We override this to redirect to the
	 * parent post instead, which is better for SEO.
	 *
	 * @param mixed $redirect_url  The canonical redirect URL or false if previously cancelled.
	 * @param mixed $requested_url The originally requested URL.
	 * @return mixed The redirect URL or false to cancel.
	 */
	public function prevent_core_attachment_redirect( mixed $redirect_url, mixed $requested_url = '' ): mixed {
		unset( $requested_url );

		if ( is_attachment() ) {
			return false;
		}

		return $redirect_url;
	}
}
