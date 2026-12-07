<?php
/**
 * Tests for what the admin screens show after a request and for their guards.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Admin\Categories_Screen;
use EasyQ\Admin\Dashboard_Screen;
use EasyQ\Admin\Email_Templates_Screen;
use EasyQ\Admin\Posts_Screen;
use EasyQ\Admin\Settings_Layout;
use EasyQ\Admin\Settings_Screen;
use EasyQ\Admin\User_Fields_Screen;
use EasyQ\Admin\User_Levels_Screen;
use EasyQ\Admin\Users_Screen;
use EasyQ\Services;
use EasyQ\Settings\Fields;
use EasyQ\Users\Levels;
use EasyQ\Users\User_Status;

/**
 * Opens each screen at the address its form redirected to and reads the notice, and runs
 * the guards of the screens that the menu keeps out of reach.
 *
 * @covers \EasyQ\Admin\Categories_Screen
 * @covers \EasyQ\Admin\Dashboard_Screen
 * @covers \EasyQ\Admin\Email_Templates_Screen
 * @covers \EasyQ\Admin\Posts_List_Table
 * @covers \EasyQ\Admin\Posts_Screen
 * @covers \EasyQ\Admin\Refusal
 * @covers \EasyQ\Admin\Settings_Layout
 * @covers \EasyQ\Admin\Settings_Screen
 * @covers \EasyQ\Admin\User_Fields_Screen
 * @covers \EasyQ\Admin\User_Levels_Screen
 * @covers \EasyQ\Admin\Users_Screen
 */
