<?php
/**
 * Integration tests for PHP-level manual redirect wildcard matching.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Features\ManualRedirects\Feature;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;
use PressWOW\Redirect\Tests\Support\Redirect_Trapped_Exception;

final class ManualRedirectWildcardIntegrationTest extends Redirect_Test_Case {

	private Feature $feature;

	/**
	 * @var array{location: string, status: int}|null
	 */
	private ?array $captured_redirect = null;

	public function set_up(): void {
		parent::set_up();

		$this->feature = new Feature();
		$this->feature->register_hooks();

		add_filter( 'wp_redirect', array( $this, 'trap_redirect' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'trap_redirect' ), 10 );

		parent::tear_down();
	}

	/**
	 * Capture a redirect before the feature exits.
	 *
	 * @param string $location Redirect target.
	 * @param int    $status   Redirect status.
	 * @return string Unreachable.
	 */
	public function trap_redirect( string $location, int $status ): string {
		$this->captured_redirect = array(
			'location' => $location,
			'status'   => $status,
		);

		throw new Redirect_Trapped_Exception();
	}

	public function test_wildcard_matches_nested_path_and_uses_fixed_target(): void {
		$this->create_redirect( '/xyz/*', '/fixed/' );

		$this->run_request( '/xyz/a/b?incoming=1' );

		self::assertSame(
			array(
				'location' => home_url( '/fixed/?incoming=1' ),
				'status'   => 301,
			),
			$this->captured_redirect
		);
	}

	public function test_wildcard_matches_empty_text_after_its_required_slash(): void {
		$this->create_redirect( '/xyz/*', '/fixed/' );

		$this->run_request( '/xyz/' );

		self::assertSame( home_url( '/fixed/' ), $this->captured_redirect['location'] ?? null );
	}

	public function test_wildcard_does_not_remove_its_required_slash(): void {
		$this->create_redirect( '/xyz/*', '/fixed/' );

		$this->run_request( '/xyz' );

		self::assertNull( $this->captured_redirect );
	}

	public function test_query_string_is_merged_before_target_fragment(): void {
		$this->create_redirect( '/fragment/*', '/fixed/?seed=1#section', 302 );

		$this->run_request( '/fragment/item?incoming=1' );

		self::assertSame(
			array(
				'location' => home_url( '/fixed/?seed=1&incoming=1#section' ),
				'status'   => 302,
			),
			$this->captured_redirect
		);
	}

	public function test_exact_rule_wins_over_wildcard_rule(): void {
		$this->create_redirect( '/priority/*', '/broad/' );
		$this->create_redirect( '/priority/item', '/exact/' );

		$this->run_request( '/priority/item' );

		self::assertSame( home_url( '/exact/' ), $this->captured_redirect['location'] ?? null );
	}

	public function test_more_specific_wildcard_wins_over_broad_rule(): void {
		$this->create_redirect( '/priority/*', '/broad/' );
		$this->create_redirect( '/priority/special/*', '/specific/' );

		$this->run_request( '/priority/special/item' );

		self::assertSame( home_url( '/specific/' ), $this->captured_redirect['location'] ?? null );
	}

	public function test_protected_wordpress_path_bypasses_broad_wildcard(): void {
		$this->create_redirect( '/*', '/blocked/' );

		$this->run_request( '/wp-admin/options.php' );

		self::assertNull( $this->captured_redirect );
	}

	public function test_root_requests_short_circuit_without_database_queries(): void {
		global $wpdb;

		$this->create_redirect( '/old-page', '/new-page/' );
		Redirect_Query::invalidate_cache();

		$before = $wpdb->num_queries;
		$this->run_request( '/' );
		self::assertNull( $this->captured_redirect );
		$this->run_request( '/?utm_source=test' );
		self::assertNull( $this->captured_redirect );
		$after = $wpdb->num_queries;

		self::assertSame( 0, $after - $before );
	}

	public function test_post_commit_trash_untrash_and_delete_sync_htaccess(): void {
		$htaccess = wp_tempnam( 'pwredir-manual-sync' );
		self::assertIsString( $htaccess );

		try {
			file_put_contents( $htaccess, "# BEGIN WordPress\n# END WordPress\n" );

			$query    = new Redirect_Query();
			$manager  = new Htaccess_Manager( $query, null, $htaccess );
			$property = new \ReflectionProperty( Feature::class, 'htaccess_manager' );
			$property->setValue( $this->feature, $manager );

			$post_id = $query->create_redirect( '/to-delete', '/target/' );
			self::assertIsInt( $post_id );
			$this->feature->sync_htaccess( $post_id );

			$initial = (string) file_get_contents( $htaccess );
			self::assertStringContainsString( 'RewriteRule ^to\-delete/?$', $initial );
			self::assertLessThan(
				(int) strpos( $initial, '# BEGIN WordPress' ),
				(int) strpos( $initial, '# BEGIN PressWOW Redirects' )
			);

			// Warm cache before trashing to verify post-commit cache invalidation + .htaccess sync.
			self::assertCount( 1, $query->get_all_redirects() );
			wp_trash_post( $post_id );
			self::assertStringNotContainsString( 'RewriteRule ^to\-delete/?$', (string) file_get_contents( $htaccess ) );

			add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
			try {
				wp_untrash_post( $post_id );
			} finally {
				remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
			}
			self::assertStringContainsString( 'RewriteRule ^to\-delete/?$', (string) file_get_contents( $htaccess ) );

			// Warm cache again and permanently delete post to verify deleted_post_pwredir_redirect syncs cleanly.
			self::assertCount( 1, $query->get_all_redirects() );
			wp_delete_post( $post_id, true );
			self::assertStringNotContainsString( 'RewriteRule ^to\-delete/?$', (string) file_get_contents( $htaccess ) );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
	}

	private function create_redirect( string $source, string $target, int $code = 301 ): void {
		$post_id = ( new Redirect_Query() )->create_redirect( $source, $target, $code );

		self::assertIsInt( $post_id );
	}

	private function run_request( string $request_uri ): void {
		$this->captured_redirect    = null;
		$_SERVER['REQUEST_URI'] = $request_uri;

		try {
			$this->feature->match_request();
		} catch ( Redirect_Trapped_Exception ) {
			// The redirect was captured before the feature's exit statement.
		}
	}
}
