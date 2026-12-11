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
use EasyQ\Limits\Limits;
use EasyQ\Mail\Notifications;
use EasyQ\Messages\Messages;
use EasyQ\Newsletter\Newsletter;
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
 * - `GET|POST /easyq/v1/users/me`: the profile of the current user; POST changes
 *   profile fields and the avatar (multipart upload in the field `avatar`)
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
						'remove_avatar' => array(
							'description' => __( 'Whether to remove the uploaded avatar.', 'easyq' ),
							'type'        => 'boolean',
							'default'     => false,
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
						'newsletter'    => array(
							'description' => __( 'Whether the user wants the newsletter; turning it on sends an email to confirm.', 'easyq' ),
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
		$allowed = false !== $user && User_Status::may_moderate( $actor, $user_id );
		// A user the actor may not see is not found, as at every other route of a user; who may
		// moderate the user sees them, also a new user without points who waits for approval.
		if ( false === $user || ( ! $allowed && ! Services::user_query()->is_shown( $user, $actor->user_id ) ) ) {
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

		return $this->check( null, $actor, null, null === $this->avatar_file( $request ) ? null : Limits::UPLOADS, 'own' );
	}

	/**
	 * Changes the profile fields and the avatar of the current user.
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

		// Several files under the name (`avatar[]`) are refused as a list in any other parameter is,
		// and as core's media endpoint refuses them (wp_handle_upload() fails the upload test).
		$sent = $request->get_file_params()['avatar'] ?? null;
		if ( is_array( $sent ) && is_array( $sent['name'] ?? null ) ) {
			$errors = new WP_Error();
			$errors->add( 'avatar', __( 'The image could not be uploaded.', 'easyq' ) );

			return REST_Errors::invalid( $errors );
		}

		$file = $this->avatar_file( $request );
		if ( null !== $file && ! Options::get_bool( 'users', 'avatar_allow_upload' ) ) {
			return REST_Errors::permission( 'avatar', 'own' );
		}
		if ( null !== $file && Avatars::needs_confirmation( $user_id ) ) {
			return REST_Errors::permission( 'confirm' );
		}

		// The profile fields as other plugins leave them, and their refusals, as a `filter` module
		// checks a profile in Question2Answer (`qa-include/plugins/qa-filter-basic.php`).
		$fields = array();
		$sent   = $request->get_param( 'fields' );
		$sent   = is_array( $sent ) ? $sent : array();
		foreach ( Services::user_fields()->all() as $field ) {
			if ( isset( $sent[ $field->name ] ) && is_string( $sent[ $field->name ] ) ) {
				$fields[ $field->name ] = $sent[ $field->name ];
			}
		}

		/**
		 * Filters the profile fields a user saves, before they are checked and saved.
		 *
		 * @since 1.0.2
		 *
		 * @param array<string, string> $fields  Values keyed by the name of the field; only the fields sent.
		 * @param WP_User               $user    User who saves their profile.
		 * @param WP_REST_Request       $request Request, from the REST API or the account page.
		 */
		$filtered = apply_filters( 'easyq_profile_fields', $fields, $user, $request );
		// Another plugin may hand back anything: only the fields sent, as text, are kept.
		foreach ( $fields as $name => $value ) {
			$fields[ $name ] = is_array( $filtered ) && is_string( $filtered[ $name ] ?? null ) ? $filtered[ $name ] : $value;
		}

		/**
		 * Filters the errors of the profile a user saves, before anything is saved, as core's
		 * `user_profile_update_errors`.
		 *
		 * @since 1.0.2
		 *
		 * @param WP_Error              $errors  Errors; empty unless a callback adds one. The code of an error is the name of its field.
		 * @param array<string, string> $fields  Values that will be saved, keyed by the name of the field.
		 * @param WP_User               $user    User who saves their profile.
		 * @param WP_REST_Request       $request Request, from the REST API or the account page.
		 */
		$errors = apply_filters( 'easyq_profile_errors', new WP_Error(), $fields, $user, $request );
		if ( $errors instanceof WP_Error && $errors->has_errors() ) {
			return REST_Errors::invalid( $errors );
		}

		// Refusals come before anything is saved, as core validates before `wp_update_user()`.
		$subscribe = $request->has_param( 'newsletter' ) && self::bool_param( $request, 'newsletter' ) && '' === Newsletter::state( $user_id );
		if ( $subscribe ) {
			$allowed = Services::newsletter()->can_subscribe( $user );
			if ( $allowed instanceof WP_Error ) {
				return $allowed;
			}
		}

		if ( null !== $file ) {
			// Every attempt counts, also one that is refused, as `qa_limits_increment()` comes before
			// the checks of the image in Question2Answer: decoding an image costs the server either way.
			$counted = Services::limits()->within(
				Limits::UPLOADS,
				$actor,
				static function () use ( $actor ): bool {
					Services::limits()->increment( Limits::UPLOADS, $actor );
					return true;
				}
			);
			if ( $counted instanceof WP_Error && Limits::refused( $counted ) ) {
				return $counted;
			}
			$uploaded = Avatars::upload( $user_id, $file );
			if ( $uploaded instanceof WP_Error ) {
				$errors = new WP_Error();
				$errors->add( 'avatar', $uploaded->get_error_message() );

				return REST_Errors::invalid( $errors );
			}
		} elseif ( self::bool_param( $request, 'remove_avatar' ) ) {
			Avatars::remove( $user_id );
		}

		foreach ( Services::user_fields()->all() as $field ) {
			if ( isset( $fields[ $field->name ] ) ) {
				Services::user_fields()->set_value( $user_id, $field, $fields[ $field->name ] );
			}
		}

		if ( $request->has_param( 'newsletter' ) && ! self::bool_param( $request, 'newsletter' ) ) {
			Newsletter::unsubscribe( $user_id );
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

		// The confirmation email goes last: only a failed `wp_mail()` can still go wrong here, and then the rest is saved.
		if ( $subscribe ) {
			$subscribed = Services::newsletter()->subscribe( $user );
			if ( $subscribed instanceof WP_Error ) {
				return $subscribed;
			}
		}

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
			'newsletter'    => Newsletter::state( $user->ID ),
		) : array() );
	}

	/**
	 * Returns the uploaded avatar of a request.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array|null The file entry, or null if no file was sent.
	 * @phpstan-return array{name: string, type: string, tmp_name: string, size: int<0, max>, error: int<0, 8>}|null
	 */
	private function avatar_file( WP_REST_Request $request ): ?array {
		return Avatars::file_entry( $request->get_file_params()['avatar'] ?? null );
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
