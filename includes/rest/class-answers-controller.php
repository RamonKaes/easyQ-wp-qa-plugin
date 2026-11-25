<?php
/**
 * REST endpoints for answers.
 *
 * @package easyQ
 * @since 0.1.0
 */

namespace EasyQ\REST;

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
 * Lists and creates the answers of a question, reads and edits answers.
 *
 * Routes:
 *
 * - `GET  /easyq/v1/questions/{question}/answers`
 * - `POST /easyq/v1/questions/{question}/answers`
 * - `GET  /easyq/v1/answers/{id}`
 * - `PUT  /easyq/v1/answers/{id}`
 *
 * @since 0.1.0
 */
final class Answers_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	protected $rest_base = 'answers';

	/**
	 * Registers the routes.
	 *
	 * @since 0.1.0
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/questions/(?P<question>\d+)/answers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->read_args() + $this->pagination_args( Options::get_int( 'viewing', 'page_size_q_as' ) ),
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

		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array( 'context' => $this->get_context_param( array( 'default' => 'view' ) ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => Post_Input::edit_args() + array(
						'silent' => array(
							'description' => __( 'Whether to hide that the answer was edited.', 'easyq' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Lists the answers of a question the current user may see.
	 *
	 * Answers are sorted by time or votes as configured, optionally with the selected answer first.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		$actor    = $this->actor();
		$question = $this->visible_post( (int) self::int_param( $request, 'question' ), $actor, Post::QUESTION );
		if ( $question instanceof WP_Error ) {
			return $question;
		}
		$context = $this->edit_context_error( $request, $actor );
		if ( null !== $context ) {
			return $context;
		}

		$answers = $this->viewable( Services::posts()->answers_of( $question->id ), $actor );

		$by_votes = 'votes' === Options::get_string( 'viewing', 'sort_answers_by' );
		$selected = Options::get_bool( 'viewing', 'show_selected_first' ) ? $question->selected_child_id : null;

		usort(
			$answers,
			static function ( Post $a, Post $b ) use ( $by_votes, $selected ): int {
				if ( null !== $selected && ( $a->id === $selected || $b->id === $selected ) ) {
					return $a->id === $selected ? -1 : 1;
				}

				return $by_votes ? array( $b->net_votes, $a->created, $a->id ) <=> array( $a->net_votes, $b->created, $b->id ) : array( $a->created, $a->id ) <=> array( $b->created, $b->id );
			}
		);

		$per_page = self::int_param( $request, 'per_page' ) ?? 10;
		$page     = self::int_param( $request, 'page' ) ?? 1;
		$items    = $this->collection( array_slice( $answers, ( $page - 1 ) * $per_page, $per_page ), $request );

		return $this->paginated( $items, count( $answers ), $per_page, $request );
	}

	/**
	 * Checks whether the request may read the answers of the question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ): bool|WP_Error {
		return $this->read_permissions_check( $request, 'question', Post::QUESTION, true );
	}

	/**
	 * Checks whether the request may read the answer.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ): bool|WP_Error {
		return $this->read_permissions_check( $request, 'id', Post::ANSWER );
	}

	/**
	 * Returns an answer.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		$actor  = $this->actor();
		$answer = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, Post::ANSWER );
		if ( $answer instanceof WP_Error ) {
			return $answer;
		}
		$context = $this->edit_context_error( $request, $actor, $answer );
		if ( null !== $context ) {
			return $context;
		}

		return $this->respond_with_post( $answer, $actor, $request, Services::posts()->children( $answer->id ) );
	}

	/**
	 * Checks whether the request may answer the question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		$actor    = $this->actor();
		$question = $this->visible_post( (int) self::int_param( $request, 'question' ), $actor, Post::QUESTION );
		if ( $question instanceof WP_Error ) {
			return $question;
		}

		$allowed = $this->check( 'permit_post_a', $actor, $question, Limits::ANSWERS );
		if ( true !== $allowed ) {
			return $allowed;
		}

		$rules = Services::permissions()->post_rules( $question, $actor, null, array(), Services::posts()->children( $question->id ) );

		return $rules['answer_button'] ? true : new WP_Error( 'easyq_cannot_answer', __( 'This question cannot be answered.', 'easyq' ), array( 'status' => 403 ) );
	}

	/**
	 * Answers a question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		$question = Services::posts()->find( (int) self::int_param( $request, 'question' ) );
		if ( null === $question ) {
			// Not covered: the permission check found the question; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		$input  = Post_Input::content( $request, Post::ANSWER );
		$errors = Services::validator()->validate_answer( Post_Input::validation_fields( $request, $input ) );
		if ( $errors->has_errors() ) {
			return REST_Errors::invalid( $errors );
		}

		$actor  = $this->actor();
		$queued = null !== Services::permissions()->moderation_reason( $actor, $question );
		$author = Post_Input::author( $actor, $request );

		$id = Duplicates::create(
			$author['actor'],
			Post::ANSWER,
			$question->id,
			'',
			$input['content'],
			$input['format'],
			fn (): int => Services::post_service()->create_answer( $author['actor'], $question, $input['content'], $input['format'], $author['notify'], $author['name'], $queued )
		);
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		$answer = 0 === $id ? null : Services::posts()->find( $id );
		if ( null === $answer ) {
			// The database refused the post (Failed_Insert_Test).
			return new WP_Error( 'easyq_not_created', __( 'The answer could not be saved.', 'easyq' ), array( 'status' => 500 ) );
		}

		return $this->created_post( $answer, $author['actor'], $queued, $this->rest_base . '/' . $id, $request );
	}

	/**
	 * Checks whether the request may edit the answer.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function update_item_permissions_check( $request ): bool|WP_Error {
		$actor  = $this->actor();
		$answer = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, Post::ANSWER );
		if ( $answer instanceof WP_Error ) {
			return $answer;
		}

		return $this->check_edit( $answer, $actor, $request );
	}

	/**
	 * Edits an answer.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ): WP_REST_Response|WP_Error {
		$actor    = $this->actor();
		$answer   = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		$question = null === $answer ? null : Services::post_service()->question_of( $answer );
		if ( null === $answer || null === $question ) {
			// Not covered: the permission check found the question; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		$input   = Post_Input::edited( $request, $answer );
		$content = $input['content'];
		$format  = $input['format'];

		$errors = Services::validator()->validate_answer(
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

		$remoderate = Options::get_bool( 'spam', 'moderate_edited_again' ) && null !== Services::permissions()->moderation_reason( $actor, $answer );
		$notify     = $request->has_param( 'notify' ) ? Post_Input::author( $actor, $request )['notify'] : $answer->notify;

		if ( ! Services::post_service()->edit_answer( $actor, $answer, $question, $content, $format, $notify, Post_Input::edited_name( $request, $answer, $actor ), $remoderate, self::bool_param( $request, 'silent' ) ) ) {
			return Post_Service::conflict();
		}

		$updated = Services::posts()->find( $answer->id );
		$request->set_param( 'context', 'edit' );

		return null === $updated ? REST_Errors::not_found() : $this->respond_with_post( $updated, $actor, $request );
	}

	/**
	 * Builds the schema of an answer.
	 *
	 * @since 0.1.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Post_Schema::get( 'answer' );
	}
}
