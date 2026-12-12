<?php
/**
 * REST endpoints for Q&A user profiles.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Events\Events;
use EasyQ\Frontend\URLs;
use EasyQ\Mail\Notifications;
use EasyQ\Messages\Messages;
use EasyQ\Points\Points;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Avatars;
use EasyQ\Users\Levels;
use EasyQ\Users\User_Fields;
use EasyQ\Users\User_Query;
use EasyQ\Users\User_Status;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Lists users and returns and changes Q&A profiles.
 *
 * Routes:
 *
 * - `GET /easyq/v1/users`: users by points, newest users or users with special levels
 * - `GET /easyq/v1/users/{id}`
 * - `PUT|PATCH /easyq/v1/users/{id}`: approves, blocks or unblocks the user (`awaiting_approval`, `blocked`)
 * - `POST /easyq/v1/users/{id}/hide-all`: hides the visible and queued posts of the user, a
 *   route of its own for the same reason as `POST /ips/{ip}/hide-all` (see IPs_Controller)
 * - `GET|POST /easyq/v1/users/me`: the profile of the current user; POST changes
 *   profile fields and the choices of emails and messages
 *
 * Profiles contain only public information: name, avatar, points, level,
 * activity counts and the profile fields the viewer may see; and, for those who may approve,
 * block and unblock the user, whether the user waits for approval or is blocked.
 *
 * @since 1.0.0
 */
