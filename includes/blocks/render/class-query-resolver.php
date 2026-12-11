<?php
/**
 * Question queries of blocks.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Blocks\Render;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Lists;
use EasyQ\Frontend\Routes;
use EasyQ\Posts\Activity_Item;
use EasyQ\Posts\Activity_Query;
use EasyQ\Posts\Post;
use EasyQ\Posts\Question_Query;
use EasyQ\Search\Search;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Util\Number;
use EasyQ\Util\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the query of a question list block, or the current page, into a list of questions.
 *
 * @since 1.0.0
 */
final class Query_Resolver {

	/**
	 * Offset of the last search result a page may start with, as `QA_MAX_LIMIT_START`.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const MAX_SEARCH_START = 19999;

	/**
	 * Sort orders of the questions page, selected with the `sort` parameter.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const SORTS = array( 'recent', 'hot', 'votes', 'answers', 'views' );

	/**
	 * Lists of the unanswered page, selected with the `by` parameter.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const UNANSWERED = array( 'unanswered', 'unselected', 'unupvoted' );

	/**
	 * Number of related questions without a page size of the block; `page_size_related_qs` of
	 * Question2Answer has the same default.
	 *
	 * @since 1.0.2
	 *
	 * @var int
	 */
	public const RELATED = 5;

	/**
	 * Sources that list activity instead of questions, with the kinds of activity they include.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string[]>
	 */
	public const ACTIVITY = array(
		'activity'        => Activity_Query::KINDS,
		'recent_qa'       => array( 'questions', 'answers' ),
		'recent_answers'  => array( 'answers' ),
		'recent_comments' => array( 'comments' ),
	);

	/**
	 * Returns the search term of the request as typed: as core keeps `s` (`get_search_query()`) and
	 * Question2Answer keeps `q`, text in angle brackets is searched for, not removed. Who prints it
	 * escapes it.
	 *
	 * @since 1.0.2
	 *
	 * @return string
	 */
	public static function search_term(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Reads the search term of the page; cleaned as a title is stored (Text::plain_text()), escaped where it is printed.
		return isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? Text::plain_text( wp_unslash( $_GET['q'] ) ) : '';
	}

	/**
	 * Lists the questions of a block and stores the result for pagination.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $query   Block query: source, category, tag, perPage, inherit.
	 * @param string       $list_id List ID.
	 * @return array{ids: list<int>, total: int, activity: list<Activity_Item|null>} Question IDs, the
	 *         number of items on all pages, and the activity shown for each item, in list order.
	 */
	public static function questions( array $query, string $list_id ): array {
		$args     = self::arguments( $query );
		$source   = is_string( $args['source'] ?? null ) ? $args['source'] : 'recent';
		$page_var = ! empty( $query['inherit'] ) ? Lists::MAIN_PAGE_VAR : 'easyq_page_' . $list_id;
		$page     = Lists::requested_page( $page_var );
		// The page size of the list, as Question2Answer has one for each of its question pages.
		$default = match ( true ) {
			isset( $args['search'] )                    => Options::get_int( 'lists', 'page_size_search' ),
			'recent_qa' === $source                     => Options::get_int( 'lists', 'page_size_home' ),
			isset( self::ACTIVITY[ $source ] )          => Options::get_int( 'lists', 'page_size_activity' ),
			'hot' === $source                           => Options::get_int( 'lists', 'page_size_hot_qs' ),
			in_array( $source, self::UNANSWERED, true ) => Options::get_int( 'lists', 'page_size_una_qs' ),
			isset( $args['tag'] )                       => Options::get_int( 'lists', 'page_size_tag_qs' ),
			default                                     => Options::get_int( 'lists', 'page_size_qs' ),
		};
		$per_page = Number::int_in_range( $query['perPage'] ?? null, 1 ) ?? $default;
		$per_page = max( 1, min( Question_Query::MAX_PER_PAGE, $per_page ) );
		$activity = array();

		if ( 'related' === $source ) {
			// One page, as the widget of Question2Answer; the number is the page size of the block.
			$question = Block_Context::router()->current()?->question();
			$ids      = null === $question ? array() : self::related( $question, Number::int_in_range( $query['perPage'] ?? null, 1 ) ?? self::RELATED );
			$total    = count( $ids );
			$page     = 1;
			$per_page = max( 1, $total );
		} elseif ( 'updates' === $source ) {
			$activity = self::updates();
			$ids      = array_map( static fn ( Activity_Item $item ): int => $item->question_id, $activity );
			$total    = count( $ids );
			$page     = 1;
			$per_page = max( 1, $total );
		} elseif ( isset( $args['search'] ) && is_string( $args['search'] ) ) {
			// A search counts its results only up to the page shown, so its last page is as far as
			// it may go; Question2Answer stops at `QA_MAX_LIMIT_START`.
			$page    = min( $page, intdiv( self::MAX_SEARCH_START, $per_page ) + 1 );
			$start   = ( $page - 1 ) * $per_page;
			$results = Services::search()->search( $args['search'], $start, $per_page + 1, Block_Context::viewer()->user_id );
			Services::search()->report( $args['search'], $start, Block_Context::viewer() );
			$ids   = array_slice( array_map( static fn ( $result ): int => $result->question_id, $results ), 0, $per_page );
			$total = $start + count( $results );
		} elseif ( isset( self::ACTIVITY[ $source ] ) ) {
			[ $activity, $total, $page ] = self::activity( $source, $args, $page, $per_page );
			$ids                         = array_map( static fn ( Activity_Item $item ): int => $item->question_id, $activity );
		} else {
			$found = Services::question_query()->find( $args + compact( 'page', 'per_page' ) );
			$ids   = array_map( static fn ( $post ): int => $post->id, $found['posts'] );
			$total = $found['total'];
		}

		Lists::store( $list_id, $ids, $total, $page, $per_page, $page_var );

		$ids = array_values( $ids );

		return array(
			'ids'      => $ids,
			'total'    => $total,
			'activity' => array() === $activity ? array_map( static fn (): ?Activity_Item => null, $ids ) : $activity,
		);
	}

