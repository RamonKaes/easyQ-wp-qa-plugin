<?php
/**
 * Tests that the author of a hidden or rejected post is told, and why (F-496).
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Mail\Notifications;
use EasyQ\Mail\Unsubscribe;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\Privacy\Policy_Text;
use EasyQ\Privacy\Post_Data;
use EasyQ\REST\Post_Actions;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Permits;

/**
 * @covers \EasyQ\Posts\Post_Service
 * @covers \EasyQ\REST\Post_Item_Controller
 * @covers \EasyQ\REST\Post_Actions
 * @covers \EasyQ\REST\Post_Formatter
 * @covers \EasyQ\Mail\Notifications
 * @covers \EasyQ\Privacy\Post_Data
 * @covers \EasyQ\Privacy\Policy_Text
 * @covers \EasyQ\Blocks\Render\Post_Fields
 */
final class Hide_Reason_Test extends REST_Test_Case {

	/**
	 * Queries of the request that is measured.
	 *
	 * @var string[]
	 */
	private array $log = array();

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		// The test site runs on localhost, and PHPMailer refuses core's default sender wordpress@localhost.
		add_filter( 'wp_mail_from', static fn ( string $from ): string => str_ends_with( $from, '@localhost' ) ? 'wordpress@example.com' : $from );
	}

	public function tear_down(): void {
		reset_phpmailer_instance();
		Notifications::tell_authors_of_hidden_posts( true );
		parent::tear_down();
	}

	/**
	 * Remembers a query.
	 *
	 * @param string $query SQL.
	 * @return string
	 */
	public function remember( string $query ): string {
		$this->log[] = $query;

		return $query;
	}

	/**
	 * Returns the emails sent so far and forgets them.
	 *
	 * @return list<array{to: string, subject: string, body: string, header: string}>
	 */
	private function emails(): array {
		$emails = array();
		foreach ( tests_retrieve_phpmailer_instance()->mock_sent as $mail ) {
			$emails[] = array(
				'to'      => $mail['to'][0][0],
				'subject' => $mail['subject'],
				'body'    => str_replace( "\r\n", "\n", $mail['body'] ),
				'header'  => $mail['header'],
			);
		}
		reset_phpmailer_instance();

		return $emails;
	}

	/**
	 * Creates a user with a known address and returns them as actor.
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
	 * Logs in a moderator of the whole site.
	 */
	private function login_moderator(): void {
		wp_set_current_user( $this->administrator() );
	}

	/**
	 * Returns the stored reason of a post, read from the database.
	 *
	 * @param int $post_id Post ID.
	 * @return mixed
	 */
	private function stored( int $post_id ): mixed {
		wp_cache_flush();

		return get_metadata( 'easyq_post', $post_id, Post_Service::REASON_META, true );
	}

	public function test_a_reason_goes_with_hiding_and_stays_with_the_post_until_it_is_shown_again(): void {
		$author   = $this->member( 'asker' );
		$question = $this->ask( $author, 'A question a moderator hides' );
		$this->login_moderator();

		$response = $this->request(
			'PATCH',
			"/questions/{$question->id}",
			array(
				'status' => 'hidden',
				'reason' => "  Advertising <b>a product</b>.\r\nSee the rules.  ",
			)
		);

		$this->assertSame( 200, $response->get_status() );
		// Stored as typed, trimmed, with the line break of a textarea.
		$reason = "Advertising <b>a product</b>.\nSee the rules.";
		$this->assertSame( $reason, $this->data( $response )['reason'] );
		$this->assertSame( $reason, $this->stored( $question->id ) );
		$this->assertSame( $reason, $this->event_params( 'q_hide' )['reason'] );

		// A post that is hidden already keeps the reason it was hidden for.
		$hidden = Services::posts()->find( $question->id );
		$this->assertInstanceOf( Post::class, $hidden );
		Services::post_service()->set_question_status( Actor::current(), $hidden, Post::STATUS_HIDDEN );
		$this->assertSame( $reason, $this->stored( $question->id ) );

		// The author reads it where they see their hidden post; others do not see the post.
		wp_set_current_user( (int) $author->user_id );
		$this->assertSame( $reason, $this->data( $this->request( 'GET', "/questions/{$question->id}" ) )['reason'] );
		$html = ( new \WP_Block(
			array(
				'blockName'    => 'easyq/post-status',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'easyq/postId' => $question->id )
		) )->render();
		$this->assertStringContainsString( 'Hidden: Advertising &lt;b&gt;a product&lt;/b&gt;.', $html );
		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertSame( 404, $this->request( 'GET', "/questions/{$question->id}" )->get_status() );

		// Shown again, the post has no reason, and none comes back when it is hidden without one.
		$this->login_moderator();
		$shown = $this->request( 'PATCH', "/questions/{$question->id}", array( 'status' => 'normal' ) );
		$this->assertSame( '', $this->data( $shown )['reason'] );
		$this->assertSame( '', $this->stored( $question->id ) );
		$this->assertArrayNotHasKey( 'reason', $this->event_params( 'q_reshow' ) );
		$again = $this->request( 'PATCH', "/questions/{$question->id}", array( 'status' => 'hidden' ) );
		$this->assertSame( '', $this->data( $again )['reason'] );
		$this->assertSame( '', $this->event_params( 'q_hide' )['reason'] );
	}

	public function test_answers_and_comments_keep_the_reason_they_were_rejected_or_hidden_for(): void {
		$author   = $this->member( 'helper' );
		$question = $this->ask( $this->user(), 'A question with an answer that waits' );
		$answer   = $this->answer( $author, $question, 'An answer that waits for approval.', true );
		$comment  = $this->comment( $author, $question, $question, 'A comment a moderator hides.' );
		$this->login_moderator();

		$rejected = $this->request(
			'PATCH',
			"/answers/{$answer->id}",
			array(
				'status' => 'hidden',
				'reason' => 'Not an answer.',
			)
		);
		$hidden   = $this->request(
			'PATCH',
			"/comments/{$comment->id}",
			array(
				'status' => 'hidden',
				'reason' => 'Off topic.',
			)
		);

		$this->assertSame( 'Not an answer.', $this->data( $rejected )['reason'] );
		$this->assertSame( 'Not an answer.', $this->event_params( 'a_reject' )['reason'] );
		$this->assertSame( 'Off topic.', $this->data( $hidden )['reason'] );
		$this->assertSame( 'Off topic.', $this->event_params( 'c_hide' )['reason'] );

		// Approving a post that was rejected removes the reason, as showing a hidden one again.
		$this->request( 'PATCH', "/answers/{$answer->id}", array( 'status' => 'normal' ) );
		$this->request( 'PATCH', "/comments/{$comment->id}", array( 'status' => 'normal' ) );
		$this->assertSame( '', $this->stored( $answer->id ) );
		$this->assertSame( '', $this->stored( $comment->id ) );
	}

	public function test_a_reason_is_refused_without_the_status_it_explains_or_longer_than_its_field(): void {
		$question = $this->ask( $this->member( 'asker' ), 'A question that stays visible' );
		$this->login_moderator();
		$route = "/questions/{$question->id}";

		$alone = $this->request( 'PATCH', $route, array( 'reason' => 'Advertising.' ) );
		$this->assertSame( 400, $alone->get_status() );
		$this->assertSame( 'rest_invalid_param', $alone->as_error()?->get_error_code() );
		$shown = $this->request(
			'PATCH',
			$route,
			array(
				'status' => 'normal',
				'reason' => 'Advertising.',
			)
		);
		$this->assertSame( 400, $shown->get_status() );
		$long = $this->request(
			'PATCH',
			$route,
			array(
				'status' => 'hidden',
				'reason' => str_repeat( 'ä', Post_Service::MAX_REASON_LENGTH + 1 ),
			)
		);
		$this->assertSame( 400, $long->get_status() );
		$invalid = $this->request(
			'PATCH',
			$route,
			array(
				'status' => 'hidden',
				'reason' => "Not UTF-8: \xC3\x28",
			)
		);
		$this->assertSame( 400, $invalid->get_status() );
		$this->assertTrue( $this->post( $question->id )->is_visible(), 'A refused request changes nothing.' );

		// Someone who may not hide the post does not leave a reason on it either.
		wp_set_current_user( (int) $this->user()->user_id );
		$forbidden = $this->request(
			'PATCH',
			$route,
			array(
				'status' => 'hidden',
				'reason' => 'Mine now.',
			)
		);
		$this->assertSame( 403, $forbidden->get_status() );
		$this->assertSame( '', $this->stored( $question->id ) );

		// The longest reason is taken.
		$this->login_moderator();
		$longest = str_repeat( 'ä', Post_Service::MAX_REASON_LENGTH );
		$taken   = $this->request(
			'PATCH',
			$route,
			array(
				'status' => 'hidden',
				'reason' => $longest,
			)
		);
		$this->assertSame( 200, $taken->get_status() );
		$this->assertSame( $longest, $this->stored( $question->id ) );
	}

	public function test_the_author_is_told_by_email_what_was_hidden_or_rejected_and_why(): void {
		$author = $this->member( 'asker' );
		// Not a notification the author subscribes to: neither the post nor the account asked for emails.
		Notifications::set_enabled( (int) $author->user_id, false );
		$question = $this->ask( $author, 'How do I sell my product here?', 'Buy it now.' );
		$other    = $this->ask( $this->user(), 'A question with an answer that waits' );
		$answer   = $this->answer( $author, $other, 'An answer that waits for approval.', true );
		$this->login_moderator();
		// The site owner heard about the answer that waits; that email is not the subject here.
		$this->emails();

		$this->request(
			'PATCH',
			"/questions/{$question->id}",
			array(
				'status' => 'hidden',
				'reason' => 'Advertising & <spam>.',
			)
		);

		$emails = $this->emails();
		$this->assertCount( 1, $emails );
		$this->assertSame( 'asker@example.com', $emails[0]['to'] );
		$this->assertStringContainsString( 'post has been hidden', $emails[0]['subject'] );
		$this->assertStringContainsString( "The reason:\n\nAdvertising & <spam>.\n", $emails[0]['body'] );
		$this->assertStringContainsString( "How do I sell my product here?\n\nBuy it now.", $emails[0]['body'] );
		$this->assertStringContainsString( \EasyQ\Frontend\URLs::post( $this->post( $question->id ) ), $emails[0]['body'] );
		$this->assertStringStartsWith( 'Asker,', $emails[0]['body'] );
		// Nothing in it promises a way to stop these emails: there is none for the author.
		$this->assertStringNotContainsString( 'List-Unsubscribe', $emails[0]['header'] );
		$this->assertStringNotContainsString( 'To stop', $emails[0]['body'] );
		$this->assertStringNotContainsString( '###', $emails[0]['subject'] . $emails[0]['body'] );

		// A post that waited: the email of its own, and it says when no reason was given.
		$this->request( 'PATCH', "/answers/{$answer->id}", array( 'status' => 'hidden' ) );

		$emails = $this->emails();
		$this->assertCount( 1, $emails );
		$this->assertSame( 'asker@example.com', $emails[0]['to'] );
		$this->assertStringContainsString( 'post was not approved', $emails[0]['subject'] );
		$this->assertStringContainsString( "The reason:\n\nNo reason was given.\n", $emails[0]['body'] );
		$this->assertStringContainsString( 'An answer that waits for approval.', $emails[0]['body'] );
	}

	public function test_the_setting_turns_the_emails_to_authors_off(): void {
		$author = $this->member( 'asker' );
		$first  = $this->ask( $author, 'A question hidden while the setting is off' );
		$second = $this->ask( $author, 'A question hidden while the setting is on' );
		$this->login_moderator();
		$this->assertTrue( Options::get_bool( 'emails', 'notify_author_hidden' ), 'On unless the site owner turns it off.' );

		Options::update( 'emails', array( 'notify_author_hidden' => false ) );
		$this->request( 'PATCH', "/questions/{$first->id}", array( 'status' => 'hidden' ) );
		$this->assertSame( array(), $this->emails() );
		$this->assertStringNotContainsString( 'we tell you by email', Policy_Text::content() );

		Options::update( 'emails', array( 'notify_author_hidden' => true ) );
		$this->request( 'PATCH', "/questions/{$second->id}", array( 'status' => 'hidden' ) );
		$this->assertSame( array( 'asker@example.com' ), array_column( $this->emails(), 'to' ) );
		// The suggested privacy text says what is stored and sent.
		$this->assertStringContainsString( 'If a moderator hides or rejects one of your posts, the reason they give is stored with the post', Policy_Text::content() );
		$this->assertStringContainsString( 'we tell you by email', Policy_Text::content() );
	}

	public function test_nobody_is_told_about_what_they_did_themselves_or_what_no_moderator_decided(): void {
		$author = $this->member( 'asker' );
		$own    = $this->ask( $author, 'A question its author hides' );
		$erased = $this->ask( $author, 'A question the system hides' );
		$swept  = $this->ask( $author, 'A question hidden with all the others' );
		$single = $this->ask( $author, 'A question a moderator hides afterwards' );

		// The author hides their own post.
		wp_set_current_user( (int) $author->user_id );
		$this->assertSame( 200, $this->request( 'PATCH', "/questions/{$own->id}", array( 'status' => 'hidden' ) )->get_status() );
		$this->assertSame( array(), $this->emails() );

		// The system hides a post, as when the author has their data erased.
		$this->assertTrue( Services::post_service()->set_question_status( Actor::system(), $erased, Post::STATUS_HIDDEN ) );
		$this->assertSame( array(), $this->emails() );

		// A button that hides all posts of a user or an address is a measure against a spammer.
		$this->login_moderator();
		$this->assertSame( 1, Post_Actions::hide_all( array( $swept->id ) ) );
		$this->assertTrue( $this->post( $swept->id )->is_hidden() );
		$this->assertSame( array(), $this->emails() );

		// After it, a moderator who hides one post tells its author again.
		$this->request( 'PATCH', "/questions/{$single->id}", array( 'status' => 'hidden' ) );
		$this->assertSame( array( 'asker@example.com' ), array_column( $this->emails(), 'to' ) );
	}

	public function test_an_author_without_an_account_is_told_at_a_confirmed_address_only(): void {
		Options::update( 'permissions', array( 'permit_post_q' => Permits::ALL ) );
		$visitor = new Actor( null, 4711, '192.0.2.9' );
		$service = Services::post_service();
		$first   = $this->post( $service->create_question( $visitor, 'A question without an account', 'Text.', '', array(), null, 'someone@example.com' ) );
		$second  = $this->post( $service->create_question( $visitor, 'Another question without an account', 'Text.', '', array(), null, 'someone@example.com' ) );
		$silent  = $this->post( $service->create_question( new Actor( null, 4712, '192.0.2.9' ), 'A question without an address', 'Text.', '', array(), null, null ) );
		$this->emails();
		$this->login_moderator();

		$this->request( 'PATCH', "/questions/{$second->id}", array( 'status' => 'hidden' ) );
		$this->request( 'PATCH', "/questions/{$silent->id}", array( 'status' => 'hidden' ) );
		$this->assertSame( array(), $this->emails(), 'No email to an address nobody confirmed, none without an address.' );

		$confirm = new \WP_REST_Request( 'POST', '/easyq/v1/unsubscribe' );
		$confirm->set_param( 'post', $first->id );
		$confirm->set_param( 'token', Unsubscribe::confirm_token( $first ) );
		$confirm->set_param( 'notify', 'confirm' );
		$this->assertSame( 200, rest_do_request( $confirm )->get_status() );

		$this->request(
			'PATCH',
			"/questions/{$first->id}",
			array(
				'status' => 'hidden',
				'reason' => 'A duplicate.',
			)
		);

		$emails = $this->emails();
		$this->assertSame( array( 'someone@example.com' ), array_column( $emails, 'to' ) );
		$this->assertStringContainsString( 'A duplicate.', $emails[0]['body'] );
		// The address was left for notifications about this post; the email says how to take it back.
		$this->assertStringContainsString( 'List-Unsubscribe', $emails[0]['header'] );
	}

	public function test_the_reason_is_exported_to_the_author_and_goes_when_the_author_is_erased(): void {
		$author   = $this->member( 'asker' );
		$question = $this->ask( $author, 'A question hidden for a reason' );
		$this->assertTrue( Services::post_service()->set_question_status( $this->user( 'administrator' ), $question, Post::STATUS_HIDDEN, "Advertising <b>.\nSecond line." ) );

		$items  = array_column( Post_Data::export_posts( 'asker@example.com' )['data'], 'data', 'item_id' );
		$fields = array_column( $items[ "easyq-post-{$question->id}" ], 'value', 'name' );
		$this->assertSame( "Advertising &lt;b&gt;.<br />\nSecond line.", $fields['Reason a moderator gave for hiding the post'] );

		// Someone who changed the post last, but did not write it, is not given the reason.
		$other  = $this->ask( $this->member( 'second' ), 'A question someone else wrote' );
		$editor = $this->member( 'editor' );
		$this->assertTrue( Services::post_service()->set_question_status( $editor, $other, Post::STATUS_HIDDEN, 'Kept from the editor.' ) );
		$items = array_column( Post_Data::export_posts( 'editor@example.com' )['data'], 'data', 'item_id' );
		$this->assertArrayNotHasKey( 'Reason a moderator gave for hiding the post', array_column( $items[ "easyq-post-{$other->id}" ], 'value', 'name' ) );

		Post_Data::erase_posts( 'editor@example.com' );
		$this->assertSame( 'Kept from the editor.', $this->stored( $other->id ), 'Erasing the moderator keeps what the author was told.' );
		Post_Data::erase_posts( 'asker@example.com' );
		$this->assertSame( '', $this->stored( $question->id ) );
		$this->assertTrue( $this->post( $question->id )->is_hidden() );
	}

	public function test_a_list_of_hidden_posts_reads_their_reasons_at_once(): void {
		$author = $this->member( 'asker' );
		$this->login_moderator();
		$hide    = function ( int $count ) use ( $author ): void {
			for ( $i = 0; $i < $count; $i++ ) {
				$question = $this->ask( $author, 'A hidden question ' . wp_generate_password( 8, false ) );
				Services::post_service()->set_question_status( Actor::current(), $question, Post::STATUS_HIDDEN, 'Reason ' . $i );
			}
		};
		$measure = function (): int {
			Services::reset();
			wp_cache_flush();
			$this->log = array();
			add_filter( 'query', array( $this, 'remember' ) );
			$response = $this->request( 'GET', '/posts', array( 'view' => 'hidden' ) );
			remove_filter( 'query', array( $this, 'remember' ) );
			$this->assertSame( 200, $response->get_status() );
			$this->assertNotSame( '', $this->data( $response )[0]['reason'] );

			return count( array_filter( $this->log, static fn ( string $query ): bool => str_contains( $query, 'easyq_postmeta' ) ) );
		};

		$hide( 2 );
		$few = $measure();
		$hide( 4 );

		$this->assertGreaterThan( 0, $few );
		$this->assertSame( $few, $measure() );
	}
}
