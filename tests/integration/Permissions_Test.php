<?php
/**
 * Tests for the permission checks.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Limits\Limits;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;
use EasyQ\Users\Permits;
use EasyQ\Users\User_Status;
use EasyQ\Users\Site_Meta;

/**
 * @covers \EasyQ\Users\Permissions
 */
final class Permissions_Test extends Test_Case {

	/**
	 * Creates an actor of a kind.
	 *
	 * @param string $kind Kind of user.
	 * @return Actor
	 */
	private function actor( string $kind ): Actor {
		if ( 'visitor' === $kind ) {
			return new Actor();
		}

		$role  = in_array( $kind, array( 'editor_role', 'admin_role' ), true ) ? ( 'editor_role' === $kind ? 'editor' : 'administrator' ) : 'subscriber';
		$actor = $this->user( $role );
		$id    = (int) $actor->user_id;
		// A member from before users were moderated: an account created while they are waits (F-545).
		Site_Meta::delete( $id, User_Status::UNAPPROVED_META );

		match ( $kind ) {
			'unconfirmed' => User_Status::unconfirm( $id ),
			'unapproved'  => Site_Meta::update( $id, User_Status::UNAPPROVED_META, 1 ),
			'approved'    => User_Status::approve( Actor::system(), $id ),
			'expert'      => Services::user_levels()->set_level( Actor::system(), $id, Levels::EXPERT ),
			'moderator'   => Services::user_levels()->set_level( Actor::system(), $id, Levels::MODERATOR ),
			'blocked'     => User_Status::block( Actor::system(), $id ),
			default       => null,
		};

		return $actor;
	}

	/**
	 * @dataProvider provide_matrix
	 *
	 * @param int         $permit   Threshold.
	 * @param string      $kind     Kind of user.
	 * @param string|null $expected Expected error.
	 */
	public function test_permission_matrix( int $permit, string $kind, ?string $expected ): void {
		Options::update(
			'spam',
			array(
				'confirm_user_emails' => true,
				'moderate_users'      => true,
			)
		);
		// The matrix covers every threshold, also those the settings screen does not
		// offer for this permission, so the range check on saving is left out here.
		remove_all_filters( 'sanitize_option_' . Options::option_name( 'permissions' ) );
		Options::update( 'permissions', array( 'permit_post_q' => $permit ) );

		$this->assertSame( $expected, Services::permissions()->error( 'permit_post_q', $this->actor( $kind ) ) );
	}

	/**
	 * Provides thresholds, kinds of users and the expected result.
	 *
	 * @return array<string, array{int, string, string|null}>
	 */
	public static function provide_matrix(): array {
		$cases = array(
			array( Permits::ALL, 'visitor', null ),
			array( Permits::USERS, 'visitor', 'login' ),
			array( Permits::USERS, 'basic', null ),
			array( Permits::USERS, 'unconfirmed', null ),
			array( Permits::USERS, 'blocked', 'userblock' ),
			array( Permits::CONFIRMED, 'basic', null ),
			array( Permits::CONFIRMED, 'unconfirmed', 'confirm' ),
			array( Permits::CONFIRMED, 'approved', null ),
			array( Permits::APPROVED, 'basic', null ),
			array( Permits::APPROVED, 'unapproved', 'approve' ),
			array( Permits::APPROVED, 'approved', null ),
			array( Permits::EXPERTS, 'basic', 'level' ),
			array( Permits::EXPERTS, 'expert', null ),
			array( Permits::EDITORS, 'expert', 'level' ),
			array( Permits::EDITORS, 'editor_role', null ),
			array( Permits::MODERATORS, 'editor_role', null ),
			array( Permits::MODERATORS, 'moderator', null ),
			array( Permits::ADMINS, 'moderator', 'level' ),
			array( Permits::ADMINS, 'admin_role', null ),
			array( Permits::SUPERS, 'admin_role', 'level' ),
		);

		$named = array();
		foreach ( $cases as [ $permit, $kind, $expected ] ) {
			$named[ "$permit for $kind" ] = array( $permit, $kind, $expected );
		}

		return $named;
	}

