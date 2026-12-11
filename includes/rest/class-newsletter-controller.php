<?php
/**
 * REST endpoints for the newsletter.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Capabilities;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Services;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Sending the newsletter, and confirming a subscription.
 *
 * Routes:
 *
 * - `GET /easyq/v1/newsletter`
 * - `PUT|PATCH /easyq/v1/newsletter` with `running`: starts or cancels the sending
 * - `POST /easyq/v1/newsletter/test`: sends the newsletter to the current user
 *
 * The sending is a setting of the site, changed as core changes its settings
 * (`/wp/v2/settings`). A test email changes nothing, so it has a route of its own, as core has
 * routes of their own for what is no field of an item (`/wp/v2/widget-types/{id}/encode`).
 * - `POST /easyq/v1/newsletter/confirm` with `user` and `key`
 *
 * @since 1.0.0
 */
final class Newsletter_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'newsletter';

	/**
	 * The confirmation needs no key of the browser: the key of the emailed link is the proof.
	 *
	 * @since 1.0.0
	 *
	 * @param string $callback Name of the method that handles the request.
	 * @return bool
	 */
	public function needs_visitor_key( string $callback ): bool {
		return 'confirm' !== $callback;
	}

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->read_args(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'running' => array(
							'description' => __( 'True starts the sending in batches by WP-Cron, false cancels it.', 'easyq' ),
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
			'/' . $this->rest_base . '/test',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'send_test' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base . '/confirm',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'confirm' ),
					'permission_callback' => array( $this, 'confirm_permissions_check' ),
					'args'                => array(
						'user' => array(
							'description' => __( 'The user who subscribes.', 'easyq' ),
							'type'        => 'integer',
							'required'    => true,
						),
						'key'  => array(
							'description'       => __( 'Key from the confirmation email.', 'easyq' ),
							'type'              => 'string',
							'validate_callback' => array( Post_Input::class, 'validate_text' ),
							'required'          => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks that the user may send the newsletter.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function can_manage( $request ): bool|WP_Error {
		$task = match ( true ) {
			str_ends_with( $request->get_route(), '/test' ) => 'send_test_email',
			'GET' === $request->get_method()               => 'view_newsletter',
			default                                        => 'edit_newsletter',
		};

		return current_user_can( Capabilities::MANAGE ) ? true : REST_Errors::permission( is_user_logged_in() ? 'level' : 'login', $task );
	}

	/**
	 * Returns the progress of the sending.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_item( $request ): WP_REST_Response {
		return $this->respond_with( Newsletter::progress(), $request );
	}

	/**
	 * Starts or cancels the sending.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ): WP_REST_Response|WP_Error {
		if ( self::bool_param( $request, 'running' ) ) {
			$result = Services::newsletter()->start();
			if ( $result instanceof WP_Error ) {
				return $result;
			}
		} else {
			Newsletter::cancel();
		}

		return $this->respond_with( Newsletter::progress(), $request );
	}

	/**
	 * Sends the newsletter to the current user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function send_test( $request ): WP_REST_Response|WP_Error {
		$result = Newsletter::ready();
		if ( true === $result && ! Services::newsletter()->send_to( wp_get_current_user() ) ) {
			$result = new WP_Error( 'easyq_email_error', __( 'The test email could not be sent.', 'easyq' ), array( 'status' => 500 ) );
		}

		return $result instanceof WP_Error ? $result : $this->respond_with( Newsletter::progress(), $request );
	}

	/**
	 * Checks the key from the confirmation email, which stands in for a login.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function confirm_permissions_check( $request ): bool|WP_Error {
		return Newsletter::check_key( (int) self::int_param( $request, 'user' ), (string) self::string_param( $request, 'key' ) );
	}

	/**
	 * Confirms a subscription.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function confirm( $request ): WP_REST_Response|WP_Error {
		$confirmed = Services::newsletter()->confirm( (int) self::int_param( $request, 'user' ), (string) self::string_param( $request, 'key' ) );

		return $confirmed instanceof WP_Error ? $confirmed : $this->respond_with( array( 'subscribed' => true ), $request );
	}

	/**
	 * Builds the schema of the response.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Schemas::newsletter();
	}
}
