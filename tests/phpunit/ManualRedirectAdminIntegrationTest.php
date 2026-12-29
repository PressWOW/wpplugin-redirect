<?php
/**
 * Integration tests for manual redirect admin meta saving and authorization.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Redirect_Admin_Screen;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class ManualRedirectAdminIntegrationTest extends Redirect_Test_Case {
	private int $admin_id;

	public function set_up(): void {
		parent::set_up();

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		$_POST = array();

		parent::tear_down();
	}

	public function test_save_meta_boxes_normalizes_meta_and_defaults_invalid_code(): void {
		$post_id = $this->create_redirect_post();
		$_POST   = array(
			'_pwredir_redirect_nonce' => wp_create_nonce( 'pwredir_redirect_meta' ),
			'pwredir_source_path'     => 'admin-created-source',
			'pwredir_target_url'      => 'https://example.test/target/?a=1',
			'pwredir_http_code'       => '999',
		);

		( new Redirect_Admin_Screen() )->save_meta_boxes( $post_id, get_post( $post_id ) );

		self::assertSame( '/admin-created-source', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( 'https://example.test/target/?a=1', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '301', get_post_meta( $post_id, Redirect_Query::META_CODE, true ) );
		self::assertSame( '/admin-created-source', get_post( $post_id )->post_title );
	}

	/**
	 * @dataProvider blocked_source_provider
	 */
	public function test_save_meta_boxes_rejects_protected_and_absolute_sources( string $source ): void {
		$post_id = $this->create_redirect_post();
		$_POST   = array(
			'_pwredir_redirect_nonce' => wp_create_nonce( 'pwredir_redirect_meta' ),
			'pwredir_source_path'     => $source,
			'pwredir_target_url'      => '/safe-target/',
			'pwredir_http_code'       => '302',
		);

		( new Redirect_Admin_Screen() )->save_meta_boxes( $post_id, get_post( $post_id ) );

		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
		self::assertNotFalse( get_transient( 'pwredir_blocked_source_' . $this->admin_id ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function blocked_source_provider(): array {
		return array(
			'core wp-admin path' => array( '/wp-admin/options.php' ),
			'absolute https url' => array( 'HTTPS://example.com/source' ),
		);
	}

	public function test_save_meta_boxes_requires_valid_nonce_and_manage_options(): void {
		$post_id       = $this->create_redirect_post();
		$screen        = new Redirect_Admin_Screen();
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$_POST = array(
			'_pwredir_redirect_nonce' => 'invalid-nonce',
			'pwredir_source_path'     => '/should-not-save',
			'pwredir_target_url'      => '/target/',
			'pwredir_http_code'       => '301',
		);
		$screen->save_meta_boxes( $post_id, get_post( $post_id ) );
		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );

		wp_set_current_user( $subscriber_id );
		$_POST['_pwredir_redirect_nonce'] = wp_create_nonce( 'pwredir_redirect_meta' );
		$screen->save_meta_boxes( $post_id, get_post( $post_id ) );
		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );
	}

	private function create_redirect_post(): int {
		return (int) wp_insert_post(
			array(
				'post_type'   => Redirect_Query::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => '',
			)
		);
	}
}
