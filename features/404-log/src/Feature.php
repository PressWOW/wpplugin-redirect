<?php
/**
 * 404 Log feature.
 *
 * @package PressWOW\Redirect\Features\Log404
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\Log404;

use PressWOW\Redirect\Admin\Feature_Settings;
use PressWOW\Redirect\Admin\Log_404_List_Page;
use PressWOW\Redirect\Contracts\Admin_Feature_Interface;
use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Services\Log_404_Table;

/**
 * 404 Log feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/** @var array<int, string> */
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

	/** @var array<int, string> */
	private const IGNORED_ROOT_PATHS = array(
		'/wp-content/plugins',
		'/wp-content/themes',
		'/wp-admin',
		'/wp-includes',
	);

	/** @var array<int, string> */
	private const IGNORED_FILE_EXTENSIONS = array(
		'.json',
		'.txt',
		'.md',
		'.xml',
	);

	private Log_404_Table $log_table;

	public function __construct( ?Log_404_Table $log_table = null ) {
		$this->log_table = $log_table ?? new Log_404_Table();
	}

	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'log_404' ) );
		add_action( 'pwredir_404_cleanup', array( $this, 'run_cleanup' ) );
	}

	public function register_admin_hooks(): void {
		add_action( 'admin_init', array( Log_404_Table::class, 'maybe_create_table' ) );
		add_action( 'admin_init', array( $this, 'maybe_schedule_cleanup' ) );
		( new Log_404_List_Page( $this->log_table ) )->register_hooks();
	}

	public function log_404(): void {
		if ( ! is_404() ) {
			return;
		}

		$raw_ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
		$ua     = is_string( $raw_ua ) ? sanitize_text_field( wp_unslash( $raw_ua ) ) : '';
		if ( '' === $ua ) {
			return;
		}

		$raw_uri      = $_SERVER['REQUEST_URI'] ?? '';
		$raw_ref      = $_SERVER['HTTP_REFERER'] ?? '';
		$request_uri  = is_string( $raw_uri ) ? wp_unslash( $raw_uri ) : '';
		$raw_referrer = is_string( $raw_ref ) ? wp_unslash( $raw_ref ) : '';

		if ( $this->is_spam_request( $request_uri ) || $this->is_same_site_admin_referrer( $raw_referrer ) ) {
			return;
		}

		$this->log_table->log( sanitize_text_field( $request_uri ), sanitize_text_field( $raw_referrer ), $ua );
	}

	private function is_spam_request( string $url ): bool {
		$url_lower = strtolower( $url );

		if ( array_any( self::SPAM_URL_PATTERNS, static fn ( string $pattern ): bool => str_contains( $url_lower, $pattern ) ) ) {
			return true;
		}

		$path = wp_parse_url( $url_lower, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}

		$path = '/' . ltrim( rawurldecode( $path ), '/' );

		if ( str_contains( $path, '/.' ) ) {
			return true;
		}

		if ( array_any( self::IGNORED_ROOT_PATHS, static fn ( string $root ): bool => $root === $path || str_starts_with( $path, $root . '/' ) ) ) {
			return true;
		}

		return ! str_ends_with( $path, '/' )
		&& array_any( self::IGNORED_FILE_EXTENSIONS, static fn ( string $ext ): bool => str_ends_with( $path, $ext ) );
	}

	public function is_same_site_admin_referrer( string $referrer, ?string $admin_url = null ): bool {
		$ref_parts = $this->parse_http_url( $referrer );
		if ( null === $ref_parts ) {
			return false;
		}

		$admin_parts = $this->parse_http_url( $admin_url ?? admin_url() );
		if ( null === $admin_parts || '/' === $admin_parts['path'] ) {
			return false;
		}

		if ( $ref_parts['host'] !== $admin_parts['host'] || $ref_parts['port'] !== $admin_parts['port'] ) {
			return false;
		}

		return $ref_parts['path'] === $admin_parts['path']
		|| str_starts_with( $ref_parts['path'], $admin_parts['path'] . '/' );
	}

	/**
	 * @return array{host: string, port: ?int, path: string}|null
	 */
	private function parse_http_url( string $url ): ?array {
		if ( 1 === preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
			return null;
		}

		$url = trim( $url );
		if ( '' === $url ) {
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Usable without WordPress bootstrap.
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}

		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return null;
		}

		$port = isset( $parts['port'] ) ? (int) $parts['port'] : null;
		if ( ( 'http' === $scheme && 80 === $port ) || ( 'https' === $scheme && 443 === $port ) ) {
			$port = null;
		}

		return array(
			'host' => strtolower( $parts['host'] ),
			'port' => $port,
			'path' => $this->normalize_url_path( $parts['path'] ?? '/' ),
		);
	}

	private function normalize_url_path( string $path ): string {
		$segments = array();
		foreach ( explode( '/', rawurldecode( $path ) ) as $segment ) {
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

	public function run_cleanup(): void {
		$days = Feature_Settings::get_int( 'pwredir_feature_404_log_settings', 'pwredir_404_log_retention_days', 30 );
		if ( $days > 0 ) {
			$this->log_table->cleanup( $days );
		}
	}

	public function maybe_schedule_cleanup(): void {
		if ( ! wp_next_scheduled( 'pwredir_404_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'pwredir_404_cleanup' );
		}
	}
}
