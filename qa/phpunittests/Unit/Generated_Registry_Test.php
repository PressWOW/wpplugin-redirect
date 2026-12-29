<?php
/**
 * Generated feature registry and manifest contract tests.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads canonical plugin-local metadata fixtures.

use PHPUnit\Framework\TestCase;
use PressWOW\Redirect\Contracts\Feature_Interface;

final class Generated_Registry_Test extends TestCase {

	public function test_feature_registry_matches_all_canonical_manifests_and_loadable_classes(): void {
		$root     = dirname( __DIR__, 3 );
		$registry = require $root . '/generated/feature-registry.php';
		$sources  = glob( $root . '/features/*/feature.json' );
		$sources  = false === $sources ? array() : $sources;
		sort( $sources, SORT_STRING );
		$expected = array();

		foreach ( $sources as $source ) {
			$feature                      = json_decode( (string) file_get_contents( $source ), true, 512, JSON_THROW_ON_ERROR );
			$feature['path']              = 'features/' . basename( dirname( $source ) ) . '/';
			$expected[ $feature['slug'] ] = $feature;

			$class = (string) ( $feature['feature_class'] ?? '' );
			self::assertTrue( class_exists( $class ), $source );
			self::assertTrue( is_subclass_of( $class, Feature_Interface::class ), $source );
		}

		self::assertCount( 7, $registry );
		self::assertSame( $expected, $registry );
	}
}