	public function test_points_thresholds(): void {
		Options::update(
			'permissions',
			array(
				'permit_post_a'        => Permits::POINTS,
				'permit_post_a_points' => 150,
			)
		);
		$poor = $this->user();
		$rich = $this->user();
		Services::points()->set_bonus( (int) $rich->user_id, 50 );

		$this->assertSame( 'level', Services::permissions()->error( 'permit_post_a', $poor ) );
		$this->assertNull( Services::permissions()->error( 'permit_post_a', $rich ) );
	}

	public function test_category_levels_apply_to_posts_in_the_category_tree(): void {
		$parent = Services::categories()->create( null, 'Parent' );
		$this->assertIsInt( $parent );
		$child = Services::categories()->create( $parent, 'Child' );
		$this->assertIsInt( $child );
		$expert = $this->user();
		Services::user_levels()->set_category_level( Actor::system(), (int) $expert->user_id, $parent, Levels::EDITOR );

		$inside  = $this->ask( $this->user(), 'Question in the child category', 'x', array(), $child );
		$outside = $this->ask( $this->user(), 'Question without category here', 'x' );

		$this->assertNull( Services::permissions()->error( 'permit_edit_q', $expert, $inside ) );
		$this->assertSame( 'level', Services::permissions()->error( 'permit_edit_q', $expert, $outside ) );
		$this->assertTrue( Services::permissions()->post_rules( $inside, $expert )['editable'] );
	}

	public function test_blocked_ip_addresses_and_rate_limits(): void {
		Options::update( 'spam', array( 'block_ips_write' => '192.0.2.1' ) );
		$this->assertSame( 'ipblock', Services::permissions()->error( 'permit_post_q', $this->user() ) );

		Options::update(
			'spam',
			array(
				'block_ips_write'  => '',
				'max_rate_user_qs' => 1,
			)
		);
		$actor = $this->user();
		Services::limits()->increment( Limits::QUESTIONS, $actor );

		$this->assertSame( 'limit', Services::permissions()->error( 'permit_post_q', $actor, null, Limits::QUESTIONS ) );
		$this->assertNull( Services::permissions()->error( 'permit_post_q', $actor ) );
	}

	public function test_required_confirmation_blocks_everything(): void {
		Options::update( 'spam', array( 'confirm_user_required' => true ) );
		$actor = $this->user();
		User_Status::unconfirm( (int) $actor->user_id );

		$this->assertSame( 'confirm', Services::permissions()->error( 'permit_vote_q', $actor ) );
	}

	public function test_moderation_reasons(): void {
		Options::update(
			'spam',
			array(
				'moderate_anon_post'    => true,
				'moderate_users'        => true,
				'moderate_unapproved'   => true,
				'moderate_unconfirmed'  => true,
				'moderate_by_points'    => true,
				'moderate_points_limit' => 101,
			)
		);
		$permissions = Services::permissions();

		$this->assertSame( 'login', $permissions->moderation_reason( new Actor() ) );
		$this->assertSame( 'approve', $permissions->moderation_reason( $this->actor( 'unapproved' ) ) );
		$this->assertSame( 'confirm', $permissions->moderation_reason( $this->actor( 'unconfirmed' ) ) );
		$this->assertSame( 'points', $permissions->moderation_reason( $this->actor( 'basic' ) ) );
		$this->assertNull( $permissions->moderation_reason( $this->actor( 'expert' ) ) );
		$this->assertNull( $permissions->moderation_reason( $this->actor( 'editor_role' ) ) );
		// Exactly the limit is enough, as `qa_user_moderation_reason()` asks for fewer points.
		$basic = $this->actor( 'basic' );
		Options::update( 'spam', array( 'moderate_points_limit' => Services::points()->get( (int) $basic->user_id ) ) );
		$this->assertNull( $permissions->moderation_reason( $basic ) );
		Options::update( 'spam', array( 'moderate_points_limit' => Services::points()->get( (int) $basic->user_id ) + 1 ) );
		$this->assertSame( 'points', $permissions->moderation_reason( $basic ) );

		// Approved for a category is approved there, as Question2Answer compares the level.
		Options::update( 'spam', array( 'moderate_by_points' => false ) );
		$category = Services::categories()->create( null, 'Approved here' );
		$this->assertIsInt( $category );
		$unapproved = $this->actor( 'unapproved' );
		Services::user_levels()->set_category_level( Actor::system(), (int) $unapproved->user_id, $category, Levels::APPROVED );
		$this->assertNull( $permissions->moderation_reason( $unapproved, category_ids: array( $category ) ) );
		$this->assertNull( $permissions->moderation_reason( $unapproved, $this->ask( $this->user(), 'In the category', 'x', array(), $category ) ) );
		$this->assertSame( 'approve', $permissions->moderation_reason( $unapproved ) );
	}

