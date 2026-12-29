<?php
/**
 * Integration tests for generated Apache redirect rules and .htaccess marker management.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class HtaccessManagerIntegrationTest extends Redirect_Test_Case {

	public function test_apache_targets_normalize_local_origins_and_preserve_external_hosts(): void {
		remove_filter( 'option_home', '_config_wp_home' );
		remove_filter( 'option_siteurl', '_config_wp_siteurl' );
		update_option( 'home', 'https://www.example.com:8443/blog' );

		$query = new Redirect_Query();
		self::assertIsInt( $query->create_redirect( '/local', 'http://example.com/path/?a=1', 301 ) );
		self::assertIsInt( $query->create_redirect( '/external', 'http://external.test/path/', 302 ) );

		$rules = $this->sync_and_extract_rules( $query );
		self::assertContains( 'RewriteRule ^local/?$ https://www.example.com:8443/path/?a=1 [R=301,L,NC,QSA,NE]', $rules );
		self::assertContains( 'RewriteRule ^external/?$ http://external.test/path/ [R=302,L,NC,QSA,NE]', $rules );
	}

	public function test_fragment_target_stops_apache_rule_generation_to_preserve_priority(): void {
		$query = new Redirect_Query();
		self::assertIsInt( $query->create_redirect( '/before', '/target/?a=1', 301 ) );
		self::assertIsInt( $query->create_redirect( '/with-fragment', '/target/?a=1#part', 301 ) );
		self::assertIsInt( $query->create_redirect( '/after/*', '/target/?a=1', 301 ) );

		$rules = $this->sync_and_extract_rules( $query );
		self::assertNotEmpty( preg_grep( '/\^before/', $rules ) );
		self::assertSame( array(), preg_grep( '/with-fragment/', $rules ) );
		self::assertSame( array(), preg_grep( '/\^after/', $rules ) );
	}

	public function test_generates_sorted_escaped_rules_from_unsorted_db_records_and_skips_empty_or_legacy(): void {
		$empty_query = new Redirect_Query();
		self::assertIsInt( $empty_query->create_redirect( '/empty', '', 301 ) );
		self::assertSame( array(), $this->sync_and_extract_rules( $empty_query ) );

		// Create in unsorted order: broad wildcard first, then exact, then catchall, then narrow wildcard + escaped targets.
		$query = new Redirect_Query();
		self::assertIsInt( $query->create_redirect( '/xyz/*', '/fixed/', 308 ) );
		self::assertIsInt( $query->create_redirect( '/*', '/catchall/', 301 ) );
		self::assertIsInt( $query->create_redirect( '/exact.path', '/target/?fixed=1', 302 ) );
		self::assertIsInt( $query->create_redirect( '/xyz/special/*', '/specific/', 301 ) );
		self::assertIsInt( $query->create_redirect( '/backslash-dollar', '/price/\$1', 301 ) );

		// Raw percent-encoded whitespace/control chars stored in meta must be escaped safely in Apache rules.
		$encoded_id = self::factory()->post->create( array( 'post_type' => Redirect_Query::POST_TYPE, 'post_status' => 'publish' ) );
		update_post_meta( $encoded_id, Redirect_Query::META_SOURCE, '/has%20space/%2A%0Abreak' );
		update_post_meta( $encoded_id, Redirect_Query::META_TARGET, '/price/$1' );
		update_post_meta( $encoded_id, Redirect_Query::META_CODE, 301 );

		// Legacy absolute-URL source stored directly in post meta must be skipped.
		$legacy_id = self::factory()->post->create( array( 'post_type' => Redirect_Query::POST_TYPE, 'post_status' => 'publish' ) );
		update_post_meta( $legacy_id, Redirect_Query::META_SOURCE, 'https://example.com/legacy' );
		update_post_meta( $legacy_id, Redirect_Query::META_TARGET, '/ignored/' );
		update_post_meta( $legacy_id, Redirect_Query::META_CODE, 301 );

		$rules = $this->sync_and_extract_rules( $query );

		self::assertSame(
			array(
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteRule ^wp-login\.php - [L,NC]',
				'RewriteRule ^wp-admin - [L,NC]',
				'RewriteRule ^wp-includes - [L,NC]',
				'RewriteRule ^exact\.path/?$ ' . home_url( '/target/?fixed=1' ) . ' [R=302,L,NC,QSA,NE]',
				'RewriteRule ^backslash\-dollar/?$ ' . home_url( '/price/%5C\$1' ) . ' [R=301,L,NC,QSA,NE]',
				'RewriteRule ^has\x20space/.*\x0Abreak$ ' . home_url( '/price/\$1' ) . ' [R=301,L,NC,QSA,NE]',
				'RewriteRule ^xyz/special/.*$ ' . home_url( '/specific/' ) . ' [R=301,L,NC,QSA,NE]',
				'RewriteRule ^xyz/.*$ ' . home_url( '/fixed/' ) . ' [R=308,L,NC,QSA,NE]',
				'RewriteRule ^(?=.+).*$ ' . home_url( '/catchall/' ) . ' [R=301,L,NC,QSA,NE]',
				'</IfModule>',
			),
			$rules
		);
	}

	public function test_write_rules_inserts_above_wordpress_marker_repositions_legacy_block_and_clears(): void {
		$htaccess = wp_tempnam( 'pwredir-htaccess' );
		self::assertIsString( $htaccess );

		try {
			$wp_block = "# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\n</IfModule>\n# END WordPress\n";
			file_put_contents( $htaccess, $wp_block );

			$query = new Redirect_Query();
			self::assertIsInt( $query->create_redirect( '/old', '/new/?q=a%20b', 301 ) );
			$manager = new Htaccess_Manager( $query, null, $htaccess );

			self::assertTrue( $manager->sync() );
			$contents = (string) file_get_contents( $htaccess );
			self::assertLessThan( (int) strpos( $contents, '# BEGIN WordPress' ), (int) strpos( $contents, '# BEGIN PressWOW Redirects' ) );
			self::assertStringContainsString( '[R=301,L,NC,QSA,NE]', $contents );

			file_put_contents( $htaccess, $wp_block . "\n# BEGIN PressWOW Redirects\nRewriteRule ^stale/?$ /old [R=301,L,NC]\n# END PressWOW Redirects\n" );
			self::assertTrue( $manager->sync() );
			self::assertTrue( $manager->sync() );
			$migrated = (string) file_get_contents( $htaccess );
			self::assertLessThan( (int) strpos( $migrated, '# BEGIN WordPress' ), (int) strpos( $migrated, '# BEGIN PressWOW Redirects' ) );
			self::assertSame( 1, substr_count( $migrated, '# BEGIN PressWOW Redirects' ) );
			self::assertStringNotContainsString( '^stale', $migrated );

			Htaccess_Manager::clear_rules( $htaccess );
			self::assertStringNotContainsString( 'RewriteRule ^old', (string) file_get_contents( $htaccess ) );

			file_put_contents( $htaccess, $wp_block );
			Htaccess_Manager::clear_rules( $htaccess );
			self::assertSame( $wp_block, (string) file_get_contents( $htaccess ) );

			// Unterminated # BEGIN PressWOW Redirects marker must fail closed without mutating .htaccess.
			$malformed = "# BEGIN PressWOW Redirects\nRewriteRule ^broken /x [R=301,L]\n" . $wp_block;
			file_put_contents( $htaccess, $malformed );
			self::assertFalse( $manager->sync() );
			self::assertSame( $malformed, (string) file_get_contents( $htaccess ) );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
	}

	/**
	 * @return array<int, string>
	 */
	private function sync_and_extract_rules( Redirect_Query $query ): array {
		$htaccess = wp_tempnam( 'pwredir-rules' );
		self::assertIsString( $htaccess );

		try {
			file_put_contents( $htaccess, "# BEGIN WordPress\n# END WordPress\n" );
			$manager = new Htaccess_Manager( $query, null, $htaccess );
			self::assertTrue( $manager->sync() );

			if ( ! function_exists( 'extract_from_markers' ) ) {
				require_once ABSPATH . 'wp-admin/includes/misc.php';
			}

			return array_values( array_filter( extract_from_markers( $htaccess, 'PressWOW Redirects' ), static fn ( string $line ): bool => '' !== $line ) );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
	}
}
