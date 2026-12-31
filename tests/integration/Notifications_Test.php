<?php
/**
 * Tests for the notification emails.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Page_Meta;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\URLs;
use EasyQ\Mail\Mailer;
use EasyQ\Mail\Notifications;
use EasyQ\Mail\Recipient;
use EasyQ\Mail\Templates;
use EasyQ\Mail\Unsubscribe;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;
use WP_Locale_Switcher;

/**
 * @covers \EasyQ\Mail\Mailer
 * @covers \EasyQ\Mail\Notifications
 * @covers \EasyQ\Mail\Recipient
 * @covers \EasyQ\Mail\Templates
 * @covers \EasyQ\Mail\Unsubscribe
 */
final class Notifications_Test extends Test_Case {

	/**
	 * Value of a post whose author wants emails, see Post_Service::notify_value().
	 */
	private const WANTS_EMAILS = '@';

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		update_option( 'admin_email', 'owner@example.com' );
		// The test site runs on localhost, and PHPMailer refuses core's default sender wordpress@localhost.
		add_filter( 'wp_mail_from', static fn ( string $from ): string => str_ends_with( $from, '@localhost' ) ? 'wordpress@example.com' : $from );
	}

	public function tear_down(): void {
		reset_phpmailer_instance();
		Block_Context::router()->set_current( null );
		unset( $_GET['post'], $_GET['token'] );
		parent::tear_down();
	}

	/**
	 * Returns the emails sent so far with `to`, `subject`, `body` and `header`.
	 *
	 * @return list<array{to: string, subject: string, body: string, header: string}>
	 */
	private function sent(): array {
		$emails = array();
		foreach ( tests_retrieve_phpmailer_instance()->mock_sent as $mail ) {
			$emails[] = array(
				'to'      => $mail['to'][0][0],
				'subject' => $mail['subject'],
				'body'    => $mail['body'],
				'header'  => $mail['header'],
			);
		}

		return $emails;
	}

	/**
	 * Returns the addresses that got an email so far.
	 *
	 * @return string[]
	 */
	private function addresses(): array {
		return array_column( $this->sent(), 'to' );
	}

	/**
	 * Creates a user who gets emails and returns them as actor with their address.
	 *
	 * @param string $name Login and start of the address.
	 * @return Actor
	 */
	private function member( string $name ): Actor {
		return new Actor(
			self::factory()->user->create(
				array(
					'user_login'   => $name,
					'display_name' => ucfirst( $name ),
					'user_email'   => $name . '@example.com',
				)
			),
			null,
			'192.0.2.1'
		);
	}

	/**
	 * Creates a question by a user who asked for emails.
	 *
	 * @param Actor  $author Author.
	 * @param string $title  Title.
	 * @return Post
	 */
	private function question_with_emails( Actor $author, string $title = 'How do I configure the widget?' ): Post {
		return $this->post( Services::post_service()->create_question( $author, $title, 'I tried everything.', '', array(), null, self::WANTS_EMAILS ) );
	}

	/**
	 * Creates an answer by a user who asked for emails.
	 *
	 * @param Actor  $author   Author.
	 * @param Post   $question Question.
	 * @param string $content  Content.
	 * @return Post
	 */
	private function answer_with_emails( Actor $author, Post $question, string $content = 'Open the settings screen.' ): Post {
		return $this->post( Services::post_service()->create_answer( $author, $question, $content, '', self::WANTS_EMAILS ) );
	}

	/**
	 * Creates a comment by a user who asked for emails.
	 *
	 * @param Actor $author Author.
	 * @param Post  $question Question.
	 * @param Post  $parent_post Post the comment is on.
	 * @return Post
	 */
	private function comment_with_emails( Actor $author, Post $question, Post $parent_post ): Post {
		return $this->post( Services::post_service()->create_comment( $author, $question, $parent_post, 'A comment on it.', '', self::WANTS_EMAILS ) );
	}

	public function test_an_answer_notifies_the_author_of_the_question(): void {
		update_option( 'blogname', 'Tom &amp; Jerry' );
		$author   = $this->member( 'asker' );
		$question = $this->question_with_emails( $author );
		$answer   = $this->answer_with_emails( $this->member( 'helper' ), $question );

		$this->assertSame( array( 'asker@example.com' ), $this->addresses() );
		$mail = $this->sent()[0];

		// The site name is decoded, as core decodes it for plain text.
		$this->assertSame( 'Your Tom & Jerry question was answered', $mail['subject'] );
		$this->assertStringContainsString( 'Your question on Tom & Jerry has been answered', $mail['body'] );
		$this->assertStringStartsWith( 'Asker,', $mail['body'] );
		$this->assertStringContainsString( 'has been answered by Helper', $mail['body'] );
		$this->assertStringContainsString( 'Open the settings screen.', $mail['body'] );
		$this->assertStringContainsString( 'How do I configure the widget?', $mail['body'] );
		$this->assertStringContainsString( URLs::post( $answer ), $mail['body'] );
		$this->assertStringNotContainsString( '###', $mail['body'] );
		$this->assertStringContainsString( 'text/plain', $mail['header'] );
		// Addresses stay private, unlike the Reply-To of core's comment emails.
		$this->assertStringNotContainsString( 'Reply-To', $mail['header'] );
	}

	public function test_nobody_is_notified_about_their_own_post_or_without_asking(): void {
		$author   = $this->member( 'asker' );
		$question = $this->question_with_emails( $author );

		$this->answer_with_emails( $author, $question );
		$this->assertSame( array(), $this->addresses(), 'Own answer.' );

		$silent = $this->ask( $author, 'A question without emails' );
		$this->answer( $this->member( 'helper' ), $silent );
		$this->assertSame( array(), $this->addresses(), 'The author did not ask for emails.' );

		Notifications::set_enabled( (int) $author->user_id, false );
		$this->answer_with_emails( $this->member( 'other' ), $question );
		$this->assertSame( array(), $this->addresses(), 'The author turned off the emails.' );

		Notifications::set_enabled( (int) $author->user_id, true );
		$this->answer_with_emails( $this->member( 'third' ), $question );
		$this->assertSame( array( 'asker@example.com' ), $this->addresses() );
	}

	/**
	 * @group ms-required
	 */
	public function test_people_who_left_the_site_without_points_of_it_are_not_notified(): void {
		$this->skipWithoutMultisite();
		$author   = $this->member( 'asker' );
		$question = $this->question_with_emails( $author );
		remove_user_from_blog( (int) $author->user_id );
		$this->assertTrue( Services::user_query()->is_member( get_userdata( (int) $author->user_id ) ), 'Counts as a member through their points.' );
		global $wpdb;
		$wpdb->delete( Schema::table( 'userpoints' ), array( 'user_id' => $author->user_id ) );
		wp_cache_flush();

		$this->answer_with_emails( $this->member( 'helper' ), $question );

		$this->assertSame( array(), $this->addresses() );
	}

	public function test_a_comment_notifies_each_person_of_the_thread_once(): void {
		$asker    = $this->member( 'asker' );
		$first    = $this->member( 'first' );
		$question = $this->question_with_emails( $asker );
		$answer   = $this->answer_with_emails( $this->member( 'helper' ), $question );
		$this->comment_with_emails( $first, $question, $answer );
		$this->comment_with_emails( $first, $question, $answer );
		reset_phpmailer_instance();

		$this->comment_with_emails( $this->member( 'late' ), $question, $answer );

		// The author of the answer, and the earlier commenter once despite two comments.
		$this->assertSame( array( 'helper@example.com', 'first@example.com' ), $this->addresses() );
		$this->assertSame( Templates::defaults()['a_commented']['subject'], strtr( $this->sent()[0]['subject'], array( get_option( 'blogname' ) => '###SITENAME###' ) ) );
		$this->assertSame( Templates::defaults()['c_commented']['subject'], strtr( $this->sent()[1]['subject'], array( get_option( 'blogname' ) => '###SITENAME###' ) ) );

		reset_phpmailer_instance();
		$this->comment_with_emails( $this->member( 'visitor' ), $question, $question );
		$this->assertSame( array( 'asker@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'Your question on', $this->sent()[0]['body'] );
	}

	public function test_addresses_of_authors_without_an_account_get_emails_once_confirmed(): void {
		Options::update( 'permissions', array( 'permit_post_q' => \EasyQ\Users\Permits::ALL ) );
		$visitor  = new Actor( null, 4711, '192.0.2.9' );
		$question = $this->post( Services::post_service()->create_question( $visitor, 'A question without an account', 'Text.', '', array(), null, 'someone@example.com' ) );

		// The address gets one email: the question to confirm it.
		$this->assertSame( array( 'someone@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'notify=confirm', $this->sent()[0]['body'] );
		reset_phpmailer_instance();

		$this->answer_with_emails( $this->member( 'helper' ), $question );
		$this->assertSame( array(), $this->addresses(), 'No notification before the confirmation.' );

		// The page asks; only the form (and the REST API) confirms, as opening a link changes nothing.
		$_GET = array(
			'notify' => 'confirm',
			'post'   => (string) $question->id,
			'token'  => Unsubscribe::confirm_token( $question ),
		);
		// Rendered as a block, as the page does; WordPress 6.7 has no block supports outside one.
		$this->assertStringContainsString( 'name="notify" value="confirm"', do_blocks( '<!-- wp:easyq/unsubscribe /-->' ) );
		$this->assertFalse( Unsubscribe::is_confirmed( $question ) );
		$_GET = array();

		$request = new \WP_REST_Request( 'POST', '/easyq/v1/unsubscribe' );
		$request->set_param( 'post', $question->id );
		$request->set_param( 'token', Unsubscribe::confirm_token( $question ) );
		$request->set_param( 'notify', 'confirm' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$this->answer_with_emails( $this->member( 'second' ), $question );
		$this->assertSame( array( 'someone@example.com' ), $this->addresses() );

		// The address the guest confirmed holds for their next post, without another request.
		reset_phpmailer_instance();
		$another = $this->post( Services::post_service()->create_question( $visitor, 'Another question without an account', 'Text.', '', array(), null, 'someone@example.com' ) );
		Services::post_service()->create_question( $visitor, 'A third question without an account', 'Text.', '', array(), null, '' );
		$this->assertSame( array(), $this->addresses(), 'No request for a confirmed address, none for a post without one.' );
		$this->assertTrue( Unsubscribe::is_confirmed( $another ) );

		// A queued post asks when it is queued, not again when it is approved.
		reset_phpmailer_instance();
		$queued = $this->post( Services::post_service()->create_question( new Actor( null, 4712, '192.0.2.10' ), 'A queued question without an account', 'Text.', '', array(), null, 'queued@example.com', null, null, true ) );
		Services::post_service()->set_question_status( Actor::system(), $queued, Post::STATUS_NORMAL );
		$this->assertSame( array( 'queued@example.com' ), array_values( array_intersect( $this->addresses(), array( 'queued@example.com' ) ) ), 'The moderators hear about the queue; the author is asked once.' );
	}

	public function test_a_changed_address_of_an_author_without_an_account_is_confirmed_again(): void {
		$visitor  = new Actor( null, 4711, '192.0.2.9' );
		$question = $this->post( Services::post_service()->create_question( $visitor, 'A question with a confirmed address', 'Text.', '', array(), null, 'attacker@example.com' ) );
		Unsubscribe::confirm( $question );
		reset_phpmailer_instance();

		// The author sets another address: it is asked to confirm, and gets nothing before (F-222).
		Services::post_service()->edit_question( $visitor, $question, (string) $question->title, 'Text.', '', array(), 'victim@example.com' );
		$this->assertSame( array( 'victim@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'notify=confirm', $this->sent()[0]['body'] );
		$this->assertFalse( Unsubscribe::is_confirmed( $this->post( $question->id ) ) );
		reset_phpmailer_instance();

		$this->answer_with_emails( $this->member( 'helper' ), $this->post( $question->id ) );
		$this->assertSame( array(), $this->addresses() );

		// The same for an answer; the address was asked within the hour, so it gets no second request.
		$answer = $this->post( Services::post_service()->create_answer( $visitor, $this->post( $question->id ), 'An answer without an account.', '', 'attacker@example.com' ) );
		reset_phpmailer_instance();
		Services::post_service()->edit_answer( $visitor, $answer, $this->post( $question->id ), 'An answer without an account.', '', 'victim@example.com' );
		$this->assertFalse( Unsubscribe::is_confirmed( $this->post( $answer->id ) ) );
		$this->assertSame( array(), $this->addresses() );

		// The link of the one request confirms the address for each post of the guest that asks for it.
		Unsubscribe::confirm( $this->post( $question->id ) );
		$this->assertTrue( Unsubscribe::is_confirmed( $this->post( $answer->id ) ) );
	}

	public function test_a_confirmation_link_holds_only_for_the_address_it_was_sent_to(): void {
		$visitor  = new Actor( null, 4711, '192.0.2.9' );
		$question = $this->post( Services::post_service()->create_question( $visitor, 'A question whose address changes', 'Text.', '', array(), null, 'attacker@example.com' ) );
		$old_link = Unsubscribe::confirm_token( $question );

		Services::post_service()->edit_question( $visitor, $question, (string) $question->title, 'Text.', '', array(), 'victim@example.com' );
		$request = new \WP_REST_Request( 'POST', '/easyq/v1/unsubscribe' );
		$request->set_param( 'post', $question->id );
		$request->set_param( 'token', $old_link );
		$request->set_param( 'notify', 'confirm' );

		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->assertFalse( Unsubscribe::is_confirmed( $this->post( $question->id ) ) );
		// Nor does the token that stops the emails confirm anything.
		$request->set_param( 'token', Unsubscribe::token( $question->id ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_changing_the_address_asks_each_address_once_and_only_a_few(): void {
		$visitor  = new Actor( null, 4711, '192.0.2.9' );
		$question = $this->post( Services::post_service()->create_question( $visitor, 'A question whose address changes often', 'Text.', '', array(), null, 'first@example.com' ) );
		Unsubscribe::confirm( $question );
		reset_phpmailer_instance();

		foreach ( array( 'second@example.com', 'first@example.com', 'second@example.com', 'third@example.com', 'fourth@example.com', 'fifth@example.com' ) as $address ) {
			Services::post_service()->edit_question( $visitor, $this->post( $question->id ), (string) $question->title, 'Text.', '', array(), $address );
		}
		// The first address was asked when the question was posted: two more, each once.
		$this->assertSame( array( 'second@example.com', 'third@example.com' ), $this->addresses() );

		// Back to the confirmed address: confirmed again, without an email.
		reset_phpmailer_instance();
		Services::post_service()->edit_question( $visitor, $this->post( $question->id ), (string) $question->title, 'Text.', '', array(), 'first@example.com' );
		$this->assertTrue( Unsubscribe::is_confirmed( $this->post( $question->id ) ) );
		$this->assertSame( array(), $this->addresses() );
	}

	public function test_nobody_hears_about_comments_below_hidden_posts(): void {
		$asker    = $this->member( 'asker' );
		$question = $this->question_with_emails( $asker );
		$answer   = $this->answer_with_emails( $this->member( 'helper' ), $question, 'The hidden answer text.' );
		$this->comment_with_emails( $this->member( 'first' ), $question, $answer );
		Services::post_service()->set_answer_status( Actor::system(), $answer, $question, Post::STATUS_HIDDEN );
		reset_phpmailer_instance();

		$this->comment_with_emails( $this->member( 'late' ), $question, $this->post( $answer->id ) );

		$this->assertSame( array(), $this->addresses() );
	}

	public function test_names_in_emails_are_plain_text(): void {
		$asker    = new Actor(
			self::factory()->user->create(
				array(
					'display_name' => 'Tom & Jerry',
					'user_email'   => 'tom@example.com',
				)
			)
		);
		$question = $this->question_with_emails( $asker );
		$helper   = new Actor( self::factory()->user->create( array( 'display_name' => 'Ben & Co' ) ) );
		reset_phpmailer_instance();

		$this->answer_with_emails( $helper, $question );

		$this->assertStringContainsString( 'Tom & Jerry,', $this->sent()[0]['body'] );
		$this->assertStringContainsString( 'Ben & Co', $this->sent()[0]['body'] );
		$this->assertStringNotContainsString( '&amp;', $this->sent()[0]['body'] );
	}

	public function test_the_subject_decodes_what_core_stores_with_entities_and_keeps_what_users_typed(): void {
		// The edited subject is stored as typed (F-469), so its `<` and its `&amp;` reach the
		// subject as typed; core stores the site name escaped, which is decoded.
		$this->assertTrue( Templates::save( 'q_answered', 'Re: ###QUESTION_TITLE### < ###SITENAME### &amp;', 'Answered: ###URL###' ) );
		update_option( 'blogname', 'Tom &amp; Jerry' );
		// Titles are stored as typed (F-262): an `&amp;` typed by the author stays one.
		$question = $this->question_with_emails( $this->member( 'asker' ), 'Is &amp; the entity of an ampersand?' );

		$this->answer_with_emails( $this->member( 'helper' ), $question );

		$this->assertSame( 'Re: Is &amp; the entity of an ampersand? < Tom & Jerry &amp;', $this->sent()[0]['subject'] );
	}

	public function test_the_text_decodes_what_core_stores_with_entities_and_keeps_what_users_typed(): void {
		// The edited text is stored as typed (F-469): its `<` and its `&amp;` reach the email as typed.
		$this->assertTrue( Templates::save( 'q_answered', 'Answered', "If a < b &amp; c, then ###QUESTION_TITLE###\n###URL###" ) );
		// Titles are stored as typed (F-262): an `&lt;` typed by the author stays one.
		$question = $this->question_with_emails( $this->member( 'asker' ), 'Is &lt; the entity of a less-than sign?' );

		$this->answer_with_emails( $this->member( 'helper' ), $question );

		$this->assertStringContainsString( 'If a < b &amp; c, then Is &lt; the entity of a less-than sign?', $this->sent()[0]['body'] );
		$this->assertStringContainsString( 'text/plain', $this->sent()[0]['header'] );
	}

	public function test_a_long_thread_costs_no_query_per_person(): void {
		$question = $this->question_with_emails( $this->member( 'asker' ) );
		$answer   = $this->answer_with_emails( $this->member( 'helper' ), $question );
		$measure  = function ( int $people ) use ( $question, $answer ): int {
			for ( $i = 0; $i < $people; $i++ ) {
				$this->comment_with_emails( $this->member( 'p' . $people . 'x' . $i ), $question, $this->post( $answer->id ) );
			}
			$last = $this->member( 'last' . $people );
			wp_cache_flush();
			Services::reset();
			$count  = 0;
			$record = static function ( string $query ) use ( &$count ): string {
				// The streams of updates get a row per person, as in Question2Answer; the emails count.
				$count += str_contains( $query, 'userevents' ) ? 0 : 1;
				return $query;
			};
			add_filter( 'query', $record );
			$this->comment_with_emails( $last, $question, $this->post( $answer->id ) );
			remove_filter( 'query', $record );

			return $count;
		};

		$few  = $measure( 3 );
		$many = $measure( 20 );

		$this->assertLessThan( 10, $many - $few, "$few statements for 3 people, $many for 23" );
	}

	public function test_emails_about_messages_and_the_wall_say_how_to_stop_them(): void {
		$to   = $this->member( 'reader' );
		$from = $this->member( 'writer' );
		reset_phpmailer_instance();

		Services::messages()->send( $from, get_userdata( (int) $to->user_id ), 'Hello there.' );

		$mail = end( tests_retrieve_phpmailer_instance()->mock_sent );
		$this->assertIsArray( $mail );
		$this->assertStringContainsString( Routes::url( 'account' ), $mail['body'] );
		$this->assertStringContainsString( 'List-Unsubscribe: <' . Routes::url( 'account' ) . '>', $mail['header'] );
	}

	public function test_a_selected_answer_and_a_related_question_notify_the_author_of_the_answer(): void {
		$asker    = $this->member( 'asker' );
		$helper   = $this->member( 'helper' );
		$question = $this->ask( $asker );
		$answer   = $this->answer_with_emails( $helper, $question );
		reset_phpmailer_instance();

		Services::post_service()->select_answer( $asker, $question, $answer->id );
		$this->assertSame( array( 'helper@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'selected as the best by Asker', $this->sent()[0]['body'] );

		reset_phpmailer_instance();
		$id = Services::post_service()->create_question( $this->member( 'curious' ), 'A related question', 'More.', '', array(), null, null, null, $answer );
		$this->assertSame( array( 'helper@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'A related question', $this->sent()[0]['body'] );
		$this->assertStringContainsString( URLs::post( $this->post( $id ) ), $this->sent()[0]['body'] );
	}

	public function test_only_authors_get_censored_text(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );
		Options::update( 'emails', array( 'notify_admin_q_post' => true ) );
		$question = $this->question_with_emails( $this->member( 'asker' ), 'A darn question' );

		$this->assertSame( array( 'owner@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'A darn question', $this->sent()[0]['body'], 'The site owner sees bad words.' );

		reset_phpmailer_instance();
		$this->answer_with_emails( $this->member( 'helper' ), $question, 'A darn answer' );
		$this->assertStringContainsString( 'A **** answer', $this->sent()[0]['body'] );
		$this->assertStringNotContainsString( 'darn answer', $this->sent()[0]['body'] );
	}

	public function test_text_from_users_cannot_bring_in_placeholders(): void {
		$question = $this->question_with_emails( $this->member( 'asker' ) );

		$this->answer_with_emails( $this->member( 'helper' ), $question, 'Do not replace ###SITENAME### here.' );

		$this->assertStringContainsString( 'Do not replace ###SITENAME### here.', $this->sent()[0]['body'] );
	}

	public function test_the_site_owner_hears_about_posts_that_wait_for_approval(): void {
		$author = $this->member( 'writer' );

		Services::post_service()->create_question( $author, 'A queued question', 'Text.', '', array(), null, null, null, null, true );
		$this->assertSame( array( 'owner@example.com' ), $this->addresses(), 'The administration email address is the default.' );
		$this->assertStringContainsString( 'requires your approval', $this->sent()[0]['body'] );
		$this->assertStringContainsString( 'page=easyq-posts&view=pending', $this->sent()[0]['body'] );

		reset_phpmailer_instance();
		Options::update( 'emails', array( 'feedback_email' => 'desk@example.com' ) );
		Services::post_service()->create_question( $author, 'Another queued question', 'Text.', '', array(), null, null, null, null, true );
		$this->assertSame( array( 'desk@example.com' ), $this->addresses() );

		reset_phpmailer_instance();
		Options::update( 'emails', array( 'moderate_notify_admin' => false ) );
		Services::post_service()->create_question( $author, 'A third queued question', 'Text.', '', array(), null, null, null, null, true );
		$this->assertSame( array(), $this->addresses() );
	}

	public function test_the_emails_to_the_site_owner_say_who_what_and_where(): void {
		$author  = $this->member( 'writer' );
		$subject = fn ( int $mail ): string => strtr( $this->sent()[ $mail ]['subject'], array( get_option( 'blogname' ) => '###SITENAME###' ) );
		$body    = fn ( int $mail ): string => $this->decoded( $this->sent()[ $mail ]['body'] );

		// A post that waits for approval.
		$queued = $this->post( Services::post_service()->create_question( $author, 'A queued question', 'Text of the queued question.', '', array(), null, null, null, null, true ) );
		$this->assertSame( Templates::defaults()['moderate']['subject'], $subject( 0 ) );
		$this->assertStringContainsString( 'A post by Writer requires your approval', $body( 0 ) );
		$this->assertStringContainsString( 'Text of the queued question.', $body( 0 ) );
		$this->assertStringContainsString( URLs::post( $queued ), $body( 0 ) );

		// A shown post that an edit queues again has a template of its own.
		$shown = $this->ask( $author );
		reset_phpmailer_instance();
		Services::post_service()->edit_question( $author, $this->post( $shown->id ), 'An edited question', 'Text of the edited question.', '', array(), null, null, remoderate: true );
		$this->assertSame( Templates::defaults()['remoderate']['subject'], $subject( 0 ) );
		$this->assertNotSame( Templates::defaults()['moderate']['body'], Templates::defaults()['remoderate']['body'] );
		$this->assertStringContainsString( 'An edited post by Writer requires your reapproval', $body( 0 ) );
		$this->assertStringContainsString( 'Text of the edited question.', $body( 0 ) );
		$this->assertStringContainsString( 'page=easyq-posts&view=pending', $body( 0 ) );

		// A flagged post: how many flags, and the list of the flagged posts.
		Options::update(
			'emails',
			array(
				'flagging_notify_first' => 2,
				'flagging_notify_every' => 2,
			)
		);
		Options::update( 'spam', array( 'flagging_hide_after' => 100 ) );
		$flagged = $this->ask( $author );
		Services::votes()->flag( $this->user(), $this->post( $flagged->id ), $flagged );
		reset_phpmailer_instance();
		Services::votes()->flag( $this->user(), $this->post( $flagged->id ), $flagged );
		$this->assertSame( Templates::defaults()['flagged']['subject'], $subject( 0 ) );
		$this->assertStringContainsString( 'A post by Writer has received 2 flags', $body( 0 ) );
		$this->assertStringContainsString( 'page=easyq-posts&view=flagged', $body( 0 ) );
		$this->assertStringNotContainsString( 'view=pending', $body( 0 ) );

		// A new question: its text and its address.
		Options::update( 'emails', array( 'notify_admin_q_post' => true ) );
		reset_phpmailer_instance();
		$question = $this->question_with_emails( $author );
		$this->assertSame( array( 'owner@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'I tried everything.', $body( 0 ) );
		$this->assertStringContainsString( "Click below to see the question:\n\n" . URLs::post( $question ), str_replace( "\r\n", "\n", $body( 0 ) ) );
	}

	public function test_the_emails_about_the_wall_and_a_message_bring_the_text_and_the_place_to_answer(): void {
		$owner  = $this->member( 'reader' );
		$writer = $this->member( 'writer' );
		$body   = fn (): string => $this->decoded( (string) end( tests_retrieve_phpmailer_instance()->mock_sent )['body'] );
		$to     = get_userdata( (int) $owner->user_id );
		$from   = get_userdata( (int) $writer->user_id );
		$this->assertInstanceOf( \WP_User::class, $to );
		$this->assertInstanceOf( \WP_User::class, $from );

		reset_phpmailer_instance();
		$this->assertIsInt( Services::messages()->post_on_wall( $writer, $to, 'A greeting on the wall.' ) );
		$this->assertStringContainsString( 'A greeting on the wall.', $body() );
		$this->assertStringContainsString( "You may respond to the post here:\n\n" . URLs::user( $to, 'wall' ), str_replace( "\r\n", "\n", $body() ) );

		// Who takes messages is answered with a message, who takes none is found at their profile.
		reset_phpmailer_instance();
		Services::messages()->send( $writer, $to, 'Hello there.' );
		$this->assertTrue( \EasyQ\Messages\Messages::accepts_messages( $from->ID ) );
		$this->assertStringContainsString( Routes::url( 'message', $from->user_nicename ), $body() );

		\EasyQ\Users\Site_Meta::update( $from->ID, \EasyQ\Messages\Messages::NO_MESSAGES_META, 1 );
		$this->assertFalse( \EasyQ\Messages\Messages::accepts_messages( $from->ID ) );
		reset_phpmailer_instance();
		Services::messages()->send( $writer, $to, 'Hello again.' );
		$this->assertStringContainsString( URLs::user( $from ), $body() );
		$this->assertStringNotContainsString( Routes::url( 'message', $from->user_nicename ), $body() );
	}

	public function test_the_emails_to_authors_lead_to_the_post_and_quote_what_they_answer(): void {
		$asker    = $this->member( 'asker' );
		$helper   = $this->member( 'helper' );
		$question = $this->question_with_emails( $asker );
		$answer   = $this->answer_with_emails( $helper, $question );
		$body     = fn ( int $mail ): string => $this->decoded( $this->sent()[ $mail ]['body'] );

		// A comment quotes what it is on: the title of a question, the text of an answer.
		reset_phpmailer_instance();
		$this->comment_with_emails( $this->member( 'late' ), $question, $answer );
		$this->assertStringContainsString( 'Open the settings screen.', $body( 0 ) );
		$this->assertStringNotContainsString( 'How do I configure the widget?', $body( 0 ) );
		reset_phpmailer_instance();
		$this->comment_with_emails( $this->member( 'visitor' ), $question, $question );
		$this->assertStringContainsString( 'How do I configure the widget?', $body( 0 ) );
		$this->assertStringNotContainsString( 'I tried everything.', $body( 0 ) );

		// The best answer leads to the answer.
		reset_phpmailer_instance();
		Services::post_service()->select_answer( $asker, $question, $answer->id );
		$this->assertStringContainsString( URLs::post( $answer ), $body( 0 ) );

		// A related question quotes the answer it follows.
		reset_phpmailer_instance();
		Services::post_service()->create_question( $this->member( 'curious' ), 'A related question', 'More.', '', array(), null, null, null, $answer );
		$this->assertStringContainsString( 'Open the settings screen.', $body( 0 ) );

		// An approved user is led to their profile.
		$user = $this->member( 'newbie' );
		reset_phpmailer_instance();
		Services::user_levels()->set_level( new Actor(), (int) $user->user_id, Levels::APPROVED );
		$approved = get_userdata( (int) $user->user_id );
		$this->assertInstanceOf( \WP_User::class, $approved );
		$this->assertStringContainsString( URLs::user( $approved ), $body( 0 ) );
	}

	public function test_flags_notify_at_the_first_and_then_every_few(): void {
		Options::update(
			'emails',
			array(
				'flagging_notify_first' => 2,
				'flagging_notify_every' => 2,
			)
		);
		Options::update( 'spam', array( 'flagging_hide_after' => 100 ) );
		$question = $this->ask( $this->member( 'writer' ) );

		$counts = array();
		for ( $flags = 1; $flags <= 5; $flags++ ) {
			reset_phpmailer_instance();
			Services::votes()->flag( $this->user(), $this->post( $question->id ), $question );
			$counts[ $flags ] = count( $this->sent() );
		}

		$this->assertSame(
			array(
				1 => 0,
				2 => 1,
				3 => 0,
				4 => 1,
				5 => 0,
			),
			$counts
		);
	}

	public function test_a_user_hears_about_being_approved_once(): void {
		$user = $this->member( 'newbie' );

		Services::user_levels()->set_level( new Actor(), (int) $user->user_id, Levels::APPROVED );
		$this->assertSame( array( 'newbie@example.com' ), $this->addresses() );
		$this->assertStringContainsString( 'has been approved', $this->sent()[0]['subject'] );

		reset_phpmailer_instance();
		Services::user_levels()->set_level( new Actor(), (int) $user->user_id, Levels::EXPERT );
		$this->assertSame( array(), $this->addresses(), 'Already approved.' );
	}

	public function test_every_email_passes_the_filters_of_easyq(): void {
		// A net over the source: `Mailer` is the only class that hands emails to `wp_mail()`,
		// called by name or as a callback such as `call_user_func( 'wp_mail', … )`.
		$callers = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/includes', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'php' === $file->getExtension() && 1 === preg_match( '/\bwp_mail\s*\(\s*[^)\s]|([\'"])wp_mail\1/', (string) preg_replace( '~//[^\n]*|/\*.*?\*/~s', '', (string) file_get_contents( $file->getPathname() ) ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$callers[] = $file->getFilename();
			}
		}
		$this->assertSame( array( 'class-mailer.php' ), $callers );

		// The email without a template: the confirmation of an address.
		$names = array();
		add_filter(
			'easyq_send_email',
			static function ( $send, string $name ) use ( &$names ) {
				$names[] = $name;
				return false;
			},
			10,
			2
		);
		Options::update( 'permissions', array( 'permit_post_q' => \EasyQ\Users\Permits::ALL ) );
		$question = Services::post_service()->create_question( new Actor( null, null, '192.0.2.9' ), 'A question of a visitor', 'Text.', '', array(), null, 'visitor@example.org', 'Visitor' );
		\EasyQ\Mail\Unsubscribe::ask_for_confirmation( Services::posts()->find( $question ) ?? $this->fail() );

		$this->assertSame( array(), $this->sent(), 'The filter stops the email.' );
		$this->assertContains( 'notify_confirm', $names );
	}

	public function test_emails_are_written_in_the_language_of_the_recipient(): void {
		$add_language                  = static fn (): array => array( 'de_DE' );
		add_filter( 'get_available_languages', $add_language );
		$switcher                      = $GLOBALS['wp_locale_switcher'];
		$GLOBALS['wp_locale_switcher'] = new WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();
		$tag_text = static fn ( string $translation ): string => get_locale() . ': ' . $translation;
		add_filter( 'gettext_easyq', $tag_text );

		$author = $this->member( 'asker' );
		update_user_meta( (int) $author->user_id, 'locale', 'de_DE' );
		$question = $this->question_with_emails( $author );
		$this->answer_with_emails( $this->member( 'helper' ), $question );

		remove_filter( 'gettext_easyq', $tag_text );
		$locale_after = get_locale();
		$switched     = is_locale_switched();
		remove_filter( 'get_available_languages', $add_language );
		$GLOBALS['wp_locale_switcher'] = $switcher;

		$this->assertStringStartsWith( 'de_DE: ', $this->sent()[0]['subject'] );
		$this->assertStringContainsString( 'de_DE: ', $this->sent()[0]['body'] );
		$this->assertFalse( $switched, 'The language is restored.' );
		$this->assertNotSame( 'de_DE', $locale_after );
	}

	public function test_emails_can_be_filtered_as_core_emails_can(): void {
		$question = $this->question_with_emails( $this->member( 'asker' ) );

		$change = static function ( array $email ): array {
			$email['subject'] = 'Changed subject';

			return $email;
		};
		add_filter( 'easyq_email_q_answered', $change );
		$this->answer_with_emails( $this->member( 'one' ), $question );
		$this->assertSame( 'Changed subject', $this->sent()[0]['subject'] );
		remove_filter( 'easyq_email_q_answered', $change );

		reset_phpmailer_instance();
		$add = static fn ( array $recipients ): array => array_merge( $recipients, array( new Recipient( 'copy@example.com' ) ) );
		add_filter( 'easyq_email_recipients', $add );
		$this->answer_with_emails( $this->member( 'two' ), $question );
		$this->assertSame( array( 'asker@example.com', 'copy@example.com' ), $this->addresses() );
		remove_filter( 'easyq_email_recipients', $add );

		reset_phpmailer_instance();
		add_filter( 'easyq_send_email', '__return_false' );
		$this->answer_with_emails( $this->member( 'three' ), $question );
		$this->assertSame( array(), $this->addresses() );
	}

	public function test_an_address_that_is_none_is_not_handed_to_wp_mail(): void {
		$mailer = new Mailer();
		$tried  = 0;
		$count  = static function ( $result ) use ( &$tried ) {
			++$tried;
			return $result;
		};
		add_filter( 'pre_wp_mail', $count );
		$mailer->send( 'u_approved', array( new Recipient( 'not an address' ) ), static fn (): array => array() );
		remove_filter( 'pre_wp_mail', $count );
		$this->assertSame( array(), $this->addresses() );
		$this->assertSame( 0, $tried, 'An address that is none is not handed to wp_mail().' );
	}

	public function test_anonymous_authors_get_emails_at_their_address(): void {
		$question = $this->post( Services::post_service()->create_question( new Actor( null, null, '192.0.2.9' ), 'An anonymous question', 'Text.', '', array(), null, 'guest@example.com', 'Guest' ) );
		// The author confirmed the address (F-81).
		Unsubscribe::confirm( $question );
		reset_phpmailer_instance();

		$this->answer_with_emails( $this->member( 'helper' ), $question );

		$this->assertSame( array( 'guest@example.com' ), $this->addresses() );
		$mail = $this->sent()[0];
		$this->assertStringStartsWith( 'Your question on', $mail['body'] );
		$this->assertStringContainsString( Unsubscribe::page_url( $question->id ), $this->decoded( $mail['body'] ) );
		$this->assertStringNotContainsString( Routes::url( 'account' ), $mail['body'], 'Without an account there is no link to it.' );
	}

	/**
	 * Returns the text of an email as readers see it.
	 *
	 * @param string $body Text.
	 * @return string
	 */
	private function decoded( string $body ): string {
		return str_replace( "=\n", '', $body );
	}

	public function test_emails_about_a_post_can_be_stopped_with_their_links(): void {
		$author   = $this->member( 'asker' );
		$question = $this->question_with_emails( $author );
		$this->answer_with_emails( $this->member( 'one' ), $question );
		$mail = $this->sent()[0];

		$this->assertStringContainsString( Unsubscribe::page_url( $question->id ), $this->decoded( $mail['body'] ) );
		$this->assertStringContainsString( Routes::url( 'account' ), $mail['body'] );
		$this->assertStringContainsString( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $mail['header'] );
		$this->assertStringContainsString( 'List-Unsubscribe:', $mail['header'] );

		$this->assertFalse( Unsubscribe::verify( $question->id, 'wrong' ) );
		$this->assertFalse( Unsubscribe::verify( $question->id + 1, Unsubscribe::token( $question->id ) ) );
		$this->assertTrue( Unsubscribe::verify( $question->id, Unsubscribe::token( $question->id ) ) );

		Unsubscribe::stop( $question );
		reset_phpmailer_instance();
		$this->answer_with_emails( $this->member( 'two' ), $this->post( $question->id ) );
		$this->assertSame( array(), $this->addresses() );
	}

	public function test_the_one_click_header_names_the_address_that_stops_the_emails(): void {
		$question = $this->question_with_emails( $this->member( 'asker' ) );
		$this->answer_with_emails( $this->member( 'one' ), $question );
		// PHPMailer writes a long header in encoded words.
		$header = mb_decode_mimeheader( (string) preg_replace( '/\r?\n[ \t]+/', '', $this->sent()[0]['header'] ) );

		// A mail program posts to the address of the header (RFC 8058) and shows no page: the
		// page of the link in the text changes nothing when it is opened.
		$this->assertStringContainsString( 'List-Unsubscribe: <' . Unsubscribe::one_click_url( $question->id ) . '>', $header );
		$this->assertSame( 1, preg_match( '/List-Unsubscribe: <([^>]+)>/', $header, $found ) );
		$query = array();
		wp_parse_str( (string) wp_parse_url( $found[1], PHP_URL_QUERY ), $query );
		$route = $query['rest_route'] ?? '/' . substr( $found[1], strlen( rest_url() ), (int) strpos( $found[1], '?' ) - strlen( rest_url() ) );
		unset( $query['rest_route'] );
		$request = new \WP_REST_Request( 'POST', $route );
		$request->set_query_params( $query );
		wp_set_current_user( 0 );

		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
		reset_phpmailer_instance();
		$this->answer_with_emails( $this->member( 'two' ), $this->post( $question->id ) );
		$this->assertSame( array(), $this->addresses() );
	}

	public function test_the_page_to_stop_emails_changes_nothing_when_opened(): void {
		$question = $this->question_with_emails( $this->member( 'asker' ) );
		Block_Context::router()->set_current( new Route( 'unsubscribe' ) );

		$this->assertStringContainsString( 'This link is not valid.', do_blocks( '<!-- wp:easyq/unsubscribe /-->' ) );

		$_GET['post']  = (string) $question->id;
		$_GET['token'] = 'wrong';
		$this->assertStringContainsString( 'This link is not valid.', do_blocks( '<!-- wp:easyq/unsubscribe /-->' ) );

		$_GET['token'] = Unsubscribe::token( $question->id );
		$html          = do_blocks( '<!-- wp:easyq/unsubscribe /-->' );
		$this->assertStringContainsString( 'name="easyq_form" value="unsubscribe"', $html );
		$this->assertStringContainsString( 'Stop the emails', $html );
		$this->assertSame( '@', $this->post( $question->id )->notify, 'Mail scanners open links, so opening the page changes nothing.' );

		$this->assertTrue( ( new Page_Meta( Block_Context::router() ) )->robots( array() )['noindex'] );
	}

	public function test_an_address_is_asked_to_confirm_at_most_once_an_hour(): void {
		$ask = static fn ( string $title, string $email ): int => Services::post_service()->create_question( new Actor( null, 4242, '192.0.2.9' ), $title, 'Text of a question without an account.', '', array(), null, $email, 'Guest' );
		reset_phpmailer_instance();

		// Posting again and again sent a request to the same address with each post.
		$ask( 'First question without an account', 'guest@example.com' );
		$ask( 'Second question without an account', 'guest@example.com' );
		$ask( 'A question with another address', 'other@example.com' );

		$this->assertSame( array( 'guest@example.com', 'other@example.com' ), $this->addresses() );

		global $wpdb;
		$ends = $wpdb->get_col( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_timeout_' . Unsubscribe::PAUSE_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the end of the pauses as they are stored.
		$this->assertCount( 2, $ends );
		foreach ( $ends as $end ) {
			$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, (int) $end, 10, 'Each address pauses for one hour.' );
		}
	}
}