final class Admin_Load_Notices_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		wp_set_current_user( $this->administrator() );
	}

	public function tear_down(): void {
		global $title;
		$title    = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $_SERVER['HTTP_REFERER'] );

		parent::tear_down();
	}

	/**
	 * Renders a screen at an address.
	 *
	 * @param callable             $render Renders the screen.
	 * @param array<string, mixed> $query  Query arguments of the address.
	 * @param string               $page   Page of the screen; empty to keep the current screen.
	 * @return string
	 */
	private function render( callable $render, array $query = array(), string $page = '' ): string {
		global $title;
		$title    = 'Q&A'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		$_GET     = $query;
		$_REQUEST = $query;
		if ( '' !== $page ) {
			// The screen of the page, as `wp-admin/admin.php` sets it; core keeps the columns per screen.
			set_current_screen( 'easyq_page_' . $page );
		}

		ob_start();
		$render();

		return (string) ob_get_clean();
	}

	/**
	 * Returns the notice core prints for a message.
	 *
	 * @param string $text Message.
	 * @param string $type Type of the notice.
	 * @return string
	 */
	private static function notice( string $text, string $type = 'success' ): string {
		return '<div class="notice notice-' . $type . ' is-dismissible"><p>' . $text . '</p></div>';
	}

	/**
	 * Messages of the screens with a list and a form, by page and message key.
	 *
	 * @return array<string, array{class-string, string, string}>
	 */
	public static function provide_messages(): array {
		return array(
			'category added'     => array( Categories_Screen::class, 'added', 'Category added.' ),
			'category saved'     => array( Categories_Screen::class, 'saved', 'Category saved.' ),
			'category deleted'   => array( Categories_Screen::class, 'deleted', 'Category deleted.' ),
			'user field added'   => array( User_Fields_Screen::class, 'added', 'User field added.' ),
			'user field saved'   => array( User_Fields_Screen::class, 'saved', 'User field saved.' ),
			'user field deleted' => array( User_Fields_Screen::class, 'deleted', 'User field deleted.' ),
		);
	}

	/**
	 * @dataProvider provide_messages
	 *
	 * @param class-string $screen  Screen class.
	 * @param string       $message Message key of the address.
	 * @param string       $text    What the screen says.
	 */
	public function test_the_list_says_what_the_form_did( string $screen, string $message, string $text ): void {
		$render = array( new $screen(), 'render' );
		$this->assertIsCallable( $render );

		$this->assertStringContainsString( self::notice( $text ), $this->render( $render, array( 'message' => $message ), $screen::PAGE ) );
		// Each change has its own sentence, and an address without a message has none.
		$this->assertStringNotContainsString( 'is-dismissible', $this->render( $render, array(), $screen::PAGE ) );
	}

	public function test_the_email_template_says_that_it_was_reset_or_sent(): void {
		$render = array( new Email_Templates_Screen(), 'render' );
		$query  = array( 'template' => 'flagged' );

		$this->assertStringContainsString( self::notice( 'The default text is back.' ), $this->render( $render, $query + array( 'message' => 'reset' ), Email_Templates_Screen::PAGE ) );
		$this->assertStringContainsString( self::notice( 'The test email has been sent.' ), $this->render( $render, $query + array( 'message' => 'sent' ) ) );
		$this->assertStringNotContainsString( 'is-dismissible', $this->render( $render, $query ) );
	}

	public function test_the_posts_screen_says_that_an_address_was_blocked_or_unblocked(): void {
		$render = array( new Posts_Screen(), 'render' );
		$query  = array( 'ip' => '192.0.2.44' );

		// Nothing is counted for an address, so the sentence comes without a number of posts.
		$html = $this->render( $render, $query + array( 'easyq_did' => 'block' ), Posts_Screen::PAGE );
		$this->assertStringContainsString( self::notice( 'The IP address is blocked.' ), $html );
		$this->assertStringNotContainsString( 'notice-error', $html );
		$this->assertStringContainsString( self::notice( 'The IP address is no longer blocked.' ), $this->render( $render, $query + array( 'easyq_did' => 'unblock' ) ) );
	}

	public function test_the_empty_views_of_the_posts_list_say_what_is_not_there(): void {
		$render = array( new Posts_Screen(), 'render' );

		$this->assertStringContainsString( 'No posts are flagged.', $this->render( $render, array( 'view' => 'flagged' ), Posts_Screen::PAGE ) );
		$this->assertStringContainsString( 'No posts are hidden.', $this->render( $render, array( 'view' => 'hidden' ) ) );
		$this->assertStringNotContainsString( 'No posts found.', $this->render( $render, array( 'view' => 'hidden' ) ) );
	}

	public function test_the_view_of_closed_questions_offers_to_reopen_and_to_hide_them(): void {
		$question = $this->ask( $this->user(), 'A closed question in its view' );
		Services::post_service()->close_with_note( Actor::current(), $question, 'Answered elsewhere.' );

		$html = $this->render( array( new Posts_Screen(), 'render' ), array( 'view' => 'closed' ), Posts_Screen::PAGE );

		$this->assertStringContainsString( 'A closed question in its view', $html );
		$this->assertSame( 1, preg_match( '/<select name="action" id="bulk-action-selector-top">(.*?)<\/select>/s', $html, $select ) );
		preg_match_all( '/<option value="([a-z-]+)"/', $select[1], $options );
		$this->assertSame( array( 'hide', 'reopen' ), $options[1] );
	}

	public function test_the_newsletter_tab_says_that_sending_has_started(): void {
		$screen = new Settings_Screen();
		$screen->add_fields();
		$query = array( 'tab' => 'newsletter' );

		$this->assertStringContainsString( self::notice( 'The newsletter is being sent.' ), $this->render( array( $screen, 'render' ), $query + array( 'easyq_newsletter' => 'started' ) ) );
		$this->assertStringNotContainsString( 'is-dismissible', $this->render( array( $screen, 'render' ), $query ) );
	}

	public function test_a_settings_field_that_is_none_of_its_section_shows_nothing(): void {
		$screen = new Settings_Screen();
		$render = static function ( string $key ) use ( $screen ): string {
			ob_start();
			$screen->render_field(
				array(
					'section' => 'general',
					'key'     => $key,
				)
			);

			return (string) ob_get_clean();
		};

		$this->assertStringContainsString( 'name="easyq_settings_general[base_slug]"', $render( 'base_slug' ) );
		// A key of another section, as another plugin could register it for the page.
		$this->assertSame( '', $render( 'mailing_subject' ) );
	}

	public function test_a_section_without_a_layout_lists_every_field_in_one_section(): void {
		// The points have a screen of their own and no layout: nothing of them may get lost.
		$fields   = array_keys( Fields::section( 'points' ) );
		$sections = Settings_Layout::sections( 'points' );

		$this->assertNotSame( array(), $fields );
		$this->assertCount( 1, $sections );
		$this->assertSame( '', $sections[0]['title'] );
		$this->assertSame( '', $sections[0]['description'] );
		$this->assertSame( $fields, $sections[0]['rows'] );
	}

	public function test_the_level_screen_says_that_the_user_was_updated_and_shows_nothing_without_a_user(): void {
		$user   = self::factory()->user->create();
		$render = array( new User_Levels_Screen(), 'render' );

		$html = $this->render(
			$render,
			array(
				'user_id' => (string) $user,
				'updated' => '1',
			)
		);
		$this->assertStringContainsString( self::notice( 'User updated.' ), $html );
		$this->assertStringContainsString( 'name="easyq_level"', $html );
		$this->assertStringNotContainsString( 'is-dismissible', $this->render( $render, array( 'user_id' => (string) $user ) ) );

		// A user who does not exist, or no user at all: no form for nobody.
		$this->assertFalse( get_userdata( 999999 ) );
		$this->assertSame( '', $this->render( $render, array( 'user_id' => '999999' ) ) );
		$this->assertSame( '', $this->render( $render ) );
	}

	public function test_the_dashboard_shows_the_queues_to_moderators_only(): void {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		$this->ask( $this->user(), 'A question that waits', 'x', array(), null, true );
		$screen = new Dashboard_Screen();

		$html = $this->render( array( $screen, 'render_widget' ) );
		$this->assertStringContainsString( '1 post awaiting approval', $html );

		// The widget is added for moderators only; printed for anyone else, it keeps the queues to itself.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$html = $this->render( array( $screen, 'render_widget' ) );
		$this->assertStringContainsString( '<li>0 questions</li>', $html );
		$this->assertStringNotContainsString( 'awaiting approval', $html );
		$this->assertStringNotContainsString( 'waiting for moderators', $html );
		$this->assertStringNotContainsString( Posts_Screen::PAGE, $html );
	}

	public function test_the_bulk_action_unblock_of_the_users_list_unblocks(): void {
		$users = self::factory()->user->create_many( 2 );
		foreach ( $users as $user ) {
			User_Status::block( Actor::system(), $user );
		}
		$this->assertTrue( User_Status::is_blocked( $users[0] ) );

		$_GET                    = array(
			'action'           => 'easyq_unblock',
			'action2'          => '-1',
			'users'            => array( (string) $users[0] ),
			'_wpnonce'         => wp_create_nonce( 'bulk-users' ),
			'_wp_http_referer' => '/wp-admin/users.php',
		);
		$_REQUEST                = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builds the request of the test.
		$_SERVER['HTTP_REFERER'] = admin_url( 'users.php' );
		$redirect                = static function ( string $location ): never {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Carries the address back to the test, not to output.
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			( new Users_Screen() )->handle_bulk_request();
			$this->fail( 'The users list did not redirect.' );
		} catch ( \RuntimeException $redirected ) {
			$this->assertStringContainsString( 'easyq_done=easyq_unblock&easyq_count=1', $redirected->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}

		$this->assertFalse( User_Status::is_blocked( $users[0] ) );
		$this->assertTrue( User_Status::is_blocked( $users[1] ), 'Only the chosen user.' );
	}

	public function test_a_refused_change_never_goes_on_even_if_the_page_of_the_refusal_returns(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		// A handler of another plugin that prints the page and comes back, instead of ending the request.
		$shown   = array();
		$handler = static function () use ( &$shown ): \Closure {
			return static function ( $message, $title, $args ) use ( &$shown ): void {
				$shown[] = array( (string) $message, is_array( $args ) ? $args['response'] ?? null : $args );
			};
		};
		add_filter( 'wp_die_handler', $handler, 99 );
		$form     = array(
			'submit'      => 'Update User',
			'easyq_level' => (string) Levels::EXPERT,
			'_wpnonce'    => wp_create_nonce( 'easyq-user-level_' . $user ),
		);
		$_POST    = $form;
		$_REQUEST = array( 'user_id' => (string) $user ) + $form;

		try {
			( new User_Levels_Screen() )->load();
			$this->fail( 'The screen went on after its refusal.' );
		} catch ( \TypeError $stopped ) {
			$this->assertStringContainsString( 'never-returning', $stopped->getMessage() );
		} finally {
			remove_filter( 'wp_die_handler', $handler, 99 );
		}

		$this->assertSame( array( array( '<h1>You need a higher level of permission.</h1><p>Sorry, you are not allowed to edit this user.</p>', 403 ) ), $shown );
		$this->assertNull( Services::user_levels()->assigned_level( $user ) );
	}
}
