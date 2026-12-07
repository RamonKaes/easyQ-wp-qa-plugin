<?php
/**
 * Tests for what a REST request answers when its item changed after its permission check.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Schema;
use EasyQ\Limits\Limits;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The permission check and the callback of a route are two steps of a request. Between them
 * another request may hide the post, take the role of the user, reach the limit or delete the
 * item: the callback then answers with the refusal of its own second look, and stores nothing.
 *
 * The other request is played by the filter `rest_dispatch_request` of core, which runs
 * between the two steps (`WP_REST_Server::respond_to_request()`), as in `Status_Race_Test`,
 * and once by the filter `query`, as in `Concurrency_Test`.
 *
 * @covers \EasyQ\REST\Controller
 * @covers \EasyQ\REST\Answers_Controller
 * @covers \EasyQ\REST\Comments_Controller
 * @covers \EasyQ\REST\Questions_Controller
 * @covers \EasyQ\REST\Posts_Controller
 * @covers \EasyQ\REST\Post_Item_Controller
 * @covers \EasyQ\REST\Messages_Controller
 * @covers \EasyQ\REST\Users_Controller
 * @covers \EasyQ\REST\Feedback_Controller
 * @covers \EasyQ\Messages\Messages
 */
final class REST_Meanwhile_Test extends REST_Test_Case {

	/**
	 * Sends a request while another request acts between its permission check and its callback.
	 *
	 * @param callable             $meanwhile What the other request does.
	 * @param string               $method    HTTP method.
	 * @param string               $route     Route below easyq/v1.
	 * @param array<string, mixed> $params    Parameters.
	 * @param WP_REST_Request|null $request   A prepared request to send instead.
	 * @return WP_REST_Response
	 */
	private function request_while( callable $meanwhile, string $method, string $route, array $params = array(), ?WP_REST_Request $request = null ): WP_REST_Response {
		$ran    = 0;
		$filter = static function ( mixed $result ) use ( $meanwhile, &$ran ): mixed {
			// Only a request that passed its permission check: a refusal arrives here as an error.
			if ( null === $result && 0 === $ran ) {
				++$ran;
				$meanwhile();
			}

			return $result;
		};
		add_filter( 'rest_dispatch_request', $filter, PHP_INT_MAX );
		try {
			$response = null === $request ? $this->request( $method, $route, $params ) : rest_get_server()->dispatch( $request );
		} finally {
			remove_filter( 'rest_dispatch_request', $filter, PHP_INT_MAX );
		}
		$this->assertSame( 1, $ran, 'The request passed its permission check, and the other request acted before its callback.' );

		return $response;
	}

	/**
	 * Takes the role of a user away, as an administrator does on the Users screen.
	 *
	 * @param int $user_id User.
	 */
	private static function demote( int $user_id ): void {
		$user = get_userdata( $user_id );
		self::assertInstanceOf( \WP_User::class, $user );
		$user->set_role( 'subscriber' );
	}

	/**
	 * Uses up the limit of an action for a user, as the requests that came first did.
	 *
	 * @param string $action  Action.
	 * @param int    $user_id User.
	 */
	private static function use_up( string $action, int $user_id ): void {
		$actor = Actor::user( $user_id );
		for ( $i = Services::limits()->remaining( $action, $actor ); $i > 0; $i-- ) {
			Services::limits()->increment( $action, $actor );
		}
	}

	/**
	 * Data: the routes that read a post or the replies to it, with the post the route names.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function reading_routes(): array {
		return array(
			'the answers of a question'  => array( '/questions/%d/answers', 'question' ),
			'an answer'                  => array( '/answers/%d', 'answer' ),
			'the comments on a post'     => array( '/posts/%d/comments', 'answer' ),
			'a comment'                  => array( '/comments/%d', 'comment' ),
			'a question'                 => array( '/questions/%d', 'question' ),
			'a post of any type'         => array( '/posts/%d', 'comment' ),
			'the comments on a question' => array( '/posts/%d/comments', 'question' ),
		);
	}

	/**
	 * @dataProvider reading_routes
	 *
	 * @param string $route Route with a place for the ID.
	 * @param string $which Which post of the thread the route names.
	 */
	public function test_a_post_hidden_after_the_check_is_not_found( string $route, string $which ): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		$named    = array(
			'question' => $question,
			'answer'   => $answer,
			'comment'  => $comment,
		)[ $which ];
		$this->login();
		$path = sprintf( $route, $named->id );

