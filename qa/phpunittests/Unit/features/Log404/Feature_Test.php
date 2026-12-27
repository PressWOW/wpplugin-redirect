<?php
/**
 * Unit tests for the 404 Log feature contract and admin referrer filter.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Features\Log404;

use PHPUnit\Framework\TestCase;
use PressWOW\Redirect\Contracts\Admin_Feature_Interface;
use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Features\Log404\Feature;

final class Feature_Test extends TestCase {

	private Feature $feature;

	protected function setUp(): void {
		$this->feature = new Feature();
	}

	public function test_feature_implements_feature_and_admin_contracts(): void {
		self::assertInstanceOf( Feature_Interface::class, $this->feature );
		self::assertInstanceOf( Admin_Feature_Interface::class, $this->feature );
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
		return array(
			'exact wp-admin without trailing slash' => array(
				'https://example.com/wp-admin',
				'https://example.com/wp-admin/',
			),
			'exact wp-admin with trailing slash'    => array(
				'https://example.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'nested admin screen with query'        => array(
				'https://example.com/wp-admin/post.php?post=42&action=edit',
				'https://example.com/wp-admin/',
			),
			'query-only on wp-admin root'           => array(
				'https://example.com/wp-admin?foo=bar',
				'https://example.com/wp-admin/',
			),
			'fragment on wp-admin root'             => array(
				'https://example.com/wp-admin#top',
				'https://example.com/wp-admin/',
			),
			'network admin screen'                  => array(
				'https://example.com/wp-admin/network/sites.php',
				'https://example.com/wp-admin/',
			),
			'mixed-case host and path'              => array(
				'https://EXAMPLE.COM/WP-Admin/Edit.php',
				'https://example.com/wp-admin/',
			),
			'single-encoded character in path'      => array(
				'https://example.com/%77p-admin/post.php',
				'https://example.com/wp-admin/',
			),
			'dot segment staying inside wp-admin'   => array(
				'https://example.com/wp-admin/./post.php',
				'https://example.com/wp-admin/',
			),
			'parent segment staying inside wp-admin' => array(
				'https://example.com/wp-admin/sub/../post.php',
				'https://example.com/wp-admin/',
			),
			'repeated slashes in path'              => array(
				'https://example.com//wp-admin//post.php',
				'https://example.com/wp-admin/',
			),
			'subdirectory install with slash'       => array(
				'https://example.com/blog/wp-admin/',
				'https://example.com/blog/wp-admin/',
			),
			'subdirectory install without slash'    => array(
				'https://example.com/blog/wp-admin',
				'https://example.com/blog/wp-admin/',
			),
			'subdirectory install nested query'     => array(
				'https://example.com/blog/wp-admin/edit.php?post_type=page',
				'https://example.com/blog/wp-admin/',
			),
			'wp subdirectory install'               => array(
				'https://example.com/wp/wp-admin/post.php',
				'https://example.com/wp/wp-admin/',
			),
			'explicit default https port'           => array(
				'https://example.com:443/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'explicit default http port'            => array(
				'http://example.com:80/wp-admin/',
				'http://example.com/wp-admin/',
			),
			'http referrer against https admin'     => array(
				'http://example.com/wp-admin/edit.php',
				'https://example.com/wp-admin/',
			),
			'https referrer against http admin'     => array(
				'https://example.com/wp-admin/edit.php',
				'http://example.com/wp-admin/',
			),
			'matching custom port'                  => array(
				'http://localhost:8929/wp-admin/edit.php',
				'http://localhost:8929/wp-admin/',
			),
			'ipv6 host and port'                    => array(
				'http://[::1]:8080/wp-admin/post.php',
				'http://[::1]:8080/wp-admin/',
			),
			'surrounding whitespace'                => array(
				'  https://example.com/wp-admin/  ',
				'https://example.com/wp-admin/',
			),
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
		return array(
			'empty referrer'                          => array(
				'',
				'https://example.com/wp-admin/',
			),
			'same-site homepage'                      => array(
				'https://example.com/',
				'https://example.com/wp-admin/',
			),
			'same-site frontend page'                 => array(
				'https://example.com/about/',
				'https://example.com/wp-admin/',
			),
			'prefix near miss with slash'             => array(
				'https://example.com/wp-admin-fake/',
				'https://example.com/wp-admin/',
			),
			'prefix near miss nested path'            => array(
				'https://example.com/wp-admin-fake/post.php',
				'https://example.com/wp-admin/',
			),
			'prefix near miss php file'               => array(
				'https://example.com/wp-admin.php',
				'https://example.com/wp-admin/',
			),
			'prefix near miss administrator'          => array(
				'https://example.com/wp-administrator/',
				'https://example.com/wp-admin/',
			),
			'root admin referrer on subdir install'   => array(
				'https://example.com/wp-admin/edit.php',
				'https://example.com/blog/wp-admin/',
			),
			'subdir admin referrer on root install'   => array(
				'https://example.com/blog/wp-admin/edit.php',
				'https://example.com/wp-admin/',
			),
			'subdir prefix near miss'                 => array(
				'https://example.com/blog/wp-admin-fake/',
				'https://example.com/blog/wp-admin/',
			),
			'frontend query containing wp-admin'      => array(
				'https://example.com/page/?redirect_to=https://example.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'frontend fragment containing wp-admin'   => array(
				'https://example.com/page/#/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'dot segment escaping wp-admin'           => array(
				'https://example.com/wp-admin/../public/',
				'https://example.com/wp-admin/',
			),
			'encoded dot segment escaping wp-admin'   => array(
				'https://example.com/wp-admin/%2e%2e/public/',
				'https://example.com/wp-admin/',
			),
			'parent segment escaping to root'         => array(
				'https://example.com/wp-admin/..',
				'https://example.com/wp-admin/',
			),
			'double-encoded wp-admin'                 => array(
				'https://example.com/%2577p-admin/post.php',
				'https://example.com/wp-admin/',
			),
			'external domain with wp-admin'           => array(
				'https://evil.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'suffix spoofed host'                     => array(
				'https://example.com.evil.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'prefix spoofed host'                     => array(
				'https://evil-example.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'subdomain mismatch'                      => array(
				'https://sub.example.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'userinfo host spoof'                     => array(
				'https://example.com@evil.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'userinfo credentials on same host'       => array(
				'https://user:pass@example.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'backslash userinfo spoof'                => array(
				'https://evil.com\\@example.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'backslash host spoof'                    => array(
				'https://example.com\\evil.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'backslash in path after wp-admin'        => array(
				'https://example.com/wp-admin\\post.php',
				'https://example.com/wp-admin/',
			),
			'different custom port against default'   => array(
				'https://example.com:8443/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'wrong explicit port'                     => array(
				'http://localhost:8928/wp-admin/',
				'http://localhost:8929/wp-admin/',
			),
			'missing port against explicit port'      => array(
				'http://localhost/wp-admin/',
				'http://localhost:8929/wp-admin/',
			),
			'cross-scheme mismatched port 443'        => array(
				'http://example.com:443/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'ftp scheme'                              => array(
				'ftp://example.com/wp-admin/',
				'https://example.com/wp-admin/',
			),
			'javascript pseudo-scheme'                => array(
				'javascript:alert(1)',
				'https://example.com/wp-admin/',
			),
			'root-relative referrer'                  => array(
				'/wp-admin/post.php',
				'https://example.com/wp-admin/',
			),
			'scheme-relative referrer'                => array(
				'//example.com/wp-admin/post.php',
				'https://example.com/wp-admin/',
			),
			'ascii control characters in referrer'    => array(
				"https://example.com/wp-admin/\r\n",
				'https://example.com/wp-admin/',
			),
			'empty admin url fails closed'            => array(
				'https://example.com/about/',
				'',
			),
			'root admin url fails closed'             => array(
				'https://example.com/about/',
				'https://example.com/',
			),
		);
	}
}
