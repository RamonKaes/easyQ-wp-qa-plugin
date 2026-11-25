<?php
/**
 * REST API registration.
 *
 * @package easyQ
 * @since 0.1.0
 */

namespace EasyQ\REST;

use EasyQ\Services;
use EasyQ\Users\Visitor_Key;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the controllers of the `easyq/v1` namespace.
 *
 * @since 0.1.0
 */
final class REST_API {

	/**
	 * Hooks the registration into WordPress.
	 *
	 * @since 0.1.0
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'refuse_while_read_only' ), 10, 3 );
		add_filter( 'rest_dispatch_request', array( $this, 'refuse_visitor_without_key' ), 10, 4 );
		add_filter( 'rest_endpoints', array( $this, 'describe_path_parts' ) );
	}

	/**
	 * Describes the parts of the paths of the easyQ API as arguments, as core describes `id` on
	 * each of its routes, so the index of the API names them with their type.
	 *
	 * @since 0.1.0
	 *
	 * @param mixed $endpoints Routes and their handlers.
	 * @return mixed
	 */
	public function describe_path_parts( mixed $endpoints ): mixed {
		if ( ! is_array( $endpoints ) ) {
			return $endpoints;
		}

		$descriptions = array(
			'id'       => __( 'Unique identifier of the item.', 'easyq' ),
			'question' => __( 'ID of the question.', 'easyq' ),
			'parent'   => __( 'ID of the question or answer the comments belong to.', 'easyq' ),
			'message'  => __( 'ID of the wall post.', 'easyq' ),
			'ip'       => __( 'IP address.', 'easyq' ),
			'tool'     => __( 'Name of the tool.', 'easyq' ),
			'action'   => __( 'Name of the action.', 'easyq' ),
			'name'     => __( 'Name of the email template.', 'easyq' ),
		);

		foreach ( $endpoints as $route => $handlers ) {
			if ( ! is_string( $route ) || ! str_starts_with( $route, '/' . Controller::NAMESPACE . '/' ) || ! is_array( $handlers ) ) {
				continue;
			}
			preg_match_all( '/\(\?P<(\w+)>((?:[^()]|\([^()]*\))*)\)/', $route, $parts, PREG_SET_ORDER );
			foreach ( $handlers as $key => $handler ) {
				if ( ! is_int( $key ) || ! is_array( $handler ) ) {
					continue;
				}
				$args = is_array( $handler['args'] ?? null ) ? $handler['args'] : array();
				foreach ( $parts as [ , $part, $pattern ] ) {
					if ( isset( $args[ $part ] ) || ! isset( $descriptions[ $part ] ) ) {
						continue;
					}
					$args[ $part ] = array(
						'description' => $descriptions[ $part ],
						'type'        => '\\d+' === $pattern ? 'integer' : 'string',
					);
					if ( 1 === preg_match( '/^[a-z_-]+(\|[a-z_-]+)+$/', $pattern ) ) {
						$args[ $part ]['enum'] = explode( '|', $pattern );
					}
				}
				$handler['args']  = $args;
				$handlers[ $key ] = $handler;
			}
			$endpoints[ $route ] = $handlers;
		}

		return $endpoints;
	}

	/**
	 * Refuses every request of the easyQ API that changes something while the Q&A area is
	 * read-only, before the permission callback of the route runs.
	 *
	 * The forms of the Q&A pages send their requests through the same server, so they are
	 * refused here too. The request is recognized by its handler, an easyQ controller, as
	 * `Blocked_Names::check_rest()` does.
	 *
	 * @since 0.1.0
	 *
	 * @param mixed           $response Response so far, or an error.
	 * @param mixed           $handler  Handler of the route.
	 * @param WP_REST_Request $request  Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return mixed
	 */
	public function refuse_while_read_only( mixed $response, mixed $handler, WP_REST_Request $request ): mixed {
		if ( is_wp_error( $response ) || in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
			return $response;
		}

		// By the handler, not the route: the REST server matches routes regardless of case
		// (`WP_REST_Server::match_request_to_handler()`), so `/EASYQ/v1/` reaches the same
		// handler as `/easyq/v1/`.
		$callback = is_array( $handler ) ? ( $handler['callback'] ?? null ) : null;
		if ( ! is_array( $callback ) || ! ( $callback[0] ?? null ) instanceof Controller ) {
			return $response;
		}

		$user_id = get_current_user_id();

		return Services::permissions()->is_read_only_for( 0 === $user_id ? null : $user_id ) ? REST_Errors::permission( 'read_only' ) : $response;
	}

	/**
	 * Refuses a change of a visitor without the nonce bound to their browser, after the
	 * permission callback of the route let them through and before the route runs.
	 *
	 * Core takes a request without a valid `X-WP-Nonce` as one of a visitor
	 * (`rest_cookie_check_errors()`), and the `wp_rest` nonce of a visitor is the same for all
	 * of them. A visitor who may post would then post for any page of another site that sends
	 * a form to the API. So a change without login that the permissions allow needs the nonce
	 * of `Visitor_Key`, as the header `X-EasyQ-Nonce` or the parameter `_easyq_nonce`, as
	 * Question2Answer asks visitors for a code bound to the cookie `qa_key`. A visitor the
	 * permissions refuse keeps that answer, such as 401 for a route of users. Answers as core
	 * answers a nonce that fails its cookie check: `rest_cookie_invalid_nonce`, 403.
	 *
	 * @since 0.1.0
	 *
	 * @param mixed           $result  Result of another filter, or null to run the route.
	 * @param WP_REST_Request $request Request.
	 * @param mixed           $route   Route matched.
	 * @param mixed           $handler Handler of the route.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return mixed
	 */
	public function refuse_visitor_without_key( mixed $result, WP_REST_Request $request, mixed $route, mixed $handler ): mixed {
		if ( null !== $result || is_user_logged_in() || in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
			return $result;
		}

		// By the handler, as refuse_while_read_only() does.
		$callback = is_array( $handler ) ? ( $handler['callback'] ?? null ) : null;
		if ( ! is_array( $callback ) || ! ( $callback[0] ?? null ) instanceof Controller || ! is_string( $callback[1] ?? null ) || ! $callback[0]->needs_visitor_key( $callback[1] ) ) {
			return $result;
		}

		$nonce = $request->get_header( 'X-EasyQ-Nonce' ) ?? $request->get_param( '_easyq_nonce' );
		if ( is_string( $nonce ) && Visitor_Key::verify( $nonce, Visitor_Key::REST_ACTION ) ) {
			return $result;
		}

		return new WP_Error( 'rest_cookie_invalid_nonce', __( 'Cookie check failed.', 'easyq' ), array( 'status' => 403 ) );
	}

	/**
	 * Registers all routes.
	 *
	 * @since 0.1.0
	 */
	public function register_routes(): void {
		$controllers = array(
			new Questions_Controller(),
			new Answers_Controller(),
			new Comments_Controller(),
			new Posts_Controller(),
			new IPs_Controller(),
			new User_Fields_Controller(),
			new Tools_Controller(),
			new Categories_Controller(),
			new Tags_Controller(),
			new Users_Controller(),
			new Unsubscribe_Controller(),
			new Favorites_Controller(),
			new Notices_Controller(),
			new Messages_Controller(),
			new Feedback_Controller(),
			new Newsletter_Controller(),
			new Email_Templates_Controller(),
		);

		foreach ( $controllers as $controller ) {
			$controller->register_routes();
		}
	}
}
