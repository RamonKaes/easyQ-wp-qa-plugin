<?php
/**
 * REST endpoints for categories.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Capabilities;
use EasyQ\Categories\Category;
use EasyQ\Services;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lists categories, and lets users who manage easyQ change them.
 *
 * Routes:
 *
 * - `GET /easyq/v1/categories`, optionally with `parent`
 * - `POST /easyq/v1/categories`
 * - `GET`, `PUT`/`PATCH` and `DELETE /easyq/v1/categories/{id}`
 * - `POST /easyq/v1/categories/{id}/reassign`, with the ID 0 for questions without a category
 *
 * Tags are in Tags_Controller.
 *
 * @since 1.0.0
 */
final class Categories_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'categories';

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
			'/categories',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'view_permissions_check' ),
					'args'                => array(
						'parent' => array(
							'description' => __( 'Only children of this category; 0 for top-level categories. Omit for all categories.', 'easyq' ),
							'type'        => 'integer',
						),
					) + $this->read_args() + $this->pagination_args( 10 ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
					'args'                => $this->category_args( true ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/categories/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'view_permissions_check' ),
					'args'                => $this->read_args(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
					'args'                => $this->category_args( false ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
					'args'                => $this->force_args() + array(
						'reassign' => array(
							'description' => __( 'Category that receives the questions; 0 or omitted to leave them without a category.', 'easyq' ),
							'type'        => 'integer',
							'minimum'     => 0,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/categories/(?P<id>\d+)/reassign',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reassign_category' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
					'args'                => array(
						'to' => array(
							'description' => __( 'Category that receives the questions directly in this category; 0 for no category.', 'easyq' ),
							'type'        => 'integer',
							'minimum'     => 0,
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_reassign_schema' ),
			)
		);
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
	public function view_permissions_check( $request ): bool|WP_Error {
		return $this->check_view( 'permit_view_q_page', $this->actor(), null, false, 'view_categories' );
	}

	/**
	 * Checks whether the current user may change categories.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function manage_permissions_check( $request ): bool|WP_Error {
		if ( current_user_can( Capabilities::MANAGE ) ) {
			return true;
		}

		// Moving the questions of a category changes the category, as core's terms take `rest_cannot_update`.
		$task = str_ends_with( $request->get_route(), '/reassign' ) ? 'edit_category' : REST_Errors::task_of( $request, 'category', 'categories' );

		return REST_Errors::permission( is_user_logged_in() ? 'level' : 'login', $task );
	}

	/**
	 * Lists categories.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		$categories = Services::categories();

		if ( $request->has_param( 'parent' ) ) {
			$parent = self::int_param( $request, 'parent' );
			$list   = $categories->children( 0 === $parent ? null : $parent );
		} else {
			$list = array_values( $categories->all() );
		}

		// Paginated as core paginates terms, ten by default.
		$per_page = self::int_param( $request, 'per_page' ) ?? 10;
		$page     = max( 1, self::int_param( $request, 'page' ) ?? 1 );

		return $this->paginated( $this->collection( array_slice( $list, ( $page - 1 ) * $per_page, $per_page ), $request ), count( $list ), $per_page, $request );
	}

	/**
	 * Returns a category.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		$category = Services::categories()->find( (int) self::int_param( $request, 'id' ) );

		return null === $category ? REST_Errors::not_found( 'category' ) : $this->prepare_item_for_response( $category, $request );
	}

	/**
	 * Creates a category.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		$categories = Services::categories();
		$result     = $categories->create(
			self::parent_param( $request, 'parent' ),
			sanitize_text_field( (string) self::string_param( $request, 'title' ) ),
			sanitize_title( (string) self::string_param( $request, 'slug' ) ),
			sanitize_textarea_field( (string) self::string_param( $request, 'description' ) ),
			self::int_param( $request, 'position' )
		);
		if ( $result instanceof WP_Error ) {
			return REST_Errors::invalid( $result );
		}

		$category = $categories->find( $result );
		if ( null === $category ) {
			// Not covered: the category was just created; this guards its deletion before it is read back.
			return REST_Errors::not_found( 'category' );
		}

		$response = $this->prepare_item_for_response( $category, $request );
		if ( $response instanceof WP_Error ) {
			// Not reachable: prepare_item_for_response() refuses only items that are no Category.
			return $response;
		}
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( self::NAMESPACE . '/categories/' . $result ) );

		return $response;
	}

	/**
	 * Changes a category. Parameters that are not passed keep their value.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ): WP_REST_Response|WP_Error {
		$categories = Services::categories();
		$id         = (int) self::int_param( $request, 'id' );
		$category   = $categories->find( $id );
		if ( null === $category ) {
			return REST_Errors::not_found( 'category' );
		}

		$result = $categories->save(
			$id,
			$request->has_param( 'title' ) ? sanitize_text_field( (string) self::string_param( $request, 'title' ) ) : $category->title,
			$request->has_param( 'slug' ) ? sanitize_title( (string) self::string_param( $request, 'slug' ) ) : $category->slug,
			$request->has_param( 'description' ) ? sanitize_textarea_field( (string) self::string_param( $request, 'description' ) ) : $category->description,
			$request->has_param( 'parent' ) ? self::parent_param( $request, 'parent' ) : $category->parent_id,
			self::int_param( $request, 'position' )
		);
		if ( $result instanceof WP_Error ) {
			return REST_Errors::invalid( $result );
		}

		$updated = $categories->find( $id );

		return null === $updated ? REST_Errors::not_found( 'category' ) : $this->prepare_item_for_response( $updated, $request );
	}

	/**
	 * Deletes a category without subcategories.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ): WP_REST_Response|WP_Error {
		$force = self::force_error( $request );
		if ( null !== $force ) {
			return $force;
		}

		$categories = Services::categories();
		$category   = $categories->find( (int) self::int_param( $request, 'id' ) );
		if ( null === $category ) {
			return REST_Errors::not_found( 'category' );
		}

		$previous = $this->prepare_item_for_response( $category, $request );
		$result   = $categories->delete( $category->id, self::parent_param( $request, 'reassign' ) );
		if ( $result instanceof WP_Error ) {
			return REST_Errors::invalid( $result );
		}

		return new WP_REST_Response(
			array(
				'deleted'  => true,
				'previous' => $previous instanceof WP_REST_Response ? $previous->get_data() : null,
			)
		);
	}

	/**
	 * Moves the questions directly in a category, or without a category, to another category.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function reassign_category( $request ): WP_REST_Response|WP_Error {
		$categories = Services::categories();
		$from       = self::parent_param( $request, 'id' );
		if ( null !== $from && null === $categories->find( $from ) ) {
			return REST_Errors::not_found( 'category' );
		}

		$moved  = $categories->count_direct_questions( $from );
		$result = $categories->reassign( $from, self::parent_param( $request, 'to' ) );
		if ( $result instanceof WP_Error ) {
			return REST_Errors::invalid( $result );
		}

		return new WP_REST_Response( array( 'moved' => $moved ) );
	}

	/**
	 * Returns the arguments for creating or changing a category.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $create Whether the category is created, which requires a name.
	 * @return array<string, array<string, mixed>>
	 */
	private function category_args( bool $create ): array {
		return array(
			'title'       => array(
				'description'       => __( 'Name.', 'easyq' ),
				'type'              => 'string',
				'validate_callback' => array( Post_Input::class, 'validate_text' ),
				'required'          => $create,
			),
			'slug'        => array(
				'description'       => $create ? __( 'Slug; derived from the name if omitted.', 'easyq' ) : __( 'Slug; derived from the name if empty.', 'easyq' ),
				'type'              => 'string',
				'validate_callback' => array( Post_Input::class, 'validate_text' ),
			),
			'description' => array(
				'description'       => __( 'Description.', 'easyq' ),
				'type'              => 'string',
				'validate_callback' => array( Post_Input::class, 'validate_text' ),
			),
			'parent'      => array(
				'description' => $create ? __( 'Parent category; 0 or omitted for the top level.', 'easyq' ) : __( 'Parent category; 0 for the top level. A moved category goes to the end of its new siblings unless a position is given.', 'easyq' ),
				'type'        => 'integer',
				'minimum'     => 0,
			),
			'position'    => array(
				'description' => __( 'Position among the siblings, starting at 1; larger values put the category at the end.', 'easyq' ),
				'type'        => 'integer',
				'minimum'     => 1,
			),
		);
	}

	/**
	 * Returns a category ID parameter in which 0 stands for none.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @param string          $key     Parameter name.
	 * @return int|null
	 */
	private static function parent_param( WP_REST_Request $request, string $key ): ?int {
		$id = self::int_param( $request, $key );

		return null === $id || $id <= 0 ? null : $id;
	}

	/**
	 * Describes a category.
	 *
	 * @since 1.0.0
	 *
	 * @param Category $category Category.
	 * @return array<string, mixed>
	 */
	private function format_category( Category $category ): array {
		return array(
			'id'             => $category->id,
			'parent'         => $category->parent_id,
			'title'          => $category->title,
			'slug'           => $category->slug,
			'description'    => $category->description,
			'question_count' => $category->question_count,
			'position'       => $category->position,
			'path'           => $category->path_slugs(),
		);
	}

	/**
	 * Prepares a category for the response.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed           $item    Category.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function prepare_item_for_response( $item, $request ): WP_REST_Response|WP_Error {
		// Not reachable from the plugin: every caller passes a Category; the signature of WP_REST_Controller takes any item.
		if ( ! $item instanceof Category ) {
			return new WP_Error( 'easyq_invalid_item', __( 'The item cannot be shown.', 'easyq' ), array( 'status' => 500 ) );
		}

		return $this->respond_with( $this->format_category( $item ), $request, $item );
	}

	/**
	 * Builds the schema of a category.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Schemas::category();
	}

	/**
	 * Returns the schema of the response to moving questions to another category.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function get_reassign_schema(): array {
		return Schemas::category_reassign();
	}
}
