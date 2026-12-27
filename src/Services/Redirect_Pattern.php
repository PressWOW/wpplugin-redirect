<?php
/**
 * Redirect source pattern service.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Defines path normalization and wildcard matching for redirect sources.
 */
final class Redirect_Pattern {

	/**
	 * WordPress infrastructure prefixes that redirects must not intercept.
	 *
	 * @var array<int, string>
	 */
	private const PROTECTED_PREFIXES = array(
		'/wp-login.php',
		'/wp-admin',
		'/wp-includes',
	);

	/**
	 * Normalize a stored source or request path for matching.
	 *
	 * Values are percent-decoded exactly once. Interior path structure and
	 * trailing slashes remain unchanged.
	 *
	 * @param string $path Source or request path.
	 * @return string Normalized path.
	 */
	public function normalize( string $path ): string {
		$path = trim( $path );

		if ( '' === $path ) {
			return '';
		}

		$path = rawurldecode( $path );

		if ( ! str_starts_with( $path, '/' ) ) {
			$path = '/' . $path;
		}

		return $path;
	}

	/**
	 * Check whether a source is an absolute HTTP URL.
	 *
	 * @param string $source Redirect source value.
	 * @return bool True for HTTP or HTTPS URLs.
	 */
	public function is_absolute_url( string $source ): bool {
		return 1 === preg_match( '#^https?://#i', trim( $source ) );
	}

	/**
	 * Check whether a source contains a wildcard after one decoding pass.
	 *
	 * @param string $source Redirect source path.
	 * @return bool True when the source is a wildcard path.
	 */
	public function is_wildcard( string $source ): bool {
		if ( $this->is_absolute_url( $source ) ) {
			return false;
		}

		return str_contains( $this->normalize( $source ), '*' );
	}

	/**
	 * Match a source pattern against a request path.
	 *
	 * Exact sources ignore trailing slashes. Wildcard sources preserve every
	 * written slash and let each asterisk match zero or more characters,
	 * including slashes.
	 *
	 * @param string $source       Stored redirect source.
	 * @param string $request_path Requested path without its query string.
	 * @return bool True when the source matches the request.
	 */
	public function matches( string $source, string $request_path ): bool {
		if ( $this->is_absolute_url( $source ) ) {
			return false;
		}

		$source       = $this->normalize( $source );
		$request_path = $this->normalize( $request_path );

		if ( '' === $source || '' === $request_path || '/' === $request_path ) {
			return false;
		}

		if ( ! str_contains( $source, '*' ) ) {
			return mb_strtolower( rtrim( $source, '/' ) ) === mb_strtolower( rtrim( $request_path, '/' ) );
		}

		$expression = '~^' . $this->build_expression( $source ) . '$~iu';

		return 1 === preg_match( $expression, $request_path );
	}

	/**
	 * Count literal characters in a source pattern.
	 *
	 * @param string $source Redirect source path.
	 * @return int Number of non-wildcard characters after decoding.
	 */
	public function specificity( string $source ): int {
		return mb_strlen( str_replace( '*', '', $this->normalize( $source ) ) );
	}

	/**
	 * Convert a source path to an Apache RewriteRule pattern.
	 *
	 * The leading slash is removed for per-directory .htaccess matching.
	 * Exact rules accept one optional trailing slash. Decoded configuration
	 * whitespace and control characters use hexadecimal PCRE escapes.
	 *
	 * @param string $source Redirect source path.
	 * @return string Apache-compatible pattern, or an empty string when invalid.
	 */
	public function to_apache_pattern( string $source ): string {
		if ( $this->is_absolute_url( $source ) ) {
			return '';
		}

		$source = $this->normalize( $source );

		if ( '' === $source || '/' === $source ) {
			return '';
		}

		$source     = substr( $source, 1 );
		$expression = $this->build_expression( $source );

		if ( ! str_contains( $source, '*' ) ) {
			$expression = rtrim( $expression, '/' ) . '/?';
		} elseif ( '' === str_replace( '*', '', $source ) ) {
			$expression = '(?=.+)' . $expression;
		}

		return '^' . $expression . '$';
	}

	/**
	 * Check whether a path begins with a protected WordPress prefix.
	 *
	 * @param string $path Request or source path.
	 * @return bool True when redirects must bypass the path.
	 */
	public function is_protected_path( string $path ): bool {
		$path = mb_strtolower( $this->normalize( $path ) );

		foreach ( self::PROTECTED_PREFIXES as $prefix ) {
			if ( str_starts_with( $path, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build a PCRE expression body from a normalized source.
	 *
	 * @param string $source Normalized source, with or without leading slash.
	 * @return string Escaped PCRE expression body.
	 */
	private function build_expression( string $source ): string {
		$parts = explode( '*', $source );

		foreach ( $parts as &$part ) {
			$part = preg_quote( $part, '~' );
			$part = (string) preg_replace_callback(
				'/[\x00-\x20\x22\x7F]/',
				static fn ( array $matches ): string => sprintf( '\\x%02X', ord( $matches[0] ) ),
				$part
			);
		}
		unset( $part );

		return implode( '.*', $parts );
	}
}
