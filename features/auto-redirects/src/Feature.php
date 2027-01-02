<?php
/**
 * Auto Redirects feature.
 *
 * @package PressWOW\Redirect\Features\AutoRedirects
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\AutoRedirects;

use PressWOW\Redirect\Admin\Feature_Settings;
use PressWOW\Redirect\Contracts\Admin_Feature_Interface;
use PressWOW\Redirect\Contracts\Feature_Interface;
use PressWOW\Redirect\Plugin;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Query;

/**
 * Auto Redirects feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	private const DEFAULT_TERM_NAME = 'Auto Redirect';
	private const DEFAULT_TERM_SLUG = 'auto-redirect';
	private const SETTINGS_OPTION   = 'pwredir_feature_auto_redirects_settings';
	private const CATEGORY_FIELD    = 'pwredir_auto_redirect_category';

	private Redirect_Query $redirect_query;
	private Htaccess_Manager $htaccess_manager;

	/** @var array<int, string> */
	private array $old_permalinks = array();

	public function __construct(
		?Redirect_Query $redirect_query = null,
		?Htaccess_Manager $htaccess_manager = null,
	) {
		$plugin       = Plugin::instance();
		$shared_query = $plugin->get_service( 'redirect_query' );
		$shared_ht    = $plugin->get_service( 'htaccess_manager' );

		$this->redirect_query   = $redirect_query ?? ( $shared_query instanceof Redirect_Query ? $shared_query : new Redirect_Query() );
		$this->htaccess_manager = $htaccess_manager ?? (
			null === $redirect_query && $shared_ht instanceof Htaccess_Manager
				? $shared_ht
				: new Htaccess_Manager( $this->redirect_query )
		);
	}

	public function register_hooks(): void {
		add_action( 'pre_post_update', array( $this, 'capture_old_permalink' ), 10, 2 );
		add_action( 'post_updated', array( $this, 'maybe_create_redirect' ), 10, 3 );
		add_action( 'wp_trash_post', array( $this, 'prune_old_slug_for_redirect' ) );
		add_action( 'before_delete_post', array( $this, 'prune_old_slug_for_redirect' ) );
		add_action( 'transition_post_status', array( $this, 'prune_old_slug_on_review' ), 10, 3 );
	}

	public function register_admin_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_ensure_default_term' ) );
	}

	public function maybe_ensure_default_term(): void {
		if ( Feature_Settings::has_value( self::SETTINGS_OPTION, self::CATEGORY_FIELD ) || ! taxonomy_exists( Redirect_Query::TAXONOMY ) ) {
			return;
		}

		$this->ensure_default_term();
	}

	public function ensure_default_term(): void {
		$term = get_term_by( 'slug', self::DEFAULT_TERM_SLUG, Redirect_Query::TAXONOMY );

		if ( $term instanceof \WP_Term ) {
			$term_id = $term->term_id;
		} else {
			$result = wp_insert_term( self::DEFAULT_TERM_NAME, Redirect_Query::TAXONOMY, array( 'slug' => self::DEFAULT_TERM_SLUG ) );
			if ( is_wp_error( $result ) ) {
				return;
			}
			$term_id = $result['term_id'];
		}

		if ( ! Feature_Settings::has_value( self::SETTINGS_OPTION, self::CATEGORY_FIELD ) ) {
			Feature_Settings::set_value( self::SETTINGS_OPTION, self::CATEGORY_FIELD, $term_id );
		}
	}

	private function get_category_id(): int {
		if ( Feature_Settings::has_value( self::SETTINGS_OPTION, self::CATEGORY_FIELD ) ) {
			return max( 0, Feature_Settings::get_int( self::SETTINGS_OPTION, self::CATEGORY_FIELD ) );
		}

		$term = get_term_by( 'slug', self::DEFAULT_TERM_SLUG, Redirect_Query::TAXONOMY );
		if ( ! $term instanceof \WP_Term ) {
			$this->ensure_default_term();
			$term = get_term_by( 'slug', self::DEFAULT_TERM_SLUG, Redirect_Query::TAXONOMY );
		}

		return $term instanceof \WP_Term ? $term->term_id : 0;
	}

	public function capture_old_permalink( mixed $post_id, mixed $data ): void {
		unset( $data );

		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || Redirect_Query::POST_TYPE === $post->post_type || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		$permalink = get_permalink( $post );
		if ( is_string( $permalink ) && '' !== $permalink ) {
			$this->old_permalinks[ $post_id ] = $permalink;
		}
	}

	public function maybe_create_redirect( mixed $post_id, mixed $post_after, mixed $post_before ): void {
		unset( $post_before );

		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( $post_id <= 0 || ! $post_after instanceof \WP_Post || ! isset( $this->old_permalinks[ $post_id ] ) ) {
			return;
		}

		$old_url = $this->old_permalinks[ $post_id ];
		unset( $this->old_permalinks[ $post_id ] );

		if ( 'publish' !== $post_after->post_status ) {
			return;
		}

		$new_url = get_permalink( $post_after );

		if ( ! is_string( $new_url ) || '' === $new_url || $old_url === $new_url ) {
			return;
		}

		$old_path = wp_parse_url( $old_url, PHP_URL_PATH );
		$new_path = wp_parse_url( $new_url, PHP_URL_PATH );
		if ( ! is_string( $old_path ) || '' === $old_path || ! is_string( $new_path ) || '' === $new_path ) {
			return;
		}

		$this->htaccess_manager->batch(
			function () use ( $old_url, $old_path, $new_path, $post_id ): void {
				$updated_targets = $this->redirect_query->update_targets( $old_url, $new_path );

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
					source_post_id: $post_id,
				);

				if ( ( is_int( $redirect_id ) && $redirect_id > 0 ) || $updated_targets > 0 ) {
					$this->htaccess_manager->sync();
				}
			},
			false
		);
	}

	public function prune_old_slug_on_review( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( $post instanceof \WP_Post && Redirect_Query::POST_TYPE === $post->post_type && Redirect_Query::STATUS_REVIEW === $new_status && $new_status !== $old_status ) {
			$this->prune_old_slug_for_redirect( $post->ID );
		}
	}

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
		$segments    = '' !== $source_path ? explode( '/', $source_path ) : array();
		$old_slug    = (string) end( $segments );
		if ( '' === $old_slug ) {
			return;
		}

		$raw_source_post_id = get_post_meta( $redirect_id, Redirect_Query::META_SOURCE_POST_ID, true );
		$source_post_id     = is_numeric( $raw_source_post_id ) ? (int) $raw_source_post_id : 0;
		if ( $source_post_id > 0 ) {
			delete_post_meta( $source_post_id, '_wp_old_slug', $old_slug );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Targeted postmeta lookup replacing full post-table scan.
		$candidate_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_old_slug' AND meta_value = %s",
				$old_slug
			)
		);

		$candidate_ids = array_values(
			array_filter(
				array_map( 'intval', is_array( $candidate_ids ) ? $candidate_ids : array() ),
				static fn ( int $id ): bool => $id > 0 && $id !== $source_post_id
			)
		);

		if ( array() === $candidate_ids ) {
			return;
		}

		_prime_post_caches( $candidate_ids, false, false );

		$raw_target  = get_post_meta( $redirect_id, Redirect_Query::META_TARGET, true );
		$parsed_path = is_string( $raw_target ) ? wp_parse_url( $raw_target, PHP_URL_PATH ) : null;
		$target_path = trim( is_string( $parsed_path ) ? $parsed_path : '', '/' );

		foreach ( $candidate_ids as $candidate_id ) {
			if ( '' === $target_path ) {
				delete_post_meta( $candidate_id, '_wp_old_slug', $old_slug );
				continue;
			}

			$permalink      = get_permalink( $candidate_id );
			$candidate_path = is_string( $permalink ) ? wp_parse_url( $permalink, PHP_URL_PATH ) : null;
			if ( is_string( $candidate_path ) && trim( $candidate_path, '/' ) === $target_path ) {
				delete_post_meta( $candidate_id, '_wp_old_slug', $old_slug );
			}
		}
	}
}
