<?php
/**
 * Measures which lines of the plugin a test run executes, for `diff-coverage.js`.
 *
 * Loaded with `-d auto_prepend_file`, so Xdebug measures the whole PHP process past PHPUnit:
 * every test counts for every line it runs, whatever its `@covers` or `@coversNothing`
 * names, and so does the code that runs while the suite loads the plugin (F-2). Writes the
 * lines of files under `EASYQ_COVERAGE_ROOT` to `EASYQ_COVERAGE_OUT` as JSON, by path
 * relative to the root: 1 executed, -1 executable and not executed, -2 dead code.
 *
 * @package easyQ
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- Runs before WordPress is loaded.

if ( function_exists( 'xdebug_start_code_coverage' ) && false !== getenv( 'EASYQ_COVERAGE_OUT' ) ) {
	xdebug_start_code_coverage( XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE );
	register_shutdown_function(
		static function (): void {
			$root = (string) getenv( 'EASYQ_COVERAGE_ROOT' );
			$data = array();
			foreach ( xdebug_get_code_coverage() as $file => $lines ) {
				if ( str_starts_with( $file, $root ) ) {
					$data[ substr( $file, strlen( $root ) ) ] = $lines;
				}
			}
			file_put_contents( (string) getenv( 'EASYQ_COVERAGE_OUT' ), (string) json_encode( $data ) );
		}
	);
}
