<?php
/**
 * Tests for the removal of the data of a network before the plugin is deleted.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Network_Removal_Screen;
use EasyQ\Blocks\Block_Context;
use EasyQ\Database\Installer;
use EasyQ\Database\Schema;
use EasyQ\Plugin;
use EasyQ\Settings\Options;
use EasyQ\Uninstaller;

/**
 * @covers \EasyQ\Admin\Network_Removal_Screen
 * @covers \EasyQ\Uninstaller
 * @group ms-required
 */
final class Network_Removal_Test extends Test_Case {

	/**
	 * Router the plugin registered when it was loaded.
	 *
	 * @var \EasyQ\Frontend\Router
	 */
	private \EasyQ\Frontend\Router $router;

	public function set_up(): void {
		parent::set_up();
		$this->router = Block_Context::router();
	}

	public function tear_down(): void {
		unset( $_REQUEST['action'], $_REQUEST['_wpnonce'], $_GET['_wpnonce'], $_POST['_wpnonce'] );
		// Plugin::register() sets a router of its own; the hooks of the test go back with
		// tear_down(), so the router hooked when the plugin was loaded must come back too, or
		// later tests read a route their requests never set.
		Block_Context::set_router( $this->router );
		parent::tear_down();
	}

	/**
	 * Creates sites with easyQ installed.
	 *
	 * @param int  $count     Number of sites.
	 * @param bool $opted_in  Whether they asked for their data to be removed.
	 * @return int[] Site IDs.
	 */
	private function sites( int $count, bool $opted_in ): array {
		$sites = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$site_id = self::factory()->blog->create();
			switch_to_blog( $site_id );
			Installer::install_site();
			if ( $opted_in ) {
				update_option( Options::option_name( 'general' ), array( 'delete_data_on_uninstall' => true ) );
			}
			restore_current_blog();
			$sites[] = $site_id;
		}

