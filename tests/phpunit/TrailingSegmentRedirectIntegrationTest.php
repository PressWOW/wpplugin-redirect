<?php
/**
 * Integration tests for the Trailing Segment Redirect feature.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Features\TrailingSegmentRedirect\Feature;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class TrailingSegmentRedirectIntegrationTest extends Redirect_Test_Case {

	private Feature $feature;

	public function set_up(): void {
		parent::set_up();
		$this->feature = new Feature();
	}

	public function test_redirects_404_with_extra_trailing_segment_to_published_parent_and_keeps_query(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_name'   => 'parent-article',
				'post_status' => 'publish',
			)
		);

		$this->go_to( '/parent-article/extra-junk?utm=test' );
		self::assertTrue( is_404() );
		$_SERVER['REQUEST_URI'] = '/parent-article/extra-junk?utm=test';

		$redirect = $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) );

		self::assertSame(
			array(
				'location' => get_permalink( $post_id ) . '?utm=test',
				'status'   => 301,
			),
			$redirect
		);

		$_SERVER['REQUEST_URI'] = '/parent-article/extra-junk/';
		$slash_redirect         = $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) );
		self::assertSame( get_permalink( $post_id ), $slash_redirect['location'] ?? null );
	}

	public function test_ignores_shallow_paths_non_404s_archives_and_unviewable_or_draft_parents(): void {
		$published_id = self::factory()->post->create(
			array(
				'post_name'   => 'real-page',
				'post_status' => 'publish',
			)
		);
		self::factory()->post->create(
			array(
				'post_name'   => 'secret-draft',
				'post_status' => 'draft',
			)
		);
		self::factory()->category->create( array( 'slug' => 'news-cat' ) );

		// Non-404 request.
		$this->go_to( get_permalink( $published_id ) );
		$_SERVER['REQUEST_URI'] = '/real-page/extra';
		self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) ) );

		// Shallow 1-slash 404, multi-extra-segment 404, draft parent, and archive parent must never redirect.
		foreach ( array( '/only-one-segment', '/real-page/seg1/seg2', '/secret-draft/junk', '/category/news-cat/junk' ) as $uri ) {
			$this->go_to( $uri );
			self::assertTrue( is_404(), $uri );
			$_SERVER['REQUEST_URI'] = $uri;
			self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) ), $uri );
		}

		// Non-viewable CPT parent must never redirect.
		register_post_type(
			'pwredir_hidden_cpt',
			array(
				'public'             => false,
				'publicly_queryable' => false,
				'rewrite'            => array( 'slug' => 'hidden-cpt' ),
			)
		);

		try {
			self::factory()->post->create(
				array(
					'post_type'   => 'pwredir_hidden_cpt',
					'post_name'   => 'private-item',
					'post_status' => 'publish',
				)
			);
			$this->go_to( '/hidden-cpt/private-item/junk' );
			$_SERVER['REQUEST_URI'] = '/hidden-cpt/private-item/junk';
			self::assertNull( $this->run_trapped_redirect( array( $this->feature, 'maybe_redirect' ) ) );
		} finally {
			unregister_post_type( 'pwredir_hidden_cpt' );
		}
	}
}
