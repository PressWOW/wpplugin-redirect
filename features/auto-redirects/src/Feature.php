<?php
/**
 * Auto Redirects feature.
 *
 * Monitors all public post types for permalink changes and automatically
 * creates 301 redirects from the old URL to the new one.
 *
 * @package PressWOW\Redirect\Features\AutoRedirects
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\AutoRedirects;

use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\PostTypes\Redirect_Post_Type;
use PressWOW\Redirect\Admin\Feature_Settings;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Taxonomies\Redirect_Category_Taxonomy;

/**
 * Auto Redirects feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Default taxonomy term name for auto-created redirects.
	 */
	private const DEFAULT_TERM_NAME = 'Auto Redirect';

	/**
	 * Default taxonomy term slug for auto-created redirects.
	 */
	private const DEFAULT_TERM_SLUG = 'auto-redirect';

	/**
	 * Field name for the category setting.
	 */
	private const CATEGORY_FIELD = 'pwredir_auto_redirect_category';

	/**
	 * Batch size for paginated post queries.
	 */
	private const QUERY_BATCH_SIZE = 100;

	/**
	 * Redirect query service.
	 *
	 * @var Redirect_Query
	 */
	private Redirect_Query $redirect_query;

	/**
	 * Htaccess manager service.
	 *
	 * @var Htaccess_Manager
	 */
	private Htaccess_Manager $htaccess_manager;

	/**
	 * Old permalinks captured before update.
	 *
	 * @var array<int, string>
	 */
	private array $old_permalinks = array();

	/**
	 * Register WordPress hooks.
	 *
	 * Called on both admin and frontend for active features.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		$this->redirect_query   = new Redirect_Query();
		$this->htaccess_manager = new Htaccess_Manager( $this->redirect_query );

		// Ensure the redirect CPT and taxonomy exist even if manual-redirects is not active.
		add_action( 'init', array( $this, 'ensure_post_type' ) );

		// Capture and compare permalinks in every request context, including REST API saves.
		add_action( 'pre_post_update', array( $this, 'capture_old_permalink' ), 10, 2 );
		add_action( 'post_updated', array( $this, 'maybe_create_redirect' ), 10, 3 );

		// Prune WordPress core `_wp_old_slug` fallback when an auto-redirect is trashed, deleted, or held for review.
		add_action( 'wp_trash_post', array( $this, 'prune_old_slug_for_redirect' ) );
		add_action( 'before_delete_post', array( $this, 'prune_old_slug_for_redirect' ) );
		add_action( 'transition_post_status', array( $this, 'prune_old_slug_on_review' ), 10, 3 );
	}

	/**
	 * Register the redirect CPT and taxonomy if not already registered.
	 *
	 * This ensures auto-redirects works even if manual-redirects feature
	 * is not active. WordPress ignores duplicate registrations gracefully
	 * when we guard with post_type_exists(). Default term insertion runs
	 * lazily in admin or upon creating an auto-redirect so frontend requests
	 * never issue term writes.
	 *
	 * @return void
	 */
	public function ensure_post_type(): void {
		if ( ! post_type_exists( Redirect_Query::POST_TYPE ) ) {
			( new Redirect_Category_Taxonomy() )->register();
			( new Redirect_Post_Type() )->register();
		}
	}

	/**
	 * Ensure the default "Auto Redirect" taxonomy term exists.
	 *
	 * Creates the term if it does not exist yet and sets it as the
	 * default setting value when no category has been configured.
	 *
	 * @return void
	 */
	public function ensure_default_term(): void {
		$term = get_term_by( 'slug', self::DEFAULT_TERM_SLUG, Redirect_Query::TAXONOMY );

		if ( $term instanceof \WP_Term ) {
			$term_id = $term->term_id;
		} else {
			$result = wp_insert_term(
				self::DEFAULT_TERM_NAME,
				Redirect_Query::TAXONOMY,
				array( 'slug' => self::DEFAULT_TERM_SLUG )
			);

			if ( is_wp_error( $result ) ) {
				return;
			}

			$term_id = $result['term_id'];
		}

		// Set as default if no category has been configured yet.
		if ( ! Feature_Settings::has_value( 'pwredir_feature_auto_redirects_settings', self::CATEGORY_FIELD ) ) {
			Feature_Settings::set_value( 'pwredir_feature_auto_redirects_settings', self::CATEGORY_FIELD, $term_id );
		}
	}

	/**
	 * Get the configured category term ID for auto-created redirects.
	 *
	 * Falls back to the default "Auto Redirect" term if no setting exists.
	 *
	 * @return int Term ID, or 0 if unavailable.
	 */
	private function get_category_id(): int {
		$term_id = Feature_Settings::get_int( 'pwredir_feature_auto_redirects_settings', self::CATEGORY_FIELD );
		if ( ! empty( $term_id ) ) {
			return (int) $term_id;
		}

		// Fallback: look up or lazily initialize the default term when needed for a new redirect.
		$term = get_term_by( 'slug', self::DEFAULT_TERM_SLUG, Redirect_Query::TAXONOMY );

		if ( ! $term instanceof \WP_Term ) {
			$this->ensure_default_term();
			$term = get_term_by( 'slug', self::DEFAULT_TERM_SLUG, Redirect_Query::TAXONOMY );
		}

		return $term instanceof \WP_Term ? $term->term_id : 0;
	}

	/**
	 * Store the old permalink before the post is updated.
	 *
	 * Only for published posts on public post types.
	 * Skips the redirect CPT itself to avoid recursion.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $data    Array of unslashed post data.
	 * @return void
	 */
	public function capture_old_permalink( mixed $post_id, mixed $data ): void {
		unset( $data );

		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id <= 0 ) {
			return;
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return;
		}

		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		if ( Redirect_Query::POST_TYPE === $post->post_type ) {
			return;
		}

		$permalink = get_permalink( $post );

		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return;
		}

		$this->old_permalinks[ $post_id ] = $permalink;
	}

	/**
	 * Compare old and new permalinks after update.
	 *
	 * If the URL changed, creates a 301 redirect from old to new
	 * and syncs the .htaccess file.
	 *
	 * @param mixed $post_id     Post ID.
	 * @param mixed $post_after  Post object after the update.
	 * @param mixed $post_before Post object before the update.
	 * @return void
	 */
	public function maybe_create_redirect( mixed $post_id, mixed $post_after, mixed $post_before ): void {
		unset( $post_before );

		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id <= 0 || ! $post_after instanceof \WP_Post || ! isset( $this->old_permalinks[ $post_id ] ) ) {
			return;
		}

		if ( 'publish' !== $post_after->post_status ) {
			return;
		}

		$old_url = $this->old_permalinks[ $post_id ];
		$new_url = get_permalink( $post_after );

		unset( $this->old_permalinks[ $post_id ] );

		if ( ! is_string( $new_url ) || '' === $new_url || $old_url === $new_url ) {
			return;
		}

		// Extract paths from full URLs — redirects use relative paths only.
		$old_path = wp_parse_url( $old_url, PHP_URL_PATH );
		$new_path = wp_parse_url( $new_url, PHP_URL_PATH );

		if ( ! is_string( $old_path ) || '' === $old_path || ! is_string( $new_path ) || '' === $new_path ) {
			return;
		}

		// Update existing redirects that point to the old path to point to the new path.
		// This prevents redirect chains (e.g., /foo -> /bar -> /baz becomes /foo -> /baz).
		$updated_targets = $this->redirect_query->update_targets( $old_url, $new_path );

		// Don't create duplicate redirects.
		if ( $this->redirect_query->redirect_exists( $old_path ) ) {
			if ( $updated_targets > 0 ) {
				$this->htaccess_manager->sync();
			}
			return;
		}

		$redirect_id = $this->redirect_query->create_redirect(
			source_path: $old_path,
			target_url: $new_path,
			http_code: 301,
			auto_created: true,
			category_id: $this->get_category_id(),
		);

		if ( is_int( $redirect_id ) && $redirect_id > 0 ) {
			update_post_meta( $redirect_id, Redirect_Query::META_SOURCE_POST_ID, $post_id );
			$this->htaccess_manager->sync();
		} elseif ( $updated_targets > 0 ) {
			$this->htaccess_manager->sync();
		}
	}

	/**
	 * Prune matching core `_wp_old_slug` meta when an auto-redirect transitions to review.
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $post       Post object.
	 * @return void
	 */
	public function prune_old_slug_on_review( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( ! $post instanceof \WP_Post || Redirect_Query::POST_TYPE !== $post->post_type || Redirect_Query::STATUS_REVIEW !== $new_status || $new_status === $old_status ) {
			return;
		}

		$this->prune_old_slug_for_redirect( $post->ID );
	}

	/**
	 * Prune matching WordPress `_wp_old_slug` post meta when an auto-redirect is trashed, deleted, or held for review.
	 *
	 * @param mixed $redirect_id Redirect post ID.
	 * @return void
	 */
	public function prune_old_slug_for_redirect( mixed $redirect_id ): void {
		$redirect_id = is_numeric( $redirect_id ) ? (int) $redirect_id : 0;
		if ( $redirect_id <= 0 || Redirect_Query::POST_TYPE !== get_post_type( $redirect_id ) ) {
			return;
		}

		$raw_auto = get_post_meta( $redirect_id, Redirect_Query::META_AUTO, true );
		if ( '1' !== ( is_scalar( $raw_auto ) ? (string) $raw_auto : '' ) ) {
			return;
		}

		$raw_source  = get_post_meta( $redirect_id, Redirect_Query::META_SOURCE, true );
		$source_path = trim( is_string( $raw_source ) ? $raw_source : '', '/' );
		if ( '' === $source_path ) {
			return;
		}

		$segments = explode( '/', $source_path );
		$old_slug = (string) end( $segments );
		if ( '' === $old_slug ) {
			return;
		}

		$raw_source_post_id = get_post_meta( $redirect_id, Redirect_Query::META_SOURCE_POST_ID, true );
		$source_post_id     = is_numeric( $raw_source_post_id ) ? (int) $raw_source_post_id : 0;
		if ( $source_post_id > 0 ) {
			delete_post_meta( $source_post_id, '_wp_old_slug', $old_slug );
		}

		$raw_target  = get_post_meta( $redirect_id, Redirect_Query::META_TARGET, true );
		$target_raw  = is_string( $raw_target ) ? $raw_target : '';
		$parsed_path = wp_parse_url( $target_raw, PHP_URL_PATH );
		$target_path = trim( is_string( $parsed_path ) ? $parsed_path : '', '/' );

		$candidate_posts = array();
		$page            = 1;

		do {
			$batch_posts = get_posts(
				array(
					'post_type'              => 'any',
					'post_status'            => 'any',
					'posts_per_page'         => self::QUERY_BATCH_SIZE,
					'paged'                  => $page,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'meta_query'             => array(
						array(
							'key'   => '_wp_old_slug',
							'value' => $old_slug,
						),
					),
				)
			);

			foreach ( $batch_posts as $candidate_post ) {
				if ( $candidate_post instanceof \WP_Post ) {
					$candidate_posts[] = $candidate_post;
				}
			}

			$batch_count = count( $batch_posts );
			++$page;
		} while ( self::QUERY_BATCH_SIZE === $batch_count );

		foreach ( $candidate_posts as $candidate_post ) {
			if ( $candidate_post->ID === $source_post_id ) {
				continue;
			}

			if ( '' === $target_path ) {
				delete_post_meta( $candidate_post->ID, '_wp_old_slug', $old_slug );
				continue;
			}

			$permalink = get_permalink( $candidate_post );
			if ( ! is_string( $permalink ) || '' === $permalink ) {
				continue;
			}

			$candidate_parsed = wp_parse_url( $permalink, PHP_URL_PATH );
			$candidate_path   = trim( is_string( $candidate_parsed ) ? $candidate_parsed : '', '/' );
			if ( $candidate_path === $target_path ) {
				delete_post_meta( $candidate_post->ID, '_wp_old_slug', $old_slug );
			}
		}
	}
}
