<?php
/**
 * Integration tests for Stage 1 feature-pack management, migration, and settings bounds.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Feature_List_Page;
use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Admin\Feature_Settings;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class FeaturePackIntegrationTest extends Redirect_Test_Case {

	public function test_maybe_migrate_settings_runs_once_and_marks_autoloaded_version(): void {
		delete_option( 'pwredir_feature_settings_migrated_version' );
		delete_option( 'pwredir_feature_404_log_settings' );
		update_option( 'options_pwredir_404_log_retention_days', '14', false );

		try {
			$page = new Feature_List_Page( new Feature_Manager() );
			$page->maybe_migrate_settings();

			self::assertSame( 1, (int) get_option( 'pwredir_feature_settings_migrated_version' ) );
			self::assertArrayHasKey( 'pwredir_feature_settings_migrated_version', wp_load_alloptions() );
			self::assertSame(
				array( 'pwredir_404_log_retention_days' => 14 ),
				get_option( 'pwredir_feature_404_log_settings' )
			);

			// Delete native settings while keeping migration stamp: second call must remain a no-op.
			delete_option( 'pwredir_feature_404_log_settings' );
			$page->maybe_migrate_settings();
			self::assertFalse( get_option( 'pwredir_feature_404_log_settings' ) );
		} finally {
			delete_option( 'options_pwredir_404_log_retention_days' );
		}
	}

	public function test_maybe_migrate_all_skips_features_without_settings_json(): void {
		$manager  = new Feature_Manager();
		$settings = new Feature_Settings();

		foreach ( array_keys( $manager->get_all_features() ) as $slug ) {
			delete_option( $settings->get_option_name( $slug ) );
		}

		$settings->maybe_migrate_all( $manager->get_all_features() );

		self::assertIsArray( get_option( $settings->get_option_name( '404-log' ) ) );
		self::assertIsArray( get_option( $settings->get_option_name( 'auto-redirects' ) ) );
		self::assertFalse( get_option( $settings->get_option_name( 'manual-redirects' ) ) );
		self::assertFalse( get_option( $settings->get_option_name( 'redirect-domain' ) ) );
		self::assertFalse( get_option( $settings->get_option_name( 'attachment-redirect' ) ) );
		self::assertFalse( get_option( $settings->get_option_name( 'trailing-segment-redirect' ) ) );
		self::assertFalse( get_option( $settings->get_option_name( 'disable-random-redirect' ) ) );
	}

	public function test_save_clamps_negative_numbers_correctly_instead_of_absint(): void {
		$manager  = new Feature_Manager();
		$settings = new Feature_Settings();

		$log_feature = $manager->get_feature( '404-log' );
		self::assertIsArray( $log_feature );

		// min: 0 must clamp negative input -5 to 0, not absint(5).
		$settings->save( '404-log', $log_feature, array( 'pwredir_404_log_retention_days' => '-5' ) );
		self::assertSame(
			array( 'pwredir_404_log_retention_days' => 0 ),
			get_option( 'pwredir_feature_404_log_settings' )
		);

		$temp_dir = sys_get_temp_dir() . '/pwredir-neg-schema-' . bin2hex( random_bytes( 6 ) );
		self::assertTrue( mkdir( $temp_dir, 0775, true ) );
		$option_name = $settings->get_option_name( 'temp-neg' );

		try {
			file_put_contents(
				$temp_dir . '/settings.json',
				wp_json_encode(
					array(
						'fields' => array(
							array(
								'name'    => 'signed_offset',
								'type'    => 'number',
								'default' => 0,
								'min'     => -10,
								'max'     => 10,
							),
							array(
								'name'    => 'unbounded_min',
								'type'    => 'number',
								'default' => 5,
							),
						),
					)
				)
			);

			$temp_feature = array( 'path' => $temp_dir );
			$settings->save(
				'temp-neg',
				$temp_feature,
				array(
					'signed_offset' => '-5',
					'unbounded_min' => '-5',
				)
			);
			self::assertSame(
				array(
					'signed_offset' => -5,
					'unbounded_min' => 0,
				),
				get_option( $option_name )
			);

			$settings->save(
				'temp-neg',
				$temp_feature,
				array(
					'signed_offset' => '-25',
					'unbounded_min' => '12',
				)
			);
			self::assertSame(
				array(
					'signed_offset' => -10,
					'unbounded_min' => 12,
				),
				get_option( $option_name )
			);
		} finally {
			delete_option( $option_name );
			if ( file_exists( $temp_dir . '/settings.json' ) ) {
				unlink( $temp_dir . '/settings.json' );
			}
			rmdir( $temp_dir );
		}
	}

	public function test_handle_actions_checks_capability_before_nonce_and_guards_superglobals(): void {
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin_id      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$original_get  = $_GET;
		$original_post = $_POST;

		try {
			update_option( 'pwredir_active_features', array( '404-log' ), true );
			$manager = new Feature_Manager();
			$page    = new Feature_List_Page( $manager );

			// Subscriber with invalid nonce must return cleanly without wp_nonce_ays() dying.
			wp_set_current_user( $subscriber_id );
			$_GET = array(
				'pwredir_action'  => 'deactivate',
				'pwredir_feature' => '404-log',
				'_wpnonce'        => 'bad-nonce',
			);
			$page->handle_actions();
			self::assertTrue( $manager->is_active( '404-log' ) );

			$_GET  = array();
			$_POST = array(
				'pwredir_save_settings' => '1',
				'pwredir_feature'       => '404-log',
				'_wpnonce'              => 'bad-nonce',
				'settings'              => array( 'pwredir_404_log_retention_days' => '7' ),
			);
			$page->handle_actions();
			self::assertFalse( get_option( 'pwredir_feature_404_log_settings' ) );

			// Non-string superglobal arrays for admin users must also return cleanly without error.
			wp_set_current_user( $admin_id );
			$_POST = array();
			$_GET  = array(
				'pwredir_action'  => array( 'deactivate' ),
				'pwredir_feature' => array( '404-log' ),
				'_wpnonce'        => array( 'bad' ),
			);
			$page->handle_actions();

			$_GET  = array();
			$_POST = array(
				'pwredir_save_settings' => '1',
				'pwredir_feature'       => array( '404-log' ),
			);
			$page->handle_actions();
			self::assertTrue( $manager->is_active( '404-log' ) );
		} finally {
			$_GET  = $original_get;
			$_POST = $original_post;
			wp_set_current_user( 0 );
		}
	}
}
