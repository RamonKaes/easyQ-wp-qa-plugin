<?php
/**
 * A progress bar that records what it is told, for CLI_Command_Test.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration\Seams;

/**
 * Stands in for the progress bar of WP-CLI.
 */
final class CLI_Progress_Bar {

	/**
	 * Bars made since the last reset, in order.
	 *
	 * @var CLI_Progress_Bar[]
	 */
	public static array $bars = array();

	/**
	 * How often the command emptied the object cache of the process.
	 *
	 * @var int
	 */
	public static int $cache_clears = 0;

	/**
	 * Steps the bar was moved by, one entry for each call.
	 *
	 * @var int[]
	 */
	public array $ticks = array();

	/**
	 * How often the bar was finished.
	 *
	 * @var int
	 */
	public int $finished = 0;

	/**
	 * Makes a bar.
	 *
	 * @param string $message Text before the bar.
	 * @param int    $total   Number of items.
	 */
	public function __construct( public readonly string $message, public readonly int $total ) {
	}

	/**
	 * Forgets the bars and the count.
	 */
	public static function reset(): void {
		self::$bars         = array();
		self::$cache_clears = 0;
	}

	/**
	 * Moves the bar.
	 *
	 * @param int         $increment Items done since the last call.
	 * @param string|null $message   New text.
	 */
	public function tick( $increment = 1, $message = null ): void {
		unset( $message );
		$this->ticks[] = (int) $increment;
	}

	/**
	 * Ends the bar.
	 */
	public function finish(): void {
		++$this->finished;
	}
}
