<?php
/**
 * REST endpoint for feedback.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Feedback\Feedback;
use EasyQ\Limits\Limits;
use EasyQ\Services;
use EasyQ\Util\Text;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Sends feedback to the site owner.
 *
 * Routes:
 *
 * - `POST /easyq/v1/feedback` with `message`, `name`, `email` and `previous`
 *
 * @since 1.0.0
 */
final class Feedback_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'feedback';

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
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					// Visitors may send feedback, unless the form is off, they are blocked or reached the limit.
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => array(
						'message'  => array(
							'description'       => __( 'The feedback.', 'easyq' ),
							'type'              => 'string',
							'validate_callback' => array( Post_Input::class, 'validate_text' ),
							'required'          => true,
						),
						'name'     => array(
							'description'       => __( 'Name of the sender.', 'easyq' ),
							'type'              => 'string',
							'validate_callback' => array( Post_Input::class, 'validate_text' ),
							'default'           => '',
						),
						'email'    => array(
							'description'       => __( 'Email address to reply to.', 'easyq' ),
							'type'              => 'string',
							'validate_callback' => array( Post_Input::class, 'validate_text' ),
							'default'           => '',
						),
						'previous' => array(
							'description'       => __( 'Address of the page the sender came from.', 'easyq' ),
							'type'              => 'string',
							'validate_callback' => array( Post_Input::class, 'validate_text' ),
							'default'           => '',
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks whether the actor may send feedback.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		$reason = Services::feedback()->error( $this->actor() );

		return null === $reason ? true : Feedback::refused( $reason );
	}

	/**
	 * Sends feedback to the site owner.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		// Plain text as typed, as a title (F-298): the email to the site owner is plain text.
		$message  = Text::plain_lines( (string) self::string_param( $request, 'message' ) );
		$name     = Text::plain_text( (string) self::string_param( $request, 'name' ) );
		$email    = trim( (string) self::string_param( $request, 'email' ) );
		$previous = esc_url_raw( (string) self::string_param( $request, 'previous' ) );

		$refused = Feedback::invalid( $message, $email ) ?? self::insert_errors(
			'feedback',
			array(
				'message'  => $message,
				'name'     => $name,
				'email'    => $email,
				'previous' => $previous,
			),
			$request
		);
		if ( null !== $refused ) {
			return $refused;
		}

		$actor = $this->actor();
		$sent  = Services::limits()->within( Limits::FEEDBACK, $actor, static fn () => Services::feedback()->send( $actor, $message, $name, $email, $previous ) );
		if ( $sent instanceof WP_Error ) {
			return $sent;
		}

		return $this->respond_with( array( 'sent' => true ), $request );
	}

	/**
	 * Builds the schema of the response.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Schemas::feedback();
	}
}
