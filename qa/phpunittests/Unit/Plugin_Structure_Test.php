<?php
/**
 * Behavioral bootstrap probes for PressWOW Redirect.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Structure_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_plugin_bootstrap_loads_console_client_without_composer_after_requirements_fail(): void {
		$assertions = <<<'PHP'
foreach ( array( 'pwredir_check_requirements', 'pwredir_load_autoloader', 'pwredir_init', 'pwredir_init_update_checker', 'pwredir_activate', 'pwredir_deactivate' ) as $wrapper ) {
	if ( ! function_exists( $wrapper ) ) {
		exit( 1 );
	}
}

$ok = ! file_exists( __DIR__ . '/vendor/autoload.php' )
	&& false === pwredir_check_requirements()
	&& ! empty( $GLOBALS['actions']['admin_notices'] )
	&& class_exists( PressWOW\Redirect\Generated\Console_Update_Client::class, false )
	&& isset(
		$GLOBALS['filters']['update_plugins_console.presswow.com'],
		$GLOBALS['filters']['plugins_api'],
		$GLOBALS['filters']['upgrader_pre_download']
	);

exit( $ok ? 0 : 1 );
PHP;

		$this->run_bootstrap_probe( true, $assertions );
	}

	public function test_plugin_bootstrap_fails_safe_when_console_client_file_is_missing(): void {
		$assertions = <<<'PHP'
$ok = ! file_exists( __DIR__ . '/vendor/autoload.php' )
	&& ! class_exists( PressWOW\Redirect\Generated\Console_Update_Client::class, false )
	&& 0 === count( $GLOBALS['filters'] );

exit( $ok ? 0 : 1 );
PHP;

		$this->run_bootstrap_probe( false, $assertions );
	}

	private function run_bootstrap_probe( bool $include_console_client, string $assertions ): void {
		$fixture   = sys_get_temp_dir() . '/pwredir-bootstrap-' . bin2hex( random_bytes( 6 ) );
		$generated = $fixture . '/src/Generated';

		self::assertTrue( mkdir( $generated, 0775, true ) );
		self::assertTrue( copy( $this->plugin_dir . '/presswow-redirect.php', $fixture . '/presswow-redirect.php' ) );
		self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Plugin_Kernel.php', $generated . '/Plugin_Kernel.php' ) );

		if ( $include_console_client ) {
			self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Console_Update_Client.php', $generated . '/Console_Update_Client.php' ) );
		}

		$template = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
$wp_version         = '6.9';
$GLOBALS['actions'] = array();
$GLOBALS['filters'] = array();

function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return ''; }
function plugin_basename( string $file ): string { return 'presswow-redirect/' . basename( $file ); }
function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['actions'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['filters'][ $hook ] = array( $callback, $priority, $accepted_args );
}
function register_activation_hook( string $file, callable $callback ): void {}
function register_deactivation_hook( string $file, callable $callback ): void {}
function __( string $message ): string { return $message; }
function esc_html( string $message ): string { return $message; }
function esc_html__( string $message ): string { return $message; }
function flush_rewrite_rules(): void {}
function wp_clear_scheduled_hook( string $hook ): void {}

require __DIR__ . '/presswow-redirect.php';
foreach ( array( 'plugins_loaded', 'init' ) as $hook ) {
	usort( $GLOBALS['actions'][ $hook ], static fn ( array $left, array $right ): int => $left[1] <=> $right[1] );
	foreach ( $GLOBALS['actions'][ $hook ] as $registration ) {
		$registration[0]();
	}
}

// __PROBE_ASSERTIONS__
PHP;

		$probe = str_replace( '// __PROBE_ASSERTIONS__', $assertions, $template );

		try {
			self::assertIsInt( file_put_contents( $fixture . '/probe.php', $probe ) );
			$output = array();
			$code   = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $fixture . '/probe.php' ) . ' 2>&1', $output, $code );

			self::assertSame( 0, $code, implode( "\n", $output ) );
		} finally {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $fixture, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $entry ) {
				$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
			}
			rmdir( $fixture );
		}
	}
}
