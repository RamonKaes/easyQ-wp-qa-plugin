<?php
/**
 * Tests for the moderation list and IP address endpoints.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Capabilities;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;
use EasyQ\Users\Permits;

/**
 * @covers \EasyQ\REST\Posts_Controller
 * @covers \EasyQ\REST\IPs_Controller
 * @covers \EasyQ\Limits\IP_Blocks
 */
final class Moderation_REST_Test extends REST_Test_Case {

	/**
	 * Logs in a new user with the Q&A level Editor, below Moderator.
	 *
	 * @return int User ID.
	 */
	private function login_editor_level(): int {
		$user_id = $this->login( 'author' );
		Services::user_levels()->set_level( Actor::system(), $user_id, Levels::EDITOR );

		return $user_id;
	}

	public function test_an_expert_of_a_category_is_not_moderated_there(): void {
		// As `qa_user_moderation_reason( qa_user_level_for_post() )` of Question2Answer, at every caller.
		Options::update(
			'spam',
			array(
				'moderate_by_points'    => true,
				'moderate_points_limit' => 1000,
				'moderate_edited_again' => true,
			)
		);
		$parent = Services::categories()->create( null, 'Gardening' );
		$this->assertIsInt( $parent );
		$child = Services::categories()->create( $parent, 'Roses' );
		$this->assertIsInt( $child );
		$other = Services::categories()->create( null, 'Cooking' );
		$this->assertIsInt( $other );
		$user = $this->login();
		$me   = new Actor( $user, null, '192.0.2.1' );
		// Expert of the parent, so of the child as well; a basic user anywhere else.
		Services::user_levels()->set_category_level( Actor::system(), $user, $parent, Levels::EXPERT );
		$status = fn ( \WP_REST_Response $response ): string => (string) ( $response->as_error()?->get_error_code() ?? $this->data( $response )['status'] );

		// Asking.
		$here = $this->request(
			'POST',
			'/questions',
			array(
				'title'    => 'How deep do roses need to be planted?',
				'content'  => 'Asked by an expert of gardening.',
				'category' => $child,
			)
		);
		$this->assertSame( 'normal', $status( $here ) );
		$there = array(
			'title'    => 'How long does pasta need to cook?',
			'content'  => 'Asked by a basic user of cooking.',
			'category' => $other,
		);
		$this->assertSame( 'queued', $status( $this->request( 'POST', '/questions', $there ) ) );
		$own = (int) $this->data( $here )['id'];

		// Answering and commenting on the posts of others.
		$garden  = $this->ask( $this->user(), 'Which soil do roses like best?', 'x', array(), $child );
		$kitchen = $this->ask( $this->user(), 'Which pan is best for eggs?', 'x', array(), $other );
		$this->assertSame( 'normal', $status( $this->request( 'POST', '/questions/' . $garden->id . '/answers', array( 'content' => 'Loamy soil, well drained.' ) ) ) );
		$this->assertSame( 'queued', $status( $this->request( 'POST', '/questions/' . $kitchen->id . '/answers', array( 'content' => 'A non-stick pan.' ) ) ) );
		$garden_answer  = $this->answer( $this->user(), $garden, 'Sandy soil.' );
		$kitchen_answer = $this->answer( $this->user(), $kitchen, 'A steel pan.' );
		$this->assertSame( 'normal', $status( $this->request( 'POST', '/posts/' . $garden_answer->id . '/comments', array( 'content' => 'Good answer about roses.' ) ) ) );
		$this->assertSame( 'queued', $status( $this->request( 'POST', '/posts/' . $kitchen_answer->id . '/comments', array( 'content' => 'Good answer about eggs.' ) ) ) );

		// Editing, which moderates again: by the post, and a question by where it ends up.
		$answer_here  = $this->answer( $me, $garden, 'Clay soil works too.' );
		$answer_there = $this->answer( $me, $kitchen, 'Cast iron works too.' );
		$comment_here = $this->comment( $me, $garden, $garden_answer, 'A comment on roses.' );
		$this->assertSame( 'normal', $status( $this->request( 'PUT', '/answers/' . $answer_here->id, array( 'content' => 'Clay soil works too, with sand.' ) ) ) );
		$this->assertSame( 'queued', $status( $this->request( 'PUT', '/answers/' . $answer_there->id, array( 'content' => 'Cast iron works too, if oiled.' ) ) ) );
		$this->assertSame( 'normal', $status( $this->request( 'PUT', '/comments/' . $comment_here->id, array( 'content' => 'A comment on roses, edited.' ) ) ) );
		$this->assertSame( 'normal', $status( $this->request( 'PUT', '/questions/' . $own, array( 'content' => 'Asked by an expert of gardening, edited.' ) ) ) );
		// A question is taken by the category it ends up in, in both directions.
		$moved_in = $this->ask( $me, 'Can herbs grow next to roses?', 'Asked in cooking first.', array(), $other );
		$this->assertSame(
			'normal',
			$status(
				$this->request(
					'PUT',
					'/questions/' . $moved_in->id,
					array(
						'category' => $child,
						'content'  => 'Moved to roses.',
					)
				)
			)
		);
		$this->assertSame(
			'queued',
			$status(
				$this->request(
					'PUT',
					'/questions/' . $own,
					array(
						'category' => $other,
						'content'  => 'Moved to cooking.',
					)
				)
			)
		);

		// Showing a hidden post again.
		$this->assertSame( 'hidden', $status( $this->request( 'PATCH', '/answers/' . $answer_here->id, array( 'status' => 'hidden' ) ) ) );
		$this->assertSame( 'normal', $status( $this->request( 'PATCH', '/answers/' . $answer_here->id, array( 'status' => 'normal' ) ) ) );
		$kept = $this->answer( $me, $kitchen, 'A wok works as well.' );
		$this->assertSame( 'hidden', $status( $this->request( 'PATCH', '/answers/' . $kept->id, array( 'status' => 'hidden' ) ) ) );
		$this->assertSame( 'queued', $status( $this->request( 'PATCH', '/answers/' . $kept->id, array( 'status' => 'normal' ) ) ) );
	}

