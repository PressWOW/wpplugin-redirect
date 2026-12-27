<?php
/**
 * Canonical target normalization tests without WordPress.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use PressWOW\Redirect\Services\Redirect_Target;

final class Redirect_Target_Test extends TestCase {

	/** @dataProvider local_targets */
	public function test_normalizes_local_origins_without_changing_the_suffix( string $target, string $expected ): void {
		$normalizer = new Redirect_Target( 'https://www.example.com:8443/blog', 'http://wordpress.example.com/wp' );
		self::assertSame( $expected, $normalizer->normalize( $target ) );
	}

	/** @return array<string, array{string, string}> */
	public static function local_targets(): array {
		$origin = 'https://www.example.com:8443';
		return array(
			'root relative' => array( '/blog/post/?a=1&a=2#section', $origin . '/blog/post/?a=1&a=2#section' ),
			'bare domain'   => array( 'http://example.com/post/', $origin . '/post/' ),
			'wrong port'    => array( 'http://www.example.com:8080/post/', $origin . '/post/' ),
			'site address'  => array( 'http://wordpress.example.com/wp/login.php', $origin . '/wp/login.php' ),
			'network path'  => array( '//example.com/post/', $origin . '/post/' ),
			'case'          => array( 'HTTP://EXAMPLE.COM/CaseSensitive', $origin . '/CaseSensitive' ),
			'encoded'       => array( 'http://example.com/%2F?a=%2f&b=+#%23', $origin . '/%2F?a=%2f&b=+#%23' ),
			'empty query'   => array( 'http://example.com/path?#', $origin . '/path?#' ),
			'no suffix'     => array( 'http://example.com', $origin ),
			'already right' => array( $origin . '/path/', $origin . '/path/' ),
		);
	}

	/** @dataProvider unchanged_targets */
	public function test_preserves_external_and_unsupported_destinations( string $target ): void {
		$normalizer = new Redirect_Target( 'https://www.example.com', 'https://www.example.com/wp' );
		self::assertSame( $target, $normalizer->normalize( $target ) );
	}

	/** @return array<string, array{string}> */
	public static function unchanged_targets(): array {
		return array(
			'external'     => array( 'http://external.test/post/?a=1#section' ),
			'subdomain'    => array( 'https://shop.example.com/' ),
			'host suffix'  => array( 'https://example.com.attacker.test/' ),
			'network path' => array( '//external.test/path' ),
			'credentials'  => array( 'https://user:pass@example.com/path' ),
			'non http'     => array( 'ftp://example.com/path' ),
			'relative'     => array( 'path/' ),
			'fragment'     => array( '#section' ),
			'empty'        => array( '' ),
		);
	}

	public function test_invalid_configuration_leaves_destination_unchanged(): void {
		foreach ( array( '', '/path', 'ftp://example.com', 'https://user:password@example.com' ) as $home ) {
			self::assertSame( '/path/', ( new Redirect_Target( $home, '' ) )->normalize( '/path/' ) );
		}
	}

	public function test_removes_www_when_the_public_address_omits_it(): void {
		self::assertSame(
			'https://example.com/path',
			( new Redirect_Target( 'https://example.com', '' ) )->normalize( 'http://www.example.com/path' )
		);
	}

	public function test_supports_ipv6_origins_and_ports(): void {
		self::assertSame(
			'https://[::1]:8443/path',
			( new Redirect_Target( 'https://[::1]:8443', '' ) )->normalize( 'http://[::1]:8080/path' )
		);
	}
}
