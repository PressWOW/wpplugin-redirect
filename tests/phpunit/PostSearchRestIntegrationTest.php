<?php
/**
 * Integration tests for the post-search REST endpoint.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\REST\Post_Search_Controller;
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

	public function test_search_requires_manage_options(): void {
		self::factory()->post->create(
			array(
				'post_title'  => 'Redirect Search Target',
				'post_status' => 'publish',
			)
		);

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		$response = rest_get_server()->dispatch( $this->request( 'Redirect' ) );

		self::assertSame( 403, $response->get_status() );
	}

	public function test_search_returns_relative_public_post_results_for_admins(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Redirect Search Target',
				'post_name'   => 'redirect-search-target',
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $this->admin_id );

		$response = rest_get_server()->dispatch( $this->request( 'Redirect Search', 20 ) );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertIsArray( $data );
		self::assertCount( 1, $data );
		self::assertSame( $post_id, $data[0]['id'] );
		self::assertSame( 'Redirect Search Target', $data[0]['title'] );
		self::assertStringStartsWith( '/', $data[0]['url'] );
		self::assertSame( 'Post', $data[0]['post_type_label'] );
	}

	public function test_search_rejects_terms_shorter_than_two_characters(): void {
		wp_set_current_user( $this->admin_id );

		$response = rest_get_server()->dispatch( $this->request( 'a' ) );

		self::assertSame( 400, $response->get_status() );
	}

	private function request( string $query, int $per_page = 10 ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', '/pwredir/v1/post-search' );
		$request->set_param( 'q', $query );
		$request->set_param( 'per_page', $per_page );

		return $request;
	}
}
