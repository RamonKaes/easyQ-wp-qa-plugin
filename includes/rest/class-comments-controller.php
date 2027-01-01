<?php
/**
 * REST endpoints for comments.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Actor;
use EasyQ\Limits\Limits;
use EasyQ\Posts\Duplicates;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\Services;
use EasyQ\Settings\Options;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lists and creates the comments on a question or answer, reads and edits comments.
 *
 * Routes:
 *
 * - `GET  /easyq/v1/posts/{parent}/comments`
 * - `POST /easyq/v1/posts/{parent}/comments`
 * - `GET  /easyq/v1/comments/{id}`
 * - `PUT|PATCH /easyq/v1/comments/{id}`
 * - `DELETE /easyq/v1/comments/{id}` with `force`
 *
 * @since 1.0.0
 */
final class Comments_Controller extends Post_Item_Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'comments';

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<parent>\d+)/comments',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->read_args() + $this->pagination_args( 10 ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => Post_Input::content_args( required: true ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		$this->register_item_route();
	}

	/**
	 * Lists the comments on a post that the current user may see, oldest first.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		$actor  = $this->actor();
		$parent = $this->visible_post( (int) self::int_param( $request, 'parent' ), $actor );
		if ( $parent instanceof WP_Error ) {
			return $parent;
		}
		$context = $this->edit_context_error( $request, $actor );
		if ( null !== $context ) {
			return $context;
		}

		$comments = $this->viewable(
			array_filter( Services::posts()->children( $parent->id ), static fn ( Post $child ): bool => Post::COMMENT === $child->base_type() ),
			$actor
		);

		// Paginated as core paginates comments, ten by default, oldest first.
		$per_page = self::int_param( $request, 'per_page' ) ?? 10;
		$page     = max( 1, self::int_param( $request, 'page' ) ?? 1 );

		return $this->paginated( $this->collection( array_slice( $comments, ( $page - 1 ) * $per_page, $per_page ), $request ), count( $comments ), $per_page, $request );
	}

	/**
	 * Checks whether the request may read the comments of the post.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ): bool|WP_Error {
		return $this->read_permissions_check( $request, 'parent', null, true );
	}

	/**
	 * Checks whether the request may read the comment.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ): bool|WP_Error {
		return $this->read_permissions_check( $request, 'id', Post::COMMENT );
	}

	/**
	 * Returns a comment.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		$actor   = $this->actor();
		$comment = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, Post::COMMENT );
		if ( $comment instanceof WP_Error ) {
			return $comment;
		}
		$context = $this->edit_context_error( $request, $actor, $comment );
		if ( null !== $context ) {
			return $context;
		}

		return $this->respond_with_post( $comment, $actor, $request );
	}

	/**
	 * Checks whether the request may comment on the post.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		$actor  = $this->actor();
		$parent = $this->visible_post( (int) self::int_param( $request, 'parent' ), $actor, null, 'create_comment' );
		if ( $parent instanceof WP_Error ) {
			return $parent;
		}

		$allowed = $this->check( 'permit_post_c', $actor, $parent, Limits::COMMENTS, 'create_comment' );
		if ( true !== $allowed ) {
			return $allowed;
		}

		return Services::permissions()->post_rules( $parent, $actor )['commentable']
			? true
			: new WP_Error( 'easyq_cannot_comment', __( 'Comments are not possible on this post.', 'easyq' ), array( 'status' => 403 ) );
	}

	/**
	 * Comments on a question or answer.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		$parent   = Services::posts()->find( (int) self::int_param( $request, 'parent' ) );
		$question = null === $parent ? null : Services::post_service()->question_of( $parent );
		if ( null === $parent || null === $question ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		$input  = Post_Input::content( $request, Post::COMMENT );
		$errors = Services::validator()->validate_comment( Post_Input::validation_fields( $request, $input ) );
		if ( $errors->has_errors() ) {
			return REST_Errors::invalid( $errors );
		}

		$data    = array(
			'parent_id'   => $parent->id,
			'question_id' => $question->id,
			'content'     => $input['content'],
			'format'      => $input['format'],
		);
		$refused = self::insert_errors( 'comment', $data, $request );
		if ( null !== $refused ) {
			return $refused;
		}

		$actor  = $this->actor();
		$queued = ! self::approved( 'comment', null === Services::permissions()->moderation_reason( $actor, $parent ), $data, $request );
		$author = Post_Input::author( $actor, $request );

		$id = Duplicates::create(
			$author['actor'],
			Post::COMMENT,
			$parent->id,
			'',
			$input['content'],
			$input['format'],
			fn (): int => Services::post_service()->create_comment( $author['actor'], $question, $parent, $input['content'], $input['format'], $author['notify'], $author['name'], $queued )
		);
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		$comment = 0 === $id ? null : Services::posts()->find( $id );
		if ( null === $comment ) {
			// The database refused the post (Failed_Insert_Test).
			return new WP_Error( 'easyq_not_created', __( 'The comment could not be saved.', 'easyq' ), array( 'status' => 500 ) );
		}

		return $this->created_post( $comment, $author['actor'], $queued, $this->rest_base . '/' . $id, $request );
	}

	/**
	 * Returns the base type of the posts of the controller.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	protected function post_type(): string {
		return Post::COMMENT;
	}

	/**
	 * Returns the arguments of an edited comment.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function edit_args(): array {
		return Post_Input::edit_args() + array(
			'silent' => array(
				'description' => __( 'Whether to hide that the comment was edited.', 'easyq' ),
				'type'        => 'boolean',
				'default'     => false,
			),
		);
	}

	/**
	 * Edits a comment.
	 *
	 * @since 1.0.0
	 *
	 * @param Post            $comment Comment.
	 * @param Actor           $actor   The actor.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	protected function edit_content( Post $comment, Actor $actor, WP_REST_Request $request ): bool|WP_Error {
		$parent   = null === $comment->parent_id ? null : Services::posts()->find( $comment->parent_id );
		$question = null === $parent ? null : Services::post_service()->question_of( $parent );
		if ( null === $parent || null === $question ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		$input   = Post_Input::edited( $request, $comment );
		$content = $input['content'];
		$format  = $input['format'];

		$errors = Services::validator()->validate_comment(
			Post_Input::validation_fields(
				$request,
				array(
					'content' => $content,
					'format'  => $format,
				)
			)
		);
		if ( $errors->has_errors() ) {
			return REST_Errors::invalid( $errors );
		}

		// The checks of other plugins also on edits (F-440).
		$data    = array(
			'id'          => $comment->id,
			'parent_id'   => $parent->id,
			'question_id' => $question->id,
			'content'     => $content,
			'format'      => $format,
		);
		$refused = self::insert_errors( 'comment', $data, $request );
		if ( null !== $refused ) {
			return $refused;
		}

		$remoderate = ! self::approved( 'comment', ! ( Options::get_bool( 'spam', 'moderate_edited_again' ) && null !== Services::permissions()->moderation_reason( $actor, $comment ) ), $data, $request );
		$notify     = $request->has_param( 'notify' ) ? Post_Input::author( $actor, $request )['notify'] : $comment->notify;

		if ( ! Services::post_service()->edit_comment( $actor, $comment, $question, $parent, $content, $format, $notify, Post_Input::edited_name( $request, $comment, $actor ), $remoderate, self::bool_param( $request, 'silent' ) ) ) {
			return Post_Service::conflict();
		}

		return true;
	}

	/**
	 * Builds the schema of a comment.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Post_Schema::get( 'comment' );
	}
}
