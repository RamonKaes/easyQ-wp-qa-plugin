<?php
/**
 * Tests that every rule the guidelines checklist calls met names what holds it.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * `docs/guidelines-checklist.md` says rule by rule how the plugin meets the WordPress
 * documentation. A "Met" is a claim; a claim nobody checks turns false without anyone
 * noticing. So every row that says "Met" names a guard that exists: a test class (with a
 * method, if it names one), an end-to-end spec, a sniff of PHPCS, or one of the tools the
 * pipeline runs. A rule no machine can hold says "read on" with the day somebody read it,
 * and the number of such rows is pinned: a new one is a decision, not an oversight.
 *
 * Does not see whether the guard named holds this rule: that is the counter-check of the
 * guard, and the reading of the review.
 *
 * @coversNothing
 */
final class Guidelines_Checklist_Test extends TestCase {

	/**
	 * Root of the plugin.
	 */
	private const ROOT = __DIR__ . '/../../';

	/**
	 * Tools the pipeline runs, each with the file and the text that show it does.
	 *
	 * @var array<string, array{string, string}>
	 */
	private const TOOLS = array(
		'Plugin Check' => array( '.github/workflows/ci.yml', 'plugin-check' ),
		'PHPStan'      => array( '.github/workflows/ci.yml', 'composer analyse' ),
		'axe'          => array( 'package.json', '@axe-core/playwright' ),
	);

	/**
	 * Rows that are met by reading alone: the top-level menu and the pre-review of 2026-12-02.
	 */
	private const READ_ROWS = 2;

