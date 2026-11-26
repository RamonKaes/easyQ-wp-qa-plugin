<?php
/**
 * REST error responses.
 *
 * @package easyQ
 * @since 0.1.0
 */

namespace EasyQ\REST;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the error responses of the REST API.
 *
 * @since 0.1.0
 */
final class REST_Errors {

	/**
	 * Converts a permission error reason into an error response.
	 *
	 * Where core has the case, the code and the message are core's, by what the request does
	 * to which resource, as core's controllers refuse in their permission checks: a read
	 * `rest_cannot_read` or, for a list, `rest_cannot_view`; a new item `rest_cannot_create`;
	 * a change `rest_cannot_edit` (`rest_cannot_update` for categories, as for terms); a
	 * deletion `rest_cannot_delete` (`WP_REST_Comments_Controller`, `WP_REST_Terms_Controller`,
	 * `WP_REST_Users_Controller`). A visitor who may write once logged in gets a code of the kind
	 * of `rest_comment_login_required` (`WP_REST_Comments_Controller::create_item_permissions_check()`);
	 * `rest_not_logged_in` only where a user acts on their own items, as on `/wp/v2/users/me`.
	 * A task without an item, such as a tool, gets `rest_forbidden`, as core refuses a permission
	 * callback that returns false (`WP_REST_Server::respond_to_request()`). The reasons only
	 * easyQ has keep its prefix.
	 *
	 * @since 0.1.0
	 *
	 * @param string $reason Reason from Permissions::error().
	 * @param string $task   What the request does, a key of task(); empty for none.
	 * @return WP_Error
	 */
	public static function permission( string $reason, string $task = '' ): WP_Error {
		[ $status, $message ] = match ( $reason ) {
			'confirm'   => array( 403, __( 'Please confirm your email address first.', 'easyq' ) ),
			'approve'   => array( 403, __( 'Your account must be approved first.', 'easyq' ) ),
			'userblock' => array( 403, __( 'Your account is blocked.', 'easyq' ) ),
			'ipblock'   => array( 403, __( 'Your IP address is blocked.', 'easyq' ) ),
			'limit'     => array( 429, __( 'You have reached the limit for this hour. Please try again later.', 'easyq' ) ),
			'author'    => array( 403, __( 'Only the author can change the notification settings of a post.', 'easyq' ) ),
			'read_only' => array( 503, __( 'The Q&A area is read-only at the moment.', 'easyq' ) ),
			default     => array( 0, '' ),
		};
		if ( 0 !== $status ) {
			return new WP_Error( 'easyq_' . $reason, $message, array( 'status' => $status ) );
		}

		// As core: 401 for visitors, who may be allowed once logged in, 403 for users.
		$status = 'login' === $reason ? 401 : rest_authorization_required_code();
		[ $code, $message, $login_code, $login_message ] = self::task( $task );
		if ( 'login' === $reason && null !== $login_code ) {
			[ $code, $message ] = array( $login_code, (string) $login_message );
		}

		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Returns the code and the message of a refused task, and the code and the message for a
	 * visitor if logging in may help.
	 *
	 * @since 0.1.0
	 *
	 * @param string $task Task, such as `edit_post`.
	 * @return array{0: string, 1: string, 2: string|null, 3: string|null}
	 */
	private static function task( string $task ): array {
		return match ( $task ) {
			'read_post'             => array( 'rest_cannot_read', __( 'Sorry, you are not allowed to read this post.', 'easyq' ), null, null ),
			'view_posts'            => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view these posts.', 'easyq' ), null, null ),
			'create_question'       => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to ask questions.', 'easyq' ), 'rest_question_login_required', __( 'Sorry, you must be logged in to ask a question.', 'easyq' ) ),
			'create_answer'         => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to answer this question.', 'easyq' ), 'rest_answer_login_required', __( 'Sorry, you must be logged in to answer.', 'easyq' ) ),
			'create_comment'        => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to comment on this post.', 'easyq' ), 'rest_comment_login_required', __( 'Sorry, you must be logged in to comment.', 'easyq' ) ),
			'edit_post'             => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit this post.', 'easyq' ), null, null ),
			'delete_post'           => array( 'rest_cannot_delete', __( 'Sorry, you are not allowed to delete this post.', 'easyq' ), null, null ),
			'vote'                  => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to vote on this post.', 'easyq' ), 'rest_vote_login_required', __( 'Sorry, you must be logged in to vote.', 'easyq' ) ),
			'flag'                  => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to flag this post.', 'easyq' ), 'rest_flag_login_required', __( 'Sorry, you must be logged in to flag a post.', 'easyq' ) ),
			'delete_flags'          => array( 'rest_cannot_delete', __( 'Sorry, you are not allowed to remove the flags of this post.', 'easyq' ), null, null ),
			'view_users'            => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to list users.', 'easyq' ), null, null ),
			'read_user'             => array( 'rest_cannot_read', __( 'Sorry, you are not allowed to view this user.', 'easyq' ), null, null ),
			'edit_user'             => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit this user.', 'easyq' ), null, null ),
			'own'                   => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit this user.', 'easyq' ), 'rest_not_logged_in', __( 'You are not currently logged in.', 'easyq' ) ),
			'view_wall'             => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view this wall.', 'easyq' ), null, null ),
			'create_wall_post'      => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to post on this wall.', 'easyq' ), 'rest_wall_login_required', __( 'Sorry, you must be logged in to post on a wall.', 'easyq' ) ),
			'delete_wall_post'      => array( 'rest_cannot_delete', __( 'Sorry, you are not allowed to delete this wall post.', 'easyq' ), null, null ),
			'create_feedback'       => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to send feedback.', 'easyq' ), null, null ),
			'create_message'        => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to send private messages.', 'easyq' ), 'rest_message_login_required', __( 'Sorry, you must be logged in to send a private message.', 'easyq' ) ),
			'view_categories'       => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view categories.', 'easyq' ), null, null ),
			'create_category'       => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to create categories.', 'easyq' ), null, null ),
			'edit_category'         => array( 'rest_cannot_update', __( 'Sorry, you are not allowed to edit this category.', 'easyq' ), null, null ),
			'delete_category'       => array( 'rest_cannot_delete', __( 'Sorry, you are not allowed to delete this category.', 'easyq' ), null, null ),
			'view_tags'             => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view tags.', 'easyq' ), null, null ),
			'view_ips'              => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view IP addresses.', 'easyq' ), null, null ),
			'edit_ip'               => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to block IP addresses.', 'easyq' ), null, null ),
			'hide_ip_posts'         => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to hide the posts of this address.', 'easyq' ), null, null ),
			'view_user_fields'      => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view profile fields.', 'easyq' ), null, null ),
			'create_user_field'     => array( 'rest_cannot_create', __( 'Sorry, you are not allowed to create profile fields.', 'easyq' ), null, null ),
			'edit_user_field'       => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit this profile field.', 'easyq' ), null, null ),
			'delete_user_field'     => array( 'rest_cannot_delete', __( 'Sorry, you are not allowed to delete this profile field.', 'easyq' ), null, null ),
			'view_email_templates'  => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view email templates.', 'easyq' ), null, null ),
			'edit_email_template'   => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit this email template.', 'easyq' ), null, null ),
			'delete_email_template' => array( 'rest_cannot_delete', __( 'Sorry, you are not allowed to reset this email template.', 'easyq' ), null, null ),
			'send_test_email'       => array( 'rest_forbidden', __( 'Sorry, you are not allowed to send test emails.', 'easyq' ), null, null ),
			'view_newsletter'       => array( 'rest_cannot_view', __( 'Sorry, you are not allowed to view the newsletter.', 'easyq' ), null, null ),
			'edit_newsletter'       => array( 'rest_cannot_edit', __( 'Sorry, you are not allowed to send the newsletter.', 'easyq' ), null, null ),
			'run_tool'              => array( 'rest_forbidden', __( 'Sorry, you are not allowed to run the tools of the Q&A area.', 'easyq' ), null, null ),
			// As core refuses a permission callback that returns false.
			default                 => array( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'easyq' ), null, null ),
		};
	}

