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

	/** @var array<int, Conflict_Monitor> */
	private array $hooked_monitors = array();

	public function tear_down(): void {
		foreach ( $this->hooked_monitors as $monitor ) {
			remove_action( 'transition_post_status', array( $monitor, 'check_for_conflicts' ), 20 );
			remove_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $monitor, 'check_redirect_for_existing_conflicts' ), 30 );
			remove_action( 'admin_notices', array( $monitor, 'show_random_shadow_notice' ) );
		}
		$this->hooked_monitors = array();

		parent::tear_down();
	}

	/**
	 * @dataProvider publish_conflict_provider
	 */
	public function test_publishing_post_matching_exact_or_wildcard_source_moves_redirect_to_review( string $source, string $slug ): void {
		update_option( 'pwredir_active_features', array( 'manual-redirects' ), false );

		$query       = new Redirect_Query();
		$redirect_id = $query->create_redirect( $source, '/old-target/' );
		self::assertIsInt( $redirect_id );

		$htaccess = new Recording_Htaccess_Manager( $query );
		$monitor  = $this->hook_monitor( $query, $htaccess );

		// Draft post must NOT flag conflict.
		$draft_id = self::factory()->post->create( array( 'post_name' => $slug, 'post_status' => 'draft' ) );
		self::assertSame( 'publish', get_post_status( $redirect_id ) );

		// Real publish transition triggers Conflict_Monitor via transition_post_status.
		wp_publish_post( $draft_id );
		self::assertSame( Redirect_Query::STATUS_REVIEW, get_post_status( $redirect_id ) );
		self::assertGreaterThanOrEqual( 1, $htaccess->sync_count );
		self::assertInstanceOf( Conflict_Monitor::class, $monitor );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function publish_conflict_provider(): array {
		return array(
			'exact source'    => array( '/conflict-source/', 'conflict-source' ),
			'wildcard source' => array( '/legacy-*', 'legacy-item' ),
		);
	}

	public function test_saving_wildcard_redirect_matching_existing_content_reviews_while_non_viewable_cpts_do_not(): void {
		update_option( 'pwredir_active_features', array( 'manual-redirects' ), false );
		self::factory()->post->create( array( 'post_name' => 'existing-item', 'post_status' => 'publish' ) );

		$query    = new Redirect_Query();
		$htaccess = new Recording_Htaccess_Manager( $query );
		$this->hook_monitor( $query, $htaccess );

		$redirect_id = self::factory()->post->create( array( 'post_type' => Redirect_Query::POST_TYPE, 'post_status' => 'draft', 'post_title' => '/existing-*' ) );
		update_post_meta( $redirect_id, Redirect_Query::META_SOURCE, '/existing-*' );
		update_post_meta( $redirect_id, Redirect_Query::META_TARGET, '/old-target/' );
		update_post_meta( $redirect_id, Redirect_Query::META_CODE, 301 );
		wp_update_post( array( 'ID' => $redirect_id, 'post_status' => 'publish' ) );
		self::assertSame( Redirect_Query::STATUS_REVIEW, get_post_status( $redirect_id ) );

		// Non-viewable CPT published with matching slug must NOT move redirect to review.
		$safe_redirect = $query->create_redirect( '/hidden-slug/', '/target/' );
		register_post_type( 'pwredir_hidden_cpt', array( 'public' => false, 'publicly_queryable' => false ) );
		try {
			self::factory()->post->create( array( 'post_type' => 'pwredir_hidden_cpt', 'post_name' => 'hidden-slug', 'post_status' => 'publish' ) );
			self::assertSame( 'publish', get_post_status( (int) $safe_redirect ) );
		} finally {
			unregister_post_type( 'pwredir_hidden_cpt' );
		}
	}

	public function test_shadows_random_redirect_respects_base_filter_and_renders_admin_notice(): void {
		$query   = new Redirect_Query();
		$monitor = new Conflict_Monitor( $query, new Recording_Htaccess_Manager( $query ) );

		self::assertTrue( $monitor->shadows_random_redirect( '/random/' ) );
		self::assertTrue( $monitor->shadows_random_redirect( '/random/*' ) );
		self::assertFalse( $monitor->shadows_random_redirect( '/random-other/' ) );

		update_option( 'wp_random_base', 'surprise' );
		try {
			self::assertSame( '/surprise/', $monitor->get_random_redirect_base_path() );
			self::assertTrue( $monitor->shadows_random_redirect( '/surprise' ) );
			add_filter( 'wp_enable_random_content_redirect', '__return_false', 999 );
			self::assertFalse( $monitor->shadows_random_redirect( '/surprise' ) );
		} finally {
			remove_filter( 'wp_enable_random_content_redirect', '__return_false', 999 );
			delete_option( 'wp_random_base' );
		}

		self::assertIsInt( $query->create_redirect( '/random', '/promo/' ) );
		self::assertCount( 1, $monitor->get_random_shadowing_redirects() );

		$previous_screen = $GLOBALS['current_screen'] ?? null;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-' . Redirect_Query::POST_TYPE );
		try {
			ob_start();
			$monitor->show_random_shadow_notice();
			$output = (string) ob_get_clean();
		} finally {
			wp_set_current_user( 0 );
			$GLOBALS['current_screen'] = $previous_screen;
		}

		self::assertStringContainsString( 'notice-warning', $output );
		self::assertStringContainsString( '/random/', $output );
	}

	public function test_hooks_are_gated_by_active_redirect_features_and_scan_avoids_n_plus_one(): void {
		global $wpdb;

		$query    = new Redirect_Query();
		$htaccess = new Recording_Htaccess_Manager( $query );

		update_option( 'pwredir_active_features', array( '404-log' ), false );
		$inactive = new Conflict_Monitor( $query, $htaccess );
		$inactive->register_hooks();
		self::assertFalse( has_action( 'transition_post_status', array( $inactive, 'check_for_conflicts' ) ) );

		update_option( 'pwredir_active_features', array( 'auto-redirects' ), false );
		$active = $this->hook_monitor( $query, $htaccess );
		self::assertNotFalse( has_action( 'transition_post_status', array( $active, 'check_for_conflicts' ) ) );

		self::factory()->post->create_many( 25, array( 'post_status' => 'publish', 'post_type' => 'post' ) );
		$redirect_id = self::factory()->post->create( array( 'post_type' => Redirect_Query::POST_TYPE, 'post_status' => 'publish', 'post_title' => '/unmatched-prefix/*' ) );
		update_post_meta( $redirect_id, Redirect_Query::META_SOURCE, '/unmatched-prefix/*' );
		update_post_meta( $redirect_id, Redirect_Query::META_TARGET, '/target/' );

		wp_cache_flush();
		$before = $wpdb->num_queries;
		$active->check_redirect_for_existing_conflicts( $redirect_id, get_post( $redirect_id ) );
		self::assertSame( 'publish', get_post_status( $redirect_id ) );
		self::assertLessThan( 10, $wpdb->num_queries - $before );
	}

	private function hook_monitor( Redirect_Query $query, Htaccess_Manager $htaccess ): Conflict_Monitor {
		$monitor = new Conflict_Monitor( $query, $htaccess );
		$monitor->register_hooks();
		$this->hooked_monitors[] = $monitor;

		return $monitor;
	}
}

final class Recording_Htaccess_Manager extends Htaccess_Manager {
	public int $sync_count = 0;

	public function sync(): bool {
		++$this->sync_count;
		return true;
	}
}
