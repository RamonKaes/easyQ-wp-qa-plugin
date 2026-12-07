<?php
/**
 * Question lists.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Posts;

use EasyQ\Categories\Categories;
use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Search\Basic_Search;
use EasyQ\Stats\Counts;
use EasyQ\Util\Number;
use EasyQ\Util\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Lists visible questions, sorted and filtered like the Question2Answer question lists.
 *
 * Ported from the selectspecs in Question2Answer `qa-include/db/selects.php`.
 *
 * @since 1.0.0
 */
final class Question_Query {

	/**
	 * Sort orders and the column they sort by; newer questions come first on equal values.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	private const ORDERS = array(
		'recent'  => 'created',
		'hot'     => 'hotness',
		'votes'   => 'net_votes',
		'answers' => 'answer_count',
		'views'   => 'views',
	);

	/**
	 * Lists of questions without answers, without a selected answer or without upvoted answers;
	 * their conditions are part of the query in find().
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const UNANSWERED = array( 'unanswered', 'unselected', 'unupvoted' );

	/**
	 * Largest page size.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const MAX_PER_PAGE = 100;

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
	 * Returns the available list sources.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function sources(): array {
		return array_merge( array_keys( self::ORDERS ), self::UNANSWERED );
	}

	/**
	 * Returns the posts column that filters by a category and its subcategories.
	 *
	 * Each depth has its own indexed column; the deepest level uses the category itself.
	 *
	 * @since 1.0.0
	 *
	 * @param Categories $categories  Categories.
	 * @param int        $category_id Category ID.
	 * @return string|null Column name, or null if the category does not exist.
	 * @phpstan-return literal-string|null
	 */
	public static function category_column( Categories $categories, int $category_id ): ?string {
		return match ( count( $categories->path( $category_id ) ) ) {
			0       => null,
			1       => 'category_path_1',
			2       => 'category_path_2',
			3       => 'category_path_3',
			default => 'category_id',
		};
	}

