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
use PressWOW\Redirect\Features\ManualRedirects\Feature as Manual_Feature;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;
use PressWOW\Redirect\Tests\Support\Redirect_Trapped_Exception;

final class RedirectDomainTest extends Redirect_Test_Case {

	private Feature $feature;

	private array $original_server;

	private bool $original_force_ssl_admin;

	private ?array $captured_redirect = null;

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
		// Register after normalization, at the same final priority.
		add_filter( 'wp_redirect_status', array( $this, 'trap_redirect' ), PHP_INT_MAX, 2 );
		$this->request( 'alias.example.org', false, '/missing-page/' );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect_status', array( $this, 'trap_redirect' ), PHP_INT_MAX );
		force_ssl_admin( $this->original_force_ssl_admin );
		parent::tear_down();
		$_SERVER = $this->original_server;
	}

	public function trap_redirect( int $status, string $location ): int {
		$this->captured_redirect = array(
			'location' => $location,
			'status'   => $status,
		);
		throw new Redirect_Trapped_Exception();
	}

	/** @dataProvider request_cases */
	public function test_corrects_request_origin_without_resolving_a_page( string $host, bool $https, string $method, int $status ): void {
		$this->request( $host, $https, '/does-not-exist/?a=1&a=2&encoded=%2F%20&plus=one+two', $method );
		$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
		self::assertSame(
			array(
				'location' => 'https://www.example.org/does-not-exist/?a=1&a=2&encoded=%2F%20&plus=one+two',
				'status'   => $status,
			),
			$this->captured_redirect
		);
	}

	public static function request_cases(): array {
		return array(
			'both wrong'     => array( 'example.org', false, 'GET', 301 ),
			'domain only'    => array( 'alias.example.org', true, 'HEAD', 301 ),
			'protocol only'  => array( 'www.example.org', false, 'GET', 301 ),
			'post preserved' => array( 'example.org', false, 'POST', 308 ),
			'put preserved'  => array( 'example.org', false, 'PUT', 308 ),
		);
	}

	/** @dataProvider canonical_hosts */
	public function test_canonical_origin_does_not_redirect( string $host ): void {
		$this->request( $host, true, '/missing/' );
		$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
		self::assertNull( $this->captured_redirect );
	}

	public static function canonical_hosts(): array {
		return array(
			array( 'www.example.org' ),
			array( 'WWW.EXAMPLE.ORG' ),
			array( 'www.example.org:443' ),
		);
	}

	public function test_uses_configured_port_without_duplicating_home_subdirectory(): void {
		update_option( 'home', 'https://www.example.org:8443/site' );
		$this->request( 'www.example.org', true, '/site/blog/?raw=%252F' );
		$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
		self::assertSame( 'https://www.example.org:8443/site/blog/?raw=%252F', $this->captured_redirect['location'] );
		$this->captured_redirect = null;
		$this->request( 'www.example.org:8443', true, '/site/blog/' );
		$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
		self::assertNull( $this->captured_redirect );
	}

	/** @dataProvider redirect_targets */
	public function test_existing_redirects_receive_canonical_local_origins( string $target, string $expected ): void {
		$this->run_redirect(
			static function () use ( $target ): void {
				wp_redirect( $target, 302 );
			}
		);
		self::assertSame(
			array(
				'location' => $expected,
				'status'   => 302,
			),
			$this->captured_redirect
		);
	}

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

	public function test_manual_redirect_runs_before_origin_fallback_and_combines_correction(): void {
		$manual = new Manual_Feature();
		$manual->register_hooks();
		self::assertIsInt( ( new Redirect_Query() )->create_redirect( '/old/', '/new/', 301 ) );
		$this->request( 'alias.example.org', false, '/old/?incoming=1' );
		$this->run_redirect(
			static function (): void {
				do_action( 'template_redirect' );
			}
		);
		self::assertSame( 'https://www.example.org/new/?incoming=1', $this->captured_redirect['location'] );
	}

	public function test_core_canonical_priority_precedes_domain_fallback(): void {
		self::assertSame( PHP_INT_MAX, has_action( 'template_redirect', array( $this->feature, 'maybe_redirect' ) ) );
		self::assertSame( 10, has_action( 'template_redirect', 'redirect_canonical' ) );
		// An earlier redirect must preserve its corrected path in the single response.
		add_action(
			'template_redirect',
			static function (): void {
				wp_redirect( 'http://example.org/canonical-path/', 301 );
			},
			9
		);
		$this->run_redirect(
			static function (): void {
				do_action( 'template_redirect' );
			}
		);
		self::assertSame( 'https://www.example.org/canonical-path/', $this->captured_redirect['location'] );
	}

	public function test_manual_external_target_matching_incoming_host_remains_external(): void {
		$manual = new Manual_Feature();
		$manual->register_hooks();
		self::assertIsInt( ( new Redirect_Query() )->create_redirect( '/old/', 'https://alias.example.org/new/', 302 ) );
		$this->request( 'alias.example.org', false, '/old/' );
		$this->run_redirect(
			static function (): void {
				do_action( 'template_redirect' );
			}
		);
		self::assertSame(
			array(
				'location' => 'https://alias.example.org/new/',
				'status'   => 302,
			),
			$this->captured_redirect
		);
	}

	/** @dataProvider endpoint_hooks */
	public function test_non_public_endpoints_preserve_request_method( string $hook ): void {
		set_current_screen( 'admin_init' === $hook ? 'dashboard' : 'front' );
		$this->request( 'alias.example.org', false, '/wp-login.php', 'POST' );
		self::assertSame( PHP_INT_MAX, has_action( $hook, array( $this->feature, 'maybe_redirect' ) ) );
		try {
			$this->run_redirect(
				static function () use ( $hook ): void {
					do_action( $hook );
				}
			);
			self::assertSame(
				array(
					'location' => 'https://www.example.org/wp-login.php',
					'status'   => 308,
				),
				$this->captured_redirect
			);
		} finally {
			set_current_screen( 'front' );
		}
	}

	public static function endpoint_hooks(): array {
		return array( array( 'admin_init' ), array( 'login_init' ) );
	}

	public function test_internal_rest_dispatch_does_not_redirect(): void {
		$this->run_redirect( array( $this->feature, 'redirect_rest_request' ) );
		self::assertNull( $this->captured_redirect );
	}

	public function test_cancelled_redirect_stays_cancelled(): void {
		self::assertFalse( $this->feature->normalize_redirect( false ) );
	}

	public function test_redirect_filters_handle_null_and_non_string_values_without_type_error(): void {
		self::assertNull( $this->feature->normalize_redirect( null ) );
		self::assertSame( '', $this->feature->normalize_redirect( '' ) );
		self::assertNull( $this->feature->normalize_canonical_redirect( null ) );
		self::assertFalse( $this->feature->normalize_canonical_redirect( false ) );
	}

	public function test_core_canonical_port_correction_also_corrects_alias_and_preserves_url_suffix(): void {
		$this->request( 'alias.example.org:8080', false, '/missing/?a=1&a=2&raw=%2F+value' );
		$core_target = 'http://alias.example.org/corrected/?a=1&a=2&raw=%2F+value';
		self::assertSame( PHP_INT_MAX, has_filter( 'redirect_canonical', array( $this->feature, 'normalize_canonical_redirect' ) ) );
		self::assertSame(
			'https://www.example.org/corrected/?a=1&a=2&raw=%2F+value',
			apply_filters( 'redirect_canonical', $core_target, 'http://alias.example.org:8080/missing/?a=1&a=2&raw=%2F+value' )
		);
		self::assertSame( $core_target, $this->feature->normalize_redirect( $core_target ), 'General redirect destinations must not inherit the core-only alias handling.' );
	}

	public function test_cancelled_core_canonical_redirect_stays_cancelled(): void {
		self::assertFalse( apply_filters( 'redirect_canonical', false, 'http://alias.example.org/missing/' ) );
	}

	public function test_double_slash_path_cannot_replace_destination_host(): void {
		$this->request( 'alias.example.org', false, '//evil.example.net/path?raw=%2F' );
		$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
		self::assertSame( 'https://www.example.org//evil.example.net/path?raw=%2F', $this->captured_redirect['location'] );
	}

	public function test_login_ssl_upgrade_preserves_post_before_core_and_never_downgrades_to_http_home(): void {
		global $pagenow;
		$original_pagenow = $pagenow;
		$pagenow          = 'wp-login.php';
		update_option( 'home', 'http://www.example.org' );
		force_ssl_admin( true );
		$this->request( 'alias.example.org', false, '/wp-login.php?redirect_to=%2Fwp-admin%2F', 'POST' );
		try {
			$this->run_redirect( array( $this->feature, 'redirect_direct_request' ) );
			self::assertSame(
				array(
					'location' => 'https://www.example.org/wp-login.php?redirect_to=%2Fwp-admin%2F',
					'status'   => 308,
				),
				$this->captured_redirect
			);
			$this->captured_redirect = null;
			$this->request( 'www.example.org', true, '/wp-login.php?redirect_to=%2Fwp-admin%2F', 'POST' );
			$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
			self::assertNull( $this->captured_redirect, 'The HTTPS login must not redirect back to HTTP.' );
		} finally {
			$pagenow = $original_pagenow;
		}
	}

	public function test_admin_ssl_upgrade_preserves_post_before_core_auth_redirect(): void {
		update_option( 'home', 'http://www.example.org' );
		force_ssl_admin( true );
		set_current_screen( 'dashboard' );
		$this->request( 'alias.example.org', false, '/wp-admin/options.php', 'POST' );
		try {
			$this->run_redirect( array( $this->feature, 'redirect_direct_request' ) );
			self::assertSame(
				array(
					'location' => 'https://www.example.org/wp-admin/options.php',
					'status'   => 308,
				),
				$this->captured_redirect
			);
			$this->captured_redirect = null;
			$this->request( 'www.example.org', true, '/wp-admin/options.php', 'POST' );
			$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
			self::assertNull( $this->captured_redirect );
		} finally {
			set_current_screen( 'front' );
		}
	}

	public function test_direct_comment_submission_preserves_method_and_path(): void {
		global $pagenow;
		$original_pagenow = $pagenow;
		$pagenow          = 'wp-comments-post.php';
		$this->request( 'alias.example.org', false, '/wp-comments-post.php', 'POST' );
		try {
			$this->run_redirect( array( $this->feature, 'redirect_direct_request' ) );
			self::assertSame(
				array(
					'location' => 'https://www.example.org/wp-comments-post.php',
					'status'   => 308,
				),
				$this->captured_redirect
			);
		} finally {
			$pagenow = $original_pagenow;
		}
	}

	/** @dataProvider admin_ssl_policies */
	public function test_additional_admin_https_policies_preserve_submissions( string $policy ): void {
		$original_cookies = $_COOKIE;
		update_option( 'home', 'http://www.example.org' );
		force_ssl_admin( false );
		set_current_screen( 'dashboard' );
		if ( 'filter' === $policy ) {
			add_filter( 'secure_auth_redirect', '__return_true' );
		} else {
			$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
			update_user_option( $user_id, 'use_ssl', true );
			$_COOKIE[ AUTH_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'auth' );
			self::assertSame( $user_id, wp_validate_auth_cookie() );
		}

		try {
			$this->request( 'alias.example.org', false, '/wp-admin/options.php', 'POST' );
			$this->run_redirect( array( $this->feature, 'redirect_direct_request' ) );
			self::assertSame(
				array(
					'location' => 'https://www.example.org/wp-admin/options.php',
					'status'   => 308,
				),
				$this->captured_redirect
			);
			$this->captured_redirect = null;
			$this->request( 'www.example.org', true, '/wp-admin/options.php', 'POST' );
			$this->run_redirect( array( $this->feature, 'maybe_redirect' ) );
			self::assertNull( $this->captured_redirect );
		} finally {
			$_COOKIE = $original_cookies;
			set_current_screen( 'front' );
		}
	}

	public static function admin_ssl_policies(): array {
		return array( array( 'filter' ), array( 'user' ) );
	}

	private function request( string $host, bool $https, string $uri, string $method = 'GET' ): void {
		$_SERVER['HTTP_HOST']      = $host;
		$_SERVER['HTTPS']          = $https ? 'on' : 'off';
		$_SERVER['SERVER_PORT']    = $https ? '443' : '80';
		$_SERVER['REQUEST_URI']    = $uri;
		$_SERVER['REQUEST_METHOD'] = $method;
	}

	private function run_redirect( callable $callback ): void {
		try {
			$callback();
		} catch ( Redirect_Trapped_Exception $exception ) {
			// Capture Location and status before the request exits.
			unset( $exception );
		}
	}
}
