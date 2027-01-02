<?php
/**
 * Tests for approving and blocking users by moderators.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Frontend\Route;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;
use EasyQ\Users\User_Status;

/**
 * Question2Answer lets moderators approve and block users below their level on the profile
 * page (`qa-include/pages/user-profile.php`); `readme.txt` promises user approval and
 * blocking. Moderators may not list or edit users in WordPress, so the profile page and the
 * REST API are their way.
 *
 * @covers \EasyQ\Users\User_Status
 * @covers \EasyQ\REST\Users_Controller
 * @covers \EasyQ\Blocks\Render\Users_Render
 */
final class User_Moderation_Test extends REST_Test_Case {

	public function tear_down(): void {
		Block_Context::router()->set_current( null );
		parent::tear_down();
	}

	public function test_moderators_block_and_unblock_users_below_their_level(): void {
		$user      = (int) $this->user()->user_id;
		$moderator = (int) $this->user( 'editor' )->user_id;
		wp_set_current_user( $moderator );
		$this->assertFalse( current_user_can( 'edit_user', $user ), 'Core lets editors edit no users.' );

		$blocked = $this->request( 'PATCH', '/users/' . $user, array( 'blocked' => true ) );
		$this->assertSame( 200, $blocked->get_status() );
		$this->assertTrue( $this->data( $blocked )['blocked'] );
		$this->assertTrue( User_Status::is_blocked( $user ) );
		$this->assertContains( 'u_block', $this->event_names() );

		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $user, array( 'blocked' => false ) )->get_status() );
		$this->assertFalse( User_Status::is_blocked( $user ) );
	}

	public function test_moderators_approve_users_while_users_are_moderated(): void {
		$user = (int) $this->user()->user_id;
		\EasyQ\Users\Site_Meta::update( $user, User_Status::UNAPPROVED_META, 1 );
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );

		$this->assertSame( 400, $this->request( 'PATCH', '/users/' . $user, array( 'awaiting_approval' => false ) )->get_status() );

		Options::update( 'spam', array( 'moderate_users' => true ) );
		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $user, array( 'awaiting_approval' => false ) )->get_status() );
		$this->assertFalse( User_Status::awaits_approval( $user ) );
	}

	public function test_nobody_moderates_themselves_their_level_or_higher(): void {
		$moderator = (int) $this->user( 'editor' )->user_id;
		$other     = $this->take_part( (int) $this->user( 'editor' )->user_id );
		// Users who took part, so that their profiles are public: a hidden one is not found (below).
		$expert = $this->take_part( (int) $this->user()->user_id );
		\EasyQ\Services::user_levels()->set_level( \EasyQ\Actor::system(), $expert, Levels::EXPERT );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'PATCH', '/users/' . $expert, array( 'blocked' => true ) )->get_status() );

		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertSame( 403, $this->request( 'PATCH', '/users/' . $expert, array( 'blocked' => true ) )->get_status(), 'A user without a level.' );

		// A moderator of one category moderates its posts, not users (the level of the whole site counts).
		$category = \EasyQ\Services::categories()->create( null, 'Moderated here' );
		$this->assertIsInt( $category );
		$in_category = (int) $this->user()->user_id;
		\EasyQ\Services::user_levels()->set_category_level( \EasyQ\Actor::system(), $in_category, $category, Levels::MODERATOR );
		wp_set_current_user( $in_category );
		$this->assertSame( 403, $this->request( 'PATCH', '/users/' . $this->take_part( (int) $this->user()->user_id ), array( 'blocked' => true ) )->get_status(), 'A level in a category.' );

		// An expert is above users without a level, but no moderator.
		wp_set_current_user( $expert );
		$this->assertSame( 403, $this->request( 'PATCH', '/users/' . $this->take_part( (int) $this->user()->user_id ), array( 'blocked' => true ) )->get_status(), 'Below the level of moderators.' );

		wp_set_current_user( $moderator );
		$this->assertSame( 403, $this->request( 'PATCH', '/users/' . $moderator, array( 'blocked' => false ) )->get_status(), 'Themselves.' );
		$this->assertSame( 403, $this->request( 'PATCH', '/users/' . $other, array( 'blocked' => false ) )->get_status(), 'Their own level.' );
		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $expert, array( 'blocked' => true ) )->get_status(), 'A lower level.' );
		// The level a user has in one category protects them: they count with their highest level.
		$category_admin = $this->take_part( (int) $this->user()->user_id );
		\EasyQ\Services::user_levels()->set_category_level( \EasyQ\Actor::system(), $category_admin, $category, Levels::ADMIN );
		$this->assertSame( 403, $this->request( 'PATCH', '/users/' . $category_admin, array( 'blocked' => true ) )->get_status(), 'A higher level in one category.' );
		// Blocking has a rule of its own for moderators of any category; the rule of who moderates whom is asked here.
		$this->assertFalse( User_Status::may_moderate( new \EasyQ\Actor( $moderator ), $category_admin ) );
		$this->assertTrue( User_Status::may_moderate( new \EasyQ\Actor( $moderator ), $expert ) );
		$this->assertSame( 404, $this->request( 'PATCH', '/users/999999', array( 'blocked' => true ) )->get_status() );
	}

	public function test_a_user_hidden_from_the_actor_is_not_found_as_at_every_route_of_a_user(): void {
		// Without a row of points the profile is hidden from those who may not list users.
		$hidden = (int) $this->user()->user_id;
		$this->assertFalse( \EasyQ\Services::user_query()->is_shown( get_userdata( $hidden ), (int) $this->user()->user_id ) );

		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertSame( 404, $this->request( 'GET', '/users/' . $hidden )->get_status() );
		$refused = $this->request( 'PATCH', '/users/' . $hidden, array( 'blocked' => true ) );
		$this->assertSame( 404, $refused->get_status(), 'Not 403, which would tell that the user exists.' );
		$this->assertSame( $this->data( $this->request( 'PATCH', '/users/999999', array( 'blocked' => true ) ) ), $this->data( $refused ) );

		// A moderator sees a new user without points who waits for approval, as Question2Answer
		// lists them for approval.
		Options::update( 'spam', array( 'moderate_users' => true ) );
		\EasyQ\Users\Site_Meta::update( $hidden, User_Status::UNAPPROVED_META, 1 );
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $hidden, array( 'awaiting_approval' => false ) )->get_status() );
		$this->assertFalse( User_Status::awaits_approval( $hidden ) );
	}

	public function test_a_blocked_user_is_not_approved_as_in_question2answer(): void {
		Options::update( 'spam', array( 'moderate_users' => true ) );
		$user = (int) $this->user()->user_id;
		\EasyQ\Users\Site_Meta::update( $user, User_Status::UNAPPROVED_META, 1 );
		User_Status::block( \EasyQ\Actor::system(), $user );
		$moderator = (int) $this->user( 'editor' )->user_id;
		wp_set_current_user( $moderator );

		$refused = $this->request( 'PATCH', '/users/' . $user, array( 'awaiting_approval' => false ) );
		$this->assertSame( 403, $refused->get_status() );
		$this->assertSame( 'easyq_not_approvable', $this->data( $refused )['code'] );
		$this->assertTrue( User_Status::awaits_approval( $user ) );

		User_Status::approve( new \EasyQ\Actor( $moderator ), $user );
		$this->assertTrue( User_Status::awaits_approval( $user ), 'Nor through the service.' );
		$this->assertNotContains( 'u_level', $this->event_names() );
		$this->assertSame( 0, ( new \EasyQ\Admin\Users_Screen() )->perform( 'easyq_approve', array( $user ), new \EasyQ\Actor( $moderator ) ) );

		$profile = get_userdata( $user );
		$this->assertInstanceOf( \WP_User::class, $profile );
		Block_Context::router()->set_current( new Route( 'user', $profile ) );
		$html = do_blocks( '<!-- wp:easyq/user-navigation /-->' );
		$this->assertStringNotContainsString( 'value="approve"', $html );
		$this->assertStringContainsString( 'value="unblock"', $html );

		// Unblocked, the user is approved.
		User_Status::unblock( new \EasyQ\Actor( $moderator ), $user );
		$this->assertStringContainsString( 'value="approve"', do_blocks( '<!-- wp:easyq/user-navigation /-->' ) );
		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $user, array( 'awaiting_approval' => false ) )->get_status() );
		$this->assertFalse( User_Status::awaits_approval( $user ) );
	}

	public function test_the_profile_offers_to_approve_a_user_only_while_users_are_moderated(): void {
		$user = $this->take_part( (int) $this->user()->user_id );
		\EasyQ\Users\Site_Meta::update( $user, User_Status::UNAPPROVED_META, 1 );
		$profile = get_userdata( $user );
		$this->assertInstanceOf( \WP_User::class, $profile );
		Block_Context::router()->set_current( new Route( 'user', $profile ) );
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$render = static fn (): string => do_blocks( '<!-- wp:easyq/user-navigation /-->' );

		$this->assertStringNotContainsString( 'Approve user', $render(), 'Users are not moderated.' );

		Options::update( 'spam', array( 'moderate_users' => true ) );
		$html = $render();
		$this->assertMatchesRegularExpression( '/name="easyq_action" value="approve" \/><button type="submit"[^>]*>Approve user<\/button>/', $html );
		$this->assertStringContainsString( 'Block user', $html, 'Next to the button to block.' );

		User_Status::approve( new \EasyQ\Actor( (int) $this->user( 'editor' )->user_id ), $user );
		$this->assertStringNotContainsString( 'Approve user', $render(), 'Approved.' );
	}

	public function test_moderators_and_higher_levels_cannot_be_blocked(): void {
		$administrator = (int) $this->user( 'administrator' )->user_id;
		$editor        = (int) $this->user( 'editor' )->user_id;
		wp_set_current_user( $administrator );
		$this->assertTrue( User_Status::may_moderate( new \EasyQ\Actor( $administrator ), $editor ), 'Administrators may edit editors in WordPress.' );

		$refused = $this->request( 'PATCH', '/users/' . $editor, array( 'blocked' => true ) );
		$this->assertSame( 403, $refused->get_status() );
		$this->assertSame( 'easyq_not_blockable', $this->data( $refused )['code'] );
		$this->assertFalse( User_Status::is_blocked( $editor ) );
		$this->assertNotContains( 'u_block', $this->event_names() );

		// Sending the state the user has changes nothing and is not refused.
		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $editor, array( 'blocked' => false ) )->get_status() );

		// A block set before the user became a moderator is taken away as any other (F-552):
		// otherwise it stayed until someone lowered the level first, which no screen said.
		$block = static fn () => \EasyQ\Users\Site_Meta::update( $editor, User_Status::BLOCKED_META, 1 );
		$block();
		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $editor, array( 'blocked' => true ) )->get_status(), 'The state the user has.' );
		$this->assertTrue( User_Status::is_blocked( $editor ) );
		$this->assertSame( 200, $this->request( 'PATCH', '/users/' . $editor, array( 'blocked' => false ) )->get_status() );
		$this->assertFalse( User_Status::is_blocked( $editor ) );
		$this->assertContains( 'u_unblock', $this->event_names() );
		// The profile and the users list offer it, and not to block again.
		$block();
		$profile = get_userdata( $editor );
		$this->assertInstanceOf( \WP_User::class, $profile );
		Block_Context::router()->set_current( new Route( 'user', $profile ) );
		$buttons = do_blocks( '<!-- wp:easyq/user-navigation /-->' );
		$this->assertStringContainsString( 'value="unblock"', $buttons );
		$this->assertStringNotContainsString( 'value="block"', $buttons );
		$screen = new \EasyQ\Admin\Users_Screen();
		$this->assertSame( 0, $screen->perform( 'easyq_block', array( $editor ), new \EasyQ\Actor( $administrator ) ) );
		$this->assertSame( 1, $screen->perform( 'easyq_unblock', array( $editor ), new \EasyQ\Actor( $administrator ) ) );
		$this->assertFalse( User_Status::is_blocked( $editor ) );
		$this->assertSame( 0, $screen->perform( 'easyq_unblock', array( $editor ), new \EasyQ\Actor( $administrator ) ), 'Not blocked: nothing to unblock.' );
		$buttons = do_blocks( '<!-- wp:easyq/user-navigation /-->' );
		$this->assertStringNotContainsString( 'value="block"', $buttons, 'A moderator is not offered to be blocked.' );
		$this->assertStringNotContainsString( 'value="unblock"', $buttons );
		// Who may not moderate the user does not unblock them either.
		$block();
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		// Refused as for a user the actor may not see (404), since this one has written nothing.
		$this->assertSame( 404, $this->request( 'PATCH', '/users/' . $editor, array( 'blocked' => false ) )->get_status() );
		$this->assertTrue( User_Status::is_blocked( $editor ) );
	}

	public function test_a_blocked_moderator_moderates_nobody(): void {
		$user      = $this->take_part( (int) $this->user()->user_id );
		$moderator = (int) $this->user( 'editor' )->user_id;
		$this->assertTrue( User_Status::may_moderate( new \EasyQ\Actor( $moderator ), $user ) );

		\EasyQ\Users\Site_Meta::update( $moderator, User_Status::BLOCKED_META, 1 );
		$this->assertFalse( User_Status::may_moderate( new \EasyQ\Actor( $moderator ), $user ) );

		wp_set_current_user( $moderator );
		$this->assertSame( 403, $this->request( 'PATCH', '/users/' . $user, array( 'blocked' => true ) )->get_status() );
		$this->assertFalse( User_Status::is_blocked( $user ) );
		$this->assertSame( 0, ( new \EasyQ\Admin\Users_Screen() )->perform( 'easyq_block', array( $user ), new \EasyQ\Actor( $moderator ) ) );
		$this->assertFalse( User_Status::is_blocked( $user ) );
	}

	public function test_the_profile_shows_moderators_the_buttons(): void {
		$user = get_userdata( (int) $this->user()->user_id );
		$this->assertInstanceOf( \WP_User::class, $user );
		Block_Context::router()->set_current( new Route( 'user', $user ) );
		$render = static fn (): string => do_blocks( '<!-- wp:easyq/user-navigation /-->' );

		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertStringNotContainsString( 'Block user', $render() );

		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$html = $render();
		$this->assertStringContainsString( 'value="block"', $html );
		$this->assertStringContainsString( '>Block user<', $html );

		User_Status::block( \EasyQ\Actor::system(), $user->ID );
		$this->assertStringContainsString( '>Unblock user<', $render() );
	}

	public function test_the_bulk_actions_of_the_users_list_follow_the_same_rule(): void {
		$user      = (int) $this->user()->user_id;
		$other     = (int) $this->user( 'editor' )->user_id;
		$moderator = new \EasyQ\Actor( (int) $this->user( 'editor' )->user_id );

		$this->assertSame( 1, ( new \EasyQ\Admin\Users_Screen() )->perform( 'easyq_block', array( $user, $other, (int) $moderator->user_id ), $moderator ) );
		$this->assertTrue( User_Status::is_blocked( $user ) );
		$this->assertFalse( User_Status::is_blocked( $other ) );
	}

	public function test_moderators_hide_all_posts_of_a_user_as_in_question2answer(): void {
		// The button "Hide all posts" of the profile page of Question2Answer (`dohideall` in
		// `qa-include/pages/user-profile.php`) hides the visible and queued posts of the user
		// (`qa_db_get_user_visible_postids()`), F-443.
		$author    = $this->user();
		$user      = (int) $author->user_id;
		$question  = $this->ask( $author, 'A question of the blocked user' );
		$answer    = $this->answer( $author, $question, 'An answer of the same user.' );
		$comment   = $this->comment( $author, $question, $question, 'A comment of the same user.' );
		$queued    = $this->ask( $author, 'A queued question of the user', 'x', array(), null, true );
		$hidden    = $this->ask( $author, 'A question hidden before' );
		$other     = $this->ask( $this->user(), 'A question of someone else' );
		$moderator = (int) $this->user( 'editor' )->user_id;
		$this->assertTrue( Services::posts()->change_type( $hidden->id, 'Q', 'Q_HIDDEN' ) );
		Services::posts()->forget( $hidden->id );

		$this->assertSame( 401, $this->request( 'POST', '/users/' . $user . '/hide-all' )->get_status() );
		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertSame( 403, $this->request( 'POST', '/users/' . $user . '/hide-all' )->get_status() );
		$this->assertSame( 404, $this->request( 'POST', '/users/999999/hide-all' )->get_status() );

		// Who may edit the user in WordPress may block them, but hides all posts only with the
		// permission to hide posts, which a user without a level lacks.
		$manager = (int) $this->user()->user_id;
		$grant   = static fn ( array $caps, string $cap, int $user_id ): array => 'edit_user' === $cap && $manager === $user_id ? array( 'exist' ) : $caps;
		add_filter( 'map_meta_cap', $grant, 10, 3 );
		wp_set_current_user( $manager );
		$profile = $this->data( $this->request( 'GET', '/users/' . $user ) );
		$this->assertArrayHasKey( 'blocked', $profile );
		$this->assertFalse( $profile['can_hide_all'] );
		$this->assertSame( 403, $this->request( 'POST', '/users/' . $user . '/hide-all' )->get_status() );
		$this->assertTrue( $this->post( $question->id )->is_visible() );
		remove_filter( 'map_meta_cap', $grant, 10 );

		wp_set_current_user( $moderator );
		$this->assertTrue( $this->data( $this->request( 'GET', '/users/' . $user ) )['can_hide_all'] );

		$response = $this->request( 'POST', '/users/' . $user . '/hide-all' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 4, $this->data( $response )['hidden'] );
		$this->assertSame( $user, $this->data( $response )['id'] );
		foreach ( array( $question, $answer, $comment, $queued, $hidden ) as $post ) {
			Services::posts()->forget( $post->id );
			$this->assertTrue( $this->post( $post->id )->is_hidden(), (string) $post->title );
		}
		$this->assertTrue( $this->post( $other->id )->is_visible() );
		// Each post went through its route, which reports the change of each.
		foreach ( array( 'q_hide', 'a_hide', 'c_hide' ) as $event ) {
			$this->assertContains( $event, $this->event_names() );
		}

		// Nobody hides the posts of a moderator, who cannot be blocked either.
		$this->assertSame( 403, $this->request( 'POST', '/users/' . $this->take_part( (int) $this->user( 'editor' )->user_id ) . '/hide-all' )->get_status() );
	}

	public function test_the_profile_offers_to_hide_all_posts_of_a_blocked_user(): void {
		$author = $this->user();
		$user   = get_userdata( (int) $author->user_id );
		$this->assertInstanceOf( \WP_User::class, $user );
		$question = $this->ask( $author, 'A question of the user' );
		Block_Context::router()->set_current( new Route( 'user', $user ) );
		$render = static fn (): string => do_blocks( '<!-- wp:easyq/user-navigation /-->' );

		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertStringNotContainsString( 'value="hide-all"', $render(), 'Only beside "Unblock user", as in Question2Answer.' );

		User_Status::block( \EasyQ\Actor::system(), $user->ID );
		$html = $render();
		$this->assertStringContainsString( 'value="hide-all"', $html );
		$this->assertStringContainsString( '>Hide all posts<', $html );

		// Who may unblock without the permission to hide posts gets no such button.
		$manager = (int) $this->user()->user_id;
		$grant   = static fn ( array $caps, string $cap, int $user_id ): array => 'edit_user' === $cap && $manager === $user_id ? array( 'exist' ) : $caps;
		add_filter( 'map_meta_cap', $grant, 10, 3 );
		wp_set_current_user( $manager );
		$this->assertStringNotContainsString( 'value="hide-all"', $render() );
		$this->assertStringContainsString( '>Unblock user<', $render() );
		remove_filter( 'map_meta_cap', $grant, 10 );
		$this->assertTrue( $this->post( $question->id )->is_visible() );
	}
}
