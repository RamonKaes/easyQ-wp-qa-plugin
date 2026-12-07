<?php
/**
 * Tests for paths of the services that few requests take.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Schema;
use EasyQ\Feedback\Feedback;
use EasyQ\Messages\Messages;
use EasyQ\Points\Points;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Avatar_Editor_Imagick;
use EasyQ\Users\Avatars;
use EasyQ\Users\User_Status;

/**
 * Each test takes one path that no other test took: a refusal of feedback, walls and messages
 * with its code and words, the comment a visitor wrote and claims as a user, data stored before
 * a rule existed, a file that only begins like an image, a registration in another language
 * than the request.
 *
 * @covers \EasyQ\Feedback\Feedback
 * @covers \EasyQ\Messages\Messages
 * @covers \EasyQ\REST\REST_Errors
 * @covers \EasyQ\Posts\Post_Service
 * @covers \EasyQ\Posts\Post_Repository
 * @covers \EasyQ\Posts\Question_Query
 * @covers \EasyQ\Users\Permissions
 * @covers \EasyQ\Users\Avatars
 * @covers \EasyQ\Users\Avatar_Editor_Imagick
 * @covers \EasyQ\Users\Registration
 */
final class Seldom_Paths_Test extends REST_Test_Case {

	/**
	 * Removes what a test left in the request.
	 */
	public function tear_down(): void {
		unset( $_POST['easyq_register'], $_POST['easyq_newsletter'] );
		while ( is_locale_switched() ) {
			restore_previous_locale();
		}

		parent::tear_down();
	}

