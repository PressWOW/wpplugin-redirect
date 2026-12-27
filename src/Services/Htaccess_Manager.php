<?php
/**
 * Htaccess manager service.
 *
 * Manages .htaccess redirect rules using insert_with_markers().
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Reads redirect CPT data and writes Apache RewriteRule directives to .htaccess.
 */
class Htaccess_Manager {

	/**
	 * Redirect source pattern service.
	 */
	private Redirect_Pattern $redirect_pattern;

	/**
	 * Marker string used by insert_with_markers().
	 */
	private const MARKER = 'PressWOW Redirects';

	/**
	 * WordPress core marker string.
	 */
	private const WORDPRESS_MARKER = 'WordPress';

	/**
	 * Constructor.
	 *
	 * @param Redirect_Query        $redirect_query   Redirect query service.
	 * @param Redirect_Pattern|null $redirect_pattern Redirect source pattern service.
	 * @param string|null           $htaccess_path    Optional path override to .htaccess.
	 */
	public function __construct(
		private Redirect_Query $redirect_query,
		?Redirect_Pattern $redirect_pattern = null,
		private ?string $htaccess_path = null,
	) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	/**
	 * Sync .htaccess rules from current CPT data.
	 *
	 * Regenerates all redirect rules and writes them to .htaccess.
	 *
	 * @return bool True if rules were written successfully.
	 */
	public function sync(): bool {
		$rules = $this->generate_rules();
		return self::write_rules( $rules, $this->htaccess_path );
	}

	/**
	 * Static helper to clear rules during deactivation.
	 *
	 * Can be called without an instance via Htaccess_Manager::clear_rules().
	 *
	 * @param string|null $htaccess_path Optional path override to .htaccess.
	 * @return void
	 */
	public static function clear_rules( ?string $htaccess_path = null ): void {
		self::write_rules( array(), $htaccess_path );
	}

	/**
	 * Generate Apache RewriteRule directives from CPT data.
	 *
	 * Produces directives wrapped in an IfModule block:
	 *   <IfModule mod_rewrite.c>
	 *   RewriteEngine On
	 *   RewriteRule ^old-path/?$ /new-path [R=301,L,NC,QSA,NE]
	 *   </IfModule>
	 *
	 * @return array<int, string> Array of lines for insert_with_markers().
	 */
	private function generate_rules(): array {
		$redirects = $this->redirect_query->get_all_redirects();

		if ( empty( $redirects ) ) {
			return array();
		}

		$redirect_target = new Redirect_Target();
		$rule_lines      = array();

		foreach ( $redirects as $redirect ) {
			$source = $redirect['source'];
			$target = $redirect['target'];
			$code   = $redirect['code'];

			$source_pattern = $this->redirect_pattern->to_apache_pattern( $source );

			if ( '' === $source_pattern ) {
				continue;
			}

			$target_url = trim( $target );
			if ( '' === $target_url ) {
				continue;
			}

			// Ensure target starts with a slash for relative paths.
			if ( 1 !== preg_match( '#^https?://#i', $target_url ) && ! str_starts_with( $target_url, '/' ) ) {
				$target_url = '/' . $target_url;
			}

			$target_url = $this->escape_target( $redirect_target->normalize( $target_url ) );
			if ( '' === $target_url ) {
				continue;
			}

			// mod_rewrite appends QSA arguments after a "#fragment" in the substitution, which moves the
			// visitor's query string into the fragment, so Apache cannot serve such a target. The PHP redirect
			// handler can. Stop at this rule: a lower-priority Apache rule that is also generated could match the
			// same request first and break the exact-before-wildcard order, so it is left to PHP as well.
			if ( str_contains( $target_url, '#' ) ) {
				break;
			}

			$rule_lines[] = sprintf(
				'RewriteRule %s %s [R=%d,L,NC,QSA,NE]',
				$source_pattern,
				$target_url,
				$code
			);
		}

		if ( array() === $rule_lines ) {
			return array();
		}

		return array_merge(
			array(
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteRule ^wp-login\.php - [L,NC]',
				'RewriteRule ^wp-admin - [L,NC]',
				'RewriteRule ^wp-includes - [L,NC]',
			),
			$rule_lines,
			array( '</IfModule>' )
		);
	}

	/**
	 * Escape a fixed redirect target for Apache configuration syntax.
	 *
	 * Backslashes, quotes, whitespace, and control characters are percent-encoded
	 * before literal dollar signs are backslash-escaped so mod_rewrite cannot
	 * interpret `$1` as a backreference while [NE] preserves escaped sequences.
	 *
	 * @param string $target Redirect target.
	 * @return string Configuration-safe fixed target.
	 */
	private function escape_target( string $target ): string {
		$escaped = (string) preg_replace_callback(
			'/[\x00-\x20\x22\x5C\x7F]/',
			static fn ( array $matches ): string => rawurlencode( $matches[0] ),
			$target
		);

		return str_replace( '$', '\\$', $escaped );
	}

