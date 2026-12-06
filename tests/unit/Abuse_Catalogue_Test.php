<?php
/**
 * Tests that the abuse catalogue can be red.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The abuse catalogue (`tests/abuse/abuse.sh`) runs by hand against a site, not in this suite.
 * What this suite holds is the half that decides between green and red: a wrong value, a run
 * that broke off and a check without a value end with a finding, and the script itself has an
 * expectation for everything it claims.
 *
 * @coversNothing
 */
final class Abuse_Catalogue_Test extends TestCase {

	/**
	 * Folder of the catalogue.
	 */
	private const FOLDER = __DIR__ . '/../abuse/';

	/**
	 * Data: each case of the self-test with its exit code.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function cases(): array {
		return array(
			'a wrong value'                => array( 'wrong', 1 ),
			'right values'                 => array( 'right', 0 ),
			'a run that broke off'         => array( 'broken-off', 1 ),
			'an empty value and its match' => array( 'empty', 1 ),
			'no expectation'               => array( 'no-expectation', 1 ),
			'no value'                     => array( 'no-value', 1 ),
			'one check twice'              => array( 'twice', 1 ),
			'an unknown case'              => array( 'unknown', 64 ),
		);
	}

	/**
	 * @dataProvider cases
	 *
	 * @param string $name Case of the self-test.
	 * @param int    $code Exit code.
	 */
	public function test_the_checks_end_a_run_as_they_should( string $name, int $code ): void {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The self-test of the catalogue is a shell script.
		exec( 'bash ' . escapeshellarg( self::FOLDER . 'selftest.sh' ) . ' ' . escapeshellarg( $name ) . ' 2>&1', $output, $exit );

		$this->assertSame( $code, $exit, implode( "\n", $output ) );
	}

	public function test_a_finding_names_the_check_and_both_values(): void {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The self-test of the catalogue is a shell script.
		exec( 'bash ' . escapeshellarg( self::FOLDER . 'selftest.sh' ) . ' wrong 2>&1', $output );
		$output = implode( "\n", $output );

		$this->assertStringContainsString( "FINDING S1 a visitor sends the form: is '200', expected '403'", $output );
		$this->assertStringContainsString( 'CHECK   S2 status: 403', $output );
		$this->assertStringContainsString( 'checks: 2, findings: 1', $output );
	}

	public function test_every_claim_of_the_catalogue_has_a_check_and_every_check_runs_once(): void {
		$lines = (array) file( self::FOLDER . 'abuse.sh', FILE_IGNORE_NEW_LINES );
		$ids   = array();
		$open  = null;
		$bare  = array();
		$claim = 0;
		$count = null;
		foreach ( $lines as $number => $line ) {
			$line = (string) $line;
			if ( 1 === preg_match( '/^\s*check ([A-Z][0-9]+) "[^"]+" /', $line, $match ) ) {
				$ids[] = $match[1];
				$open  = null;
			} elseif ( 1 === preg_match( '/^\s*check /', $line ) ) {
				$bare[] = 'line ' . ( $number + 1 ) . ': a check without an ID and a name';
			} elseif ( 1 === preg_match( '/^(claim|section|finish) /', $line, $match ) ) {
				if ( null !== $open ) {
					$bare[] = 'line ' . $open . ': a claim without a check';
				}
				$open = 'claim' === $match[1] ? $number + 1 : null;
				if ( 'claim' === $match[1] ) {
					++$claim;
				}
				if ( 'finish' === $match[1] ) {
					$count = (int) substr( $line, 7 );
				}
			}
			// A check in a loop would run more often than the script holds it.
			if ( 1 === preg_match( '/\b(for|while)\b.*\bcheck [A-Z][0-9]+ /', $line ) ) {
				$bare[] = 'line ' . ( $number + 1 ) . ': a check in a loop';
			}
		}

		$this->assertSame( array(), $bare );
		$this->assertGreaterThanOrEqual( 8, $claim );
		$this->assertGreaterThanOrEqual( 60, count( $ids ) );
		$this->assertSame( $ids, array_values( array_unique( $ids ) ), 'Every ID once.' );
		$this->assertSame( count( $ids ), $count, 'The run ends with the number of checks the script holds.' );
	}

	public function test_the_places_in_question2answer_the_claims_name_exist(): void {
		$source = dirname( __DIR__, 5 ) . '/question2answer-1.8.8/qa-include/';
		if ( ! is_dir( $source ) ) {
			$this->markTestSkipped( 'The source of Question2Answer 1.8.8 is not beside this WordPress.' );
		}
		preg_match_all( '/^claim "(.*)"$/m', implode( "\n", (array) file( self::FOLDER . 'abuse.sh', FILE_IGNORE_NEW_LINES ) ), $claims );
		$missing = array();
		$named   = 0;
		foreach ( $claims[1] as $claim ) {
			preg_match_all( '~\b((?:app|pages|db|util)/[a-z-]+\.php)(?::(\d+))?~', $claim, $places, PREG_SET_ORDER );
			if ( array() === $places && ! str_contains( $claim, 'not in Question2Answer' ) && ! str_contains( $claim, 'one row' ) ) {
				$missing[] = 'no place: ' . $claim;
			}
			foreach ( $places as $place ) {
				++$named;
				if ( ! is_file( $source . $place[1] ) || ( isset( $place[2] ) && count( (array) file( $source . $place[1] ) ) < (int) $place[2] ) ) {
					$missing[] = $place[0];
				}
			}
		}

		$this->assertSame( array(), $missing );
		$this->assertGreaterThanOrEqual( 8, $named );
	}
}