	public function test_a_blocked_user_is_told_why_feedback_is_refused(): void {
		reset_phpmailer_instance();
		Options::update( 'emails', array( 'feedback_email' => 'owner@example.org' ) );
		$user_id = $this->login();
		User_Status::block( Actor::system(), $user_id );
		$this->assertTrue( User_Status::is_blocked( $user_id ) );

		$response = $this->request( 'POST', '/feedback', array( 'message' => 'The search could be better.' ) );

		$this->assertSame( 403, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'easyq_userblock', $response->as_error()?->get_error_code() );
		$this->assertSame( 'Your account is blocked.', $response->as_error()?->get_error_message() );
		$this->assertSame( array(), tests_retrieve_phpmailer_instance()->mock_sent );

		// The service answers the same to a caller that is no route.
		$refused = Services::feedback()->send( Actor::user( $user_id ), 'The search could be better.' );
		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'easyq_userblock', $refused->get_error_code() );
	}

	public function test_a_refusal_of_feedback_by_level_has_the_code_of_core_for_a_new_item(): void {
		// A user, as core answers 403 to a user and 401 to a visitor.
		$this->login();
		$refused = Feedback::refused( 'level' );

		$this->assertSame( 'rest_cannot_create', $refused->get_error_code() );
		$this->assertSame( 'Sorry, you are not allowed to send feedback.', $refused->get_error_message() );
		$this->assertSame( array( 'status' => 403 ), $refused->get_error_data() );

		// The reasons of the form itself keep the code of easyQ.
		$this->assertSame( 'easyq_off', Feedback::refused( 'off' )->get_error_code() );
		$this->assertSame( array( 'status' => 429 ), Feedback::refused( 'limit' )->get_error_data() );
	}

	public function test_a_visitor_who_sends_a_private_message_through_the_service_is_asked_to_log_in(): void {
		$to = get_userdata( $this->take_part( (int) $this->user()->user_id ) );
		$this->assertInstanceOf( \WP_User::class, $to );
		$before = count( Services::messages()->all_of( $to->ID ) );

		$refused = Services::messages()->send( new Actor( null, null, '192.0.2.9' ), $to, 'A private message of a visitor.' );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'rest_message_login_required', $refused->get_error_code() );
		$this->assertSame( 'Sorry, you must be logged in to send a private message.', $refused->get_error_message() );
		$this->assertSame( array( 'status' => 401 ), $refused->get_error_data() );
		$this->assertSame( $before, count( Services::messages()->all_of( $to->ID ) ), 'Nothing is stored.' );

		// A user the level refuses gets the code of core for a new item.
		$level = Messages::refused( 'level' );
		$this->assertSame( 'rest_cannot_create', $level->get_error_code() );
		$this->assertSame( 'Sorry, you are not allowed to send private messages.', $level->get_error_message() );
	}

	public function test_the_service_refuses_a_post_on_a_wall_while_walls_are_off(): void {
		$owner  = get_userdata( $this->take_part( (int) $this->user()->user_id ) );
		$author = $this->user();
		$this->assertInstanceOf( \WP_User::class, $owner );
		$this->assertNull( Services::messages()->wall_error( $author, $owner ) );
		Options::update( 'users', array( 'allow_user_walls' => false ) );

		$this->assertSame( 'walls_off', Services::messages()->wall_error( $author, $owner ) );
		// Also for the owner, whom a wish of their own would not stop.
		$this->assertSame( 'walls_off', Services::messages()->wall_error( Actor::user( $owner->ID ), $owner ) );

		$refused = Services::messages()->post_on_wall( $author, $owner, 'A post on the wall of another user.' );
		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'easyq_walls_off', $refused->get_error_code() );
		$this->assertSame( 'User walls are turned off.', $refused->get_error_message() );
		$this->assertSame( array( 'status' => 403 ), $refused->get_error_data() );
		$this->assertSame( array(), Services::messages()->all_of( $owner->ID ) );
	}

	public function test_every_reason_of_walls_and_messages_has_its_own_words(): void {
		$this->assertSame( 'You have reached the limit for this hour. Please try again later.', Messages::reason_message( 'limit' ) );
		$this->assertSame( 'Please log in first.', Messages::reason_message( 'login' ) );
		$this->assertSame( 'Your account must be approved first.', Messages::reason_message( 'approve' ) );
		$this->assertSame( 'Please confirm your email address first.', Messages::reason_message( 'confirm' ) );
		$this->assertSame( 'Sorry, you are not allowed to do that.', Messages::reason_message( 'level' ) );
	}

	public function test_a_user_claims_what_they_wrote_as_a_visitor_whatever_its_type(): void {
		$asker    = $this->user();
		$service  = Services::post_service();
		$visitor  = new Actor( null, 4713, '192.0.2.10' );
		$open     = $this->ask( $asker );
		$question = $this->post( $service->create_question( $visitor, 'A question of a visitor to claim', 'Asked before the account existed.', '', array(), null, null, 'Guest' ) );
		$answer   = $this->post( $service->create_answer( $visitor, $open, 'An anonymous answer to claim.', '', null, 'Guest' ) );
		$other    = $this->answer( $this->user(), $open );
		$comment  = $this->post( $service->create_comment( $visitor, $open, $other, 'An anonymous comment to claim.', '', null, 'Guest' ) );
		$user_id  = (int) $this->user()->user_id;
		$claimer  = new Actor( $user_id, 4713 );
		$stranger = new Actor( $user_id, 4714 );

		$permissions = Services::permissions();
		foreach ( array( $question, $answer, $comment ) as $post ) {
			$this->assertTrue( $permissions->post_rules( $post, $claimer )['claimable'], $post->type );
			$this->assertFalse( $permissions->post_rules( $post, $stranger )['claimable'], $post->type );
		}
		// Who may not write a post of the type does not claim one: each type asks its own permission.
		foreach ( array(
			'permit_post_q' => $question,
			'permit_post_a' => $answer,
			'permit_post_c' => $comment,
		) as $option => $post ) {
			$default = Options::get_int( 'permissions', $option );
			Options::update( 'permissions', array( $option => \EasyQ\Users\Permits::EXPERTS ) );
			$this->assertSame( \EasyQ\Users\Permits::EXPERTS, Options::get_int( 'permissions', $option ) );
			$claimable = array_map( static fn ( Post $one ): bool => $permissions->post_rules( $one, $claimer )['claimable'], array( $question, $answer, $comment ) );
			Options::update( 'permissions', array( $option => $default ) );
			$this->assertSame( array( $post !== $question, $post !== $answer, $post !== $comment ), $claimable, $option );
		}

		$this->assertSame( 0, Services::points()->stats( $user_id )[ Points::COMMENTS ] ?? 0 );
		$service->claim( $claimer, $comment );

		$this->assertSame( $user_id, $this->post( $comment->id )->user_id );
		$this->assertSame( 1, Services::points()->stats( $user_id )[ Points::COMMENTS ] ?? 0, 'The comment counts for the user now.' );
		$this->assertSame( 0, Services::points()->stats( $user_id )[ Points::ANSWERS ] ?? 0 );
	}

	public function test_the_edit_context_of_each_type_follows_its_own_permission(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		$reader   = $this->user();
		$posts    = array( $question, $answer, $comment );
		$options  = array( 'permit_edit_q', 'permit_edit_a', 'permit_edit_c' );

		$permissions = Services::permissions();
		$editable    = static fn (): array => array_map( static fn ( Post $post ): bool => $permissions->post_rules( $post, $reader )['editable'], $posts );
		// By default editing the posts of others takes a level a new user does not have.
		$this->assertSame( array( false, false, false ), $editable() );

		// Each type opens with its own setting, and only that type.
		foreach ( $options as $index => $option ) {
			$default = Options::get_int( 'permissions', $option );
			Options::update( 'permissions', array( $option => \EasyQ\Users\Permits::USERS ) );
			$this->assertSame( \EasyQ\Users\Permits::USERS, Options::get_int( 'permissions', $option ) );
			$expected           = array( false, false, false );
			$expected[ $index ] = true;
			$this->assertSame( $expected, $editable(), $option );
			Options::update( 'permissions', array( $option => $default ) );
		}
	}

	public function test_deleting_a_hidden_answer_that_is_still_selected_clears_the_selection(): void {
		global $wpdb;
		$asker    = $this->user();
		$question = $this->ask( $asker );
		$answer   = $this->answer( $this->user(), $question );
		$service  = Services::post_service();
		$this->assertTrue( $service->set_answer_status( Actor::system(), $answer, $question, Post::STATUS_HIDDEN ) );
		// Data stored before hiding an answer cleared the selection: the hidden answer is still selected.
		$wpdb->update( Schema::table( 'posts' ), array( 'selected_child_id' => $answer->id ), array( 'id' => $question->id ) );
		Services::posts()->forget( $question->id );
		Services::points()->update( (int) $asker->user_id, array( Points::SELECTIONS ) );
		$this->assertSame( 1, Services::points()->stats( (int) $asker->user_id )[ Points::SELECTIONS ] );
		$stale = $this->post( $question->id );
		$this->assertSame( $answer->id, $stale->selected_child_id );

		$this->assertTrue( $service->delete_answer( Actor::system(), $this->post( $answer->id ), $stale ) );

		Services::posts()->forget( $question->id );
		$this->assertNull( $this->post( $question->id )->selected_child_id );
		$this->assertSame( 0, Services::points()->stats( (int) $asker->user_id )[ Points::SELECTIONS ], 'The asker no longer has a selection.' );
		$this->assertNull( Services::posts()->find( $answer->id ) );
	}

	public function test_closing_with_a_note_a_question_another_request_reopened_ends_in_a_conflict(): void {
		$question = $this->ask( $this->user() );
		$service  = Services::post_service();
		$this->assertTrue( $service->close_with_note( Actor::system(), $question, 'Closed for a first reason.' ) );
		$closed = $this->post( $question->id );
		$this->assertNotNull( $closed->closed_by_id );
		// Another moderator reopens it after this request read it closed.
		$this->assertNotNull( $service->reopen( Actor::system(), $closed ) );

		$result = $service->close_with_note( Actor::system(), $closed, 'Closed for a second reason.' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'easyq_changed', $result->get_error_code() );
		Services::posts()->forget( $question->id );
		$this->assertNull( $this->post( $question->id )->closed_by_id, 'The question stays open, without a note.' );
		$this->assertNull( Services::posts()->close_note_of( $this->post( $question->id ) ) );
	}

	public function test_an_author_without_an_account_renames_themselves_while_editing_an_answer_or_a_comment(): void {
		$visitor  = new Actor( null, 4715, '192.0.2.11' );
		$service  = Services::post_service();
		$question = $this->ask( $this->user() );
		$answer   = $this->post( $service->create_answer( $visitor, $question, 'An anonymous answer to edit.', '', null, 'Guest' ) );
		$comment  = $this->post( $service->create_comment( $visitor, $question, $answer, 'An anonymous comment to edit.', '', null, 'Guest' ) );
		$this->assertSame( 'Guest', $answer->author_name );

		$this->assertTrue( $service->edit_answer( $visitor, $answer, $question, 'An anonymous answer, edited.', '', null, 'Alex' ) );
		$this->assertTrue( $service->edit_comment( $visitor, $comment, $question, $answer, 'An anonymous comment, edited.', '', null, 'Sam' ) );

		$this->assertSame( 'Alex', $this->post( $answer->id )->author_name );
		$this->assertSame( 'An anonymous answer, edited.', $this->post( $answer->id )->content );
		$this->assertSame( 'Sam', $this->post( $comment->id )->author_name );

		// Without a name the stored one stays.
		$this->assertTrue( $service->edit_answer( $visitor, $this->post( $answer->id ), $question, 'An anonymous answer, edited twice.', '', null ) );
		$this->assertSame( 'Alex', $this->post( $answer->id )->author_name );
	}

	public function test_replies_loaded_for_a_list_are_not_asked_for_again(): void {
		global $wpdb;
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$empty    = $this->ask( $this->user(), 'A question without any reply yet' );
		$posts    = Services::posts();
		$posts->forget( $question->id );

		$posts->prime_children_of( array( $question->id, $empty->id ) );
		$queries          = $wpdb->num_queries;
		$wpdb->last_error = '';
		$posts->prime_children_of( array( $question->id, (string) $empty->id, $question->id ) );
		$posts->prime_children_of( array() );

		$this->assertSame( $queries, $wpdb->num_queries, 'No statement for what is loaded.' );
		$this->assertSame( '', $wpdb->last_error );
		$this->assertSame( array( $answer->id ), array_keys( $posts->children( $question->id ) ) );
		$this->assertSame( array(), $posts->children( $empty->id ) );
		$this->assertSame( $queries, $wpdb->num_queries, 'The replies come from what was loaded.' );
	}

	public function test_each_list_without_a_filter_takes_the_total_of_its_own_kept_count(): void {
		$asker    = $this->user();
		$answered = $this->ask( $asker, 'A question that has an answer already' );
		$upvoted  = $this->ask( $asker, 'A question whose answer has a vote already' );
		$this->ask( $asker, 'A question nobody has answered so far' );
		$answer = $this->answer( $this->user(), $answered );
		$this->assertTrue( Services::post_service()->select_answer( $asker, $this->post( $answered->id ), $answer->id ) );
		$liked = $this->answer( $this->user(), $upvoted );
		$this->assertTrue( Services::votes()->vote( $this->user(), $liked, 1 ) );

		$total = static fn ( string $source ): int => Services::question_query()->find( array( 'source' => $source ) )['total'];

		$this->assertSame( 3, $total( 'recent' ) );
		$this->assertSame( 1, $total( 'unanswered' ) );
		$this->assertSame( 2, $total( 'unselected' ) );
		$this->assertSame( 2, $total( 'unupvoted' ) );
	}

	public function test_a_file_that_only_begins_like_a_png_is_refused_as_no_image(): void {
		$user_id = (int) $this->user()->user_id;
		$tmp     = wp_tempnam( 'avatar' );
		// The signature of PNG, which core reads the type from, and nothing an image has after it.
		file_put_contents( $tmp, "\x89PNG\r\n\x1a\n" . str_repeat( 'x', 8 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A file of the test.
		$uploads = wp_upload_dir();
		$before  = glob( $uploads['path'] . '/broken*' );

		$result = Avatars::upload(
			$user_id,
			array(
				'name'     => 'broken.png',
				'type'     => 'image/png',
				'tmp_name' => $tmp,
				'size'     => (int) filesize( $tmp ),
				'error'    => UPLOAD_ERR_OK,
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'easyq_avatar_type', $result->get_error_code(), 'Not the number of pixels: the file has none to count.' );
		$this->assertNull( Avatars::attachment_id( $user_id ) );
		$this->assertSame( $before, glob( $uploads['path'] . '/broken*' ), 'No file is left behind.' );
	}

	public function test_an_avatar_asked_for_something_that_names_no_user_stays_the_one_of_core(): void {
		Options::update( 'users', array( 'avatar_allow_upload' => true ) );
		$args = array(
			'size'  => 48,
			'extra' => 'kept',
		);

		foreach ( array( new \stdClass(), array( 'no', 'user' ), null, true ) as $key => $nobody ) {
			$this->assertSame( $args, apply_filters( 'pre_get_avatar_data', $args, $nobody ), "Value $key" ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The filter of core the plugin answers.
		}
		$this->assertStringContainsString( 'gravatar.com', (string) get_avatar_url( new \stdClass() ) );
	}

	public function test_stripping_the_profiles_of_an_image_imagemagick_cannot_read_is_an_error_result(): void {
		$tmp = wp_tempnam( 'avatar' );
		file_put_contents( $tmp, 'This is no image.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A file of the test.
		$editor = new Avatar_Editor_Imagick( $tmp );
		// ImageMagick cannot read the file, and core's editor keeps the empty image it tried with.
		$this->assertInstanceOf( \WP_Error::class, $editor->load() );

		$result = $editor->strip_profiles();
		wp_delete_file( $tmp );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'image_strip_meta_error', $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message() );
	}

	public function test_the_site_form_of_a_sign_up_carries_nothing_without_the_nonce_of_the_user_form(): void {
		$_POST['easyq_newsletter'] = '1';
		$_POST['easyq_register']   = 'not-the-nonce';

		ob_start();
		do_action( 'signup_hidden_fields', 'validate-site' );
		$without = (string) ob_get_clean();

		$_POST['easyq_register'] = wp_create_nonce( 'easyq_register' );
		ob_start();
		do_action( 'signup_hidden_fields', 'validate-site' );
		$with = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'easyq_', $without );
		$this->assertStringContainsString( 'name="easyq_newsletter" value="1"', $with );
		$this->assertStringContainsString( 'name="easyq_register"', $with );
	}

	public function test_the_request_keeps_its_language_after_the_notice_for_a_user_of_another_language(): void {
		Options::update( 'newsletter', array( 'mailing_enabled' => true ) );
		$_POST['easyq_register']   = wp_create_nonce( 'easyq_register' );
		$_POST['easyq_newsletter'] = '1';
		// The new user reads another language than the request, as a plugin that asks for it on registration stores it.
		$languages = static fn ( array $installed ): array => array_merge( $installed, array( 'de_DE' ) );
		$locale    = static function ( int $user_id ): void {
			update_user_meta( $user_id, 'locale', 'de_DE' );
		};
		add_filter( 'get_available_languages', $languages );
		add_action( 'user_register', $locale, 1 );
		add_filter( 'pre_wp_mail', '__return_false' );
		$before   = determine_locale();
		$switches = array();
		$count    = static function ( string $to ) use ( &$switches ): void {
			$switches[] = $to;
		};
		add_action( 'switch_locale', $count );

		$user_id = register_new_user( 'heidi', 'heidi@example.org' );

		remove_action( 'switch_locale', $count );
		remove_filter( 'pre_wp_mail', '__return_false' );
		remove_action( 'user_register', $locale, 1 );
		$switched = is_locale_switched();
		$after    = determine_locale();
		remove_filter( 'get_available_languages', $languages );

		$this->assertIsInt( $user_id );
		$this->assertCount( 1, Services::notices()->for_actor( new Actor( $user_id ) ), 'The notice waits for the user.' );
		$this->assertContains( 'de_DE', $switches, 'The notice is written in the language of the user.' );
		$this->assertFalse( $switched, 'The language of the user is left again.' );
		$this->assertSame( $before, $after );
	}
}