	public function test_threshold_check_for_profile_fields(): void {
		$this->assertTrue( Services::permissions()->meets( Permits::ALL, new Actor() ) );
		$this->assertFalse( Services::permissions()->meets( Permits::EDITORS, $this->user() ) );
		$this->assertTrue( Services::permissions()->meets( Permits::EDITORS, $this->user( 'editor' ) ) );
	}

	public function test_post_rules_for_answers_and_claims(): void {
		Options::update(
			'posting',
			array(
				'allow_self_answer'   => false,
				'allow_multi_answers' => false,
			)
		);
		$asker    = $this->user();
		$answerer = $this->user();
		$question = $this->ask( $asker );
		$answer   = $this->answer( $answerer, $question );
		$children = Services::posts()->children( $question->id );

		$permissions = Services::permissions();
		$this->assertFalse( $permissions->post_rules( $question, $asker, null, array(), $children )['answer_button'] );
		$this->assertFalse( $permissions->post_rules( $question, $answerer, null, array(), $children )['answer_button'] );
		$this->assertTrue( $permissions->post_rules( $question, $this->user(), null, array(), $children )['answer_button'] );
		$this->assertFalse( $permissions->post_rules( $question, $this->user( 'editor' ), null, array(), $children )['deletable'] );
		$this->assertTrue( $permissions->post_rules( $answer, $answerer )['by_user'] );
	}

	public function test_buttons_that_belong_to_one_kind_of_post_are_offered_on_that_kind_only(): void {
		Options::update( 'posting', array( 'allow_close_questions' => true ) );
		Options::update( 'viewing', array( 'show_c_reply_buttons' => true ) );
		$this->assertNotSame( '', Options::get_string( 'general', 'tags_or_categories' ) );
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		// An administrator may do everything, so only the kind of the post decides.
		$admin       = new Actor( $this->administrator() );
		$permissions = Services::permissions();

		$rules = $permissions->post_rules( $question, $admin );
		$this->assertTrue( $rules['retag_button'], 'Questions are retagged.' );
		$this->assertTrue( $rules['retaggable'] );
		$this->assertTrue( $rules['closeable'], 'Questions are closed.' );
		$this->assertFalse( $rules['reply_button'] );

		// As `qa_page_q_post_rules()`: answers and comments are neither retagged nor closed.
		foreach ( array( array( $answer, $question ), array( $comment, $answer ) ) as [ $post, $parent_post ] ) {
			$rules = $permissions->post_rules( $post, $admin, $parent_post );
			$this->assertFalse( $rules['retag_button'], "No retag button on the $post->type." );
			$this->assertFalse( $rules['retaggable'] );
			$this->assertFalse( $rules['closeable'], "The $post->type is not closed." );
			$this->assertSame( Post::COMMENT === $post->type, $rules['reply_button'], 'Only comments have a Reply button.' );
		}
	}

