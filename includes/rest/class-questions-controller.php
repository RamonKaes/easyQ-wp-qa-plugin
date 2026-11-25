<?php
/**
 * REST endpoints for questions.
 *
 * @package easyQ
 * @since 0.1.0
 */

namespace EasyQ\REST;

use EasyQ\Blocks\Render\Query_Resolver;
use EasyQ\Limits\Limits;
use EasyQ\Posts\Duplicates;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\Posts\Question_Query;
use EasyQ\Search\Search;
use EasyQ\Search\Search_Result;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Util\Text;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, creates, reads and edits questions; finds similar questions for the ask form.
 *
 * Routes:
 *
 * - `GET  /easyq/v1/questions`
 * - `POST /easyq/v1/questions`
 * - `GET  /easyq/v1/questions/similar`
 * - `GET  /easyq/v1/questions/{id}`
 * - `PUT  /easyq/v1/questions/{id}`
 *
 * @since 0.1.0
 */
final class Questions_Controller extends Controller {

	/**
	 * Route base.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	protected $rest_base = 'questions';

	/**
	 * Registers the routes.
	 *
	 * @since 0.1.0
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => $this->question_args( is_new: true ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . $this->rest_base . '/similar',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_similar' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->read_args() + array(
						'title' => array(
							'description' => __( 'Title of the question being asked.', 'easyq' ),
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_similar_schema' ),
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
					'args'                => array(
						'context' => $this->get_context_param( array( 'default' => 'view' ) ),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => $this->question_args( is_new: false ) + array(
						'silent' => array(
							'description' => __( 'Whether to hide that the question was edited.', 'easyq' ),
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
	 * Checks whether the request may list questions.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ): bool|WP_Error {
		return $this->edit_context_error( $request, $this->actor() ) ?? $this->check_view( 'permit_view_q_page', $this->actor() );
	}

	/**
	 * Lists questions.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ): WP_REST_Response|WP_Error {
		$per_page = self::int_param( $request, 'per_page' ) ?? 20;
		$search   = trim( (string) self::string_param( $request, 'search' ) );
		if ( '' !== $search ) {
			// As the search page: the results up to the page shown, and the search stops at `MAX_SEARCH_START`.
			$start   = min( ( max( 1, self::int_param( $request, 'page' ) ?? 1 ) - 1 ) * $per_page, Query_Resolver::MAX_SEARCH_START );
			$results = Services::search()->search( $search, $start, $per_page + 1, get_current_user_id() > 0 ? get_current_user_id() : null );
			$ids     = array_slice( array_map( static fn ( Search_Result $result ): int => $result->question_id, $results ), 0, $per_page );
			$found   = Services::posts()->find_many( $ids );
			$posts   = array_values( array_filter( array_map( static fn ( int $id ): ?Post => $found[ $id ] ?? null, $ids ) ) );

			return $this->paginated( $this->collection( $posts, $request ), $start + count( $results ), $per_page, $request );
		}
		$source = self::string_param( $request, 'source' );
		// The favorites of the current user, as the favorites page lists them; of nobody for visitors.
		$favorites = 'favorites' === $source;
		$result    = Services::question_query()->find(
			array(
				'source'       => $favorites ? 'recent' : $source,
				'category_id'  => self::int_param( $request, 'category' ),
				'tag'          => self::string_param( $request, 'tag' ),
				'user_id'      => self::int_param( $request, 'author' ),
				'favorites_of' => $favorites ? ( get_current_user_id() > 0 ? get_current_user_id() : PHP_INT_MAX ) : null,
				'page'         => self::int_param( $request, 'page' ),
				'per_page'     => $per_page,
			)
		);

		return $this->paginated( $this->collection( $result['posts'], $request ), $result['total'], $per_page, $request );
	}

	/**
	 * Checks whether the request may read the question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ): bool|WP_Error {
		return $this->read_permissions_check( $request, 'id', Post::QUESTION );
	}

	/**
	 * Returns a question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ): WP_REST_Response|WP_Error {
		$actor    = $this->actor();
		$question = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, Post::QUESTION );
		if ( $question instanceof WP_Error ) {
			return $question;
		}
		$context = $this->edit_context_error( $request, $actor, $question );
		if ( null !== $context ) {
			return $context;
		}

		return $this->respond_with_post( $question, $actor, $request, Services::posts()->children( $question->id ) );
	}

	/**
	 * Checks whether the request may ask a question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ): bool|WP_Error {
		return $this->check( 'permit_post_q', $this->actor(), null, Limits::QUESTIONS );
	}

	/**
	 * Asks a question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ): WP_REST_Response|WP_Error {
		$input       = Post_Input::content( $request, Post::QUESTION );
		$title       = Text::plain_text( (string) self::string_param( $request, 'title' ) );
		$tags        = Post_Input::uses_tags() ? Post_Input::tags( $request->get_param( 'tags' ) ) : array();
		$category_id = Post_Input::uses_categories() ? self::int_param( $request, 'category' ) : null;

		$fields = array(
			'title'   => $title,
			'content' => $input['content'],
			'format'  => $input['format'],
		);
		if ( Post_Input::uses_tags() ) {
			$fields['tags'] = $tags;
		}

		$errors = Services::validator()->validate_question( Post_Input::validation_fields( $request, $fields ) );
		if ( Post_Input::uses_categories() ) {
			$errors->merge_from( Services::categories()->check_choice( $category_id ) ?? new WP_Error() );
		}
		if ( $errors->has_errors() ) {
			return REST_Errors::invalid( $errors );
		}

		$actor  = $this->actor();
		$follow = null;
		$answer = self::int_param( $request, 'follow' );
		if ( null !== $answer ) {
			$follow = Services::posts()->find( $answer );
			if ( null === $follow || ! Services::permissions()->post_rules( $follow, $actor )['followable'] ) {
				return REST_Errors::invalid( new WP_Error( 'follow', __( 'Questions can only follow on from visible answers.', 'easyq' ) ) );
			}
		}

		$queued = null !== Services::permissions()->moderation_reason( $actor, category_ids: Services::categories()->path_ids( $category_id ) );
		$author = Post_Input::author( $actor, $request );
		$extra  = Post_Input::extra( $request );

		$id = Duplicates::create(
			$author['actor'],
			Post::QUESTION,
			null,
			$title,
			$input['content'],
			$input['format'],
			fn (): int => Services::post_service()->create_question(
				$author['actor'],
				$title,
				$input['content'],
				$input['format'],
				$tags,
				$category_id,
				$author['notify'],
				$author['name'],
				$follow,
				$queued,
				$extra
			)
		);
		if ( $id instanceof WP_Error ) {
			return $id;
		}

		return $this->created( $id, $author['actor'], $queued, $request );
	}

	/**
	 * Checks whether the request may edit a question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function update_item_permissions_check( $request ): bool|WP_Error {
		$actor    = $this->actor();
		$question = $this->visible_post( (int) self::int_param( $request, 'id' ), $actor, Post::QUESTION );
		if ( $question instanceof WP_Error ) {
			return $question;
		}

		return $this->check_edit( $question, $actor, $request, array( 'tags', 'category' ) );
	}

	/**
	 * Edits a question.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ): WP_REST_Response|WP_Error {
		$actor    = $this->actor();
		$question = Services::posts()->find( (int) self::int_param( $request, 'id' ) );
		if ( null === $question ) {
			// Not covered: the permission check found the post; this guards its deletion in between.
			return REST_Errors::not_found();
		}

		$input   = Post_Input::edited( $request, $question );
		$title   = $request->has_param( 'title' ) ? Text::plain_text( (string) self::string_param( $request, 'title' ) ) : (string) $question->title;
		$content = $input['content'];
		$format  = $input['format'];
		$tags    = $request->has_param( 'tags' ) && Post_Input::uses_tags() ? Post_Input::tags( $request->get_param( 'tags' ) ) : $question->tag_list();

		$fields = array();
		if ( $request->has_param( 'title' ) ) {
			$fields['title'] = $title;
		}
		if ( $request->has_param( 'content' ) || $request->has_param( 'format' ) ) {
			$fields['content'] = $content;
			$fields['format']  = $format;
		}
		if ( $request->has_param( 'tags' ) ) {
			$fields['tags'] = $tags;
		}

		$errors      = Services::validator()->validate_question( Post_Input::validation_fields( $request, $fields ), is_new: false );
		$category_id = $question->category_id;
		if ( $request->has_param( 'category' ) && Post_Input::uses_categories() ) {
			$category_id = self::int_param( $request, 'category' );
			$errors->merge_from( Services::categories()->check_choice( $category_id, $question ) ?? new WP_Error() );
		}
		if ( $errors->has_errors() ) {
			return REST_Errors::invalid( $errors );
		}

		$silent = self::bool_param( $request, 'silent' );
		// The level for the category the question ends up in, as Question2Answer takes it.
		$remoderate = Options::get_bool( 'spam', 'moderate_edited_again' ) && null !== Services::permissions()->moderation_reason( $actor, category_ids: Services::categories()->path_ids( $category_id ) );
		$notify     = $request->has_param( 'notify' ) ? Post_Input::author( $actor, $request )['notify'] : $question->notify;

		if ( ! Services::post_service()->edit_question( $actor, $question, $title, $content, $format, $tags, $notify, Post_Input::edited_name( $request, $question, $actor ), $remoderate, $silent, Post_Input::extra( $request ) ) ) {
			return Post_Service::conflict();
		}

		if ( $category_id !== $question->category_id ) {
			$edited = Services::posts()->find( $question->id );
			if ( null === $edited || ! Services::post_service()->set_category( $actor, $edited, $category_id, $silent ) ) {
				return Post_Service::conflict();
			}
		}

		$updated = Services::posts()->find( $question->id );
		$request->set_param( 'context', 'edit' );

		return null === $updated ? REST_Errors::not_found() : $this->respond_with_post( $updated, $actor, $request );
	}

	/**
	 * Finds questions similar to a title and suggests tags, for the ask form.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_similar( $request ): WP_REST_Response {
		$title        = (string) self::string_param( $request, 'title' );
		$check        = Options::get_bool( 'posting', 'do_ask_check_qs' );
		$example_tags = Post_Input::uses_tags() && Options::get_bool( 'posting', 'do_example_tags' );
		$questions    = array();
		$tags         = array();

		if ( ( $check || $example_tags ) && '' !== trim( $title ) ) {
			$count = max( $example_tags ? 500 : 0, $check ? Options::get_int( 'posting', 'page_size_ask_check_qs' ) : 0 );
			// Through the search service: only results, and only questions the user may see.
			$results = Services::search()->search( $title, 0, $count, $this->actor()->user_id );
			$posts   = Services::posts()->find_many( array_map( static fn ( $result ): int => $result->question_id, $results ) );

			if ( $example_tags ) {
				// Weigh the tags of related questions by how well the questions match.
				$weights = array();
				foreach ( $results as $result ) {
					foreach ( isset( $posts[ $result->question_id ] ) ? $posts[ $result->question_id ]->tag_list() : array() as $tag ) {
						$weights[ $tag ] = ( $weights[ $tag ] ?? 0 ) + exp( $result->score );
					}
				}
				arsort( $weights, SORT_NUMERIC );

				$min_weight = exp( Search::min_score( Options::get_int( 'posting', 'match_example_tags' ) ) );
				foreach ( $weights as $tag => $weight ) {
					if ( $weight < $min_weight || count( $tags ) >= Options::get_int( 'posting', 'page_size_ask_tags' ) ) {
						break;
					}
					$tags[] = (string) $tag;
				}
			}

			if ( $check ) {
				$min_score = Search::min_score( Options::get_int( 'posting', 'match_ask_check_qs' ) );
				$similar   = array();

				foreach ( array_slice( $results, 0, Options::get_int( 'posting', 'page_size_ask_check_qs' ) ) as $result ) {
					if ( $result->score < $min_score ) {
						break;
					}
					if ( isset( $posts[ $result->question_id ] ) ) {
						$similar[] = $posts[ $result->question_id ];
					}
				}

				$questions = $this->collection( $similar, $request );
			}
		}

		return new WP_REST_Response(
			array(
				'questions' => $questions,
				'tags'      => $tags,
			)
		);
	}

	/**
	 * Returns the arguments for listing questions.
	 *
	 * @since 0.1.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_collection_params(): array {
		return $this->read_args() + array(
			'source'   => array(
				'description' => __( 'Which questions to list and how to sort them; `favorites` lists the favorites of the current user.', 'easyq' ),
				'type'        => 'string',
				'enum'        => array_merge( Question_Query::sources(), array( 'favorites' ) ),
				'default'     => 'recent',
			),
			'category' => array(
				'description' => __( 'Only questions in this category and its subcategories.', 'easyq' ),
				'type'        => 'integer',
			),
			'tag'      => array(
				'description' => __( 'Only questions with this tag.', 'easyq' ),
				'type'        => 'string',
			),
			'author'   => array(
				'description' => __( 'Only questions by this user.', 'easyq' ),
				'type'        => 'integer',
			),
			'search'   => array(
				'description' => __( 'Only questions that match these words, best match first, as the search page finds them.', 'easyq' ),
				'type'        => 'string',
			),
		) + $this->pagination_args( Options::get_int( 'lists', 'page_size_qs' ) );
	}

	/**
	 * Builds the schema of a question.
	 *
	 * @since 0.1.0
	 *
	 * @return array<string, mixed>
	 */
	protected function item_schema(): array {
		return Post_Schema::get( 'question' );
	}

