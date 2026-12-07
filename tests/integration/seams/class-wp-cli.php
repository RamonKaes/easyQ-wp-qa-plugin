<?php
/**
 * A double of the WP-CLI class, for CLI_Command_Test and Plugin_Start_Test.
 *
 * PHPUnit runs without WP-CLI: its classes live in the phar of the command only, which is no
 * dependency of the plugin. The double takes the calls easyQ makes and records what the
 * command line would show; the signatures follow WP-CLI 2.12, as tests/phpstan-wp-cli-stubs.php.
 *
 * @package easyQ
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile -- The double and the exception it ends with belong together.

/**
 * Records what the command reports.
 */
final class WP_CLI {

	/**
	 * Commands added, by name.
	 *
	 * @var array<string, mixed>
	 */
	public static array $commands = array();

	/**
	 * Lines the command line would show, in order: the kind (log, success, error, confirm) and the text.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	public static array $lines = array();

	/**
	 * What the person at the keyboard types when asked.
	 *
	 * @var string
	 */
	public static string $answer = 'n';

	/**
	 * Forgets everything recorded.
	 */
	public static function reset(): void {
		self::$commands = array();
		self::$lines    = array();
		self::$answer   = 'n';
	}

	/**
	 * Returns the texts of the recorded lines of a kind.
	 *
	 * @param string $kind Kind of line.
	 * @return string[]
	 */
	public static function lines_of( string $kind ): array {
		return array_values( array_column( array_filter( self::$lines, static fn ( array $line ): bool => $kind === $line[0] ), 1 ) );
	}

	/**
	 * Records a command.
	 *
	 * @param string               $name     Name.
	 * @param mixed                $callback Class or callable.
	 * @param array<string, mixed> $args     Arguments.
	 * @return bool
	 */
	public static function add_command( $name, $callback, $args = array() ): bool {
		unset( $args );
		self::$commands[ $name ] = $callback;

		return true;
	}

	/**
	 * Records a line.
	 *
	 * @param string $message Text.
	 */
	public static function log( $message ): void {
		self::$lines[] = array( 'log', (string) $message );
	}

	/**
	 * Records the line of a success.
	 *
	 * @param string $message Text.
	 */
	public static function success( $message ): void {
		self::$lines[] = array( 'success', (string) $message );
	}

	/**
	 * Records an error and ends the command, as WP-CLI ends the process with status 1.
	 *
	 * @param string   $message    Text.
	 * @param bool|int $exit_code  Whether to end the command.
	 * @throws EasyQ_Test_CLI_Exit Always, unless the caller asks to go on.
	 */
	public static function error( $message, $exit_code = true ): void {
		self::$lines[] = array( 'error', (string) $message );
		if ( false !== $exit_code ) {
			throw new EasyQ_Test_CLI_Exit( (string) $message, 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the test reads it.
		}
	}

	/**
	 * Asks before going on, unless the flag that answers yes is given; any answer but y ends the command with status 0.
	 *
	 * @param string                     $question   Question.
	 * @param array<string, bool|string> $assoc_args Flags.
	 * @throws EasyQ_Test_CLI_Exit When the answer is not y.
	 */
	public static function confirm( $question, $assoc_args = array() ): void {
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'yes' ) ) {
			return;
		}

		self::$lines[] = array( 'confirm', (string) $question );
		if ( 'y' !== self::$answer ) {
			throw new EasyQ_Test_CLI_Exit( '', 0 );
		}
	}
}

/**
 * The end of a command, where WP-CLI ends the process.
 */
final class EasyQ_Test_CLI_Exit extends Exception {
}
