<?php
/**
 * Tests for confirmation, approval and blocking.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Settings\Options;
use EasyQ\Users\User_Status;
use EasyQ\Users\Site_Meta;

/**
 * @covers \EasyQ\Users\User_Status
 */
final class User_Status_Test extends Test_Case {

	public function test_existing_users_are_confirmed_and_need_no_approval(): void {
		$user = self::factory()->user->create();

		$this->assertTrue( User_Status::is_confirmed( $user ) );
		$this->assertFalse( User_Status::awaits_approval( $user ) );
		$this->assertFalse( User_Status::is_approved( $user ) );
		$this->assertFalse( User_Status::is_blocked( $user ) );
	}

	public function test_new_registrations_are_marked_according_to_the_settings(): void {
		Options::update( 'spam', array( 'moderate_users' => true ) );
		$user = self::factory()->user->create();

		do_action( 'register_new_user', $user );

		$this->assertFalse( User_Status::is_confirmed( $user ) );
		$this->assertTrue( User_Status::awaits_approval( $user ) );
	}

	/**
	 * A sign-up of a network waits for approval once it is activated (F-545): core fires
	 * `register_new_user` for the form of a single site only.
	 *
	 * @group ms-required
	 */
	public function test_an_activated_sign_up_of_a_network_waits_for_approval_on_the_main_site(): void {
		global $wpdb;
		add_filter( 'wp_mail_from', static fn (): string => 'wordpress@example.org' );
		$activate = static function ( string $login ) use ( $wpdb ): int {
			wpmu_signup_user( $login, "$login@example.org", array() );
			$key  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT activation_key FROM {$wpdb->signups} WHERE user_login = %s", $login ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The key core mails, in a test.
			$user = wpmu_activate_signup( $key );
			self::assertIsArray( $user );

			return (int) $user['user_id'];
		};

		$free = $activate( 'freesignup' );
		$this->assertFalse( User_Status::awaits_approval( $free ), 'Users need no approval on this site.' );

		Options::update(
			'spam',
			array(
				'moderate_users'      => true,
				'moderate_unapproved' => true,
			)
		);
		$user = $activate( 'waitingsignup' );
		$this->assertTrue( User_Status::awaits_approval( $user ) );
		$this->assertTrue( User_Status::is_confirmed( $user ), 'The activation by email confirmed the address.' );
		$this->assertSame( 'approve', \EasyQ\Services::permissions()->moderation_reason( new Actor( $user ) ) );

		// Activated while another site is the current one: the user waits on the main site.
		$other = self::factory()->blog->create();
		wpmu_signup_user( 'elsewhere', 'elsewhere@example.org', array() );
		$key = (string) $wpdb->get_var( $wpdb->prepare( "SELECT activation_key FROM {$wpdb->signups} WHERE user_login = %s", 'elsewhere' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The key core mails, in a test.
		switch_to_blog( $other );
		$elsewhere = wpmu_activate_signup( $key );
		restore_current_blog();
		$this->assertIsArray( $elsewhere );
		$this->assertTrue( User_Status::awaits_approval( (int) $elsewhere['user_id'] ) );

		// A value that is no ID, as another plugin may fire the action, marks nobody.
		( new User_Status() )->mark_activated_signup( 'none' );
		$this->assertFalse( User_Status::awaits_approval( $free ) );

		// With a site of their own core fires `wpmu_activate_blog`.
		do_action( 'wpmu_activate_blog', $other, $free, 'password', 'Title', array() );
		$this->assertTrue( User_Status::awaits_approval( $free ) );
	}

	public function test_an_account_another_plugin_creates_waits_for_approval_and_one_an_administrator_adds_does_not(): void {
		$create = static fn ( string $login ): int => (int) wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => wp_generate_password(),
				'user_email' => "$login@example.org",
			)
		);

		// Users need no approval: nobody waits.
		$this->assertFalse( User_Status::awaits_approval( $create( 'shopfree' ) ) );

		Options::update( 'spam', array( 'moderate_users' => true ) );
		// A shop or a membership plugin creates the account, for a visitor or a member.
		wp_set_current_user( 0 );
		$visitor = $create( 'shopvisitor' );
		$this->assertTrue( User_Status::awaits_approval( $visitor ) );
		$this->assertTrue( User_Status::is_confirmed( $visitor ), 'Only the form of the site asks to confirm the address.' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( User_Status::awaits_approval( $create( 'shopmember' ) ), 'An editor may not create users.' );

		// An administrator adds the user: on the users screen, or through the REST API of core.
		wp_set_current_user( $this->administrator() );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$this->assertFalse( User_Status::awaits_approval( $create( 'added' ) ) );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/users' );
		$request->set_body_params(
			array(
				'username' => 'addedbyrest',
				'email'    => 'addedbyrest@example.org',
				'password' => wp_generate_password(),
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		$this->assertFalse( User_Status::awaits_approval( (int) $response->get_data()['id'] ) );

		// The form of the site still marks its user, whoever is logged in.
		$form = self::factory()->user->create();
		do_action( 'register_new_user', $form );
		$this->assertTrue( User_Status::awaits_approval( $form ) );

		// A value that is no ID, as another plugin may fire the action, ends without an error.
		wp_set_current_user( 0 );
		( new User_Status() )->mark_created_user( 'none' );
		$this->assertTrue( User_Status::awaits_approval( $visitor ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_account_created_at_the_command_line_does_not_wait(): void {
		Options::update( 'spam', array( 'moderate_users' => true ) );
		wp_set_current_user( 0 );
		define( 'WP_CLI', true );

		$this->assertFalse( User_Status::awaits_approval( self::factory()->user->create() ) );
	}

	public function test_registrations_need_no_confirmation_if_disabled(): void {
		Options::update( 'spam', array( 'confirm_user_emails' => false ) );
		$user = self::factory()->user->create();

		do_action( 'register_new_user', $user );

		$this->assertTrue( User_Status::is_confirmed( $user ) );
	}

	public function test_setting_the_password_by_link_confirms_the_address(): void {
		$user = self::factory()->user->create_and_get();
		User_Status::unconfirm( $user->ID );

		do_action( 'after_password_reset', $user, 'new password' );

		$this->assertTrue( User_Status::is_confirmed( $user->ID ) );
		$this->assertContains( 'u_confirmed', $this->event_names() );
	}

	public function test_approving_blocking_and_unblocking(): void {
		$user = self::factory()->user->create();
		Site_Meta::update( $user, User_Status::UNAPPROVED_META, 1 );

		User_Status::approve( Actor::system(), $user );
		User_Status::block( Actor::system(), $user );
		User_Status::block( Actor::system(), $user );
		User_Status::unblock( Actor::system(), $user );

		$this->assertFalse( User_Status::awaits_approval( $user ) );
		$this->assertTrue( User_Status::is_approved( $user ) );
		$this->assertFalse( User_Status::is_blocked( $user ) );
		$this->assertSame( array( 'u_level', 'u_block', 'u_unblock' ), array_values( array_intersect( $this->event_names(), array( 'u_level', 'u_block', 'u_unblock' ) ) ) );
	}
}
