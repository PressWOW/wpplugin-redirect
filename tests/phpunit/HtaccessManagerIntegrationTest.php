<?php
/**
 * Integration tests for generated Apache redirect rules.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class HtaccessManagerIntegrationTest extends Redirect_Test_Case {

	public function test_apache_targets_correct_local_origins_and_preserve_external_hosts(): void {
		remove_filter( 'option_home', '_config_wp_home' );
		remove_filter( 'option_siteurl', '_config_wp_siteurl' );
		update_option( 'home', 'https://www.example.com:8443/blog' );
		$query = new Stub_Redirect_Query(
			array(
				array( 'id' => 1, 'source' => '/local', 'target' => 'http://example.com/path/?a=1', 'code' => 301 ),
				array( 'id' => 2, 'source' => '/external', 'target' => 'http://external.test/path/', 'code' => 302 ),
			)
		);
		$rules = $this->generate_rules( new Htaccess_Manager( $query ) );
		self::assertContains( 'RewriteRule ^local/?$ https://www.example.com:8443/path/?a=1 [R=301,L,NC,QSA,NE]', $rules );
		self::assertContains( 'RewriteRule ^external/?$ http://external.test/path/ [R=302,L,NC,QSA,NE]', $rules );
	}

	public function test_a_fragment_target_ends_the_apache_rules_so_the_rule_order_stays_intact(): void {
		$query = new Stub_Redirect_Query(
			array(
				array( 'id' => 1, 'source' => '/before', 'target' => '/target/?a=1', 'code' => 301 ),
				array( 'id' => 2, 'source' => '/with-fragment', 'target' => '/target/?a=1#part', 'code' => 301 ),
				array( 'id' => 3, 'source' => '/after', 'target' => '/target/?a=1', 'code' => 301 ),
			)
		);
		$rules = $this->generate_rules( new Htaccess_Manager( $query ) );
		self::assertNotEmpty( preg_grep( '/\^before/', $rules ) );
		self::assertSame( array(), preg_grep( '/with-fragment/', $rules ), 'mod_rewrite would append the query string after the fragment.' );
		self::assertSame( array(), preg_grep( '/\^after/', $rules ), 'A later Apache rule could match before the PHP handler applies the fragment rule.' );
	}

	public function test_generates_safe_ordered_exact_and_wildcard_rules(): void {
		$query = new Stub_Redirect_Query(
			array(
				array(
					'id'     => 3,
					'source' => '/exact.path',
					'target' => '/target/?fixed=1',
					'code'   => 302,
				),
				array(
					'id'     => 2,
					'source' => '/xyz/special/*',
					'target' => '/specific/',
					'code'   => 301,
				),
				array(
					'id'     => 1,
					'source' => '/xyz/*',
					'target' => '/fixed/',
					'code'   => 308,
				),
				array(
					'id'     => 4,
					'source' => 'https://example.com/legacy',
					'target' => '/ignored/',
					'code'   => 301,
				),
			)
		);

		$rules = $this->generate_rules( new Htaccess_Manager( $query ) );

		self::assertSame(
			array(
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteRule ^wp-login\.php - [L,NC]',
				'RewriteRule ^wp-admin - [L,NC]',
				'RewriteRule ^wp-includes - [L,NC]',
				'RewriteRule ^exact\.path/?$ ' . home_url( '/target/?fixed=1' ) . ' [R=302,L,NC,QSA,NE]',
				'RewriteRule ^xyz/special/.*$ ' . home_url( '/specific/' ) . ' [R=301,L,NC,QSA,NE]',
				'RewriteRule ^xyz/.*$ ' . home_url( '/fixed/' ) . ' [R=308,L,NC,QSA,NE]',
				'</IfModule>',
			),
			$rules
		);
	}

	public function test_escapes_decoded_whitespace_and_fixed_target_dollar_signs(): void {
		$query = new Stub_Redirect_Query(
			array(
				array(
					'id'     => 1,
					'source' => '/has%20space/%2A%0Abreak',
					'target' => '/price/$1',
					'code'   => 301,
				),
			)
		);

		$rules = $this->generate_rules( new Htaccess_Manager( $query ) );

		self::assertContains(
			'RewriteRule ^has\x20space/.*\x0Abreak$ ' . home_url( '/price/\$1' ) . ' [R=301,L,NC,QSA,NE]',
			$rules
		);
	}

	public function test_skips_empty_targets_and_returns_empty_rules_when_none_remain(): void {
		$only_empty = new Stub_Redirect_Query(
			array(
				array( 'id' => 1, 'source' => '/empty', 'target' => '', 'code' => 301 ),
				array( 'id' => 2, 'source' => '/spaces', 'target' => '   ', 'code' => 301 ),
			)
		);
		self::assertSame( array(), $this->generate_rules( new Htaccess_Manager( $only_empty ) ) );

		$mixed = new Stub_Redirect_Query(
			array(
				array( 'id' => 1, 'source' => '/empty', 'target' => '', 'code' => 301 ),
				array( 'id' => 2, 'source' => '/valid', 'target' => '/dest/', 'code' => 301 ),
			)
		);
		$rules = $this->generate_rules( new Htaccess_Manager( $mixed ) );
		self::assertContains( 'RewriteRule ^valid/?$ ' . home_url( '/dest/' ) . ' [R=301,L,NC,QSA,NE]', $rules );
		self::assertCount( 7, $rules );
	}

	public function test_escapes_literal_backslash_before_dollar_sign(): void {
		$query = new Stub_Redirect_Query(
			array(
				array(
					'id'     => 1,
					'source' => '/backslash-dollar',
					'target' => '/price/\$1',
					'code'   => 301,
				),
			)
		);

		$rules = $this->generate_rules( new Htaccess_Manager( $query ) );

		self::assertContains(
			'RewriteRule ^backslash\-dollar/?$ ' . home_url( '/price/%5C\$1' ) . ' [R=301,L,NC,QSA,NE]',
			$rules
		);
	}

	public function test_write_rules_inserts_above_wordpress_marker_and_moves_existing_lower_block(): void {
		$htaccess = wp_tempnam( 'pwredir-htaccess' );
		self::assertIsString( $htaccess );

		try {
			$wp_block = "# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\n</IfModule>\n# END WordPress\n";
			file_put_contents( $htaccess, $wp_block );

			$query   = new Stub_Redirect_Query(
				array(
					// No fragment: a fragment target is served by the PHP handler and ends the Apache rules.
					array( 'id' => 1, 'source' => '/old', 'target' => '/new/?q=a%20b', 'code' => 301 ),
				)
			);
			$manager = new Htaccess_Manager( $query, null, $htaccess );

			self::assertTrue( $manager->sync() );
			$contents = (string) file_get_contents( $htaccess );
			$pw_pos   = strpos( $contents, '# BEGIN PressWOW Redirects' );
			$wp_pos   = strpos( $contents, '# BEGIN WordPress' );

			self::assertIsInt( $pw_pos );
			self::assertIsInt( $wp_pos );
			self::assertLessThan( $wp_pos, $pw_pos );
			self::assertStringContainsString( '[R=301,L,NC,QSA,NE]', $contents );
			self::assertStringContainsString( '# END WordPress', $contents );

			// Legacy file where PressWOW Redirects appeared after WordPress block should be repositioned cleanly.
			$legacy_contents = $wp_block . "\n# BEGIN PressWOW Redirects\nRewriteRule ^stale/?$ /old [R=301,L,NC]\n# END PressWOW Redirects\n";
			file_put_contents( $htaccess, $legacy_contents );

			self::assertTrue( $manager->sync() );
			$migrated = (string) file_get_contents( $htaccess );
			$pw_pos   = strpos( $migrated, '# BEGIN PressWOW Redirects' );
			$wp_pos   = strpos( $migrated, '# BEGIN WordPress' );

			self::assertIsInt( $pw_pos );
			self::assertIsInt( $wp_pos );
			self::assertLessThan( $wp_pos, $pw_pos );
			self::assertSame( 1, substr_count( $migrated, '# BEGIN PressWOW Redirects' ) );
			self::assertSame( 1, substr_count( $migrated, '# END PressWOW Redirects' ) );
			self::assertStringNotContainsString( '^stale', $migrated );

			// Subsequent sync updates in place without duplicating markers.
			self::assertTrue( $manager->sync() );
			$resynced = (string) file_get_contents( $htaccess );
			self::assertSame( 1, substr_count( $resynced, '# BEGIN PressWOW Redirects' ) );

			// Clearing rules removes directives; clearing a file without markers leaves it untouched.
			Htaccess_Manager::clear_rules( $htaccess );
			$cleared = (string) file_get_contents( $htaccess );
			self::assertStringNotContainsString( 'RewriteRule ^old', $cleared );

			file_put_contents( $htaccess, $wp_block );
			Htaccess_Manager::clear_rules( $htaccess );
			self::assertSame( $wp_block, (string) file_get_contents( $htaccess ) );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
		}
	}

	/**
	 * Invoke the rule generator without writing to the test environment.
	 *
	 * @param Htaccess_Manager $manager Manager under test.
	 * @return array<int, string> Generated lines.
	 */
	private function generate_rules( Htaccess_Manager $manager ): array {
		$method = new \ReflectionMethod( Htaccess_Manager::class, 'generate_rules' );

		return $method->invoke( $manager );
	}
}

final class Stub_Redirect_Query extends Redirect_Query {

	/**
	 * @param array<int, array{id: int, source: string, target: string, code: int}> $redirects Redirect rows.
	 */
	public function __construct(
		private array $redirects,
	) {}

	/**
	 * @return array<int, array{id: int, source: string, target: string, code: int}>
	 */
	public function get_all_redirects(): array {
		return $this->redirects;
	}
}