	/**
	 * A file of the plugin.
	 *
	 * @param string $path Path from the root of the plugin.
	 * @return string
	 */
	private static function read( string $path ): string {
		return is_file( self::ROOT . $path ) ? (string) file_get_contents( self::ROOT . $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test without WordPress.
	}

	/**
	 * The rows of a document that say "Met": line number to the cells.
	 *
	 * @param string $document Markdown.
	 * @return array<int, string[]>
	 */
	private static function met_rows( string $document ): array {
		$rows = array();
		foreach ( explode( "\n", $document ) as $index => $line ) {
			if ( ! str_starts_with( $line, '|' ) ) {
				continue;
			}
			$cells = array_map( 'trim', explode( '|', trim( $line, "| \t" ) ) );
			foreach ( $cells as $cell ) {
				if ( 1 === preg_match( '/^Met\b/', $cell ) ) {
					$rows[ $index + 1 ] = $cells;
					break;
				}
			}
		}
		return $rows;
	}

	/**
	 * What holds a row: the guards it names that exist, those that do not, and whether it
	 * says that somebody read it.
	 *
	 * @param string[] $cells Cells of the row.
	 * @return array{guards: string[], missing: string[], read: bool}
	 */
	private static function evidence( array $cells ): array {
		$text    = implode( ' | ', $cells );
		$guards  = array();
		$missing = array();

		preg_match_all( '/\b(\w+_Test)(?:::(test_\w+))?/', $text, $tests, PREG_SET_ORDER );
		foreach ( $tests as $test ) {
			$source = self::read( 'tests/integration/' . $test[1] . '.php' ) . self::read( 'tests/unit/' . $test[1] . '.php' );
			if ( '' === $source || ( isset( $test[2] ) && ! str_contains( $source, 'function ' . $test[2] . '(' ) ) ) {
				$missing[] = $test[0];
			} else {
				$guards[] = $test[0];
			}
		}
		preg_match_all( '/\b([\w-]+\.spec\.js)\b/', $text, $specs );
		foreach ( $specs[1] as $spec ) {
			if ( is_file( self::ROOT . 'tests/e2e/' . $spec ) ) {
				$guards[] = $spec;
			} else {
				$missing[] = $spec;
			}
		}
		preg_match_all( '/PHPCS `(?:\w+\.)*(\w+)`/', $text, $sniffs );
		foreach ( $sniffs[1] as $sniff ) {
			if ( array() !== (array) glob( self::ROOT . 'vendor/*/*/*/Sniffs/*/' . $sniff . 'Sniff.php' ) ) {
				$guards[] = 'PHPCS ' . $sniff;
			} else {
				$missing[] = 'PHPCS ' . $sniff;
			}
		}
		foreach ( self::TOOLS as $tool => $proof ) {
			if ( 1 === preg_match( '/\b' . preg_quote( $tool, '/' ) . '\b/', $text ) ) {
				if ( str_contains( self::read( $proof[0] ), $proof[1] ) ) {
					$guards[] = $tool;
				} else {
					$missing[] = $tool;
				}
			}
		}
		return array(
			'guards'  => $guards,
			'missing' => $missing,
			'read'    => 1 === preg_match( '/\b[Rr]ead on \d{4}-\d{2}-\d{2}\b/', $text ),
		);
	}

	public function test_every_rule_called_met_names_a_guard_that_exists(): void {
		$rows = self::met_rows( self::read( 'docs/guidelines-checklist.md' ) );
		// Measured on 2026-12-07: 121 rows.
		$this->assertGreaterThan( 100, count( $rows ) );

		$open = array();
		$read = 0;
		foreach ( $rows as $line => $cells ) {
			$evidence = self::evidence( $cells );
			foreach ( $evidence['missing'] as $name ) {
				$open[] = "Line $line names $name, which does not exist.";
			}
			if ( array() === $evidence['guards'] ) {
				if ( $evidence['read'] ) {
					++$read;
				} else {
					$open[] = "Line $line names no guard: " . substr( $cells[0], 0, 80 );
				}
			}
		}
		$this->assertSame( array(), $open );
		$this->assertSame( self::READ_ROWS, $read, 'The rows met by reading alone are counted: a new one is a decision.' );
	}

	public function test_the_check_tells_a_guard_from_a_claim(): void {
		$rows = self::met_rows( "| Rule | Status | Where |\n| --- | --- | --- |\n| A | Met | x |\n| B | Open | y |\n| C | Source | Met (`Docs_Test`) | z |\n| D | Metric | w |\nMet outside a table\n" );
		$this->assertSame( array( 3, 5 ), array_keys( $rows ) );

		$none = array(
			'guards'  => array(),
			'missing' => array(),
			'read'    => false,
		);
		$this->assertSame( $none, self::evidence( array( 'Rule', 'Met', '`Mail\Templates` with `register_setting()`' ) ) );
		$this->assertSame( array_merge( $none, array( 'read' => true ) ), self::evidence( array( 'Rule', 'Met (read on 2026-12-02)', 'A judgement' ) ) );
		$this->assertSame( $none, self::evidence( array( 'Rule', 'Met (read)', 'Already read once' ) ) );
		$this->assertSame( array_merge( $none, array( 'guards' => array( 'Docs_Test' ) ) ), self::evidence( array( 'Rule', 'Met (`Docs_Test`)', '' ) ) );
		$this->assertSame(
			array_merge( $none, array( 'guards' => array( 'Guidelines_Checklist_Test::test_the_check_tells_a_guard_from_a_claim' ) ) ),
			self::evidence( array( 'Rule', 'Met', '`Guidelines_Checklist_Test::test_the_check_tells_a_guard_from_a_claim`' ) )
		);
		$this->assertSame( array_merge( $none, array( 'missing' => array( 'Docs_Test::test_not_there' ) ) ), self::evidence( array( 'Rule', 'Met', '`Docs_Test::test_not_there`' ) ) );
		$this->assertSame( array_merge( $none, array( 'missing' => array( 'Invented_Test' ) ) ), self::evidence( array( 'Rule', 'Met', '`Invented_Test`' ) ) );
		$this->assertSame( array_merge( $none, array( 'guards' => array( 'settings.spec.js' ) ) ), self::evidence( array( 'Rule', 'Met', '`settings.spec.js`' ) ) );
		$this->assertSame( array_merge( $none, array( 'missing' => array( 'invented.spec.js' ) ) ), self::evidence( array( 'Rule', 'Met', '`invented.spec.js`' ) ) );
		$this->assertSame( array_merge( $none, array( 'guards' => array( 'PHPCS EscapeOutput' ) ) ), self::evidence( array( 'Rule', 'Met', 'PHPCS `EscapeOutput`' ) ) );
		$this->assertSame( array_merge( $none, array( 'guards' => array( 'PHPCS PreparedSQL' ) ) ), self::evidence( array( 'Rule', 'Met', 'PHPCS `WordPress.DB.PreparedSQL`' ) ) );
		$this->assertSame( array_merge( $none, array( 'missing' => array( 'PHPCS Invented' ) ) ), self::evidence( array( 'Rule', 'Met', 'PHPCS `Invented`' ) ) );
		$this->assertSame( array_merge( $none, array( 'guards' => array( 'Plugin Check', 'axe' ) ) ), self::evidence( array( 'Rule', 'Met', 'Plugin Check and axe' ) ) );
		$this->assertSame( $none, self::evidence( array( 'Rule', 'Met', 'Relaxed plugin checks' ) ) );
	}
}
