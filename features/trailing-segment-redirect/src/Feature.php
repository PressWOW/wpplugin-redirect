<?php
/**
 * Trailing Segment Redirect feature.
 *
 * Redirects 404s caused by an extra trailing path segment to the
 * valid parent post URL. For example, /my-article/junk redirects
 * to /my-article/ if it is a published post.
 *
 * @package PressWOW\Redirect\Features\TrailingSegmentRedirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\TrailingSegmentRedirect;

use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Redirect_Target;

/**
 * Trailing Segment Redirect feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Minimum number of slashes required in the path.
	 *
	 * Prevents matching shallow URLs like /junk (1 slash).
	 * Requires at least /article/junk (2 slashes).
	 *
	 * @var int
	 */
	private const MIN_SLASHES = 2;

	/**
	 * Register WordPress hooks.
	 *
	 * Hooks at priority 5 to fire BEFORE the 404 log (priority 10).
	 * When the redirect fires, PHP exits and the 404 log never runs.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 5 );
	}

	/**
	 * Attempt to redirect a 404 by stripping the last path segment.
	 *
	 * Logic:
	 * 1. Only fires on 404 responses.
	 * 2. Parses the request URI into path and query string.
	 * 3. Requires the path to have at least MIN_SLASHES slashes.
	 * 4. Strips the last path segment to get the parent path.
	 * 5. Uses url_to_postid() to check if parent path is a real post.
	 * 6. Verifies it is a published post on a public post type.
	 * 7. Redirects with 301 and preserves query string.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		if ( ! is_404() ) {
			return;
		}

		$raw_uri     = $_SERVER['REQUEST_URI'] ?? '';
		$request_uri = is_string( $raw_uri ) ? esc_url_raw( wp_unslash( $raw_uri ) ) : '';

		if ( '' === $request_uri ) {
			return;
		}

		// Separate path from query string.
		$parts        = explode( '?', $request_uri, 2 );
		$path         = $parts[0];
		$query_string = $parts[1] ?? '';

		// Require minimum depth to avoid matching shallow URLs.
		if ( substr_count( $path, '/' ) < self::MIN_SLASHES ) {
			return;
		}

		$parent_path = $this->strip_last_segment( $path );

		if ( '' === $parent_path || '/' === $parent_path ) {
			return;
		}

		$post_id = url_to_postid( $parent_path );

		if ( 0 === $post_id ) {
			return;
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			return;
		}

		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		// Use the canonical permalink as redirect target to ensure
		// the URL matches what WordPress considers the correct URL.
		$permalink = get_permalink( $post_id );

		if ( false === $permalink ) {
			return;
		}

		$redirect_url = ( new Redirect_Target() )->normalize( $permalink );

		if ( '' !== $query_string ) {
			$redirect_url .= ( str_contains( $redirect_url, '?' ) ? '&' : '?' ) . $query_string;
		}

		wp_safe_redirect( $redirect_url, 301, 'PressWOW Redirect' );
		exit;
	}

	/**
	 * Strip the last path segment from a URL path.
	 *
	 * Handles both trailing-slash and no-trailing-slash formats:
	 * - /a/b/c/junk  -> /a/b/c/
	 * - /a/b/c/junk/ -> /a/b/c/
	 *
	 * @param string $path The URL path.
	 * @return string The parent path with trailing slash, or empty string on failure.
	 */
	private function strip_last_segment( string $path ): string {
		// Remove trailing slash for consistent parsing.
		$trimmed = rtrim( $path, '/' );

		// Find the last slash.
		$last_slash = strrpos( $trimmed, '/' );

		if ( false === $last_slash ) {
			return '';
		}

		// Return parent path with trailing slash.
		return substr( $trimmed, 0, $last_slash + 1 );
	}
}
