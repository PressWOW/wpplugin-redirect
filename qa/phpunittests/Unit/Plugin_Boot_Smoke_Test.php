<?php
/**
 * Plugin boot and direct-access smoke tests for PressWOW Redirect.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Boot_Smoke_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_entry_file_defines_constants_and_wires_kernel_and_lifecycle_hooks(): void {
		$entry = var_export( $this->plugin_dir . '/presswow-redirect.php', true );
		$code  = <<<PHP
declare( strict_types=1 );
define( 'ABSPATH', __DIR__ . '/' );
\$GLOBALS['actions']    = array();
\$GLOBALS['lifecycles'] = array();
function plugin_dir_path( string \$f ): string { return dirname( \$f ) . '/'; }
function plugin_dir_url( string \$f ): string { return 'https://example.test/'; }
function plugin_basename( string \$f ): string { return 'presswow-redirect/' . basename( \$f ); }
function add_action( string \$h, callable \$cb ): void { \$GLOBALS['actions'][ \$h ][] = \$cb; }
function register_activation_hook( string \$f, callable \$cb ): void { \$GLOBALS['lifecycles']['activate'] = \$cb; }
function register_deactivation_hook( string \$f, callable \$cb ): void { \$GLOBALS['lifecycles']['deactivate'] = \$cb; }

require {$entry};

\$ok = defined( 'PWREDIR_VERSION' )
	&& defined( 'PWREDIR_FILE' )
	&& defined( 'PWREDIR_PATH' )
	&& defined( 'PWREDIR_URL' )
	&& defined( 'PWREDIR_BASENAME' )
	&& ! empty( \$GLOBALS['actions']['plugins_loaded'] )
	&& ! empty( \$GLOBALS['actions']['init'] )
	&& is_callable( \$GLOBALS['lifecycles']['activate'] ?? null )
	&& is_callable( \$GLOBALS['lifecycles']['deactivate'] ?? null );
exit( \$ok ? 0 : 1 );
PHP;

		$this->assert_php_exits_zero( $code );
	}

	public function test_uninstall_exits_cleanly_without_wp_uninstall_plugin_constant(): void {
		$uninstall = var_export( $this->plugin_dir . '/uninstall.php', true );
		$code      = <<<PHP
declare( strict_types=1 );
\$GLOBALS['touched'] = false;
function is_multisite(): bool { \$GLOBALS['touched'] = true; return false; }
function delete_option( string \$o ): bool { \$GLOBALS['touched'] = true; return false; }
register_shutdown_function( static function (): void {
	if ( \$GLOBALS['touched'] ) {
		fwrite( STDERR, 'uninstall.php ran without WP_UNINSTALL_PLUGIN' );
		exit( 1 );
	}
} );
require {$uninstall};
PHP;

		$this->assert_php_exits_zero( $code );
	}

	private function assert_php_exits_zero( string $code ): void {
		$output = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $output, $status );
		self::assertSame( 0, $status, implode( "\n", $output ) );
	}
}
