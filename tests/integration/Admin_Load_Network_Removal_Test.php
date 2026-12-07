<?php
/**
 * Tests for the screen of a removal that was started and has not finished.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Network_Removal_Screen;
use EasyQ\Uninstaller;

/**
 * @covers \EasyQ\Admin\Network_Removal_Screen
 * @group ms-required
 */
final class Admin_Load_Network_Removal_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( $this->administrator() );
		set_current_screen( 'plugins_page_easyq-remove-data-network' );
	}

	public function tear_down(): void {
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Renders the screen as a request without an action shows it.
	 *
	 * @return string
	 */
	private function render(): string {
		$screen = new Network_Removal_Screen();
		$screen->load();
		ob_start();
		$screen->render();

		return (string) ob_get_clean();
	}

	public function test_a_removal_left_before_the_last_site_offers_to_go_on_and_to_stop(): void {
		$this->activate_network_wide();
		$this->assertNotSame( array(), Uninstaller::remaining_sites() );
		Uninstaller::start_removal();

		// Opened again from the menu, with sites still to do.
		$html = $this->render();

		$this->assertStringContainsString( '<p>The removal has stopped before the last site. It goes on where it stopped.</p>', $html );
		$this->assertSame( 1, preg_match( '/<a class="button button-primary" href="([^"]+)">Go On<\/a>/', $html, $link ) );
		$url = html_entity_decode( $link[1] );
		$this->assertStringContainsString( 'page=' . Network_Removal_Screen::PAGE, $url );
		$this->assertStringContainsString( 'action=step', $url );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( 1, wp_verify_nonce( $query['_wpnonce'] ?? '', 'easyq-remove-data' ) );
		$this->assertStringContainsString( 'value="stop"', $html );
		$this->assertStringNotContainsString( 'All done!', $html );
		$this->assertStringNotContainsString( 'value="start"', $html );
		$this->assertTrue( Uninstaller::removing(), 'Looking at the screen changes nothing.' );
	}

	public function test_the_screen_says_that_the_removal_was_stopped(): void {
		$this->assertStringNotContainsString( 'The removal has stopped.', $this->render() );

		$_GET['stopped'] = '1';
		$html            = $this->render();

		$this->assertStringContainsString( '<div class="notice notice-success is-dismissible"><p>The removal has stopped. The Q&amp;A area is on again.</p></div>', $html );
		$this->assertStringContainsString( 'name="action" value="start"', $html );
	}
}
