<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: scripts/templates/plugin-kernel/Feature_Manager.standard.php.tpl
 * Regenerate with: scripts/sync-plugin-kernel
 */
/**
 * Feature manager.
 *
 * Loads generated feature metadata and manages activation state.
 *
 * @package PressWOW\Redirect\Admin
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Admin;

/**
 * Manages feature discovery, activation, and deactivation.
 */
class Feature_Manager {

	/**
	 * WordPress option key for active features.
	 */
	private const OPTION_KEY = 'pwredir_active_features';

	private const AUTOLOAD_VERSION = 2;

	/**
	 * Discovered features keyed by slug.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $features = array();

	/**
	 * Active feature slugs.
	 *
	 * @var array<string>
	 */
	private array $active_features = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$active_features = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $active_features ) ) {
			$active_features = array();
		}

		$this->active_features = array_values( array_filter( $active_features, 'is_string' ) );
		$this->discover_features();
	}

	/**
	 * Load the committed feature registry.
	 *
	 * @return void
	 */
	private function discover_features(): void {
		$registry_file = PWREDIR_PATH . 'generated/feature-registry.php';
		if ( ! is_file( $registry_file ) ) {
			_doing_it_wrong( __METHOD__, 'The generated feature registry is missing. Run scripts/generate-metadata-registries from the engineering workspace.', esc_html( PWREDIR_VERSION ) );
			return;
		}

		$features = require $registry_file;
		if ( ! is_array( $features ) ) {
			_doing_it_wrong( __METHOD__, 'The generated feature registry is invalid. Run scripts/generate-metadata-registries from the engineering workspace.', esc_html( PWREDIR_VERSION ) );
			return;
		}

		foreach ( $features as $slug => $data ) {
			if (
				! is_string( $slug )
				|| ! is_array( $data )
				|| ( $data['slug'] ?? null ) !== $slug
				|| ! is_string( $data['feature_class'] ?? null )
				|| '' === trim( $data['feature_class'] )
				|| ! is_string( $data['path'] ?? null )
				|| str_starts_with( $data['path'], '/' )
				|| in_array( '..', explode( '/', $data['path'] ), true )
			) {
				_doing_it_wrong( __METHOD__, 'The generated feature registry contains invalid metadata.', esc_html( PWREDIR_VERSION ) );
				$this->features = array();
				return;
			}

			$data['path']            = PWREDIR_PATH . $data['path'];
			$this->features[ $slug ] = $data;
		}
	}

	/**
	 * Get all discovered features.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_all_features(): array {
		return $this->features;
	}

	/**
	 * Get active feature slugs (only those with valid manifests).
	 *
	 * @return array<string>
	 */
	public function get_active_slugs(): array {
		return array_values(
			array_filter(
				$this->active_features,
				fn( string $slug ): bool => isset( $this->features[ $slug ] )
			)
		);
	}

	/**
	 * Check if a feature is active.
	 *
	 * @param string $slug Feature slug.
	 * @return bool
	 */
	public function is_active( string $slug ): bool {
		return in_array( $slug, $this->active_features, true )
		&& isset( $this->features[ $slug ] );
	}

	/**
	 * Activate a feature.
	 *
	 * @param string $slug Feature slug.
	 * @return bool True if activated successfully.
	 */
	public function activate( string $slug ): bool {
		if ( ! isset( $this->features[ $slug ] ) ) {
			return false;
		}

		if ( $this->is_active( $slug ) ) {
			return true;
		}

		$this->active_features[] = $slug;
		$this->save_active_features();

		return true;
	}

	/**
	 * Deactivate a feature.
	 *
	 * @param string $slug Feature slug.
	 * @return bool True if deactivated successfully.
	 */
	public function deactivate( string $slug ): bool {
		if ( ! isset( $this->features[ $slug ] ) ) {
			return false;
		}

		$this->active_features = array_values( array_diff( $this->active_features, array( $slug ) ) );
		$this->save_active_features();
		return true;
	}

	/**
	 * Persist deduplicated active slugs while pruning retired features when the registry is loaded.
	 */
	private function save_active_features(): void {
		$filtered = array_filter( $this->active_features, 'is_string' );
		if ( array() !== $this->features ) {
			$filtered = array_filter(
				$filtered,
				fn( string $active_slug ): bool => isset( $this->features[ $active_slug ] )
			);
		}
		$this->active_features = array_values( array_unique( $filtered ) );
		update_option( self::OPTION_KEY, $this->active_features, true );
	}

	/**
	 * Rewrite known historical slugs while pruning retired slugs when registry metadata is available.
	 *
	 * @param array<string, string> $renames Old slug to current slug.
	 */
	public static function migrate_active_slugs( array $renames ): void {
		$active = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $active ) ) {
			return;
		}

		$registry_file  = PWREDIR_PATH . 'generated/feature-registry.php';
		$known_features = is_file( $registry_file ) ? require $registry_file : array();
		$has_registry   = is_array( $known_features ) && array() !== $known_features;

		$normalized = array();
		foreach ( $active as $slug ) {
			if ( ! is_string( $slug ) ) {
				continue;
			}
			$mapped = $renames[ $slug ] ?? $slug;
			if ( $has_registry && ! isset( $known_features[ $mapped ] ) ) {
				continue;
			}
			$normalized[] = $mapped;
		}
		$normalized = array_values( array_unique( $normalized ) );

		if ( $normalized !== $active ) {
			update_option( self::OPTION_KEY, $normalized, true );
		}
	}

	public function migrate_autoload_policy(): void {
		$version_option = self::OPTION_KEY . '_autoload_version';
		if ( self::AUTOLOAD_VERSION <= (int) get_option( $version_option, 0 ) ) {
			return;
		}
		wp_set_option_autoload( self::OPTION_KEY, true );
		$updated = update_option( $version_option, self::AUTOLOAD_VERSION, true );
		if ( ! $updated ) {
			wp_set_option_autoload( $version_option, true );
		}
	}

	/**
	 * Get a single feature's data.
	 *
	 * @param string $slug Feature slug.
	 * @return array<string, mixed>|null
	 */
	public function get_feature_metadata( string $slug ): ?array {
		return $this->features[ $slug ] ?? null;
	}

	/**
	 * Compatibility alias for existing callers.
	 *
	 * @param string $slug Feature slug.
	 * @return array<string, mixed>|null
	 */
	public function get_feature( string $slug ): ?array {
		return $this->get_feature_metadata( $slug );
	}
}