	/**
	 * Returns the schema of the response with similar questions.
	 *
	 * @since 0.1.0
	 *
	 * @return array<string, mixed>
	 */
	public function get_similar_schema(): array {
		return Schemas::similar();
	}

	/**
	 * Returns the arguments of new and edited questions.
	 *
	 * @since 0.1.0
	 *
	 * @param bool $is_new Whether the question is new.
	 * @return array<string, array<string, mixed>>
	 */
	private function question_args( bool $is_new ): array {
		$args = array(
			'title'    => array(
				'description'       => __( 'Title of the question.', 'easyq' ),
				'type'              => 'string',
				'required'          => $is_new,
				'validate_callback' => array( Post_Input::class, 'validate_text' ),
			),
			'tags'     => array(
				'description' => __( 'Tags, as an array or as text entered by a user.', 'easyq' ),
				'type'        => array( 'array', 'string' ),
				'items'       => array( 'type' => 'string' ),
			),
			'category' => array(
				'description' => __( 'Category ID.', 'easyq' ),
				'type'        => array( 'integer', 'null' ),
			),
			'extra'    => array(
				'description' => __( 'Value of the extra question field.', 'easyq' ),
				'type'        => 'string',
			),
		) + ( $is_new ? Post_Input::content_args( required: false ) : Post_Input::edit_args() );

		if ( $is_new ) {
			$args['follow'] = array(
				'description' => __( 'Answer the new question follows on from.', 'easyq' ),
				'type'        => 'integer',
			);
		}

		return $args;
	}

	/**
	 * Returns the response for a new post.
	 *
	 * @since 0.1.0
	 *
	 * @param int             $id      Post ID, 0 on failure.
	 * @param \EasyQ\Actor    $actor   Author.
	 * @param bool            $queued  Whether the post waits for moderation.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	private function created( int $id, \EasyQ\Actor $actor, bool $queued, WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = 0 === $id ? null : Services::posts()->find( $id );
		if ( null === $post ) {
			// The database refused the post (Failed_Insert_Test).
			return new WP_Error( 'easyq_not_created', __( 'The question could not be saved.', 'easyq' ), array( 'status' => 500 ) );
		}

		return $this->created_post( $post, $actor, $queued, $this->rest_base . '/' . $id, $request );
	}
}