	/**
	 * Lists questions.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $args {
	 *     Query arguments.
	 *
	 *     @type string   $source      One of sources(); default `recent`.
	 *     @type int|null $category_id Only questions in this category or its subcategories.
	 *     @type string   $tag         Only questions with this tag.
	 *     @type int|null $user_id     Only questions by this user.
	 *     @type int      $favorites_of Only favorite questions of this user.
	 *     @type int      $page        Page number, starting at 1.
	 *     @type int      $per_page    Questions per page, at most MAX_PER_PAGE.
	 * }
	 * @return array{posts: Post[], total: int}
	 */
	public function find( array $args ): array {
		$source   = is_string( $args['source'] ?? null ) && in_array( $args['source'], self::sources(), true ) ? $args['source'] : 'recent';
		$per_page = Number::clamp( $args['per_page'] ?? null, 20, 1, self::MAX_PER_PAGE );
		$page     = Number::clamp( $args['page'] ?? null, 1, 1, Number::MAX_PAGE );

		$category_id = Number::int_in_range( $args['category_id'] ?? null, PHP_INT_MIN ) ?? 0;
		$column      = 'category_id';
		if ( 0 !== $category_id ) {
			$column = self::category_column( $this->categories, $category_id );
			if ( null === $column ) {
				return array(
					'posts' => array(),
					'total' => 0,
				);
			}
		}

		// Tags are stored in lower case; Question2Answer finds the tag of a page in lower case as well.
		$tag     = is_string( $args['tag'] ?? null ) ? Text::lowercase( $args['tag'] ) : '';
		$word_id = 0;
		if ( '' !== $tag ) {
			$word_ids = ( new Basic_Search() )->word_ids( array( $tag ), create: false );
			if ( ! isset( $word_ids[ $tag ] ) ) {
				return array(
					'posts' => array(),
					'total' => 0,
				);
			}
			$word_id = $word_ids[ $tag ];
		}

		$user_id      = Number::int_in_range( $args['user_id'] ?? null, PHP_INT_MIN ) ?? 0;
		$favorites_of = Number::int_in_range( $args['favorites_of'] ?? null, PHP_INT_MIN ) ?? 0;

		// The statement holds only the conditions of this list: one that is switched off inside the statement
		// keeps the database from choosing the index of the list (F-353).
		$posts      = Schema::table( 'posts' );
		$from       = '%i AS p';
		$from_args  = array( $posts );
		$where      = array();
		$where_args = array( 'Q' );
		$by_time    = ! isset( self::ORDERS[ $source ] ) || 'recent' === $source;
		$order      = match ( true ) {
			$by_time          => 'p.created DESC, p.id DESC',
			// The index of the hotness ends with the ID, as every index of InnoDB does.
			'hot' === $source => 'p.hotness DESC, p.id DESC',
			default           => 'p.' . self::ORDERS[ $source ] . ' DESC, p.created DESC, p.id DESC',
		};

		if ( in_array( $source, self::UNANSWERED, true ) ) {
			$where[] = 'p.closed_by_id IS NULL';
			$where[] = match ( $source ) {
				'unselected' => 'p.selected_child_id IS NULL',
				'unupvoted'  => 'p.answer_max_votes = 0',
				default      => 'p.answer_count = 0',
			};
		}
		if ( 0 !== $category_id ) {
			$where[] = 'p.%i = %d';
			array_push( $where_args, $column, $category_id );
		}
		if ( 0 !== $word_id && $by_time ) {
			// The questions of a tag in the order of their time are read from the index of the tags, which keeps the time for it.
			$from      = '%i AS t JOIN %i AS p ON p.id = t.post_id';
			$from_args = array( Schema::table( 'posttags' ), $posts );
			$where[]   = 't.word_id = %d';
			$order     = 't.post_created DESC, t.post_id DESC';
			array_push( $where_args, $word_id );
		} elseif ( 0 !== $word_id ) {
			$where[] = 'p.id IN (SELECT post_id FROM %i WHERE word_id = %d)';
			array_push( $where_args, Schema::table( 'posttags' ), $word_id );
		}
		if ( 0 !== $user_id ) {
			$where[] = 'p.user_id = %d';
			array_push( $where_args, $user_id );
		}
		if ( 0 !== $favorites_of ) {
			$where[] = "p.id IN (SELECT entity_id FROM %i WHERE user_id = %d AND entity_type = 'Q')";
			array_push( $where_args, Schema::table( 'userfavorites' ), $favorites_of );
		}

		$wpdb  = DB::wpdb();
		$where = implode( '', array_map( static fn ( string $condition ): string => " AND $condition", $where ) );
		$ids   = DB::int_col(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The tables, conditions and order are fixed SQL with a placeholder for every value, assembled per query as core assembles the WHERE of WP_Query; custom tables without a WordPress API.
			$wpdb->get_col( $wpdb->prepare( "SELECT p.id FROM $from WHERE p.type = %s$where ORDER BY $order LIMIT %d, %d", array_merge( $from_args, $where_args, array( ( $page - 1 ) * $per_page, $per_page ) ) ) )
		);

		// The total of a list comes from the count the site keeps, where it keeps one, as in Question2Answer
		// (`cache_qcount`, `qcount` of a category, `tagcount` of a word): counting reads every row of the list.
		$filters = ( 0 !== $category_id ? 1 : 0 ) + ( 0 !== $word_id ? 1 : 0 ) + ( 0 !== $user_id ? 1 : 0 ) + ( 0 !== $favorites_of ? 1 : 0 );
		$kept    = isset( self::ORDERS[ $source ] );
		if ( 0 === $filters ) {
			$total = Counts::get(
				// Not covered: Xdebug does not count this line; the arms below run.
				match ( $source ) {
					'unanswered' => Counts::UNANSWERED,
					'unselected' => Counts::UNSELECTED,
					'unupvoted'  => Counts::UNUPVOTED,
					default      => Counts::QUESTIONS,
				}
			);
		} elseif ( 1 === $filters && $kept && 0 !== $category_id ) {
			$total = (int) $this->categories->find( $category_id )?->question_count;
		} elseif ( 1 === $filters && $kept && 0 !== $word_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT tag_count FROM %i WHERE id = %d', Schema::table( 'words' ), $word_id ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- As above.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $from WHERE p.type = %s$where", array_merge( $from_args, $where_args ) ) );
		}

		$found = $this->posts->find_many( $ids );
		$posts = array();
		foreach ( $ids as $id ) {
			if ( isset( $found[ $id ] ) ) {
				$posts[] = $found[ $id ];
			}
		}

		return array(
			'posts' => $posts,
			'total' => $total,
		);
	}
}
