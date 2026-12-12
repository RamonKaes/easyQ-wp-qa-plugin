<?php
/**
 * Activity lists.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Posts;

use EasyQ\Categories\Categories;
use EasyQ\Database\DB;
use EasyQ\Database\Row;
use EasyQ\Database\Schema;
use EasyQ\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Lists recent questions, answers, comments and changes, like the Question2Answer
 * activity, answers and comments pages and the activity sections of user profiles.
 *
 * Ported from the selectspecs in Question2Answer `qa-include/db/selects.php` and
 * `qa_any_sort_and_dedupe()` in `qa-include/app/format.php`.
 *
 * @since 1.0.0
 */
final class Activity_Query {

	/**
	 * Kinds of activity.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const KINDS = array( 'questions', 'answers', 'comments', 'edits' );

	/**
	 * Events of the same post part that are this close (in seconds) count as one.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private const CLOSE_EVENTS = 300;

	/**
	 * Sets up the query.
	 *
	 * @since 1.0.0
	 *
	 * @param Post_Repository $posts      Post storage.
	 * @param Categories      $categories Categories.
	 */
	public function __construct(
		private readonly Post_Repository $posts,
		private readonly Categories $categories
	) {
	}

	/**
	 * Lists the most recent activity, one item per question.
	 *
	 * @since 1.0.0
	 *
	 * @param string[]             $kinds   Kinds of activity to include, see KINDS.
	 * @param array<string, mixed> $filters Optional `category_id` and `user_id`.
	 * @param int                  $count   Maximum number of items.
	 * @return list<Activity_Item> Newest first.
	 */
	public function recent( array $kinds, array $filters, int $count ): array {
		$count = max( 1, min( Question_Query::MAX_PER_PAGE, $count ) );
		$items = array();

		foreach ( array_intersect( self::KINDS, $kinds ) as $kind ) {
			$items = array_merge( $items, $this->select( $kind, $filters, 0, $count ) );
		}

		return array_slice( self::sort_and_dedupe( $items ), 0, $count );
	}

	/**
	 * Lists answers or comments of a user page by page, one item per post.
	 *
	 * @since 1.0.0
	 *
	 * @param string $kind     `questions`, `answers` or `comments`.
	 * @param int    $user_id  Author.
	 * @param int    $page     Page number, starting at 1.
	 * @param int    $per_page Items per page.
	 * @return array{items: list<Activity_Item>, total: int}
	 */
	public function by_user( string $kind, int $user_id, int $page, int $per_page ): array {
		if ( ! in_array( $kind, array( 'questions', 'answers', 'comments' ), true ) ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}

		$per_page = max( 1, min( Question_Query::MAX_PER_PAGE, $per_page ) );
		$filters  = array( 'user_id' => $user_id );

		return array(
			'items' => $this->select( $kind, $filters, ( max( 1, $page ) - 1 ) * $per_page, $per_page ),
			// The answers of a user under shown questions are a count the points keep (F-364).
			'total' => 'answers' === $kind ? Services::points()->answers_shown( $user_id ) : $this->count( $kind, $filters ),
		);
	}

	/**
	 * Sorts items newest first and keeps one item per question.
	 *
	 * Creating a post and editing it shortly after by the same user shows as the creation.
	 *
	 * @since 1.0.0
	 *
	 * @param Activity_Item[] $items Items.
	 * @return list<Activity_Item>
	 */
	public static function sort_and_dedupe( array $items ): array {
		usort( $items, static fn ( Activity_Item $a, Activity_Item $b ): int => array( $b->time, $b->post_id ) <=> array( $a->time, $a->post_id ) );

		$kept = array();
		foreach ( $items as $item ) {
			$later = $kept[ $item->question_id ] ?? null;
			if ( null === $later ) {
				$kept[ $item->question_id ] = $item;
				continue;
			}

			$close      = abs( strtotime( $later->time ) - strtotime( $item->time ) ) < self::CLOSE_EVENTS;
			$later_edit = null !== $later->update_type && null === $item->update_type
				&& $later->base_type === $item->base_type && $later->user_id === $item->user_id;

			if ( $close && $later_edit ) {
				$kept[ $item->question_id ] = $item;
			}
		}

		return array_values( $kept );
	}

