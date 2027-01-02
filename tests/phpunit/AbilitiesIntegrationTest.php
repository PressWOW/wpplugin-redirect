<?php
/**
 * Integration tests for WordPress Abilities API registration in PressWOW Redirect.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Abilities\Abilities_Registrar;
use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Services\Conflict_Monitor;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Pattern;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class AbilitiesIntegrationTest extends Redirect_Test_Case {

	private Log_404_Table $log_table;

	public function set_up(): void {
		parent::set_up();

		Log_404_Table::create_table();
		$this->log_table = new Log_404_Table();
		$this->log_table->delete_all();
	}

	public function tear_down(): void {
		$this->unregister_redirect_abilities();
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_abilities_are_feature_gated_rest_exposed_and_enforce_permissions(): void {
		wp_get_abilities();

		// No features active -> only list-features registers.
		$this->register_abilities_for_features( array() );
		self::assertTrue( wp_has_ability_category( 'presswow-redirect' ) );
		self::assertTrue( wp_has_ability( 'presswow-redirect/list-features' ) );
		self::assertFalse( wp_has_ability( 'presswow-redirect/list-redirects' ) );
		self::assertFalse( wp_has_ability( 'presswow-redirect/test-url' ) );
		self::assertFalse( wp_has_ability( 'presswow-redirect/list-404-logs' ) );

		// Auto-redirects alone enables both list-redirects and test-url.
		$this->register_abilities_for_features( array( 'auto-redirects' ) );
		self::assertTrue( wp_has_ability( 'presswow-redirect/list-redirects' ) );
		self::assertTrue( wp_has_ability( 'presswow-redirect/test-url' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$auto_only_query = new Redirect_Query();
		$auto_only_id    = $auto_only_query->create_redirect( '/auto-only-source', '/auto-only-target/', 301, true );
		self::assertIsInt( $auto_only_id );
		$auto_only_test = wp_get_ability( 'presswow-redirect/test-url' )->execute( array( 'path' => '/auto-only-source' ) );
		self::assertTrue( $auto_only_test['matched'] ?? false );
		self::assertSame( home_url( '/auto-only-target/' ), $auto_only_test['redirect']['target'] ?? null );
		wp_delete_post( $auto_only_id, true );
		wp_set_current_user( 0 );

		// Activate all required features and seed fixtures.
		$this->register_abilities_for_features( array( 'manual-redirects', 'auto-redirects', '404-log' ) );

		$query       = new Redirect_Query();
		$redirect_id = $query->create_redirect( '/random', '/promo/', 301 );
		$review_id   = $query->create_redirect( '/needs-review', '/target/', 302 );
		self::assertIsInt( $redirect_id );
		self::assertIsInt( $review_id );
		wp_update_post( array( 'ID' => $review_id, 'post_status' => Redirect_Query::STATUS_REVIEW ) );
		$this->log_table->log( '/missing-hit', 'https://referrer.example/', 'PressWOW Test Agent' );

		$abilities = array(
			'list-features'  => wp_get_ability( 'presswow-redirect/list-features' ),
			'list-redirects' => wp_get_ability( 'presswow-redirect/list-redirects' ),
			'test-url'       => wp_get_ability( 'presswow-redirect/test-url' ),
			'list-404-logs'  => wp_get_ability( 'presswow-redirect/list-404-logs' ),
		);
		foreach ( $abilities as $slug => $ability ) {
			self::assertNotNull( $ability, $slug );
			$meta = $ability->get_meta();
			self::assertTrue( (bool) ( $meta['public'] ?? false ), $slug );
			self::assertTrue( (bool) ( $meta['show_in_rest'] ?? false ), $slug );
			self::assertTrue( (bool) ( $meta['annotations']['readonly'] ?? false ), $slug );
		}

		// Subscriber is denied with permission error across all 4 abilities.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach (
			array(
				array( $abilities['list-features'], array() ),
				array( $abilities['list-redirects'], array() ),
				array( $abilities['test-url'], array( 'path' => '/random' ) ),
				array( $abilities['list-404-logs'], array() ),
			) as list( $ability, $input )
		) {
			$denied = $ability->execute( $input );
			self::assertWPError( $denied );
			self::assertSame( 'ability_invalid_permissions', $denied->get_error_code() );
		}

		// Administrator receives documented output contracts.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$features = $abilities['list-features']->execute( array() );
		self::assertSame( count( ( new Feature_Manager() )->get_all_features() ), $features['total'] ?? null );
		self::assertIsBool( $features['random_content_redirect_enabled'] ?? null );
		$slugs = array_column( $features['features'] ?? array(), 'active', 'slug' );
		self::assertTrue( $slugs['manual-redirects'] ?? false );
		self::assertFalse( $slugs['redirect-domain'] ?? true );

		$published = $abilities['list-redirects']->execute( array() );
		self::assertSame( 1, $published['total'] ?? null );
		self::assertSame( '/random', $published['items'][0]['source'] ?? null );

		$review = $abilities['list-redirects']->execute( array( 'status' => Redirect_Query::STATUS_REVIEW ) );
		self::assertSame( 1, $review['total'] ?? null );
		self::assertSame( '/needs-review', $review['items'][0]['source'] ?? null );

		$matched = $abilities['test-url']->execute( array( 'path' => '/random' ) );
		self::assertTrue( $matched['matched'] ?? false );
		self::assertFalse( $matched['protected'] ?? true );
		self::assertTrue( $matched['shadows_random_redirect'] ?? false );
		self::assertSame( home_url( '/promo/' ), $matched['redirect']['target'] ?? null );

		$protected = $abilities['test-url']->execute( array( 'path' => '/wp-admin/options.php' ) );
		self::assertFalse( $protected['matched'] ?? true );
		self::assertTrue( $protected['protected'] ?? false );

		$invalid_path = $abilities['test-url']->execute( array( 'path' => '' ) );
		self::assertWPError( $invalid_path );
		self::assertSame( 'ability_invalid_input', $invalid_path->get_error_code() );

		$logs = $abilities['list-404-logs']->execute( array( 'page' => 1, 'per_page' => 10 ) );
		self::assertSame( 1, $logs['total'] ?? null );
		self::assertSame( '/missing-hit', $logs['items'][0]['url'] ?? null );
	}

	/**
	 * @param array<int, string> $features Active feature slugs.
	 */
	private function register_abilities_for_features( array $features ): void {
		update_option( 'pwredir_active_features', $features, false );
		$pattern   = new Redirect_Pattern();
		$query     = new Redirect_Query( $pattern );
		$monitor   = new Conflict_Monitor( $query, new Htaccess_Manager( $query ), $pattern );
		$registrar = new Abilities_Registrar( new Feature_Manager(), $query, $pattern, $monitor );

		$this->unregister_redirect_abilities();
		if ( ! wp_has_ability_category( 'presswow-redirect' ) ) {
			$this->run_on_action( 'wp_abilities_api_categories_init', array( $registrar, 'register_category' ) );
		}
		$this->run_on_action( 'wp_abilities_api_init', array( $registrar, 'register_abilities' ) );
	}

	private function run_on_action( string $hook, callable $callback ): void {
		global $wp_filter;
		$saved = $wp_filter[ $hook ] ?? null;
		unset( $wp_filter[ $hook ] );
		add_action( $hook, $callback );
		try {
			do_action( $hook );
		} finally {
			if ( null !== $saved ) {
				$wp_filter[ $hook ] = $saved;
			} else {
				unset( $wp_filter[ $hook ] );
			}
		}
	}

	private function unregister_redirect_abilities(): void {
		foreach ( array( 'list-features', 'list-redirects', 'test-url', 'list-404-logs' ) as $name ) {
			$ability = 'presswow-redirect/' . $name;
			if ( wp_has_ability( $ability ) ) {
				wp_unregister_ability( $ability );
			}
		}
	}
}
