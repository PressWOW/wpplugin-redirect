<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: scripts/templates/plugin-kernel/Feature_Interface.php.tpl
 * Regenerate with: scripts/sync-plugin-kernel
 */
/**
 * Feature interface.
 *
 * @package PressWOW\Redirect\Contracts
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Contracts;

/**
 * Contract for feature modules.
 *
 * All features in this plugin implement this interface.
 */
interface Feature_Interface {

	/**
	 * Register WordPress hooks for this feature.
	 *
	 * Called on both admin and frontend.
	 *
	 * @return void
	 */
	public function register_hooks(): void;
}
