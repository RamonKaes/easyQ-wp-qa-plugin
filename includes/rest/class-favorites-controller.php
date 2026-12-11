<?php
/**
 * REST endpoints for favorites.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Favorites\Favorites;
use EasyQ\Frontend\URLs;
use EasyQ\Services;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * The favorites of the logged in user.
 *
 * Routes:
 *
 * - `GET /easyq/v1/favorites` with `type`
 * - `POST /easyq/v1/favorites` with `type` and `id`
 * - `GET`, `DELETE /easyq/v1/favorites/{type}/{id}`
 *
 * @since 1.0.0
 */
final class Favorites_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'favorites';

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		$type = array(
			'description' => __( 'Type of the favorite.', 'easyq' ),
			'type'        => 'string',
			'enum'        => array_keys( Favorites::TYPES ),
			'required'    => true,
		);
		$item = array(
			'type' => $type,
			'id'   => array(
				'description'       => __( 'ID of the question, user or category, or the name of the tag.', 'easyq' ),
				'type'              => array( 'integer', 'string' ),
				'validate_callback' => array( Post_Input::class, 'validate_text' ),
				'required'          => true,
			),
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
						'type' => array( 'default' => 'question' ) + array_diff_key( $type, array( 'required' => true ) ),
					) + $this->pagination_args( 20 ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => $item,
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		// One favorite, as core reads and deletes one item at its own route
		// (`/wp/v2/users/{user_id}/application-passwords/{uuid}`).
		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base . '/(?P<type>' . implode( '|', array_keys( Favorites::TYPES ) ) . ')/(?P<id>[^/]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => $this->read_args() + $item,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'delete_item_permissions_check' ),
					'args'                => $item,
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks whether the user may read the favorite: their own, if it is one.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ): bool|WP_Error {
		$logged_in = $this->logged_in();
		if ( true !== $logged_in ) {
			return $logged_in;
		}

		[ $type, $id ] = $this->target( $request );

		return Services::favorites()->has( get_current_user_id(), $type, $id ) && null !== $this->item( $type, $id ) ? true : REST_Errors::not_found( 'other' );
	}

	/**
	 * Returns a favorite of the user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		[ $type, $id ] = $this->target( $request );
		$item          = $this->item( $type, $id );

		// Not covered: the permission check found the favorite; this guards its removal in between.
		return null === $item ? REST_Errors::not_found( 'other' ) : $this->respond_with( $item, $request );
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
	 * Checks whether the user may add the favorite: it exists, may be seen and is not the user.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		return $this->target_permissions_check( $request, true );
	}

	/**
	 * Checks whether the user may remove the favorite: it exists.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function delete_item_permissions_check( $request ): bool|WP_Error {
		return $this->target_permissions_check( $request, false );
	}

	/**
	 * Checks the user and the target of a favorite.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request  Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @param bool            $favorite Whether to add or to remove it.
	 * @return true|WP_Error
	 */
	private function target_permissions_check( WP_REST_Request $request, bool $favorite ): bool|WP_Error {
		$logged_in = $this->logged_in();
		if ( true !== $logged_in ) {
			return $logged_in;
		}

		[ $type, $id ] = $this->target( $request );
		$error         = Services::favorites()->target_error( $this->actor(), $type, $id, $favorite );

		return null === $error ? true : REST_Errors::with_status( $error, 'easyq_favorite_self' === $error->get_error_code() ? 400 : 404 );
	}

	/**
	 * Lists the favorites of a type.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		$type    = (string) self::string_param( $request, 'type' );
		$user_id = get_current_user_id();
		$items   = array();

		if ( 'tag' === $type ) {
			foreach ( Services::favorites()->tags( $user_id ) as $tag ) {
				$items[] = $this->item( 'tag', $tag['name'] );
			}
		} else {
			// Loaded at once, as core primes the caches of a list.
			$ids = 'user' === $type ? Services::favorites()->shown_users( $user_id ) : Services::favorites()->ids( $user_id, $type );
			if ( 'question' === $type ) {
				Services::posts()->find_many( $ids );
				Services::votes()->prime( $ids, $user_id );
			}
			foreach ( $ids as $id ) {
				$items[] = $this->item( $type, $id, shown: true );
			}
		}

		$items    = array_values( array_filter( $items ) );
		$per_page = max( 1, (int) self::int_param( $request, 'per_page' ) );
		$page     = max( 1, (int) self::int_param( $request, 'page' ) );

		return $this->paginated(
			$this->collection( array_slice( $items, ( $page - 1 ) * $per_page, $per_page ), $request ),
			count( $items ),
			$per_page,
			$request
		);
	}

	/**
	 * Adds a favorite.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		[ $type, $id ] = $this->target( $request );

		$result = Services::favorites()->set( $this->actor(), $type, $id, true );
		if ( $result instanceof WP_Error ) {
			// Not covered: the permission check found the target; this guards a change in between.
			return REST_Errors::with_status( $result, 'easyq_favorite_self' === $result->get_error_code() ? 400 : 404 );
		}

		// As core answers a new item: 201 Created, with the route of the item in `Location`.
		$response = $this->respond_with( (array) $this->item( $type, $id ), $request );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( $this->namespace . '/' . $this->rest_base . '/' . $type . '/' . rawurlencode( (string) $id ) ) );

		return $response;
	}

	/**
	 * Removes a favorite and responds with it, as core does for deleted items.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ): WP_REST_Response|WP_Error {
		[ $type, $id ] = $this->target( $request );

		$previous = $this->respond_with( (array) $this->item( $type, $id ), $request )->get_data();
		$result   = Services::favorites()->set( $this->actor(), $type, $id, false );
		if ( $result instanceof WP_Error ) {
			// Not covered: the permission check found the target; this guards a change in between.
			return REST_Errors::with_status( $result, 404 );
		}

		return new WP_REST_Response(
			array(
				'deleted'  => true,
				'previous' => $previous,
			)
		);
	}

	/**
	 * Returns the type and ID of a request; numbers for everything but tags.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array{0: string, 1: int|string}
	 */
	private function target( WP_REST_Request $request ): array {
		$type = (string) self::string_param( $request, 'type' );
		$id   = $request->get_param( 'id' );

		return array( $type, 'tag' === $type ? ( is_scalar( $id ) ? (string) $id : '' ) : ( is_numeric( $id ) ? (int) $id : 0 ) );
	}

	/**
	 * Returns the data of a favorite.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $type  Type name.
	 * @param int|string $id    ID, for tags the name.
	 * @param bool       $shown Whether a user is known to have a profile the viewer may see.
	 * @return array{type: string, id: int|string, title: string, link: string}|null Null if it no longer exists.
	 */
	private function item( string $type, int|string $id, bool $shown = false ): ?array {
		$title = '';
		$link  = '';
		switch ( $type ) {
			case 'question':
				$question = Services::posts()->find( (int) $id );
				if ( null !== $question && Services::permissions()->post_rules( $question, $this->actor() )['viewable'] ) {
					// Escaped as core gives a display name; the title is stored as typed.
					$title = esc_html( Services::content_renderer()->text( (string) $question->title ) );
					$link  = URLs::question( $question );
				}
				break;
			case 'user':
				$user = get_userdata( (int) $id );
				if ( false !== $user && ( $shown || Services::user_query()->is_shown( $user, $this->actor()->user_id ) ) ) {
					$title = $user->display_name;
					$link  = URLs::user( $user );
				}
				break;
			case 'category':
				$category = Services::categories()->find( (int) $id );
				if ( null !== $category ) {
					$title = $category->title;
					$link  = URLs::category( $category );
				}
				break;
			default:
				$title = (string) $id;
				$link  = URLs::tag( (string) $id );
		}

		return '' === $link ? null : array(
			'type'  => $type,
			'id'    => $id,
			'title' => $title,
			'link'  => $link,
		);
	}

	/**
	 * Prepares a favorite for a response.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed           $item    Data of the favorite.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function prepare_item_for_response( $item, $request ): WP_REST_Response {
		$data = array();
		foreach ( is_array( $item ) ? $item : array() as $key => $value ) {
			$data[ (string) $key ] = $value;
		}

		return $this->respond_with( $data, $request );
	}

	/**
	 * Links a favorite to its own route and to the list of favorites, as core links an item to
	 * the route that reads and deletes it (`WP_REST_Application_Passwords_Controller::prepare_links()`):
	 * the question, user, category or tag it names has links of its own.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed> $data Data of the favorite.
	 * @return array<string, array<int|string, mixed>>
	 */
	protected function item_links( array $data ): array {
		$type = is_string( $data['type'] ?? null ) ? $data['type'] : '';
		$id   = $data['id'] ?? null;
		if ( ! isset( Favorites::TYPES[ $type ] ) || ! ( is_int( $id ) || ( is_string( $id ) && '' !== $id ) ) ) {
			return array();
		}
		$base = '/' . self::NAMESPACE . '/' . $this->rest_base;

		return array(
			'self'       => array( 'href' => rest_url( $base . '/' . $type . '/' . rawurlencode( (string) $id ) ) ),
			'collection' => array( 'href' => rest_url( $base ) ),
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
		return Schemas::favorite();
	}
}
