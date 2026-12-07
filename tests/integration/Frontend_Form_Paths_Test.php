<?php
/**
 * Tests for the forms without JavaScript that no other test sends, and for what the visitor
 * gets back after a form.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Frontend\Flash;
use EasyQ\Frontend\Form_Handler;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\URLs;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Notices\Notices;
use EasyQ\Posts\Post;
use EasyQ\REST\REST_Errors;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Site_Meta;
use EasyQ\Users\User_Status;
use EasyQ\Users\Visitor_Key;
use EasyQ\Util\Cookies;

/**
 * @covers \EasyQ\Frontend\Form_Handler
 */
final class Frontend_Form_Paths_Test extends REST_Test_Case {

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		add_filter( 'wp_mail_from', array( $this, 'mail_from' ) );
	}

	public function tear_down(): void {
		$_POST = array();
		unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
		unset( $_SERVER['HTTP_REFERER'], $_SERVER['HTTP_X_EASYQ_IN_PLACE'], $_GET[ Flash::QUERY_VAR ], $_REQUEST['_wp_http_referer'] );
		remove_filter( 'wp_mail_from', array( $this, 'mail_from' ) );
		Block_Context::router()->set_current( null );
		Newsletter::cancel();
		parent::tear_down();
	}

	/**
	 * Gives test mails a sender that PHPMailer accepts on localhost.
	 *
	 * @return string
	 */
	public function mail_from(): string {
		return 'wordpress@example.org';
	}

	/**
	 * Fills the request with a form, as the browser sends it from a page.
	 *
	 * @param string               $form   Form name.
	 * @param array<string, mixed> $fields Fields.
	 * @param string               $from   Address of the page the form is on; default the ask page.
	 */
	private function fill( string $form, array $fields, string $from = '' ): void {
		$_POST               = $fields;
		$_POST['easyq_form'] = $form;
		// The page of the form gives a visitor's browser its key before the nonce.
		Visitor_Key::ensure();
		$_POST['_easyq_nonce']   = wp_create_nonce( Form_Handler::nonce_action( $form, (int) ( $fields['easyq_post'] ?? 0 ), (string) ( $fields['easyq_action'] ?? '' ) ) );
		$_SERVER['HTTP_REFERER'] = '' === $from ? home_url( '/questions/ask/' ) : $from;
		// Each submission is a request of its own, which starts without a kept message.
		( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );
	}

	/**
	 * Submits a form.
	 *
	 * @param string               $form   Form name.
	 * @param array<string, mixed> $fields Fields.
	 * @param string               $from   Address of the page the form is on; default the ask page.
	 * @return string Redirect address after a success, or an empty string after a failure.
	 */
	private function submit( string $form, array $fields, string $from = '' ): string {
		$this->fill( $form, $fields, $from );

		$url = ( new Form_Handler() )->process();
		if ( null === $url ) {
			return '';
		}

		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$_GET[ Flash::QUERY_VAR ] = $query[ Flash::QUERY_VAR ] ?? '';

		return $url;
	}

	/**
	 * Runs the handler as `template_redirect` does and returns what the browser gets: the
	 * address of a redirect, or the JSON printed for a form sent in the background.
	 *
	 * @return array{redirect: string|null, status: int|null, body: string, ended: bool}
	 */
	private function handle(): array {
		$redirect = null;
		$status   = null;
		$stop     = static function ( $location, $code ) use ( &$redirect, &$status ): void {
			$redirect = (string) $location;
			$status   = (int) $code;
			throw new \RuntimeException( 'redirect' );
		};
		// `wp_send_json()` ends an Ajax request through `wp_die()`, which a test can catch; any
		// other request it ends with `die`.
		$dies = static function (): callable {
			return static function ( $message ): void {
				throw new \WPDieException( (string) $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stands in for the handler of the test suite, which throws the message as given.
			};
		};
		add_filter( 'wp_redirect', $stop, 10, 2 );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $dies, 20 );

		$ended = false;
		ob_start();
		try {
			( new Form_Handler() )->handle();
		} catch ( \RuntimeException | \WPDieException $e ) {
			$ended = true;
		} finally {
			$body = (string) ob_get_clean();
			remove_filter( 'wp_redirect', $stop, 10 );
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $dies, 20 );
		}

		return array(
			'redirect' => $redirect,
			'status'   => $status,
			'body'     => $body,
			'ended'    => $ended,
		);
	}

	public function test_a_page_without_a_form_is_left_to_its_template(): void {
		$_POST = array();
		Block_Context::router()->set_current( new Route( 'questions' ) );

		$answer = $this->handle();

		$this->assertFalse( $answer['ended'], 'The request goes on to the template.' );
		$this->assertNull( $answer['redirect'] );
		$this->assertSame( '', $answer['body'] );
		$this->assertNull( Flash::current() );
	}

	public function test_a_failed_form_whose_page_is_still_there_is_left_to_its_page(): void {
		$question = $this->ask( $this->user() );
		$this->login();
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$this->fill(
			'answer',
			array(
				'easyq_post' => (string) $question->id,
				'content'    => '',
			)
		);

		$answer = $this->handle();

		// The page shows the form again with the message; nothing is sent in its place.
		$this->assertFalse( $answer['ended'] );
		$this->assertNull( $answer['redirect'] );
		$this->assertSame( '', $answer['body'] );
		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
	}

	public function test_a_sent_form_redirects_to_the_page_of_its_post(): void {
		$this->login();
		$this->fill(
			'ask',
			array(
				'title'   => 'Where does the form send me afterwards?',
				'content' => 'Post, redirect, get.',
			)
		);

		$answer = $this->handle();

		global $wpdb;
		$id       = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE type = %s', \EasyQ\Database\Schema::table( 'posts' ), Post::QUESTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored row.
		$question = Services::posts()->find( $id );
		$this->assertInstanceOf( Post::class, $question );
		$this->assertSame( 'Where does the form send me afterwards?', $question->title );
		$this->assertTrue( $answer['ended'] );
		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'ask', URLs::question( $question ) ), $answer['redirect'] );
		// As `wp_safe_redirect()` by default.
		$this->assertSame( 302, $answer['status'] );
		$this->assertSame( '', $answer['body'] );
	}

	public function test_a_form_sent_in_the_background_gets_the_address_as_json(): void {
		$question = $this->ask( $this->user() );
		$this->login();
		$this->fill(
			'answer',
			array(
				'easyq_post' => (string) $question->id,
				'content'    => 'An answer sent without loading the page again.',
			)
		);
		$_SERVER['HTTP_X_EASYQ_IN_PLACE'] = '1';

		$answer = $this->handle();

		$this->assertTrue( $answer['ended'] );
		$this->assertNull( $answer['redirect'], 'The script loads the address itself.' );
		$data = json_decode( $answer['body'], true );
		$this->assertIsArray( $data );
		$this->assertSame( array( 'url' ), array_keys( $data ) );
		$answers = array_values( Services::posts()->children( $question->id ) );
		$this->assertCount( 1, $answers );
		$this->assertSame( 'An answer sent without loading the page again.', $answers[0]->content );
		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'answer', URLs::question( $question ) ) . '#easyq-post-' . $answers[0]->id, $data['url'] );
	}

	public function test_a_form_sent_in_the_background_never_gets_an_address_of_another_site(): void {
		$owner = get_userdata( $this->take_part( (int) $this->user()->user_id ) );
		$this->assertInstanceOf( \WP_User::class, $owner );
		$this->login();
		// The wall form returns to the page it came from, which the request names.
		$this->fill(
			'wall',
			array(
				'easyq_post' => (string) $owner->ID,
				'content'    => 'Hello from another site.',
			),
			'https://evil.example/phish'
		);
		$_SERVER['HTTP_X_EASYQ_IN_PLACE'] = '1';

		$answer = $this->handle();

		$data = json_decode( $answer['body'], true );
		$this->assertIsArray( $data );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( (string) $data['url'], PHP_URL_HOST ) );
		$this->assertStringNotContainsString( 'evil.example', $answer['body'] );
	}

	public function test_a_form_sent_in_the_background_whose_page_is_gone_gets_the_message_as_json(): void {
		$question = $this->ask( $this->user() );
		$this->login();
		Services::posts()->delete( $question->id );
		Services::posts()->forget( $question->id );
		$router = Block_Context::router();
		$router->set_current( $router->resolve( 'question', (string) $question->id, null ) );
		$this->assertSame( 'not_found', $router->current()?->name );
		$this->fill(
			'answer',
			array(
				'easyq_post' => (string) $question->id,
				'content'    => 'The answer I typed for a long time.',
			)
		);
		$_SERVER['HTTP_X_EASYQ_IN_PLACE'] = '1';

		$answer = $this->handle();

		$this->assertTrue( $answer['ended'] );
		$this->assertNull( $answer['redirect'] );
		$message = Flash::current()['message'] ?? '';
		$this->assertNotSame( '', $message );
		$this->assertSame( array( 'message' => $message ), json_decode( $answer['body'], true ) );
	}

	public function test_the_newsletter_is_confirmed_without_javascript(): void {
		Options::update(
			'newsletter',
			array(
				'mailing_enabled' => true,
				'mailing_subject' => 'News of the month',
				'mailing_body'    => 'Here is what happened.',
			)
		);
		$user = $this->login();
		$this->assertSame( 200, $this->request( 'POST', '/users/me', array( 'newsletter' => true ) )->get_status() );
		$mails = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertMatchesRegularExpression( '/key=([A-Za-z0-9]+)/', (string) end( $mails )['body'] );
		preg_match( '/key=([A-Za-z0-9]+)/', (string) end( $mails )['body'], $match );
		$this->assertSame( 'pending', Newsletter::state( $user ) );

		// The link of the email is opened by a browser that is not logged in.
		wp_set_current_user( 0 );
		$this->assertSame(
			'',
			$this->submit(
				'newsletter_confirm',
				array(
					'user' => (string) $user,
					'key'  => 'wrong',
				)
			)
		);
		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
		$this->assertSame( 'pending', Newsletter::state( $user ) );

		$url = $this->submit(
			'newsletter_confirm',
			array(
				'user' => (string) $user,
				'key'  => $match[1],
			)
		);

		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'newsletter_confirm', Routes::url( 'home' ) ), $url );
		$this->assertSame( 'Thank you! You will get the newsletter.', Flash::current()['message'] ?? null );
		$this->assertSame( 'confirmed', Newsletter::state( $user ) );
	}

	public function test_walls_are_written_on_and_cleared_without_javascript(): void {
		$owner = get_userdata( $this->take_part( (int) $this->user()->user_id ) );
		$this->assertInstanceOf( \WP_User::class, $owner );
		$other = get_userdata( $this->take_part( (int) $this->user()->user_id ) );
		$this->assertInstanceOf( \WP_User::class, $other );
		$author = $this->login();
		$page   = URLs::user( $owner ) . 'wall/';

		$url = $this->submit(
			'wall',
			array(
				'easyq_post' => (string) $owner->ID,
				'content'    => 'A post from the form of the wall.',
			),
			$page
		);

		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'wall', $page ), $url, 'Back on the wall.' );
		$this->assertSame( 'Your post is on the wall.', Flash::current()['message'] ?? null );
		$posts = Services::messages()->wall( $owner->ID, 1, 10 )['messages'];
		$this->assertCount( 1, $posts );
		$this->assertSame( $author, $posts[0]->from_user_id );
		$this->assertSame( 'A post from the form of the wall.', $posts[0]->content );
		$this->assertSame( array(), Services::messages()->wall( $other->ID, 1, 10 )['messages'], 'On the wall the form names.' );

		// The button names the wall and the post: the same post through another wall is not found.
		$this->assertSame(
			'',
			$this->submit(
				'wall_delete',
				array(
					'easyq_post'    => (string) $other->ID,
					'easyq_message' => (string) $posts[0]->id,
				),
				$page
			)
		);
		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
		$this->assertNotNull( Services::messages()->find( $posts[0]->id ) );

		// The button deletes for good, without the second request the REST API asks of a client.
		$url = $this->submit(
			'wall_delete',
			array(
				'easyq_post'    => (string) $owner->ID,
				'easyq_message' => (string) $posts[0]->id,
			),
			$page
		);

		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'wall_delete', $page ), $url );
		$this->assertSame( 'Deleted.', Flash::current()['message'] ?? null );
		$this->assertNull( Services::messages()->find( $posts[0]->id ) );
	}

	public function test_private_messages_are_sent_without_javascript(): void {
		Options::update(
			'users',
			array(
				'allow_private_messages' => true,
				'show_message_history'   => true,
			)
		);
		$to   = $this->take_part( (int) $this->user()->user_id );
		$from = $this->take_part( $this->login() );
		$page = Routes::url( 'message', $to );

		$url = $this->submit(
			'message',
			array(
				'to'      => (string) $to,
				'content' => 'A message from the form.',
			),
			$page
		);

		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'message', $page ), $url );
		$this->assertSame( 'Your message has been sent.', Flash::current()['message'] ?? null );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT from_user_id, to_user_id, content FROM %i WHERE to_user_id = %d', \EasyQ\Database\Schema::table( 'messages' ), $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored row.
		$this->assertSame(
			array(
				array(
					'from_user_id' => (string) $from,
					'to_user_id'   => (string) $to,
					'content'      => 'A message from the form.',
				),
			),
			$rows
		);
	}

	public function test_notices_are_dismissed_without_javascript(): void {
		Options::update(
			'users',
			array(
				'show_notice_welcome' => true,
				'notice_welcome'      => 'Welcome here',
			)
		);
		$user = $this->login();
		$this->assertSame( array( 'welcome' ), array_column( $this->data( $this->request( 'GET', '/notices' ) ), 'id' ) );
		$page = home_url( '/questions/' );

		// The button names its notice: one that does not exist is not dismissed.
		$this->assertSame( '', $this->submit( 'notice', array( 'easyq_notice' => 'other' ), $page ) );
		$this->assertSame( array( 'welcome' ), array_column( $this->data( $this->request( 'GET', '/notices' ) ), 'id' ) );

		$url = $this->submit( 'notice', array( 'easyq_notice' => 'welcome' ), $page );

		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'notice', $page ), $url );
		$this->assertSame( 'The notice was dismissed.', Flash::current()['message'] ?? null );
		$this->assertSame( array(), $this->data( $this->request( 'GET', '/notices' ) ) );
		$this->assertSame( '', Site_Meta::get( $user, Notices::WELCOME_META ) );
	}

	public function test_a_button_of_a_post_that_names_no_action_changes_nothing(): void {
		$question = $this->ask( $this->user() );
		wp_set_current_user( $this->administrator() );

		$url = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $question->id,
				'easyq_action' => 'explode',
				'note'         => 'What I typed.',
			)
		);

		$this->assertSame( '', $url );
		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
		$this->assertSame( REST_Errors::permission( 'level' )->get_error_message(), Flash::current()['message'] ?? '' );
		$this->assertNotSame( '', Flash::current()['message'] ?? '' );
		$this->assertSame( 'What I typed.', Flash::kept( 'action', 'note', $question->id ), 'What was typed stays.' );
		Services::posts()->forget( $question->id );
		$this->assertSame( Post::STATUS_NORMAL, $this->post( $question->id )->status() );
		$this->assertFalse( $this->post( $question->id )->is_closed() );
	}

	public function test_moderators_approve_and_unblock_users_without_javascript(): void {
		Options::update( 'spam', array( 'moderate_users' => true ) );
		$waiting = (int) $this->user()->user_id;
		Site_Meta::update( $waiting, User_Status::UNAPPROVED_META, 1 );
		$blocked   = (int) $this->user()->user_id;
		$moderator = $this->user( 'editor' );
		User_Status::block( $moderator, $blocked );
		$this->assertTrue( User_Status::awaits_approval( $waiting ) );
		$this->assertTrue( User_Status::is_blocked( $blocked ) );
		wp_set_current_user( (int) $moderator->user_id );

		// A button that names no action changes neither.
		foreach ( array( $waiting, $blocked ) as $user ) {
			$this->assertSame(
				'',
				$this->submit(
					'user_action',
					array(
						'easyq_post'   => (string) $user,
						'easyq_action' => 'promote',
					)
				)
			);
			$this->assertSame( REST_Errors::permission( 'level' )->get_error_message(), Flash::current()['message'] ?? '' );
		}
		$this->assertTrue( User_Status::awaits_approval( $waiting ) );
		$this->assertTrue( User_Status::is_blocked( $blocked ) );

		$this->assertNotSame(
			'',
			$this->submit(
				'user_action',
				array(
					'easyq_post'   => (string) $waiting,
					'easyq_action' => 'approve',
				)
			)
		);
		$this->assertSame( 'The user was updated.', Flash::current()['message'] ?? null );
		$this->assertFalse( User_Status::awaits_approval( $waiting ) );
		$this->assertTrue( User_Status::is_blocked( $blocked ), 'Only the user of the button.' );

		$this->assertNotSame(
			'',
			$this->submit(
				'user_action',
				array(
					'easyq_post'   => (string) $blocked,
					'easyq_action' => 'unblock',
				)
			)
		);
		$this->assertSame( 'The user was updated.', Flash::current()['message'] ?? null );
		$this->assertFalse( User_Status::is_blocked( $blocked ) );
	}

	public function test_authors_edit_their_question_without_javascript(): void {
		$author   = $this->user();
		$question = $this->ask( $author, 'The title before the edit', 'The text before the edit.' );
		$answer   = $this->answer( $this->user(), $question, 'An answer nobody edits.' );
		wp_set_current_user( (int) $author->user_id );

		$url = $this->submit(
			'edit',
			array(
				'easyq_post' => (string) $question->id,
				'title'      => 'The title after the edit',
				'content'    => 'The text after the edit, without JavaScript.',
				'tags'       => 'widgets',
			)
		);

		Services::posts()->forget( $question->id );
		Services::posts()->forget( $answer->id );
		$edited = $this->post( $question->id );
		$this->assertSame( add_query_arg( Flash::QUERY_VAR, 'edit', URLs::question( $edited ) ), $url );
		$this->assertSame( 'Your changes have been saved.', Flash::current()['message'] ?? null );
		$this->assertSame( 'The title after the edit', $edited->title );
		$this->assertSame( 'The text after the edit, without JavaScript.', $edited->content );
		$this->assertSame( 'An answer nobody edits.', $this->post( $answer->id )->content );
	}
}