	public function test_claiming_keeps_the_rules_about_answering_own_questions(): void {
		// F-492: as `qa_page_q_post_rules()`, claiming must not make a self-answer, and only that.
		Options::update( 'posting', array( 'allow_self_answer' => false ) );
		$service     = Services::post_service();
		$permissions = Services::permissions();
		$member      = self::factory()->user->create();
		$claimer     = new Actor( $member, 777 );
		$theirs      = $this->ask( $this->user(), 'A question of another member' );
		$own         = $this->ask( new Actor( $member ), 'A question of the member who claims' );
		$on_theirs   = $this->post( $service->create_answer( new Actor( null, 777 ), $theirs, 'An answer written before logging in.', '', null, 'Guest' ) );
		$on_own      = $this->post( $service->create_answer( new Actor( null, 777 ), $own, 'Another answer written before logging in.', '', null, 'Guest' ) );

		$this->assertTrue( $permissions->post_rules( $on_theirs, $claimer, $theirs )['claimable'], 'An answer to the question of another member.' );
		$this->assertFalse( $permissions->post_rules( $on_own, $claimer, $own )['claimable'], 'It would answer the own question.' );

		// A question written before logging in, which the member has answered since.
		$question = $this->post( $service->create_question( new Actor( null, 777 ), 'A question written before logging in', 'Text.', '', array() ) );
		$this->answer( new Actor( $member ), $question );
		$children = Services::posts()->children( $question->id );
		$this->assertFalse( $permissions->post_rules( $question, $claimer, null, array(), $children )['claimable'], 'The answer would answer the own question.' );
		Options::update( 'posting', array( 'allow_self_answer' => true ) );
		$this->assertTrue( $permissions->post_rules( $question, $claimer, null, array(), $children )['claimable'] );
		$this->assertTrue( $permissions->post_rules( $on_own, $claimer, $own )['claimable'] );
	}

	public function test_the_flag_that_hides_is_offered_as_in_q2a(): void {
		// F-492: as `qa_page_q_post_rules()`, `flagtohide` is the flag button of a member who may flag, on a post one flag short of hiding.
		Options::update(
			'spam',
			array(
				'flagging_of_posts'   => true,
				'flagging_hide_after' => 2,
			)
		);
		$question = $this->ask( $this->user() );
		$member   = $this->user();
		$rules    = fn ( Post $post, Actor $actor ): array => Services::permissions()->post_rules( $post, $actor );

		$this->assertTrue( $rules( $question, $member )['flag_button'] );
		$this->assertFalse( $rules( $question, $member )['flag_to_hide'], 'Two flags hide it; this is the first.' );
		$GLOBALS['wpdb']->update( \EasyQ\Database\Schema::table( 'posts' ), array( 'flag_count' => 1 ), array( 'id' => $question->id ) );
		Services::posts()->forget( $question->id );
		$question = $this->post( $question->id );
		$this->assertTrue( $rules( $question, $member )['flag_to_hide'] );

		// A blocked member sees the button, as in Q2A, but the flag would be refused: it hides nothing.
		Site_Meta::update( (int) $member->user_id, User_Status::BLOCKED_META, 1 );
		$this->assertTrue( $rules( $question, $member )['flag_button'] );
		$this->assertFalse( $rules( $question, $member )['flag_to_hide'] );
	}

	public function test_a_post_of_a_member_is_not_by_a_visitor_with_the_same_cookie(): void {
		// F-492: as `qa_post_is_by_user()`, the accounts decide as soon as one side has one.
		$member = self::factory()->user->create();
		$post   = $this->post( Services::post_service()->create_question( new Actor( $member, 777 ), 'A question of a member with a cookie', 'Text.', '', array() ) );
		// Q2A keeps the cookie of a member's post too (`qa_question_create()`); set here whatever easyQ stores.
		$GLOBALS['wpdb']->update( \EasyQ\Database\Schema::table( 'posts' ), array( 'cookie_id' => 777 ), array( 'id' => $post->id ) );
		Services::posts()->forget( $post->id );
		$post = $this->post( $post->id );
		$this->assertSame( 777, $post->cookie_id );

		$this->assertTrue( Services::permissions()->is_by( $post, new Actor( $member, 777 ) ) );
		$this->assertFalse( Services::permissions()->is_by( $post, new Actor( null, 777 ) ), 'The member logged out.' );
	}

	public function test_the_edit_button_follows_the_state_of_the_post_as_in_q2a(): void {
		// F-492: as `qa_page_q_post_rules()`: no edit button on a hidden post, none for others on a queued one.
		$author = $this->user();
		$editor = $this->user( 'editor' );
		$queued = $this->ask( $author, 'A queued question to edit', 'x', array(), null, true );
		$hidden = $this->ask( $author, 'A hidden question to edit' );
		$rules  = static fn ( Post $post, Actor $actor ): array => Services::permissions()->post_rules( $post, $actor );
		$this->assertTrue( Services::posts()->change_type( $hidden->id, 'Q', 'Q_HIDDEN' ) );
		Services::posts()->forget( $hidden->id );
		$hidden = $this->post( $hidden->id );

		$this->assertTrue( $rules( $queued, $author )['edit_button'], 'The author edits the waiting question.' );
		$this->assertFalse( $rules( $queued, $editor )['edit_button'], 'Others moderate it instead.' );
		$this->assertFalse( $rules( $hidden, $author )['edit_button'] );
		$this->assertFalse( $rules( $hidden, $editor )['edit_button'] );
	}

