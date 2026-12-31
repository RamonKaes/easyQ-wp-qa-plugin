<?php
/**
 * Tests that the pipeline runs every check in full and fails when a check fails.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A check that is switched off turns no test red: `|| true` behind a command, a step that
 * may fail, a filter that leaves most of a suite out, a matrix without the oldest WordPress,
 * a run that passes when a test passes at the second try. The tests of the plugin cannot see
 * that, since they are what is switched off; this class reads the switches themselves.
 *
 * Does not see: a check that was never there, what an action does, the settings of the
 * repository on GitHub, and a command that runs but checks less than its name says.
 *
 * @coversNothing
 */
final class CI_Switches_Test extends TestCase {

	/**
	 * Reads a file of the repository.
	 *
	 * @param string $path Path from the root of the plugin.
	 * @return string
	 */
	private static function read( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the repository, without WordPress.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path );
	}

	/**
	 * The steps of a workflow that run a command, as the text after `run:`.
	 *
	 * @param string $workflow Text of the workflow.
	 * @return string[]
	 */
	private static function commands( string $workflow ): array {
		preg_match_all( '/^\s+- run: (.+)$/m', $workflow, $found );

		return $found[1];
	}

	public function test_the_checks_run_in_full(): void {
		$commands = array_count_values( self::commands( self::read( '.github/workflows/ci.yml' ) ) );
		ksort( $commands );

		// The number of jobs that run each check; a filter or `|| true` makes another command of it.
		$this->assertSame(
			array(
				'composer analyse'           => 1,
				'composer audit'             => 1,
				'composer lint'              => 1,
				'composer test:unit'         => 2,
				'npm audit --omit=dev'       => 1,
				'npm run lint:js'            => 1,
				'npm run lint:md'            => 1,
				'npm run lint:pkg-json'      => 1,
				'npm run test:e2e'           => 1,
				'npm run test:php'           => 2,
				'npm run test:php:multisite' => 1,
			),
			array_intersect_key(
				$commands,
				array_flip( array( 'composer lint', 'composer analyse', 'composer audit', 'npm audit --omit=dev', 'composer test:unit', 'npm run test:php', 'npm run test:php:multisite', 'npm run test:e2e', 'npm run lint:md', 'npm run lint:js', 'npm run lint:pkg-json' ) )
			)
		);
		foreach ( array_keys( $commands ) as $command ) {
			$this->assertDoesNotMatchRegularExpression( '/^(composer|npm run) (lint|analyse|audit|test)\S* .*(--filter|--group|--exclude-group|-g )/', $command, 'A check of the pipeline leaves nothing out.' );
		}
	}

	/**
	 * @dataProvider provide_workflows
	 *
	 * @param string $path Workflow.
	 */
	public function test_no_step_may_fail_unseen( string $path ): void {
		$workflow = self::read( $path );

		$this->assertStringNotContainsString( '|| true', $workflow );
		$this->assertStringNotContainsString( '|| :', $workflow );
		$this->assertStringNotContainsString( 'continue-on-error', $workflow );
		$this->assertStringNotContainsString( 'strict: false', $workflow );
		$this->assertGreaterThan( 0, substr_count( $workflow, 'strict: true' ), 'Plugin Check counts warnings as errors.' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function provide_workflows(): array {
		return array(
			'ci'      => array( '.github/workflows/ci.yml' ),
			'release' => array( '.github/workflows/release.yml' ),
		);
	}

	public function test_the_steps_that_decide_keep_their_outcome(): void {
		$ci = self::read( '.github/workflows/ci.yml' );

		// What changed decides which jobs run: anything but Markdown is code.
		$this->assertStringContainsString( "elif git diff --name-only \"\$BASE\" HEAD | grep -qv '\\.md\$'; then\n            code=true\n", $ci );
		// The coverage of the added lines ends with the status of its check; the one `exit 0` is the run without a base commit.
		$this->assertStringContainsString( "          exit \"\$status\"\n", $ci );
		$this->assertSame( 1, substr_count( $ci, 'exit 0' ) );

		// The oldest WordPress the plugin supports, on a single site, on a network and in the browser.
		$this->assertStringContainsString( "- { wp: '6.7', php: '8.2', multisite: false }", $ci );
		$this->assertStringContainsString( "- { wp: '6.7', php: '8.2', multisite: true }", $ci );
		$this->assertStringContainsString( "- { wp: '6.7', php: '8.2' }", $ci );

		// A release: each of its checks ends the run, and the draft waits for the tests of the commit.
		$release = self::read( '.github/workflows/release.yml' );
		$this->assertSame( substr_count( $release, '::error::' ), substr_count( $release, 'exit 1' ), 'Every error of the release ends it.' );
		$this->assertStringContainsString( 'needs: [plugin-check, tested]', $release );
		$this->assertStringContainsString( '--workflow ci.yml --commit "$GITHUB_SHA"', $release );
	}

	public function test_a_test_that_did_not_test_fails_the_run(): void {
		foreach ( array( 'phpunit.xml.dist', 'phpunit-multisite.xml.dist', 'phpunit-unit.xml.dist' ) as $path ) {
			$config = self::read( $path );
			foreach ( array( 'failOnRisky', 'failOnWarning', 'failOnIncomplete' ) as $switch ) {
				$this->assertStringContainsString( $switch . '="true"', $config, "$path $switch" );
			}
		}

		// In the browser: no second try that turns a run green, and no test left on `only`.
		$playwright = self::read( 'playwright.config.js' );
		$this->assertStringContainsString( 'failOnFlakyTests: !! process.env.CI', $playwright );
		$this->assertDoesNotMatchRegularExpression( '/\b(retries|forbidOnly)\s*:/', $playwright, 'The settings of @wordpress/scripts stay: two tries and no `only` in the CI.' );
	}

	public function test_every_file_with_tests_is_one_the_suites_find(): void {
		// The suites take `*Test.php` of one folder each and `*.spec.js` of another. A file with
		// tests under another name or in a folder below would run nowhere, and nothing would say so.
		$root  = dirname( __DIR__ );
		$lost  = array();
		$found = array(
			'php' => 0,
			'js'  => 0,
		);
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$path = substr( $file->getPathname(), strlen( $root ) + 1 );
			$type = $file->getExtension();
			if ( ! isset( $found[ $type ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the repository, without WordPress.
			$source = (string) file_get_contents( $file->getPathname() );
			$tests  = 'php' === $type ? '/^\s*public function test_\w+\(/m' : '/^\s*test(\.\w+)?\(\s*[\'"`]/m';
			if ( 1 !== preg_match( $tests, $source ) ) {
				continue;
			}
			++$found[ $type ];
			// Not a test: screenshots/screenshots.spec.js takes the pictures of readme.txt, run by hand.
			$fits = 'php' === $type ? '~^(integration|unit)/\w+Test\.php$~' : '~^(e2e/[\w-]+|screenshots/screenshots)\.spec\.js$~';
			if ( 1 !== preg_match( $fits, $path ) ) {
				$lost[] = $path;
			}
		}

		$this->assertSame( array(), $lost );
		// Measured on 2026-12-31: 148 files of PHP with tests, 27 specs.
		$this->assertGreaterThan( 140, $found['php'] );
		$this->assertGreaterThan( 25, $found['js'] );
		foreach ( array( 'phpunit.xml.dist', 'phpunit-multisite.xml.dist' ) as $config ) {
			$this->assertStringContainsString( '<directory suffix="Test.php">tests/integration</directory>', self::read( $config ) );
		}
		$this->assertStringContainsString( '<directory suffix="Test.php">tests/unit</directory>', self::read( 'phpunit-unit.xml.dist' ) );
	}
}
