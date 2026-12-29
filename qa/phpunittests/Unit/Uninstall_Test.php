<?php
/**
 * Behavioral unit probe for Multisite uninstall pagination and .htaccess cleanup.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Uninstall_Test extends TestCase {

	public function test_uninstall_paginates_multisite_blogs_cleans_each_site_and_clears_htaccess(): void {
		$fixture   = sys_get_temp_dir() . '/pwredir-uninstall-' . bin2hex( random_bytes( 6 ) );
		$uninstall = dirname( __DIR__, 3 ) . '/uninstall.php';
		self::assertTrue( mkdir( $fixture, 0775, true ) );

		$probe_script = <<<'PHP'
<?php
declare( strict_types=1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_UNINSTALL_PLUGIN', 'presswow-redirect/presswow-redirect.php' );

$GLOBALS['s'] = array(
	'all_sites' => range( 1, 102 ), 'blog' => 1, 'switched' => array(), 'restored' => 0,
	'tables' => array(), 'posts' => array(), 'terms' => array(), 'options' => array(),
	'trans' => array(), 'hooks' => array(), 'flushed' => array(), 'markers' => array(),
);

final class Fake_Wpdb {
	public string $prefix = 'wp_1_';
	public string $posts = 'wp_1_posts';
	public string $options = 'wp_1_options';
	public function prepare( string $q, mixed ...$a ): string { return vsprintf( str_replace( '%s', "'%s'", $q ), $a ); }
	public function esc_like( string $t ): string { return addcslashes( $t, '_%\\' ); }
	public function query( string $sql ): int {
		if ( str_starts_with( $sql, 'DROP TABLE IF EXISTS ' ) ) {
			$GLOBALS['s']['tables'][] = substr( $sql, 21 );
		}
		return 1;
	}
	public function get_col( string $sql ): array {
		$blog = $GLOBALS['s']['blog'];
		if ( str_contains( $sql, $this->posts ) && empty( $GLOBALS['s']['fetched'][ $blog ] ) ) {
			$GLOBALS['s']['fetched'][ $blog ] = true;
			return in_array( $blog, array( 1, 102 ), true ) ? array( $blog * 10 ) : array();
		}
		if ( str_contains( $sql, $this->options ) ) {
			return array( 'pwredir_feature_404_log_settings', '_transient_pwredir_sample' );
		}
		return array();
	}
}

$wpdb = new Fake_Wpdb();
function is_multisite(): bool { return true; }
function get_sites( array $a ): array { return array_slice( $GLOBALS['s']['all_sites'], (int) ( $a['offset'] ?? 0 ), (int) ( $a['number'] ?? 100 ) ); }
function switch_to_blog( int $id ): void {
	global $wpdb;
	$GLOBALS['s']['blog'] = $id;
	$GLOBALS['s']['switched'][] = $id;
	$wpdb->prefix = "wp_{$id}_";
	$wpdb->posts = "{$wpdb->prefix}posts";
	$wpdb->options = "{$wpdb->prefix}options";
}
function restore_current_blog(): void { global $wpdb; ++$GLOBALS['s']['restored']; $GLOBALS['s']['blog'] = 1; $wpdb->prefix = 'wp_1_'; }
function wp_delete_post( int $id, bool $f = false ): object { $GLOBALS['s']['posts'][] = array( $GLOBALS['s']['blog'], $id, $f ); return (object) array( 'ID' => $id ); }
function taxonomy_exists( string $t ): bool { return true; }
function get_terms( array $a ): array { return in_array( $GLOBALS['s']['blog'], array( 1, 102 ), true ) ? array( 55 ) : array(); }
function wp_delete_term( int $id, string $t ): bool { $GLOBALS['s']['terms'][] = array( $GLOBALS['s']['blog'], $id, $t ); return true; }
function delete_option( string $o ): bool { $GLOBALS['s']['options'][ $GLOBALS['s']['blog'] ][] = $o; return true; }
function delete_transient( string $t ): bool { $GLOBALS['s']['trans'][ $GLOBALS['s']['blog'] ][] = $t; return true; }
function wp_clear_scheduled_hook( string $h ): int { $GLOBALS['s']['hooks'][] = array( $GLOBALS['s']['blog'], $h ); return 1; }
function flush_rewrite_rules(): void { $GLOBALS['s']['flushed'][] = $GLOBALS['s']['blog']; }
function get_home_path(): string { return __DIR__ . '/'; }
function insert_with_markers( string $f, string $m, array $lines ): bool { $GLOBALS['s']['markers'][] = array( $m, $lines ); return true; }

require __UNINSTALL_FILE__;

$s  = $GLOBALS['s'];
$ok = 102 === count( $s['switched'] )
	&& 102 === $s['restored']
	&& 102 === count( $s['tables'] )
	&& in_array( 'wp_1_pwredir_404_log', $s['tables'], true )
	&& in_array( 'wp_102_pwredir_404_log', $s['tables'], true )
	&& array( array( 1, 10, true ), array( 102, 1020, true ) ) === $s['posts']
	&& array( array( 1, 55, 'pwredir_category' ), array( 102, 55, 'pwredir_category' ) ) === $s['terms']
	&& in_array( 'pwredir_active_features', $s['options'][102] ?? array(), true )
	&& in_array( 'pwredir_feature_404_log_settings', $s['options'][102] ?? array(), true )
	&& in_array( '_transient_pwredir_sample', $s['options'][102] ?? array(), true )
	&& in_array( 'pwredir_redirect_index', $s['trans'][102] ?? array(), true )
	&& 102 === count( $s['hooks'] )
	&& array( 102, 'pwredir_404_cleanup' ) === end( $s['hooks'] )
	&& 102 === count( $s['flushed'] )
	&& array( array( 'PressWOW Redirects', array() ) ) === $s['markers'];
exit( $ok ? 0 : 1 );
PHP;

		try {
			file_put_contents( $fixture . '/.htaccess', "# BEGIN PressWOW Redirects\nRewriteRule ^a /b [R=301,L]\n# END PressWOW Redirects\n" );
			file_put_contents( $fixture . '/probe.php', str_replace( '__UNINSTALL_FILE__', var_export( $uninstall, true ), $probe_script ) );

			$output = array();
			$code   = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $fixture . '/probe.php' ) . ' 2>&1', $output, $code );
			self::assertSame( 0, $code, implode( "\n", $output ) );
		} finally {
			array_map( 'unlink', glob( $fixture . '/*' ) ?: array() );
			if ( file_exists( $fixture . '/.htaccess' ) ) {
				unlink( $fixture . '/.htaccess' );
			}
			rmdir( $fixture );
		}
	}
}