	public function test_a_blocked_member_still_views_what_everyone_views(): void {
		// F-492: as Question2Answer, a block takes the right to write, not the right to read.
		$question = $this->ask( $this->user() );
		$member   = $this->user();
		Site_Meta::update( (int) $member->user_id, User_Status::BLOCKED_META, 1 );

		$this->assertNull( Services::permissions()->view_error( $question, $member ) );
		$this->assertNotNull( Services::permissions()->error( 'permit_post_a', $member, $question ), 'The block itself holds.' );
	}

	public function test_anonymous_posts_can_be_claimed_with_the_same_cookie(): void {
		$question = $this->post( Services::post_service()->create_question( new Actor( null, 777 ), 'Anonymous question title', 'Text.', '', array() ) );
		$user_id  = self::factory()->user->create();

		$this->assertTrue( Services::permissions()->post_rules( $question, new Actor( $user_id, 777 ) )['claimable'] );
		$this->assertFalse( Services::permissions()->post_rules( $question, new Actor( $user_id, 778 ) )['claimable'] );
	}

	public function test_questions_closed_by_others_need_the_close_permission_to_reopen(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		Services::post_service()->close_with_note( $this->user( 'editor' ), $question, 'Closed by the editor.' );
		$closed = $this->post( $question->id );

		$this->assertFalse( Services::permissions()->post_rules( $closed, $author )['reopenable'] );
		$this->assertTrue( Services::permissions()->post_rules( $closed, $this->user( 'editor' ) )['reopenable'] );
	}

	/**
	 * A question closed by its selected answer offers no Reopen, which would change nothing
	 * (F-551): it opens when the selection goes. Closed with a note as well, it offers it.
	 */
	public function test_a_question_closed_by_its_selection_alone_offers_no_reopen(): void {
		Options::update( 'posting', array( 'do_close_on_select' => true ) );
		$author   = $this->user();
		$editor   = $this->user( 'editor' );
		$question = $this->ask( $author );
		$answer   = $this->answer( $this->user(), $question );
		Services::post_service()->select_answer( $author, $question, $answer->id );
		$selected = $this->post( $question->id );

		$this->assertTrue( \EasyQ\Posts\Post_Service::is_closed( $selected ) );
		foreach ( array( $author, $editor ) as $actor ) {
			$rules = Services::permissions()->post_rules( $selected, $actor );
			$this->assertTrue( $rules['closed'] );
			$this->assertFalse( $rules['reopenable'] );
		}
		$this->assertTrue( Services::permissions()->post_rules( $selected, $author )['answer_selectable'], 'Unselecting opens it.' );

		Options::update( 'posting', array( 'do_close_on_select' => false ) );
		Services::post_service()->close_with_note( $editor, $this->post( $question->id ), 'Closed by the editor.' );
		Options::update( 'posting', array( 'do_close_on_select' => true ) );
		$this->assertTrue( Services::permissions()->post_rules( $this->post( $question->id ), $editor )['reopenable'] );
	}

	public function test_hidden_posts_are_viewable_by_their_author_and_moderators(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		Services::post_service()->set_question_status( Actor::system(), $question, Post::STATUS_HIDDEN );
		$hidden = $this->post( $question->id );

		$this->assertTrue( Services::permissions()->post_rules( $hidden, $author )['viewable'] );
		$this->assertTrue( Services::permissions()->post_rules( $hidden, $this->user( 'editor' ) )['viewable'] );
		$this->assertFalse( Services::permissions()->post_rules( $hidden, $this->user() )['viewable'] );
		$this->assertFalse( Services::permissions()->post_rules( $hidden, $author )['reshow_at_once'] );
	}
}
