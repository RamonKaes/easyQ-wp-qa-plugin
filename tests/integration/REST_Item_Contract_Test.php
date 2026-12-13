<?php
/**
 * Tests for what the REST controllers answer to callers other than their own routes.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Posts\Post;
use EasyQ\REST\Categories_Controller;
use EasyQ\REST\Controller;
use EasyQ\REST\Messages_Controller;
use EasyQ\REST\Post_Actions;
use EasyQ\REST\Questions_Controller;
use EasyQ\REST\Tags_Controller;
use EasyQ\REST\User_Fields_Controller;
use EasyQ\REST\Users_Controller;
use EasyQ\Services;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `prepare_item_for_response()` is public, as `WP_REST_Controller` declares it, and takes any
 * item: a caller that hands a controller something else than its item gets an error result,
 * never an exception. A controller built on the base class without a schema title of easyQ gets
 * its response without the filter of an item. A route another plugin adds below `easyq/v1`
 * has the parts of its path described in the index, and a button of a comment sends its request
 * to the route of comments.
 *
 * @covers \EasyQ\REST\Controller
 * @covers \EasyQ\REST\Categories_Controller
 * @covers \EasyQ\REST\Tags_Controller
 * @covers \EasyQ\REST\User_Fields_Controller
 * @covers \EasyQ\REST\Users_Controller
 * @covers \EasyQ\REST\Messages_Controller
 * @covers \EasyQ\REST\REST_API
 * @covers \EasyQ\REST\Post_Actions
 */
final class REST_Item_Contract_Test extends REST_Test_Case {

	/**
	 * Data: the controllers that answer an item that is not theirs with an error.
	 *
	 * @return array<string, array{class-string<Controller>, mixed}>
	 */
	public static function controllers(): array {
		return array(
			'posts take a post'             => array( Questions_Controller::class, array( 'id' => 1 ) ),
			'categories take a category'    => array( Categories_Controller::class, 7 ),
			'tags take an array'            => array( Tags_Controller::class, 'widgets' ),
			'user fields take a user field' => array( User_Fields_Controller::class, new \stdClass() ),
			'users take a user'             => array( Users_Controller::class, 1 ),
		);
	}

	/**
	 * @dataProvider controllers
	 *
	 * @param string $controller Class of the controller.
	 * @param mixed  $item       Something that is not its item.
	 * @phpstan-param class-string<Controller> $controller
	 */
	public function test_an_item_of_another_kind_is_answered_with_an_error( string $controller, mixed $item ): void {
		$result = ( new $controller() )->prepare_item_for_response( $item, new WP_REST_Request( 'GET', '/easyq/v1/questions' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'easyq_invalid_item', $result->get_error_code() );
		$this->assertSame( 'The item cannot be shown.', $result->get_error_message() );
		$this->assertSame( array( 'status' => 500 ), $result->get_error_data() );
	}

	public function test_the_controller_of_messages_answers_what_is_no_message_with_an_empty_response(): void {
		$result = ( new Messages_Controller() )->prepare_item_for_response( new \stdClass(), new WP_REST_Request( 'GET', '/easyq/v1/messages' ) );

		$this->assertSame( array(), $result->get_data() );
		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( array(), $result->get_links() );
	}

	public function test_a_controller_without_a_schema_title_of_easyq_answers_without_the_filter_of_an_item(): void {
		$controller = new class() extends Controller {

			/**
			 * A schema as a controller of another plugin may have it: with a title of its own.
			 *
			 * @return array<string, mixed>
			 */
			protected function item_schema(): array {
				return array(
					'$schema'    => 'http://json-schema.org/draft-04/schema#',
					'title'      => 'gadget',
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'    => 'integer',
							'context' => array( 'view' ),
						),
					),
				);
			}

			/**
			 * Shows an item of the controller.
			 *
			 * @param WP_REST_Request $request Request.
			 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
			 * @return WP_REST_Response
			 */
			public function show( WP_REST_Request $request ): WP_REST_Response {
				return $this->respond_with( array( 'id' => 5 ), $request );
			}
		};

