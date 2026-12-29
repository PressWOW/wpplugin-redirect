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

	/** @var array<int, string> */
	private const PROTECTED_PREFIXES = array(
		'/wp-login.php',
		'/wp-admin',
		'/wp-includes',
	);

	public function normalize( string $path ): string {
		$path = trim( $path );
		if ( '' === $path ) {
			return '';
		}

		$path = rawurldecode( $path );

		return str_starts_with( $path, '/' ) ? $path : '/' . $path;
	}

	public function is_absolute_url( string $source ): bool {
		return 1 === preg_match( '#^https?://#i', trim( $source ) );
	}

	public function is_wildcard( string $source ): bool {
		return ! $this->is_absolute_url( $source ) && str_contains( $this->normalize( $source ), '*' );
	}

	/**
	 * Build a lowercase, trailing-slash-trimmed exact lookup key from an already-normalized path.
	 */
	public function exact_key( string $normalized_path ): string {
		if ( '' === $normalized_path || '/' === $normalized_path ) {
			return '';
		}

		$trimmed = rtrim( $normalized_path, '/' );

		return '' === $trimmed ? '' : mb_strtolower( $trimmed, 'UTF-8' );
	}

	/**
	 * Compile a normalized wildcard source into a case-insensitive UTF-8 PCRE pattern.
	 */
	public function compile_regex( string $normalized_source ): string {
		return '~^' . $this->build_expression( $normalized_source ) . '$~iu';
	}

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
			$source_key = $this->exact_key( $source );

			return '' !== $source_key && $source_key === $this->exact_key( $request_path );
		}

		return 1 === preg_match( $this->compile_regex( $source ), $request_path );
	}

	public function specificity( string $source ): int {
		return mb_strlen( str_replace( '*', '', $this->normalize( $source ) ) );
	}

	public function to_apache_pattern( string $source ): string {
		if ( $this->is_absolute_url( $source ) ) {
			return '';
		}

		$source = $this->normalize( $source );
		if ( '' === $source || '/' === $source ) {
			return '';
		}

		$source = substr( $source, 1 );
		if ( ! str_contains( $source, '*' ) && '' === rtrim( $source, '/' ) ) {
			return '';
		}

		$expression = $this->build_expression( $source );

		if ( ! str_contains( $source, '*' ) ) {
			$expression = rtrim( $expression, '/' ) . '/?';
		} elseif ( '' === str_replace( '*', '', $source ) ) {
			$expression = '(?=.+)' . $expression;
		}

		return '^' . $expression . '$';
	}

	public function is_protected_path( string $path ): bool {
		$lower = mb_strtolower( $this->normalize( $path ), 'UTF-8' );

		return array_any(
			self::PROTECTED_PREFIXES,
			static fn ( string $prefix ): bool => str_starts_with( $lower, $prefix )
		);
	}

	private function build_expression( string $source ): string {
		$parts = array_map(
			static fn ( string $part ): string => (string) preg_replace_callback(
				'/[\x00-\x20\x22\x7F]/',
				static fn ( array $matches ): string => sprintf( '\\x%02X', ord( $matches[0] ) ),
				preg_quote( $part, '~' )
			),
			explode( '*', $source )
		);

		return implode( '.*', $parts );
	}
}
