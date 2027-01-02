<?php
/**
 * Integration coverage for canonical request origins.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

// Test requests deliberately override endpoint globals and trap unsafe redirects.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.SafeRedirect.wp_redirect_wp_redirect

use PressWOW\Redirect\Features\RedirectDomain\Feature;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Services\Redirect_Runtime;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class RedirectDomainTest extends Redirect_Test_Case {

	private Feature $feature;
	private array $original_server;
	private bool $original_force_ssl_admin;

	public function set_up(): void {
		$this->original_server = $_SERVER;
		parent::set_up();
		$this->original_force_ssl_admin = force_ssl_admin();
		remove_filter( 'option_home', '_config_wp_home' );
		remove_filter( 'option_siteurl', '_config_wp_siteurl' );
		update_option( 'home', 'https://www.example.org' );
		update_option( 'siteurl', 'https://installation.example.org/wordpress' );
		$this->feature = new Feature();
		$this->feature->register_hooks();
		$this->request( 'alias.example.org', false, '/missing-page/' );
	}

	public function tear_down(): void {
		remove_action( 'template_redirect', array( $this->feature, 'maybe_redirect' ), PHP_INT_MAX );
		remove_action( 'admin_init', array( $this->feature, 'maybe_redirect' ), PHP_INT_MAX );
		remove_action( 'login_init', array( $this->feature, 'maybe_redirect' ), PHP_INT_MAX );
		remove_action( 'rest_api_init', array( $this->feature, 'redirect_rest_request' ), PHP_INT_MAX );
		remove_action( 'wp_loaded', array( $this->feature, 'redirect_direct_request' ), PHP_INT_MAX );
		remove_filter( 'wp_redirect', array( $this->feature, 'normalize_redirect' ), PHP_INT_MAX );
		remove_filter( 'redirect_canonical', array( $this->feature, 'normalize_canonical_redirect' ), PHP_INT_MAX );
		force_ssl_admin( $this->original_force_ssl_admin );
		parent::tear_down();
		$_SERVER = $this->original_server;
	}

	/**
	 * @dataProvider request_cases
	 */
	public function test_corrects_request_origin_without_resolving_a_page( string $host, bool $https, string $method, int $status ): void {
		$this->request( $host, $https, '/does-not-exist/?a=1&a=2&encoded=%2F%20&plus=one+two', $method );
		self::assertSame(
			array( 'location' => 'https://www.example.org/does-not-exist/?a=1&a=2&encoded=%2F%20&plus=one+two', 'status' => $status ),
			$this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) )
		);
	}

	/**
	 * @return array<string, array{string, bool, string, int}>
	 */
	public static function request_cases(): array {
		return array(
			'both wrong'     => array( 'example.org', false, 'GET', 301 ),
			'domain only'    => array( 'alias.example.org', true, 'HEAD', 301 ),
			'protocol only'  => array( 'www.example.org', false, 'GET', 301 ),
			'post preserved' => array( 'example.org', false, 'POST', 308 ),
			'put preserved'  => array( 'example.org', false, 'PUT', 308 ),
		);
	}

	public function test_canonical_origins_configured_port_subdir_double_slash_and_ignores_forwarded_headers(): void {
		foreach ( array( 'www.example.org', 'WWW.EXAMPLE.ORG', 'www.example.org:443' ) as $host ) {
			$this->request( $host, true, '/missing/' );
			self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) ), $host );
		}

		// Untrusted forwarding headers must never override is_ssl() or configured home host.
		$this->request( 'www.example.org', false, '/missing/' );
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
		$_SERVER['HTTP_X_FORWARDED_HOST']  = 'evil.example.net';
		self::assertSame(
			array( 'location' => 'https://www.example.org/missing/', 'status' => 301 ),
			$this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) )
		);
		unset( $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_HOST'] );

		update_option( 'home', 'https://www.example.org:8443/site' );
		$this->request( 'www.example.org', true, '/site/blog/?raw=%252F' );
		self::assertSame( 'https://www.example.org:8443/site/blog/?raw=%252F', $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) )['location'] ?? null );

		$this->request( 'www.example.org:8443', true, '/site/blog/' );
		self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) ) );

		update_option( 'home', 'https://www.example.org' );
		$this->request( 'alias.example.org', false, '//evil.example.net/path?raw=%2F' );
		self::assertSame( 'https://www.example.org//evil.example.net/path?raw=%2F', $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) )['location'] ?? null );
	}

	/**
	 * @dataProvider redirect_targets
	 */
	public function test_existing_redirects_receive_canonical_local_origins( string $target, string $expected ): void {
		self::assertSame(
			array( 'location' => $expected, 'status' => 302 ),
			$this->run_trapped_redirect( static fn () => wp_redirect( $target, 302 ) )
		);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function redirect_targets(): array {
		return array(
			'current alias' => array( 'http://alias.example.org/new/?x=%2F#part', 'http://alias.example.org/new/?x=%2F#part' ),
			'public host'   => array( 'http://www.example.org/new/', 'https://www.example.org/new/' ),
			'www variant'   => array( 'http://example.org/new/', 'https://www.example.org/new/' ),
			'install host'  => array( 'http://installation.example.org/wordpress/wp-login.php', 'https://www.example.org/wordpress/wp-login.php' ),
			'relative'      => array( '/new/?x=1#part', 'https://www.example.org/new/?x=1#part' ),
			'external'      => array( 'https://external.example.net/new/', 'https://external.example.net/new/' ),
		);
	}

	public function test_manual_and_canonical_redirects_combine_and_handle_non_strings(): void {
		$query   = new Redirect_Query();
		$runtime = new Redirect_Runtime( $query, new Htaccess_Manager( $query ) );
		add_action( 'template_redirect', array( $runtime, 'match_request' ), 1 );
		self::assertIsInt( $query->create_redirect( '/old/', '/new/', 301 ) );
		self::assertIsInt( $query->create_redirect( '/ext/', 'https://alias.example.org/new/', 302 ) );

		try {
			$this->request( 'alias.example.org', false, '/old/?incoming=1' );
			self::assertSame( 'https://www.example.org/new/?incoming=1', $this->run_trapped_redirect( static fn () => do_action( 'template_redirect' ) )['location'] ?? null );

			$this->request( 'alias.example.org', false, '/ext/' );
			self::assertSame( array( 'location' => 'https://alias.example.org/new/', 'status' => 302 ), $this->run_trapped_redirect( static fn () => do_action( 'template_redirect' ) ) );
		} finally {
			remove_action( 'template_redirect', array( $runtime, 'match_request' ), 1 );
		}

		$this->request( 'alias.example.org:8080', false, '/missing/?a=1&a=2&raw=%2F+value' );
		$core_target = 'http://alias.example.org/corrected/?a=1&a=2&raw=%2F+value';
		self::assertSame( 'https://www.example.org/corrected/?a=1&a=2&raw=%2F+value', apply_filters( 'redirect_canonical', $core_target, 'http://alias.example.org:8080/missing/?a=1&a=2&raw=%2F+value' ) );
		self::assertSame( $core_target, $this->feature->normalize_redirect( $core_target ) );

		self::assertFalse( $this->feature->normalize_redirect( false ) );
		self::assertNull( $this->feature->normalize_redirect( null ) );
		self::assertSame( '', $this->feature->normalize_redirect( '' ) );
		self::assertNull( $this->feature->normalize_canonical_redirect( null ) );
		self::assertFalse( apply_filters( 'redirect_canonical', false, 'http://alias.example.org/missing/' ) );
	}

	public function test_non_public_and_direct_endpoints_preserve_post_and_skip_internal_rest(): void {
		self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'redirect_rest_request' ) ) );

		foreach ( array( 'admin_init' => 'dashboard', 'login_init' => 'front' ) as $hook => $screen ) {
			set_current_screen( $screen );
			$this->request( 'alias.example.org', false, '/wp-login.php', 'POST' );
			try {
				self::assertSame( array( 'location' => 'https://www.example.org/wp-login.php', 'status' => 308 ), $this->run_trapped_redirect( static fn () => do_action( $hook ) ) );
			} finally {
				set_current_screen( 'front' );
			}
		}

		global $pagenow;
		$original_pagenow = $pagenow;
		$pagenow          = 'wp-comments-post.php';
		$this->request( 'alias.example.org', false, '/wp-comments-post.php', 'POST' );
		try {
			self::assertSame( array( 'location' => 'https://www.example.org/wp-comments-post.php', 'status' => 308 ), $this->run_trapped_redirect( array( $this->feature, 'redirect_direct_request' ) ) );
		} finally {
			$pagenow = $original_pagenow;
		}
	}

	/**
	 * @dataProvider https_auth_policies
	 */
	public function test_https_auth_policies_upgrade_post_without_downgrading_to_http_home( string $policy, string $uri, string $screen, ?string $page ): void {
		global $pagenow;
		$original_pagenow = $pagenow;
		$original_cookies = $_COOKIE;

		update_option( 'home', 'http://www.example.org' );
		force_ssl_admin( 'force_ssl_admin' === $policy );
		set_current_screen( $screen );
		if ( null !== $page ) {
			$pagenow = $page;
		}
		if ( 'filter' === $policy ) {
			add_filter( 'secure_auth_redirect', '__return_true' );
		} elseif ( 'user' === $policy ) {
			$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
			update_user_option( $user_id, 'use_ssl', true );
			$_COOKIE[ AUTH_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'auth' );
		}

		try {
			$this->request( 'alias.example.org', false, $uri, 'POST' );
			self::assertSame( array( 'location' => 'https://www.example.org' . $uri, 'status' => 308 ), $this->run_trapped_redirect( array( $this->feature, 'redirect_direct_request' ) ) );

			$this->request( 'www.example.org', true, $uri, 'POST' );
			self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) ) );
		} finally {
			remove_filter( 'secure_auth_redirect', '__return_true' );
			$_COOKIE = $original_cookies;
			$pagenow = $original_pagenow;
			set_current_screen( 'front' );
		}
	}

	/**
	 * @return array<string, array{string, string, string, ?string}>
	 */
	public static function https_auth_policies(): array {
		return array(
			'force_ssl_admin login' => array( 'force_ssl_admin', '/wp-login.php?redirect_to=%2Fwp-admin%2F', 'front', 'wp-login.php' ),
			'force_ssl_admin admin' => array( 'force_ssl_admin', '/wp-admin/options.php', 'dashboard', null ),
			'secure_auth filter'    => array( 'filter', '/wp-admin/options.php', 'dashboard', null ),
			'user use_ssl option'   => array( 'user', '/wp-admin/options.php', 'dashboard', null ),
		);
	}

	private function request( string $host, bool $https, string $uri, string $method = 'GET' ): void {
		$_SERVER['HTTP_HOST']      = $host;
		$_SERVER['HTTPS']          = $https ? 'on' : 'off';
		$_SERVER['SERVER_PORT']    = $https ? '443' : '80';
		$_SERVER['REQUEST_URI']    = $uri;
		$_SERVER['REQUEST_METHOD'] = $method;
	}
}