	/**
	 * Returns the task of a request to a route that manages a resource, by its method, for
	 * routes whose permission callback serves every method.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_REST_Request $request  Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @param string           $item     Kind of item of the tasks, such as `user_field`.
	 * @param string           $plural   Kind of item of the list, such as `user_fields`.
	 * @return string
	 */
	public static function task_of( \WP_REST_Request $request, string $item, string $plural ): string {
		// A POST to the route of one item changes it, as core's EDITABLE takes POST, PUT and PATCH.
		$one = array() !== array_intersect( array( 'id', 'name' ), array_keys( $request->get_url_params() ) );

		return match ( $request->get_method() ) {
			'GET', 'HEAD' => 'view_' . $plural,
			'POST'        => $one ? 'edit_' . $item : 'create_' . $item,
			'DELETE'      => 'delete_' . $item,
			default       => 'edit_' . $item,
		};
	}

	/**
	 * Returns the error for a missing or invisible resource, with the code and message core
	 * gives for its kind (`WP_REST_Posts_Controller::get_post()`, `WP_REST_Users_Controller::get_user()`,
	 * `WP_REST_Terms_Controller::get_term()`). Kinds core does not have keep the code of easyQ.
	 *
	 * @since 0.1.0
	 *
	 * @param string $kind `post` (questions, answers, comments), `user`, `category`, or `other`.
	 * @return WP_Error
	 */
	public static function not_found( string $kind = 'post' ): WP_Error {
		[ $code, $message ] = match ( $kind ) {
			'post'     => array( 'rest_post_invalid_id', __( 'Invalid post ID.', 'easyq' ) ),
			'user'     => array( 'rest_user_invalid_id', __( 'Invalid user ID.', 'easyq' ) ),
			'category' => array( 'rest_term_invalid', __( 'Term does not exist.', 'easyq' ) ),
			default    => array( 'easyq_not_found', __( 'The requested item does not exist.', 'easyq' ) ),
		};

		return new WP_Error( $code, $message, array( 'status' => 404 ) );
	}

	/**
	 * Returns validation errors as core returns invalid parameters (`rest_invalid_param` in
	 * `WP_REST_Request::has_valid_params()`): the names in the message, the message of each
	 * parameter in `params` and its error in `details`.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_Error $errors Errors keyed by field.
	 * @return WP_Error
	 */
	public static function invalid( WP_Error $errors ): WP_Error {
		$params  = array();
		$details = array();
		foreach ( $errors->get_error_codes() as $field ) {
			$params[ (string) $field ]  = $errors->get_error_message( $field );
			$details[ (string) $field ] = array(
				'code'    => 'easyq_invalid',
				'message' => $params[ (string) $field ],
				'data'    => null,
			);
		}

		return new WP_Error(
			'rest_invalid_param',
			/* translators: %s: List of invalid parameters. */
			sprintf( __( 'Invalid parameter(s): %s', 'easyq' ), implode( ', ', array_keys( $params ) ) ),
			array(
				'status'  => 400,
				'params'  => $params,
				'details' => $details,
			)
		);
	}

	/**
	 * Adds an HTTP status to an error from a service.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_Error $error  Error.
	 * @param int      $status HTTP status.
	 * @return WP_Error
	 */
	public static function with_status( WP_Error $error, int $status ): WP_Error {
		$error->add_data( array( 'status' => $status ) );

		return $error;
	}
}
