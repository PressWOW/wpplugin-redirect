<?php
/**
 * Canonical destinations for redirects within this WordPress installation.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Replaces local URL origins without changing paths, queries, or fragments.
 */
class Redirect_Target {

	/**
	 * @param string|null $home_url Explicit public site URL, or the current home option.
	 * @param string|null $site_url Explicit installation URL, or the current siteurl option.
	 */
	public function __construct(
		private ?string $home_url = null,
		private ?string $site_url = null,
	) {}

	/**
	 * Normalize a local destination to the configured public origin.
	 *
	 * An arbitrary incoming Host header never establishes a local destination.
	 * The configured hosts and their www variants identify local absolute URLs.
	 *
	 * @param string $url Redirect destination.
	 * @return string Destination with its local origin corrected.
	 */
	public function normalize( string $url ): string {
		$home   = $this->home_url ?? (string) get_option( 'home' );
		$origin = $this->origin( $home );

		if ( '' === $origin || '' === $url ) {
			return $url;
		}

		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return $origin . $url;
		}

		if ( ! preg_match( '~^(?:https?:)?//[^/?#]*(.*)$~i', $url, $matches ) ) {
			return $url;
		}

		// PHP parsing keeps this value transformation usable without WordPress bootstrapping.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $url;
		}

		$site = $this->site_url ?? (string) get_option( 'siteurl' );
		foreach ( array( $home, $site ) as $configured_url ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$host = parse_url( $configured_url, PHP_URL_HOST );
			if ( ! is_string( $host ) || '' === $host ) {
				continue;
			}

			$host        = strtolower( $host );
			$target_host = strtolower( $parts['host'] );
			$alternate   = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
			if ( $target_host === $host || $target_host === $alternate ) {
				return $origin . $matches[1];
			}
		}

		return $url;
	}

	/**
	 * Extract a configured HTTP origin without its installation path.
	 *
	 * @param string $url Configured URL.
	 * @return string Origin, or an empty string for invalid configuration.
	 */
	private function origin( string $url ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] )
			|| ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true )
			|| isset( $parts['user'] ) || isset( $parts['pass'] )
		) {
			return '';
		}

		return strtolower( $parts['scheme'] ) . '://' . $parts['host']
		. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}
}
