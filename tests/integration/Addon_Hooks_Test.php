<?php
/**
 * Tests for the hooks add-ons build on.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Mail\Mailer;
use EasyQ\Mail\Recipient;
use EasyQ\Mail\Templates;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * What another plugin can do through the hooks of easyQ 1.1: change the HTML of a post where it
 * is shown, hold a post for a moderator, hear that the points of a user changed, and add email
 * templates of its own. Each hook takes a value of another type as no answer.
 *
 * @covers \EasyQ\Posts\Content_Renderer
 * @covers \EasyQ\REST\Controller
 * @covers \EasyQ\Points\Points
 * @covers \EasyQ\Mail\Templates
 */
final class Addon_Hooks_Test extends REST_Test_Case {

	public function tear_down(): void {
		reset_phpmailer_instance();
		parent::tear_down();
	}

	public function test_a_plugin_changes_the_html_of_a_post_wherever_it_is_shown(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );
		$question = $this->ask( $this->user(), 'A question with a mention', 'Thanks to @alex for <the> hint.' );
		$seen     = array();
		$mention  = static function ( string $html, string $content, string $format, string $type ) use ( &$seen ): string {
			$seen[] = array( $html, $content, $format, $type );

			return str_replace( '@alex', '<a href="/darn/alex">@alex darn</a>', $html );
		};
		add_filter( 'easyq_post_content', $mention, 10, 4 );

		// The filter gets the escaped HTML and the text as typed; what it adds is printed and censored.
		$html = Services::content_renderer()->html( (string) $question->content, $question->format, $question->base_type() );
		$this->assertSame( array( "<p>Thanks to @alex for &lt;the&gt; hint.</p>\n", 'Thanks to @alex for <the> hint.', '', 'Q' ), $seen[0] );
		$this->assertStringContainsString( '<a href="/darn/alex">@alex ****</a>', $html );
		$this->assertStringContainsString( '&lt;the&gt;', $html );
		// The REST API and the page show the same.
		$this->assertSame( $html, $this->data( $this->request( 'GET', '/questions/' . $question->id ) )['content']['rendered'] );
		remove_filter( 'easyq_post_content', $mention );

