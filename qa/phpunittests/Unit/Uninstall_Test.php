<?php
/**
 * Behavioral unit probe for Multisite uninstall cleanup.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Uninstall_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_uninstall_cleans_all_multisite_blogs_with_pagination_and_clears_htaccess(): void {
		$fixture = sys_get_temp_dir() . '/pwredir-uninstall-' . bin2hex( random_bytes( 6 ) );
		self::assertTrue( mkdir( $fixture, 0775, true ) );

		$htaccess_path = $fixture . '/.htaccess';
		$uninstall     = $this->plugin_dir . '/uninstall.php';
		$probe_script  = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_UNINSTALL_PLUGIN', 'presswow-redirect/presswow-redirect.php' );

$GLOBALS['pwredir_test'] = array(
	'home_dir'        => __DIR__ . '/',
	'all_sites'       => range( 1, 102 ),
	'current_blog'    => 1,
	'switched_blogs'  => array(),
	'restored_count'  => 0,
	'dropped_tables'  => array(),
	'deleted_posts'   => array(),
	'deleted_terms'   => array(),
	'deleted_options' => array(),
	'deleted_trans'   => array(),
	'cleared_hooks'   => array(),
	'flushed_sites'   => array(),
	'marker_writes'   => array(),
);

final class Fake_Wpdb {
	public string $prefix = 'wp_1_';
	public string $posts = 'wp_1_posts';
	public string $options = 'wp_1_options';

	public function prepare( string $query, mixed ...$args ): string {
		return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
	}

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function query( string $sql ): int {
		if ( str_starts_with( $sql, 'DROP TABLE IF EXISTS ' ) ) {
			$GLOBALS['pwredir_test']['dropped_tables'][] = substr( $sql, strlen( 'DROP TABLE IF EXISTS ' ) );
		}
		return 1;
	}

	/**
	 * @return array<int, string|int>
	 */
	public function get_col( string $sql ): array {
		$blog = $GLOBALS['pwredir_test']['current_blog'];
		if ( str_contains( $sql, $this->posts ) ) {
			if ( 1 === $blog && empty( $GLOBALS['pwredir_test']['posts_fetched_1'] ) ) {
				$GLOBALS['pwredir_test']['posts_fetched_1'] = true;
				return array( 101, 102 );
			}
			if ( 102 === $blog && empty( $GLOBALS['pwredir_test']['posts_fetched_102'] ) ) {
				$GLOBALS['pwredir_test']['posts_fetched_102'] = true;
				return array( 201 );
			}
			return array();
		}
		if ( str_contains( $sql, 'pwredir\\_feature\\_' ) ) {
			return array( 'pwredir_feature_404_log_settings' );
		}
		if ( str_contains( $sql, '_transient_' ) ) {
			return array( '_transient_pwredir_sample', '_transient_timeout_pwredir_sample' );
		}
		return array();
	}
}

$wpdb = new Fake_Wpdb();

function is_multisite(): bool { return true; }
function get_sites( array $args ): array {
	$offset = (int) ( $args['offset'] ?? 0 );
	$number = (int) ( $args['number'] ?? 100 );
	return array_slice( $GLOBALS['pwredir_test']['all_sites'], $offset, $number );
}
function switch_to_blog( int $blog_id ): void {
	global $wpdb;
	$GLOBALS['pwredir_test']['current_blog']     = $blog_id;
	$GLOBALS['pwredir_test']['switched_blogs'][] = $blog_id;
	$wpdb->prefix                                = 'wp_' . $blog_id . '_';
	$wpdb->posts                                 = $wpdb->prefix . 'posts';
	$wpdb->options                               = $wpdb->prefix . 'options';
}
function restore_current_blog(): void {
	global $wpdb;
	++$GLOBALS['pwredir_test']['restored_count'];
	$GLOBALS['pwredir_test']['current_blog'] = 1;
	$wpdb->prefix                            = 'wp_1_';
	$wpdb->posts                             = 'wp_1_posts';
	$wpdb->options                           = 'wp_1_options';
}
function wp_delete_post( int $post_id, bool $force = false ): object {
	$GLOBALS['pwredir_test']['deleted_posts'][] = array( $GLOBALS['pwredir_test']['current_blog'], $post_id, $force );
	return (object) array( 'ID' => $post_id );
}
function taxonomy_exists( string $taxonomy ): bool { return false; }
function register_taxonomy( string $taxonomy, string $object_type ): void {}
function get_terms( array $args ): array {
	return 1 === $GLOBALS['pwredir_test']['current_blog'] ? array( 55 ) : array();
}
function wp_delete_term( int $term_id, string $taxonomy ): bool {
	$GLOBALS['pwredir_test']['deleted_terms'][] = array( $GLOBALS['pwredir_test']['current_blog'], $term_id, $taxonomy );
	return true;
}
function delete_option( string $option ): bool {
	$GLOBALS['pwredir_test']['deleted_options'][ $GLOBALS['pwredir_test']['current_blog'] ][] = $option;
	return true;
}
function delete_transient( string $transient ): bool {
	$GLOBALS['pwredir_test']['deleted_trans'][] = array( $GLOBALS['pwredir_test']['current_blog'], $transient );
	return true;
}
function wp_clear_scheduled_hook( string $hook ): int {
	$GLOBALS['pwredir_test']['cleared_hooks'][] = array( $GLOBALS['pwredir_test']['current_blog'], $hook );
	return 1;
}
function flush_rewrite_rules(): void {
	$GLOBALS['pwredir_test']['flushed_sites'][] = $GLOBALS['pwredir_test']['current_blog'];
}
function get_home_path(): string {
	return $GLOBALS['pwredir_test']['home_dir'];
}
function insert_with_markers( string $filename, string $marker, array $insertion ): bool {
	$GLOBALS['pwredir_test']['marker_writes'][] = array( $filename, $marker, $insertion );
	return true;
}

require __UNINSTALL_FILE__;

$state = $GLOBALS['pwredir_test'];
$ok = 102 === count( $state['switched_blogs'] )
	&& 102 === $state['restored_count']
	&& 102 === count( $state['dropped_tables'] )
	&& in_array( 'wp_1_pwredir_404_log', $state['dropped_tables'], true )
	&& in_array( 'wp_102_pwredir_404_log', $state['dropped_tables'], true )
	&& 3 === count( $state['deleted_posts'] )
	&& array( 1, 55, 'pwredir_category' ) === ( $state['deleted_terms'][0] ?? null )
	&& in_array( 'pwredir_feature_settings_migrated_version', $state['deleted_options'][1] ?? array(), true )
	&& in_array( 'pwredir_feature_settings_migrated_version', $state['deleted_options'][102] ?? array(), true )
	&& 102 === count( $state['cleared_hooks'] )
	&& 102 === count( $state['flushed_sites'] )
	&& 1 === count( $state['marker_writes'] )
	&& array() === ( $state['marker_writes'][0][2] ?? null );

exit( $ok ? 0 : 1 );
PHP;

		try {
			self::assertIsInt( file_put_contents( $htaccess_path, "# BEGIN PressWOW Redirects\nRewriteRule ^a /b [R=301,L]\n# END PressWOW Redirects\n# BEGIN WordPress\n# END WordPress\n" ) );
			$probe_code = str_replace( '__UNINSTALL_FILE__', var_export( $uninstall, true ), $probe_script );
			self::assertIsInt( file_put_contents( $fixture . '/probe.php', $probe_code ) );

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