	/**
	 * Selects activity of one kind. Only visible posts of visible questions are included.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $kind    Kind of activity, see KINDS.
	 * @param array<string, mixed> $filters Optional `category_id` and `user_id`.
	 * @param int                  $offset  Rows to skip.
	 * @param int                  $limit   Maximum number of rows.
	 * @return list<Activity_Item>
	 */
	private function select( string $kind, array $filters, int $offset, int $limit ): array {
		$values = $this->filter_values( $filters );
		if ( null === $values ) {
			return array();
		}

		[ $from, $tables, $where, $args, $order ] = $this->statement( $kind, $values );

		$fields = match ( $kind ) {
			'questions' => 'q.id AS post_id, q.id AS question_id, q.type, q.created AS time, NULL AS update_type, q.user_id',
			'edits'     => 'p.id AS post_id, q.id AS question_id, p.type, p.updated AS time, p.update_type, p.last_user_id AS user_id',
			default     => 'p.id AS post_id, q.id AS question_id, p.type, p.created AS time, NULL AS update_type, p.user_id',
		};

		// The statement reads the parent and the question of each post by its primary key, as Question2Answer joins
		// the newest answers to their questions (`qa_db_recent_a_qs_selectspec()`). With the forced index a scan of
		// the questions counts as very expensive, so the posts of the kind come first and their newest, through the
		// index of the order or of the filter, end the read after the rows of one page. Left to the statistics InnoDB
		// samples, the optimizer read every visible question first, or into a join buffer, and sorted the whole join
		// (F-494). The index of the posts of the kind stays its choice, so a filter by category or user keeps its own.
		$wpdb = DB::wpdb();
		$rows = DB::rows(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The fields, tables, conditions and order are fixed SQL with a placeholder for every value, assembled per query as core assembles the WHERE of WP_Query; custom tables without a WordPress API.
			$wpdb->get_results( $wpdb->prepare( "SELECT $fields FROM $from WHERE q.type = %s$where ORDER BY $order LIMIT %d, %d", array_merge( $tables, array( 'Q' ), $args, array( $offset, $limit ) ) ) )
		);

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = new Activity_Item(
				Row::int( $row, 'question_id' ),
				Row::int( $row, 'post_id' ),
				substr( Row::string( $row, 'type' ), 0, 1 ),
				Row::string( $row, 'time' ),
				Row::nullable_string( $row, 'update_type' ),
				Row::nullable_int( $row, 'user_id' )
			);
		}

