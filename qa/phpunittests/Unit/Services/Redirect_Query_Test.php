<?php
/**
 * Unit tests for redirect path helpers.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use PressWOW\Redirect\Services\Redirect_Query;

final class Redirect_Query_Test extends TestCase {

	public function test_normalize_path_keeps_full_urls_unchanged(): void {
		self::assertSame( 'https://example.com/path', Redirect_Query::normalize_path( 'https://example.com/path' ) );
		self::assertSame( 'http://example.com/path', Redirect_Query::normalize_path( ' http://example.com/path ' ) );
		self::assertSame( 'HTTPS://EXAMPLE.COM/Path', Redirect_Query::normalize_path( 'HTTPS://EXAMPLE.COM/Path' ) );
		self::assertSame( 'HTTP://example.com/path', Redirect_Query::normalize_path( ' HTTP://example.com/path ' ) );
	}

	public function test_normalize_path_adds_leading_slash_to_relative_paths(): void {
		self::assertSame( '/old-page', Redirect_Query::normalize_path( 'old-page' ) );
		self::assertSame( '/old-page', Redirect_Query::normalize_path( '/old-page' ) );
		self::assertSame( '', Redirect_Query::normalize_path( '   ' ) );
	}

	public function test_blocked_source_detection_is_case_insensitive(): void {
		self::assertTrue( Redirect_Query::is_blocked_source( '/wp-login.php' ) );
		self::assertTrue( Redirect_Query::is_blocked_source( 'WP-ADMIN/edit.php' ) );
		self::assertTrue( Redirect_Query::is_blocked_source( '/Wp-Includes/js/wp-util.js' ) );
		self::assertFalse( Redirect_Query::is_blocked_source( '/safe-admin-guide' ) );
	}
}
