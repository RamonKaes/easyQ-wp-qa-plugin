<?php
/**
 * Tests for rules whose mutations stayed green on both suites in the cross-check.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Admin\Profile_Screen;
use EasyQ\Database\Schema;
use EasyQ\Limits\Limits;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Blocked_Names;
use EasyQ\Users\Levels;
use EasyQ\Users\Permits;
use EasyQ\Users\User_Status;

/**
 * Each test holds one rule that the tests of its class pass over (F-231): they check the
 * common case, these the edge that decides.
 *
 * @covers \EasyQ\Limits\Limits
 * @covers \EasyQ\Users\Permissions
 * @covers \EasyQ\REST\Controller
 * @covers \EasyQ\REST\Posts_Controller
 * @covers \EasyQ\Users\Blocked_Names
 * @covers \EasyQ\Messages\Messages
 * @covers \EasyQ\Admin\Profile_Screen
 * @covers \EasyQ\Posts\Moderation_Query
 * @covers \EasyQ\Posts\Post_Repository
 * @covers \EasyQ\Privacy\IP_Retention
 * @covers \EasyQ\Users\User_Status
 * @covers \EasyQ\Posts\Post_Service
 * @covers \EasyQ\Newsletter\Newsletter
 * @covers \EasyQ\Mail\Unsubscribe
 * @covers \EasyQ\Blocks\Render\Users_Render
 */
final class Rule_Gaps_Test extends REST_Test_Case {

	/**
	 * Sets permissions as stored, past the sanitizer that holds the choices of the screen.
	 *
	 * @param array<string, int> $permits Permissions.
	 */
	private function permits( array $permits ): void {
		remove_all_filters( 'sanitize_option_' . Options::option_name( 'permissions' ) );
		Options::update( 'permissions', $permits );
	}

	public function test_flags_on_comments_count_toward_the_limit_of_flags(): void {
		Options::update( 'spam', array( 'max_rate_user_flags' => 1 ) );
		$question = $this->ask( $this->user() );
		$comment  = $this->comment( $this->user(), $question, $question, 'A comment to flag.' );
		$flagger  = $this->user();

		Services::votes()->flag( $flagger, $comment, $question );

		$this->assertSame( 0, Services::limits()->remaining( Limits::FLAGS, $flagger ) );
	}

	public function test_an_answer_turned_into_a_comment_counts_toward_the_limit_of_comments(): void {
		Options::update( 'spam', array( 'max_rate_user_cs' => 1 ) );
		$question = $this->ask( $this->user() );
		$author   = $this->user();
		$answer   = $this->answer( $author, $question, 'An answer that becomes a comment.' );

		Services::post_service()->answer_to_comment( $author, $answer, $question, $question->id, 'An answer that becomes a comment.', '', null );

		$this->assertSame( 0, Services::limits()->remaining( Limits::COMMENTS, $author ) );
	}

	public function test_a_page_has_at_most_100_items(): void {
		$this->assertSame( 400, $this->request( 'GET', '/questions', array( 'per_page' => 101 ) )->get_status() );
		$this->assertSame( 200, $this->request( 'GET', '/questions', array( 'per_page' => 100 ) )->get_status() );
	}

