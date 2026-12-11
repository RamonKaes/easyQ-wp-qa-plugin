<?php
/**
 * REST endpoints for posts of any type: the moderation list, single posts, votes and flags.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Actor;
use EasyQ\Capabilities;
use EasyQ\Limits\Limits;
use EasyQ\Posts\Moderation_Query;
use EasyQ\Posts\Post;
use EasyQ\Services;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lists posts for moderators, returns single posts, and sets the vote and the flag of the
 * current user.
 *
 * Routes:
 *
 * - `GET /easyq/v1/posts` with `view` and filters
 * - `GET /easyq/v1/posts/{id}`
 * - `POST|PUT|PATCH /easyq/v1/posts/{id}/vote` with `vote` = 1, 0 or -1
 * - `POST|PUT|PATCH /easyq/v1/posts/{id}/flag` with `flag` = true or false
 * - `DELETE /easyq/v1/posts/{id}/flags`: removes the flags of all users
 *
 * The vote and the flag are settings of the current user on the post, changed as core changes
 * its settings (`/wp/v2/settings`, `WP_REST_Server::EDITABLE` in
 * `WP_REST_Settings_Controller::register_routes()`); removing all flags deletes a collection,
 * as `DELETE /wp/v2/users/{id}/application-passwords` does
 * (`WP_REST_Application_Passwords_Controller::delete_items()`). Each responds with the post.
 * Hiding, showing, approving, closing, selecting and deleting are changes of the post itself,
 * at the route of its type (`Post_Item_Controller`).
 *
 * @since 1.0.0
 */
