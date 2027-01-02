<?php
/**
 * Htaccess manager service.
 *
 * @package PressWOW\Redirect\Services
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Services;

/**
 * Reads redirect CPT data and writes Apache RewriteRule directives to .htaccess.
 */
class Htaccess_Manager {

	private const MARKER           = 'PressWOW Redirects';
	private const WORDPRESS_MARKER = 'WordPress';

	private static int $batch_depth  = 0;
	private static bool $batch_dirty = false;

	private Redirect_Pattern $redirect_pattern;

	public function __construct(
		private Redirect_Query $redirect_query,
		?Redirect_Pattern $redirect_pattern = null,
		private ?string $htaccess_path = null,
	) {
		$this->redirect_pattern = $redirect_pattern ?? new Redirect_Pattern();
	}

	/**
	 * Defer intermediate `.htaccess` syncs during multi-post updates and optionally sync once at the end.
	 */
	public function batch( callable $callback, bool $sync_after = true ): void {
		$completed   = false;
		$should_sync = false;

		++self::$batch_depth;
		try {
			$callback();
			$completed = true;
		} finally {
			--self::$batch_depth;
			if ( 0 === self::$batch_depth ) {
				$should_sync       = $completed && ( $sync_after || self::$batch_dirty );
				self::$batch_dirty = false;
			} elseif ( $completed && $sync_after ) {
				self::$batch_dirty = true;
			}
		}

		if ( $should_sync ) {
			$this->sync();
		}
	}

	public function sync(): bool {
		if ( self::$batch_depth > 0 ) {
			self::$batch_dirty = true;
			return true;
		}

		return self::write_rules( $this->generate_rules(), $this->htaccess_path );
	}

	public function clear(): bool {
		return self::write_rules( array(), $this->htaccess_path );
	}

	public static function clear_rules( ?string $htaccess_path = null ): void {
		self::write_rules( array(), $htaccess_path );
	}

	/**
	 * Generate Apache RewriteRule directives from published redirects.
	 *
	 * @return array<int, string>
	 */
	public function generate_rules(): array {
		$redirects = $this->redirect_query->get_all_redirects();
		if ( array() === $redirects ) {
			return array();
		}

		$redirect_target = new Redirect_Target();
		$rule_lines      = array();

		foreach ( $redirects as $redirect ) {
			$source_pattern = $this->redirect_pattern->to_apache_pattern( $redirect['source'] );
			$target_url     = trim( $redirect['target'] );

			if ( '' === $source_pattern || '' === $target_url ) {
				continue;
			}

			$target_url = $this->escape_target( $redirect_target->normalize( Redirect_Query::normalize_path( $target_url ) ) );
			if ( '' === $target_url ) {
				continue;
			}

			// mod_rewrite appends QSA after `#fragment`; stop here so PHP serves this and lower-priority rules in order.
			if ( str_contains( $target_url, '#' ) ) {
				break;
			}

			$rule_lines[] = sprintf(
				'RewriteRule %s %s [R=%d,L,NC,QSA,NE]',
				$source_pattern,
				$target_url,
				$redirect['code']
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

	private function escape_target( string $target ): string {
		$escaped = (string) preg_replace_callback(
			'/[\x00-\x20\x22\x5C\x7F]/',
			static fn ( array $matches ): string => rawurlencode( $matches[0] ),
			$target
		);

		return str_replace( '$', '\\$', $escaped );
	}

	/**
	 * Single-pass locked `.htaccess` update keeping `# BEGIN PressWOW Redirects` above `# BEGIN WordPress`.
	 *
	 * @param array<int, string> $rules
	 */
	private static function write_rules( array $rules, ?string $htaccess_path = null ): bool {
		$htaccess_path ??= self::get_htaccess_path();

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

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Locked in-place .htaccess rewrite mirroring core insert_with_markers().
		$fp = fopen( $htaccess_path, 'r+' );
		if ( false === $fp ) {
			return false;
		}

		if ( ! flock( $fp, LOCK_EX ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Mirrors core insert_with_markers().
			fclose( $fp );
			return false;
		}

		try {
			$contents = stream_get_contents( $fp );
			if ( ! is_string( $contents ) ) {
				return false;
			}

			$start_marker = '# BEGIN ' . self::MARKER;
			$end_marker   = '# END ' . self::MARKER;
			$wp_marker    = '# BEGIN ' . self::WORDPRESS_MARKER;

			if ( array() === $rules && ! str_contains( $contents, $start_marker ) ) {
				return true;
			}

			$lines = '' === $contents ? array() : preg_split( '/\r\n|\r|\n/', $contents );
			if ( ! is_array( $lines ) ) {
				return false;
			}
			if ( '' === end( $lines ) ) {
				array_pop( $lines );
			}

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

			if ( null !== $marker_start && null === $marker_end ) {
				return false;
			}

			$block = array_merge( array( $start_marker ), $rules, array( $end_marker ) );

			if ( null !== $marker_start && null !== $marker_end && ( null === $wp_start || $marker_start < $wp_start ) ) {
				array_splice( $lines, $marker_start, $marker_end - $marker_start + 1, $block );
			} else {
				if ( null !== $marker_start && null !== $marker_end ) {
					$cut_start = ( $marker_start > 0 && '' === $lines[ $marker_start - 1 ] && ( null === $wp_start || ( $marker_start - 1 ) > $wp_start ) )
					? $marker_start - 1
					: $marker_start;
					array_splice( $lines, $cut_start, $marker_end - $cut_start + 1 );

					while ( array() !== $lines && '' === end( $lines ) ) {
						array_pop( $lines );
					}
				}

				if ( null !== $wp_start ) {
					array_splice( $lines, $wp_start, 0, array_merge( $block, array( '' ) ) );
				} else {
					if ( array() !== $lines && '' !== end( $lines ) ) {
						$lines[] = '';
					}
					$lines = array_merge( $lines, $block );
				}
			}

			$new_contents = implode( "\n", $lines ) . "\n";
			if ( $new_contents === $contents ) {
				return true;
			}

			rewind( $fp );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Mirrors core insert_with_markers().
			$bytes = fwrite( $fp, $new_contents );
			if ( false === $bytes ) {
				return false;
			}

			ftruncate( $fp, strlen( $new_contents ) );
			fflush( $fp );

			return true;
		} finally {
			flock( $fp, LOCK_UN );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Mirrors core insert_with_markers().
			fclose( $fp );
		}
	}

	private static function get_htaccess_path(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return get_home_path() . '.htaccess';
	}
}
