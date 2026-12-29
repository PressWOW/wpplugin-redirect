<?php
/**
 * Unit tests for 404 Log same-site admin referrer filtering.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Features\Log404;

use PHPUnit\Framework\TestCase;
use PressWOW\Redirect\Features\Log404\Feature;

final class Feature_Test extends TestCase {

	private Feature $feature;

	protected function setUp(): void {
		$this->feature = new Feature();
	}

	/**
	 * @dataProvider admin_referrer_match_provider
	 */
	public function test_filters_referrers_within_same_site_wp_admin( string $referrer, string $admin_url ): void {
		self::assertTrue( $this->feature->is_same_site_admin_referrer( $referrer, $admin_url ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function admin_referrer_match_provider(): array {
		$root = 'https://example.com/wp-admin/';

		return array(
			'exact without slash'   => array( 'https://example.com/wp-admin', $root ),
			'exact with slash'      => array( 'https://example.com/wp-admin/', $root ),
			'nested with query'     => array( 'https://example.com/wp-admin/post.php?post=42&action=edit', $root ),
			'query on root'         => array( 'https://example.com/wp-admin?foo=bar', $root ),
			'fragment on root'      => array( 'https://example.com/wp-admin#top', $root ),
			'mixed case'            => array( 'https://EXAMPLE.COM/WP-Admin/Edit.php', $root ),
			'single-encoded path'   => array( 'https://example.com/%77p-admin/post.php', $root ),
			'dot segments inside'   => array( 'https://example.com/wp-admin/sub/.././post.php', $root ),
			'repeated slashes'      => array( 'https://example.com//wp-admin//post.php', $root ),
			'subdir without slash'  => array( 'https://example.com/blog/wp-admin', 'https://example.com/blog/wp-admin/' ),
			'subdir nested query'   => array( 'https://example.com/blog/wp-admin/edit.php?post_type=page', 'https://example.com/blog/wp-admin/' ),
			'explicit default port' => array( 'https://example.com:443/wp-admin/', $root ),
			'explicit http 80 port' => array( 'http://example.com:80/wp-admin/', $root ),
			'cross-scheme http'     => array( 'http://example.com/wp-admin/edit.php', $root ),
			'matching custom port'  => array( 'http://localhost:8929/wp-admin/edit.php', 'http://localhost:8929/wp-admin/' ),
			'ipv6 host and port'    => array( 'http://[::1]:8080/wp-admin/post.php', 'http://[::1]:8080/wp-admin/' ),
			'surrounding space'     => array( '  https://example.com/wp-admin/  ', $root ),
		);
	}

	/**
	 * @dataProvider non_admin_referrer_provider
	 */
	public function test_keeps_non_admin_external_and_spoofed_referrers( string $referrer, string $admin_url ): void {
		self::assertFalse( $this->feature->is_same_site_admin_referrer( $referrer, $admin_url ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function non_admin_referrer_provider(): array {
		$root = 'https://example.com/wp-admin/';

		return array(
			'empty'                      => array( '', $root ),
			'frontend page'              => array( 'https://example.com/about/', $root ),
			'prefix near miss'           => array( 'https://example.com/wp-admin-fake/post.php', $root ),
			'prefix php file'            => array( 'https://example.com/wp-admin.php', $root ),
			'root ref on subdir install' => array( 'https://example.com/wp-admin/edit.php', 'https://example.com/blog/wp-admin/' ),
			'subdir ref on root install' => array( 'https://example.com/blog/wp-admin/edit.php', $root ),
			'wp-admin in query'          => array( 'https://example.com/page/?redirect_to=https://example.com/wp-admin/', $root ),
			'wp-admin in fragment'       => array( 'https://example.com/page/#/wp-admin/', $root ),
			'dot escape'                 => array( 'https://example.com/wp-admin/../public/', $root ),
			'encoded dot escape'         => array( 'https://example.com/wp-admin/%2e%2e/public/', $root ),
			'double-encoded wp-admin'    => array( 'https://example.com/%2577p-admin/post.php', $root ),
			'external domain'            => array( 'https://evil.com/wp-admin/', $root ),
			'suffix spoofed host'        => array( 'https://example.com.evil.com/wp-admin/', $root ),
			'subdomain mismatch'         => array( 'https://sub.example.com/wp-admin/', $root ),
			'userinfo spoof'             => array( 'https://example.com@evil.com/wp-admin/', $root ),
			'userinfo on same host'      => array( 'https://user:pass@example.com/wp-admin/', $root ),
			'backslash host spoof'       => array( 'https://example.com\\evil.com/wp-admin/', $root ),
			'backslash path'             => array( 'https://example.com/wp-admin\\post.php', $root ),
			'wrong custom port'          => array( 'http://localhost:8928/wp-admin/', 'http://localhost:8929/wp-admin/' ),
			'missing custom port'        => array( 'http://localhost/wp-admin/', 'http://localhost:8929/wp-admin/' ),
			'cross-scheme port 443'      => array( 'http://example.com:443/wp-admin/', $root ),
			'ftp scheme'                 => array( 'ftp://example.com/wp-admin/', $root ),
			'javascript scheme'          => array( 'javascript:alert(1)', $root ),
			'root-relative'              => array( '/wp-admin/post.php', $root ),
			'scheme-relative'            => array( '//example.com/wp-admin/post.php', $root ),
			'ascii control chars'        => array( "https://example.com/wp-admin/\r\n", $root ),
			'empty admin url'            => array( 'https://example.com/about/', '' ),
			'root admin url'             => array( 'https://example.com/about/', 'https://example.com/' ),
		);
	}
}
