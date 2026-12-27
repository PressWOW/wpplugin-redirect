<?php
/**
 * Integration tests for the Attachment Redirect feature.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Features\AttachmentRedirect\Feature;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;
use PressWOW\Redirect\Tests\Support\Redirect_Trapped_Exception;

final class AttachmentRedirectIntegrationTest extends Redirect_Test_Case {

	private Feature $feature;

	/**
	 * Captured redirect from the trapped wp_safe_redirect() call.
	 *
	 * @var array{location: string, status: int}|null
	 */
	private ?array $captured_redirect = null;

	public function set_up(): void {
		parent::set_up();

		$this->feature           = new Feature();
		$this->captured_redirect = null;

		// Trap wp_safe_redirect() so the test does not exit. The feature calls
		// wp_safe_redirect() then exit; throwing inside the wp_redirect filter
		// records the target and unwinds before the exit runs.
		add_filter( 'wp_redirect', array( $this, 'trap_redirect' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'trap_redirect' ), 10 );

		parent::tear_down();
	}

	/**
	 * Capture a redirect and abort before WordPress sends headers or exits.
	 *
	 * @param string $location Redirect target.
	 * @param int    $status   HTTP status code.
	 * @return string Unreachable; the exception unwinds first.
	 */
	public function trap_redirect( string $location, int $status ): string {
		$this->captured_redirect = array(
			'location' => $location,
			'status'   => $status,
		);

		throw new Redirect_Trapped_Exception();
	}

	public function test_register_hooks_wires_template_redirect_and_canonical_filter(): void {
		$this->feature->register_hooks();

		self::assertSame(
			5,
			has_action( 'template_redirect', array( $this->feature, 'redirect_attachment' ) )
		);
		self::assertSame(
			10,
			has_filter( 'redirect_canonical', array( $this->feature, 'prevent_core_attachment_redirect' ) )
		);
	}

	public function test_attachment_redirects_to_published_parent_post(): void {
		$parent_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$attachment_id = self::factory()->attachment->create_object(
			'image.jpg',
			$parent_id,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);

		$this->go_to( get_attachment_link( $attachment_id ) );
		self::assertTrue( is_attachment() );

		$this->run_trapped_redirect();

		self::assertNotNull( $this->captured_redirect );
		self::assertSame( get_permalink( $parent_id ), $this->captured_redirect['location'] );
		self::assertSame( 301, $this->captured_redirect['status'] );
	}

	public function test_attachment_with_unpublished_parent_redirects_to_homepage(): void {
		// Resolve the attachment query against a published parent so the
		// request is a real attachment query, then unpublish the parent
		// before invoking the redirect. This is the only way to reach the
		// "parent exists but is not published" branch: an inherit-status
		// attachment of an already-unpublished parent is not queryable.
		$parent_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$attachment_id = self::factory()->attachment->create_object(
			'image.jpg',
			$parent_id,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);

		$this->go_to( get_attachment_link( $attachment_id ) );
		self::assertTrue( is_attachment() );

		wp_update_post(
			array(
				'ID'          => $parent_id,
				'post_status' => 'draft',
			)
		);

		$this->run_trapped_redirect();

		self::assertNotNull( $this->captured_redirect );
		self::assertSame( home_url( '/' ), $this->captured_redirect['location'] );
		self::assertSame( 301, $this->captured_redirect['status'] );
	}

	public function test_orphan_attachment_redirects_to_homepage(): void {
		$attachment_id = self::factory()->attachment->create_object(
			'image.jpg',
			0,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);

		$this->go_to( get_attachment_link( $attachment_id ) );
		self::assertTrue( is_attachment() );

		$this->run_trapped_redirect();

		self::assertNotNull( $this->captured_redirect );
		self::assertSame( home_url( '/' ), $this->captured_redirect['location'] );
		self::assertSame( 301, $this->captured_redirect['status'] );
	}

	public function test_non_attachment_request_does_not_redirect(): void {
		$parent_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$this->go_to( get_permalink( $parent_id ) );
		self::assertFalse( is_attachment() );

		$this->run_trapped_redirect();

		self::assertNull( $this->captured_redirect );
	}

	public function test_canonical_filter_cancels_core_redirect_only_for_attachments(): void {
		$parent_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$attachment_id = self::factory()->attachment->create_object(
			'image.jpg',
			$parent_id,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);

		$this->go_to( get_attachment_link( $attachment_id ) );
		self::assertTrue( is_attachment() );
		self::assertFalse(
			$this->feature->prevent_core_attachment_redirect(
				'https://example.org/image.jpg',
				get_attachment_link( $attachment_id )
			)
		);

		$this->go_to( get_permalink( $parent_id ) );
		self::assertFalse( is_attachment() );
		self::assertSame(
			'https://example.org/canonical',
			$this->feature->prevent_core_attachment_redirect(
				'https://example.org/canonical',
				get_permalink( $parent_id )
			)
		);
	}

	public function test_attachment_with_non_viewable_parent_post_type_redirects_to_homepage(): void {
		register_post_type(
			'pwredir_private_cpt',
			array(
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
			)
		);

		try {
			$parent_id = self::factory()->post->create(
				array(
					'post_type'   => 'pwredir_private_cpt',
					'post_status' => 'publish',
				)
			);
			$attachment_id = self::factory()->attachment->create_object(
				array(
					'file'           => 'non-viewable-parent.jpg',
					'post_parent'    => $parent_id,
					'post_mime_type' => 'image/jpeg',
				)
			);

			$this->go_to( get_attachment_link( $attachment_id ) );
			$this->run_trapped_redirect();

			self::assertSame(
				array(
					'location' => home_url( '/' ),
					'status'   => 301,
				),
				$this->captured_redirect
			);
		} finally {
			unregister_post_type( 'pwredir_private_cpt' );
		}
	}

	public function test_canonical_filter_accepts_false_without_type_error(): void {
		self::assertFalse(
			$this->feature->prevent_core_attachment_redirect(
				false,
				'https://example.org/attachment/'
			)
		);
	}

	public function test_canonical_filter_handles_null_without_type_error(): void {
		self::assertNull(
			$this->feature->prevent_core_attachment_redirect(
				null,
				null
			)
		);
	}

	/**
	 * Run redirect_attachment() and swallow the trapped-redirect unwind.
	 *
	 * @return void
	 */
	private function run_trapped_redirect(): void {
		try {
			$this->feature->redirect_attachment();
		} catch ( Redirect_Trapped_Exception $e ) {
			unset( $e );
		}
	}
}
