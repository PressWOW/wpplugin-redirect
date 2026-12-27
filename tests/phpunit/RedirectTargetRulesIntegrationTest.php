<?php
/**
 * Existing Apache rules are upgraded when canonical destinations become available.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Features\ManualRedirects\Feature;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class RedirectTargetRulesIntegrationTest extends Redirect_Test_Case {

	public function tear_down(): void {
		delete_option( 'pwredir_target_rules_version' );
		parent::tear_down();
	}

	public function test_existing_rules_are_upgraded_once_and_after_an_address_change(): void {
		remove_filter( 'option_home', '_config_wp_home' );
		remove_filter( 'option_siteurl', '_config_wp_siteurl' );
		$writer = $this->createMock( Htaccess_Manager::class );
		$writer->expects( self::exactly( 2 ) )->method( 'sync' )->willReturn( true );
		$feature = $this->feature_with_writer( $writer );

		$feature->upgrade_target_rules();
		self::assertIsString( get_option( 'pwredir_target_rules_version' ) );
		self::assertArrayNotHasKey( 'pwredir_target_rules_version', wp_load_alloptions() );
		$feature->upgrade_target_rules();

		// Simulate an address changed while the feature's hooks were inactive.
		update_option( 'home', 'https://www.example.com' );
		$feature->upgrade_target_rules();
		$feature->upgrade_target_rules();
	}

	public function test_failed_upgrade_is_retried_without_marking_completion(): void {
		$writer = $this->createMock( Htaccess_Manager::class );
		$writer->expects( self::exactly( 2 ) )->method( 'sync' )->willReturnOnConsecutiveCalls( false, true );
		$feature = $this->feature_with_writer( $writer );

		$feature->upgrade_target_rules();
		self::assertFalse( get_option( 'pwredir_target_rules_version' ) );
		$feature->upgrade_target_rules();
		self::assertIsString( get_option( 'pwredir_target_rules_version' ) );
	}

	private function feature_with_writer( Htaccess_Manager $writer ): Feature {
		$feature  = new Feature();
		$property = new \ReflectionProperty( Feature::class, 'htaccess_manager' );
		$property->setValue( $feature, $writer );
		return $feature;
	}
}
