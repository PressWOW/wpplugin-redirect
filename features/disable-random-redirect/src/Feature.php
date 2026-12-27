<?php
/**
 * Disable Random Redirect feature.
 *
 * Disables WordPress 7.2's native `/random/` endpoint via `wp_enable_random_content_redirect`.
 *
 * @package PressWOW\Redirect\Features\DisableRandomRedirect
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Features\DisableRandomRedirect;

use PressWOW\Redirect\Contracts\Feature_Interface;

/**
 * Disable Random Redirect feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Feature slug.
	 */
	public const SLUG = 'disable-random-redirect';

	/**
	 * Hook priority used on `wp_enable_random_content_redirect`.
	 */
	public const FILTER_PRIORITY = 999;

	/**
	 * Attach the filter that disables WordPress random content redirects.
	 *
	 * @return void
	 */
	public static function apply_filter(): void {
		add_filter( 'wp_enable_random_content_redirect', '__return_false', self::FILTER_PRIORITY );
	}

	/**
	 * Detach the filter that disables WordPress random content redirects.
	 *
	 * @return void
	 */
	public static function remove_filter(): void {
		remove_filter( 'wp_enable_random_content_redirect', '__return_false', self::FILTER_PRIORITY );
	}

	/**
	 * Register WordPress hooks while this feature is active.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		self::apply_filter();
	}
}
