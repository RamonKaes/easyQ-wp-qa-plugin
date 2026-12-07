<?php
/**
 * Doubles of the helper functions of WP-CLI that easyQ calls, for CLI_Command_Test.
 *
 * Loaded together with the double of the class in class-wp-cli.php; see there.
 *
 * @package easyQ
 */

namespace WP_CLI\Utils;

use EasyQ\Tests\Integration\Seams\CLI_Progress_Bar;

/**
 * Returns the value of a flag, as WP-CLI reads it.
 *
 * @param array<string, bool|string> $assoc_args    Flags.
 * @param string                     $flag          Flag.
 * @param mixed                      $default_value Value without the flag.
 * @return mixed
 */
function get_flag_value( $assoc_args, $flag, $default_value = null ) {
	return isset( $assoc_args[ $flag ] ) ? $assoc_args[ $flag ] : $default_value;
}

/**
 * Returns a progress bar that records what it is told.
 *
 * @param string $message  Text before the bar.
 * @param int    $count    Number of items.
 * @param int    $interval Milliseconds between two drawings.
 * @return CLI_Progress_Bar
 */
function make_progress_bar( $message, $count, $interval = 100 ) {
	unset( $interval );
	$bar                      = new CLI_Progress_Bar( (string) $message, (int) $count );
	CLI_Progress_Bar::$bars[] = $bar;

	return $bar;
}

/**
 * Empties the object cache of the process, as WP-CLI does between the batches of a long run, and counts the calls.
 */
function wp_clear_object_cache(): void {
	++CLI_Progress_Bar::$cache_clears;
	wp_cache_flush_runtime();
}