		return $sites;
	}

	/**
	 * Tells whether the tables of easyQ of a site exist.
	 *
	 * @param int $site_id Site ID.
	 * @return bool
	 */
	private function has_tables( int $site_id ): bool {
		global $wpdb;

		return $this->table_exists( Schema::table_names( $wpdb->get_blog_prefix( $site_id ) )[0] );
	}

	/**
	 * Lets redirects end the request in a test.
	 */
	private function stop_at_redirects(): void {
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . (string) $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test only.
			}
		);
	}

	public function test_the_removal_goes_five_sites_a_request_and_the_uninstall_does_only_the_rest(): void {
		$this->activate_network_wide();
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'easyq_points', 10 );
		$this->signup( 'stays' );
		// The main site, installed with the tests, keeps its data; the new sites asked to lose it.
		$before  = Uninstaller::remaining_sites();
		$removed = $this->sites( 7, true );
		$sites   = Uninstaller::remaining_sites();
		$this->assertContains( get_main_site_id(), $before );
		$this->assertCount( count( $before ) + 7, $sites );

		// The main site keeps its data, but not what deactivation removes: easyQ is off from now on.
		switch_to_blog( get_main_site_id() );
		wp_schedule_event( time(), 'daily', \EasyQ\Privacy\IP_Retention::CRON_HOOK );
		update_option( \EasyQ\Newsletter\Newsletter::RUN_OPTION, array( 'after' => 0 ) );
		update_option( \EasyQ\Frontend\Router::RULES_OPTION, 'hash' );
		restore_current_blog();

		Uninstaller::start_removal();
		$this->assertTrue( Uninstaller::removing() );

		$first = Uninstaller::remove_next_sites();
		$this->assertSame( array_slice( $sites, 0, Uninstaller::SITES_PER_STEP ), $first );
		foreach ( $removed as $site_id ) {
			$this->assertSame( ! in_array( $site_id, $first, true ), $this->has_tables( $site_id ), "Site $site_id." );
		}
		$this->assertSame( array_slice( $sites, Uninstaller::SITES_PER_STEP ), Uninstaller::remaining_sites( (int) Uninstaller::removal()['after'] ) );
		switch_to_blog( get_main_site_id() );
		$this->assertFalse( wp_next_scheduled( \EasyQ\Privacy\IP_Retention::CRON_HOOK ) );
		$this->assertFalse( get_option( \EasyQ\Newsletter\Newsletter::RUN_OPTION ) );
		$this->assertFalse( get_option( \EasyQ\Frontend\Router::RULES_OPTION ) );
		restore_current_blog();

		// The uninstall visits only the sites the removal has not done, each once.
		$switches = did_action( 'switch_blog' );
		Uninstaller::run();
		$this->assertSame( 2 * ( count( $sites ) - Uninstaller::SITES_PER_STEP ), did_action( 'switch_blog' ) - $switches );
		foreach ( $removed as $site_id ) {
			$this->assertFalse( $this->has_tables( $site_id ), "Site $site_id." );
		}
		$this->assertTrue( $this->has_tables( get_main_site_id() ), 'The main site keeps its data.' );
		$this->assertFalse( Uninstaller::removing(), 'The uninstall ends the removal.' );
		// The main site, done by the removal, kept its data, and with it the meta of the network
		// and the input of the sign-ups.
		$this->assertSame( '10', get_user_meta( $user_id, 'easyq_points', true ) );
		$this->assertArrayHasKey( 'easyq_registration', (array) $this->signup_meta( 'stays' ) );
	}

	/**
	 * Adds a sign-up whose meta carries the input of easyQ, as `Registration::add_signup_meta()` adds it.
	 *
	 * @param string $login Login.
	 */
	private function signup( string $login ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The sign-ups of core, in a test.
			$wpdb->signups,
			array(
				'user_login'     => $login,
				'user_email'     => "$login@example.org",
				'registered'     => current_time( 'mysql', true ),
				'activation_key' => md5( $login ),
				'meta'           => maybe_serialize(
					array(
						'lang'               => 'en',
						'easyq_registration' => array( 'fields' => array( 1 => 'Lovelace Ltd' ) ),
					)
				),
			)
		);
	}

	/**
	 * Returns the meta of the sign-up of a login.
	 *
	 * @param string $login Login.
	 * @return mixed
	 */
	private function signup_meta( string $login ): mixed {
		global $wpdb;

		return maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT meta FROM %i WHERE user_login = %s', $wpdb->signups, $login ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The sign-ups of core, in a test.
	}

	public function test_the_uninstall_after_a_finished_removal_visits_no_site(): void {
		$this->activate_network_wide();
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'easyq_points', 10 );
		$this->signup( 'gone' );
		// Every site asks to lose its data, those installed with the tests too.
		foreach ( Uninstaller::remaining_sites() as $site_id ) {
			switch_to_blog( $site_id );
			update_option( Options::option_name( 'general' ), array( 'delete_data_on_uninstall' => true ) );
			restore_current_blog();
		}
		$this->sites( 2, true );
		$this->assertLessThanOrEqual( Uninstaller::SITES_PER_STEP, count( Uninstaller::remaining_sites() ) );

		Uninstaller::start_removal();
		$this->assertCount( count( Uninstaller::remaining_sites() ), Uninstaller::remove_next_sites() );
		$this->assertSame( array(), Uninstaller::remove_next_sites() );
		$this->assertSame( array(), Uninstaller::remaining_sites( (int) Uninstaller::removal()['after'] ) );

		$switches = did_action( 'switch_blog' );
		Uninstaller::run();
		$this->assertSame( 0, did_action( 'switch_blog' ) - $switches );
		// Every site asked to lose its data, so the meta of the network goes too, and the input
		// easyQ added to the sign-ups of the network, which core keeps (F-417).
		$this->assertSame( '', get_user_meta( $user_id, 'easyq_points', true ) );
		$this->assertSame( array( 'lang' => 'en' ), $this->signup_meta( 'gone' ) );
	}

	public function test_while_the_data_is_removed_easyq_is_off_and_installs_nothing(): void {
		$this->activate_network_wide();
		list( $site_id ) = $this->sites( 1, true );
		Uninstaller::start_removal();
		Uninstaller::remove_next_sites();
		Uninstaller::remove_next_sites();
		$this->assertFalse( $this->has_tables( $site_id ) );

		// A visit of the site does not install the tables again.
		switch_to_blog( $site_id );
		Installer::maybe_upgrade();
		restore_current_blog();
		$this->assertFalse( $this->has_tables( $site_id ) );
		$this->assertNotContains( $site_id, Installer::installed_sites() );

		// Nor does a new site of the network.
		$new = self::factory()->blog->create();
		$this->assertFalse( $this->has_tables( $new ) );

		// The plugin hooks nothing but its installer, as if it were deactivated.
		global $wp_filter;
		$count  = static function () use ( &$wp_filter ): int {
			$total = 0;
			foreach ( $wp_filter as $hook ) {
				foreach ( $hook->callbacks as $callbacks ) {
					$total += count( $callbacks );
				}
			}
			return $total;
		};
		$before = $count();
		( new Plugin() )->register();
		$this->assertSame( $before, $count() );

		// Stopped, easyQ runs again: the site installs itself anew, empty.
		Uninstaller::stop_removal();
		switch_to_blog( $site_id );
		Installer::maybe_upgrade();
		restore_current_blog();
		$this->assertTrue( $this->has_tables( $site_id ) );
		( new Plugin() )->register();
		$this->assertGreaterThan( $before, $count() );
	}

	public function test_the_screen_is_for_those_who_may_delete_plugins(): void {
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh menu for the test.
		wp_set_current_user( $this->administrator() );
		( new Network_Removal_Screen() )->register();
		set_current_screen( 'plugins-network' );
		do_action( 'network_admin_menu' );

		$entries = array_column( (array) ( $submenu['plugins.php'] ?? array() ), 1, 2 );
		$this->assertSame( 'delete_plugins', $entries[ Network_Removal_Screen::PAGE ] ?? null );

		// The administrator of a site may not; core gives it on a network to super admins only.
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertFalse( user_can( $admin, Network_Removal_Screen::CAPABILITY ) );
		wp_set_current_user( $admin );
		$this->stop_at_redirects();
		$_REQUEST['action']   = 'start';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'easyq-remove-data' );
		try {
			( new Network_Removal_Screen() )->load();
			$this->fail( 'The removal started.' );
		} catch ( \WPDieException $e ) { // A redirect (RuntimeException) fails the test.
			unset( $e );
		}
		$this->assertFalse( Uninstaller::removing() );

		// Nor anyone without the nonce of the form.
		wp_set_current_user( $this->administrator() );
		$_REQUEST['_wpnonce'] = 'nope';
		try {
			( new Network_Removal_Screen() )->load();
			$this->fail( 'The removal started.' );
		} catch ( \WPDieException $e ) { // A redirect (RuntimeException) fails the test.
			unset( $e );
		}
		$this->assertFalse( Uninstaller::removing() );
	}

	public function test_the_screen_starts_steps_and_stops_the_removal(): void {
		$this->activate_network_wide();
		$before = count( Uninstaller::remaining_sites() );
		$sites  = $this->sites( 6, true );
		wp_set_current_user( $this->administrator() );
		$this->stop_at_redirects();
		set_current_screen( 'plugins_page_easyq-remove-data-network' );

		$render = static function ( Network_Removal_Screen $screen ): string {
			ob_start();
			$screen->render();
			return (string) ob_get_clean();
		};

		// Before the start: the form, and the number of sites.
		$html = $render( new Network_Removal_Screen() );
		$this->assertStringContainsString( 'name="action" value="start"', $html );
		$this->assertStringContainsString( 'Sites with tables of easyQ: ' . ( $before + 6 ) . '.', $html );

		$_REQUEST['action']   = 'start';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'easyq-remove-data' );
		try {
			( new Network_Removal_Screen() )->load();
			$this->fail( 'No redirect to the first step.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'action=step', $e->getMessage() );
		}
		$this->assertTrue( Uninstaller::removing() );

		// A step does five sites, lists them and goes on to the next ones on its own.
		$_REQUEST['action'] = 'step';
		$screen             = new Network_Removal_Screen();
		$screen->load();
		$html = $render( $screen );
		$this->assertSame( Uninstaller::SITES_PER_STEP, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'Next Sites', $html );
		$this->assertStringContainsString( 'location.href', $html );
		$this->assertStringNotContainsString( 'value="stop"', $html, 'A running step offers no stop.' );

		// The next step does the rest; the one after it has nothing left.
		$screen = new Network_Removal_Screen();
		$screen->load();
		$this->assertSame( $before + 6 - Uninstaller::SITES_PER_STEP, substr_count( $render( $screen ), '<li>' ) );
		$screen = new Network_Removal_Screen();
		$screen->load();
		$html = $render( $screen );
		$this->assertStringContainsString( 'All done!', $html );
		$this->assertStringContainsString( 'value="stop"', $html );
		foreach ( $sites as $site_id ) {
			$this->assertFalse( $this->has_tables( $site_id ), "Site $site_id." );
		}

		$_REQUEST['action'] = 'stop';
		try {
			( new Network_Removal_Screen() )->load();
			$this->fail( 'No redirect after the stop.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'stopped=1', $e->getMessage() );
		}
		$this->assertFalse( Uninstaller::removing() );
	}
}
