<?php
/**
 * REST endpoints for answers.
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
 * Lists and creates the answers of a question, reads and edits answers.
 *
 * Routes:
 *
 * - `GET  /easyq/v1/questions/{question}/answers`
 * - `POST /easyq/v1/questions/{question}/answers`
 * - `GET  /easyq/v1/answers/{id}`
 * - `PUT|PATCH /easyq/v1/answers/{id}`
 * - `DELETE /easyq/v1/answers/{id}` with `force`
 * - `POST /easyq/v1/answers/{id}/convert`: turns the answer into a comment
 *
 * @since 1.0.0
 */
final class Answers_Controller extends Post_Item_Controller {

	/**
	 * Route base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'answers';

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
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

		$this->register_item_route();

		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base . '/(?P<id>\d+)/convert',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'convert' ),
					'permission_callback' => array( $this, 'convert_permissions_check' ),
					'args'                => array(
						'parent' => array(
							'description' => __( 'The question, or another of its answers, that the comment belongs to.', 'easyq' ),
							'type'        => 'integer',
						),
					),
				),
				'schema' => array( $this, 'get_convert_schema' ),
			)
		);
	}

	/**
	 * Lists the answers of a question the current user may see.
	 *
	 * Answers are sorted by time or votes as configured, optionally with the selected answer first.
	 *
	 * @since 1.0.0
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
	 * @since 1.0.0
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
	 * @since 1.0.0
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
	 * @since 1.0.0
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
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		$actor    = $this->actor();
		$question = $this->visible_post( (int) self::int_param( $request, 'question' ), $actor, Post::QUESTION, 'create_answer' );
		if ( $question instanceof WP_Error ) {
			return $question;
		}

		$allowed = $this->check( 'permit_post_a', $actor, $question, Limits::ANSWERS, 'create_answer' );
		if ( true !== $allowed ) {
			return $allowed;
		}

		$rules = Services::permissions()->post_rules( $question, $actor, null, array(), Services::posts()->children( $question->id ) );

		return $rules['answer_button'] ? true : new WP_Error( 'easyq_cannot_answer', __( 'This question cannot be answered.', 'easyq' ), array( 'status' => 403 ) );
	}

	/**
	 * Answers a question.
	 *
	 * @since 1.0.0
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

		$data    = array(
			'question_id' => $question->id,
			'content'     => $input['content'],
			'format'      => $input['format'],
		);
		$refused = self::insert_errors( 'answer', $data, $request );
		if ( null !== $refused ) {
			return $refused;
		}

		$actor  = $this->actor();
		$queued = ! self::approved( 'answer', null === Services::permissions()->moderation_reason( $actor, $question ), $data, $request );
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
	 * Returns the base type of the posts of the controller.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	protected function post_type(): string {
		return Post::ANSWER;
	}

	/**
	 * Returns the arguments of an edited answer.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function edit_args(): array {
		return Post_Input::edit_args() + array(
			'silent' => array(
				'description' => __( 'Whether to hide that the answer was edited.', 'easyq' ),
				'type'        => 'boolean',
				'default'     => false,
			),
		);
	}

	/**
	 * Edits an answer.
	 *
	 * @since 1.0.0
	 *
	 * @param Post            $answer  Answer.
	 * @param Actor           $actor   The actor.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	protected function edit_content( Post $answer, Actor $actor, WP_REST_Request $request ): bool|WP_Error {
		$question = Services::post_service()->question_of( $answer );
		if ( null === $question ) {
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

		// The checks of other plugins also on edits (F-440).
		$data    = array(
			'id'          => $answer->id,
			'question_id' => $question->id,
			'content'     => $content,
			'format'      => $format,
		);
		$refused = self::insert_errors( 'answer', $data, $request );
		if ( null !== $refused ) {
			return $refused;
		}

		$remoderate = ! self::approved( 'answer', ! ( Options::get_bool( 'spam', 'moderate_edited_again' ) && null !== Services::permissions()->moderation_reason( $actor, $answer ) ), $data, $request );
		$notify     = $request->has_param( 'notify' ) ? Post_Input::author( $actor, $request )['notify'] : $answer->notify;

		if ( ! Services::post_service()->edit_answer( $actor, $answer, $question, $content, $format, $notify, Post_Input::edited_name( $request, $answer, $actor ), $remoderate, self::bool_param( $request, 'silent' ) ) ) {
			return Post_Service::conflict();
		}

		return true;
	}

	/**
	 * Checks whether the request may turn the answer into a comment: the right to edit it and
	 * to comment, as Question2Answer offers the conversion in the edit form of an answer
	 * (`qa_page_q_edit_a_form()`).
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function convert_permissions_check( $request ): bool|WP_Error {
		$actor  = $this->actor();
		$answer = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, Post::ANSWER, 'edit_post' );
		if ( $answer instanceof WP_Error ) {
			return $answer;
		}

		$rules = Services::permissions()->post_rules( $answer, $actor );
		if ( Post::ANSWER !== $answer->type || ! $rules['editable'] ) {
			return REST_Errors::permission( $this->refusal( $answer, $actor, $rules, null === $actor->user_id ? 'login' : 'level' ), 'edit_post' );
		}

		return $this->check( 'permit_post_c', $actor, $answer, null, 'create_comment' );
	}

	/**
	 * Turns the answer into a comment on the question or on another of its answers, and responds
	 * with the comment.
	 *
	 * Core has no change of the type of an item: the type of its posts is read-only
	 * (`WP_REST_Posts_Controller::get_item_schema()`), and a comment of another type is refused
	 * with `rest_comment_invalid_type` (`WP_REST_Comments_Controller::update_item()`). The
	 * conversion is therefore a route of its own, as core has routes of their own for what is no
	 * field of an item (`/wp/v2/widget-types/{id}/encode`, `WP_REST_Widget_Types_Controller`).
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function convert( $request ): WP_REST_Response|WP_Error {
		$actor    = $this->actor();
		$answer   = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		$question = null === $answer ? null : Services::post_service()->question_of( $answer );
		if ( null === $answer || null === $question ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		$parent_id = self::int_param( $request, 'parent' ) ?? $question->id;
		$answers   = Services::posts()->answers_of( $question->id );
		$target    = $parent_id === $question->id ? $question : ( $parent_id !== $answer->id ? ( $answers[ $parent_id ] ?? null ) : null );
		// Question2Answer offers only targets that may get comments and are not hidden (`qa-include/pages/question-post.php`,
		// `qa_page_q_edit_a_form()`); the rule `commentable` is false for hidden posts as well.
		if ( null === $target || ! Services::permissions()->post_rules( $target, $actor, $target === $question ? null : $question )['commentable'] ) {
			return self::invalid( 'parent', __( 'The comment must belong to the question or another of its answers that may get comments.', 'easyq' ) );
		}

		if ( ! Services::post_service()->answer_to_comment( $actor, $answer, $question, $parent_id, (string) $answer->content, $answer->format, $answer->notify ) ) {
			return Post_Service::conflict();
		}

		Services::posts()->forget( $answer->id );
		$comment = Services::posts()->find( $answer->id );

		// Not covered: the conversion keeps the post; this guards its deletion in between.
		return null === $comment ? REST_Errors::not_found() : $this->respond_with_post( $comment, $actor, $request );
	}

	/**
	 * Returns the schema of the response to a conversion: the comment.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function get_convert_schema(): array {
		return Post_Schema::get( 'comment' );
	}

	/**
	 * Builds the schema of an answer.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Post_Schema::get( 'answer' );
	}
}
