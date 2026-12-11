<?php
/**
 * REST endpoints for IP addresses.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Actor;
use EasyQ\Limits\IP_Blocks;
use EasyQ\Services;
use EasyQ\Users\Levels;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Shows, blocks and unblocks IP addresses, and hides all posts of an address.
 *
 * Routes:
 *
 * - `GET /easyq/v1/ips/{ip}`
 * - `PUT|PATCH /easyq/v1/ips/{ip}` with `blocked`: blocks or unblocks the address
 * - `POST /easyq/v1/ips/{ip}/hide-all`
 *
 * Hiding all posts of an address changes no field of the address but many posts at once. Core
 * changes many items in one request only through its batch route, which takes at most 25
 * requests the client lists itself (`WP_REST_Server::serve_batch_request_v1()`); the posts of
 * an address are found by the server, so the route stays a route of its own, as core has routes
 * of their own for what is no field of an item (`/wp/v2/widget-types/{id}/encode`).
 *
 * The moderation list of posts is in Posts_Controller; single posts change at the routes of their type.
 *
 * @since 1.0.0
 */
final class IPs_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'ips';

	/**
	 * Whether the items can be read one by one, so that responses link to them.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	protected bool $item_route = true;

	/**
	 * Field of a response that names the item in its route.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected string $item_key = 'ip';

	/**
	 * Addresses are read one by one; there is no list of them.
	 *
	 * @since 1.0.2
	 *
	 * @var bool
	 */
	protected bool $collection_route = false;

	/**
	 * Pattern of an IP address in a route.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const IP_PATTERN = '(?P<ip>[0-9A-Fa-f:\.]+)';

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/ips/' . self::IP_PATTERN,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'ip_permissions_check' ),
					'args'                => $this->read_args(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'block_permissions_check' ),
					'args'                => array(
						'blocked' => array(
							'description' => __( 'Whether the address is blocked: true adds it to the block list, false removes every rule that matches it.', 'easyq' ),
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
			'/ips/' . self::IP_PATTERN . '/hide-all',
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
	 * Checks whether the current user may see IP addresses.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function ip_permissions_check( $request ): bool|WP_Error {
		if ( current_user_can( 'easyq_view_ips' ) ) {
			return true;
		}

		return REST_Errors::permission( is_user_logged_in() ? 'level' : 'login', self::task( $request ) );
	}

	/**
	 * Checks whether the current user may block and unblock IP addresses: moderators
	 * in any category, as in Question2Answer.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function block_permissions_check( $request ): bool|WP_Error {
		$allowed = $this->ip_permissions_check( $request );
		if ( true === $allowed && ! self::can_block( $this->actor() ) ) {
			return REST_Errors::permission( 'level', self::task( $request ) );
		}

		return $allowed;
	}

	/**
	 * Checks whether the current user may hide all posts from an IP address.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function hide_all_permissions_check( $request ): bool|WP_Error {
		$allowed = $this->block_permissions_check( $request );
		if ( true === $allowed && ! self::can_hide_all( $this->actor() ) ) {
			return REST_Errors::permission( 'level', self::task( $request ) );
		}

		return $allowed;
	}

	/**
	 * Describes an IP address: whether it is blocked and by which rules.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		$ip = self::ip( $request );

		return null === $ip ? REST_Errors::not_found( 'other' ) : $this->respond_with( $this->describe( $ip ), $request );
	}

	/**
	 * Blocks an IP address, or unblocks it by removing every rule that matches it.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ): WP_REST_Response|WP_Error {
		$ip = self::ip( $request );
		if ( null === $ip ) {
			return REST_Errors::not_found( 'other' );
		}

		if ( self::bool_param( $request, 'blocked' ) ) {
			( new IP_Blocks() )->block( $this->actor(), $ip );

			return $this->respond_with( $this->describe( $ip ), $request );
		}

		$removed = ( new IP_Blocks() )->unblock( $this->actor(), $ip );

		return $this->respond_with( $this->describe( $ip ) + array( 'removed' => $removed ), $request );
	}

	/**
	 * Hides the visible and queued posts from an IP address that the current user may hide.
	 *
	 * Each post is hidden through the REST API (`status` of its route), with its checks; posts
	 * awaiting approval are hidden too, as Question2Answer hides them (`qa_db_get_ip_visible_postids()`
	 * in `qa-include/db/admin.php`, called by `qa-include/pages/ip.php`).
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Also hides the posts awaiting approval.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function hide_all( $request ): WP_REST_Response|WP_Error {
		$ip = self::ip( $request );
		if ( null === $ip ) {
			return REST_Errors::not_found( 'other' );
		}

		$hidden = 0;
		foreach ( ( new IP_Blocks() )->visible_post_ids( $ip ) as $post_id ) {
			$post = Services::posts()->find( $post_id );
			// Hiding a question earlier in the loop does not hide its answers, so each post is checked when it comes.
			if ( null === $post || $post->is_hidden() ) {
				// Not covered: the list holds no hidden posts; this guards a post hidden or deleted while the loop runs.
				continue;
			}

			$response = Post_Actions::run( $post_id, 'hide' );
			if ( null !== $response && ! $response->is_error() ) {
				++$hidden;
			}
		}

		return $this->respond_with( $this->describe( $ip ) + array( 'hidden' => $hidden ), $request );
	}

	/**
	 * Checks whether an actor may block IP addresses: moderators in any category.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor The actor.
	 * @return bool
	 */
	public static function can_block( Actor $actor ): bool {
		return null !== $actor->user_id && user_can( $actor->user_id, 'easyq_view_ips' )
			&& ( Services::user_levels()->maximum_level( $actor->user_id ) ?? -1 ) >= Levels::MODERATOR;
	}

	/**
	 * Checks whether an actor may hide all posts from an IP address.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor The actor.
	 * @return bool
	 */
	public static function can_hide_all( Actor $actor ): bool {
		return self::can_block( $actor ) && null === Services::permissions()->error( 'permit_hide_show', $actor, maximum_level: true );
	}

	/**
	 * Returns what a request does to an address, for the code of a refusal: read it, block or
	 * unblock it, or hide its posts.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return string
	 */
	private static function task( WP_REST_Request $request ): string {
		return match ( true ) {
			str_ends_with( $request->get_route(), '/hide-all' ) => 'hide_ip_posts',
			'GET' === $request->get_method()                   => 'view_ips',
			default                                            => 'edit_ip',
		};
	}

	/**
	 * Returns the IP address of the route, or null if it is not one.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return string|null
	 */
	private static function ip( WP_REST_Request $request ): ?string {
		$ip = self::string_param( $request, 'ip' );

		return null !== $ip && false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
	}

	/**
	 * Describes an IP address for the current user.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ip IP address.
	 * @return array<string, mixed>
	 */
	private function describe( string $ip ): array {
		$rules = ( new IP_Blocks() )->matching_rules( $ip );
		$actor = $this->actor();

		return array(
			'ip'           => $ip,
			'blocked'      => array() !== $rules,
			'rules'        => $rules,
			'can_block'    => self::can_block( $actor ),
			'can_hide_all' => self::can_hide_all( $actor ),
		);
	}

	/**
	 * Builds the schema of an IP address.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Schemas::ip();
	}
}
