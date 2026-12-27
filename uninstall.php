<?php
/**
 * Plugin uninstall handler.
 *
 * Cleans up all plugin data when deleted through the WordPress admin.
 *
 * @package PressWOW\Redirect
 */

declare( strict_types=1 );

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'pwredir_uninstall_site' ) ) {
	/**
	 * Delete all plugin database data, options, transients, and scheduled hooks for the current site.
	 *
	 * @return void
	 */
	function pwredir_uninstall_site(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'pwredir_404_log';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

		// Delete all redirect CPT posts across all post statuses (including trash, draft, auto-draft) and their meta in bounded batches.
		do {
			$redirect_post_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID ASC LIMIT %d",
					'pwredir_redirect',
					100
				)
			);

			$batch_count      = is_array( $redirect_post_ids ) ? count( $redirect_post_ids ) : 0;
			$deleted_in_batch = 0;

			if ( is_array( $redirect_post_ids ) ) {
				foreach ( $redirect_post_ids as $redirect_post_id ) {
					$deleted = wp_delete_post( (int) $redirect_post_id, true );
					if ( null !== $deleted && false !== $deleted ) {
						++$deleted_in_batch;
					}
				}
			}
		} while ( 100 === $batch_count && $deleted_in_batch > 0 );

		// Register the taxonomy minimally so terms can be enumerated and deleted cleanly during uninstall.
		if ( ! taxonomy_exists( 'pwredir_category' ) ) {
			register_taxonomy( 'pwredir_category', 'pwredir_redirect' );
		}

		$term_ids = get_terms(
			array(
				'taxonomy'   => 'pwredir_category',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		if ( is_array( $term_ids ) ) {
			foreach ( $term_ids as $term_id ) {
				if ( is_numeric( $term_id ) ) {
					wp_delete_term( (int) $term_id, 'pwredir_category' );
				}
			}
		}

		// Delete options and transients.
		delete_option( 'pwredir_active_features' );
		delete_option( 'pwredir_active_features_autoload_version' );
		delete_option( 'pwredir_feature_settings_migrated_version' );
		delete_option( 'pwredir_404_log_db_version' );
		delete_option( 'pwredir_target_rules_version' );
		delete_transient( 'pwredir_redirect_index' );

		$feature_settings_options = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'pwredir_feature_' ) . '%\_settings'
			)
		);

		if ( is_array( $feature_settings_options ) ) {
			foreach ( $feature_settings_options as $option_name ) {
				if ( is_string( $option_name ) ) {
					delete_option( $option_name );
				}
			}
		}

		$transient_options = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_pwredir_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_pwredir_' ) . '%'
			)
		);

		if ( is_array( $transient_options ) ) {
			foreach ( $transient_options as $option_name ) {
				if ( is_string( $option_name ) ) {
					delete_option( $option_name );
				}
			}
		}

		// Clear scheduled cron events.
		wp_clear_scheduled_hook( 'pwredir_404_cleanup' );

		flush_rewrite_rules();
	}
}

if ( is_multisite() ) {
	$pwredir_offset = 0;

	do {
		$pwredir_site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $pwredir_offset,
			)
		);

		if ( ! is_array( $pwredir_site_ids ) || array() === $pwredir_site_ids ) {
			break;
		}

		foreach ( $pwredir_site_ids as $pwredir_site_id ) {
			if ( ! is_numeric( $pwredir_site_id ) ) {
				continue;
			}
			switch_to_blog( (int) $pwredir_site_id );
			try {
				pwredir_uninstall_site();
			} finally {
				restore_current_blog();
			}
		}

		$pwredir_site_count = count( $pwredir_site_ids );
		$pwredir_offset    += $pwredir_site_count;
	} while ( 100 === $pwredir_site_count );
} else {
	pwredir_uninstall_site();
}

// Clear managed .htaccess redirect markers when present.
if ( ! function_exists( 'get_home_path' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}
if ( ! function_exists( 'insert_with_markers' ) ) {
	require_once ABSPATH . 'wp-admin/includes/misc.php';
}
$pwredir_htaccess_path = get_home_path() . '.htaccess';
if ( file_exists( $pwredir_htaccess_path ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Inspecting local .htaccess before modifying markers.
	$pwredir_htaccess_contents = file_get_contents( $pwredir_htaccess_path );
	if ( is_string( $pwredir_htaccess_contents ) && str_contains( $pwredir_htaccess_contents, '# BEGIN PressWOW Redirects' ) ) {
		insert_with_markers( $pwredir_htaccess_path, 'PressWOW Redirects', array() );
	}
}
