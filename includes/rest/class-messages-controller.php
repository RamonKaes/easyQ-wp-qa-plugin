<?php
/**
 * REST endpoints for wall posts and private messages.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Frontend\URLs;
use EasyQ\Limits\Limits;
use EasyQ\Messages\Message;
use EasyQ\Messages\Messages;
use EasyQ\Services;
use EasyQ\Settings\Options;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Walls of users and private messages.
 *
 * Routes:
 *
 * - `GET`, `POST /easyq/v1/users/{id}/wall`
 * - `DELETE /easyq/v1/users/{id}/wall/{message}`
 * - `GET`, `POST /easyq/v1/messages`
 * - `DELETE /easyq/v1/messages/{id}`
 *
 * @since 1.0.0
 */
final class Messages_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'messages';

	/**
	 * Returns an error of the input of a message as core returns invalid parameters
	 * (`rest_invalid_param` with `params` and `details`), and any other error as it is.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Error $error Error of Messages, with its fields in `fields`.
	 * @return WP_Error
	 */
	private static function input_error( WP_Error $error ): WP_Error {
		$data   = $error->get_error_data();
		$fields = is_array( $data ) && is_array( $data['fields'] ?? null ) ? $data['fields'] : array();
		if ( array() === $fields ) {
			return $error;
		}

		$errors = new WP_Error();
		foreach ( $fields as $field => $message ) {
			$errors->add( (string) $field, is_string( $message ) ? $message : $error->get_error_message() );
		}

		return REST_Errors::invalid( $errors );
	}

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		$content = array(
			'content' => array(
				'description'       => __( 'Text of the message.', 'easyq' ),
				'type'              => 'string',
				'required'          => true,
				'validate_callback' => array( Post_Input::class, 'validate_text' ),
			),
		);

		register_rest_route(
			self::NAMESPACE,
			'/users/(?P<id>\d+)/wall',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_wall' ),
					'permission_callback' => array( $this, 'view_wall_permissions_check' ),
					'args'                => $this->read_args() + $this->pagination_args( 10 ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_wall_post' ),
					'permission_callback' => array( $this, 'create_wall_post_permissions_check' ),
					'args'                => $content,
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/users/(?P<id>\d+)/wall/(?P<message>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_wall_post' ),
					'permission_callback' => array( $this, 'delete_wall_post_permissions_check' ),
					'args'                => $this->force_args(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'logged_in' ),
					'args'                => $this->read_args() + array(
						'box'  => array(
							'description' => __( 'Received or sent messages.', 'easyq' ),
							'type'        => 'string',
							'enum'        => array( 'inbox', 'sent' ),
							'default'     => 'inbox',
						),
						'with' => array(
							'description' => __( 'The latest messages with this user instead, oldest first.', 'easyq' ),
							'type'        => 'integer',
						),
					) + $this->pagination_args( 10 ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => $content + array(
						'to' => array(
							'description' => __( 'Recipient.', 'easyq' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'delete_item_permissions_check' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks that the request comes from a logged in user.
	 *
	 * @since 1.0.0
	 *
	 * @return true|WP_Error
	 */
	public function logged_in(): bool|WP_Error {
		return is_user_logged_in() ? true : REST_Errors::permission( 'login', 'own' );
	}

	/**
	 * Lists the posts on a wall.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_wall( $request ): WP_REST_Response|WP_Error {
		$owner = $this->owner( $request );
		if ( $owner instanceof WP_Error ) {
			return $owner;
		}

		$per_page = max( 1, (int) self::int_param( $request, 'per_page' ) );
		$found    = Services::messages()->wall( $owner->ID, max( 1, (int) self::int_param( $request, 'page' ) ), $per_page );

		return $this->paginated( $this->collection( $found['messages'], $request ), $found['total'], $per_page, $request );
	}

	/**
	 * Posts on a wall.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_wall_post( $request ): WP_REST_Response|WP_Error {
		$owner = $this->owner( $request );
		if ( $owner instanceof WP_Error ) {
			return $owner;
		}

		$actor   = $this->actor();
		$content = (string) self::string_param( $request, 'content' );
		$id      = Services::limits()->within( Limits::WALL_POSTS, $actor, static fn () => Services::messages()->post_on_wall( $actor, $owner, $content ) );
		if ( $id instanceof WP_Error && Limits::refused( $id ) ) {
			return $id;
		}
		if ( $id instanceof WP_Error ) {
			return self::input_error( $id );
		}

		$response = $this->prepare_item_for_response( Services::messages()->find( $id ), $request );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * Checks whether the user may read a wall: as the profile it belongs to, with the
	 * permission to view the Q&A pages.
	 *
	 * @since 1.0.0
	 *
	 * @return true|WP_Error
	 */
	public function view_wall_permissions_check(): bool|WP_Error {
		return $this->check_view( 'permit_view_q_page', $this->actor(), null, true, 'view_wall' );
	}

	/**
	 * Checks whether the actor may post on the wall: the site is writable, the wall exists and
	 * accepts posts from them.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_wall_post_permissions_check( $request ): bool|WP_Error {
		$owner = $this->owner( $request );
		if ( $owner instanceof WP_Error ) {
			return $owner;
		}

		$reason = Services::messages()->wall_error( $this->actor(), $owner );

		return null === $reason ? true : Messages::refused( $reason, 'create_wall_post' );
	}

	/**
	 * Checks whether the actor may delete a wall post: the post is on this wall and theirs to delete.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function delete_wall_post_permissions_check( $request ): bool|WP_Error {
		$post = Services::messages()->find( (int) self::int_param( $request, 'message' ) );
		if ( null === $post || Messages::WALL !== $post->type || (int) self::int_param( $request, 'id' ) !== $post->to_user_id ) {
			return REST_Errors::not_found( 'other' );
		}

		return Services::messages()->can_delete_wall_post( $this->actor(), $post )
			? true
			: REST_Errors::permission( 'level', 'delete_wall_post' );
	}

	/**
	 * Deletes a wall post.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_wall_post( $request ): WP_REST_Response|WP_Error {
		$force = self::force_error( $request );
		if ( null !== $force ) {
			return $force;
		}

		$id   = (int) self::int_param( $request, 'message' );
		$post = Services::messages()->find( $id );
		if ( null === $post || (int) self::int_param( $request, 'id' ) !== $post->to_user_id ) {
			return REST_Errors::not_found( 'other' );
		}

		$previous = $this->prepare_item_for_response( $post, $request )->get_data();
		$deleted  = Services::messages()->delete_wall_post( $this->actor(), $id );
		if ( $deleted instanceof WP_Error ) {
			// Not covered: the permission check refused who may not delete (Messages_Test); this guards a change in between.
			return $deleted;
		}

		return new WP_REST_Response(
			array(
				'deleted'  => true,
				'previous' => $previous,
			)
		);
	}

	/**
	 * Lists the received or sent private messages, or the conversation with a user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		if ( ! Options::get_bool( 'users', 'allow_private_messages' ) || ! Options::get_bool( 'users', 'show_message_history' ) ) {
			return REST_Errors::not_found( 'other' );
		}

		$user_id = get_current_user_id();
		$with    = self::int_param( $request, 'with' );
		if ( null !== $with ) {
			$messages = Services::messages()->conversation( $user_id, $with );

			return new WP_REST_Response( $this->collection( $messages, $request ) );
		}

		$per_page = max( 1, (int) self::int_param( $request, 'per_page' ) );
		$found    = Services::messages()->box( $user_id, (string) self::string_param( $request, 'box' ), max( 1, (int) self::int_param( $request, 'page' ) ), $per_page );

		return $this->paginated( $this->collection( $found['messages'], $request ), $found['total'], $per_page, $request );
	}

	/**
	 * Checks whether the actor may send a private message to the recipient: as the message page
	 * of that user (`Router`), only to a user whose profile the sender may see, and only while
	 * messages are on, the recipient accepts them and the sender is not blocked or over the limit.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		$logged_in = $this->logged_in();
		if ( true !== $logged_in ) {
			return $logged_in;
		}

		$to = $this->recipient( $request );
		if ( null === $to ) {
			return REST_Errors::not_found( 'user' );
		}

		$reason = Services::messages()->message_error( $this->actor(), $to );

		return null === $reason ? true : Messages::refused( $reason, 'create_message' );
	}

	/**
	 * Returns the recipient of a request, if the sender may see the profile.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_User|null
	 */
	private function recipient( WP_REST_Request $request ): ?\WP_User {
		$to = get_userdata( (int) self::int_param( $request, 'to' ) );

		return false !== $to && Services::user_query()->is_shown( $to, $this->actor()->user_id ) ? $to : null;
	}

	/**
	 * Sends a private message.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		$to = $this->recipient( $request );
		if ( null === $to ) {
			// Not covered: the permission check found the recipient; this guards a change in between.
			return REST_Errors::not_found( 'user' );
		}

		$actor   = $this->actor();
		$content = (string) self::string_param( $request, 'content' );
		$id      = Services::limits()->within( Limits::MESSAGES, $actor, static fn () => Services::messages()->send( $actor, $to, $content ) );
		if ( $id instanceof WP_Error && Limits::refused( $id ) ) {
			return $id;
		}
		if ( $id instanceof WP_Error ) {
			return self::input_error( $id );
		}

		$message  = null === $id ? null : Services::messages()->find( $id );
		$response = null === $message
			? new WP_REST_Response(
				array(
					'sent'   => true,
					'stored' => false,
				)
			)
			: $this->prepare_item_for_response( $message, $request );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * Checks whether the actor may delete a private message: only one they sent or received.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function delete_item_permissions_check( $request ): bool|WP_Error {
		$logged_in = $this->logged_in();
		if ( true !== $logged_in ) {
			return $logged_in;
		}

		$message = Services::messages()->find( (int) self::int_param( $request, 'id' ) );
		$user_id = $this->actor()->user_id;

		return null !== $message && Messages::PRIVATE === $message->type && in_array( $user_id, array( $message->from_user_id, $message->to_user_id ), true )
			? true
			: REST_Errors::not_found( 'other' );
	}

	/**
	 * Deletes a private message from the box of the current user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ): WP_REST_Response|WP_Error {
		$message = Services::messages()->delete_private( $this->actor(), (int) self::int_param( $request, 'id' ) );
		if ( $message instanceof WP_Error ) {
			return $message;
		}

		return new WP_REST_Response(
			array(
				'deleted'  => true,
				'previous' => $this->prepare_item_for_response( $message, $request )->get_data(),
			)
		);
	}

	/**
	 * Prepares a message for a response.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed           $item    Message.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function prepare_item_for_response( $item, $request ): WP_REST_Response {
		// Not reachable from the plugin: every caller passes a Message; the signature of WP_REST_Controller takes any item.
		if ( ! $item instanceof Message ) {
			return new WP_REST_Response( array() );
		}

		$actor = $this->actor();

		return $this->respond_with(
			array(
				'id'       => $item->id,
				'type'     => Messages::WALL === $item->type ? 'wall' : 'private',
				'from'     => self::user_data( $item->from_user_id ),
				'to'       => self::user_data( $item->to_user_id ),
				'content'  => array( 'rendered' => $item->html() ),
				'date_gmt' => mysql_to_rfc3339( $item->created ),
				'can'      => array(
					'delete' => Messages::WALL === $item->type
						? Services::messages()->can_delete_wall_post( $actor, $item )
						: null !== $actor->user_id && in_array( $actor->user_id, array( $item->from_user_id, $item->to_user_id ), true ),
				),
			),
			$request
		);
	}

	/**
	 * Returns the owner of the wall of a request, if walls are on.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_User|WP_Error
	 */
	private function owner( WP_REST_Request $request ): WP_User|WP_Error {
		$owner = get_userdata( (int) self::int_param( $request, 'id' ) );
		if ( ! Options::get_bool( 'users', 'allow_user_walls' ) || false === $owner || ! Services::user_query()->is_shown( $owner, $this->actor()->user_id ) ) {
			return REST_Errors::not_found( 'user' );
		}

		return $owner;
	}

	/**
	 * Returns the public data of a user, or null for a deleted one.
	 *
	 * @since 1.0.0
	 *
	 * @param int|null $user_id User ID.
	 * @return array{id: int, name: string, link: string}|null
	 */
	private static function user_data( ?int $user_id ): ?array {
		$user = null === $user_id ? false : get_userdata( $user_id );

		return false === $user ? null : array(
			'id'   => $user->ID,
			'name' => $user->display_name,
			'link' => URLs::user( $user ),
		);
	}

	/**
	 * Builds the schema of the response.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Schemas::message();
	}
}