	/**
	 * Lists the questions most related to a question that the viewer may see, the most related
	 * first: those that match as closely as the setting `match_related_qs` asks, as the widget
	 * of Question2Answer (`qa-include/plugins/qa-widget-related-qs.php`).
	 *
	 * @since 1.0.2
	 *
	 * @param Post $question Question.
	 * @param int  $count    Maximum number of questions.
	 * @return list<int> Question IDs.
	 */
	public static function related( Post $question, int $count ): array {
		if ( Post::QUESTION !== $question->base_type() ) {
			// Not reachable: both callers pass a question (the router's question, the block that checks the type); a second net.
			return array();
		}

		$results = Services::search()->related(
			$question->id,
			max( 1, min( Question_Query::MAX_PER_PAGE, $count ) ),
			Block_Context::viewer()->user_id,
			Search::min_score( Options::get_int( 'viewing', 'match_related_qs' ) )
		);

		return array_values( array_map( static fn ( $result ): int => $result->question_id, $results ) );
	}

	/**
	 * Returns the query arguments of a block or of the current page.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $query Block query.
	 * @return array<string, mixed>
	 */
	public static function arguments( array $query ): array {
		$route = Block_Context::router()->current();

		if ( ! empty( $query['inherit'] ) && null !== $route ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading list filters.
			$sort = isset( $_GET['sort'] ) && is_string( $_GET['sort'] ) ? sanitize_key( $_GET['sort'] ) : '';
			$by   = isset( $_GET['by'] ) && is_string( $_GET['by'] ) ? sanitize_key( $_GET['by'] ) : '';
			$q    = self::search_term();
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			// The lists of `Routes::IN_CATEGORY` are narrowed to the category of their path.
			$in = isset( Routes::IN_CATEGORY[ $route->name ] ) && null !== $route->category() ? array( 'category_id' => $route->category()->id ) : array();

			return match ( $route->name ) {
				// Recent questions and answers, as the Question2Answer start page shows them.
				'home'       => array( 'source' => 'recent_qa' ) + $in,
				'updates'    => array( 'source' => 'updates' ),
				'hot'        => array( 'source' => 'hot' ),
				'unanswered' => array( 'source' => in_array( $by, self::UNANSWERED, true ) ? $by : 'unanswered' ),
				'activity'   => array( 'source' => 'activity' ) + $in,
				'answers'    => array( 'source' => 'recent_answers' ) + $in,
				'comments'   => array( 'source' => 'recent_comments' ) + $in,
				'user'       => array(
					'source'  => match ( $route->section ) {
						'questions' => 'recent',
						'answers'   => 'recent_answers',
						default     => 'activity',
					},
					'user_id' => $route->user()?->ID,
				),
				'tag'        => array(
					'source' => 'recent',
					'tag'    => $route->tag(),
				),
				'category'   => array(
					'source'      => in_array( $sort, self::SORTS, true ) ? $sort : 'recent',
					'category_id' => $route->category()?->id,
				),
				'search'     => array( 'search' => $q ),
				default      => array( 'source' => in_array( $sort, self::SORTS, true ) ? $sort : 'recent' ),
			};
		}

		$category = Number::int_in_range( $query['category'] ?? null, 1 );
		$tag      = is_string( $query['tag'] ?? null ) && '' !== $query['tag'] ? $query['tag'] : null;
		$author   = Number::int_in_range( $query['author'] ?? null, 1 );

		// The favorites of the viewer; of nobody for visitors.
		$source       = is_string( $query['source'] ?? null ) ? $query['source'] : 'recent';
		$favorites_of = 'favorites' === $source ? ( Block_Context::viewer()->user_id ?? PHP_INT_MAX ) : null;

		return array_filter(
			array(
				'source'       => null === $favorites_of ? $source : 'recent',
				'category_id'  => $category,
				'tag'          => $tag,
				'user_id'      => $author,
				'favorites_of' => $favorites_of,
			),
			static fn ( $value ): bool => null !== $value
		);
	}

