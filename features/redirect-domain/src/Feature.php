<?php
/**
 * Correct request origins after existing redirects.
 *
 * @package PressWOW\Redirect\Features\RedirectDomain
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\RedirectDomain;

use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Redirect_Target;

final class Feature implements Feature_Interface {

	/** @var array<int, string> */
	private const DIRECT_ENDPOINTS = array(
		'xmlrpc.php',
		'wp-comments-post.php',
		'wp-trackback.php',
		'wp-signup.php',
		'wp-activate.php',
		'wp-mail.php',
		'wp-links-opml.php',
		'admin-ajax.php',
		'admin-post.php',
	);

	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), PHP_INT_MAX );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ), PHP_INT_MAX );
		add_action( 'login_init', array( $this, 'maybe_redirect' ), PHP_INT_MAX );
		add_action( 'rest_api_init', array( $this, 'redirect_rest_request' ), PHP_INT_MAX );
		add_action( 'wp_loaded', array( $this, 'redirect_direct_request' ), PHP_INT_MAX );
		add_filter( 'wp_redirect', array( $this, 'normalize_redirect' ), PHP_INT_MAX );
		add_filter( 'redirect_canonical', array( $this, 'normalize_canonical_redirect' ), PHP_INT_MAX );
	}

	public function redirect_rest_request(): void {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$this->maybe_redirect();
		}
	}

	public function redirect_direct_request(): void {
		global $pagenow;

		if ( ( $this->requires_admin_ssl() && ! is_ssl() ) || in_array( $pagenow, self::DIRECT_ENDPOINTS, true ) ) {
			$this->maybe_redirect();
		}
	}

	public function maybe_redirect(): void {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || headers_sent() ) {
			return;
		}

		$origin   = $this->canonical_origin();
		$raw_host = $_SERVER['HTTP_HOST'] ?? '';
		$raw_uri  = $_SERVER['REQUEST_URI'] ?? '';
		$host     = is_string( $raw_host ) ? wp_unslash( $raw_host ) : '';
		$uri      = is_string( $raw_uri ) ? wp_unslash( $raw_uri ) : '';
		$scheme   = is_ssl() ? 'https' : 'http';

		if ( '' === $origin || '' === $host || ! str_starts_with( $uri, '/' ) || 1 === preg_match( '/[\x00-\x20\x7f\\\\#]/', $uri ) ) {
			return;
		}

		$current = wp_parse_url( $scheme . '://' . $host );
		$target  = wp_parse_url( $origin );
		if ( ! is_array( $current ) || ! is_array( $target ) || empty( $current['host'] )
			|| isset( $current['user'] ) || isset( $current['pass'] ) || isset( $current['path'] ) || isset( $current['query'] ) || isset( $current['fragment'] ) ) {
			return;
		}

		$current_port = $current['port'] ?? ( 'https' === $scheme ? 443 : 80 );
		$target_port  = $target['port'] ?? ( 'https' === $target['scheme'] ? 443 : 80 );
		if ( strtolower( $current['host'] ) === strtolower( $target['host'] ) && $scheme === $target['scheme'] && $current_port === $target_port ) {
			return;
		}

		$raw_method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		$status     = in_array( strtoupper( is_string( $raw_method ) ? $raw_method : 'GET' ), array( 'GET', 'HEAD' ), true ) ? 301 : 308;
		if ( wp_safe_redirect( $origin . $uri, $status, 'PressWOW Redirect' ) ) {
			exit;
		}
	}

	public function normalize_redirect( mixed $location ): mixed {
		if ( ! is_string( $location ) || '' === $location ) {
			return $location;
		}

		$site_url = get_option( 'siteurl' );

		return ( new Redirect_Target( $this->canonical_origin(), is_string( $site_url ) ? $site_url : '' ) )->normalize( $location );
	}

	public function normalize_canonical_redirect( mixed $location ): mixed {
		if ( ! is_string( $location ) || '' === $location ) {
			return $location;
		}

		$origin     = $this->canonical_origin();
		$site_url   = get_option( 'siteurl' );
		$normalized = ( new Redirect_Target( $origin, is_string( $site_url ) ? $site_url : '' ) )->normalize( $location );
		$raw_host   = $_SERVER['HTTP_HOST'] ?? '';
		$alias      = ( is_ssl() ? 'https://' : 'http://' ) . ( is_string( $raw_host ) ? wp_unslash( $raw_host ) : '' );

		return ( new Redirect_Target( $origin, $alias ) )->normalize( $normalized );
	}

	private function requires_admin_ssl(): bool {
		global $pagenow;

		if ( ! is_admin() ) {
			return 'wp-login.php' === $pagenow && force_ssl_admin();
		}

		if ( apply_filters( 'secure_auth_redirect', is_ssl() || force_ssl_admin() ) ) {
			return true;
		}

		$scheme  = apply_filters( 'auth_redirect_scheme', '' );
		$user_id = wp_validate_auth_cookie( '', is_string( $scheme ) ? $scheme : '' );

		return is_int( $user_id ) && $user_id > 0 && (bool) get_user_option( 'use_ssl', $user_id );
	}

	private function canonical_origin(): string {
		$home   = get_option( 'home' );
		$origin = Redirect_Target::parse_origin( is_string( $home ) ? $home : '' );
		if ( '' === $origin ) {
			return '';
		}

		return $this->requires_admin_ssl() && str_starts_with( $origin, 'http://' )
		? 'https://' . substr( $origin, 7 )
		: $origin;
	}
}
