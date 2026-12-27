<?php
/**
 * Unit tests for redirect source patterns.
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

	public function test_detects_plain_and_percent_encoded_wildcards(): void {
		self::assertTrue( $this->pattern->is_wildcard( '/plain/*' ) );
		self::assertTrue( $this->pattern->is_wildcard( '/encoded/%2A' ) );
		self::assertFalse( $this->pattern->is_wildcard( '/encoded/%252A' ) );
		self::assertFalse( $this->pattern->is_wildcard( 'https://example.com/*' ) );
	}

	public function test_normalizes_once_without_collapsing_path_structure(): void {
		self::assertSame( '/encoded path', $this->pattern->normalize( 'encoded%20path' ) );
		self::assertSame( '/encoded%20path', $this->pattern->normalize( '/encoded%2520path' ) );
		self::assertSame( '//one/../two/', $this->pattern->normalize( '//one/../two/' ) );
	}

	public function test_exact_matching_is_case_insensitive_and_ignores_trailing_slashes(): void {
		self::assertTrue( $this->pattern->matches( '/Exact.Path', '/exact.path/' ) );
		self::assertTrue( $this->pattern->matches( '/exact/', '/EXACT' ) );
		self::assertFalse( $this->pattern->matches( '/', '/' ) );
	}

	public function test_wildcard_matches_empty_text_and_slashes_but_preserves_written_boundaries(): void {
		self::assertTrue( $this->pattern->matches( '/xyz/*', '/xyz/' ) );
		self::assertTrue( $this->pattern->matches( '/xyz/*', '/XYZ/a/b' ) );
		self::assertFalse( $this->pattern->matches( '/xyz/*', '/xyz' ) );
		self::assertTrue( $this->pattern->matches( '/shop/*/edit', '/shop/category/item/edit' ) );
		self::assertFalse( $this->pattern->matches( '/shop/*/edit', '/shop/category/item/edit/' ) );
	}

	public function test_matching_decodes_patterns_and_requests_once(): void {
		self::assertTrue( $this->pattern->matches( '/encoded%20path/*', '/encoded%20path/item' ) );
		self::assertTrue( $this->pattern->matches( '/wild/%2A', '/wild/anything/here' ) );
		self::assertTrue( $this->pattern->matches( '/literal/%252A', '/literal/%252A' ) );
		self::assertFalse( $this->pattern->matches( '/literal/%252A', '/literal/value' ) );
	}

	public function test_literal_regex_characters_are_not_treated_as_patterns(): void {
		self::assertTrue( $this->pattern->matches( '/a.+(b)[c]', '/a.+(b)[c]' ) );
		self::assertFalse( $this->pattern->matches( '/a.+(b)[c]', '/axxxbc' ) );
	}

	public function test_absolute_url_sources_never_match(): void {
		self::assertFalse( $this->pattern->matches( 'https://example.com/path', '/path' ) );
		self::assertFalse( $this->pattern->matches( 'HTTP://EXAMPLE.COM/path', '/path' ) );
	}

	public function test_specificity_counts_decoded_literal_characters(): void {
		self::assertSame( 4, $this->pattern->specificity( '/a*b*c' ) );
		self::assertSame( 4, $this->pattern->specificity( '/a%20b*' ) );
	}

	public function test_generates_apache_patterns_for_exact_and_wildcard_sources(): void {
		self::assertSame( '^exact\.path/?$', $this->pattern->to_apache_pattern( '/exact.path' ) );
		self::assertSame( '^xyz/.*$', $this->pattern->to_apache_pattern( '/xyz/*' ) );
		self::assertSame( '^shop/.*/edit$', $this->pattern->to_apache_pattern( '/shop/*/edit' ) );
		self::assertSame( '^(?=.+).*$', $this->pattern->to_apache_pattern( '/*' ) );
	}

	public function test_apache_patterns_escape_decoded_configuration_whitespace(): void {
		self::assertSame( '^has\\x20space/?$', $this->pattern->to_apache_pattern( '/has%20space' ) );
		self::assertSame( '^has\\x0Abreak/?$', $this->pattern->to_apache_pattern( '/has%0Abreak' ) );
		self::assertSame( '^has\\x0Dbreak/?$', $this->pattern->to_apache_pattern( '/has%0Dbreak' ) );
	}

	public function test_protected_prefixes_are_decoded_and_case_insensitive(): void {
		self::assertTrue( $this->pattern->is_protected_path( '/WP-ADMIN/options.php' ) );
		self::assertTrue( $this->pattern->is_protected_path( '/wp%2Dlogin.php' ) );
		self::assertTrue( $this->pattern->is_protected_path( '/wp-administrator' ) );
		self::assertTrue( $this->pattern->is_protected_path( '/wp-login.php-old' ) );
		self::assertFalse( $this->pattern->is_protected_path( '/safe/wp-admin' ) );
	}
}
