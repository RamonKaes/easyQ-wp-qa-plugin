<?php
/**
 * Tests that the screens of easyQ follow the design of core's admin screens.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Services;
use EasyQ\Settings\Fields;

/**
 * @coversNothing
 */
final class Admin_Design_Test extends Test_Case {

	/**
	 * Renders every screen of the easyQ menu and every tab of the settings, as wp-admin/admin.php does.
	 *
	 * @return array<string, string> HTML by page and query.
	 */
	private function screens(): array {
		global $submenu, $menu, $_registered_pages;

		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		$question = $this->ask( $this->user(), 'A question listed on the screens' );
		$this->answer( $this->user(), $question );
		$this->assertIsInt( Services::categories()->create( null, 'A category of the screens' ) );

		wp_set_current_user( $this->administrator() );
		set_current_screen( 'dashboard' );
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh admin menu for the test.
		$submenu           = array();
		$menu              = array();
		$_registered_pages = array();
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		foreach ( array( 'Dashboard', 'Posts', 'Categories', 'Points', 'User_Fields', 'Email_Templates', 'Settings', 'Tools' ) as $name ) {
			$class = 'EasyQ\\Admin\\' . $name . '_Screen';
			( new $class() )->register();
		}
		do_action( 'admin_menu' );

		$requests = array();
		foreach ( (array) ( $submenu['easyq'] ?? array() ) as $entry ) {
			$requests[] = array( (string) $entry[2], array() );
		}
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$requests[] = array( 'easyq-settings', array( 'tab' => $tab ) );
		}

		$pagenow = $GLOBALS['pagenow'] ?? null;
		$html    = array();
		foreach ( $requests as [ $page, $get ] ) {
			$_GET = $get;
			$hook = (string) get_plugin_page_hookname( $page, 'easyq' );
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets them for a plugin page.
			$GLOBALS['plugin_page'] = $page;
			$GLOBALS['pagenow']     = 'admin.php';
			$GLOBALS['title']       = null;
			// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
			set_current_screen( $hook );
			do_action( 'load-' . $hook ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The hook of core's admin screens (wp-admin/admin.php).
			ob_start();
			do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The page hook of core (wp-admin/admin.php).
			$html[ $page . ( array() === $get ? '' : '?' . http_build_query( $get ) ) ] = (string) ob_get_clean();
		}
		$_GET = array();
		unset( $GLOBALS['plugin_page'], $GLOBALS['title'] );
		$GLOBALS['pagenow'] = $pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored as it was.

		$this->assertGreaterThanOrEqual( 17, count( $html ) );

		return $html;
	}

	public function test_each_screen_has_at_most_one_primary_button(): void {
		// "Each layout should contain a single prominently-placed primary button" (the Button of
		// @wordpress/components); core's screens have one, the button that saves (e.g. options.php).
		$crowded = array();
		foreach ( $this->screens() as $screen => $html ) {
			if ( substr_count( $html, 'button-primary' ) > 1 ) {
				$crowded[] = $screen;
			}
		}

		$this->assertSame( array(), $crowded );
	}
}
