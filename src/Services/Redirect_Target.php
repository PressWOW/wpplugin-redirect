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

	private ?string $origin = null;

	/** @var array<string, true>|null */
	private ?array $local_hosts = null;

	public function __construct(
		private ?string $home_url = null,
		private ?string $site_url = null,
	) {}

	public function normalize( string $url ): string {
		$origin = $this->origin ??= self::parse_origin( $this->home_url ?? (string) get_option( 'home' ) );
		if ( '' === $origin || '' === $url ) {
			return $url;
		}

		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return $origin . $url;
		}

		if ( 1 !== preg_match( '~^(?:https?:)?//[^/?#]*(.*)$~i', $url, $matches ) ) {
			return $url;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Usable without WordPress bootstrap.
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $url;
		}

		return isset( $this->get_local_hosts()[ strtolower( $parts['host'] ) ] ) ? $origin . $matches[1] : $url;
	}

	public static function parse_origin( string $url ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Usable without WordPress bootstrap.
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

	/** @return array<string, true> */
	private function get_local_hosts(): array {
		if ( null !== $this->local_hosts ) {
			return $this->local_hosts;
		}

		$hosts = array();
		foreach ( array( $this->home_url ?? (string) get_option( 'home' ), $this->site_url ?? (string) get_option( 'siteurl' ) ) as $configured_url ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Usable without WordPress bootstrap.
			$host = parse_url( $configured_url, PHP_URL_HOST );
			if ( ! is_string( $host ) || '' === $host ) {
				continue;
			}

			$lower           = strtolower( $host );
			$hosts[ $lower ] = true;
			$hosts[ str_starts_with( $lower, 'www.' ) ? substr( $lower, 4 ) : 'www.' . $lower ] = true;
		}

		$this->local_hosts = $hosts;

		return $hosts;
	}
}