		// The route shows the post while it is visible.
		$this->assertSame( 200, $this->request( 'GET', $path )->get_status() );

		$service  = Services::post_service();
		$response = $this->request_while(
			static function () use ( $service, $question, $answer, $comment, $which ): void {
				$hidden = match ( $which ) {
					'question' => $service->set_question_status( Actor::system(), $question, Post::STATUS_HIDDEN ),
					'answer'   => $service->set_answer_status( Actor::system(), $answer, $question, Post::STATUS_HIDDEN ),
					default    => $service->set_comment_status( Actor::system(), $comment, $question, $answer, Post::STATUS_HIDDEN ),
				};
				self::assertTrue( $hidden );
			},
			'GET',
			$path
		);

		$this->assertSame( 404, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'rest_post_invalid_id', $response->as_error()?->get_error_code() );
	}

	/**
	 * Data: the routes that show a post, or a list of replies, for editing.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function editing_routes(): array {
		return array(
			'the answers of a question' => array( '/questions/%d/answers', 'question' ),
			'an answer'                 => array( '/answers/%d', 'answer' ),
			'the comments on a post'    => array( '/posts/%d/comments', 'answer' ),
			'a comment'                 => array( '/comments/%d', 'comment' ),
			'a question'                => array( '/questions/%d', 'question' ),
			'a post of any type'        => array( '/posts/%d', 'answer' ),
		);
	}

	/**
	 * @dataProvider editing_routes
	 *
	 * @param string $route Route with a place for the ID.
	 * @param string $which Which post of the thread the route names.
	 */
	public function test_the_edit_context_is_refused_to_a_moderator_who_lost_the_role_after_the_check( string $route, string $which ): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		$named    = array(
			'question' => $question,
			'answer'   => $answer,
			'comment'  => $comment,
		)[ $which ];
		$user_id  = $this->login( 'administrator' );
		$path     = sprintf( $route, $named->id );

		// With the role the context is shown.
		$this->assertSame( 200, $this->request( 'GET', $path, array( 'context' => 'edit' ) )->get_status() );

		$response = $this->request_while(
			static function () use ( $user_id ): void {
				self::demote( $user_id );
			},
			'GET',
			$path,
			array( 'context' => 'edit' )
		);

		$this->assertSame( 403, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'rest_forbidden_context', $response->as_error()?->get_error_code() );
	}

	public function test_a_comment_whose_thread_is_broken_is_not_found(): void {
		global $wpdb;
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		$this->assertSame( 200, $this->request( 'GET', '/comments/' . $comment->id )->get_status() );

		// The row of the answer is gone, as after a broken import: the comment hangs in the air.
		$wpdb->delete( Schema::table( 'posts' ), array( 'id' => $answer->id ) );
		Services::posts()->forget( $answer->id );

		foreach ( array( '/comments/' . $comment->id, '/posts/' . $comment->id ) as $path ) {
			$response = $this->request( 'GET', $path );
			$this->assertSame( 404, $response->get_status(), $path );
			$this->assertSame( 'rest_post_invalid_id', $response->as_error()?->get_error_code(), $path );
		}
	}

	public function test_a_comment_that_is_too_short_is_refused_with_its_field(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$this->login();
		$before = count( Services::posts()->children( $question->id ) );

		$response = $this->request( 'POST', '/posts/' . $answer->id . '/comments', array( 'content' => 'Too short' ) );

		$this->assertSame( 400, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'rest_invalid_param', $response->as_error()?->get_error_code() );
		$this->assertArrayHasKey( 'content', $this->data( $response )['data']['params'] ?? array() );
		Services::posts()->forget( $question->id );
		$this->assertSame( $before, count( Services::posts()->children( $question->id ) ), 'Nothing is stored.' );
	}

	public function test_deleting_an_answer_shown_again_after_the_check_answers_409(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$service  = Services::post_service();
		$this->assertTrue( $service->set_answer_status( Actor::system(), $answer, $question, Post::STATUS_HIDDEN ) );
		$this->login( 'administrator' );

		$response = $this->request_while(
			function () use ( $service, $answer, $question ): void {
				self::assertTrue( $service->set_answer_status( Actor::system(), $this->post( $answer->id ), $question, Post::STATUS_NORMAL ) );
			},
			'DELETE',
			'/answers/' . $answer->id,
			array( 'force' => true )
		);

		$this->assertSame( 409, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'not_hidden', $response->as_error()?->get_error_code() );
		$this->assertSame( Post::ANSWER, $this->post( $answer->id )->type, 'The answer stays.' );
	}

	public function test_a_flag_is_refused_when_flagging_was_turned_off_after_the_check(): void {
		$question = $this->ask( $this->user() );
		$user_id  = $this->login();
		$this->take_part( $user_id );

		$response = $this->request_while(
			static function (): void {
				Options::update( 'spam', array( 'flagging_of_posts' => false ) );
			},
			'PATCH',
			'/posts/' . $question->id . '/flag',
			array( 'flag' => true )
		);

		$this->assertSame( 403, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'flag_not_allowed', $response->as_error()?->get_error_code() );
		$this->assertSame( 0, $this->post( $question->id )->flag_count );
		$this->assertFalse( Services::votes()->has_flagged( $question->id, $user_id ) );
	}

	public function test_moving_a_question_that_was_deleted_while_it_was_edited_answers_409(): void {
		global $wpdb;
		Options::update( 'general', array( 'tags_or_categories' => 'tc' ) );
		$category = Services::categories()->create( null, 'Destination' );
		$this->assertIsInt( $category );
		$question = $this->ask( $this->user() );
		$this->login( 'administrator' );

		// The other request deletes the question right before this one moves it, after its edit.
		$table  = Schema::table( 'posts' );
		$done   = false;
		$delete = static function ( string $query ) use ( $wpdb, $table, $question, &$done ): string {
			if ( ! $done && 1 === preg_match( '/^\s*UPDATE `' . preg_quote( $table, '/' ) . '` SET `category_id`/', $query ) ) {
				$done = true;
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', $table, $question->id ) );
			}

			return $query;
		};
		add_filter( 'query', $delete );
		try {
			$response = $this->request(
				'PATCH',
				'/questions/' . $question->id,
				array(
					'title'    => 'How do I configure the widget today?',
					'category' => $category,
				)
			);
		} finally {
			remove_filter( 'query', $delete );
		}

		$this->assertTrue( $done, 'The other request deleted the question.' );
		$this->assertSame( 409, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'easyq_changed', $response->as_error()?->get_error_code() );
	}

	public function test_a_private_message_deleted_twice_at_once_is_not_found_the_second_time(): void {
		$sender    = (int) $this->user()->user_id;
		$recipient = $this->login();
		$this->take_part( $sender );
		$this->take_part( $recipient );
		$id = Services::messages()->send( Actor::user( $sender ), get_userdata( $recipient ), 'A private message to delete.' );
		$this->assertIsInt( $id );
		// The sender has deleted their side already: the message goes with the side of the recipient.
		$this->assertNotInstanceOf( \WP_Error::class, Services::messages()->delete_private( Actor::user( $sender ), $id ) );
		$this->assertNotNull( Services::messages()->find( $id ) );

		$response = $this->request_while(
			static function () use ( $recipient, $id ): void {
				// The same click, sent twice.
				self::assertNotInstanceOf( \WP_Error::class, Services::messages()->delete_private( Actor::user( $recipient ), $id ) );
			},
			'DELETE',
			'/messages/' . $id
		);

		$this->assertSame( 404, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'easyq_not_found', $response->as_error()?->get_error_code() );
		$this->assertSame( 'This message does not exist.', $response->as_error()?->get_error_message() );
	}

	public function test_a_wall_post_answered_after_the_check_is_no_longer_deleted_by_its_author(): void {
		$owner  = (int) $this->user()->user_id;
		$author = $this->login();
		$this->take_part( $owner );
		$this->take_part( $author );
		$id = Services::messages()->post_on_wall( Actor::user( $author ), get_userdata( $owner ), 'A post on the wall of another user.' );
		$this->assertIsInt( $id );

		$response = $this->request_while(
			static function () use ( $owner ): void {
				self::assertIsInt( Services::messages()->post_on_wall( Actor::user( $owner ), get_userdata( $owner ), 'The reply of the owner of the wall.' ) );
			},
			'DELETE',
			"/users/$owner/wall/$id",
			array( 'force' => true )
		);

		$this->assertSame( 403, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'rest_cannot_delete', $response->as_error()?->get_error_code() );
		$this->assertSame( 'Sorry, you are not allowed to delete this wall post.', $response->as_error()?->get_error_message() );
		$this->assertNotNull( Services::messages()->find( $id ), 'The post stays.' );
	}

	public function test_an_approved_user_cannot_be_sent_back_to_wait_for_approval(): void {
		Options::update( 'spam', array( 'moderate_users' => true ) );
		$user = $this->take_part( (int) $this->user()->user_id );
		wp_set_current_user( $this->administrator() );

		$response = $this->request( 'PATCH', '/users/' . $user, array( 'awaiting_approval' => true ) );

		$this->assertSame( 400, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'rest_invalid_param', $response->as_error()?->get_error_code() );
		$this->assertSame( 'An approved user cannot wait for approval again.', $this->data( $response )['data']['params']['awaiting_approval'] ?? null );
		$this->assertFalse( \EasyQ\Users\User_Status::awaits_approval( $user ) );
	}

	/**
	 * Data: the methods of the route of the own profile.
	 *
	 * @return array<string, array{string, array<string, mixed>}>
	 */
	public static function own_profile_requests(): array {
		return array(
			'reading the own profile'  => array( 'GET', array() ),
			'changing the own profile' => array( 'POST', array( 'accepts_messages' => false ) ),
		);
	}

	/**
	 * @dataProvider own_profile_requests
	 *
	 * @param string               $method HTTP method.
	 * @param array<string, mixed> $params Parameters.
	 */
	public function test_the_own_profile_of_an_account_deleted_after_the_check_is_not_found( string $method, array $params ): void {
		$user_id = $this->login();
		$this->assertSame( 200, $this->request( $method, '/users/me', $params )->get_status() );

		$response = $this->request_while(
			static function () use ( $user_id ): void {
				self::delete_user( $user_id );
			},
			$method,
			'/users/me',
			$params
		);

		$this->assertSame( 404, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'rest_user_invalid_id', $response->as_error()?->get_error_code() );
	}

	public function test_an_avatar_is_refused_when_the_limit_of_uploads_is_reached_after_the_check(): void {
		Options::update( 'users', array( 'avatar_allow_upload' => true ) );
		$user_id = $this->login();
		$tmp     = wp_tempnam( 'avatar' );
		copy( DIR_TESTDATA . '/images/canola.jpg', $tmp );
		$request = new WP_REST_Request( 'POST', '/easyq/v1/users/me' );
		$request->set_file_params(
			array(
				'avatar' => array(
					'name'     => 'canola.jpg',
					'type'     => 'image/jpeg',
					'tmp_name' => $tmp,
					'size'     => (int) filesize( $tmp ),
					'error'    => UPLOAD_ERR_OK,
				),
			)
		);

		$response = $this->request_while(
			static function () use ( $user_id ): void {
				self::use_up( Limits::UPLOADS, $user_id );
			},
			'POST',
			'/users/me',
			array(),
			$request
		);
		wp_delete_file( $tmp );

		$this->assertSame( 429, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'easyq_limit', $response->as_error()?->get_error_code() );
		$this->assertNull( \EasyQ\Users\Avatars::attachment_id( $user_id ), 'No avatar is stored.' );
	}

	public function test_feedback_is_not_sent_when_the_limit_is_reached_after_the_check(): void {
		reset_phpmailer_instance();
		Options::update( 'emails', array( 'feedback_email' => 'owner@example.org' ) );
		$user_id = $this->login();

		$response = $this->request_while(
			static function () use ( $user_id ): void {
				self::use_up( Limits::FEEDBACK, $user_id );
			},
			'POST',
			'/feedback',
			array( 'message' => 'The search could be better.' )
		);

		$this->assertSame( 429, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'easyq_limit', $response->as_error()?->get_error_code() );
		$this->assertSame( array(), tests_retrieve_phpmailer_instance()->mock_sent, 'No email goes out.' );
	}
}