	/**
	 * Lists the updates of the viewer that they may see, as `show` asks for.
	 *
	 * @since 1.0.0
	 *
	 * @return list<Activity_Item>
	 */
	private static function updates(): array {
		$viewer = Block_Context::viewer();
		if ( null === $viewer->user_id ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a list filter.
		$show  = isset( $_GET['show'] ) && is_string( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : '';
		$items = Services::updates()->items( $viewer->user_id, 'content' !== $show, 'favorites' !== $show );

		$questions = Services::posts()->find_many( array_map( static fn ( Activity_Item $item ): int => $item->question_id, $items ) );
		// The check of each question asks for the votes of the viewer.
		Services::votes()->prime( array_keys( $questions ), $viewer->user_id );

		return array_values(
			array_filter(
				$items,
				static fn ( Activity_Item $item ): bool => isset( $questions[ $item->question_id ] ) && Services::permissions()->post_rules( $questions[ $item->question_id ], $viewer )['viewable']
			)
		);
	}

	/**
	 * Lists activity.
	 *
	 * Answers of a user are listed page by page, one item per answer, like on
	 * Question2Answer user pages; all other activity lists show the most recent
	 * items, one per question, without further pages.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $source   Activity source, see ACTIVITY.
	 * @param array<string, mixed> $args     Query arguments.
	 * @param int                  $page     Requested page.
	 * @param int                  $per_page Items per page.
	 * @return array{0: list<Activity_Item>, 1: int, 2: int} Items, total and page.
	 */
	private static function activity( string $source, array $args, int $page, int $per_page ): array {
		$query   = Services::activity_query();
		$user_id = Number::int_in_range( $args['user_id'] ?? null, PHP_INT_MIN );

		if ( 'recent_answers' === $source && null !== $user_id ) {
			$found = $query->by_user( 'answers', $user_id, $page, $per_page );
			$items = $found['items'];
			$total = $found['total'];
		} else {
			$filters = array_filter(
				array(
					'category_id' => $args['category_id'] ?? null,
					'user_id'     => $user_id,
				),
				static fn ( $value ): bool => null !== $value
			);

			$items = $query->recent( self::ACTIVITY[ $source ], $filters, $per_page );
			$total = count( $items );
			$page  = 1;
		}

		// Load all posts of the list at once; the blocks of each item read them from the cache.
		$query->posts_of( $items );

		return array( $items, $total, $page );
	}
}
