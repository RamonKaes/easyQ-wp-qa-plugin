<?php
/**
 * Tests for voting and actions on posts.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * @covers \EasyQ\REST\Posts_Controller
 */
final class Posts_REST_Test extends REST_Test_Case {

	public function test_votes(): void {
		$question = $this->ask( $this->user() );
		$this->login();

		$response = $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => 1 ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, $this->data( $response )['votes']['user'] );
		$this->assertSame( 1, $this->data( $response )['votes']['net'] );
		$this->assertSame( -1, $this->data( $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => -1 ) ) )['votes']['net'] );
		$this->assertSame( 400, $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => 2 ) )->get_status() );
	}

	public function test_a_post_tells_each_reader_every_right_they_have_and_no_other(): void {
		// A client builds its buttons from `can`. The server refuses what a reader may not do
		// whatever `can` says, so only this table sees a right that is told wrongly.
		$author   = $this->user();
		$question = $this->ask( $author, 'A question to read the rights of' );
		$answer   = $this->answer( $this->user(), $question );
		$hidden   = $this->ask( $author, 'A hidden question' );
		wp_set_current_user( $this->administrator() );
		$this->assertSame( 200, $this->request( 'PATCH', '/questions/' . $hidden->id, array( 'status' => 'hidden' ) )->get_status() );
		$readers  = array(
			'visitor' => 0,
			'author'  => (int) $author->user_id,
			'user'    => (int) $this->user()->user_id,
			'editor'  => (int) $this->user( 'editor' )->user_id,
			'admin'   => $this->administrator(),
		);
		$expected = array(
			'question' => array(
				'visitor' => 'answer',
				'author'  => 'answer edit retag select close hide',
				'user'    => 'answer vote vote_down flag',
				'editor'  => 'answer edit retag select vote vote_down flag close hide',
				'admin'   => 'answer edit retag select vote vote_down flag close hide',
			),
			'answer'   => array(
				'visitor' => 'follow',
				'author'  => 'comment vote vote_down flag follow',
				'user'    => 'comment vote vote_down flag follow',
				'editor'  => 'comment edit vote vote_down flag hide follow',
				'admin'   => 'comment edit vote vote_down flag hide follow',
			),
			'hidden'   => array(
				'visitor' => 404,
				'author'  => '',
				'user'    => 404,
				'editor'  => 'reshow delete',
				'admin'   => 'reshow delete',
			),
		);
		$ids      = array(
			'question' => $question->id,
			'answer'   => $answer->id,
			'hidden'   => $hidden->id,
		);

		$told = array();
		foreach ( $ids as $post => $id ) {
			foreach ( $readers as $reader => $user ) {
				wp_set_current_user( $user );
				$response = $this->request( 'GET', '/posts/' . $id );
				if ( 200 !== $response->get_status() ) {
					$told[ $post ][ $reader ] = $response->get_status();
					continue;
				}
				$can = $this->data( $response )['can'];
				$this->assertSame( array( 'answer', 'comment', 'edit', 'retag', 'select', 'vote', 'vote_down', 'flag', 'unflag', 'clear_flags', 'close', 'reopen', 'moderate', 'hide', 'reshow', 'delete', 'claim', 'follow' ), array_keys( $can ) );
				$told[ $post ][ $reader ] = implode( ' ', array_keys( array_filter( $can ) ) );
			}
		}
		$this->assertSame( $expected, $told );
	}

	public function test_a_post_tells_its_reader_what_they_may_do_and_shows_its_source_only_to_edit(): void {
		// F-492: `can.vote` for a member, not for a visitor; the raw content only in `context=edit`, as core's posts.
		$question = $this->ask( $this->user() );

		wp_set_current_user( 0 );
		$this->assertFalse( $this->data( $this->request( 'GET', '/posts/' . $question->id ) )['can']['vote'] );
		$this->login();
		$this->assertTrue( $this->data( $this->request( 'GET', '/posts/' . $question->id ) )['can']['vote'] );

		wp_set_current_user( $this->administrator() );
		$view = $this->data( $this->request( 'GET', '/posts/' . $question->id ) );
		$this->assertTrue( $view['can']['edit'] );
		$this->assertArrayNotHasKey( 'raw', $view['content'] );
		$this->assertArrayHasKey( 'raw', $this->data( $this->request( 'GET', '/posts/' . $question->id, array( 'context' => 'edit' ) ) )['content'] );

		// Only questions have a title, in the schema as in the data.
		$schema = static fn ( string $route ): array => (array) ( rest_get_server()->dispatch( new \WP_REST_Request( 'OPTIONS', '/easyq/v1' . $route ) )->get_data()['schema']['properties'] ?? array() );
		$this->assertArrayHasKey( 'title', $schema( '/questions' ) );
		$this->assertArrayNotHasKey( 'title', $schema( '/questions/' . $question->id . '/answers' ) );
	}

	public function test_viewing_a_post_needs_the_level_of_its_category_not_of_another(): void {
		// F-492: as `qa_user_post_permit_error()`, the level that counts is the one for the post's category.
		Options::update( 'general', array( 'tags_or_categories' => 'c' ) );
		remove_all_filters( 'sanitize_option_' . Options::option_name( 'permissions' ) );
		Options::update( 'permissions', array( 'permit_view_q_page' => \EasyQ\Users\Permits::EXPERTS ) );
		$here     = (int) Services::categories()->create( null, 'Here' );
		$there    = (int) Services::categories()->create( null, 'There' );
		$question = $this->ask( $this->user(), 'A question in the other category', 'x', array(), $there );
		$expert   = $this->login();
		Services::user_levels()->set_category_level( Actor::system(), $expert, $here, \EasyQ\Users\Levels::EXPERT );

		$this->assertSame( 403, $this->request( 'GET', '/posts/' . $question->id )->get_status() );
		Services::user_levels()->set_category_level( Actor::system(), $expert, $there, \EasyQ\Users\Levels::EXPERT );
		$this->assertSame( 200, $this->request( 'GET', '/posts/' . $question->id )->get_status() );
	}

	public function test_a_downvote_needs_its_own_permission(): void {
		$question = $this->ask( $this->user() );
		Options::update( 'permissions', array( 'permit_vote_down' => \EasyQ\Users\Permits::EXPERTS ) );
		$this->login();

		// As Question2Answer asks `permit_vote_down` besides the permission to vote (`qa_vote_error_html()`).
		$this->assertSame( 403, $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => -1 ) )->get_status() );
		$this->assertSame( 0, $this->post( $question->id )->net_votes );
		$this->assertSame( 200, $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => 1 ) )->get_status() );

		// Withdrawing a vote is no downvote: Question2Answer asks `permit_vote_down` only for
		// `$vote < 0` (`app/votes.php`, `qa_vote_error_html()`) (F-275).
		$withdrawn = $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => 0 ) );
		$this->assertSame( 200, $withdrawn->get_status() );
		$this->assertSame( 0, $this->data( $withdrawn )['votes']['user'] );
		$this->assertSame( 0, $this->post( $question->id )->net_votes );
	}

	public function test_refuses_votes_on_own_posts_and_from_visitors(): void {
		$author   = $this->user();
		$question = $this->ask( $author );

		$this->assertSame( 401, $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => 1 ) )->get_status() );

		wp_set_current_user( (int) $author->user_id );
		$this->assertSame( 403, $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => 1 ) )->get_status() );
	}

	public function test_selects_and_unselects_answers(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker );
		$answer   = $this->answer( $this->user(), $question );

		$this->login();
		$this->assertSame( 403, $this->request( 'PATCH', '/questions/' . $question->id, array( 'selected_answer' => $answer->id ) )->get_status() );

		wp_set_current_user( (int) $asker->user_id );
		$data = $this->data( $this->request( 'PATCH', '/questions/' . $question->id, array( 'selected_answer' => $answer->id ) ) );
		$this->assertSame( $answer->id, $data['selected_answer'] );

		$this->assertSame( 400, $this->request( 'PATCH', '/questions/' . $question->id, array( 'selected_answer' => $question->id ) )->get_status() );
		// Not an answer: refused, and the selection stays.
		$this->assertSame( 400, $this->request( 'PATCH', '/questions/' . $question->id, array( 'selected_answer' => 'none' ) )->get_status() );
		$this->assertSame( $answer->id, $this->post( $question->id )->selected_child_id );

		$data = $this->data( $this->request( 'PATCH', '/questions/' . $question->id, array( 'selected_answer' => null ) ) );
		$this->assertNull( $data['selected_answer'] );
	}

	public function test_flags_and_unflags(): void {
		Options::update( 'spam', array( 'confirm_user_emails' => false ) );
		$question = $this->ask( $this->user() );
		$this->login();

		$data = $this->data( $this->request( 'PATCH', '/posts/' . $question->id . '/flag', array( 'flag' => true ) ) );
		$this->assertTrue( $data['flags']['user'] );

		$data = $this->data( $this->request( 'PATCH', '/posts/' . $question->id . '/flag', array( 'flag' => false ) ) );
		$this->assertFalse( $data['flags']['user'] );
	}

	public function test_moderators_hide_reshow_and_delete(): void {
		$question = $this->ask( $this->user() );
		$this->login( 'editor' );

		$route = '/questions/' . $question->id;
		$this->assertSame( 'hidden', $this->data( $this->request( 'PATCH', $route, array( 'status' => 'hidden' ) ) )['status'] );
		$this->assertSame( 'normal', $this->data( $this->request( 'PATCH', $route, array( 'status' => 'normal' ) ) )['status'] );
		// A status the post has already is nothing to change, as core refuses it (`handle_status_param()`).
		$this->assertSame( 403, $this->request( 'PATCH', $route, array( 'status' => 'normal' ) )->get_status() );
		// Only the server puts a post into moderation.
		$this->assertSame( 400, $this->request( 'PATCH', $route, array( 'status' => 'queued' ) )->get_status() );

		$this->request( 'PATCH', $route, array( 'status' => 'hidden' ) );
		// As core for items without trash: `force` or 501.
		$refused = $this->request( 'DELETE', $route );
		$this->assertSame( array( 501, 'rest_trash_not_supported' ), array( $refused->get_status(), $refused->as_error()?->get_error_code() ) );
		$this->assertNotNull( Services::posts()->find( $question->id ) );
		// As core responds to deleting: `deleted` and the item as it was.
		$deleted = $this->data( $this->request( 'DELETE', $route, array( 'force' => true ) ) );
		$this->assertSame( array( 'deleted', 'previous' ), array_keys( $deleted ) );
		$this->assertTrue( $deleted['deleted'] );
		$this->assertSame( $question->id, $deleted['previous']['id'] );
		$this->assertSame( 'question', $deleted['previous']['type'] );
		$this->assertSame( 'hidden', $deleted['previous']['status'] );
		$this->assertNull( Services::posts()->find( $question->id ) );
		$this->assertSame( 404, $this->request( 'DELETE', $route, array( 'force' => true ) )->get_status() );
	}

	public function test_subscribers_cannot_moderate(): void {
		$question = $this->ask( $this->user() );
		$this->login();

		$this->assertSame( 403, $this->request( 'PATCH', '/questions/' . $question->id, array( 'status' => 'hidden' ) )->get_status() );
		$this->assertSame( 403, $this->request( 'DELETE', '/questions/' . $question->id, array( 'force' => true ) )->get_status() );
		$this->assertSame( 'normal', $this->post( $question->id )->status() );
	}

	public function test_approves_and_rejects_queued_posts(): void {
		$queued = $this->ask( $this->user(), 'A queued question title', 'x', array(), null, true );
		$other  = $this->ask( $this->user(), 'Another queued question', 'x', array(), null, true );
		$this->login( 'editor' );

		$this->assertSame( 'normal', $this->data( $this->request( 'PATCH', '/questions/' . $queued->id, array( 'status' => 'normal' ) ) )['status'] );
		$this->assertSame( 'hidden', $this->data( $this->request( 'PATCH', '/questions/' . $other->id, array( 'status' => 'hidden' ) ) )['status'] );
	}

	public function test_closes_and_reopens(): void {
		$original = $this->ask( $this->user(), 'The original question title' );
		$question = $this->ask( $this->user() );
		$this->login( 'editor' );

		$this->assertSame( 400, $this->request( 'PATCH', '/questions/' . $question->id, array( 'closed' => true ) )->get_status() );
		$this->assertSame(
			400,
			$this->request(
				'PATCH',
				'/questions/' . $question->id,
				array(
					'closed'       => true,
					'duplicate_of' => $question->id,
				)
			)->get_status()
		);

		$data = $this->data(
			$this->request(
				'PATCH',
				'/questions/' . $question->id,
				array(
					'closed'       => true,
					'duplicate_of' => $original->id,
				)
			)
		);
		$this->assertTrue( $data['closed'] );
		$this->assertSame( $original->id, $data['closed_by'] );

		$this->assertFalse( $this->data( $this->request( 'PATCH', '/questions/' . $question->id, array( 'closed' => false ) ) )['closed'] );

		$data = $this->data(
			$this->request(
				'PATCH',
				'/questions/' . $question->id,
				array(
					'closed' => true,
					'note'   => 'Not a question.',
				)
			)
		);
		$this->assertTrue( $data['closed'] );

		// Closing does not end the request: a status sent with it is set too.
		$this->request( 'PATCH', '/questions/' . $question->id, array( 'closed' => false ) );
		$data = $this->data(
			$this->request(
				'PATCH',
				'/questions/' . $question->id,
				array(
					'closed' => true,
					'note'   => 'Not a question.',
					'status' => 'hidden',
				)
			)
		);
		$this->assertTrue( $data['closed'] );
		$this->assertSame( 'hidden', $data['status'] );
	}

	public function test_converts_answers_to_comments(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$other    = $this->answer( $this->user(), $question, 'Another answer.' );
		$hidden   = $this->answer( $this->user(), $question, 'A hidden answer.' );
		Services::post_service()->set_answer_status( new Actor( $this->administrator() ), $hidden, $question, Post::STATUS_HIDDEN );
		$this->login( 'editor' );
		$convert = fn ( array $params = array() ): \WP_REST_Response => $this->request( 'POST', '/answers/' . $answer->id . '/convert', $params );

		// Comments on questions are off by default, so the question is no target, as in Question2Answer.
		$this->assertSame( 400, $convert()->get_status() );
		$this->assertSame( 400, $convert( array( 'parent' => $hidden->id ) )->get_status() );
		$this->assertSame( 400, $convert( array( 'parent' => $answer->id ) )->get_status() );
		Options::update( 'posting', array( 'comment_on_as' => false ) );
		$this->assertSame( 400, $convert( array( 'parent' => $other->id ) )->get_status() );
		$this->assertSame( Post::ANSWER, $this->post( $answer->id )->type );

		Options::update(
			'posting',
			array(
				'comment_on_qs' => true,
				'comment_on_as' => true,
			)
		);
		$data = $this->data( $convert() );
		$this->assertSame( 'comment', $data['type'] );
		$this->assertSame( $question->id, $data['parent'] );
	}

	public function test_edits_keep_the_stored_format_unless_one_is_sent(): void {
		$author   = $this->user();
		$service  = Services::post_service();
		$question = $this->post( (int) $service->create_question( $author, 'A question written in HTML', '<p>Old</p>', 'html', array() ) );
		$answer   = $this->post( (int) $service->create_answer( $author, $question, '<p>Old</p>', 'html', null ) );
		$comment  = $this->post( (int) $service->create_comment( $author, $question, $answer, '<p>Old</p>', 'html', null ) );
		wp_set_current_user( (int) $author->user_id );

		foreach ( array(
			'questions' => $question,
			'answers'   => $answer,
			'comments'  => $comment,
		) as $base => $post ) {
			$route = '/' . $base . '/' . $post->id;
			$this->assertSame( 200, $this->request( 'PUT', $route, array( 'content' => '<p>New <strong>text of the post</strong></p><script>x</script>' ) )->get_status(), $base );
			$this->assertSame( 'html', $this->post( $post->id )->format, $base );
			// Comments keep the tags core allows in comments, without paragraphs.
			$this->assertSame( ( 'comments' === $base ? 'New <strong>text of the post</strong>' : '<p>New <strong>text of the post</strong></p>' ) . self::kept_script_text( 'x' ), $this->post( $post->id )->content, $base );

			// Sending a format changes it; HTML is filtered also when only the format is sent.
			$this->assertSame(
				200,
				$this->request(
					'PUT',
					$route,
					array(
						'content' => 'Plain text <b>' . $base . '</b>',
						'format'  => '',
					)
				)->get_status(),
				$base
			);
			$this->assertSame( '', $this->post( $post->id )->format, $base );
			$this->assertSame( 200, $this->request( 'PUT', $route, array( 'format' => 'html' ) )->get_status(), $base );
			$this->assertSame( 'html', $this->post( $post->id )->format, $base );
			$this->assertSame( 'Plain text <b>' . $base . '</b>', $this->post( $post->id )->content, $base );
		}
	}

	public function test_converts_answers_to_comments_on_other_answers(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$other    = $this->answer( $this->user(), $question, 'Another answer.' );
		$this->login( 'editor' );

		$data = $this->data( $this->request( 'POST', '/answers/' . $answer->id . '/convert', array( 'parent' => $other->id ) ) );

		$this->assertSame( 'comment', $data['type'] );
		$this->assertSame( $other->id, $data['parent'] );
	}

	public function test_moves_questions(): void {
		$question = $this->ask( $this->user() );
		$category = Services::categories()->create( null, 'Target' );
		$this->assertIsInt( $category );
		$this->login( 'editor' );

		$this->assertSame( 400, $this->request( 'PATCH', '/questions/' . $question->id, array( 'category' => 999 ) )->get_status() );
		$this->assertSame( $category, $this->data( $this->request( 'PATCH', '/questions/' . $question->id, array( 'category' => $category ) ) )['category']['id'] );
	}

	public function test_claims_anonymous_posts_with_the_visitor_cookie(): void {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'easyq_cookies',
			array(
				'id'      => 4242,
				'created' => current_time( 'mysql', true ),
			)
		);
		$question = $this->post( Services::post_service()->create_question( new Actor( null, 4242 ), 'Anonymous question title', 'x', '', array() ) );
		$user_id  = $this->login();

		$this->assertSame( 403, $this->request( 'PATCH', '/questions/' . $question->id, array( 'author' => $user_id ) )->get_status() );

		$_COOKIE[ \EasyQ\Util\Cookies::name( \EasyQ\Users\Visitor_Cookie::NAME ) ] = '4242';
		// For themselves only.
		$this->assertSame( 403, $this->request( 'PATCH', '/questions/' . $question->id, array( 'author' => $this->administrator() ) )->get_status() );
		$data = $this->data( $this->request( 'PATCH', '/questions/' . $question->id, array( 'author' => $user_id ) ) );

		$this->assertSame( $user_id, $data['author']['id'] );
	}

	public function test_the_buttons_send_the_requests_of_the_rest_api_that_exist(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$hidden   = $this->ask( $this->user(), 'A hidden question for the buttons' );
		Services::post_service()->set_question_status( Actor::system(), $hidden, Post::STATUS_HIDDEN );
		$queued = $this->ask( $this->user(), 'A queued question for the buttons', 'x', array(), null, true );
		$this->login( 'editor' );

		// Approving and rejecting are for posts awaiting approval, showing again for hidden posts.
		$this->assertNull( \EasyQ\REST\Post_Actions::run( $question->id, 'approve' ) );
		$this->assertNull( \EasyQ\REST\Post_Actions::run( $hidden->id, 'approve' ) );
		$this->assertNull( \EasyQ\REST\Post_Actions::run( $hidden->id, 'reject' ) );
		$this->assertNull( \EasyQ\REST\Post_Actions::run( $question->id, 'reshow' ) );
		$this->assertNull( \EasyQ\REST\Post_Actions::run( $question->id, 'unknown' ) );
		$this->assertSame( 'hidden', $this->post( $hidden->id )->status() );
		$this->assertSame( 200, \EasyQ\REST\Post_Actions::run( $hidden->id, 'reshow' )?->get_status() );
		$this->assertSame( 'normal', $this->post( $hidden->id )->status() );

		// Every button is a method of a route of the server.
		Services::post_service()->set_question_status( Actor::system(), $this->post( $hidden->id ), Post::STATUS_HIDDEN );
		$routes = rest_get_server()->get_routes( 'easyq/v1' );
		$wrong  = array();
		foreach ( \EasyQ\REST\Post_Actions::NAMES as $name ) {
			$post   = in_array( $name, array( 'convert' ), true ) ? $answer->id : $question->id;
			$button = \EasyQ\REST\Post_Actions::request( $post, $name, array( 'answer' => $answer->id ) ) ?? \EasyQ\REST\Post_Actions::request( $hidden->id, $name ) ?? \EasyQ\REST\Post_Actions::request( $queued->id, $name );
			if ( null === $button ) {
				$wrong[] = "$name: no request";
				continue;
			}
			[ $method, $route ] = $button;
			$found              = false;
			foreach ( $routes as $pattern => $handlers ) {
				if ( 1 === preg_match( '@^' . $pattern . '$@i', '/easyq/v1' . $route ) ) {
					foreach ( $handlers as $handler ) {
						$found = $found || ! empty( ( $handler['methods'] ?? array() )[ $method ] );
					}
				}
			}
			if ( ! $found ) {
				$wrong[] = "$name: $method $route";
			}
		}
		$this->assertSame( array(), $wrong );
	}

	public function test_hidden_posts_respond_with_not_found_to_others(): void {
		$question = $this->ask( $this->user() );
		Services::post_service()->set_question_status( Actor::system(), $question, Post::STATUS_HIDDEN );
		$this->login();

		$this->assertSame( 404, $this->request( 'POST', '/posts/' . $question->id . '/vote', array( 'vote' => 1 ) )->get_status() );
	}

	public function test_an_author_without_an_account_names_themselves_again_when_editing(): void {
		\EasyQ\Settings\Options::update( 'posting', array( 'allow_anonymous_naming' => true ) );
		remove_all_filters( 'sanitize_option_' . \EasyQ\Settings\Options::option_name( 'permissions' ) );
		\EasyQ\Settings\Options::update( 'permissions', array( 'permit_edit_q' => \EasyQ\Users\Permits::ALL ) );
		$question = $this->post( Services::post_service()->create_question( new Actor( null, 4242, '192.0.2.9' ), 'A question without an account', 'Text of the question.', '', array(), null, null, 'Guest' ) );
		$GLOBALS['wpdb']->insert(
			\EasyQ\Database\Schema::table( 'cookies' ),
			array(
				'id'      => 4242,
				'created' => current_time( 'mysql', true ),
			)
		);
		$cookie             = \EasyQ\Util\Cookies::name( \EasyQ\Users\Visitor_Cookie::NAME );
		$_COOKIE[ $cookie ] = '4242';
		wp_set_current_user( 0 );

		// As Question2Answer offers the field to the author (pages/question-post.php); stored as typed (F-262).
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'question', $question ) );
		// Filled by the browser as core's comment form (`autocomplete="name"`, WCAG 1.3.5, F-266).
		$this->assertMatchesRegularExpression( '/<input type="text"[^>]* name="easyq_author"[^>]* autocomplete="name"/', \EasyQ\Blocks\Render\Forms::edit_form( $question ) );
		$this->assertSame( 200, $this->request( 'PUT', '/questions/' . $question->id, array( 'name' => "Ada <3 %ab\t" ) )->get_status() );
		Services::posts()->forget( $question->id );
		$this->assertSame( 'Ada <3 %ab', $this->post( $question->id )->author_name );

		// F-492: not while the site lets no visitor name themselves.
		\EasyQ\Settings\Options::update( 'posting', array( 'allow_anonymous_naming' => false ) );
		$this->assertStringNotContainsString( 'name="easyq_author"', \EasyQ\Blocks\Render\Forms::edit_form( $this->post( $question->id ) ) );
		$this->request( 'PUT', '/questions/' . $question->id, array( 'name' => 'Renamed while not allowed' ) );
		Services::posts()->forget( $question->id );
		$this->assertSame( 'Ada <3 %ab', $this->post( $question->id )->author_name );
		\EasyQ\Settings\Options::update( 'posting', array( 'allow_anonymous_naming' => true ) );

		// Not someone else, who edits with an account.
		unset( $_COOKIE[ $cookie ] );
		wp_set_current_user( $this->administrator() );
		$this->assertStringNotContainsString( 'name="easyq_author"', \EasyQ\Blocks\Render\Forms::edit_form( $this->post( $question->id ) ) );
		$this->request( 'PUT', '/questions/' . $question->id, array( 'name' => 'Not the author' ) );
		Services::posts()->forget( $question->id );
		$this->assertSame( 'Ada <3 %ab', $this->post( $question->id )->author_name );
		\EasyQ\Blocks\Block_Context::router()->set_current( null );
	}
}
