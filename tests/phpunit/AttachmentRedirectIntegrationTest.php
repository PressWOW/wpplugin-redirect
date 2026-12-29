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

final class AttachmentRedirectIntegrationTest extends Redirect_Test_Case {

	private Feature $feature;

	public function set_up(): void {
		parent::set_up();
		$this->feature = new Feature();
	}

	public function test_redirects_attachment_to_published_parent_and_falls_back_to_home_for_draft_or_orphan(): void {
		$parent_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$attachment_id = $this->create_image_attachment( $parent_id );

		$this->go_to( get_attachment_link( $attachment_id ) );
		self::assertTrue( is_attachment() );
		self::assertSame(
			array(
				'location' => get_permalink( $parent_id ),
				'status'   => 301,
			),
			$this->run_trapped_redirect( array( $this->feature, 'redirect_attachment' ) )
		);

		// Unpublishing the parent falls back to homepage.
		wp_update_post(
			array(
				'ID'          => $parent_id,
				'post_status' => 'draft',
			)
		);
		self::assertSame(
			array(
				'location' => home_url( '/' ),
				'status'   => 301,
			),
			$this->run_trapped_redirect( array( $this->feature, 'redirect_attachment' ) )
		);

		// Orphan attachment falls back to homepage.
		$orphan_id = $this->create_image_attachment( 0 );
		$this->go_to( get_attachment_link( $orphan_id ) );
		self::assertSame(
			array(
				'location' => home_url( '/' ),
				'status'   => 301,
			),
			$this->run_trapped_redirect( array( $this->feature, 'redirect_attachment' ) )
		);

		// Non-attachment does not redirect.
		$regular_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->go_to( get_permalink( $regular_id ) );
		self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'redirect_attachment' ) ) );
	}

	public function test_attachment_with_non_viewable_parent_redirects_to_homepage(): void {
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
			$attachment_id = $this->create_image_attachment( $parent_id );

			$this->go_to( get_attachment_link( $attachment_id ) );
			self::assertSame(
				array(
					'location' => home_url( '/' ),
					'status'   => 301,
				),
				$this->run_trapped_redirect( array( $this->feature, 'redirect_attachment' ) )
			);
		} finally {
			unregister_post_type( 'pwredir_private_cpt' );
		}
	}

	public function test_canonical_filter_cancels_only_attachments_and_accepts_non_string_values(): void {
		$parent_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$attachment_id = $this->create_image_attachment( $parent_id );

		$this->go_to( get_attachment_link( $attachment_id ) );
		self::assertFalse( $this->feature->prevent_core_attachment_redirect( 'https://example.org/image.jpg', get_attachment_link( $attachment_id ) ) );

		$this->go_to( get_permalink( $parent_id ) );
		self::assertSame( 'https://example.org/canonical', $this->feature->prevent_core_attachment_redirect( 'https://example.org/canonical', get_permalink( $parent_id ) ) );
		self::assertFalse( $this->feature->prevent_core_attachment_redirect( false, 'https://example.org/attachment/' ) );
		self::assertNull( $this->feature->prevent_core_attachment_redirect( null, null ) );
	}

	private function create_image_attachment( int $parent_id ): int {
		return self::factory()->attachment->create_object(
			'image.jpg',
			$parent_id,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);
	}
}