	public function test_hidden_posts_cannot_be_edited_flagged_unflagged_or_reopened(): void {
		Options::update( 'spam', array( 'flagging_of_posts' => true ) );
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$flagger  = $this->user();
		Services::votes()->flag( $flagger, $answer, $question );
		Services::post_service()->close_with_note( Actor::system(), $question, 'Closed first.' );
		$admin = new Actor( $this->administrator() );

		Services::post_service()->set_answer_status( Actor::system(), $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		Services::post_service()->set_question_status( Actor::system(), $this->post( $question->id ), Post::STATUS_HIDDEN );

		$answer_rules = Services::permissions()->post_rules( $this->post( $answer->id ), $flagger, $this->post( $question->id ) );
		$this->assertFalse( $answer_rules['unflaggable'], 'Unflag' );
		$this->assertFalse( Services::permissions()->post_rules( $this->post( $answer->id ), $admin, $this->post( $question->id ) )['edit_button'], 'Edit' );
		$this->assertFalse( Services::permissions()->post_rules( $this->post( $answer->id ), new Actor( (int) $this->user()->user_id ), $this->post( $question->id ) )['flag_button'], 'Flag' );
		$this->assertFalse( Services::permissions()->post_rules( $this->post( $question->id ), $admin )['reopenable'], 'Reopen' );
	}

	public function test_the_check_of_blocked_names_passes_on_what_is_no_list_of_errors(): void {
		$names = new Blocked_Names();

		$this->assertNull( $names->check_registration( null, 'anonymous' ) );
		$this->assertSame( 'other', $names->check_registration( 'other', 'anonymous' ) );
	}

	public function test_approved_users_and_above_need_no_confirmed_address(): void {
		$this->permits( array( 'permit_post_q' => Permits::CONFIRMED ) );
		Options::update( 'spam', array( 'confirm_user_emails' => true ) );
		$basic  = $this->user();
		$expert = $this->user();
		foreach ( array( $basic, $expert ) as $user ) {
			update_user_meta( (int) $user->user_id, User_Status::UNCONFIRMED_META, 1 );
		}
		Services::user_levels()->set_level( Actor::system(), (int) $expert->user_id, Levels::EXPERT );

		$this->assertSame( 'confirm', Services::permissions()->error( 'permit_post_q', $basic ) );
		$this->assertNull( Services::permissions()->error( 'permit_post_q', $expert ) );
	}

	public function test_deleting_the_wall_posts_of_others_needs_both_permissions(): void {
		$this->permits(
			array(
				'permit_hide_show'     => Permits::MODERATORS,
				'permit_delete_hidden' => Permits::ADMINS,
			)
		);
		Options::update( 'users', array( 'allow_user_walls' => true ) );
		$owner = get_userdata( $this->take_part( (int) $this->user()->user_id ) );
		$this->assertInstanceOf( \WP_User::class, $owner );
		$id = Services::messages()->post_on_wall( $this->user(), $owner, 'A post on the wall.' );
		$this->assertIsInt( $id );
		$post = Services::messages()->find( $id );
		$this->assertNotNull( $post );

		// A moderator who may hide but not delete hidden posts, as Question2Answer asks for both.
		$this->assertFalse( Services::messages()->can_delete_wall_post( new Actor( (int) $this->user( 'editor' )->user_id ), $post ) );
		$this->assertTrue( Services::messages()->can_delete_wall_post( new Actor( $this->administrator() ), $post ) );
	}

	public function test_managers_set_the_levels_of_users_of_their_own_level(): void {
		$manager = self::factory()->user->create();
		$other   = self::factory()->user->create();
		foreach ( array( $manager, $other ) as $user ) {
			Services::user_levels()->set_level( Actor::system(), $user, Levels::ADMIN );
		}
		$can = new \ReflectionMethod( Profile_Screen::class, 'can_set_levels' );

		$this->assertTrue( $can->invoke( new Profile_Screen(), new Actor( $manager ), $other ) );
	}

	public function test_an_author_shows_a_post_they_hid_again_only_without_flags(): void {
		Options::update( 'spam', array( 'flagging_of_posts' => true ) );
		$question = $this->ask( $this->user() );
		$author   = $this->user();
		$answer   = $this->answer( $author, $question );

		Services::post_service()->set_answer_status( $author, $answer, $question, Post::STATUS_HIDDEN );
		$this->assertTrue( Services::permissions()->post_rules( $this->post( $answer->id ), $author, $question )['reshowable'] );

		// With a flag, as Question2Answer leaves flagged posts to the moderators.
		$GLOBALS['wpdb']->update( Schema::table( 'posts' ), array( 'flag_count' => 1 ), array( 'id' => $answer->id ) );
		Services::posts()->forget( $answer->id );
		$this->assertFalse( Services::permissions()->post_rules( $this->post( $answer->id ), $author, $question )['reshowable'] );
	}

	public function test_only_an_answer_of_the_question_can_be_selected(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker );
		$other    = $this->answer( $this->user(), $this->ask( $this->user(), 'Another question here' ) );
		wp_set_current_user( (int) $asker->user_id );

		$this->assertGreaterThanOrEqual( 400, $this->request( 'PATCH', '/questions/' . $question->id, array( 'selected_answer' => $other->id ) )->get_status() );
		$this->assertNull( $this->post( $question->id )->selected_child_id );
	}