final class Posts_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'posts';

	/**
	 * Base types that can be voted on or acted on. The closing note of a question is read with
	 * it and changes only when the question is closed or reopened.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const TARGETS = array( Post::QUESTION, Post::ANSWER, Post::COMMENT );

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/posts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'list_permissions_check' ),
					'args'                => array(
						'view'     => array(
							'description' => __( 'All posts, or those awaiting approval, flagged, hidden or closed.', 'easyq' ),
							'type'        => 'string',
							'enum'        => Moderation_Query::VIEWS,
							'default'     => 'all',
						),
						'type'     => array(
							'description' => __( 'Only questions, answers or comments.', 'easyq' ),
							'type'        => 'string',
							'enum'        => array_keys( Moderation_Query::TYPES ),
						),
						'category' => array(
							'description' => __( 'Only posts in this category and its subcategories.', 'easyq' ),
							'type'        => 'integer',
						),
						'author'   => array(
							'description' => __( 'Only posts by this user.', 'easyq' ),
							'type'        => 'integer',
						),
						'ip'       => array(
							'description' => __( 'Only posts created from this IP address.', 'easyq' ),
							'type'        => 'string',
						),
						'search'   => array(
							'description' => __( 'Only posts whose title or text contains this.', 'easyq' ),
							'type'        => 'string',
						),
						'month'    => array(
							'description' => __( 'Only posts created in this month, as YYYYMM.', 'easyq' ),
							'type'        => 'string',
							'pattern'     => '^\d{6}$',
						),
					) + $this->pagination_args( 20 ) + $this->read_args(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => $this->read_args(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<id>\d+)/vote',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'vote' ),
					'permission_callback' => array( $this, 'vote_permissions_check' ),
					'args'                => array(
						'vote' => array(
							'description' => __( 'The vote: 1 for up, -1 for down, 0 to remove the vote.', 'easyq' ),
							'type'        => 'integer',
							'enum'        => array( -1, 0, 1 ),
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<id>\d+)/flag',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'flag' ),
					'permission_callback' => array( $this, 'flag_permissions_check' ),
					'args'                => array(
						'flag' => array(
							'description' => __( 'Whether the current user flags the post.', 'easyq' ),
							'type'        => 'boolean',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<id>\d+)/flags',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_flags' ),
					'permission_callback' => array( $this, 'delete_flags_permissions_check' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks whether the current user may list posts: moderators, and users who may
	 * see IP addresses when the list is limited to one address. A list by address needs
	 * that right of everyone, as the page of an address in Question2Answer
	 * (`qa-include/pages/ip.php`): its number of posts says whether the address wrote here.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function list_permissions_check( $request ): bool|WP_Error {
		if ( $request->has_param( 'ip' ) ? current_user_can( 'easyq_view_ips' ) : current_user_can( Capabilities::MODERATE ) ) {
			return true;
		}

		return REST_Errors::permission( is_user_logged_in() ? 'level' : 'login', 'view_posts' );
	}

	/**
	 * Lists posts.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		$actor    = $this->actor();
		$per_page = self::int_param( $request, 'per_page' ) ?? 20;
		$result   = Services::moderation_query()->find(
			$actor,
			array(
				'view'        => self::string_param( $request, 'view' ),
				'type'        => self::string_param( $request, 'type' ),
				'category_id' => self::int_param( $request, 'category' ),
				'user_id'     => self::int_param( $request, 'author' ),
				'ip'          => self::string_param( $request, 'ip' ),
				'search'      => self::string_param( $request, 'search' ),
				'month'       => self::string_param( $request, 'month' ),
				'page'        => self::int_param( $request, 'page' ),
				'per_page'    => $per_page,
			)
		);

		return $this->paginated( $this->collection( $result['posts'], $request ), $result['total'], $per_page, $request );
	}

	/**
	 * Checks whether the request may read the post.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ): bool|WP_Error {
		return $this->read_permissions_check( $request, 'id', null );
	}

	/**
	 * Returns any post the viewer may see, whatever its type.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		$actor = $this->actor();
		$post  = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor );
		if ( $post instanceof WP_Error ) {
			return $post;
		}

		return $this->edit_context_error( $request, $actor, $post ) ?? $this->respond_with_post( $post, $actor, $request );
	}

	/**
	 * Checks whether the request may vote on the post.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function vote_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		$post  = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, self::TARGETS, 'vote' );
		if ( $post instanceof WP_Error ) {
			return $post;
		}

		$option = match ( $post->base_type() ) {
			Post::QUESTION => 'permit_vote_q',
			Post::ANSWER   => 'permit_vote_a',
			default        => 'permit_vote_c',
		};

		$allowed = $this->check( $option, $actor, $post, Limits::VOTES, 'vote' );
		if ( true === $allowed && ( self::int_param( $request, 'vote' ) ?? 0 ) < 0 ) {
			$allowed = $this->check( 'permit_vote_down', $actor, $post, null, 'vote' );
		}
		// A vote that cannot count (the own post, a hidden or queued post, voting turned off) is
		// refused here too, so `OPTIONS` offers the method only to whoever may use it, as core asks.
		if ( true === $allowed ) {
			$countable = Services::votes()->can_vote( $post, $actor->user_id );
			$allowed   = true === $countable ? true : REST_Errors::with_status( $countable, 403 );
		}

		return $allowed;
	}

	/**
	 * Sets the vote of the current user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function vote( $request ): WP_REST_Response|WP_Error {
		$actor = $this->actor();
		$post  = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		if ( null === $post ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		$vote   = self::int_param( $request, 'vote' ) ?? 0;
		$result = Services::limits()->within( Limits::VOTES, $actor, static fn () => Services::votes()->vote( $actor, $post, $vote ) );
		if ( $result instanceof WP_Error && Limits::refused( $result ) ) {
			return $result;
		}
		if ( $result instanceof WP_Error ) {
			// Not covered: the permission check refuses a vote that cannot count (F-423); only a change in between reaches this.
			return REST_Errors::with_status( $result, 403 );
		}

		return $this->respond( $post->id, $actor, $request );
	}

	/**
	 * Checks whether the request may flag the post or take back the own flag.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function flag_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		$post  = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, self::TARGETS, 'flag' );
		if ( $post instanceof WP_Error ) {
			return $post;
		}

		$flag  = self::bool_param( $request, 'flag' );
		$rules = Services::permissions()->post_rules( $post, $actor );
		if ( ! $rules[ $flag ? 'flag_button' : 'unflaggable' ] ) {
			return REST_Errors::permission( $this->refusal( $post, $actor, $rules, null === $actor->user_id ? 'login' : 'level' ), 'flag' );
		}

		return $flag ? $this->check( 'permit_flag', $actor, $post, Limits::FLAGS, 'flag' ) : true;
	}

	/**
	 * Flags the post or takes back the own flag.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function flag( $request ): WP_REST_Response|WP_Error {
		$actor    = $this->actor();
		$post     = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		$question = null === $post ? null : Services::post_service()->question_of( $post );
		if ( null === $post || null === $question ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		if ( self::bool_param( $request, 'flag' ) ) {
			$result = Services::limits()->within( Limits::FLAGS, $actor, static fn () => Services::votes()->flag( $actor, $post, $question ) );
			if ( $result instanceof WP_Error && Limits::refused( $result ) ) {
				return $result;
			}
			if ( $result instanceof WP_Error ) {
				return REST_Errors::with_status( $result, 403 );
			}
		} else {
			Services::votes()->unflag( $actor, $post );
		}

		return $this->respond( $post->id, $actor, $request );
	}

	/**
	 * Checks whether the request may remove the flags of all users.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function delete_flags_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		$post  = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, self::TARGETS, 'delete_flags' );
		if ( $post instanceof WP_Error ) {
			return $post;
		}

		$rules = Services::permissions()->post_rules( $post, $actor );

		return $rules['flags_clearable'] ? true : REST_Errors::permission( $this->refusal( $post, $actor, $rules, null === $actor->user_id ? 'login' : 'level' ), 'delete_flags' );
	}

	/**
	 * Removes the flags of all users and responds with the post.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_flags( $request ): WP_REST_Response|WP_Error {
		$actor = $this->actor();
		$post  = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		if ( null === $post ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		Services::votes()->clear_flags( $actor, $post );

		return $this->respond( $post->id, $actor, $request );
	}

	/**
	 * Responds with a post as the actor sees it now.
	 *
	 * @since 1.0.0
	 *
	 * @param int             $id      Post ID.
	 * @param Actor           $actor   The actor.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( int $id, Actor $actor, WP_REST_Request $request ): WP_REST_Response|WP_Error {
		Services::posts()->forget( $id );
		$post = Services::posts()->find( $id );

		return null === $post ? REST_Errors::not_found() : $this->respond_with_post( $post, $actor, $request );
	}

	/**
	 * Builds the schema of a post of any type.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Post_Schema::get( 'post' );
	}
}