		// A value that is no text changes nothing.
		add_filter( 'easyq_post_content', '__return_false' );
		$this->assertSame( "<p>Thanks to @alex for &lt;the&gt; hint.</p>\n", Services::content_renderer()->html( (string) $question->content, $question->format, $question->base_type() ) );
		remove_filter( 'easyq_post_content', '__return_false' );
	}

	public function test_a_plugin_holds_a_post_for_a_moderator_or_publishes_it_at_once(): void {
		$question = $this->ask( $this->user() );
		$this->login();
		$calls = array();
		$hold  = static function ( bool $approved, array $data, \WP_REST_Request $request ) use ( &$calls ): bool {
			$calls[] = array( current_filter(), $approved, $data, $request->get_route() );

			return ! str_contains( (string) $data['content'], 'casino' );
		};
		foreach ( array( 'question', 'answer', 'comment' ) as $type ) {
			add_filter( "easyq_pre_{$type}_approved", $hold, 10, 3 );
		}
		Options::update( 'viewing', array( 'comment_on_as' => true ) );

		// New posts: the one the plugin suspects waits, the other is published.
		$asked = $this->request(
			'POST',
			'/questions',
			array(
				'title'   => 'Where is the best casino in town?',
				'content' => 'Looking for a casino.',
				'tags'    => array( 'widgets' ),
			)
		);
		$this->assertSame( 201, $asked->get_status() );
		$this->assertSame( 'queued', $this->data( $asked )['status'] );
		$this->assertSame( array( 'easyq_pre_question_approved', true ), array_slice( $calls[0], 0, 2 ) );
		$this->assertSame( array( 'title', 'content', 'format', 'tags', 'category_id' ), array_keys( $calls[0][2] ) );
		$good = $this->data( $this->request( 'POST', '/questions/' . $question->id . '/answers', array( 'content' => 'Open the settings screen first.' ) ) );
		$this->assertSame( 'normal', $good['status'] );
		$spam = $this->data( $this->request( 'POST', '/questions/' . $question->id . '/answers', array( 'content' => 'Visit my casino for the answer.' ) ) );
		$this->assertSame( 'queued', $spam['status'] );
		$this->assertSame( 'queued', $this->data( $this->request( 'POST', '/posts/' . $good['id'] . '/comments', array( 'content' => 'The casino has the answer.' ) ) )['status'] );
		$thanks = $this->data( $this->request( 'POST', '/posts/' . $good['id'] . '/comments', array( 'content' => 'Thanks, that helped a lot.' ) ) );
		$this->assertSame( 'normal', $thanks['status'] );

		// A value that is no boolean changes nothing, whatever the settings say.
		add_filter( 'easyq_pre_answer_approved', '__return_null', 20 );
		$this->assertSame( 'normal', $this->data( $this->request( 'POST', '/questions/' . $question->id . '/answers', array( 'content' => 'An answer while a filter says nothing.' ) ) )['status'] );
		remove_filter( 'easyq_pre_answer_approved', '__return_null', 20 );

		// An edit runs the same check, with the ID of the post.
		$calls  = array();
		$edited = $this->data( $this->request( 'PUT', '/answers/' . $good['id'], array( 'content' => 'Open the casino screen first.' ) ) );
		$this->assertSame( 'queued', $edited['status'] );
		$this->assertSame( 'easyq_pre_answer_approved', $calls[0][0] );
		$this->assertTrue( $calls[0][1], 'The settings would not moderate the edit.' );
		$this->assertSame( $good['id'], $calls[0][2]['id'] );
		$this->assertSame( 'queued', $this->data( $this->request( 'PUT', '/comments/' . $thanks['id'], array( 'content' => 'Thanks, the casino helped a lot.' ) ) )['status'] );
		$mine = $this->data(
			$this->request(
				'POST',
				'/questions',
				array(
					'title'   => 'How do I order the widgets of a page?',
					'content' => 'They come in the wrong order.',
					'tags'    => array( 'widgets' ),
				)
			)
		);
		$this->assertSame( 'normal', $mine['status'] );
		$this->assertSame( 'queued', $this->data( $this->request( 'PUT', '/questions/' . $mine['id'], array( 'content' => 'They come in the order of the casino.' ) ) )['status'] );
		$this->assertSame( array( 'easyq_pre_answer_approved', 'easyq_pre_comment_approved', 'easyq_pre_question_approved', 'easyq_pre_question_approved' ), array_column( $calls, 0 ) );

		foreach ( array( 'question', 'answer', 'comment' ) as $type ) {
			remove_filter( "easyq_pre_{$type}_approved", $hold );
		}

		// The other way: the settings moderate, the plugin knows the author.
		Options::update(
			'spam',
			array(
				'moderate_by_points'    => true,
				'moderate_points_limit' => 100000,
			)
		);
		$this->assertSame( 'queued', $this->data( $this->request( 'POST', '/questions/' . $question->id . '/answers', array( 'content' => 'An answer the settings hold back.' ) ) )['status'] );
		$told = null;
		$pass = static function ( bool $approved ) use ( &$told ): bool {
			$told = $approved;

			return true;
		};
		add_filter( 'easyq_pre_answer_approved', $pass );
		$this->assertSame( 'normal', $this->data( $this->request( 'POST', '/questions/' . $question->id . '/answers', array( 'content' => 'An answer the plugin lets through.' ) ) )['status'] );
		$this->assertFalse( $told, 'The filter is told what the settings say.' );
		remove_filter( 'easyq_pre_answer_approved', $pass );

		// A value that is no boolean changes nothing; a refused post never reaches the filter.
		add_filter( 'easyq_pre_answer_approved', '__return_null' );
		$this->assertSame( 'queued', $this->data( $this->request( 'POST', '/questions/' . $question->id . '/answers', array( 'content' => 'An answer with a filter that says nothing.' ) ) )['status'] );
		remove_filter( 'easyq_pre_answer_approved', '__return_null' );
		$asked_for = 0;
		$count     = static function ( bool $approved ) use ( &$asked_for ): bool {
			++$asked_for;

			return $approved;
		};
		$refuse    = static function ( \WP_Error $errors ): \WP_Error {
			$errors->add( 'refused', 'No.' );

			return $errors;
		};
		add_filter( 'easyq_pre_answer_approved', $count );
		add_filter( 'easyq_answer_errors', $refuse );
		$this->assertSame( 400, $this->request( 'POST', '/questions/' . $question->id . '/answers', array( 'content' => 'An answer another plugin refuses.' ) )->get_status() );
		$this->assertSame( 0, $asked_for );
		remove_filter( 'easyq_answer_errors', $refuse );
		remove_filter( 'easyq_pre_answer_approved', $count );
	}

	public function test_a_plugin_hears_that_the_points_of_a_user_changed(): void {
		global $wpdb;
		$author = $this->user();
		$voter  = $this->user();
		$this->ask( $author );

		// Nobody listens: a change reads the points no extra time.
		$reads = 0;
		$count = static function ( string $query ) use ( &$reads ): string {
			$reads += preg_match( '/^SELECT .*userpoints/s', $query );

			return $query;
		};
		add_filter( 'query', $count );
		$question = $this->ask( $author, 'A second question of the author' );
		$silent   = $reads;
		remove_filter( 'query', $count );

		$heard  = array();
		$listen = static function ( int $user_id, int $points, int $before ) use ( &$heard ): void {
			$heard[] = array( $user_id, $points, $before );
		};
		add_action( 'easyq_updated_user_points', $listen, 10, 3 );
		$reads = 0;
		add_filter( 'query', $count );
		$this->ask( $author, 'A third question of the author' );
		remove_filter( 'query', $count );
		$this->assertGreaterThan( $silent, $reads, 'The points before and after are read only for a listener.' );

		$now = Services::points()->get( (int) $author->user_id );
		$this->assertSame( array( array( (int) $author->user_id, $now, $now - 20 ) ), $heard );

		// A vote changes the points of the author; the stored total is what the action says.
		$heard = array();
		Services::votes()->vote( $voter, $question, 1 );
		$mine = array_values( array_filter( $heard, static fn ( array $call ): bool => (int) $author->user_id === $call[0] ) );
		$this->assertCount( 1, $mine );
		$this->assertSame( $now, $mine[0][2] );
		$this->assertGreaterThan( $now, $mine[0][1] );
		$this->assertSame( $mine[0][1], (int) $wpdb->get_var( $wpdb->prepare( 'SELECT points FROM %i WHERE user_id = %d', \EasyQ\Database\Schema::table( 'userpoints' ), $author->user_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the stored total in a test.

		// Bonus points are a change; counting again without a change is none.
		$heard = array();
		Services::points()->set_bonus( (int) $author->user_id, 7 );
		$this->assertSame( array( array( (int) $author->user_id, $mine[0][1] + 7, $mine[0][1] ) ), $heard );
		$heard = array();
		Services::points()->update_all( (int) $author->user_id );
		$this->assertSame( array(), $heard );
		remove_action( 'easyq_updated_user_points', $listen );
	}

	public function test_a_plugin_adds_an_email_template_that_is_listed_edited_and_sent_as_those_of_easyq(): void {
		$own = array_keys( Templates::defaults() );
		$add = static fn (): array => array(
			'badge_earned' => array(
				'subject'      => 'You earned a badge on ###SITENAME###',
				'body'         => "###USERNAME###, you earned the badge ###BADGE###.\n\n###URL###",
				'label'        => 'Badge earned',
				'audience'     => 'The user',
				'placeholders' => array(
					'###BADGE###' => 'Name of the badge',
					'###URL###'   => 'A meaning easyQ already gave',
					'no-token'    => 'Left out',
				),
			),
			// Left out: named like a template of easyQ, incomplete, a name that is none.
			'q_answered'   => array(
				'subject' => 'Taken over',
				'body'    => 'Taken over',
				'label'   => 'Taken over',
			),
			'no_label'     => array(
				'subject' => 'A subject',
				'body'    => 'A text',
			),
			'Bad Name'     => array(
				'subject' => 'A subject',
				'body'    => 'A text',
				'label'   => 'A label',
			),
			'no_array'     => 'text',
		);
		add_filter( 'easyq_email_templates', $add );

		$this->assertSame( array_merge( $own, array( 'badge_earned' ) ), array_keys( Templates::defaults() ) );
		$this->assertEqualsCanonicalizing( array_keys( Templates::defaults() ), array_keys( Templates::info() ) );
		$this->assertSame( 'badge_earned', array_key_last( Templates::info() ), 'After those of easyQ.' );
		$this->assertStringNotContainsString( 'Taken over', Templates::defaults()['q_answered']['subject'] );
		$this->assertSame(
			array(
				'label'    => 'Badge earned',
				'audience' => 'The user',
			),
			Templates::info()['badge_earned']
		);
		$this->assertSame( array( '###BADGE###', '###URL###', '###SITENAME###', '###SITEURL###', '###USERNAME###', '###EMAIL###' ), Templates::placeholders( 'badge_earned' ) );
		$this->assertSame( 'Name of the badge', Templates::placeholder_descriptions()['###BADGE###'] );
		$this->assertSame( 'Address of the post or the profile', Templates::placeholder_descriptions()['###URL###'] );
		$this->assertArrayNotHasKey( 'no-token', Templates::placeholder_descriptions() );

		// The setting takes it, as the screen of the templates saves it.
		Templates::register_setting();
		$this->assertArrayHasKey( 'badge_earned', get_registered_settings()[ Templates::OPTION ]['show_in_rest']['schema']['properties'] );

		// Listed and edited through the REST API, as the screen does it.
		wp_set_current_user( $this->administrator() );
		$this->assertContains( 'badge_earned', array_column( $this->data( $this->request( 'GET', '/email-templates' ) ), 'name' ) );
		$saved = $this->request(
			'PUT',
			'/email-templates/badge_earned',
			array(
				'subject' => 'A badge for you',
				'body'    => 'Badge: ###BADGE###',
			)
		);
		$this->assertSame( 200, $saved->get_status() );
		$this->assertTrue( Templates::is_edited( 'badge_earned' ) );

		// Sent by the plugin, through the filters of easyQ.
		reset_phpmailer_instance();
		// The test site runs on localhost, and PHPMailer refuses core's default sender wordpress@localhost.
		add_filter( 'wp_mail_from', static fn ( string $from ): string => str_ends_with( $from, '@localhost' ) ? 'wordpress@example.com' : $from );
		$user = get_userdata( (int) $this->user()->user_id );
		$send = static fn (): int => ( new Mailer() )->send( 'badge_earned', array( new Recipient( $user->user_email, $user->ID, $user->display_name ) ), static fn (): array => array( '###BADGE###' => 'First answer' ) );
		$this->assertSame( 1, $send() );
		$mail = tests_retrieve_phpmailer_instance()->mock_sent[0];
		$this->assertSame( 'A badge for you', $mail['subject'] );
		$this->assertStringContainsString( 'Badge: First answer', $mail['body'] );
		$stop = static fn ( bool $send, string $name ): bool => 'badge_earned' === $name ? false : $send;
		add_filter( 'easyq_send_email', $stop, 10, 2 );
		$this->assertSame( 0, $send() );
		remove_filter( 'easyq_send_email', $stop );

		// Back to the text of the plugin.
		Templates::reset( 'badge_earned' );
		$this->assertSame( 'You earned a badge on ###SITENAME###', Templates::get( 'badge_earned' )['subject'] ?? null );

		// Without the plugin the template is gone; a filter that returns no list adds nothing.
		remove_filter( 'easyq_email_templates', $add );
		$this->assertSame( $own, array_keys( Templates::defaults() ) );
		add_filter( 'easyq_email_templates', '__return_false' );
		$this->assertEqualsCanonicalizing( $own, array_keys( Templates::info() ) );
		remove_filter( 'easyq_email_templates', '__return_false' );
	}
}