		$fired = array();
		$spy   = static function ( string $hook ) use ( &$fired ): void {
			if ( str_starts_with( $hook, 'easyq_rest_prepare_' ) ) {
				$fired[] = $hook;
			}
		};
		add_action( 'all', $spy );
		$response = $controller->show( new WP_REST_Request( 'GET', '/easyq/v1/gadgets/5' ) );
		remove_action( 'all', $spy );

		$this->assertSame( array( 'id' => 5 ), $response->get_data() );
		$this->assertSame( array(), $fired, 'No filter with half a name.' );

		// The same data through a controller of easyQ passes the filter of its item.
		$this->login( 'administrator' );
		$category = Services::categories()->create( null, 'Gadgets' );
		$this->assertIsInt( $category );
		add_action( 'all', $spy );
		$this->request( 'GET', '/categories/' . $category );
		remove_action( 'all', $spy );
		$this->assertSame( array( 'easyq_rest_prepare_category' ), $fired );
	}

	public function test_a_path_part_with_a_list_of_words_is_described_with_its_words(): void {
		global $wp_rest_server;
		// A route as another plugin adds one below the namespace of easyQ.
		$register = static function (): void {
			register_rest_route(
				'easyq/v1',
				'/gadgets/(?P<action>start|stop-now)/(?P<name>[a-z]+)',
				array(
					array(
						'methods'             => 'GET',
						'callback'            => '__return_null',
						'permission_callback' => '__return_true',
					),
				)
			);
			// F-495: a route that describes a path part itself keeps its own words.
			register_rest_route(
				'easyq/v1',
				'/gadgets/(?P<name>[a-z]+)',
				array(
					array(
						'methods'             => 'GET',
						'callback'            => '__return_null',
						'permission_callback' => '__return_true',
						'args'                => array(
							'name' => array(
								'description' => 'Name of the gadget.',
								'type'        => 'string',
								'enum'        => array( 'lamp', 'clock' ),
							),
						),
					),
				)
			);
		};
		add_action( 'rest_api_init', $register );
		$wp_rest_server = new \Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		remove_action( 'rest_api_init', $register );

		$index  = $this->data( $this->request( 'GET', '' ) );
		$routes = $index['routes'] ?? array();
		$this->assertArrayHasKey( '/easyq/v1/gadgets/(?P<action>start|stop-now)/(?P<name>[a-z]+)', $routes );
		$args = $routes['/easyq/v1/gadgets/(?P<action>start|stop-now)/(?P<name>[a-z]+)']['endpoints'][0]['args'];

		$this->assertSame( 'Name of the action.', $args['action']['description'] );
		$this->assertSame( 'string', $args['action']['type'] );
		$this->assertSame( array( 'start', 'stop-now' ), $args['action']['enum'] );
		// A pattern that is no list of words has no enumeration.
		$this->assertSame( 'string', $args['name']['type'] );
		$this->assertArrayNotHasKey( 'enum', $args['name'] );

		$this->assertArrayHasKey( '/easyq/v1/gadgets/(?P<name>[a-z]+)', $routes );
		$own = $routes['/easyq/v1/gadgets/(?P<name>[a-z]+)']['endpoints'][0]['args']['name'];
		$this->assertSame( 'Name of the gadget.', $own['description'] );
		$this->assertSame( array( 'lamp', 'clock' ), $own['enum'] );
	}

	public function test_the_button_of_a_comment_sends_its_request_to_the_route_of_comments(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );

		$this->assertSame( array( 'PATCH', '/comments/' . $comment->id, array( 'status' => Post::STATUS_HIDDEN ) ), Post_Actions::request( $comment->id, 'hide' ) );
		$this->assertSame( array( 'DELETE', '/comments/' . $comment->id, array( 'force' => true ) ), Post_Actions::request( $comment->id, 'delete' ) );

		$this->login( 'administrator' );
		$response = Post_Actions::run( $comment->id, 'hide' );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'comment', $this->data( $response )['type'] ?? null );
		$this->assertSame( Post::COMMENT . '_HIDDEN', $this->post( $comment->id )->type );
		$this->assertSame( Post::ANSWER, $this->post( $answer->id )->type, 'Only the comment.' );
		$this->assertContains( 'c_hide', $this->event_names() );
		$this->assertNotNull( Actor::current()->user_id );
	}
}
