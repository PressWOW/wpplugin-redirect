<?php
/**
 * Test-only MU-plugin providing fast deterministic state reset for PressWOW Redirect E2E tests.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

use PressWOW\Redirect\PostTypes\Redirect_Post_Type;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Taxonomies\Redirect_Category_Taxonomy;

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'pwredir-test/v1',
			'/reset',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn (): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response {
					global $wpdb, $wp_rewrite;

					$default_features = array( 'manual-redirects', 'auto-redirects', '404-log', 'trailing-segment-redirect', 'attachment-redirect' );
					$raw_features     = $request->get_param( 'active_features' );
					$active_features  = array_values( array_filter( is_array( $raw_features ) ? $raw_features : $default_features, 'is_string' ) );

					( new Redirect_Category_Taxonomy() )->register();
					( new Redirect_Post_Type() )->register();
					( new Redirect_Query() )->register_review_status();
					Log_404_Table::maybe_create_table();

					$post_ids = $wpdb->get_col(
						$wpdb->prepare(
							"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s OR post_name LIKE %s OR post_title LIKE %s",
							Redirect_Query::POST_TYPE,
							$wpdb->esc_like( 'pwredir-e2e-' ) . '%',
							$wpdb->esc_like( 'PressWOW' ) . '%'
						)
					);
					foreach ( $post_ids as $post_id ) {
						wp_delete_post( (int) $post_id, true );
					}

					$term_ids = get_terms( array( 'taxonomy' => Redirect_Query::TAXONOMY, 'hide_empty' => false, 'fields' => 'ids' ) );
					if ( is_array( $term_ids ) ) {
						foreach ( $term_ids as $term_id ) {
							wp_delete_term( (int) $term_id, Redirect_Query::TAXONOMY );
						}
					}

					( new Log_404_Table() )->delete_all();
					Htaccess_Manager::clear_rules();
					Redirect_Query::invalidate_cache();
					delete_option( 'pwredir_feature_404_log_settings' );
					delete_option( 'pwredir_feature_auto_redirects_settings' );
					delete_transient( 'pwredir_blocked_source_' . get_current_user_id() );

					$needs_flush = (bool) $request->get_param( 'flush_rewrites' );
					if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) {
						$wp_rewrite->set_permalink_structure( '/%postname%/' );
						$needs_flush = true;
					}

					if ( 'twentytwentyfive' !== get_stylesheet() ) {
						switch_theme( 'twentytwentyfive' );
					}

					update_option( 'pwredir_active_features', $active_features, true );

					$seeded_category_id = 0;
					if ( (bool) $request->get_param( 'seed_redirects' ) ) {
						$term = wp_insert_term( 'E2E Redirect Group', Redirect_Query::TAXONOMY, array( 'slug' => 'pwredir-e2e-group' ) );
						if ( is_array( $term ) ) {
							$seeded_category_id = (int) $term['term_id'];
						}

						wp_insert_post(
							array(
								'post_type'    => 'page',
								'post_status'  => 'publish',
								'post_title'   => 'PressWOW Redirect E2E Target',
								'post_name'    => 'pwredir-e2e-target',
								'post_content' => 'PressWOW redirect target reached.',
							)
						);
						$query = new Redirect_Query();
						$query->create_redirect( '/pwredir-e2e-old', '/pwredir-e2e-target/', 302 );
						$query->create_redirect( '/pwredir-e2e-target-has-query', '/pwredir-e2e-target/?seed=1', 301 );
						$query->create_redirect( '/pwredir-e2e-case-source', '/pwredir-e2e-target/', 301 );
						foreach ( array( 301, 302, 307, 308 ) as $code ) {
							$query->create_redirect( "/pwredir-e2e-code-{$code}", '/pwredir-e2e-target/', $code );
						}
					}

					if ( (bool) $request->get_param( 'seed_404_logs' ) ) {
						$table = $wpdb->prefix . Log_404_Table::TABLE_NAME;
						$now   = current_time( 'mysql' );
						$rows  = array(
							array( '/pwredir-e2e-missing-from-log/', 'https://example.test/referrer' ),
							array( '/pwredir-e2e-delete-one/', '' ),
							array( '/pwredir-e2e-bulk-delete/', '' ),
							array( '/aaa-pwredir-e2e-sort/', '' ),
						);
						for ( $i = 1; $i <= 52; ++$i ) {
							$rows[] = array( sprintf( '/pwredir-e2e-page-%02d/', $i ), '' );
						}
						$rows[]       = array( '/zzz-pwredir-e2e-sort/', '' );
						$placeholders = array_fill( 0, count( $rows ), '(%s, %s, %s, %s)' );
						$values       = array();
						foreach ( $rows as $row ) {
							array_push( $values, $row[0], $row[1], 'PressWOW E2E Browser', $now );
						}
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
						$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (url, referrer, user_agent, created_at) VALUES " . implode( ', ', $placeholders ), ...$values ) );
					}

					if ( $needs_flush ) {
						flush_rewrite_rules( true );
					}

					return new WP_REST_Response( array( 'reset' => true, 'category_id' => $seeded_category_id ), 200 );
				},
			)
		);
	}
);
