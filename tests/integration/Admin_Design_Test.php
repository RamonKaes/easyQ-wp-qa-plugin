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
		$category = Services::categories()->create( null, 'A category of the screens' );
		$this->assertIsInt( $category );

		wp_set_current_user( $this->administrator() );
		set_current_screen( 'dashboard' );
		$saved = array( $submenu, $menu, $_registered_pages );
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh admin menu for the test.
		$submenu           = array();
		$menu              = array();
		$_registered_pages = array();
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		// The screens are read from the plugin, not listed here.
		$pages = array();
		foreach ( self::admin_classes() as $class ) {
			if ( defined( $class . '::PAGE' ) ) {
				// A class may bring a second page, as the points screen brings the user titles.
				$pages = array_merge( $pages, array_values( array_filter( ( new \ReflectionClass( $class ) )->getConstants(), 'is_string' ) ) );
				( new $class() )->register();
			}
		}
		do_action( 'admin_menu' );
		$listed = array_map( static fn ( array $entry ): string => (string) $entry[2], (array) ( $submenu['easyq'] ?? array() ) );
		$this->assertSame( array(), array_values( array_diff( $listed, $pages ) ), 'Every entry of the menu is a page of a screen class.' );
		$this->assertGreaterThanOrEqual( 8, count( $listed ) );

		$requests = array();
		foreach ( (array) ( $submenu['easyq'] ?? array() ) as $entry ) {
			$requests[] = array( (string) $entry[2], array() );
		}
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$requests[] = array( 'easyq-settings', array( 'tab' => $tab ) );
		}
		// The edit forms of the lists (F-437).
		$field      = Services::user_fields()->create( 'screens', 'A field of the screens', 0, null );
		$requests[] = array(
			'easyq-categories',
			array(
				'action'   => 'edit',
				'category' => (string) $category,
			),
		);
		$requests[] = array(
			'easyq-user-fields',
			array(
				'action' => 'edit',
				'field'  => (string) $field,
			),
		);
		$requests[] = array( 'easyq-email-templates', array( 'template' => 'flagged' ) );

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
		$GLOBALS['pagenow']                     = $pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored as it was.
		[ $submenu, $menu, $_registered_pages ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored as it was, for the tests after this one.

		$this->assertGreaterThanOrEqual( 17, count( $html ) );

		return $html;
	}

	public function test_no_id_is_printed_twice_on_a_screen(): void {
		// Core names a second nonce field of a screen after its form (`_wpnonce_add-tag`,
		// wp-admin/edit-tags.php), so every ID of the page is one element's (F-437).
		$twice = array();
		foreach ( $this->screens() as $screen => $html ) {
			preg_match_all( '/\sid=["\']([^"\']+)["\']/', $html, $ids );
			foreach ( array_count_values( $ids[1] ) as $id => $count ) {
				if ( $count > 1 ) {
					$twice[] = "$screen: $id ×$count";
				}
			}
		}

		$this->assertSame( array(), $twice );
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

	public function test_every_button_of_the_screens_is_labeled_in_title_case_as_core_labels_its_buttons(): void {
		// Core's buttons: "Save Changes" (submit_button()), "Update User" (wp-admin/user-edit.php),
		// "Download Export File" (export.php), "Send Request" (erase-personal-data.php).
		$small  = array( 'a', 'an', 'and', 'by', 'for', 'in', 'of', 'on', 'or', 'the', 'to' );
		$labels = array();
		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/includes/admin/*.php' ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
			$source = (string) file_get_contents( (string) $file );
			preg_match_all( "/(?:submit_button\\(\\s*|\\\$button\\(\\s*'[a-z]+',\\s*|render_action\\(\\s*\\\$name,\\s*'[a-z]+',\\s*)__\\(\\s*'([^']+)'/", $source, $matches );
			preg_match_all( "/class=\"button[^\"]*\"[^>]*>%\\d\\\$s<\\/a>',[^;]*?esc_html__\\(\\s*'([^']+)'/", $source, $links );
			foreach ( array_merge( $matches[1], $links[1] ) as $label ) {
				$labels[ $label ] = basename( (string) $file );
			}
		}
		$this->assertGreaterThanOrEqual( 18, count( $labels ) );

		$lower = array();
		foreach ( $labels as $label => $file ) {
			foreach ( explode( ' ', $label ) as $position => $word ) {
				if ( ( 0 === $position || ! in_array( $word, $small, true ) ) && 1 === preg_match( '/^[a-z]/', $word ) ) {
					$lower[] = $file . ': ' . $label;
					break;
				}
			}
		}

		$this->assertSame( array(), $lower );
	}

	public function test_the_result_of_a_newsletter_action_is_a_dismissible_notice_of_its_kind(): void {
		// Results of an action are success or error and can be dismissed, as wp-admin/edit-comments.php
		// and edit-tags.php show them (`'dismissible' => true`).
		require_once ABSPATH . 'wp-admin/includes/template.php';
		wp_set_current_user( $this->administrator() );
		$render = static function ( string $result ): string {
			$_GET             = array(
				'tab'              => 'newsletter',
				'easyq_newsletter' => $result,
			);
			$GLOBALS['title'] = 'Settings'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it for a plugin page.
			ob_start();
			( new \EasyQ\Admin\Settings_Screen() )->render();
			$_GET = array();
			unset( $GLOBALS['title'] );

			return (string) ob_get_clean();
		};

		$this->assertStringContainsString( 'class="notice notice-success is-dismissible"', $render( 'tested' ) );
		set_transient( 'easyq_newsletter_error_' . get_current_user_id(), 'It failed.', MINUTE_IN_SECONDS );
		$html = $render( 'error' );
		$this->assertStringContainsString( 'class="notice notice-error is-dismissible"', $html );
		$this->assertStringContainsString( 'It failed.', $html );
	}
}
