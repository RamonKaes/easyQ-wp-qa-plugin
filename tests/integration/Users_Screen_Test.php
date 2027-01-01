<?php
/**
 * Tests for the users list additions.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Users_Screen;
use EasyQ\Users\User_Status;
use EasyQ\Settings\Options;
use EasyQ\Users\Site_Meta;

/**
 * @covers \EasyQ\Admin\Users_Screen
 */
final class Users_Screen_Test extends Test_Case {

	/**
	 * Screen under test.
	 *
	 * @var Users_Screen
	 */
	private Users_Screen $screen;

	public function set_up(): void {
		parent::set_up();
		$this->screen = new Users_Screen();
		wp_set_current_user( $this->administrator() );
	}

	public function tear_down(): void {
		unset( $_GET[ Users_Screen::VIEW_ARG ], $_GET['easyq_done'], $_GET['easyq_count'], $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	public function test_adds_level_and_points_columns(): void {
		$user = self::factory()->user->create();
		Site_Meta::update( $user, User_Status::UNAPPROVED_META, 1 );

		$this->assertArrayHasKey( 'easyq_points', $this->screen->columns( array() ) );
		$this->assertSame( '100', $this->screen->column_value( '', 'easyq_points', $user ) );
		$this->assertSame( 'Registered user, awaiting approval', $this->screen->column_value( '', 'easyq_level', $user ) );
		User_Status::block( \EasyQ\Actor::system(), $user );
		$this->assertSame( 'Registered user, awaiting approval, blocked', $this->screen->column_value( '', 'easyq_level', $user ) );
		$this->assertSame( 'other', $this->screen->column_value( 'other', 'email', $user ) );
	}

	/**
	 * Sends the form of the users list as the browser sends it: a GET request to `users.php`
	 * with the action, the users, the nonce and the referer field, and returns the address
	 * the screen redirects to, or null if it let the request go on to core.
	 *
	 * @param string       $action Bulk action.
	 * @param int[]        $users  Selected users.
	 * @param string|false $nonce  Nonce, or false for a form without one.
	 * @param bool         $below  Whether the action is chosen below the list (`action2`).
	 * @return string|null
	 */
	private function send_bulk_form( string $action, array $users, string|false $nonce, bool $below = false ): ?string {
		$_GET = array(
			'action'           => $below ? '-1' : $action,
			'action2'          => $below ? $action : '-1',
			'users'            => array_map( 'strval', $users ),
			'_wp_http_referer' => '/wp-admin/users.php?orderby=login',
		);
		if ( false !== $nonce ) {
			$_GET['_wpnonce'] = $nonce;
		}
		$_REQUEST                = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builds the request of the test.
		$_SERVER['HTTP_REFERER'] = admin_url( 'users.php?orderby=login' );

		$redirect = static function ( string $location ): never {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Carries the address back to the test, not to output.
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			$this->screen->handle_bulk_request();
			return null;
		} catch ( \RuntimeException $redirected ) {
			return $redirected->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $redirect );
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * A moderator approves, blocks and unblocks one user from the row of the user: each action is
	 * the bulk action for that user, sent as core's row action "Remove", so the handler of the
	 * bulk actions carries it out with the nonce of the list.
	 */
	public function test_the_row_of_a_user_offers_what_the_moderator_may_do_with_them(): void {
		$waiting = self::factory()->user->create();
		$plain   = self::factory()->user->create();
		$blocked = self::factory()->user->create();
		$staff   = self::factory()->user->create();
		Site_Meta::update( $waiting, User_Status::UNAPPROVED_META, 1 );
		User_Status::block( \EasyQ\Actor::system(), $blocked );
		\EasyQ\Services::user_levels()->set_level( new \EasyQ\Actor( get_current_user_id() ), $staff, \EasyQ\Users\Levels::MODERATOR );
		$offered = fn ( int $user_id ): array => array_values( array_filter( array_keys( (array) $this->screen->row_actions( array( 'edit' => 'Edit' ), get_userdata( $user_id ) ) ), static fn ( string $key ): bool => str_starts_with( $key, 'easyq_' ) ) );

		$this->assertSame( array( 'easyq_approve', 'easyq_block' ), $offered( $waiting ) );
		$this->assertSame( array( 'easyq_block' ), $offered( $plain ) );
		$this->assertSame( array( 'easyq_unblock' ), $offered( $blocked ), 'A blocked user is not approved, as on the profile.' );
		$this->assertSame( array(), $offered( $staff ), 'Moderators are not blocked.' );
		$this->assertSame( array(), $offered( get_current_user_id() ), 'Never oneself.' );
		$this->assertSame( array( 'edit' => 'Edit' ), array_slice( (array) $this->screen->row_actions( array( 'edit' => 'Edit' ), get_userdata( $waiting ) ), 0, 1 ), 'After the actions of core.' );
		$this->assertSame( 'other', $this->screen->row_actions( 'other', get_userdata( $waiting ) ) );
		$this->assertSame( array(), $this->screen->row_actions( array(), 'no user' ) );
		$this->screen->register();
		$this->assertSame( 10, has_filter( 'user_row_actions', array( $this->screen, 'row_actions' ) ) );

		// The link is the request the handler of the bulk actions takes.
		$link = (string) $this->screen->row_actions( array(), get_userdata( $waiting ) )['easyq_approve'];
		$this->assertStringContainsString( '>Approve for Q&amp;A</a>', $link );
		$this->assertSame( 1, preg_match( '/href="([^"]+)"/', $link, $match ) );
		parse_str( (string) wp_parse_url( html_entity_decode( $match[1] ), PHP_URL_QUERY ), $query );
		$this->assertSame( array( (string) $waiting ), $query['users'] );
		$this->assertSame( 1, wp_verify_nonce( $query['_wpnonce'], 'bulk-users' ) );
		$redirect = $this->send_bulk_form( $query['action'], array_map( 'intval', $query['users'] ), $query['_wpnonce'] );
		$this->assertStringContainsString( 'easyq_done=easyq_approve', (string) $redirect );
		$this->assertStringContainsString( 'easyq_count=1', (string) $redirect );
		$this->assertFalse( User_Status::awaits_approval( $waiting ) );

		// Someone who does not moderate gets the row of core.
		wp_set_current_user( (int) $this->user( 'author' )->user_id );
		$this->assertSame( array(), $offered( $plain ) );
	}

	public function test_the_number_of_users_who_wait_is_told_to_those_who_can_approve_them(): void {
		$this->assertSame( 0, Users_Screen::awaiting_count() );
		foreach ( self::factory()->user->create_many( 2 ) as $user ) {
			Site_Meta::update( $user, User_Status::UNAPPROVED_META, 1 );
		}
		User_Status::block( \EasyQ\Actor::system(), self::factory()->user->create() );

		$this->assertSame( 2, Users_Screen::awaiting_count() );
		$this->assertStringEndsWith( 'users.php?easyq_status=unapproved', Users_Screen::awaiting_url() );
		// The view the address opens is the one the list offers.
		$this->assertStringContainsString( esc_url( Users_Screen::awaiting_url() ), (string) ( $this->screen->views( array() )['easyq_unapproved'] ?? '' ) );
		// An editor moderates posts but cannot open the users screen of core.
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertFalse( current_user_can( 'list_users' ) );
		$this->assertSame( 0, Users_Screen::awaiting_count() );
		wp_set_current_user( (int) $this->user( 'subscriber' )->user_id );
		$this->assertSame( 0, Users_Screen::awaiting_count() );
	}

	public function test_no_notice_for_an_action_that_is_not_ours(): void {
		$_GET['easyq_done']  = 'delete';
		$_GET['easyq_count'] = '2';
		ob_start();
		$this->screen->notice();

		$this->assertSame( '', ob_get_clean() );
	}

	public function test_bulk_actions_approve_and_block_on_the_request_of_the_form(): void {
		$users = self::factory()->user->create_many( 2 );
		foreach ( $users as $user ) {
			Site_Meta::update( $user, User_Status::UNAPPROVED_META, 1 );
		}

		$redirect = $this->send_bulk_form( 'easyq_approve', $users, wp_create_nonce( 'bulk-users' ) );
		$this->send_bulk_form( 'easyq_block', array( $users[0] ), wp_create_nonce( 'bulk-users' ) );

		$this->assertStringContainsString( 'easyq_count=2', (string) $redirect );
		$this->assertStringContainsString( 'orderby=login', (string) $redirect );
		$this->assertStringNotContainsString( '_wpnonce', (string) $redirect );
		$this->assertFalse( User_Status::awaits_approval( $users[1] ) );
		$this->assertTrue( User_Status::is_blocked( $users[0] ) );
		// The actions of core go on to core.
		$this->assertNull( $this->send_bulk_form( 'delete', $users, wp_create_nonce( 'bulk-users' ) ) );
	}

	public function test_the_bulk_action_below_the_list_counts_as_the_one_above(): void {
		$user = self::factory()->user->create();

		$redirect = $this->send_bulk_form( 'easyq_block', array( $user ), wp_create_nonce( 'bulk-users' ), true );

		$this->assertStringContainsString( 'easyq_count=1', (string) $redirect );
		$this->assertTrue( User_Status::is_blocked( $user ) );
	}

	public function test_views_and_query_stay_as_core_made_them_for_users_who_do_not_moderate(): void {
		User_Status::block( \EasyQ\Actor::system(), self::factory()->user->create() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$_GET[ Users_Screen::VIEW_ARG ] = 'blocked';

		$this->assertSame( array( 'all' => 'All' ), $this->screen->views( array( 'all' => 'All' ) ) );
		$this->assertSame( array( 'number' => 20 ), $this->screen->list_query_args( array( 'number' => 20 ) ) );
	}

	public function test_bulk_actions_need_the_nonce_of_the_users_list(): void {
		// A crafted link, e.g. users.php?action=easyq_block&users[]=5, must not change anything.
		$user = self::factory()->user->create();

		foreach ( array( false, 'invalid' ) as $nonce ) {
			try {
				$this->send_bulk_form( 'easyq_block', array( $user ), $nonce );
				$this->fail( 'A bulk action ran without the nonce of the users list.' );
			} catch ( \WPDieException $refused ) {
				$this->assertFalse( User_Status::is_blocked( $user ) );
			}
		}
	}

	public function test_only_moderators_get_and_use_bulk_actions(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( self::factory()->user->create() );

		$this->assertSame( array(), $this->screen->bulk_actions( array() ) );
		try {
			$this->send_bulk_form( 'easyq_block', array( $user ), wp_create_nonce( 'bulk-users' ) );
			$this->fail( 'A subscriber ran a bulk action.' );
		} catch ( \WPDieException $refused ) {
			$this->assertFalse( User_Status::is_blocked( $user ) );
		}
	}

	public function test_bulk_actions_change_only_users_the_moderator_may_moderate_and_never_themselves(): void {
		$moderator = (int) $this->user( 'editor' )->user_id;
		$admin     = $this->administrator();
		$user      = self::factory()->user->create();

		// As on the profile page of Question2Answer: users below the level of the moderator (F-218).
		$count = $this->screen->perform( 'easyq_block', array( $moderator, $admin ), new \EasyQ\Actor( $moderator ) );

		$this->assertSame( 0, $count, 'Not themselves, nor a higher level.' );
		$this->assertFalse( User_Status::is_blocked( $admin ) );
		$this->assertSame( 1, $this->screen->perform( 'easyq_block', array( $admin, $user ), new \EasyQ\Actor( $admin ) ) );
		$this->assertTrue( User_Status::is_blocked( $user ) );
		$this->assertFalse( User_Status::is_blocked( $admin ) );
	}

	public function test_bulk_block_skips_moderators_and_counts_changes_only(): void {
		$admin     = $this->administrator();
		$moderator = self::factory()->user->create();
		\EasyQ\Services::user_levels()->set_level( new \EasyQ\Actor( $admin ), $moderator, \EasyQ\Users\Levels::MODERATOR );
		$user    = self::factory()->user->create();
		$blocked = self::factory()->user->create();
		User_Status::block( new \EasyQ\Actor( $admin ), $blocked );

		$this->assertSame( 1, $this->screen->perform( 'easyq_block', array( $moderator, $user, $blocked ), new \EasyQ\Actor( $admin ) ) );
		$this->assertFalse( User_Status::is_blocked( $moderator ) );
		$this->assertTrue( User_Status::is_blocked( $user ) );
	}

	public function test_views_and_query_filter(): void {
		$blocked = self::factory()->user->create();
		User_Status::block( \EasyQ\Actor::system(), $blocked );

		$views = $this->screen->views( array() );
		$this->assertArrayHasKey( 'easyq_blocked', $views );
		$this->assertArrayNotHasKey( 'easyq_unapproved', $views );

		Options::update( 'spam', array( 'moderate_users' => true ) );
		$waiting = array( self::factory()->user->create(), self::factory()->user->create() );
		foreach ( $waiting as $user_id ) {
			Site_Meta::update( $user_id, User_Status::UNAPPROVED_META, 1 );
		}
		set_current_screen( 'users' );
		add_filter( 'users_list_table_query_args', array( $this->screen, 'list_query_args' ) );

		foreach ( array(
			'blocked'    => array( $blocked ),
			'unapproved' => $waiting,
		) as $view => $expected ) {
			$_GET[ Users_Screen::VIEW_ARG ] = $view;

			// The list core builds shows the view only.
			$table = _get_list_table( 'WP_Users_List_Table', array( 'screen' => 'users' ) );
			$table->prepare_items();
			$ids = array_map( 'intval', array_keys( $table->items ) );
			sort( $ids );
			$this->assertSame( $expected, $ids, $view );

			// The counts of both views stay their own while one is selected.
			$views = $this->screen->views( array() );
			$this->assertStringContainsString( '<span class="count">(1)</span>', $views['easyq_blocked'], $view );
			$this->assertStringContainsString( '<span class="count">(2)</span>', $views['easyq_unapproved'], $view );
		}

		remove_filter( 'users_list_table_query_args', array( $this->screen, 'list_query_args' ) );
	}

	public function test_the_blocked_view_lists_users_of_the_network_who_are_not_members(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Users who are no members of the site exist on a network only.' );
		}
		$member    = self::factory()->user->create();
		$visitor   = self::factory()->user->create();
		$elsewhere = self::factory()->user->create();
		remove_user_from_blog( $visitor, get_current_blog_id() );
		remove_user_from_blog( $elsewhere, get_current_blog_id() );
		$this->assertFalse( is_user_member_of_blog( $visitor ) );
		// A profile of the Q&A area is blocked from the frontend, also of a user of the network.
		User_Status::block( \EasyQ\Actor::system(), $member );
		User_Status::block( \EasyQ\Actor::system(), $visitor );
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		User_Status::block( \EasyQ\Actor::system(), $elsewhere );
		restore_current_blog();

		set_current_screen( 'users' );
		add_filter( 'users_list_table_query_args', array( $this->screen, 'list_query_args' ) );
		$_GET[ Users_Screen::VIEW_ARG ] = 'blocked';
		$table                          = _get_list_table( 'WP_Users_List_Table', array( 'screen' => 'users' ) );
		$table->prepare_items();
		remove_filter( 'users_list_table_query_args', array( $this->screen, 'list_query_args' ) );
		$ids = array_map( 'intval', array_keys( $table->items ) );
		sort( $ids );

		$this->assertSame( array( $member, $visitor ), $ids, 'Blocked on this site, not on another.' );
		$this->assertStringContainsString( '<span class="count">(2)</span>', $this->screen->views( array() )['easyq_blocked'] );

		// The other views stay with the members of the site, as core lists them.
		$_GET[ Users_Screen::VIEW_ARG ] = 'unapproved';
		$this->assertArrayNotHasKey( 'blog_id', (array) $this->screen->list_query_args( array() ) );
	}

	public function test_shows_a_notice_after_bulk_actions(): void {
		$_GET['easyq_done']  = 'easyq_block';
		$_GET['easyq_count'] = '3';

		ob_start();
		$this->screen->notice();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '3 users blocked.', $html );
	}

	public function test_the_notice_of_a_bulk_action_is_shown_on_the_users_screen_only(): void {
		// Core prints the messages of its bulk actions in `wp-admin/users.php` alone; a link with
		// `easyq_done` showed "42 users blocked." on the dashboard (F-450).
		$this->screen->register();
		$_GET['easyq_done']  = 'easyq_block';
		$_GET['easyq_count'] = '42';
		$notices             = static function (): string {
			ob_start();
			do_action( 'admin_notices' );
			return (string) ob_get_clean();
		};

		set_current_screen( 'dashboard' );
		$this->assertStringNotContainsString( '42 users blocked.', $notices() );

		// Nor on the users screen of the network, which offers none of these actions.
		set_current_screen( 'users-network' );
		$this->assertTrue( is_network_admin() );
		do_action( 'load-users.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The hook of core's users list (wp-admin/admin.php).
		$this->assertStringNotContainsString( '42 users blocked.', $notices() );

		set_current_screen( 'users' );
		do_action( 'load-users.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The hook of core's users list (wp-admin/admin.php).
		$this->assertStringContainsString( '42 users blocked.', $notices() );
	}
}
