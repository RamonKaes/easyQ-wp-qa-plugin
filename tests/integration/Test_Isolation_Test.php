<?php
/**
 * Each test is a request of its own.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Lists;
use EasyQ\Frontend\Route;

/**
 * Holds that a test finds nothing of the test before it: the suites run in a random order
 * (`executionOrder` of the PHPUnit configurations), and what a request keeps in globals and
 * static properties is reset before every test (F-409, F-413).
 *
 * Not seen: what a test writes past the transaction of the test (tables it creates or drops
 * end the transaction), and state of core no test of this plugin touched yet.
 *
 * @coversNothing
 */
final class Test_Isolation_Test extends Test_Case {

	public function test_a_test_finds_nothing_of_the_request_before(): void {
		global $submenu, $title, $plugin_page;

		add_settings_error( 'easyq_points', 'left', 'Left by another test.' );
		$submenu     = array( 'easyq' => array( array( 'Left', 'read', 'easyq-left' ) ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- What a test of a screen leaves.
		$title       = 'Left'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As above.
		$plugin_page = 'easyq-left'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As above.
		set_current_screen( 'easyq_page_easyq-posts' );
		get_current_screen()?->add_help_tab(
			array(
				'id'      => 'left',
				'title'   => 'Left',
				'content' => 'Left',
			)
		);
		$_SERVER['REQUEST_URI'] = '/?easyq_route=question&easyq_edit=1';
		$_GET                   = array( 'easyq_edit' => '1' );
		$_COOKIE                = array( 'easyq_left' => '1' );
		Lists::store( 'left', array(), 0, 1, 10, 'easyq_page' );
		Block_Context::router()->set_current( new Route( 'account' ) );
		wp_installing( true );
		$this->assertTrue( Lists::main_list_is_empty() );

		self::new_request();

		$this->assertSame( array(), get_settings_errors( 'easyq_points' ) );
		$this->assertFalse( isset( $GLOBALS['submenu'] ) || isset( $GLOBALS['title'] ) || isset( $GLOBALS['plugin_page'] ) );
		$this->assertNull( get_current_screen() );
		set_current_screen( 'easyq_page_easyq-posts' );
		$this->assertNull( get_current_screen()?->get_help_tab( 'left' ) );
		$this->assertSame( '', $_SERVER['REQUEST_URI'] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared, not used.
		$this->assertSame( array(), $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Compared, not used.
		$this->assertSame( array(), $_COOKIE );
		$this->assertFalse( Lists::main_list_is_empty() );
		$this->assertNull( Lists::get( 'left' ) );
		$this->assertNull( Block_Context::router()->current() );
		$this->assertFalse( wp_installing() );
	}

	public function test_every_static_property_of_the_plugin_starts_at_its_default(): void {
		// The set is read from the plugin: every class under includes/ that keeps something for a request.
		$kept  = ( new \ReflectionClassConstant( Test_Case::class, 'KEPT_STATICS' ) )->getValue();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/includes', \FilesystemIterator::SKIP_DOTS ) );
		$found = array();
		foreach ( $files as $file ) {
			$source = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( 1 !== preg_match( '/^namespace ([\w\\\\]+);/m', $source, $space ) || 1 !== preg_match( '/^(?:final |abstract )*class (\w+)/m', $source, $name ) ) {
				continue;
			}
			$class = $space[1] . '\\' . $name[1];
			if ( 'EasyQ\Users\Avatar_Editor_Imagick' === $class && ! class_exists( \Imagick::class ) ) {
				continue;
			}
			$reflection = new \ReflectionClass( $class );
			foreach ( $reflection->getProperties( \ReflectionProperty::IS_STATIC ) as $property ) {
				if ( $property->getDeclaringClass()->getName() === $class ) {
					$found[] = $class . '::' . $property->getName();
				}
			}
		}
		$this->assertGreaterThanOrEqual( 15, count( $found ) );
		$this->assertSame( array(), array_diff( $kept, $found ), 'A kept property that is gone.' );

		// Loaded now, each is reset.
		self::new_request();
		foreach ( array_diff( $found, $kept ) as $property ) {
			list( $class, $name ) = explode( '::', $property );
			$reflection           = new \ReflectionProperty( $class, $name );
			$this->assertSame( ( new \ReflectionClass( $class ) )->getDefaultProperties()[ $name ] ?? null, $reflection->getValue(), $property );
		}
	}
}