		return $items;
	}

	/**
	 * Counts activity of one kind, like select().
	 *
	 * @since 1.0.0
	 *
	 * @param string               $kind    Kind of activity, see KINDS.
	 * @param array<string, mixed> $filters Optional `category_id` and `user_id`.
	 * @return int
	 */
	private function count( string $kind, array $filters ): int {
		$values = $this->filter_values( $filters );
		if ( null === $values ) {
			// Not reachable today: by_user() is called for answers only (Query_Resolver), and their total is a count the points keep.
			return 0;
		}

		[ $from, $tables, $where, $args ] = $this->statement( $kind, $values );

		$wpdb = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- As in select().
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $from WHERE q.type = %s$where", array_merge( $tables, array( 'Q' ), $args ) ) );

		return (int) $count;
	}

	/**
	 * Returns the parts of the statement of one kind of activity.
	 *
	 * The statement holds only the conditions that apply: a filter that is switched off inside the statement
	 * keeps the database from reading the newest posts through their index (F-354). Each order is one an index
	 * of the posts table ends with, so the first page costs the rows it shows.
	 *
	 * @since 1.0.1
	 *
	 * @param string                           $kind   Kind of activity, see KINDS.
	 * @param array{0: int, 1: string, 2: int} $values Category ID, its posts column and user ID, see filter_values().
	 * @return array{0: literal-string, 1: string[], 2: literal-string, 3: array<int, int|string>, 4: literal-string} Tables with a placeholder
	 *               for each, their names, further conditions with their values, and the order.
	 */
	private function statement( string $kind, array $values ): array {
		[ $category_id, $column, $user_id ] = $values;

		$posts                                    = Schema::table( 'posts' );
		[ $from, $tables, $where, $order, $user ] = match ( $kind ) {
			'questions' => array( '%i AS q', 1, '', 'q.created DESC, q.id DESC', 'q.user_id' ),
			'answers'   => array( '%i AS p JOIN %i AS q FORCE INDEX (PRIMARY) ON q.id = p.parent_id', 2, " AND p.type = 'A'", 'p.created DESC, p.id DESC', 'p.user_id' ),
			'comments'  => array( "%i AS p JOIN %i AS parent FORCE INDEX (PRIMARY) ON parent.id = p.parent_id JOIN %i AS q FORCE INDEX (PRIMARY) ON q.id = IF(parent.type = 'Q', parent.id, parent.parent_id)", 3, " AND p.type = 'C' AND parent.type IN ('Q', 'A')", 'p.created DESC, p.id DESC', 'p.user_id' ),
			// The index of the time of the change goes on with the type and ends with the ID.
			default     => array( "%i AS p LEFT JOIN %i AS parent FORCE INDEX (PRIMARY) ON parent.id = p.parent_id JOIN %i AS q FORCE INDEX (PRIMARY) ON q.id = IF(p.type = 'Q', p.id, IF(parent.type = 'Q', parent.id, parent.parent_id))", 3, " AND p.updated IS NOT NULL AND p.type IN ('Q', 'A', 'C') AND (p.type = 'Q' OR parent.type IN ('Q', 'A'))", 'p.updated DESC, p.type DESC, p.id DESC', 'p.last_user_id' ),
		};

		$args = array();
		if ( 0 !== $category_id ) {
			// A question is its own post; the other kinds carry the category of their question.
			$where .= 'questions' === $kind ? ' AND q.%i = %d' : ' AND p.%i = %d';
			array_push( $args, $column, $category_id );
		}
		if ( 0 !== $user_id ) {
			$where .= " AND $user = %d";
			$args[] = $user_id;
		}

		return array( $from, array_fill( 0, $tables, $posts ), $where, $args, $order );
	}

	/**
	 * Returns the values of the filters for the queries: category ID, its posts column and user
	 * ID, with 0 for no filter.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $filters Optional `category_id` and `user_id`.
	 * @return array{0: int, 1: string, 2: int}|null Null if the category does not exist, so nothing matches.
	 */
	private function filter_values( array $filters ): ?array {
		$category_id = is_numeric( $filters['category_id'] ?? null ) ? (int) $filters['category_id'] : 0;
		$column      = 0 === $category_id ? 'category_id' : Question_Query::category_column( $this->categories, $category_id );
		if ( null === $column ) {
			return null;
		}

		return array( $category_id, $column, is_numeric( $filters['user_id'] ?? null ) ? (int) $filters['user_id'] : 0 );
	}

	/**
	 * Loads the questions and posts of activity items.
	 *
	 * @since 1.0.0
	 *
	 * @param Activity_Item[] $items Items.
	 * @return array<int, Post> Posts keyed by ID.
	 */
	public function posts_of( array $items ): array {
		$ids = array();
		foreach ( $items as $item ) {
			$ids[] = $item->question_id;
			$ids[] = $item->post_id;
		}

		return $this->posts->find_many( array_values( array_unique( $ids ) ) );
	}
}