	public function test_lists_posts_for_moderators_only(): void {
		$queued = $this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );
		$this->ask( $this->user(), 'A visible question here' );

		$this->assertSame( 401, $this->request( 'GET', '/posts' )->get_status() );
		$this->login();
		$this->assertSame( 403, $this->request( 'GET', '/posts' )->get_status() );

		$this->login( 'editor' );
		$response = $this->request(
			'GET',
			'/posts',
			array(
				'view'     => 'pending',
				'per_page' => 5,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $queued->id ), array_column( $this->data( $response ), 'id' ) );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );
		$this->assertSame( 2, count( $this->data( $this->request( 'GET', '/posts' ) ) ) );
		$this->assertSame( 400, $this->request( 'GET', '/posts', array( 'view' => 'deleted' ) )->get_status() );
	}

	public function test_users_who_may_delete_hidden_posts_reach_the_moderation_screens(): void {
		Options::update(
			'permissions',
			array(
				'permit_moderate'      => Permits::MODERATORS,
				'permit_hide_show'     => Permits::MODERATORS,
				'permit_delete_hidden' => Permits::EDITORS,
			)
		);
		$editor = $this->login_editor_level();

		$this->assertTrue( user_can( $editor, Capabilities::MODERATE ) );
		$this->assertSame( 200, $this->request( 'GET', '/posts', array( 'view' => 'hidden' ) )->get_status() );

		Options::update( 'permissions', array( 'permit_delete_hidden' => Permits::MODERATORS ) );
		$this->assertFalse( user_can( $editor, Capabilities::MODERATE ) );
	}

	public function test_moderators_block_and_unblock_ip_addresses(): void {
		$this->assertSame( 401, $this->request( 'GET', '/ips/192.0.2.44' )->get_status() );

		// Editors see IP addresses, but blocking needs a moderator, as in Question2Answer.
		$this->login_editor_level();
		$this->assertFalse( $this->data( $this->request( 'GET', '/ips/192.0.2.44' ) )['can_block'] );
		$this->assertSame( 403, $this->request( 'PATCH', '/ips/192.0.2.44', array( 'blocked' => true ) )->get_status() );
		$this->assertSame( '', Options::get_string( 'spam', 'block_ips_write' ) );

		$this->login( 'editor' );
		Options::update( 'spam', array( 'block_ips_write' => '198.51.100.1' ) );

		$data = $this->data( $this->request( 'PATCH', '/ips/192.0.2.44', array( 'blocked' => true ) ) );
		$this->assertTrue( $data['blocked'] );
		$this->assertSame( array( '192.0.2.44' ), $data['rules'] );
		$this->assertSame( '198.51.100.1, 192.0.2.44', Options::get_string( 'spam', 'block_ips_write' ) );
		$this->assertSame( array( 'ip' => '192.0.2.44' ), $this->event_params( 'ip_block' ) );

		// Blocking twice adds no second rule.
		$this->request( 'PATCH', '/ips/192.0.2.44', array( 'blocked' => true ) );
		$this->assertSame( '198.51.100.1, 192.0.2.44', Options::get_string( 'spam', 'block_ips_write' ) );

		// Unblocking removes every rule that matches, ranges included.
		Options::update( 'spam', array( 'block_ips_write' => '198.51.100.1, 192.0.2.44, 192.0.2.*' ) );
		$data = $this->data( $this->request( 'PATCH', '/ips/192.0.2.44', array( 'blocked' => false ) ) );
		$this->assertFalse( $data['blocked'] );
		$this->assertSame( array( '192.0.2.44', '192.0.2.*' ), $data['removed'] );
		$this->assertSame( '198.51.100.1', Options::get_string( 'spam', 'block_ips_write' ) );
		$this->assertSame( array( 'ip' => '192.0.2.44' ), $this->event_params( 'ip_unblock' ) );

		$this->assertSame( 404, $this->request( 'GET', '/ips/999.1.1.1' )->get_status() );
	}

	public function test_hides_all_visible_and_queued_posts_from_an_ip_address(): void {
		$author   = new Actor( $this->user()->user_id, null, '192.0.2.44' );
		$question = $this->ask( $author, 'A question from the address' );
		$answer   = $this->answer( $author, $question, 'An answer from the same address.' );
		$queued   = $this->ask( $author, 'A queued question from it', 'x', array(), null, true );
		$other    = $this->ask( $this->user(), 'A question from elsewhere' );

		$this->login_editor_level();
		$this->assertSame( 403, $this->request( 'POST', '/ips/192.0.2.44/hide-all' )->get_status() );

		wp_set_current_user( $this->administrator() );
		$data = $this->data( $this->request( 'POST', '/ips/192.0.2.44/hide-all' ) );

		// Queued posts are hidden too, as Question2Answer selects them (`qa_db_get_ip_visible_postids()`, F-442).
		$this->assertSame( 3, $data['hidden'] );
		$this->assertTrue( $this->post( $question->id )->is_hidden() );
		$this->assertTrue( $this->post( $answer->id )->is_hidden() );
		$this->assertTrue( $this->post( $queued->id )->is_hidden() );
		$this->assertTrue( $this->post( $other->id )->is_visible() );
	}

	public function test_lists_posts_from_an_ip_address_for_users_who_see_addresses(): void {
		$from_ip = $this->ask( new Actor( null, null, '192.0.2.44' ), 'A question by a visitor' );
		$this->ask( $this->user(), 'A question from elsewhere' );
		Options::update(
			'permissions',
			array(
				'permit_moderate'      => Permits::MODERATORS,
				'permit_hide_show'     => Permits::MODERATORS,
				'permit_anon_view_ips' => Permits::USERS,
			)
		);
		$this->login();

		$this->assertSame( 403, $this->request( 'GET', '/posts' )->get_status() );
		$data = $this->data( $this->request( 'GET', '/posts', array( 'ip' => '192.0.2.44' ) ) );
		$this->assertSame( array( $from_ip->id ), array_column( $data, 'id' ) );
		$this->assertSame( '192.0.2.44', $data[0]['ip'] );
	}

	public function test_a_moderator_who_may_not_see_addresses_cannot_ask_by_address(): void {
		// The number of posts of an address says whether it wrote here: Question2Answer refuses the
		// page of an address to whoever may not see addresses (`qa-include/pages/ip.php`).
		$this->ask( new Actor( null, null, '192.0.2.45' ), 'A question by a visitor with an address' );
		// A setting the screen offers: users of the level editor moderate, addresses need a moderator.
		Options::update(
			'permissions',
			array(
				'permit_moderate'      => Permits::EDITORS,
				'permit_hide_show'     => Permits::EDITORS,
				'permit_anon_view_ips' => Permits::MODERATORS,
			)
		);
		$editor = (int) $this->user( 'subscriber' )->user_id;
		Services::user_levels()->set_level( Actor::system(), $editor, Levels::EDITOR );
		wp_set_current_user( $editor );
		$this->assertTrue( current_user_can( 'easyq_moderate' ) );
		$this->assertFalse( current_user_can( 'easyq_view_ips' ) );

		$this->assertSame( 200, $this->request( 'GET', '/posts' )->get_status() );
		foreach ( array( '192.0.2.45', '192.0.2.46', '' ) as $ip ) {
			$response = $this->request( 'GET', '/posts', array( 'ip' => $ip ) );
			$this->assertSame( 403, $response->get_status(), $ip );
			$this->assertArrayNotHasKey( 'X-WP-Total', $response->get_headers(), $ip );
		}

		// The screen shows such a moderator the list of every address.
		$_GET = array( 'ip' => '192.0.2.45' );
		$this->assertNull( \EasyQ\Admin\Posts_Screen::filters()['ip'] );
		wp_set_current_user( (int) $this->administrator() );
		$this->assertSame( '192.0.2.45', \EasyQ\Admin\Posts_Screen::filters()['ip'] );
		$this->assertSame( 200, $this->request( 'GET', '/posts', array( 'ip' => '192.0.2.45' ) )->get_status() );
	}

	public function test_the_list_says_which_hidden_posts_may_be_deleted(): void {
		// F-357: the list loads the replies and the duplicates of its hidden posts at once; what it says about each post stays what the post itself says.
		$admin    = Actor::user( $this->administrator() );
		$service  = Services::post_service();
		$alone    = $this->ask( $this->user(), 'A hidden question without an answer' );
		$answered = $this->ask( $this->user(), 'A hidden question with an answer' );
		$this->answer( $this->user(), $answered );
		$original = $this->ask( $this->user(), 'A hidden question another one repeats' );
		$repeat   = $this->ask( $this->user(), 'The question that repeats it' );
		$this->assertTrue( $service->close_as_duplicate( $admin, $repeat, $original->id ) );
		foreach ( array( $alone, $answered, $original ) as $question ) {
			$this->assertTrue( $service->set_question_status( $admin, $this->post( $question->id ), Post::STATUS_HIDDEN ) );
		}

		wp_set_current_user( (int) $admin->user_id );
		$response = $this->request( 'GET', '/posts', array( 'view' => 'hidden' ) );
		$this->assertSame( 200, $response->get_status() );

		$allowed = array();
		foreach ( $this->data( $response ) as $item ) {
			$this->assertIsArray( $item );
			$hints = $item['_links']['self'][0]['targetHints']['allow'] ?? null;
			if ( null === $hints ) {
				$this->markTestSkipped( 'This WordPress sends no hints with the links of a list.' );
			}
			$allowed[ $item['id'] ] = in_array( 'DELETE', $hints, true );

			$single = $this->request( 'DELETE', '/questions/' . $item['id'] );
			$this->assertSame( $allowed[ $item['id'] ] ? 501 : 403, $single->get_status(), 'The list and the post say the same.' );
		}

		$this->assertSame(
			array(
				$original->id => false,
				$answered->id => false,
				$alone->id    => true,
			),
			$allowed
		);
	}
}
