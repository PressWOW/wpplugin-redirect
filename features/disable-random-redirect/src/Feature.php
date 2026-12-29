<?php
/**
 * Disable Random Redirect feature.
 *
 * @package PressWOW\Redirect\Features\DisableRandomRedirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\DisableRandomRedirect;

use PressWOW\Redirect\Contracts\Feature_Interface;

/**
 * Disables WordPress 7.2's native `/random/` endpoint via `wp_enable_random_content_redirect`.
 */
class Feature implements Feature_Interface {

	public const SLUG            = 'disable-random-redirect';
	public const FILTER_PRIORITY = 999;

	public static function apply_filter(): void {
		add_filter( 'wp_enable_random_content_redirect', '__return_false', self::FILTER_PRIORITY );
	}

	public static function remove_filter(): void {
		remove_filter( 'wp_enable_random_content_redirect', '__return_false', self::FILTER_PRIORITY );
	}

	public function register_hooks(): void {
		self::apply_filter();
	}
}
