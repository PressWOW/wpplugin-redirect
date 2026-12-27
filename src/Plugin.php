<?php
/**
 * Main plugin orchestrator.
 *
 * @package PressWOW\Redirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect;

use PressWOW\Redirect\Abilities\Abilities_Registrar;
use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Admin\Feature_List_Page;
use PressWOW\Redirect\Features\DisableRandomRedirect\Feature as Disable_Random_Redirect_Feature;
use PressWOW\Redirect\Features\Feature_Loader;
use PressWOW\Redirect\REST\Post_Search_Controller;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Services\Redirect_Pattern;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Conflict_Monitor;

/**
 * Plugin singleton class.
 */
final class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether plugin initialization has already run.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Services container.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor for singleton.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->init_shared_services();
		$this->register_shared_hooks();
		$this->register_deferred_audiences();

		if ( is_admin() ) {
			$this->init_admin_services();
			$this->register_admin_hooks();
		}
	}

	/**
	 * Initialize services.
	 *
	 * @return void
	 */
	private function init_shared_services(): void {
		$feature_manager  = new Feature_Manager();
		$redirect_pattern = new Redirect_Pattern();
		$redirect_query   = new Redirect_Query( $redirect_pattern );
		$htaccess_manager = new Htaccess_Manager( $redirect_query, $redirect_pattern );

		$this->services['feature_manager']  = $feature_manager;
		$this->services['redirect_query']   = $redirect_query;
		$this->services['conflict_monitor'] = new Conflict_Monitor( $redirect_query, $htaccess_manager, $redirect_pattern, $feature_manager );

		// Feature loading.
		$this->services['feature_loader'] = new Feature_Loader( $feature_manager );
		$this->services['abilities']      = new Abilities_Registrar(
			$feature_manager,
			$redirect_query,
			$redirect_pattern,
			$this->services['conflict_monitor']
		);
	}

	/** Compose administrator-only services. */
	private function init_admin_services(): void {
		$this->services['feature_list_page'] = new Feature_List_Page( $this->services['feature_manager'] );
	}

	/** Compose the REST-only post search controller. */
	private function init_rest_services(): void {
		$this->services['post_search_controller'] ??= new Post_Search_Controller();
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	private function register_shared_hooks(): void {
		Redirect_Query::register_cache_invalidation_hooks();

		// Register the review post status (must run on init).
		add_action( 'init', array( $this->services['redirect_query'], 'register_review_status' ) );

		// Conflict monitor: flag redirects when a post is published at the same URL.
		$this->services['conflict_monitor']->register_hooks();

		// Feature loader runs on both admin and frontend.
		$this->services['feature_loader']->register_hooks();
		$this->services['abilities']->register_hooks();

		add_action( 'update_option_pwredir_active_features', array( $this, 'maybe_flush_rewrites_on_random_redirect_toggle' ), 10, 2 );
		add_action( 'add_option_pwredir_active_features', array( $this, 'maybe_flush_rewrites_on_random_redirect_add' ), 10, 2 );
	}

	/**
	 * Flush rewrite rules when the disable-random-redirect feature is added via initial option creation.
	 *
	 * @param mixed $option Option name.
	 * @param mixed $value  Option value.
	 * @return void
	 */
	public function maybe_flush_rewrites_on_random_redirect_add( mixed $option, mixed $value ): void {
		unset( $option );
		$this->maybe_flush_rewrites_on_random_redirect_toggle( array(), $value );
	}

	/**
	 * Keep WordPress `/random/` rewrite rules synced when `disable-random-redirect` toggles.
	 *
	 * @param mixed $old_value Previous active feature list.
	 * @param mixed $new_value Updated active feature list.
	 * @return void
	 */
	public function maybe_flush_rewrites_on_random_redirect_toggle( mixed $old_value, mixed $new_value ): void {
		$was_disabled = is_array( $old_value ) && in_array( Disable_Random_Redirect_Feature::SLUG, $old_value, true );
		$is_disabled  = is_array( $new_value ) && in_array( Disable_Random_Redirect_Feature::SLUG, $new_value, true );

		if ( $was_disabled === $is_disabled ) {
			return;
		}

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

	/** Register administrator-only hooks. */
	private function register_admin_hooks(): void {
		$this->services['feature_list_page']->register_hooks();
	}

	/** Register lazy REST composition. */
	private function register_deferred_audiences(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );
	}

	/** Compose REST services before their route callbacks run. */
	public function register_rest_hooks(): void {
		$this->init_rest_services();
		$controller = $this->services['post_search_controller'] ?? null;
		if ( $controller instanceof Post_Search_Controller && false === has_action( 'rest_api_init', array( $controller, 'register_routes' ) ) ) {
			$controller->register_hooks();
		}
	}

	/**
	 * Get a service from the container.
	 *
	 * @param string $name Service name.
	 * @return object|null
	 */
	public function get_service( string $name ): ?object {
		return $this->services[ $name ] ?? null;
	}
}
