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
		$conflict_monitor = new Conflict_Monitor( $redirect_query, $htaccess_manager, $redirect_pattern, $feature_manager );
		$feature_loader   = new Feature_Loader( $feature_manager );
		$abilities        = new Abilities_Registrar( $feature_manager, $redirect_query, $redirect_pattern, $conflict_monitor );

		$this->services = array(
			'feature_manager'  => $feature_manager,
			'redirect_pattern' => $redirect_pattern,
			'redirect_query'   => $redirect_query,
			'htaccess_manager' => $htaccess_manager,
			'conflict_monitor' => $conflict_monitor,
			'feature_loader'   => $feature_loader,
			'abilities'        => $abilities,
		);

		Redirect_Query::register_cache_invalidation_hooks();
		add_action( 'init', array( $redirect_query, 'register_review_status' ) );
		$conflict_monitor->register_hooks();
		$feature_loader->register_hooks();
		$abilities->register_hooks();

		add_action( 'update_option_pwredir_active_features', array( $this, 'maybe_flush_rewrites_on_random_redirect_toggle' ), 10, 2 );
		add_action( 'add_option_pwredir_active_features', array( $this, 'maybe_flush_rewrites_on_random_redirect_add' ), 10, 2 );
		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );

		if ( is_admin() ) {
			$feature_list_page                   = new Feature_List_Page( $feature_manager );
			$this->services['feature_list_page'] = $feature_list_page;
			$feature_list_page->register_hooks();
		}
	}

	public function maybe_flush_rewrites_on_random_redirect_add( mixed $option, mixed $value ): void {
		unset( $option );
		$this->maybe_flush_rewrites_on_random_redirect_toggle( array(), $value );
	}

	/**
	 * Keep `/random/` rewrite rules and `.htaccess` synced when active features change.
	 */
	public function maybe_flush_rewrites_on_random_redirect_toggle( mixed $old_value, mixed $new_value ): void {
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

		// Sync `.htaccess` when `manual-redirects` is enabled to catch any address changes made while off.
		if ( ! in_array( 'manual-redirects', $old, true ) && in_array( 'manual-redirects', $new, true ) ) {
			$htaccess = $this->services['htaccess_manager'] ?? null;
			if ( $htaccess instanceof Htaccess_Manager ) {
				$htaccess->sync();
			}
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
