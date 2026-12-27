<?php
/**
 * Integration tests for redirect conflict monitoring.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Services\Conflict_Monitor;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class ConflictMonitorIntegrationTest extends Redirect_Test_Case {

	public function test_published_post_matching_redirect_source_moves_redirect_to_review(): void {
		remove_all_actions( 'transition_post_status' );

		$redirect_query = new Redirect_Query();
		$redirect_id    = $redirect_query->create_redirect( '/conflict-source/', '/old-target/' );

		self::assertIsInt( $redirect_id );

		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Conflict Source',
				'post_name'   => 'conflict-source',
				'post_status' => 'publish',
			)
		);

		$htaccess_manager = new Recording_Htaccess_Manager( $redirect_query );
		$monitor          = new Conflict_Monitor( $redirect_query, $htaccess_manager );

		$monitor->check_for_conflicts( 'publish', 'draft', get_post( $post_id ) );

		self::assertSame( Redirect_Query::STATUS_REVIEW, get_post_status( $redirect_id ) );
		self::assertSame( 1, $htaccess_manager->sync_count );
	}

	public function test_published_post_matching_wildcard_source_moves_redirect_to_review(): void {
		remove_all_actions( 'transition_post_status' );

		$redirect_query = new Redirect_Query();
		$redirect_id    = $redirect_query->create_redirect( '/legacy-*', '/old-target/' );

		self::assertIsInt( $redirect_id );

		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Legacy Item',
				'post_name'   => 'legacy-item',
				'post_status' => 'publish',
			)
		);

		$htaccess_manager = new Recording_Htaccess_Manager( $redirect_query );
		$monitor          = new Conflict_Monitor( $redirect_query, $htaccess_manager );

		$monitor->check_for_conflicts( 'publish', 'draft', get_post( $post_id ) );

		self::assertSame( Redirect_Query::STATUS_REVIEW, get_post_status( $redirect_id ) );
		self::assertSame( 1, $htaccess_manager->sync_count );
	}

	public function test_registered_save_hook_reviews_wildcard_matching_existing_content(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Existing Item',
				'post_name'   => 'existing-item',
				'post_status' => 'publish',
			)
		);
		self::assertIsInt( $post_id );

		$redirect_id = self::factory()->post->create(
			array(
				'post_type'   => Redirect_Query::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => '/existing-*',
			)
		);
		update_post_meta( $redirect_id, Redirect_Query::META_SOURCE, '/existing-*' );
		update_post_meta( $redirect_id, Redirect_Query::META_TARGET, '/old-target/' );
		update_post_meta( $redirect_id, Redirect_Query::META_CODE, 301 );

		update_option( 'pwredir_active_features', array( 'manual-redirects' ), false );

		$redirect_query   = new Redirect_Query();
		$htaccess_manager = new Recording_Htaccess_Manager( $redirect_query );
		$monitor          = new Conflict_Monitor( $redirect_query, $htaccess_manager );
		$monitor->register_hooks();

		self::assertSame(
			30,
			has_action(
				'save_post_' . Redirect_Query::POST_TYPE,
				array( $monitor, 'check_redirect_for_existing_conflicts' )
			)
		);

		wp_update_post(
			array(
				'ID'          => $redirect_id,
				'post_status' => 'publish',
			)
		);

		self::assertSame( Redirect_Query::STATUS_REVIEW, get_post_status( $redirect_id ) );
		self::assertGreaterThanOrEqual( 1, $htaccess_manager->sync_count );
	}

	public function test_shadows_random_redirect_respects_wp_random_base_and_disable_filter(): void {
		$redirect_query = new Redirect_Query();
		$monitor        = new Conflict_Monitor( $redirect_query, new Recording_Htaccess_Manager( $redirect_query ) );

		self::assertTrue( $monitor->shadows_random_redirect( '/random/' ) );
		self::assertTrue( $monitor->shadows_random_redirect( '/random/*' ) );
		self::assertFalse( $monitor->shadows_random_redirect( '/random-other/' ) );
		self::assertFalse( $monitor->shadows_random_redirect( '/random/subpath' ) );

		update_option( 'wp_random_base', 'surprise' );

		try {
			self::assertSame( '/surprise/', $monitor->get_random_redirect_base_path() );
			self::assertTrue( $monitor->shadows_random_redirect( '/surprise' ) );
			self::assertFalse( $monitor->shadows_random_redirect( '/random' ) );

			add_filter( 'wp_enable_random_content_redirect', '__return_false', 999 );
			self::assertFalse( $monitor->shadows_random_redirect( '/surprise' ) );
		} finally {
			remove_filter( 'wp_enable_random_content_redirect', '__return_false', 999 );
			delete_option( 'wp_random_base' );
		}
	}

	public function test_get_random_shadowing_redirects_and_notice_output(): void {
		$redirect_query   = new Redirect_Query();
		$htaccess_manager = new Recording_Htaccess_Manager( $redirect_query );
		$monitor          = new Conflict_Monitor( $redirect_query, $htaccess_manager );

		$shadow_id = $redirect_query->create_redirect( '/random', '/promo/' );
		$other_id  = $redirect_query->create_redirect( '/normal-old', '/other/' );

		self::assertIsInt( $shadow_id );
		self::assertIsInt( $other_id );

		$matches = $monitor->get_random_shadowing_redirects();
		self::assertCount( 1, $matches );
		self::assertSame( '/random', $matches[0]['source'] ?? null );

		$admin_id        = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$previous_screen = $GLOBALS['current_screen'] ?? null;
		wp_set_current_user( $admin_id );
		set_current_screen( 'edit-' . Redirect_Query::POST_TYPE );

		ob_start();
		$monitor->show_random_shadow_notice();
		$output = (string) ob_get_clean();

		wp_set_current_user( 0 );
		$GLOBALS['current_screen'] = $previous_screen;

		self::assertStringContainsString( 'notice-warning', $output );
		self::assertStringContainsString( '/random/', $output );
	}

	public function test_register_hooks_is_gated_by_active_redirect_features(): void {
		$redirect_query   = new Redirect_Query();
		$htaccess_manager = new Recording_Htaccess_Manager( $redirect_query );

		update_option( 'pwredir_active_features', array( '404-log' ), false );
		$inactive_monitor = new Conflict_Monitor( $redirect_query, $htaccess_manager );
		$inactive_monitor->register_hooks();

		self::assertFalse( has_action( 'transition_post_status', array( $inactive_monitor, 'check_for_conflicts' ) ) );
		self::assertFalse( has_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $inactive_monitor, 'check_redirect_for_existing_conflicts' ) ) );

		update_option( 'pwredir_active_features', array( 'auto-redirects' ), false );
		$active_monitor = new Conflict_Monitor( $redirect_query, $htaccess_manager );
		$active_monitor->register_hooks();

		self::assertSame( 20, has_action( 'transition_post_status', array( $active_monitor, 'check_for_conflicts' ) ) );
		self::assertSame( 30, has_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $active_monitor, 'check_redirect_for_existing_conflicts' ) ) );
	}

	public function test_wildcard_conflict_scan_avoids_n_plus_one_queries(): void {
		global $wpdb;

		self::factory()->post->create_many(
			25,
			array(
				'post_status' => 'publish',
				'post_type'   => 'post',
			)
		);

		$redirect_id = self::factory()->post->create(
			array(
				'post_type'   => Redirect_Query::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => '/unmatched-prefix/*',
			)
		);
		update_post_meta( $redirect_id, Redirect_Query::META_SOURCE, '/unmatched-prefix/*' );
		update_post_meta( $redirect_id, Redirect_Query::META_TARGET, '/target/' );

		$redirect_post = get_post( $redirect_id );
		self::assertInstanceOf( \WP_Post::class, $redirect_post );

		$redirect_query   = new Redirect_Query();
		$htaccess_manager = new Recording_Htaccess_Manager( $redirect_query );
		$monitor          = new Conflict_Monitor( $redirect_query, $htaccess_manager );

		wp_cache_flush();
		$before = $wpdb->num_queries;
		$monitor->check_redirect_for_existing_conflicts( $redirect_id, $redirect_post );
		$after = $wpdb->num_queries;

		self::assertSame( 'publish', get_post_status( $redirect_id ) );
		self::assertLessThan( 10, $after - $before );
	}
}

final class Recording_Htaccess_Manager extends Htaccess_Manager {
	public int $sync_count = 0;

	public function sync(): bool {
		++$this->sync_count;

		return true;
	}
}
