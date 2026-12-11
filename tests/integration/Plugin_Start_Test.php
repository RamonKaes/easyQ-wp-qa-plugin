<?php
/**
 * Tests for what the plugin hooks in when it starts, by the kind of request.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Network_Removal_Screen;
use EasyQ\Blocks\Block_Context;
use EasyQ\CLI\Command;
use EasyQ\Frontend\Router;
use EasyQ\Plugin;
use EasyQ\Uninstaller;
use WP_CLI;

require_once __DIR__ . '/seams/class-cli-progress-bar.php';
require_once __DIR__ . '/seams/class-wp-cli.php';
require_once __DIR__ . '/seams/wp-cli-utils.php';

/**
 * The plugin starts once more inside the test, as a request of the front end, of the admin
 * area and of the command line, and the tests read from the hooks of WordPress which screens
 * and commands that request got.
 *
 * @covers \EasyQ\Plugin
 */
final class Plugin_Start_Test extends Test_Case {

	/**
	 * Router the plugin registered when it was loaded.
	 *
	 * @var Router
	 */
	private Router $router;

	public function set_up(): void {
		parent::set_up();
		$this->router = Block_Context::router();
		WP_CLI::reset();
	}

	public function tear_down(): void {
		Uninstaller::stop_removal();
		// The start sets a router of its own; the hooks of the test go back with the test, so
		// the router hooked when the plugin was loaded must come back too.
		Block_Context::set_router( $this->router );
		parent::tear_down();
	}

	/**
	 * Returns the classes of the admin screens of easyQ that have a method on a hook, with the hooks.
	 *
	 * Each hook is named with the method on it (`load-users.php Users_Screen::add_notice`): a screen
	 * may hang two methods on one hook, as core hangs several callbacks on `load-users.php`, and a
	 * screen started twice shows as the same hook and method twice (F-475).
	 *
	 * @return array<class-string, string[]>
	 */
	private static function hooked_screens(): array {
		global $wp_filter;
		$screens = array();
		foreach ( $wp_filter as $name => $hook ) {
			foreach ( $hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$object = is_array( $callback['function'] ) ? $callback['function'][0] : null;
					if ( is_object( $object ) && str_starts_with( $object::class, 'EasyQ\\Admin\\' ) ) {
						$screens[ $object::class ][] = $name . ' ' . ( is_string( $callback['function'][1] ?? null ) ? $callback['function'][1] : '' );
					}
				}
			}
		}
		ksort( $screens );

		return $screens;
	}

	/**
	 * Returns the screens the plugin has: every class of the admin area that hooks itself in.
	 *
	 * @return array<int, class-string>
	 */
	private static function screens(): array {
		$screens = array_values( array_filter( self::admin_classes(), static fn ( string $screen ): bool => str_ends_with( $screen, '_Screen' ) ) );
		sort( $screens );

		return $screens;
	}

	public function test_a_request_of_the_admin_area_gets_every_screen_and_no_other_request_gets_one(): void {
		$this->assertFalse( is_admin() );
		$this->assertSame( array(), self::hooked_screens(), 'The tests start as a request of the front end.' );

		( new Plugin() )->register();
		$this->assertSame( array(), self::hooked_screens(), 'A request of the front end loads no screen.' );

		set_current_screen( 'dashboard' );
		$this->assertTrue( is_admin() );
		( new Plugin() )->register();

		$hooked   = self::hooked_screens();
		$expected = self::screens();
		$this->assertCount( 12, $expected );
		if ( ! is_multisite() ) {
			// The removal of a network has its screen in the network admin only.
			$this->assertArrayNotHasKey( Network_Removal_Screen::class, $hooked );
			$expected = array_values( array_diff( $expected, array( Network_Removal_Screen::class ) ) );
		} else {
			$this->assertSame( array( 'network_admin_menu add_menu' ), $hooked[ Network_Removal_Screen::class ] );
		}
		$this->assertSame( $expected, array_keys( $hooked ) );
		// Each screen is hooked once, not once for every start.
		foreach ( $hooked as $screen => $hooks ) {
			$this->assertSame( array_values( array_unique( $hooks ) ), $hooks, $screen );
		}
	}

	/**
	 * @group ms-required
	 */
	public function test_during_a_removal_the_admin_area_gets_the_screen_of_the_removal_and_nothing_else(): void {
		global $wp_filter;
		$count = static function () use ( &$wp_filter ): int {
			$total = 0;
			foreach ( $wp_filter as $hook ) {
				foreach ( $hook->callbacks as $callbacks ) {
					$total += count( $callbacks );
				}
			}
			return $total;
		};
		Uninstaller::start_removal();
		$this->assertTrue( Uninstaller::removing() );

		// Outside the admin area the plugin is off, as if it were deactivated.
		$before = $count();
		( new Plugin() )->register();
		$this->assertSame( $before, $count() );

		// In the admin area the removal must be able to go on and to be stopped.
		set_current_screen( 'dashboard' );
		( new Plugin() )->register();
		$this->assertSame( array( Network_Removal_Screen::class => array( 'network_admin_menu add_menu' ) ), self::hooked_screens() );
		$this->assertSame( $before + 1, $count() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_command_is_added_on_the_command_line_only(): void {
		$this->assertFalse( defined( 'WP_CLI' ) );
		( new Plugin() )->register();
		$this->assertSame( array(), WP_CLI::$commands, 'A request of a browser adds no command.' );

		define( 'WP_CLI', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant of WP-CLI, in a process of its own.
		( new Plugin() )->register();
		$this->assertSame( array( 'easyq' => Command::class ), WP_CLI::$commands );
	}
}
