<?php
/**
 * Integration tests for the manual redirect frontend Toolbar shortcut.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Features\ManualRedirects\Feature as ManualRedirectFeature;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class ManualRedirectToolbarIntegrationTest extends Redirect_Test_Case {
	private int $admin_id;
	private int $subscriber_id;
	private mixed $original_screen;
	private ManualRedirectFeature $feature;

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

		$this->admin_id              = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber_id         = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->original_screen       = $GLOBALS['current_screen'] ?? null;
		$GLOBALS['current_screen']   = null;
		$GLOBALS['wp_query']->is_404 = true;
		$_SERVER['REQUEST_URI']      = '/missing-page/?campaign=test';
		wp_set_current_user( $this->admin_id );

		$this->feature = new ManualRedirectFeature();
		add_action( 'admin_bar_menu', array( $this->feature, 'add_404_toolbar_node' ), 100 );
	}

	public function tear_down(): void {
		remove_action( 'admin_bar_menu', array( $this->feature, 'add_404_toolbar_node' ), 100 );
		wp_set_current_user( 0 );
		$GLOBALS['wp_query']->is_404 = false;
		$GLOBALS['current_screen']   = $this->original_screen;

		parent::tear_down();
	}

	public function test_adds_top_level_same_tab_link_with_path_only_source_on_frontend_404(): void {
		$node = $this->render_toolbar_node();

		self::assertIsObject( $node );
		self::assertFalse( $node->parent );
		self::assertArrayNotHasKey( 'target', $node->meta );

		parse_str( (string) wp_parse_url( $node->href, PHP_URL_QUERY ), $query );
		self::assertSame( Redirect_Query::POST_TYPE, $query['post_type'] ?? null );
		self::assertSame( '/missing-page/', $query['source_path'] ?? null );
	}

	public function test_omits_toolbar_link_for_unauthorized_non_404_admin_or_empty_path(): void {
		wp_set_current_user( $this->subscriber_id );
		self::assertNull( $this->render_toolbar_node() );

		wp_set_current_user( $this->admin_id );
		$GLOBALS['wp_query']->is_404 = false;
		self::assertNull( $this->render_toolbar_node() );

		$GLOBALS['wp_query']->is_404 = true;
		set_current_screen( 'dashboard' );
		self::assertNull( $this->render_toolbar_node() );

		$GLOBALS['current_screen'] = null;
		foreach (
			array(
				'',
				'/',
				'/?p=999999',
				'///?foo=bar',
				'/wp-admin-guide/?ref=1',
				'/WP-ADMIN/missing?x=1',
				'/wp-includes/missing.js',
				'/wp-login.php?action=lost',
				'/wp%2Dlogin.php',
			) as $unredirectable_uri
		) {
			$_SERVER['REQUEST_URI'] = $unredirectable_uri;
			self::assertNull( $this->render_toolbar_node(), $unredirectable_uri );
		}

		$_SERVER['REQUEST_URI'] = '/safe/wp-admin/?ref=1';
		$node                   = $this->render_toolbar_node();
		self::assertIsObject( $node );
		parse_str( (string) wp_parse_url( $node->href, PHP_URL_QUERY ), $query );
		self::assertSame( '/safe/wp-admin/', $query['source_path'] ?? null );
	}

	private function render_toolbar_node(): ?object {
		$admin_bar = new \WP_Admin_Bar();
		do_action( 'admin_bar_menu', $admin_bar );

		return $admin_bar->get_node( 'pwredir-create-redirect' );
	}
}
