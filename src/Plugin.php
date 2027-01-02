<?php
/**
 * Main plugin orchestrator.
 *
 * @package PressWOW\Redirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect;

use PressWOW\Redirect\Abilities\Abilities_Registrar;
use PressWOW\Redirect\Admin\Feature_List_Page;
use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Features\DisableRandomRedirect\Feature as Disable_Random_Redirect_Feature;
use PressWOW\Redirect\Features\Feature_Loader;
use PressWOW\Redirect\REST\Post_Search_Controller;
use PressWOW\Redirect\Services\Conflict_Monitor;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Redirect_Pattern;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Services\Redirect_Runtime;

/**
 * Plugin singleton class.
 */
final class Plugin {

	private static ?Plugin $instance = null;
	private bool $initialized        = false;

	/** @var array<string, object> */
	private array $services = array();

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {}

	private function __clone() {}

	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$feature_manager  = new Feature_Manager();
		$redirect_pattern = new Redirect_Pattern();
		$redirect_query   = new Redirect_Query( $redirect_pattern );
		$htaccess_manager = new Htaccess_Manager( $redirect_query, $redirect_pattern );
		$redirect_runtime = new Redirect_Runtime( $redirect_query, $htaccess_manager, $redirect_pattern, $feature_manager );
		$conflict_monitor = new Conflict_Monitor( $redirect_query, $htaccess_manager, $redirect_pattern, $feature_manager );
		$feature_loader   = new Feature_Loader( $feature_manager );
		$abilities        = new Abilities_Registrar( $feature_manager, $redirect_query, $redirect_pattern, $conflict_monitor );

		$this->services = array(
			'feature_manager'  => $feature_manager,
			'redirect_pattern' => $redirect_pattern,
			'redirect_query'   => $redirect_query,
			'htaccess_manager' => $htaccess_manager,
			'redirect_runtime' => $redirect_runtime,
			'conflict_monitor' => $conflict_monitor,
			'feature_loader'   => $feature_loader,
			'abilities'        => $abilities,
		);

		Redirect_Query::register_cache_invalidation_hooks();
		add_action( 'init', array( $redirect_query, 'register_review_status' ) );
		$redirect_runtime->register_hooks();
		$conflict_monitor->register_hooks();
		$feature_loader->register_hooks();
		$abilities->register_hooks();

		add_action( 'update_option_pwredir_active_features', array( $this, 'handle_active_features_change' ), 10, 2 );
		add_action( 'add_option_pwredir_active_features', array( $this, 'handle_active_features_add' ), 10, 2 );
		add_action( 'pwredir_feature_deactivated', array( $this, 'handle_feature_deactivated' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );

		if ( is_admin() ) {
			$feature_list_page                   = new Feature_List_Page( $feature_manager );
			$this->services['feature_list_page'] = $feature_list_page;
			$feature_list_page->register_hooks();
		}
	}

	public function handle_active_features_add( mixed $option, mixed $value ): void {
		unset( $option );
		$this->handle_active_features_change( array(), $value );
	}

	/**
	 * Keep `/random/` rewrite rules and `.htaccess` synced when active features change.
	 */
	public function handle_active_features_change( mixed $old_value, mixed $new_value ): void {
		$old = is_array( $old_value ) ? $old_value : array();
		$new = is_array( $new_value ) ? $new_value : array();

		$was_disabled = in_array( Disable_Random_Redirect_Feature::SLUG, $old, true );
		$is_disabled  = in_array( Disable_Random_Redirect_Feature::SLUG, $new, true );

		if ( $was_disabled !== $is_disabled ) {
			if ( $is_disabled ) {
				Disable_Random_Redirect_Feature::apply_filter();
			} else {
				Disable_Random_Redirect_Feature::remove_filter();
			}

			if ( did_action( 'init' ) ) {
				flush_rewrite_rules( false );
			} else {
				delete_option( 'rewrite_rules' );
			}
		}

		$runtime = $this->services['redirect_runtime'] ?? null;
		if ( $runtime instanceof Redirect_Runtime ) {
			$runtime->sync_htaccess_on_feature_toggle( $old, $new );
		}
	}

	public function handle_feature_deactivated( mixed $slug ): void {
		if ( '404-log' === $slug ) {
			wp_clear_scheduled_hook( 'pwredir_404_cleanup' );
		}
	}

	public function register_rest_hooks(): void {
		$controller = $this->services['post_search_controller'] ??= new Post_Search_Controller();
		if ( $controller instanceof Post_Search_Controller && false === has_action( 'rest_api_init', array( $controller, 'register_routes' ) ) ) {
			$controller->register_hooks();
		}
	}

	public function get_service( string $name ): ?object {
		return $this->services[ $name ] ?? null;
	}
}