final class Users_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'users';

	/**
	 * Whether the items can be read one by one, so that responses link to them.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	protected bool $item_route = true;

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/users',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array(
						'search' => array(
							'description' => __( 'Only users whose name contains this text, as core searches users for those who may not list them.', 'easyq' ),
							'type'        => 'string',
						),
						'sort'   => array(
							'description' => __( 'Users by points, the newest users, users with special levels, or the favorites of the current user.', 'easyq' ),
							'type'        => 'string',
							'enum'        => array_merge( array_keys( User_Query::SORTS ), array( 'favorites' ) ),
							'default'     => 'points',
						),
					// Lists show users as they are embedded, as core embeds authors: without profile fields and counts.
					) + $this->pagination_args( Options::get_int( 'lists', 'page_size_users' ) ) + $this->read_args( 'embed' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/users/me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_current_item' ),
					'permission_callback' => array( $this, 'current_item_permissions_check' ),
					'args'                => $this->read_args(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_current_item' ),
					'permission_callback' => array( $this, 'update_current_item_permissions_check' ),
					'args'                => array(
						'fields'        => array(
							'description'          => __( 'Values of the profile fields, keyed by field name.', 'easyq' ),
							'type'                 => 'object',
							// Longer values are refused, as Question2Answer reports the length, not cut without a word.
							'additionalProperties' => array(
								'type'      => 'string',
								'maxLength' => User_Fields::MAX_VALUE_LENGTH,
							),
							// A value that is no UTF-8 is refused, not stored as empty (which deleted the value).
							'validate_callback'    => array( Post_Input::class, 'validate_text' ),
						),
						'notifications' => array(
							'description' => __( 'Whether the user gets emails about their posts.', 'easyq' ),
							'type'        => 'boolean',
						),
						'messages'      => array(
							'description' => __( 'Whether others may send the user private messages.', 'easyq' ),
							'type'        => 'boolean',
						),
						'wall'          => array(
							'description' => __( 'Whether others may post on the wall of the user.', 'easyq' ),
							'type'        => 'boolean',
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/users/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => $this->read_args(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => array(
						'awaiting_approval' => array(
							'description' => __( 'False approves the user, while new users are moderated.', 'easyq' ),
							'type'        => 'boolean',
						),
						'blocked'           => array(
							'description' => __( 'Whether the user is blocked: a block stops writing, not reading.', 'easyq' ),
							'type'        => 'boolean',
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/users/(?P<id>\d+)/hide-all',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'hide_all' ),
					'permission_callback' => array( $this, 'hide_all_permissions_check' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks whether the actor may hide all posts of the user: who may block the user, with the
	 * permission to hide posts, as the button "Hide all posts" on the profile page of
	 * Question2Answer (`dohideall` in `qa-include/pages/user-profile.php`).
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function hide_all_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		if ( null === $actor->user_id ) {
			return REST_Errors::permission( 'login', 'hide_user_posts' );
		}

		$user_id = (int) self::int_param( $request, 'id' );
		$user    = get_userdata( $user_id );
		// A user the actor may not see is not found, as at the route of the user.
		if ( false === $user || ( ! User_Status::may_moderate( $actor, $user_id ) && ! Services::user_query()->is_shown( $user, $actor->user_id ) ) ) {
			return REST_Errors::not_found( 'user' );
		}

		return User_Status::may_hide_posts( $actor, $user_id ) ? true : REST_Errors::permission( 'level', 'hide_user_posts' );
	}

	/**
	 * Hides the visible and queued posts of a user, each through `status: hidden` of its route
	 * and its checks, and responds with the profile and the number of posts hidden in `hidden`.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function hide_all( $request ): WP_REST_Response|WP_Error {
		$user_id = (int) self::int_param( $request, 'id' );
		$hidden  = Post_Actions::hide_all( User_Status::visible_post_ids( $user_id ) );

		$user = get_userdata( $user_id );
		if ( false === $user ) {
			// Not covered: the permission check found the user; this guards its deletion in between.
			return REST_Errors::not_found( 'user' );
		}

		return $this->respond_with( $this->format( $user, true ) + array( 'hidden' => $hidden ), $request, $user );
	}

	/**
	 * Checks whether the actor may approve, block or unblock the user, as a moderator may on
	 * the profile page of Question2Answer; core asks for its right to change the roles of a user
	 * in the same way, by field (`rest_cannot_edit_roles` in
	 * `WP_REST_Users_Controller::update_item_permissions_check()`).
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function update_item_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		if ( null === $actor->user_id ) {
			return REST_Errors::permission( 'login', 'edit_user' );
		}

		$user_id = (int) self::int_param( $request, 'id' );
		$user    = get_userdata( $user_id );
		if ( false === $user ) {
			return REST_Errors::not_found( 'user' );
		}

		// A user the actor may not see is not found, as at every other route of a user; who may
		// moderate the user sees them, also a new user without points who waits for approval.
		$allowed = User_Status::may_moderate( $actor, $user_id );
		if ( ! $allowed && ! Services::user_query()->is_shown( $user, $actor->user_id ) ) {
			return REST_Errors::not_found( 'user' );
		}
		if ( ! $allowed ) {
			return REST_Errors::permission( 'level', 'edit_user' );
		}

		$sent = self::sent_args( $request );
		if ( in_array( 'awaiting_approval', $sent, true ) ) {
			if ( self::bool_param( $request, 'awaiting_approval' ) ) {
				return REST_Errors::invalid( new WP_Error( 'awaiting_approval', __( 'An approved user cannot wait for approval again.', 'easyq' ) ) );
			}
			if ( ! Options::get_bool( 'spam', 'moderate_users' ) ) {
				return new WP_Error( 'easyq_not_moderated', __( 'Users need no approval on this site.', 'easyq' ), array( 'status' => 400 ) );
			}
			if ( ! User_Status::may_be_approved( $user_id ) ) {
				return new WP_Error( 'easyq_not_approvable', __( 'A blocked user cannot be approved.', 'easyq' ), array( 'status' => 403 ) );
			}
		}
		// Blocking and unblocking alike, as Question2Answer offers both only below Moderator.
		if ( in_array( 'blocked', $sent, true ) && self::bool_param( $request, 'blocked' ) !== User_Status::is_blocked( $user_id ) && ! User_Status::may_be_blocked( $user_id ) ) {
			return new WP_Error( 'easyq_not_blockable', __( 'Moderators and higher levels cannot be blocked or unblocked.', 'easyq' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Approves, blocks or unblocks a user, and responds with the profile in the edit context, as
	 * core responds to a change of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ): WP_REST_Response|WP_Error {
		$actor   = $this->actor();
		$user_id = (int) self::int_param( $request, 'id' );
		$sent    = self::sent_args( $request );

		if ( in_array( 'awaiting_approval', $sent, true ) ) {
			User_Status::approve( $actor, $user_id );
		}
		if ( in_array( 'blocked', $sent, true ) ) {
			if ( self::bool_param( $request, 'blocked' ) ) {
				User_Status::block( $actor, $user_id );
			} else {
				User_Status::unblock( $actor, $user_id );
			}
		}

		$user = get_userdata( $user_id );
		if ( false === $user ) {
			// Not covered: the permission check found the user; this guards its deletion in between.
			return REST_Errors::not_found( 'user' );
		}

		return $this->prepare_item_for_response( $user, $request );
	}

	/**
	 * Checks whether the request may see the requested user list.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ): bool|WP_Error {
		$sort   = (string) self::string_param( $request, 'sort' );
		$option = User_Query::SORTS[ $sort ] ?? null;

		// As core: the edit context of the list for those who may list users.
		if ( 'edit' === self::context( $request ) && ! current_user_can( 'list_users' ) ) {
			return new WP_Error( 'rest_forbidden_context', __( 'Sorry, you are not allowed to list users.', 'easyq' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return $this->check_view( $option ?? 'permit_view_q_page', $this->actor(), null, true, 'view_users' );
	}

	/**
	 * Lists users.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		$per_page = (int) self::int_param( $request, 'per_page' );
		$page     = max( 1, (int) self::int_param( $request, 'page' ) );
		$sort     = (string) self::string_param( $request, 'sort' );

		$search = trim( (string) self::string_param( $request, 'search' ) );
		if ( '' !== $search ) {
			$found = Services::user_query()->search( $search, $page, $per_page, get_current_user_id() > 0 ? get_current_user_id() : null );
		} elseif ( 'favorites' === $sort ) {
			// The users the viewer follows, as the favorites page lists them; nothing for visitors.
			$ids   = Services::favorites()->shown_users( get_current_user_id() );
			$found = array(
				'ids'   => array_slice( $ids, ( $page - 1 ) * $per_page, $per_page ),
				'total' => count( $ids ),
			);
		} else {
			$found = Services::user_query()->find( $sort, $page, $per_page, get_current_user_id() > 0 ? get_current_user_id() : null );
		}

		Services::user_query()->prime( $found['ids'] );

		$users = array_filter( array_map( 'get_userdata', $found['ids'] ) );

		return $this->paginated( $this->collection( $users, $request ), $found['total'], $per_page, $request );
	}

	/**
	 * Checks whether the request may see the Q&A area.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ): bool|WP_Error {
		return $this->check_view( 'permit_view_q_page', $this->actor(), null, true, 'read_user' );
	}

	/**
	 * Returns a profile.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		$user = get_userdata( (int) self::int_param( $request, 'id' ) );
		if ( false === $user || ! Services::user_query()->is_shown( $user, $this->actor()->user_id ) ) {
			return REST_Errors::not_found( 'user' );
		}

		// As core: the edit context, which holds the date of the registration, for the user and
		// those who may list or edit users.
		if ( 'edit' === self::context( $request ) && ! Services::user_query()->shows_registration( $user, $this->actor()->user_id ) ) {
			return new WP_Error( 'rest_forbidden_context', __( 'Sorry, you are not allowed to edit this user.', 'easyq' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return $this->prepare_item_for_response( $user, $request );
	}

	/**
	 * Checks whether the request comes from a logged-in user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function current_item_permissions_check( $request ): bool|WP_Error {
		return null === $this->actor()->user_id ? REST_Errors::permission( 'login', 'own' ) : true;
	}

	/**
	 * Returns the profile of the current user, with all profile fields.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_current_item( $request ): WP_REST_Response|WP_Error {
		// Not reachable: the route asks for a signed-in user, so the user exists; the check below keeps the type.
		$user = get_userdata( (int) $this->actor()->user_id );
		if ( false === $user ) {
			return REST_Errors::not_found( 'user' );
		}

		return $this->respond_with( $this->format( $user, ! self::embedded( $request ), all_fields: true ), $request );
	}

	/**
	 * Checks whether the current user may change their profile.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function update_current_item_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		if ( null === $actor->user_id ) {
			return REST_Errors::permission( 'login', 'own' );
		}

		return $this->check( null, $actor, null, null, 'own' );
	}

	/**
	 * Changes the profile fields and the choices of the current user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_current_item( $request ): WP_REST_Response|WP_Error {
		$actor   = $this->actor();
		$user_id = (int) $actor->user_id;
		$user    = get_userdata( $user_id );
		// Not reachable: the route asks for a signed-in user, so the user exists; the check keeps the type.
		if ( false === $user ) {
			return REST_Errors::not_found( 'user' );
		}

		// The profile fields as other plugins leave them, and their refusals (`User_Fields::filter_values()`).
		$sent    = $request->get_param( 'fields' );
		$by_id   = array();
		$by_name = array();
		foreach ( Services::user_fields()->all() as $field ) {
			$by_name[ $field->name ] = $field->id;
		}
		foreach ( is_array( $sent ) ? $sent : array() as $name => $value ) {
			if ( isset( $by_name[ $name ] ) ) {
				$by_id[ $by_name[ $name ] ] = $value;
			}
		}
		$input = Services::user_fields()->filter_values( $by_id, $user, $request );
		if ( $input['errors']->has_errors() ) {
			return REST_Errors::invalid( $input['errors'] );
		}
		$fields = array();
		foreach ( Services::user_fields()->all() as $field ) {
			if ( isset( $input['values'][ $field->id ] ) ) {
				$fields[ $field->name ] = $input['values'][ $field->id ];
			}
		}

		foreach ( Services::user_fields()->all() as $field ) {
			if ( isset( $fields[ $field->name ] ) ) {
				Services::user_fields()->set_value( $user_id, $field, $fields[ $field->name ] );
			}
		}

		Messages::set_preferences(
			$user_id,
			$request->has_param( 'messages' ) ? self::bool_param( $request, 'messages' ) : null,
			$request->has_param( 'wall' ) ? self::bool_param( $request, 'wall' ) : null
		);
		if ( $request->has_param( 'notifications' ) ) {
			Notifications::set_enabled( $user_id, self::bool_param( $request, 'notifications' ) );
		}

		Events::dispatch( 'u_save', array( 'user_id' => $user_id ), $actor );

		return $this->respond_with( $this->format( $user, ! self::embedded( $request ), all_fields: true ), $request );
	}

	/**
	 * Returns a profile.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user       User.
	 * @param bool    $details    Whether to include profile fields, rank and activity counts.
	 * @param bool    $all_fields Whether to include all profile fields, also those hidden from the viewer.
	 * @return array<string, mixed>
	 */
	public function format( WP_User $user, bool $details, bool $all_fields = false ): array {
		$level   = Services::user_levels()->level( $user->ID ) ?? Levels::BASIC;
		$profile = array(
			'id'     => $user->ID,
			'name'   => $user->display_name,
			'link'   => URLs::user( $user ),
			'avatar' => Avatars::url( $user->ID, 192 ),
			'level'  => Levels::labels()[ $level ] ?? '',
			'title'  => Services::user_titles()->title( $user->ID ),
			'points' => Services::points()->get( $user->ID ),
		);

		if ( ! $details ) {
			return $profile;
		}

		$viewer = $this->actor();
		// Whether the user waits for approval or is blocked, for those who may change it, as the
		// profile page of Question2Answer shows its buttons.
		if ( User_Status::may_moderate( $viewer, $user->ID ) ) {
			$profile += array(
				'awaiting_approval' => User_Status::awaits_approval( $user->ID ),
				'blocked'           => User_Status::is_blocked( $user->ID ),
				'can_hide_all'      => User_Status::may_hide_posts( $viewer, $user->ID ),
			);
		}

		$fields = array();
		foreach ( Services::user_fields()->all() as $field ) {
			$value = Services::user_fields()->value( $user->ID, $field );
			if ( $all_fields || ( '' !== $value && ( null === $field->permit || Services::permissions()->meets( $field->permit, $viewer ) ) ) ) {
				$fields[] = array(
					'name'  => $field->name,
					'label' => $field->display_label(),
					'value' => $value,
					'link'  => $field->is_link(),
				);
			}
		}

		$stats = Services::points()->stats( $user->ID );

		return $profile + array(
			'url'         => $user->user_url,
			'description' => $user->description,
			'registered'  => mysql_to_rfc3339( $user->user_registered ),
			'rank'        => Services::points()->rank( $user->ID ),
			'counts'      => array(
				'questions'          => $stats[ Points::QUESTIONS ],
				'answers'            => $stats[ Points::ANSWERS ],
				'comments'           => $stats[ Points::COMMENTS ],
				'answers_selected'   => $stats[ Points::ANSWERS_SELECTED ],
				'upvotes_received'   => $stats[ Points::UPVOTES_RECEIVED ],
				'downvotes_received' => $stats[ Points::DOWNVOTES_RECEIVED ],
			),
			'fields'      => $fields,
		) + ( $all_fields ? array(
			'notifications' => Notifications::enabled( $user->ID ),
			'messages'      => Messages::accepts_messages( $user->ID ),
			'wall'          => Messages::accepts_wall_posts( $user->ID ),
		) : array() );
	}

	/**
	 * Prepares a user for the response; the `embed` context leaves out profile fields and counts.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed           $item    User.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function prepare_item_for_response( $item, $request ): WP_REST_Response|WP_Error {
		// Not reachable from the plugin: every caller passes a WP_User; the signature of WP_REST_Controller takes any item.
		if ( ! $item instanceof WP_User ) {
			return new WP_Error( 'easyq_invalid_item', __( 'The item cannot be shown.', 'easyq' ), array( 'status' => 500 ) );
		}

		return $this->respond_with( $this->format( $item, ! self::embedded( $request ) ), $request, $item );
	}

	/**
	 * Builds the schema of a user.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Schemas::user();
	}
}
