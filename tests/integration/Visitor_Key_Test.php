<?php
/**
 * Tests for the form key of visitors.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Frontend\Flash;
use EasyQ\Frontend\Form_Handler;
use EasyQ\Settings\Options;
use EasyQ\Users\Permits;
use EasyQ\Users\Visitor_Key;
use EasyQ\Util\Cookies;
use WP_REST_Request;

/**
 * @covers \EasyQ\Users\Visitor_Key
 * @covers \EasyQ\REST\REST_API::refuse_visitor_without_key
 */
final class Visitor_Key_Test extends REST_Test_Case {

	public function set_up(): void {
		parent::set_up();
		Options::update( 'permissions', array( 'permit_post_q' => Permits::ALL ) );
		wp_set_current_user( 0 );
		unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
	}

	public function tear_down(): void {
		unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
		$_POST = array();
		unset( $_SERVER['HTTP_REFERER'] );
		parent::tear_down();
	}

	/**
	 * Gives the browser of the test a key, or another one.
	 *
	 * @param string $key Key of 32 letters and digits.
	 */
	private static function browser( string $key ): void {
		$_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] = $key;
	}

	/**
	 * Asks a question as a visitor through the REST API.
	 *
	 * @param string $title Title.
	 * @param string $nonce Value of `X-EasyQ-Nonce`, empty for none.
	 * @return \WP_REST_Response
	 */
	private function ask_as_visitor( string $title, string $nonce ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/easyq/v1/questions' );
		$request->set_param( 'title', $title );
		$request->set_param( 'content', 'Asked by a visitor for the test of the key.' );
		if ( '' !== $nonce ) {
			$request->set_header( 'X-EasyQ-Nonce', $nonce );
		}

		return rest_get_server()->dispatch( $request );
	}

	public function test_a_visitor_posts_over_rest_only_with_the_nonce_of_their_browser(): void {
		$a = str_repeat( 'a', 32 );
		$b = str_repeat( 'b', 32 );

		// A page of another site has no cookie of the key: no nonce, or the one any browser gets.
		$this->assertSame( 'rest_cookie_invalid_nonce', $this->ask_as_visitor( 'Sent without a nonce, is it refused?', '' )->as_error()?->get_error_code() );
		$keyless = wp_create_nonce( Visitor_Key::REST_ACTION );
		$this->assertSame( 403, $this->ask_as_visitor( 'Sent with the nonce of no key, is it refused?', $keyless )->get_status() );

		// The nonce of one browser holds in no other.
		self::browser( $a );
		$nonce_a = wp_create_nonce( Visitor_Key::REST_ACTION );
		self::browser( $b );
		$this->assertSame( 403, $this->ask_as_visitor( 'Sent with the nonce of another browser, refused?', $nonce_a )->get_status() );

		// In its own browser it holds, as the header and as the parameter.
		self::browser( $a );
		$this->assertSame( 201, $this->ask_as_visitor( 'Sent with the nonce of this browser, does it pass?', $nonce_a )->get_status() );
		$request = new WP_REST_Request( 'POST', '/easyq/v1/questions' );
		$request->set_param( 'title', 'Sent with the nonce as a parameter, does it pass too?' );
		$request->set_param( 'content', 'Asked by a visitor with the parameter.' );
		$request->set_param( '_easyq_nonce', $nonce_a );
		$this->assertSame( 201, rest_get_server()->dispatch( $request )->get_status() );

		// A logged-in user is checked by core's nonce, not by the key.
		$this->login();
		$this->assertSame( 201, $this->ask_as_visitor( 'Asked by a user without the key of visitors?', '' )->get_status() );
	}

	public function test_the_key_changes_only_the_nonces_of_easyq(): void {
		self::browser( str_repeat( 'a', 32 ) );
		$rest_a  = wp_create_nonce( 'wp_rest' );
		$other_a = wp_create_nonce( 'another-plugin' );
		$easyq_a = wp_create_nonce( 'easyq_ask' );
		self::browser( str_repeat( 'b', 32 ) );

		$this->assertSame( $rest_a, wp_create_nonce( 'wp_rest' ), 'Core and other plugins keep the nonces of visitors.' );
		$this->assertSame( $other_a, wp_create_nonce( 'another-plugin' ) );
		$this->assertNotSame( $easyq_a, wp_create_nonce( 'easyq_ask' ) );

		// A cookie that is no key counts as none.
		self::browser( 'short' );
		$this->assertSame( '', Visitor_Key::key() );
	}

	public function test_a_form_of_a_visitor_holds_only_in_the_browser_it_was_shown_in(): void {
		// Showing the form gives the browser its key, as the page does before it is sent.
		$hidden = Form_Handler::hidden_fields( 'ask' );
		$key    = Visitor_Key::key();
		$this->assertSame( 32, strlen( $key ) );
		$this->assertSame( 1, preg_match( '/name="_easyq_nonce" value="([^"]+)"/', $hidden, $match ) );
		$nonce = $match[1];

		$send = static function ( string $title ) use ( $nonce ): ?string {
			$_POST                   = array(
				'easyq_form'   => 'ask',
				'_easyq_nonce' => $nonce,
				'title'        => $title,
				'content'      => 'Sent through the form of a visitor.',
			);
			$_SERVER['HTTP_REFERER'] = home_url( '/questions/ask/' );
			( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );

			return ( new Form_Handler() )->process();
		};

		// A nonce fetched by a browser without a key, sent from another site without one.
		unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
		$_POST = array(
			'easyq_form'   => 'ask',
			'_easyq_nonce' => wp_create_nonce( Form_Handler::nonce_action( 'ask' ) ),
			'title'        => 'Sent with the nonce of no key, is it refused?',
			'content'      => 'Sent through the form of a visitor.',
		);
		( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );
		unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
		$this->assertNull( ( new Form_Handler() )->process() );

		// Sent from another site: no cookie arrives. The form shown again gets a new key.
		unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
		$this->assertNull( $send( 'Sent from another site, is it refused?' ) );
		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
		$this->assertSame( 32, strlen( Visitor_Key::key() ), 'The form shown again works.' );

		// Sent by another browser with the nonce of this one.
		self::browser( str_repeat( 'b', 32 ) );
		$this->assertNull( $send( 'Sent by another browser, is it refused?' ) );

		$this->assertSame( 0, $this->count_questions(), 'Nothing was stored.' );

		self::browser( $key );
		$this->assertIsString( $send( 'Sent by the browser of the form, does it pass?' ), (string) wp_json_encode( Flash::current() ) );
		$this->assertSame( 1, $this->count_questions() );
	}

	public function test_the_links_of_emails_and_the_notice_need_no_key(): void {
		$dispatch = static function ( string $method, string $route, array $params = array() ): int {
			wp_set_current_user( 0 );
			unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
			$request = new WP_REST_Request( $method, '/easyq/v1' . $route );
			foreach ( $params as $name => $value ) {
				$request->set_param( $name, $value );
			}

			return rest_get_server()->dispatch( $request )->get_status();
		};

		// Mail programs unsubscribe with one click, without the cookies of the site (RFC 8058).
		$question = $this->post( \EasyQ\Services::post_service()->create_question( $this->user(), 'A question with emails', 'Text.', '', array(), null, '@' ) );
		$this->assertSame(
			200,
			$dispatch(
				'POST',
				'/unsubscribe',
				array(
					'post'  => $question->id,
					'token' => \EasyQ\Mail\Unsubscribe::token( $question->id ),
				)
			)
		);

		// The link that confirms the newsletter.
		Options::update( 'newsletter', array( 'mailing_enabled' => true ) );
		reset_phpmailer_instance();
		add_filter( 'wp_mail_from', static fn (): string => 'wordpress@example.org' );
		$user = (int) $this->user()->user_id;
		wp_set_current_user( $user );
		$this->assertSame( 200, $this->request( 'POST', '/users/me', array( 'newsletter' => true ) )->get_status() );
		$mails = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertSame( 1, preg_match( '/key=([A-Za-z0-9]+)/', (string) end( $mails )['body'], $match ) );
		$this->assertSame(
			200,
			$dispatch(
				'POST',
				'/newsletter/confirm',
				array(
					'user' => $user,
					'key'  => $match[1],
				)
			)
		);

		// The notice for new visitors, which must not set a cookie of its own.
		Options::update(
			'users',
			array(
				'show_notice_visitor' => true,
				'notice_visitor'      => 'Hello visitor',
			)
		);
		$this->assertSame( 200, $dispatch( 'DELETE', '/notices/visitor' ) );
	}

	public function test_a_form_shown_without_the_key_holds_after_a_key_comes_unless_it_needs_the_key(): void {
		// The forms sent without the key of the browser, read from the handler, and core's
		// registration form: a Q&A page opened in another tab before sending gives the browser a
		// key, and the form shown before it must not have expired for that.
		$unbound = ( new \ReflectionClassConstant( Form_Handler::class, 'UNBOUND' ) )->getValue();
		$this->assertIsArray( $unbound );
		$this->assertGreaterThanOrEqual( 4, count( $unbound ) );
		$actions = array( ( new \ReflectionClassConstant( \EasyQ\Users\Registration::class, 'NONCE' ) )->getValue() );
		foreach ( $unbound as $form ) {
			$actions[] = Form_Handler::nonce_action( $form );
			$actions[] = Form_Handler::nonce_action( $form, 5 );
			$actions[] = Form_Handler::nonce_action( $form, 5, 'up' );
		}

		foreach ( $actions as $action ) {
			unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
			$nonce = wp_create_nonce( $action );
			self::browser( str_repeat( 'c', 32 ) );
			$this->assertSame( 1, wp_verify_nonce( $nonce, $action ), $action );
		}

		// Every other form of the handler needs the key it was shown with.
		$bound = array_diff( array_keys( ( new \ReflectionClassConstant( Form_Handler::class, 'FIELDS' ) )->getValue() ), $unbound );
		$this->assertGreaterThanOrEqual( 10, count( $bound ) );
		foreach ( array_merge( array( Visitor_Key::REST_ACTION ), array_map( static fn ( string $form ): string => Form_Handler::nonce_action( $form, 5, 'hide' ), $bound ) ) as $action ) {
			unset( $_COOKIE[ Cookies::name( Visitor_Key::COOKIE ) ] );
			$nonce = wp_create_nonce( $action );
			self::browser( str_repeat( 'c', 32 ) );
			$this->assertFalse( wp_verify_nonce( $nonce, $action ), $action );
		}
	}

	public function test_readers_get_no_cookie(): void {
		// Visitors see the vote buttons, but never vote; the links of emails need no key.
		foreach ( array( 'vote', 'unsubscribe', 'newsletter_confirm', 'notice' ) as $form ) {
			Form_Handler::hidden_fields( $form, 5 );
			$this->assertArrayNotHasKey( Cookies::name( Visitor_Key::COOKIE ), $_COOKIE, $form );
		}

		// A logged-in user gets none either.
		$this->login();
		Form_Handler::hidden_fields( 'ask' );
		$this->assertArrayNotHasKey( Cookies::name( Visitor_Key::COOKIE ), $_COOKIE );
	}

	/**
	 * Counts the questions.
	 *
	 * @return int
	 */
	private function count_questions(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE type = %s', \EasyQ\Database\Schema::table( 'posts' ), \EasyQ\Posts\Post::QUESTION ) );
	}
}
