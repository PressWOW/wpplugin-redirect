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

	public function test_category_and_abilities_are_registered_and_feature_gated(): void {
		wp_get_abilities();

		update_option( 'pwredir_active_features', array(), false );
		$registrar = $this->create_registrar();

		$this->unregister_redirect_abilities();
		if ( ! wp_has_ability_category( 'presswow-redirect' ) ) {
			$this->run_on_action( 'wp_abilities_api_categories_init', array( $registrar, 'register_category' ) );
		}
		self::assertTrue( wp_has_ability_category( 'presswow-redirect' ) );

		$this->run_on_action( 'wp_abilities_api_init', array( $registrar, 'register_abilities' ) );

		self::assertTrue( wp_has_ability( 'presswow-redirect/list-features' ) );
		self::assertNotNull( wp_get_ability( 'presswow-redirect/list-features' ) );
		self::assertFalse( wp_has_ability( 'presswow-redirect/list-redirects' ) );
		self::assertFalse( wp_has_ability( 'presswow-redirect/test-url' ) );
		self::assertFalse( wp_has_ability( 'presswow-redirect/list-404-logs' ) );

		update_option( 'pwredir_active_features', array( 'manual-redirects', '404-log' ), false );
		$enabled_registrar = $this->create_registrar();

		$this->unregister_redirect_abilities();
		$this->run_on_action( 'wp_abilities_api_init', array( $enabled_registrar, 'register_abilities' ) );

		$list_features = wp_get_ability( 'presswow-redirect/list-features' );
		$list_redirects = wp_get_ability( 'presswow-redirect/list-redirects' );
		$test_url      = wp_get_ability( 'presswow-redirect/test-url' );
		$list_logs     = wp_get_ability( 'presswow-redirect/list-404-logs' );

		self::assertNotNull( $list_features );
		self::assertNotNull( $list_redirects );
		self::assertNotNull( $test_url );
		self::assertNotNull( $list_logs );

		$meta = $list_features->get_meta();
		self::assertTrue( (bool) ( $meta['public'] ?? false ) );
		self::assertTrue( (bool) ( $meta['show_in_rest'] ?? false ) );
		self::assertTrue( (bool) ( $meta['annotations']['readonly'] ?? false ) );
	}

	public function test_abilities_enforce_manage_options_and_execute_cleanly(): void {
		wp_get_abilities();

		update_option( 'pwredir_active_features', array( 'manual-redirects', 'auto-redirects', '404-log' ), false );

		$query       = new Redirect_Query();
		$redirect_id = $query->create_redirect( '/random', '/promo/', 301 );
		self::assertIsInt( $redirect_id );

		$review_id = $query->create_redirect( '/needs-review', '/target/', 302 );
		self::assertIsInt( $review_id );
		wp_update_post(
			array(
				'ID'          => $review_id,
				'post_status' => Redirect_Query::STATUS_REVIEW,
			)
		);

		$this->log_table->log( '/missing-hit', 'https://referrer.example/', 'PressWOW Test Agent' );

		$registrar = $this->create_registrar();
		$this->unregister_redirect_abilities();
		if ( ! wp_has_ability_category( 'presswow-redirect' ) ) {
			$this->run_on_action( 'wp_abilities_api_categories_init', array( $registrar, 'register_category' ) );
		}
		$this->run_on_action( 'wp_abilities_api_init', array( $registrar, 'register_abilities' ) );

		$list_features  = wp_get_ability( 'presswow-redirect/list-features' );
		$list_redirects = wp_get_ability( 'presswow-redirect/list-redirects' );
		$test_url       = wp_get_ability( 'presswow-redirect/test-url' );
		$list_logs      = wp_get_ability( 'presswow-redirect/list-404-logs' );

		self::assertNotNull( $list_features );
		self::assertNotNull( $list_redirects );
		self::assertNotNull( $test_url );
		self::assertNotNull( $list_logs );

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin_id      = self::factory()->user->create( array( 'role' => 'administrator' ) );

		wp_set_current_user( $subscriber_id );
		self::assertWPError( $list_features->execute( array() ) );
		self::assertWPError( $list_redirects->execute( array() ) );
		self::assertWPError( $test_url->execute( array( 'path' => '/random' ) ) );
		self::assertWPError( $list_logs->execute( array() ) );

		wp_set_current_user( $admin_id );

		$features_result = $list_features->execute( array() );
		self::assertIsArray( $features_result );
		self::assertSame( 7, $features_result['total'] ?? null );
		self::assertIsBool( $features_result['random_content_redirect_enabled'] ?? null );

		$published_result = $list_redirects->execute( array() );
		self::assertIsArray( $published_result );
		self::assertSame( 1, $published_result['total'] ?? null );
		self::assertSame( '/random', $published_result['items'][0]['source'] ?? null );

		$review_result = $list_redirects->execute( array( 'status' => Redirect_Query::STATUS_REVIEW ) );
		self::assertIsArray( $review_result );
		self::assertSame( 1, $review_result['total'] ?? null );
		self::assertSame( '/needs-review', $review_result['items'][0]['source'] ?? null );

		$match_result = $test_url->execute( array( 'path' => '/random' ) );
		self::assertIsArray( $match_result );
		self::assertTrue( $match_result['matched'] ?? false );
		self::assertFalse( $match_result['protected'] ?? true );
		self::assertTrue( $match_result['shadows_random_redirect'] ?? false );
		self::assertSame( home_url( '/promo/' ), $match_result['redirect']['target'] ?? null );

		$protected_result = $test_url->execute( array( 'path' => '/wp-admin/options.php' ) );
		self::assertIsArray( $protected_result );
		self::assertFalse( $protected_result['matched'] ?? true );
		self::assertTrue( $protected_result['protected'] ?? false );
		self::assertFalse( $protected_result['shadows_random_redirect'] ?? true );

		$logs_result = $list_logs->execute( array( 'page' => 1, 'per_page' => 10 ) );
		self::assertIsArray( $logs_result );
		self::assertSame( 1, $logs_result['total'] ?? null );
		self::assertSame( '/missing-hit', $logs_result['items'][0]['url'] ?? null );
	}

	private function create_registrar(): Abilities_Registrar {
		$pattern          = new Redirect_Pattern();
		$redirect_query   = new Redirect_Query( $pattern );
		$htaccess_manager = new Htaccess_Manager( $redirect_query );
		$conflict_monitor = new Conflict_Monitor( $redirect_query, $htaccess_manager, $pattern );

		return new Abilities_Registrar(
			new Feature_Manager(),
			$redirect_query,
			$pattern,
			$conflict_monitor
		);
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
		foreach (
			array(
				'presswow-redirect/list-features',
				'presswow-redirect/list-redirects',
				'presswow-redirect/test-url',
				'presswow-redirect/list-404-logs',
			) as $ability_name
		) {
			if ( wp_has_ability( $ability_name ) ) {
				wp_unregister_ability( $ability_name );
			}
		}
	}
}
