<?php
/**
 * Plugin Name: PressWOW Redirect
 * Plugin URI: https://presswow.com/redirect
 * Update URI: https://console.presswow.com/plugins/presswow-redirect
 * Description: Redirect manager with .htaccess integration, auto-redirects on slug changes, and 404 logging.
 * Version: 4.2.0
 * Requires at least: 7.2
 * Requires PHP: 8.5
 * Author: PressWOW
 * Author URI: https://presswow.com
 * License: MIT
 * Copyright: Copyright (c) 2026 Stefanie Hetjens
 * Text Domain: presswow-redirect
 * Domain Path: /languages
 *
 * @package PressWOW\Redirect
 */

declare( strict_types=1 );

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'PWREDIR_VERSION', '4.2.0' );
define( 'PWREDIR_FILE', __FILE__ );
define( 'PWREDIR_PATH', plugin_dir_path( __FILE__ ) );
define( 'PWREDIR_URL', plugin_dir_url( __FILE__ ) );
define( 'PWREDIR_BASENAME', plugin_basename( __FILE__ ) );

require_once PWREDIR_PATH . 'src/Generated/Plugin_Kernel.php';

/**
 * Check plugin requirements.
 *
 * @return bool True if requirements are met.
 */
function pwredir_check_requirements(): bool {
	return \PressWOW\Redirect\Generated\Plugin_Kernel::check_requirements();
}

/**
 * Load Composer autoloader.
 *
 * @return bool True if autoloader loaded successfully.
 */
function pwredir_load_autoloader(): bool {
	return \PressWOW\Redirect\Generated\Plugin_Kernel::load_autoloader();
}

/**
 * Initialize the plugin.
 *
 * @return void
 */
function pwredir_init(): void {
	\PressWOW\Redirect\Generated\Plugin_Kernel::boot();
}
add_action( 'plugins_loaded', 'pwredir_init' );

/**
 * Initialize the native PressWOW Console update client.
 *
 * The client reads PW_CONSOLE_USER and PW_CONSOLE_LICENSE from wp-config.php
 * only when it makes an authenticated Console request.
 *
 * @return void
 */
function pwredir_init_update_checker(): void {
	\PressWOW\Redirect\Generated\Plugin_Kernel::init_update_checker();
}
add_action( 'init', 'pwredir_init_update_checker' );

/**
 * Plugin activation hook.
 *
 * @return void
 */
function pwredir_activate(): void {
	$active_features = get_option( 'pwredir_active_features', array() );

	if ( is_array( $active_features ) && in_array( 'disable-random-redirect', $active_features, true ) ) {
		if ( class_exists( \PressWOW\Redirect\Features\DisableRandomRedirect\Feature::class ) ) {
			\PressWOW\Redirect\Features\DisableRandomRedirect\Feature::apply_filter();
		} else {
			add_filter( 'wp_enable_random_content_redirect', '__return_false', 999 );
		}
	}

	flush_rewrite_rules();
}

/**
 * Plugin deactivation hook.
 *
 * @return void
 */
function pwredir_deactivate(): void {
	// Clear scheduled cron events.
	wp_clear_scheduled_hook( 'pwredir_404_cleanup' );

	// Clear .htaccess redirect rules.
	if ( class_exists( \PressWOW\Redirect\Services\Htaccess_Manager::class ) ) {
		\PressWOW\Redirect\Services\Htaccess_Manager::clear_rules();
	}

	if ( class_exists( \PressWOW\Redirect\Features\DisableRandomRedirect\Feature::class ) ) {
		\PressWOW\Redirect\Features\DisableRandomRedirect\Feature::remove_filter();
	} else {
		remove_filter( 'wp_enable_random_content_redirect', '__return_false', 999 );
	}

	flush_rewrite_rules();
}

\PressWOW\Redirect\Generated\Plugin_Kernel::register_lifecycle_hooks( 'pwredir_activate', 'pwredir_deactivate' );