	public function test_the_search_of_the_posts_screen_takes_wildcards_literally(): void {
		$this->ask( $this->user(), 'A question without any special character' );

		$found = Services::moderation_query()->find(
			new Actor( $this->administrator() ),
			array(
				'view'   => 'all',
				'search' => '%',
			)
		);

		$this->assertSame( 0, $found['total'] );
	}

	public function test_the_address_of_the_last_change_goes_with_the_age_of_a_post_never_changed(): void {
		global $wpdb;
		$question = $this->ask( new Actor( (int) $this->user()->user_id, null, '192.0.2.5' ) );
		$wpdb->update(
			Schema::table( 'posts' ),
			array(
				'created' => '2020-01-01 00:00:00',
				'updated' => null,
				'last_ip' => \EasyQ\Util\IP::to_binary( '192.0.2.5' ),
			),
			array( 'id' => $question->id )
		);

		Services::posts()->clear_ips_before( '2021-01-01 00:00:00' );

		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT last_ip FROM %i WHERE id = %d', Schema::table( 'posts' ), $question->id ) ) );
	}

	public function test_the_address_a_cookie_last_wrote_from_goes_with_its_age_if_it_never_wrote(): void {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'cookies' ),
			array(
				'id'         => 4242,
				'created'    => '2020-01-01 00:00:00',
				'written'    => null,
				'written_ip' => \EasyQ\Util\IP::to_binary( '192.0.2.6' ),
			)
		);

		\EasyQ\Privacy\IP_Retention::run();

		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT written_ip FROM %i WHERE id = %d', Schema::table( 'cookies' ), 4242 ) ) );
	}

	public function test_super_administrators_moderate_users_of_their_own_level(): void {
		$super  = (int) $this->user()->user_id;
		$target = (int) $this->user()->user_id;
		\EasyQ\Users\Site_Meta::update( $super, \EasyQ\Users\User_Levels::LEVEL_META, Levels::SUPER );
		\EasyQ\Users\Site_Meta::update( $target, \EasyQ\Users\User_Levels::LEVEL_META, Levels::SUPER );
		$this->assertFalse( user_can( $super, 'edit_user', $target ), 'Not through WordPress.' );

		$this->assertTrue( User_Status::may_moderate( new Actor( $super ), $target ) );

		// Below super administrator, only users below the own level, as Question2Answer.
		\EasyQ\Users\Site_Meta::update( $super, \EasyQ\Users\User_Levels::LEVEL_META, Levels::ADMIN );
		\EasyQ\Users\Site_Meta::update( $target, \EasyQ\Users\User_Levels::LEVEL_META, Levels::ADMIN );
		$this->assertFalse( User_Status::may_moderate( new Actor( $super ), $target ) );
	}

	public function test_who_may_edit_a_user_in_wordpress_moderates_them_whatever_their_level(): void {
		$manager = (int) $this->user()->user_id;
		$target  = (int) $this->user()->user_id;
		$this->assertFalse( User_Status::may_moderate( new Actor( $manager ), $target ), 'A subscriber moderates nobody.' );

		$user = get_userdata( $manager );
		$this->assertInstanceOf( \WP_User::class, $user );
		$user->add_cap( 'edit_users' );
		// On multisite core lets only those who manage the users of the network edit others (`map_meta_cap()`).
		$user->add_cap( 'manage_network_users' );
		$this->assertTrue( user_can( $manager, 'edit_user', $target ) );
		$this->assertSame( Levels::BASIC, Services::user_levels()->level( $manager ) );

		$this->assertTrue( User_Status::may_moderate( new Actor( $manager ), $target ) );
	}

	public function test_the_profile_screen_changes_no_status_of_the_own_account_nor_without_moderating(): void {
		$screen        = new Profile_Screen();
		$administrator = $this->administrator();
		$shown         = static fn ( int $user_id ): array => array(
			'confirmed' => User_Status::is_confirmed( $user_id ) ? '1' : '0',
			'approved'  => User_Status::is_approved( $user_id ) ? '1' : '0',
			'blocked'   => User_Status::is_blocked( $user_id ) ? '1' : '0',
		);

		// Unticking the own confirmed address changes nothing.
		$this->assertTrue( User_Status::is_confirmed( $administrator ) );
		$screen->save( $administrator, array( 'easyq_shown' => $shown( $administrator ) ), new Actor( $administrator ) );
		$this->assertTrue( User_Status::is_confirmed( $administrator ) );

		// Nor does someone who may edit users in WordPress but not moderate.
		$manager = (int) $this->user()->user_id;
		$user    = get_userdata( $manager );
		$this->assertInstanceOf( \WP_User::class, $user );
		$user->add_cap( 'edit_users' );
		$user->add_cap( 'manage_network_users' );
		$this->assertFalse( user_can( $manager, \EasyQ\Capabilities::MODERATE ) );
		$target = (int) $this->user()->user_id;
		$this->assertTrue( User_Status::is_confirmed( $target ) );
		$screen->save( $target, array( 'easyq_shown' => $shown( $target ) ), new Actor( $manager ) );
		$this->assertTrue( User_Status::is_confirmed( $target ) );

		// The administrator does change the status of another user.
		$screen->save( $target, array( 'easyq_shown' => $shown( $target ) ), new Actor( $administrator ) );
		$this->assertFalse( User_Status::is_confirmed( $target ) );
	}

	public function test_users_of_approved_level_and_above_need_no_approval(): void {
		Options::update( 'spam', array( 'moderate_users' => true ) );
		$this->permits( array( 'permit_post_q' => Permits::APPROVED ) );
		$expert = $this->user();
		\EasyQ\Users\Site_Meta::update( (int) $expert->user_id, User_Status::UNAPPROVED_META, 1 );
		$this->assertTrue( User_Status::awaits_approval( (int) $expert->user_id ) );
		$this->assertSame( 'approve', Services::permissions()->error( 'permit_post_q', $expert ) );

		\EasyQ\Users\Site_Meta::update( (int) $expert->user_id, \EasyQ\Users\User_Levels::LEVEL_META, Levels::EXPERT );

		$this->assertNull( Services::permissions()->error( 'permit_post_q', $expert ) );
	}

	public function test_experts_post_without_moderation_where_moderating_needs_a_higher_level(): void {
		Options::update(
			'spam',
			array(
				'confirm_user_emails'  => true,
				'moderate_unconfirmed' => true,
			)
		);
		$this->permits( array( 'permit_moderate' => Permits::EDITORS ) );
		$expert = $this->user();
		User_Status::unconfirm( (int) $expert->user_id );
		$this->assertSame( 'confirm', Services::permissions()->moderation_reason( $expert ) );

		\EasyQ\Users\Site_Meta::update( (int) $expert->user_id, \EasyQ\Users\User_Levels::LEVEL_META, Levels::EXPERT );
		$this->assertNotNull( Services::permissions()->error( 'permit_moderate', $expert ), 'Experts may not moderate here.' );

		$this->assertNull( Services::permissions()->moderation_reason( $expert ) );
	}

	public function test_flags_are_clearable_only_beyond_the_own_flag(): void {
		$question  = $this->ask( $this->user() );
		$moderator = $this->user( 'editor' );
		Services::votes()->flag( $moderator, $question, $question );
		$rules = Services::permissions()->post_rules( $this->post( $question->id ), $moderator );
		$this->assertTrue( $rules['unflaggable'] );
		$this->assertFalse( $rules['flags_clearable'], 'The own flag is taken back, not cleared.' );

		Services::votes()->flag( $this->user(), $question, $question );

		$this->assertTrue( Services::permissions()->post_rules( $this->post( $question->id ), $moderator )['flags_clearable'] );
		$this->assertTrue( Services::permissions()->post_rules( $this->post( $question->id ), $this->user( 'editor' ) )['flags_clearable'], 'Without an own flag, one is enough.' );
	}

	public function test_selecting_an_answer_closes_only_open_questions_and_unselecting_reopens_only_those(): void {
		Options::update( 'posting', array( 'do_close_on_select' => true ) );
		$asker    = $this->user();
		$question = $this->ask( $asker );
		$answer   = $this->answer( $this->user(), $question );
		Services::post_service()->close_with_note( $this->user( 'editor' ), $question, 'Closed by hand.' );
		$closed = $this->post( $question->id );
		$this->assertNotNull( $closed->closed_by_id );
		$this->events = array();

		Services::post_service()->select_answer( $asker, $closed, $answer->id );
		$this->assertNotContains( 'q_close', $this->event_names(), 'Already closed by a note.' );

		Services::post_service()->select_answer( $asker, $this->post( $question->id ), null );
		$this->assertNotContains( 'q_reopen', $this->event_names(), 'Closed by a note, not by the selection.' );
		$this->assertNotNull( $this->post( $question->id )->closed_by_id );
		$this->assertTrue( $this->post( $question->id )->is_closed() );

		// A question closed by the selection is reopened when it is taken back.
		$open        = $this->ask( $asker, 'Which theme fits a Q&A site?' );
		$open_answer = $this->answer( $this->user(), $open );
		Services::post_service()->select_answer( $asker, $open, $open_answer->id );
		$this->assertContains( 'q_close', $this->event_names() );
		Services::post_service()->select_answer( $asker, $this->post( $open->id ), null );
		$this->assertContains( 'q_reopen', $this->event_names() );
	}

	public function test_tokens_of_links_are_compared_whole(): void {
		$user  = (int) $this->user()->user_id;
		$token = \EasyQ\Newsletter\Newsletter::token( $user );
		$this->assertTrue( \EasyQ\Newsletter\Newsletter::verify( $user, $token ) );
		$this->assertFalse( \EasyQ\Newsletter\Newsletter::verify( $user, '' ) );
		$this->assertFalse( \EasyQ\Newsletter\Newsletter::verify( $user, substr( $token, 0, 8 ) ) );

		$visitor  = new Actor( null, 4711, '192.0.2.9' );
		$question = $this->post( Services::post_service()->create_question( $visitor, 'A question without an account', 'Text.', '', array(), null, 'someone@example.com' ) );
		$confirm  = \EasyQ\Mail\Unsubscribe::confirm_token( $question );
		$this->assertTrue( \EasyQ\Mail\Unsubscribe::verify_confirm( $question, $confirm ) );
		$this->assertFalse( \EasyQ\Mail\Unsubscribe::verify_confirm( $question, '' ) );
		$this->assertFalse( \EasyQ\Mail\Unsubscribe::verify_confirm( $question, substr( $confirm, 0, 8 ) ) );
	}

	public function test_the_about_text_and_fields_of_several_lines_are_escaped_on_the_profile(): void {
		$field_id = Services::user_fields()->create( 'hobbies', 'Hobbies', \EasyQ\Users\User_Field::FLAG_MULTI_LINE, null );
		$this->assertIsInt( $field_id );
		$user = $this->take_part( self::factory()->user->create() );
		// Stored past the sanitizing on saving, as an import or another plugin may write them.
		update_user_meta( $user, 'description', '<em>About</em>' );
		$field = null;
		foreach ( Services::user_fields()->all() as $candidate ) {
			$field = 'hobbies' === $candidate->name ? $candidate : $field;
		}
		$this->assertNotNull( $field );
		update_user_meta( $user, $field->meta_key(), "<em>Walruses</em>\nand seals" );
		$profile = get_userdata( $user );
		$this->assertInstanceOf( \WP_User::class, $profile );
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'user', $profile ) );

		$html = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-fields /--><!-- /wp:easyq/user -->' );
		\EasyQ\Blocks\Block_Context::router()->set_current( null );

		$this->assertStringContainsString( '&lt;em&gt;About&lt;/em&gt;', $html );
		$this->assertStringContainsString( '&lt;em&gt;Walruses&lt;/em&gt;<br />', $html );
		$this->assertStringNotContainsString( '<em>', $html );
	}

	public function test_the_error_of_a_form_shows_only_where_the_form_does(): void {
		$question = $this->ask( $this->user() );
		$this->assertTrue(
			\EasyQ\Blocks\Render\Forms::shows_its_error(
				array(
					'form'   => 'ask',
					'target' => 0,
				)
			),
			'Forms of their own page.'
		);
		$this->assertTrue(
			\EasyQ\Blocks\Render\Forms::shows_its_error(
				array(
					'form'   => 'answer',
					'target' => $question->id,
				)
			)
		);

		// A tab that stayed open while the question was hidden sends to a page without the form.
		Services::post_service()->set_question_status( $this->user( 'editor' ), $question, Post::STATUS_HIDDEN );
		$this->assertFalse(
			\EasyQ\Blocks\Render\Forms::shows_its_error(
				array(
					'form'   => 'answer',
					'target' => $question->id,
				)
			)
		);
		$this->assertFalse(
			\EasyQ\Blocks\Render\Forms::shows_its_error(
				array(
					'form'   => 'comment',
					'target' => 999999,
				)
			),
			'A post deleted in the meantime.'
		);
	}

	public function test_posts_of_members_need_no_confirmation_and_posts_without_address_none_to_give(): void {
		$question = $this->ask( $this->user() );
		$this->assertTrue( \EasyQ\Mail\Unsubscribe::is_confirmed( $question ), 'The address of the account.' );

		$visitor = new Actor( null, 4711, '192.0.2.9' );
		$silent  = $this->post( Services::post_service()->create_question( $visitor, 'A question without an address', 'Text.' ) );
		$this->assertNull( $silent->notify );
		\EasyQ\Mail\Unsubscribe::confirm( $silent );
		$this->assertSame( '', get_metadata( 'easyq_post', $silent->id, \EasyQ\Mail\Unsubscribe::CONFIRMED_META, true ) );
	}

	public function test_voters_whose_accounts_are_gone_are_left_out(): void {
		Options::update( 'permissions', array( 'permit_view_voters_flaggers' => Permits::USERS ) );
		$question = $this->ask( $this->user() );
		$voter    = $this->user();
		$gone     = $this->user();
		Services::votes()->vote( $voter, $question, 1 );
		Services::votes()->vote( $gone, $question, -1 );
		global $wpdb;
		// Deleted without the cleanup of the plugin, as a row may outlive its user.
		$wpdb->delete( $wpdb->users, array( 'ID' => (int) $gone->user_id ) );
		clean_user_cache( (int) $gone->user_id );
		\EasyQ\Votes\Votes::forget();

		[ $voters ] = \EasyQ\REST\Post_Formatter::voters_flaggers( $this->post( $question->id ) );

		$this->assertSame( array( (int) $voter->user_id ), array_column( $voters, 'id' ) );
	}

	public function test_a_refusal_the_wall_finds_after_the_check_is_handed_on_as_it_is(): void {
		Options::update( 'users', array( 'allow_user_walls' => true ) );
		$owner = $this->take_part( (int) $this->user()->user_id );
		wp_set_current_user( 0 );
		$request = new \WP_REST_Request( 'POST', '/easyq/v1/users/' . $owner . '/wall' );
		$request->set_param( 'id', $owner );
		$request->set_param( 'content', 'Hello.' );

		// The callback alone, as when the state changes between the check of the route and the callback.
		$result = ( new \EasyQ\REST\Messages_Controller() )->create_wall_post( $request );

		$this->assertWPError( $result );
		$this->assertNotSame( 'rest_invalid_param', $result->get_error_code(), 'A refusal is no invalid parameter.' );
		$profile = get_userdata( $owner );
		$this->assertInstanceOf( \WP_User::class, $profile );
		$reason = Services::messages()->wall_error( new Actor(), $profile );
		$this->assertNotNull( $reason );
		$this->assertSame( \EasyQ\Messages\Messages::refused( $reason, 'create_wall_post' )->get_error_code(), $result->get_error_code() );
	}
}
