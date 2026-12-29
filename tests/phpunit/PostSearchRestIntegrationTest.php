<?php
/**
 * Integration tests for the post-search REST endpoint.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\REST\Post_Search_Controller;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;
use WP_REST_Request;
use WP_REST_Server;

final class PostSearchRestIntegrationTest extends Redirect_Test_Case {
	private int $admin_id;

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();

		( new Post_Search_Controller() )->register_hooks();
		do_action( 'rest_api_init' );

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_enforces_auth_bounds_and_excludes_drafts_and_non_public_redirect_cpt(): void {
		$published_id = self::factory()->post->create(
			array(
				'post_title'  => 'Redirect Search Target',
				'post_name'   => 'redirect-search-target',
				'post_status' => 'publish',
			)
		);
		self::factory()->post->create( array( 'post_title' => 'Redirect Search Draft Secret', 'post_status' => 'draft' ) );
		self::factory()->post->create( array( 'post_type' => Redirect_Query::POST_TYPE, 'post_title' => 'Redirect Search Rule', 'post_status' => 'publish' ) );

		// Unauthenticated -> 401; subscriber -> 403.
		wp_set_current_user( 0 );
		self::assertSame( 401, rest_get_server()->dispatch( $this->request( 'Redirect' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		self::assertSame( 403, rest_get_server()->dispatch( $this->request( 'Redirect' ) )->get_status() );

		// Validation bounds: q < 2 chars or per_page > 20 -> 400.
		wp_set_current_user( $this->admin_id );
		self::assertSame( 400, rest_get_server()->dispatch( $this->request( 'a' ) )->get_status() );
		self::assertSame( 400, rest_get_server()->dispatch( $this->request( 'Redirect', 21 ) )->get_status() );

		$response = rest_get_server()->dispatch( $this->request( 'Redirect Search', 20 ) );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertIsArray( $data );
		self::assertCount( 1, $data );
		self::assertSame( $published_id, $data[0]['id'] );
		self::assertSame( 'Redirect Search Target', $data[0]['title'] );
		self::assertStringStartsWith( '/', $data[0]['url'] );
		self::assertNotEmpty( $data[0]['post_type_label'] );
	}

	private function request( string $query, int $per_page = 10 ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', '/pwredir/v1/post-search' );
		$request->set_param( 'q', $query );
		$request->set_param( 'per_page', $per_page );

		return $request;
	}
}
