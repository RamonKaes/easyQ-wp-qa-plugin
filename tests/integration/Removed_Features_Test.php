<?php
/**
 * Tests that the features removed in 1.1.0 stay removed.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

/**
 * The plugin takes over no job that WordPress controls itself or for which the admin uses a
 * plugin (owner's rule and decision of 2026-12-11, decision 92 of `docs/feature-mapping.md`).
 * Each test holds one removed feature: no callback of easyQ on the hooks of core it used.
 *
 * @coversNothing
 */
final class Removed_Features_Test extends Test_Case {

	public function test_easyq_leaves_the_login_and_the_registration_of_wordpress_unlimited(): void {
		foreach ( array( 'authenticate', 'wp_login_failed', 'after_signup_user', 'after_signup_site' ) as $hook ) {
			$this->assertSame( array(), self::callbacks_of_easyq( $hook ), $hook );
		}
		// The registration form keeps the fields and checks of easyQ, none of them a limit.
		$this->assertSame( array( 'EasyQ\\Users\\Blocked_Names::check_registration', 'EasyQ\\Users\\Registration::validate' ), self::callbacks_of_easyq( 'registration_errors' ) );
		$this->assertSame( array( 'EasyQ\\Users\\Blocked_Names::check_signup', 'EasyQ\\Users\\Registration::validate_signup' ), self::callbacks_of_easyq( 'wpmu_validate_user_signup' ) );
		$this->assertFalse( class_exists( 'EasyQ\\Limits\\Account_Limits' ) );
		$this->assertFalse( defined( 'EasyQ\\Limits\\Limits::LOGINS' ) );
		$this->assertFalse( defined( 'EasyQ\\Limits\\Limits::REGISTRATIONS' ) );
	}

	/**
	 * Returns the callbacks of easyQ on a hook as `Class::method`, sorted.
	 *
	 * @param string $hook Name of the hook.
	 * @return string[]
	 */
	private static function callbacks_of_easyq( string $hook ): array {
		global $wp_filter;

		$found = array();
		if ( ! isset( $wp_filter[ $hook ] ) ) {
			return $found;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if ( is_array( $function ) ) {
					$class = is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0];
					$name  = $class . '::' . (string) $function[1];
				} elseif ( $function instanceof \Closure ) {
					$reflection = new \ReflectionFunction( $function );
					$class      = (string) $reflection->getFileName();
					$name       = 'closure in ' . $class;
					$class      = str_starts_with( $class, \EasyQ\PLUGIN_DIR . '/includes/' ) ? 'EasyQ\\' : '';
				} else {
					$class = is_string( $function ) ? $function : '';
					$name  = $class;
				}
				if ( str_starts_with( ltrim( $class, '\\' ), 'EasyQ\\' ) ) {
					$found[] = $name;
				}
			}
		}
		sort( $found );

		return $found;
	}
}
