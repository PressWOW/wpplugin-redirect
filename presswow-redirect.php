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

\PressWOW\Redirect\Generated\Plugin_Kernel::register_hooks();

function pwredir_activate(): void {
	$active_features = get_option( 'pwredir_active_features', array() );

	if ( is_array( $active_features ) ) {
		if ( in_array( \PressWOW\Redirect\Features\DisableRandomRedirect\Feature::SLUG, $active_features, true ) ) {
			\PressWOW\Redirect\Features\DisableRandomRedirect\Feature::apply_filter();
		}

		if ( \PressWOW\Redirect\Services\Redirect_Runtime::has_redirect_slug( $active_features ) ) {
			$htaccess = \PressWOW\Redirect\Plugin::instance()->get_service( 'htaccess_manager' );
			if ( $htaccess instanceof \PressWOW\Redirect\Services\Htaccess_Manager ) {
				$htaccess->sync();
			} else {
				( new \PressWOW\Redirect\Services\Htaccess_Manager( new \PressWOW\Redirect\Services\Redirect_Query() ) )->sync();
			}
		}
	}

	flush_rewrite_rules();
}

function pwredir_deactivate(): void {
	wp_clear_scheduled_hook( 'pwredir_404_cleanup' );
	\PressWOW\Redirect\Services\Htaccess_Manager::clear_rules();
	\PressWOW\Redirect\Features\DisableRandomRedirect\Feature::remove_filter();
	flush_rewrite_rules();
}

\PressWOW\Redirect\Generated\Plugin_Kernel::register_lifecycle_hooks( 'pwredir_activate', 'pwredir_deactivate', false, false, true, true );
