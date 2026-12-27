<?php
/**
 * Unit tests for feature manifests.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Features\Manifests;

use PHPUnit\Framework\TestCase;
use PressWOW\Redirect\Contracts\Feature_Interface;

final class Feature_Manifest_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 5 );
	}

	public function test_all_feature_manifests_define_loadable_feature_classes(): void {
		$manifest_files = glob( $this->plugin_dir . '/features/*/feature.json' );

		self::assertIsArray( $manifest_files );
		self::assertNotEmpty( $manifest_files );

		foreach ( $manifest_files as $manifest_file ) {
			$data = json_decode( (string) file_get_contents( $manifest_file ), true );

			self::assertIsArray( $data, $manifest_file );
			self::assertNotEmpty( $data['slug'] ?? '', $manifest_file );
			self::assertNotEmpty( $data['feature_class'] ?? '', $manifest_file );
			self::assertTrue( class_exists( (string) $data['feature_class'] ), $manifest_file );
			self::assertTrue( is_subclass_of( (string) $data['feature_class'], Feature_Interface::class ), $manifest_file );
		}
	}
}
