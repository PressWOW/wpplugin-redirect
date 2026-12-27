<?php
/**
 * 404 Log feature.
 *
 * Logs 404 errors with URL, referrer, and user agent. Provides an
 * admin page for reviewing logged entries, daily auto-cleanup,
 * and a quick action to create redirects from logged URLs.
 *
 * @package PressWOW\Redirect\Features\Log404
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\Log404;

use PressWOW\Redirect\Contracts\Admin_Feature_Interface;
use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Admin\Log_404_List_Page;
use PressWOW\Redirect\Admin\Feature_Settings;

/**
 * 404 Log feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * URL substrings that indicate bot/scanner traffic.
	 *
	 * Matched case-insensitively against the request URI.
	 *
	 * @var array<int, string>
	 */
	private const SPAM_URL_PATTERNS = array(
		'.php',
		'config.',
		'swagger',
		'api',
		'cgi-bin',
		'.vscode',
		'vite',
		'graphql',
	);

	/**
	 * Root-anchored directory paths that should never be stored in the 404 log.
	 *
	 * @var array<int, string>
	 */
	private const IGNORED_ROOT_PATHS = array(
		'/wp-content/plugins',
		'/wp-content/themes',
		'/wp-admin',
		'/wp-includes',
	);

	/**
	 * Filename extensions that should never be stored in the 404 log.
	 *
	 * @var array<int, string>
	 */
	private const IGNORED_FILE_EXTENSIONS = array(
		'.json',
		'.txt',
		'.md',
		'.xml',
	);

	/**
	 * Log table service.
	 *
	 * @var Log_404_Table
	 */
	private Log_404_Table $log_table;

	/**
	 * Register WordPress hooks.
	 *
	 * Called on both admin and frontend for active features.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		$this->log_table = new Log_404_Table();

		// Ensure table exists (version-gated).
		add_action( 'admin_init', array( Log_404_Table::class, 'maybe_create_table' ) );

		// Log 404 errors on frontend.
		add_action( 'template_redirect', array( $this, 'log_404' ) );

		// Register cleanup handler.
		add_action( 'pwredir_404_cleanup', array( $this, 'run_cleanup' ) );

		// Schedule daily cleanup cron (admin-only to avoid DB hit on every frontend request).
		add_action( 'admin_init', array( $this, 'maybe_schedule_cleanup' ) );
	}

	/**
	 * Register admin-only hooks.
	 *
	 * Called by Feature_Loader only on admin requests.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		$list_page = new Log_404_List_Page( $this->log_table );
		$list_page->register_hooks();
	}

	/**
	 * Log a 404 error.
	 *
	 * Hooked to template_redirect. Only fires when is_404() is true.
	 * No IP address is stored for privacy.
	 *
	 * @return void
	 */
	public function log_404(): void {
		if ( ! is_404() ) {
			return;
		}

		$raw_uri      = $_SERVER['REQUEST_URI'] ?? '';
		$raw_ref      = $_SERVER['HTTP_REFERER'] ?? '';
		$raw_ua       = $_SERVER['HTTP_USER_AGENT'] ?? '';
		$request_uri  = is_string( $raw_uri ) ? wp_unslash( $raw_uri ) : '';
		$url          = sanitize_text_field( $request_uri );
		$raw_referrer = is_string( $raw_ref ) ? wp_unslash( $raw_ref ) : '';
		$referrer     = sanitize_text_field( $raw_referrer );
		$ua           = is_string( $raw_ua ) ? sanitize_text_field( wp_unslash( $raw_ua ) ) : '';

		if ( $this->is_spam_request( $request_uri, $ua ) || $this->is_same_site_admin_referrer( $raw_referrer ) ) {
			return;
		}

		$this->log_table->log( $url, $referrer, $ua );
	}

	/**
	 * Check if a 404 request looks like bot/scanner spam.
	 *
	 * Filters out:
	 * 1. Requests with an empty user agent string.
	 * 2. Requests to URLs matching known scanner patterns.
	 * 3. Requests whose paths match the obvious probing rules.
	 *
	 * @param string $url       The request URI.
	 * @param string $user_agent The user agent string.
	 * @return bool True if the request should be discarded.
	 */
	private function is_spam_request( string $url, string $user_agent ): bool {
		if ( '' === $user_agent ) {
			return true;
		}

		$url_lower = strtolower( $url );

		foreach ( self::SPAM_URL_PATTERNS as $pattern ) {
			if ( str_contains( $url_lower, $pattern ) ) {
				return true;
			}
		}

		return $this->is_ignored_path( $url_lower );
	}

	/**
	 * Check path rules for obvious probing requests.
	 *
	 * The request URI is already lowercase so the path only needs to be
	 * extracted, decoded once, and compared with ASCII strings.
	 *
	 * @param string $url_lower Lowercase request URI.
	 * @return bool True when the path should not be logged.
	 */
	private function is_ignored_path( string $url_lower ): bool {
		$path = wp_parse_url( $url_lower, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}

		$path = '/' . ltrim( rawurldecode( $path ), '/' );

		if ( str_contains( $path, '/.' ) ) {
			return true;
		}

		foreach ( self::IGNORED_ROOT_PATHS as $root_path ) {
			if ( $root_path === $path || str_starts_with( $path, $root_path . '/' ) ) {
				return true;
			}
		}

		if ( str_ends_with( $path, '/' ) ) {
			return false;
		}

		foreach ( self::IGNORED_FILE_EXTENSIONS as $extension ) {
			if ( str_ends_with( $path, $extension ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a referrer URL points within this site's wp-admin area.
	 *
	 * @param string      $referrer  Raw unslashed HTTP_REFERER value.
	 * @param string|null $admin_url Optional admin base URL override for testing.
	 * @return bool True when the referrer is within the same site's wp-admin.
	 */
	public function is_same_site_admin_referrer( string $referrer, ?string $admin_url = null ): bool {
		$referrer_parts = $this->parse_http_url( $referrer );
		if ( null === $referrer_parts ) {
			return false;
		}

		$admin_parts = $this->parse_http_url( $admin_url ?? admin_url() );
		if ( null === $admin_parts || '/' === $admin_parts['path'] ) {
			return false;
		}

		if ( $referrer_parts['host'] !== $admin_parts['host'] || $referrer_parts['port'] !== $admin_parts['port'] ) {
			return false;
		}

		if ( $referrer_parts['path'] === $admin_parts['path'] ) {
			return true;
		}

		return str_starts_with( $referrer_parts['path'], $admin_parts['path'] . '/' );
	}

	/**
	 * Parse an HTTP(S) URL into normalized origin and path components.
	 *
	 * @param string $url Raw URL string.
	 * @return array{scheme: string, host: string, port: ?int, path: string}|null
	 */
	private function parse_http_url( string $url ): ?array {
		if ( 1 === preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
			return null;
		}

		$url = trim( $url );
		if ( '' === $url ) {
			return null;
		}

		// PHP parse_url handles arbitrary URLs cleanly without WordPress bootstrap.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] )
			|| isset( $parts['user'] ) || isset( $parts['pass'] )
		) {
			return null;
		}

		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return null;
		}

		return array(
			'scheme' => $scheme,
			'host'   => strtolower( $parts['host'] ),
			'port'   => $this->normalize_port( $scheme, isset( $parts['port'] ) ? (int) $parts['port'] : null ),
			'path'   => $this->normalize_url_path( $parts['path'] ?? '/' ),
		);
	}

	/**
	 * Normalize default HTTP(S) ports to null so implicit and explicit defaults match.
	 *
	 * @param string   $scheme Lowercase URL scheme.
	 * @param int|null $port   Parsed port number, if present.
	 * @return int|null Normalized port number or null for the scheme default.
	 */
	private function normalize_port( string $scheme, ?int $port ): ?int {
		if ( null === $port ) {
			return null;
		}

		if ( ( 'http' === $scheme && 80 === $port ) || ( 'https' === $scheme && 443 === $port ) ) {
			return null;
		}

		return $port;
	}

	/**
	 * Decode once, resolve dot segments, and normalize a URL path for prefix matching.
	 *
	 * @param string $path Raw URL path component.
	 * @return string Normalized lowercase path starting with '/'.
	 */
	private function normalize_url_path( string $path ): string {
		$decoded  = rawurldecode( $path );
		$segments = array();

		foreach ( explode( '/', $decoded ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}

			if ( '..' === $segment ) {
				array_pop( $segments );
				continue;
			}

			$segments[] = $segment;
		}

		return '/' . mb_strtolower( implode( '/', $segments ), 'UTF-8' );
	}

	/**
	 * Run cleanup of old log entries.
	 *
	 * Hooked to the daily cron event.
	 *
	 * @return void
	 */
	public function run_cleanup(): void {
		$days = Feature_Settings::get_int(
			'pwredir_feature_404_log_settings',
			'pwredir_404_log_retention_days',
			30
		);

		if ( $days > 0 ) {
			$this->log_table->cleanup( $days );
		}
	}

	/**
	 * Schedule the daily cleanup cron if not already scheduled.
	 *
	 * @return void
	 */
	public function maybe_schedule_cleanup(): void {
		if ( ! wp_next_scheduled( 'pwredir_404_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'pwredir_404_cleanup' );
		}
	}
}
