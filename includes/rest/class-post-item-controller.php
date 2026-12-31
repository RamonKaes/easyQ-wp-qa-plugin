<?php
/**
 * Base REST controller of the routes of single questions, answers and comments.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Actor;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\Services;
use EasyQ\Util\Text;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, changes and deletes a single post at its own route, as core's controllers do
 * (`WP_REST_Comments_Controller::register_routes()`): `GET`, `PUT`/`PATCH` of the fields
 * of the post, and `DELETE` with `force`.
 *
 * Besides the text, a `PATCH` changes what moderators and authors change in
 * Question2Answer by buttons: `status` (hide, show again, approve, reject) with the `reason`
 * the author is told, and, for
 * questions, `selected_answer`, `closed` and the category; `author` takes over a post
 * written without an account. Each field asks for the rule of its button, as core asks
 * for the rights of single fields (`rest_cannot_assign_sticky` in
 * `WP_REST_Posts_Controller::update_item_permissions_check()`).
 *
 * @since 1.0.0
 */
abstract class Post_Item_Controller extends Controller {

	/**
	 * Fields of a change that are no text of the post, each with the rule of its own.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const CHANGES = array( 'status', 'reason', 'selected_answer', 'closed', 'duplicate_of', 'note', 'author' );

	/**
	 * Base type of the posts of the controller, such as Post::QUESTION.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	abstract protected function post_type(): string;

	/**
	 * Arguments of the text and the other fields an author edits.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	abstract protected function edit_args(): array;

	/**
	 * Changes the text and the other fields an author edits, after the permission check.
	 *
	 * @since 1.0.0
	 *
	 * @param Post            $post    Post.
	 * @param Actor           $actor   The actor.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	abstract protected function edit_content( Post $post, Actor $actor, WP_REST_Request $request ): bool|WP_Error;

	/**
	 * Fields of the text that the right to retag allows as well.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	protected function retag_fields(): array {
		return array();
	}

	/**
	 * Registers the route of a single post: read, change, delete.
	 *
	 * @since 1.0.0
	 */
	protected function register_item_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'context' => $this->get_context_param( array( 'default' => 'view' ) ),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => $this->edit_args() + $this->change_args(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'delete_item_permissions_check' ),
					'args'                => array(
						'force' => array(
							'description' => __( 'Required to be true, as posts do not support trashing; hiding is a change of the status.', 'easyq' ),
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
	 * Returns the arguments of the fields that are no text.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function change_args(): array {
		$args = array(
			'status' => array(
				'description' => __( 'Hide the post, or show it: approve a post awaiting approval, show a hidden post again (it waits for approval if posts of the user are moderated).', 'easyq' ),
				'type'        => 'string',
				'enum'        => array( Post::STATUS_NORMAL, Post::STATUS_HIDDEN ),
			),
			'reason' => array(
				'description'       => __( 'Reason for hiding or rejecting the post, which its author is told; only together with the status hidden.', 'easyq' ),
				'type'              => 'string',
				'maxLength'         => Post_Service::MAX_REASON_LENGTH,
				'validate_callback' => array( self::class, 'validate_reason' ),
			),
			'author' => array(
				'description' => __( 'The current user, to take over a post they wrote without an account in the same browser.', 'easyq' ),
				'type'        => 'integer',
			),
		);

		if ( Post::QUESTION === $this->post_type() ) {
			$args += array(
				'selected_answer' => array(
					'description' => __( 'The best answer, or null to remove the selection.', 'easyq' ),
					'type'        => array( 'integer', 'null' ),
				),
				'closed'          => array(
					'description' => __( 'Close the question, with duplicate_of or note, or reopen it.', 'easyq' ),
					'type'        => 'boolean',
				),
				'duplicate_of'    => array(
					'description' => __( 'Original question when closing as duplicate.', 'easyq' ),
					'type'        => 'integer',
				),
				'note'            => array(
					'description'       => __( 'Reason when closing for another reason.', 'easyq' ),
					'type'              => 'string',
					'validate_callback' => array( Post_Input::class, 'validate_text' ),
				),
			);
		}

		return $args;
	}

	/**
	 * Refuses a reason that is no valid text, or that comes without the status it explains: a
	 * reason goes with hiding or rejecting a post, as `note` goes with closing a question.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed           $value   Value.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public static function validate_reason( mixed $value, WP_REST_Request $request ): bool|WP_Error {
		if ( Post::STATUS_HIDDEN !== self::string_param( $request, 'status' ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'A reason goes with hiding or rejecting a post: send it together with the status hidden.', 'easyq' ) );
		}

		return Post_Input::validate_text( $value );
	}

	/**
	 * Checks whether the request may change every field it sends.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function update_item_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		$post  = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, $this->post_type(), 'edit_post' );
		if ( $post instanceof WP_Error ) {
			return $post;
		}

		$changes = array_intersect( self::sent_args( $request ), self::CHANGES );
		if ( array() !== $changes ) {
			$allowed = $this->check_changes( $post, $actor, $request );
			if ( true !== $allowed || ! $this->edits_content( $request ) ) {
				return $allowed;
			}
		}

		return $this->check_edit( $post, $actor, $request, $this->retag_fields() );
	}

	/**
	 * Changes the post: first the text, then the other fields.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ): WP_REST_Response|WP_Error {
		$actor = $this->actor();
		$post  = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		if ( null === $post ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		if ( $this->edits_content( $request ) ) {
			$edited = $this->edit_content( $post, $actor, $request );
			if ( true !== $edited ) {
				return $edited;
			}
		}

		if ( array() !== array_intersect( self::sent_args( $request ), self::CHANGES ) ) {
			$changed = $this->change( $post, $actor, $request );
			if ( true !== $changed ) {
				return $changed;
			}
		}

		Services::posts()->forget( $post->id );
		$updated = Services::posts()->find( $post->id );
		$request->set_param( 'context', 'edit' );

		// Not covered: the change keeps the post; this guards its deletion in between.
		return null === $updated ? REST_Errors::not_found() : $this->respond_with_post( $updated, $actor, $request );
	}

	/**
	 * Checks whether the request may delete the post for good: a hidden post without
	 * replies, by the rule of the delete button of Question2Answer.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function delete_item_permissions_check( $request ): bool|WP_Error {
		$actor = $this->actor();
		$post  = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, $this->post_type(), 'delete_post' );
		if ( $post instanceof WP_Error ) {
			return $post;
		}

		// Replies only count for a post that may be deleted otherwise: core asks this check for every
		// item of a list (`rest_send_allow_header()` for the hints of its links), so a visible post
		// costs no query of its replies.
		$rules = Services::permissions()->post_rules( $post, $actor );
		if ( $rules['deletable'] ) {
			$rules = $this->rules( $post, $actor );
		}

		return $rules['deletable'] ? true : REST_Errors::permission( $this->refusal( $post, $actor, $rules, null === $actor->user_id ? 'login' : 'level' ), 'delete_post' );
	}

	/**
	 * Deletes the post for good and responds with it as it was, as core does.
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

		$actor    = $this->actor();
		$service  = Services::post_service();
		$post     = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		$question = null === $post ? null : $service->question_of( $post );
		if ( null === $post || null === $question ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		// As core: the item as it was, in the edit context.
		$request->set_param( 'context', 'edit' );
		$previous = $this->respond_with_post( $post, $actor, $request )->get_data();

		$result = match ( $post->base_type() ) {
			Post::QUESTION => $service->delete_question( $actor, $post ),
			Post::ANSWER   => $service->delete_answer( $actor, $post, $question ),
			default        => $service->delete_comment( $actor, $post, $question, $this->parent_of( $post, $question ) ),
		};
		if ( $result instanceof WP_Error ) {
			return REST_Errors::with_status( $result, 409 );
		}

		return new WP_REST_Response(
			array(
				'deleted'  => true,
				'previous' => $previous,
			)
		);
	}

	/**
	 * Whether the request edits the text or other fields an author edits, or sends no field at
	 * all, which needs the right to edit as in core.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return bool
	 */
	private function edits_content( WP_REST_Request $request ): bool {
		$sent = array_diff( self::sent_args( $request ), array( 'silent' ) );

		return array() === $sent || array() !== array_diff( $sent, self::CHANGES );
	}

	/**
	 * Returns the rules of a post for the actor, with its parent, siblings and replies, which
	 * decide whether it may be deleted or claimed.
	 *
	 * @since 1.0.0
	 *
	 * @param Post  $post  Post.
	 * @param Actor $actor The actor.
	 * @return array<string, bool>
	 */
	private function rules( Post $post, Actor $actor ): array {
		$posts       = Services::posts();
		$parent_post = null === $post->parent_id ? null : $posts->find( $post->parent_id );

		return Services::permissions()->post_rules( $post, $actor, $parent_post, null === $parent_post ? array() : $posts->children( $parent_post->id ), $posts->children( $post->id ) );
	}

	/**
	 * Checks the rule of each field that is no text, as the buttons of Question2Answer ask.
	 *
	 * @since 1.0.0
	 *
	 * @param Post            $post    Post.
	 * @param Actor           $actor   The actor.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	private function check_changes( Post $post, Actor $actor, WP_REST_Request $request ): bool|WP_Error {
		$rules  = $this->rules( $post, $actor );
		$sent   = self::sent_args( $request );
		$queued = Post::STATUS_QUEUED === $post->status();
		$hidden = Post::STATUS_HIDDEN === $post->status();

		$allowed = array();
		if ( in_array( 'status', $sent, true ) ) {
			$allowed[] = Post::STATUS_HIDDEN === self::string_param( $request, 'status' )
				? $rules['hideable'] || $rules['moderatable']
				: ( $queued && $rules['moderatable'] ) || ( $hidden && $rules['reshowable'] );
		}
		if ( in_array( 'selected_answer', $sent, true ) ) {
			$allowed[] = $rules['answer_selectable'];
		}
		if ( array() !== array_intersect( array( 'closed', 'duplicate_of', 'note' ), $sent ) ) {
			$allowed[] = self::bool_param( $request, 'closed' ) ? $rules['closeable'] : $rules['reopenable'];
		}

		if ( ! in_array( 'author', $sent, true ) ) {
			return in_array( false, $allowed, true ) ? REST_Errors::permission( $this->refusal( $post, $actor, $rules, null === $actor->user_id ? 'login' : 'level' ), 'edit_post' ) : true;
		}

		// A visitor may not claim; a user claims for themselves only.
		if ( ! $rules['claimable'] || self::int_param( $request, 'author' ) !== $actor->user_id || in_array( false, $allowed, true ) ) {
			return REST_Errors::permission( $this->refusal( $post, $actor, $rules, 'level' ), 'edit_post' );
		}

		return true;
	}

	/**
	 * Changes the fields that are no text.
	 *
	 * @since 1.0.0
	 *
	 * @param Post            $post    Post.
	 * @param Actor           $actor   The actor.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	private function change( Post $post, Actor $actor, WP_REST_Request $request ): bool|WP_Error {
		Services::posts()->forget( $post->id );
		$post     = Services::posts()->find( $post->id );
		$service  = Services::post_service();
		$question = null === $post ? null : $service->question_of( $post );
		if ( null === $post || null === $question ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}
		$sent = self::sent_args( $request );

		if ( in_array( 'author', $sent, true ) ) {
			$service->claim( $actor, $post );
		}

		if ( in_array( 'selected_answer', $sent, true ) ) {
			$selected = $this->select( $actor, $post, self::int_param( $request, 'selected_answer' ) );
			if ( true !== $selected ) {
				return $selected;
			}
		}

		if ( array() !== array_intersect( array( 'closed', 'duplicate_of', 'note' ), $sent ) ) {
			$closed = self::bool_param( $request, 'closed' ) ? $this->close( $actor, $post, $request ) : ( null === $service->reopen( $actor, $post ) ? Post_Service::conflict() : true );
			if ( true !== $closed ) {
				return $closed;
			}
		}

		if ( in_array( 'status', $sent, true ) ) {
			$status = Post::STATUS_HIDDEN === self::string_param( $request, 'status' ) ? Post::STATUS_HIDDEN : $this->shown_status( $actor, $post );
			$reason = Post::STATUS_HIDDEN === $status ? Text::plain_lines( (string) self::string_param( $request, 'reason' ) ) : '';
			if ( ! $this->set_status( $actor, $post, $question, $status, $reason ) ) {
				return Post_Service::conflict();
			}
		}

		return true;
	}

	/**
	 * Returns the status a post gets when it is shown: a post awaiting approval is approved; a
	 * hidden post shown again waits for approval if the posts of the actor are moderated, unless
	 * the actor may show it at once, as in Question2Answer (`qa_page_q_single_click_q()`).
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor The actor.
	 * @param Post  $post  Post.
	 * @return string
	 */
	private function shown_status( Actor $actor, Post $post ): string {
		if ( Post::STATUS_QUEUED === $post->status() ) {
			return Post::STATUS_NORMAL;
		}

		$queued = ! Services::permissions()->post_rules( $post, $actor )['reshow_at_once'] && null !== Services::permissions()->moderation_reason( $actor, $post );

		return $queued ? Post::STATUS_QUEUED : Post::STATUS_NORMAL;
	}

	/**
	 * Changes the status of a post.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor  $actor    The actor.
	 * @param Post   $post     Post.
	 * @param Post   $question Question of the post.
	 * @param string $status   New status.
	 * @param string $reason   Reason for hiding or rejecting the post; empty for none.
	 * @return bool False if someone else changed the post first.
	 */
	private function set_status( Actor $actor, Post $post, Post $question, string $status, string $reason ): bool {
		$service = Services::post_service();

		return match ( $post->base_type() ) {
			Post::QUESTION => $service->set_question_status( $actor, $post, $status, $reason ),
			Post::ANSWER   => $service->set_answer_status( $actor, $post, $question, $status, $reason ),
			default        => $service->set_comment_status( $actor, $post, $question, $this->parent_of( $post, $question ), $status, $reason ),
		};
	}

	/**
	 * Returns the parent of a comment, or its question if the parent is gone.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $post     Post.
	 * @param Post $question Question of the post.
	 * @return Post
	 */
	private function parent_of( Post $post, Post $question ): Post {
		return null === $post->parent_id ? $question : ( Services::posts()->find( $post->parent_id ) ?? $question );
	}

	/**
	 * Selects an answer of a question, or clears the selection.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor    $actor     The actor.
	 * @param Post     $question  Question.
	 * @param int|null $answer_id Answer, or null to clear the selection.
	 * @return true|WP_Error
	 */
	private function select( Actor $actor, Post $question, ?int $answer_id ): bool|WP_Error {
		if ( null !== $answer_id ) {
			$answer = Services::posts()->find( $answer_id );
			if ( null === $answer || Post::ANSWER !== $answer->type || $answer->parent_id !== $question->id ) {
				return self::invalid( 'selected_answer', __( 'This is not a visible answer of the question.', 'easyq' ) );
			}
		}

		return Services::post_service()->select_answer( $actor, $question, $answer_id );
	}

	/**
	 * Closes a question as duplicate or with a note.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor           $actor    The actor.
	 * @param Post            $question Question.
	 * @param WP_REST_Request $request  Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	private function close( Actor $actor, Post $question, WP_REST_Request $request ): bool|WP_Error {
		$duplicate_of = self::int_param( $request, 'duplicate_of' );
		$note         = trim( sanitize_textarea_field( (string) self::string_param( $request, 'note' ) ) );

		if ( null !== $duplicate_of ) {
			$original = Services::posts()->find( $duplicate_of );
			if ( null === $original || Post::QUESTION !== $original->type || $original->id === $question->id ) {
				return self::invalid( 'duplicate_of', __( 'The original question does not exist.', 'easyq' ) );
			}

			return Services::post_service()->close_as_duplicate( $actor, $question, $original->id );
		}

		if ( '' === $note ) {
			return self::invalid( 'note', __( 'Please give a reason or the original question.', 'easyq' ) );
		}

		return Services::post_service()->close_with_note( $actor, $question, $note );
	}

	/**
	 * Returns a validation error for one field.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field   Field.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	protected static function invalid( string $field, string $message ): WP_Error {
		return REST_Errors::invalid( new WP_Error( $field, $message ) );
	}
}
