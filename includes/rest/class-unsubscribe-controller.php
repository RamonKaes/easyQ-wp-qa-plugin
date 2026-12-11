<?php
/**
 * REST endpoint to stop the emails about a post.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Mail\Unsubscribe;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Services;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Stops the emails about a post with the signed token from such an email, without logging in.
 * Mail programs post to this route for a one-click unsubscribe (RFC 8058).
 *
 * Routes:
 *
 * - `POST /easyq/v1/unsubscribe` with `post` and `token`, or `user` and `token` for the newsletter;
 *   with `notify=confirm` the author of the post without an account confirms the address
 *
 * @since 1.0.0
 */
final class Unsubscribe_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'unsubscribe';

	/**
	 * Needs no key of the browser: the token of the emailed link is the proof, and mail
	 * programs post here without the cookies of the site (RFC 8058).
	 *
	 * @since 1.0.0
	 *
	 * @param string $callback Name of the method that handles the request.
	 * @return bool
	 */
	public function needs_visitor_key( string $callback ): bool {
		return false;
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
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => array(
						'post'   => array(
							'description' => __( 'Post to stop the emails about.', 'easyq' ),
							'type'        => 'integer',
						),
						'user'   => array(
							'description' => __( 'User who stops the newsletter, instead of a post.', 'easyq' ),
							'type'        => 'integer',
						),
						'token'  => array(
							'description'       => __( 'Token from the email.', 'easyq' ),
							'type'              => 'string',
							'validate_callback' => array( Post_Input::class, 'validate_text' ),
							'required'          => true,
						),
						'notify' => array(
							'description' => __( 'confirm: the author of the post without an account confirms the address for the emails, instead of stopping them.', 'easyq' ),
							'type'        => 'string',
							'enum'        => array( 'confirm' ),
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks the signed token from the email, which stands in for a login.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		$token = (string) self::string_param( $request, 'token' );
		$user  = self::int_param( $request, 'user' );
		$post  = (int) self::int_param( $request, 'post' );
		$valid = match ( true ) {
			null !== $user                                           => Newsletter::verify( $user, $token ),
			// The link of the confirmation holds for the address it was sent to.
			'confirm' === self::string_param( $request, 'notify' ) => Unsubscribe::verify_confirm( Services::posts()->find( $post ), $token ),
			default                                                  => Unsubscribe::verify( $post, $token ),
		};

		return $valid ? true : new WP_Error( 'easyq_invalid_token', __( 'This link is not valid.', 'easyq' ), array( 'status' => 403 ) );
	}

	/**
	 * Stops the emails about a post, or the newsletter of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		$user = self::int_param( $request, 'user' );
		if ( null !== $user ) {
			Newsletter::unsubscribe( $user );

			return $this->respond_with(
				array(
					'user'       => $user,
					'newsletter' => false,
				),
				$request
			);
		}

		$id   = (int) self::int_param( $request, 'post' );
		$post = Services::posts()->find( $id );
		if ( null === $post ) {
			return new WP_Error( 'easyq_invalid_token', __( 'This link is not valid.', 'easyq' ), array( 'status' => 403 ) );
		}

		// The link of the confirmation email: the author without an account asks for the emails.
		if ( 'confirm' === self::string_param( $request, 'notify' ) ) {
			Unsubscribe::confirm( $post );

			return $this->respond_with(
				array(
					'post'   => $id,
					'emails' => null !== $post->notify,
				),
				$request
			);
		}

		Unsubscribe::stop( $post );

		return $this->respond_with(
			array(
				'post'   => $id,
				'emails' => false,
			),
			$request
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
		return Schemas::unsubscribe();
	}
}
