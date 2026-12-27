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

	private string $original_request_uri;

	private mixed $original_screen;

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

		$this->admin_id             = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber_id        = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->original_request_uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->original_screen      = $GLOBALS['current_screen'] ?? null;

		$GLOBALS['current_screen'] = null;
		$GLOBALS['wp_query']->is_404 = true;
		$_SERVER['REQUEST_URI']     = '/missing-page/?campaign=test';
		wp_set_current_user( $this->admin_id );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		$GLOBALS['wp_query']->is_404 = false;
		$GLOBALS['current_screen']  = $this->original_screen;
		$_SERVER['REQUEST_URI']      = $this->original_request_uri;

		parent::tear_down();
	}

	public function test_adds_top_level_same_tab_link_with_path_only_source(): void {
		$admin_bar = $this->render_toolbar_node();
		$node      = $admin_bar->get_node( 'pwredir-create-redirect' );

		self::assertIsObject( $node );
		self::assertSame( 'Create Redirect', $node->title );
		self::assertFalse( $node->parent );
		self::assertArrayNotHasKey( 'target', $node->meta );
		self::assertSame( 'Create a redirect for this 404 page', $node->meta['title'] ?? null );
		self::assertSame( 'Create a redirect for this 404 page', $node->meta['menu_title'] ?? null );

		parse_str( (string) wp_parse_url( $node->href, PHP_URL_QUERY ), $query );

		self::assertSame( Redirect_Query::POST_TYPE, $query['post_type'] ?? null );
		self::assertSame( '/missing-page/', $query['source_path'] ?? null );
	}

	public function test_does_not_add_link_without_redirect_management_capability(): void {
		wp_set_current_user( $this->subscriber_id );

		self::assertNull( $this->render_toolbar_node()->get_node( 'pwredir-create-redirect' ) );
	}

	public function test_does_not_add_link_for_non_404_request(): void {
		$GLOBALS['wp_query']->is_404 = false;

		self::assertNull( $this->render_toolbar_node()->get_node( 'pwredir-create-redirect' ) );
	}

	public function test_does_not_add_link_in_admin(): void {
		set_current_screen( 'dashboard' );

		self::assertNull( $this->render_toolbar_node()->get_node( 'pwredir-create-redirect' ) );
	}

	public function test_does_not_add_link_without_a_request_path(): void {
		$_SERVER['REQUEST_URI'] = '';

		self::assertNull( $this->render_toolbar_node()->get_node( 'pwredir-create-redirect' ) );
	}

	private function render_toolbar_node(): \WP_Admin_Bar {
		$admin_bar = new \WP_Admin_Bar();

		( new ManualRedirectFeature() )->add_404_toolbar_node( $admin_bar );

		return $admin_bar;
	}
}
