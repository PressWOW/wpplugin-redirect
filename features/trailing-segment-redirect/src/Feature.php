<?php
/**
 * Trailing Segment Redirect feature.
 *
 * @package PressWOW\Redirect\Features\TrailingSegmentRedirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\TrailingSegmentRedirect;

use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Redirect_Target;

/**
 * Redirects 404s with an extra trailing segment to a published viewable parent post.
 */
class Feature implements Feature_Interface {

	private const MIN_SLASHES = 2;

	public function register_hooks(): void {
		// Priority 5: runs before 404-log (10).
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 5 );
	}

	public function maybe_redirect(): void {
		if ( ! is_404() ) {
			return;
		}

		$raw_uri     = $_SERVER['REQUEST_URI'] ?? '';
		$request_uri = is_string( $raw_uri ) ? esc_url_raw( wp_unslash( $raw_uri ) ) : '';
		if ( '' === $request_uri ) {
			return;
		}

		$parts        = explode( '?', $request_uri, 2 );
		$path         = $parts[0];
		$query_string = $parts[1] ?? '';

		if ( substr_count( $path, '/' ) < self::MIN_SLASHES ) {
			return;
		}

		$trimmed    = rtrim( $path, '/' );
		$last_slash = strrpos( $trimmed, '/' );
		if ( false === $last_slash || 0 === $last_slash ) {
			return;
		}

		$post_id = url_to_postid( substr( $trimmed, 0, $last_slash + 1 ) );
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		$permalink = get_permalink( $post_id );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return;
		}

		$redirect_url = ( new Redirect_Target() )->normalize( $permalink );
		if ( '' !== $query_string ) {
			$redirect_url .= ( str_contains( $redirect_url, '?' ) ? '&' : '?' ) . $query_string;
		}

		wp_safe_redirect( $redirect_url, 301, 'PressWOW Redirect' );
		exit;
	}
}