	/**
	 * Write rules to .htaccess using insert_with_markers(), ensuring rules sit above # BEGIN WordPress.
	 *
	 * @param array<int, string> $rules         Array of Apache directive lines.
	 * @param string|null        $htaccess_path Optional path override to .htaccess.
	 * @return bool True on success.
	 */
	private static function write_rules( array $rules, ?string $htaccess_path = null ): bool {
		$htaccess_path = $htaccess_path ?? self::get_htaccess_path();

		// Don't create .htaccess on non-Apache environments when there's nothing to write.
		if ( ! file_exists( $htaccess_path ) ) {
			if ( array() === $rules ) {
				return true;
			}

			if ( ! function_exists( 'insert_with_markers' ) ) {
				require_once ABSPATH . 'wp-admin/includes/misc.php';
			}

			return insert_with_markers( $htaccess_path, self::MARKER, $rules );
		}

		if ( ! function_exists( 'wp_is_writable' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! wp_is_writable( $htaccess_path ) ) {
			return false;
		}

		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		if ( array() === $rules ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local .htaccess inspection before modifying markers.
			$contents = file_get_contents( $htaccess_path );
			if ( ! is_string( $contents ) ) {
				return false;
			}

			if ( ! str_contains( $contents, '# BEGIN ' . self::MARKER ) ) {
				return true;
			}

			return insert_with_markers( $htaccess_path, self::MARKER, array() );
		}

		self::reposition_marker_before_wordpress( $htaccess_path );

		return insert_with_markers( $htaccess_path, self::MARKER, $rules );
	}

	/**
	 * Ensure the `# BEGIN PressWOW Redirects` marker sits above `# BEGIN WordPress`.
	 *
	 * WordPress's `insert_with_markers()` appends new markers to EOF when absent,
	 * which would evaluate redirect rules after WordPress's catch-all front-controller.
	 * Placing an empty marker pair right above `# BEGIN WordPress` lets core update
	 * the block cleanly in place on every subsequent sync.
	 *
	 * @param string $htaccess_path Absolute path to `.htaccess`.
	 * @return void
	 */
	private static function reposition_marker_before_wordpress( string $htaccess_path ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Mirrors core insert_with_markers() locked file rewrite.
		$fp = fopen( $htaccess_path, 'r+' );
		if ( false === $fp ) {
			return;
		}

		if ( ! flock( $fp, LOCK_EX ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Mirrors core insert_with_markers().
			fclose( $fp );
			return;
		}

		$lines = array();
		while ( ! feof( $fp ) ) {
			$line = fgets( $fp );
			if ( false !== $line ) {
				$lines[] = rtrim( $line, "\r\n" );
			}
		}

		$wp_marker    = '# BEGIN ' . self::WORDPRESS_MARKER;
		$start_marker = '# BEGIN ' . self::MARKER;
		$end_marker   = '# END ' . self::MARKER;

		$wp_start     = null;
		$marker_start = null;
		$marker_end   = null;

		foreach ( $lines as $index => $line ) {
			if ( null === $wp_start && str_contains( $line, $wp_marker ) ) {
				$wp_start = $index;
			}
			if ( null === $marker_start && str_contains( $line, $start_marker ) ) {
				$marker_start = $index;
				continue;
			}
			if ( null !== $marker_start && null === $marker_end && str_contains( $line, $end_marker ) ) {
				$marker_end = $index;
			}
		}

		$needs_move = null !== $wp_start && ( null === $marker_start || ( $marker_start > $wp_start && null !== $marker_end ) );

		if ( ! $needs_move ) {
			flock( $fp, LOCK_UN );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Mirrors core insert_with_markers().
			fclose( $fp );
			return;
		}

		if ( null !== $marker_start && null !== $marker_end ) {
			if ( $marker_start > 0 && '' === $lines[ $marker_start - 1 ] && ( $marker_start - 1 ) > $wp_start ) {
				array_splice( $lines, $marker_start - 1, $marker_end - $marker_start + 2 );
			} else {
				array_splice( $lines, $marker_start, $marker_end - $marker_start + 1 );
			}

			while ( array() !== $lines && '' === end( $lines ) ) {
				array_pop( $lines );
			}
		}

		array_splice( $lines, $wp_start, 0, array( $start_marker, $end_marker, '' ) );

		$new_contents = implode( "\n", $lines ) . "\n";
		fseek( $fp, 0 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Mirrors core insert_with_markers().
		$bytes = fwrite( $fp, $new_contents );
		if ( false !== $bytes ) {
			ftruncate( $fp, ftell( $fp ) );
		}

		fflush( $fp );
		flock( $fp, LOCK_UN );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Mirrors core insert_with_markers().
		fclose( $fp );
	}

	/**
	 * Get the path to the .htaccess file.
	 *
	 * @return string Absolute path to .htaccess.
	 */
	private static function get_htaccess_path(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return get_home_path() . '.htaccess';
	}
}
