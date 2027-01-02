<?php
/**
 * Integration tests for PHP-level manual redirect matching, specificity, and .htaccess lifecycle sync.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Services\Redirect_Runtime;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class ManualRedirectWildcardIntegrationTest extends Redirect_Test_Case {

	private Redirect_Runtime $runtime;

	public function set_up(): void {
		parent::set_up();
		$query         = new Redirect_Query();
		$this->runtime = new Redirect_Runtime( $query, new Htaccess_Manager( $query ) );
	}

	/**
	 * @dataProvider wildcard_match_provider
	 *
	 * @param array<int, array{string, string, int}> $rules Redirect fixtures.
	 */
	public function test_matches_wildcards_priorities_fragments_and_protected_paths(
		array $rules,
		string $request_uri,
		?string $expected_path,
		?int $expected_status,
	): void {
		$query = new Redirect_Query();
		foreach ( $rules as list( $source, $target, $code ) ) {
			self::assertIsInt( $query->create_redirect( $source, $target, $code ) );
		}

		$_SERVER['REQUEST_URI'] = $request_uri;
		$captured               = $this->run_trapped_redirect( array( $this->runtime, 'match_request' ) );

		if ( null === $expected_path ) {
			self::assertNull( $captured );
		} else {
			self::assertSame( array( 'location' => home_url( $expected_path ), 'status' => $expected_status ), $captured );
		}
	}

	/**
	 * @return array<string, array{array<int, array{string, string, int}>, string, ?string, ?int}>
	 */
	public static function wildcard_match_provider(): array {
		return array(
			'nested wildcard with query'    => array( array( array( '/xyz/*', '/fixed/', 301 ) ), '/xyz/a/b?incoming=1', '/fixed/?incoming=1', 301 ),
			'empty text after slash'        => array( array( array( '/xyz/*', '/fixed/', 301 ) ), '/xyz/', '/fixed/', 301 ),
			'missing required slash'        => array( array( array( '/xyz/*', '/fixed/', 301 ) ), '/xyz', null, null ),
			'query merged before fragment'  => array( array( array( '/fragment/*', '/fixed/?seed=1#section', 302 ) ), '/fragment/item?incoming=1', '/fixed/?seed=1&incoming=1#section', 302 ),
			'query added before fragment'   => array( array( array( '/frag2/*', '/fixed/#section', 302 ) ), '/frag2/item?incoming=1', '/fixed/?incoming=1#section', 302 ),
			'exact beats wildcard'          => array( array( array( '/priority/*', '/broad/', 301 ), array( '/priority/item', '/exact/', 301 ) ), '/priority/item', '/exact/', 301 ),
			'specific wildcard beats broad' => array( array( array( '/priority/*', '/broad/', 301 ), array( '/priority/special/*', '/specific/', 301 ) ), '/priority/special/item', '/specific/', 301 ),
			'equal specificity lower id'    => array( array( array( '/tie-a/*', '/first/', 301 ), array( '/tie-*/*', '/second/', 301 ) ), '/tie-a/x', '/first/', 301 ),
			'catchall ignores root'         => array( array( array( '/*', '/catchall/', 301 ) ), '/', null, null ),
			'protected wp-admin bypass'     => array( array( array( '/*', '/blocked/', 301 ) ), '/wp-admin/options.php', null, null ),
			'protected wp-login bypass'     => array( array( array( '/*', '/blocked/', 301 ) ), '/wp%2Dlogin.php', null, null ),
			'protected wp-includes bypass'  => array( array( array( '/*', '/blocked/', 301 ) ), '/wp-includes/js/jquery.js', null, null ),
			'empty target skipped'          => array( array( array( '/empty-target', '', 301 ) ), '/empty-target', null, null ),
		);
	}

	public function test_root_requests_short_circuit_and_legacy_absolute_sources_do_not_match(): void {
		global $wpdb;

		self::assertIsInt( ( new Redirect_Query() )->create_redirect( '/*', '/catchall/' ) );
		$legacy_id = self::factory()->post->create( array( 'post_type' => Redirect_Query::POST_TYPE, 'post_status' => 'publish' ) );
		update_post_meta( $legacy_id, Redirect_Query::META_SOURCE, 'https://example.com/legacy-abs' );
		update_post_meta( $legacy_id, Redirect_Query::META_TARGET, '/target/' );
		update_post_meta( $legacy_id, Redirect_Query::META_CODE, 301 );
		Redirect_Query::invalidate_cache();

		$before = $wpdb->num_queries;
		foreach ( array( '/', '/?utm_source=test' ) as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			self::assertNull( $this->run_trapped_redirect( array( $this->runtime, 'match_request' ) ) );
		}
		self::assertSame( 0, $wpdb->num_queries - $before );

		$_SERVER['REQUEST_URI'] = '/legacy-abs';
		self::assertSame( home_url( '/catchall/' ), $this->run_trapped_redirect( array( $this->runtime, 'match_request' ) )['location'] ?? null );
	}

	public function test_runtime_registers_shared_hooks_for_auto_redirects_alone_and_skips_when_both_inactive(): void {
		$query    = new Redirect_Query();
		$htaccess = new Htaccess_Manager( $query );

		update_option( 'pwredir_active_features', array( '404-log' ), false );
		$inactive = new Redirect_Runtime( $query, $htaccess );
		$inactive->register_hooks();
		self::assertFalse( has_action( 'template_redirect', array( $inactive, 'match_request' ) ) );
		self::assertFalse( has_action( 'trashed_post', array( $inactive, 'sync_htaccess_on_status_change' ) ) );

		update_option( 'pwredir_active_features', array( 'auto-redirects' ), false );
		$previous_screen = $GLOBALS['current_screen'] ?? null;
		set_current_screen( 'edit-' . Redirect_Query::POST_TYPE );
		$auto_only = new Redirect_Runtime( $query, $htaccess );

		try {
			$auto_only->register_hooks();
			self::assertSame( 1, has_action( 'template_redirect', array( $auto_only, 'match_request' ) ) );
			self::assertNotFalse( has_action( 'trashed_post', array( $auto_only, 'sync_htaccess_on_status_change' ) ) );
			self::assertNotFalse( has_action( 'deleted_post_' . Redirect_Query::POST_TYPE, array( $auto_only, 'sync_htaccess_on_deleted_redirect' ) ) );
			self::assertNotFalse( has_action( 'update_option_home', array( $htaccess, 'sync' ) ) );
			self::assertNotFalse( has_filter( 'manage_' . Redirect_Query::POST_TYPE . '_posts_columns' ) );
			self::assertNotFalse( has_action( 'add_meta_boxes' ) );
		} finally {
			$GLOBALS['current_screen'] = $previous_screen;
			$this->unhook_runtime( $auto_only, $htaccess );
		}
	}

	public function test_save_scheduled_publish_trash_untrash_and_delete_hooks_sync_htaccess(): void {
		$htaccess = wp_tempnam( 'pwredir-manual-sync' );
		self::assertIsString( $htaccess );

		update_option( 'pwredir_active_features', array( 'auto-redirects' ), false );
		$query    = new Redirect_Query();
		$manager  = new Htaccess_Manager( $query, null, $htaccess );
		$injected = new Redirect_Runtime( $query, $manager );
		$injected->register_hooks();

		try {
			file_put_contents( $htaccess, "# BEGIN WordPress\n# END WordPress\n" );

			// Real save_post_pwredir_redirect hook writes .htaccess on publish.
			$post_id = $query->create_redirect( '/to-delete', '/target/' );
			self::assertIsInt( $post_id );
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );

			$initial = (string) file_get_contents( $htaccess );
			self::assertStringContainsString( 'RewriteRule ^to\-delete/?$', $initial );
			self::assertLessThan( (int) strpos( $initial, '# BEGIN WordPress' ), (int) strpos( $initial, '# BEGIN PressWOW Redirects' ) );

			// Future -> publish transition syncs .htaccess.
			$future_id = self::factory()->post->create( array( 'post_type' => Redirect_Query::POST_TYPE, 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
			update_post_meta( $future_id, Redirect_Query::META_SOURCE, '/scheduled-rule' );
			update_post_meta( $future_id, Redirect_Query::META_TARGET, '/target/' );
			update_post_meta( $future_id, Redirect_Query::META_CODE, 301 );
			wp_publish_post( $future_id );
			self::assertStringContainsString( 'RewriteRule ^scheduled\-rule/?$', (string) file_get_contents( $htaccess ) );

			// Trash, untrash, and force-delete all sync .htaccess post-commit.
			wp_trash_post( $post_id );
			self::assertStringNotContainsString( 'RewriteRule ^to\-delete/?$', (string) file_get_contents( $htaccess ) );

			add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
			try {
				wp_untrash_post( $post_id );
			} finally {
				remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
			}
			self::assertStringContainsString( 'RewriteRule ^to\-delete/?$', (string) file_get_contents( $htaccess ) );

			wp_delete_post( $post_id, true );
			self::assertStringNotContainsString( 'RewriteRule ^to\-delete/?$', (string) file_get_contents( $htaccess ) );
		} finally {
			$this->unhook_runtime( $injected, $manager );
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
	}

	private function unhook_runtime( Redirect_Runtime $runtime, Htaccess_Manager $manager ): void {
		remove_action( 'template_redirect', array( $runtime, 'match_request' ), 1 );
		remove_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $runtime, 'sync_htaccess' ), 20 );
		remove_action( 'deleted_post_' . Redirect_Query::POST_TYPE, array( $runtime, 'sync_htaccess_on_deleted_redirect' ), 10 );
		remove_action( 'trashed_post', array( $runtime, 'sync_htaccess_on_status_change' ) );
		remove_action( 'untrashed_post', array( $runtime, 'sync_htaccess_on_status_change' ) );
		remove_action( 'transition_post_status', array( $runtime, 'sync_htaccess_on_scheduled_publish' ), 10 );
		remove_action( 'update_option_home', array( $manager, 'sync' ) );
		remove_action( 'update_option_siteurl', array( $manager, 'sync' ) );
	}
}
