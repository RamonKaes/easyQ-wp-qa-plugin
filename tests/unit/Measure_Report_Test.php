<?php
/**
 * Tests that the measurement of a large site can be red.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The measurement (`tests/measure/measure.sh`) runs by hand in an instance of its own, not in this suite.
 * What this suite holds is the half that decides between green and red: `tests/measure/report.py` reads what
 * was sent and what the probe saw, and a request over a limit, an error of the server, a request the probe
 * missed and a route without a sample each end the run with a finding.
 *
 * @coversNothing
 */
final class Measure_Report_Test extends TestCase {

	/**
	 * Runs the report over a measurement.
	 *
	 * @param string[]                         $answers  Lines of the requests sent: number, status, name.
	 * @param array<int, array<string, mixed>> $measured What the probe saw, keyed by the number of the request.
	 * @param string[]|null                    $kept     Lines of the exceptions: name, limit of rows, reason; null for no file.
	 * @param bool                             $full     Whether the run measured every request.
	 * @return array{int, string} Exit code and output.
	 */
	private function report( array $answers, array $measured, ?array $kept = null, bool $full = false ): array {
		// The report is a Python script. The container of wp-env, where the coverage job runs this suite a
		// second time, has no Python; the host and the unit job of the CI have, and there these tests run.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Asks the shell whether the interpreter is there.
		exec( 'command -v python3 2>/dev/null', $found, $missing );
		if ( 0 !== $missing ) {
			$this->markTestSkipped( 'There is no python3 here to run the report of the measurement.' );
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions -- Two files of the test in a folder of its own, removed below; this suite runs without WordPress.
		$folder = sys_get_temp_dir() . '/easyq-measure-' . bin2hex( random_bytes( 6 ) );
		mkdir( $folder );
		file_put_contents( "$folder/answers.tsv", implode( "\n", $answers ) . "\n" );
		$lines = '';
		foreach ( $measured as $number => $row ) {
			$lines .= json_encode(
				$row + array(
					'name'    => (string) $number,
					'queries' => 20,
					'rows'    => 500,
					'scanned' => 100,
					'seconds' => 0.1,
					'slowest' => array( array( 12.5, 'SELECT 1' ) ),
				)
			) . "\n";
		}
		file_put_contents( "$folder/measured.jsonl", $lines );
		$more = '';
		if ( null !== $kept ) {
			file_put_contents( "$folder/kept.tsv", "# The requests that may read more.\n\n" . implode( "\n", $kept ) . "\n" );
			$more = ' ' . escapeshellarg( "$folder/kept.tsv" ) . ( $full ? ' full' : '' );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The report of the measurement is a script.
		exec( 'python3 ' . escapeshellarg( __DIR__ . '/../measure/report.py' ) . ' ' . escapeshellarg( "$folder/answers.tsv" ) . ' ' . escapeshellarg( "$folder/measured.jsonl" ) . ' 20000 150' . $more . ' 2>&1', $output, $exit );

		unlink( "$folder/answers.tsv" );
		if ( null !== $kept ) {
			unlink( "$folder/kept.tsv" );
		}
		unlink( "$folder/measured.jsonl" );
		rmdir( $folder );
		// phpcs:enable

		return array( $exit, implode( "\n", $output ) );
	}

	public function test_a_measurement_within_the_limits_is_green(): void {
		list( $exit, $output ) = $this->report(
			array( "1\t200\tpage questions\tguest", "2\t403\trest /posts (guest)\tguest", "3\t403\trest /posts (member)\tmember", "4\t302\tpage account\tguest" ),
			array(
				1 => array( 'rows' => 20000 ),
				2 => array( 'queries' => 150 ),
				3 => array(),
				4 => array(),
			)
		);

		$this->assertSame( 0, $exit, $output );
		$this->assertStringContainsString( '4 requests measured, 0 of them kept over the limit, findings: 0', $output );
	}

	/**
	 * Data: one thing wrong in a measurement, and what the finding says.
	 *
	 * @return array<string, array{string, array<string, mixed>|null, string}>
	 */
	public static function findings(): array {
		return array(
			'too many rows'              => array( '200', array( 'rows' => 20001 ), 'page questions: 20001 rows read, limit 20000; slowest 12.5 ms: SELECT 1' ),
			'too many queries'           => array( '200', array( 'queries' => 151 ), 'page questions: 151 queries, limit 150' ),
			'an error of the server'     => array( '500', array(), 'page questions: HTTP 500' ),
			'a request the probe missed' => array( '200', null, 'page questions: the probe did not see the request (HTTP 200)' ),
			'a route without a sample'   => array( '000', null, 'page questions: no sample for this route, it was not measured' ),
		);
	}

	/**
	 * @dataProvider findings
	 *
	 * @param string                    $status  HTTP status of the request.
	 * @param array<string, mixed>|null $seen    What the probe saw of it, null for nothing.
	 * @param string                    $finding What the report says.
	 */
	public function test_what_is_wrong_ends_the_run_with_a_finding( string $status, ?array $seen, string $finding ): void {
		list( $exit, $output ) = $this->report(
			array( "1\t200\tpage home", "2\t$status\tpage questions" ),
			array( 1 => array() ) + ( null === $seen ? array() : array( 2 => $seen ) )
		);

		$this->assertSame( 1, $exit, $output );
		$this->assertStringContainsString( "FINDING $finding", $output );
		$this->assertStringContainsString( 'findings: 1', $output );
	}

	/**
	 * A refusal is cheap and stays under every limit, so it would pass as measured: a member or an
	 * administrator who is sent to the sign-in has lost the session.
	 *
	 * @testWith ["302", "admin"]
	 *           ["301", "admin"]
	 *           ["401", "member"]
	 *
	 * @param string $status HTTP status of the request.
	 * @param string $who    Who asked.
	 */
	public function test_a_signed_in_request_that_is_sent_to_the_sign_in_is_a_finding( string $status, string $who ): void {
		list( $exit, $output ) = $this->report(
			array( "1\t200\tpage home\tguest", "2\t$status\tpage updates\t$who" ),
			array(
				1 => array(),
				2 => array(),
			)
		);

		$this->assertSame( 1, $exit, $output );
		$this->assertStringContainsString( "FINDING page updates: HTTP $status for a request of $who", $output );
	}

	public function test_the_run_tells_the_report_who_asked(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A script of the repository, without WordPress.
		$script = (string) file_get_contents( __DIR__ . '/../measure/measure.sh' );
		$this->assertStringContainsString( '"$name" "$who" >> "$L/answers.tsv"', $script );
	}

	public function test_a_measurement_without_a_request_is_red(): void {
		list( $exit, $output ) = $this->report( array(), array() );

		$this->assertSame( 1, $exit, $output );
		$this->assertStringContainsString( '0 requests measured, 0 of them kept over the limit, findings: 0', $output );
	}

	public function test_a_kept_request_may_read_up_to_its_own_limit_and_no_other_request_more(): void {
		$answers  = array( "1\t200\tpage questions deep", "2\t200\tpage questions" );
		$kept     = array( "page questions deep\t30000\tAn offset reads the rows it skips, as in core." );
		$measured = static fn ( int $deep, int $first ): array => array(
			1 => array( 'rows' => $deep ),
			2 => array( 'rows' => $first ),
		);

		list( $exit, $output ) = $this->report( $answers, $measured( 30000, 500 ), $kept, true );
		$this->assertSame( 0, $exit, $output );
		$this->assertStringContainsString( '2 requests measured, 1 of them kept over the limit, findings: 0', $output );

		// A new outlier of the kept request is a finding, against its own limit.
		list( $exit, $output ) = $this->report( $answers, $measured( 30001, 500 ), $kept, true );
		$this->assertSame( 1, $exit, $output );
		$this->assertStringContainsString( 'FINDING page questions deep: 30001 rows read, limit 30000; slowest', $output );

		// The exception of one request is none for another.
		list( $exit, $output ) = $this->report( $answers, $measured( 30000, 20001 ), $kept, true );
		$this->assertSame( 1, $exit, $output );
		$this->assertStringContainsString( 'FINDING page questions: 20001 rows read, limit 20000', $output );
		$this->assertStringContainsString( 'findings: 1', $output );
	}

	/**
	 * Data: an exception that is not in order, whether the run measured every request, and what the finding says.
	 *
	 * @return array<string, array{string[], bool, string}>
	 */
	public static function exceptions(): array {
		return array(
			'no longer needed'       => array( array( "page questions\t30000\tOnce it read more." ), false, 'page questions: kept with a limit of 30000 rows, but it reads 500, within the limit 20000 of every request' ),
			'without a reason'       => array( array( "page questions deep\t30000\t " ), false, 'page questions deep: kept without a reason' ),
			'without a reason field' => array( array( "page questions deep\t30000" ), false, 'page questions deep: kept without a reason' ),
			'without a limit'        => array( array( "page questions deep\t\tAn offset." ), false, 'page questions deep: kept without a limit of its own above 20000' ),
			'a limit that is none'   => array( array( "page questions deep\t20000\tAn offset." ), false, 'page questions deep: kept without a limit of its own above 20000' ),
			'twice'                  => array( array( "page questions deep\t30000\tAn offset.", "page questions deep\t90000\tAn offset." ), false, 'page questions deep: kept twice' ),
			'for no request'         => array( array( "page questions deep\t30000\tAn offset.", "page that is gone\t30000\tOnce there was one." ), true, 'page that is gone: kept, but no request has this name' ),
		);
	}

	/**
	 * @dataProvider exceptions
	 *
	 * @param string[] $kept    Lines of the exceptions.
	 * @param bool     $full    Whether the run measured every request.
	 * @param string   $finding What the report says.
	 */
	public function test_an_exception_that_is_not_in_order_is_a_finding( array $kept, bool $full, string $finding ): void {
		list( $exit, $output ) = $this->report(
			array( "1\t200\tpage questions deep", "2\t200\tpage questions" ),
			array(
				1 => array( 'rows' => 25000 ),
				2 => array( 'rows' => 500 ),
			),
			$kept,
			$full
		);

		$this->assertSame( 1, $exit, $output );
		$this->assertStringContainsString( "FINDING $finding", $output );
	}

	public function test_a_run_of_some_requests_does_not_miss_the_exceptions_of_the_others(): void {
		list( $exit, $output ) = $this->report(
			array( "1\t200\tpage questions" ),
			array( 1 => array() ),
			array( "page questions deep\t30000\tAn offset reads the rows it skips, as in core." )
		);

		$this->assertSame( 0, $exit, $output );
	}

	public function test_the_exceptions_of_the_measurement_are_in_order_and_the_run_reads_them(): void {
		$script = implode( '', (array) file( __DIR__ . '/../measure/measure.sh' ) );
		$lines  = array_values( array_filter( (array) file( __DIR__ . '/../measure/kept.tsv', FILE_IGNORE_NEW_LINES ), static fn ( string $line ): bool => '' !== trim( $line ) && ! str_starts_with( $line, '#' ) ) );
		$this->assertNotEmpty( $lines );

		// Every exception as a request of a full run, at its limit: none is out of order, each has a reason of some length.
		$answers  = array();
		$measured = array();
		foreach ( $lines as $number => $line ) {
			$parts = explode( "\t", $line );
			$this->assertCount( 3, $parts, $line );
			$this->assertGreaterThan( 30, strlen( $parts[2] ), $line );
			$answers[]               = ( $number + 1 ) . "\t200\t" . $parts[0];
			$measured[ $number + 1 ] = array( 'rows' => (int) $parts[1] );
		}
		list( $exit, $output ) = $this->report( $answers, $measured, $lines, true );
		$this->assertSame( 0, $exit, $output );
		$this->assertStringContainsString( count( $lines ) . ' of them kept over the limit, findings: 0', $output );

		// The run hands them to the report, and says when it measured every request.
		$this->assertStringContainsString( 'tests/measure/kept.tsv', $script );
		$this->assertSame( 1, preg_match( '/report\.py .*"\$KEPT" "\$scope"/', $script ) );
		$this->assertStringContainsString( 'scope=full', $script );
		$this->assertStringContainsString( '[[ -n "${ONLY:-}" ]] && scope=some', $script, 'The exceptions are checked against every request only when every request was measured.' );
	}

	public function test_the_measurement_keeps_away_from_the_other_sites(): void {
		$config = json_decode( implode( '', (array) file( __DIR__ . '/../measure/wp-env.json' ) ), true );
		$script = implode( '', (array) file( __DIR__ . '/../measure/measure.sh' ) );

		$this->assertIsArray( $config );
		$this->assertSame( 8890, $config['port'], 'The development site is 8888 and the test site 8889.' );
		$this->assertFalse( $config['testsEnvironment'] );
		$this->assertSame( 0, preg_match( '/localhost:888[89]/', $script ), 'The measurement asks its own instance only.' );
		$calls = preg_grep( '/npx wp-env/', explode( "\n", $script ) );
		$this->assertNotEmpty( $calls );
		$this->assertSame( $calls, preg_grep( '/--config="\$CONFIG"/', (array) $calls ), 'Every call of wp-env names the instance of the measurement.' );
	}
}
