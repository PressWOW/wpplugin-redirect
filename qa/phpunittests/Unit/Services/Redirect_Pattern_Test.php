<?php
/**
 * Unit tests for redirect source patterns and path helpers.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use PressWOW\Redirect\Services\Redirect_Pattern;

final class Redirect_Pattern_Test extends TestCase {

	private Redirect_Pattern $pattern;

	protected function setUp(): void {
		$this->pattern = new Redirect_Pattern();
	}

	public function test_detects_wildcards_and_normalizes_single_pass(): void {
		self::assertTrue( $this->pattern->is_wildcard( '/plain/*' ) );
		self::assertTrue( $this->pattern->is_wildcard( '/encoded/%2A' ) );
		self::assertFalse( $this->pattern->is_wildcard( '/encoded/%252A' ) );
		self::assertFalse( $this->pattern->is_wildcard( 'https://example.com/*' ) );

		self::assertSame( '/encoded path', $this->pattern->normalize( 'encoded%20path' ) );
		self::assertSame( '/encoded%20path', $this->pattern->normalize( '/encoded%2520path' ) );
		self::assertSame( '//one/../two/', $this->pattern->normalize( '//one/../two/' ) );
		self::assertSame( 4, $this->pattern->specificity( '/a*b*c' ) );
		self::assertSame( 4, $this->pattern->specificity( '/a%20b*' ) );
	}

	/**
	 * @dataProvider match_cases
	 */
	public function test_matches_exact_wildcard_encoded_regex_and_rejects_absolute_urls( string $source, string $request, bool $expected ): void {
		self::assertSame( $expected, $this->pattern->matches( $source, $request ) );
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function match_cases(): array {
		return array(
			'exact case and slash'    => array( '/Exact.Path', '/exact.path/', true ),
			'exact trailing slash'    => array( '/exact/', '/EXACT', true ),
			'root never matches'      => array( '/', '/', false ),
			'catchall never root'     => array( '/*', '/', false ),
			'catchall matches path'   => array( '/*', '/anything', true ),
			'wildcard empty tail'     => array( '/xyz/*', '/xyz/', true ),
			'wildcard nested slash'   => array( '/xyz/*', '/XYZ/a/b', true ),
			'wildcard requires slash' => array( '/xyz/*', '/xyz', false ),
			'wildcard mid-path'       => array( '/shop/*/edit', '/shop/category/item/edit', true ),
			'wildcard trailing slash' => array( '/shop/*/edit', '/shop/category/item/edit/', false ),
			'encoded space wildcard'  => array( '/encoded%20path/*', '/encoded%20path/item', true ),
			'encoded asterisk wild'   => array( '/wild/%2A', '/wild/anything/here', true ),
			'double-encoded literal'  => array( '/literal/%252A', '/literal/%252A', true ),
			'double-encoded no wild'  => array( '/literal/%252A', '/literal/value', false ),
			'literal regex chars'     => array( '/a.+(b)[c]', '/a.+(b)[c]', true ),
			'regex chars not pattern' => array( '/a.+(b)[c]', '/axxxbc', false ),
			'absolute url rejected'   => array( 'https://example.com/path', '/path', false ),
			'uppercase abs rejected'  => array( 'HTTP://EXAMPLE.COM/path', '/path', false ),
		);
	}

	public function test_generates_escaped_apache_patterns_and_detects_protected_prefixes(): void {
		self::assertSame( '^exact\.path/?$', $this->pattern->to_apache_pattern( '/exact.path' ) );
		self::assertSame( '^xyz/.*$', $this->pattern->to_apache_pattern( '/xyz/*' ) );
		self::assertSame( '^shop/.*/edit$', $this->pattern->to_apache_pattern( '/shop/*/edit' ) );
		self::assertSame( '^(?=.+).*$', $this->pattern->to_apache_pattern( '/*' ) );
		self::assertSame( '^has\\x20space/?$', $this->pattern->to_apache_pattern( '/has%20space' ) );
		self::assertSame( '^has\\x0Abreak/?$', $this->pattern->to_apache_pattern( '/has%0Abreak' ) );
		self::assertSame( '^has\\x0Dbreak/?$', $this->pattern->to_apache_pattern( '/has%0Dbreak' ) );
		self::assertSame( '^say\\x22hi\\x22/?$', $this->pattern->to_apache_pattern( '/say%22hi%22' ) );
		self::assertSame( '', $this->pattern->to_apache_pattern( '//' ) );
		self::assertSame( '', $this->pattern->to_apache_pattern( '///' ) );

		self::assertTrue( $this->pattern->is_protected_path( '/WP-ADMIN/options.php' ) );
		self::assertTrue( $this->pattern->is_protected_path( '/wp%2Dlogin.php' ) );
		self::assertTrue( $this->pattern->is_protected_path( '/wp-administrator' ) );
		self::assertFalse( $this->pattern->is_protected_path( '/safe/wp-admin' ) );
	}
}
