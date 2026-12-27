<?php
/**
 * Control-flow exception used to trap wp_safe_redirect() in tests.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests\Support;

use RuntimeException;

/**
 * Thrown from a wp_redirect filter so a redirect can be asserted without exit.
 */
final class Redirect_Trapped_Exception extends RuntimeException {}
