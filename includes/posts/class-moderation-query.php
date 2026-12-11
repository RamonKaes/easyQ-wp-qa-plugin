<?php
/**
 * Moderation lists.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Posts;

use EasyQ\Actor;
use EasyQ\Categories\Categories;
use EasyQ\Database\DB;
use EasyQ\Database\Row;
use EasyQ\Database\Schema;
use EasyQ\Stats\Counts;
use EasyQ\Users\Permissions;
use EasyQ\Util\IP;

defined( 'ABSPATH' ) || exit;

/**
 * Lists questions, answers and comments for moderators: all of them, or those
 * awaiting approval, flagged, hidden or closed.
 *
 * Replaces the Question2Answer pages `admin/moderate`, `admin/flagged` and
 * `admin/hidden`, and the post list of `ip/{ip}`. Posts awaiting approval and
 * hidden posts are only listed where the actor may handle them, as Question2Answer
 * checks for each post; with category levels, that is the categories where the
 * actor has a high enough level.
 *
 * @since 1.0.0
 */
final class Moderation_Query {

	/**
	 * Available views.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const VIEWS = array( 'all', 'pending', 'flagged', 'hidden', 'closed' );

	/**
	 * Post types by name, each with its states.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	public const TYPES = array(
		'question' => Post::QUESTION,
		'answer'   => Post::ANSWER,
		'comment'  => Post::COMMENT,
	);

	/**
	 * Most posts per page: the range of the screen options of core (`set_screen_options()`), which
	 * the posts screen offers. The REST API limits its own requests to 100, as core does.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const MAX_PER_PAGE = 999;

	/**
	 * Sets up the query.
	 *
	 * @since 1.0.0
	 *
	 * @param Post_Repository $posts       Post storage.
	 * @param Categories      $categories  Categories.
	 * @param Permissions     $permissions Permission checks.
	 */
	public function __construct(
		private readonly Post_Repository $posts,
		private readonly Categories $categories,
		private readonly Permissions $permissions
	) {
	}

	/**
	 * Lists posts, newest first; flagged posts with the most flags first.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor                $actor The moderator.
	 * @param array<string, mixed> $args {
	 *     Query arguments.
	 *
	 *     @type string      $view        One of VIEWS; default `all`.
	 *     @type string      $type        A key of TYPES, or empty for all types.
	 *     @type int|null    $category_id Only posts in this category or its subcategories.
	 *     @type int|null    $user_id     Only posts by this user.
	 *     @type string|null $ip          Only posts created from this IP address.
	 *     @type string      $search      Only posts whose title or text contains this.
	 *     @type string      $month       Only posts created in this month, as `YYYYMM`.
	 *     @type int         $page        Page number, starting at 1.
	 *     @type int         $per_page    Posts per page, at most MAX_PER_PAGE.
	 *     @type string      $orderby     `date`, `author` or `response`, the sortable columns of
	 *                                    core's comments list; empty for the default order.
	 *     @type string      $order       `asc` or `desc`; default `desc` for the date, `asc` otherwise.
	 * }
	 * @return array{posts: Post[], total: int}
	 */
	public function find( Actor $actor, array $args ): array {
		$wpdb     = DB::wpdb();
		$view     = self::view( $args );
		$page     = max( 1, is_int( $args['page'] ?? null ) ? $args['page'] : 1 );
		$per_page = max( 1, min( self::MAX_PER_PAGE, is_int( $args['per_page'] ?? null ) ? $args['per_page'] : 20 ) );
		$v        = $this->values( $actor, $view, $args );
		$orderby  = is_string( $args['orderby'] ?? null ) && in_array( $args['orderby'], array( 'date', 'author', 'response' ), true ) ? $args['orderby'] : '';
		$asc      = 'asc' === ( $args['order'] ?? ( 'date' === $orderby ? 'desc' : 'asc' ) );

		// The newest first, the most flagged first in the flagged view, as core lists its posts by
		// date; ordered by a column as core's comments list orders by `comment_author`,
		// `comment_post_ID` and `comment_date`, the newest first among equals.
		$order = match ( true ) {
			'date' === $orderby && $asc => 'created ASC, id ASC',
			'date' === $orderby         => 'created DESC, id DESC',
			'' !== $orderby && $asc     => 'sort_key ASC, created DESC, id DESC',
			'' !== $orderby             => 'sort_key DESC, created DESC, id DESC',
			1 === $v['flagged']         => 'flag_count DESC, created DESC, id DESC',
			default                     => 'created DESC, id DESC',
		};
		$table = Schema::table( 'posts' );
		$start = ( $page - 1 ) * $per_page;

		[ $filters, $filter_args ] = $this->filters( $v );
		/**
		 * The newest posts of each type.
		 *
		 * @var list<literal-string> $newest
		 */
		$newest = array();
		$args   = array();
		foreach ( $this->states( $v ) as $state ) {
			foreach ( $state['types'] as $type ) {
				// One type at a time: its index ends with the date, so the database reads the newest
				// posts of the type and stops; of all types at once it would sort every post.
				if ( 'author' === $orderby || 'response' === $orderby ) {
					[ $key, $key_args ] = self::sort_key( $orderby, $type );
					$newest[]           = "(SELECT p.id, p.created, p.flag_count, $key AS sort_key FROM %i AS p WHERE type = %s{$state['sql']}$filters ORDER BY $order LIMIT %d)";
					$args               = array_merge( $args, $key_args, array( $table, $type ), $state['values'], $filter_args, array( $start + $per_page ) );
					continue;
				}
				$newest[] = "(SELECT id, created, flag_count FROM %i WHERE type = %s{$state['sql']}$filters ORDER BY $order LIMIT %d)";
				$args     = array_merge( $args, array( $table, $type ), $state['values'], $filter_args, array( $start + $per_page ) );
			}
		}

		$ids = array();
		if ( array() !== $newest ) {
			$union = implode( ' UNION ALL ', $newest );
			$ids   = DB::int_col(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The conditions of states() and filters() and the order are fixed SQL with a placeholder for every value, assembled per query as core assembles the WHERE of WP_Query; custom tables without a WordPress API.
				$wpdb->get_col( $wpdb->prepare( "SELECT id FROM ( $union ) AS newest ORDER BY $order LIMIT %d, %d", array_merge( $args, array( $start, $per_page ) ) ) )
			);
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
			'total' => $this->total( $v ),
		);
	}

	/**
	 * Returns the value a post of one type is ordered by: the name of the author, as core
	 * orders by `comment_author`, or the question a post belongs to, as core orders by the
	 * post a comment replies to; a question belongs to itself.
	 *
	 * @since 1.0.2
	 *
	 * @param string $orderby `author` or `response`.
	 * @param string $type    Type of the posts.
	 * @return array{0: literal-string, 1: list<string>} SQL with placeholders, and their values.
	 */
	private static function sort_key( string $orderby, string $type ): array {
		return match ( true ) {
			'author' === $orderby           => array( "COALESCE((SELECT u.display_name FROM %i AS u WHERE u.ID = p.user_id), p.author_name, '')", array( DB::wpdb()->users ) ),
			str_starts_with( $type, 'Q' ) => array( 'p.id', array() ),
			str_starts_with( $type, 'A' ) => array( 'p.parent_id', array() ),
			// A comment on an answer belongs to the question of the answer.
			default                         => array( "(SELECT IF(LEFT(r.type, 1) = 'A', r.parent_id, r.id) FROM %i AS r WHERE r.id = p.parent_id)", array( Schema::table( 'posts' ) ) ),
		};
	}

	/**
	 * Counts the posts in each view that the actor may see, without further filters.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor The moderator.
	 * @return array<string, int> Count by view.
	 */
	public function counts( Actor $actor ): array {
		$counts = array();
		foreach ( self::VIEWS as $view ) {
			$counts[ $view ] = $this->count( $actor, $view );
		}

		return $counts;
	}

	/**
	 * Counts the posts in a view that the actor may see.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor  $actor The moderator.
	 * @param string $view  One of VIEWS.
	 * @return int
	 */
	public function count( Actor $actor, string $view ): int {
		$v = $this->values( $actor, self::view( array( 'view' => $view ) ), array() );
		// The posts awaiting approval of a moderator of every category are the queue of the site,
		// counted once and kept until a post changes (`Counts::QUEUED`), as core shares one cached
		// `wp_count_comments()` among the menu, the admin bar and the list, and Question2Answer
		// keeps `cache_queuedcount`; the menu and the admin bar ask for it on every admin page.
		if ( 'pending' === $view && '*' === $v['queued_scope'] ) {
			return Counts::get( Counts::QUEUED );
		}

		return $this->total( $v );
	}

	/**
	 * Returns the months in which posts were created, newest first.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Months as `YYYYMM`.
	 */
	public function months(): array {
		$wpdb  = DB::wpdb();
		$table = Schema::table( 'posts' );

		// The oldest and the newest post of each type are the two ends of its index.
		$ends = DB::rows(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_results( $wpdb->prepare( 'SELECT type, MIN(created) AS oldest, MAX(created) AS newest FROM %i WHERE type <> %s GROUP BY type', $table, Post::NOTE ) )
		);
		$oldest = '';
		$newest = '';
		$types  = array();
		foreach ( $ends as $row ) {
			$types[] = Row::string( $row, 'type' );
			$oldest  = '' === $oldest ? Row::string( $row, 'oldest' ) : min( $oldest, Row::string( $row, 'oldest' ) );
			$newest  = max( $newest, Row::string( $row, 'newest' ) );
		}
		if ( array() === $types ) {
			return array();
		}

		// One look into the index per month between them: is there a post? Reading the month of
		// every post, as the list of core does for its dropdown, reads every post.
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		/**
		 * One statement per month.
		 *
		 * @var list<literal-string> $looks
		 */
		$looks = array();
		$args  = array();
		$month = substr( $newest, 0, 7 ) . '-01 00:00:00';
		$last  = substr( $oldest, 0, 7 ) . '-01 00:00:00';
		while ( $month >= $last ) {
			$looks[] = "(SELECT %s AS month FROM %i WHERE type IN ($in) AND created >= %s AND created < %s LIMIT 1)";
			$args    = array_merge( $args, array( substr( $month, 0, 4 ) . substr( $month, 5, 2 ), $table ), $types, array( $month, gmdate( 'Y-m-d H:i:s', (int) strtotime( $month . ' UTC +1 month' ) ) ) );
			$month   = gmdate( 'Y-m-d H:i:s', (int) strtotime( $month . ' UTC -1 month' ) );
		}

		$union = implode( ' UNION ALL ', $looks );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One fixed statement per month with a placeholder for every value; custom tables without a WordPress API.
		$months = $wpdb->get_col( $wpdb->prepare( "SELECT month FROM ( $union ) AS months ORDER BY month DESC", $args ) );

		return array_values( array_filter( $months, static fn ( mixed $month ): bool => is_string( $month ) ) );
	}

	/**
	 * Returns the view of the query arguments.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return string One of VIEWS.
	 */
	private static function view( array $args ): string {
		return is_string( $args['view'] ?? null ) && in_array( $args['view'], self::VIEWS, true ) ? $args['view'] : 'all';
	}

	/**
	 * Counts the posts that match the conditions.
	 *
	 * Without a filter, the posts of a state that the site keeps a count of are not counted
	 * again: counting them reads each of them, and the views of the list ask on every page.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Takes the kept counts where there are some.
	 *
	 * @param array<string, int|string> $v Values of the conditions, see values().
	 * @return int
	 */
	private function total( array $v ): int {
		[ $filters, $filter_args ] = $this->filters( $v );

		$total   = 0;
		$counted = array();
		foreach ( $this->states( $v ) as $state ) {
			$kept = '' === $filters ? self::kept( $state ) : null;
			if ( null === $kept ) {
				$counted[] = $state;
			} else {
				$total += $kept;
			}
		}
		if ( array() === $counted ) {
			return $total;
		}

		/**
		 * Conditions of the states.
		 *
		 * @var list<literal-string> $branches
		 */
		$branches = array();
		$args     = array( Schema::table( 'posts' ) );
		foreach ( $counted as $state ) {
			$branches[] = '(type IN (' . implode( ',', array_fill( 0, count( $state['types'] ), '%s' ) ) . ')' . $state['sql'] . ')';
			$args       = array_merge( $args, $state['types'], $state['values'] );
		}
		$where = '(' . implode( ' OR ', $branches ) . ')' . $filters;
		$wpdb  = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The conditions of states() and filters() are fixed SQL with a placeholder for every value, assembled per query as core assembles the WHERE of WP_Query; custom tables without a WordPress API.
		return $total + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", array_merge( $args, $filter_args ) ) );
	}

	/**
	 * Returns the count the site keeps of the posts of a state, if it keeps one.
	 *
	 * @since 1.0.1
	 *
	 * @param array{name: string, types: list<string>, sql: string, values: list<int|string>, everywhere: bool} $state A state of states().
	 * @return int|null Null if the posts have to be counted.
	 */
	private static function kept( array $state ): ?int {
		if ( ! $state['everywhere'] ) {
			return null;
		}

		$names = array(
			Post::QUESTION => Counts::QUESTIONS,
			Post::ANSWER   => Counts::ANSWERS,
			Post::COMMENT  => Counts::COMMENTS,
		);

		return match ( $state['name'] ) {
			'visible' => array_sum( array_map( static fn ( string $type ): int => Counts::get( $names[ $type ] ?? '' ), $state['types'] ) ),
			'flagged' => 3 === count( $state['types'] ) ? Counts::get( Counts::FLAGGED ) : null,
			'queued'  => 3 === count( $state['types'] ) ? Counts::get( Counts::QUEUED ) : null,
			default   => null,
		};
	}

	/**
	 * Returns the states of posts a query lists, each with the types the type filter keeps and
	 * its further conditions.
	 *
	 * Only the states that apply are part of it, as core builds the query of its list of posts
	 * for the view it shows (`WP_Query::get_posts()`).
	 *
	 * @since 1.0.1
	 *
	 * @param array<string, int|string> $v Values of the conditions, see values().
	 * @return list<array{name: string, types: list<literal-string>, sql: literal-string, values: list<int|string>, everywhere: bool}>
	 */
	private function states( array $v ): array {
		$type   = (string) $v['type'];
		$states = array();
		if ( 1 === $v['visible'] && 1 === $v['flagged'] ) {
			$states[] = self::state( 'flagged', array( Post::QUESTION, Post::ANSWER, Post::COMMENT ), (string) $v['visible_scope'], $type, ' AND flag_count > 0' );
		} elseif ( 1 === $v['visible'] ) {
			$states[] = self::state( 'visible', array( Post::QUESTION, Post::ANSWER, Post::COMMENT ), (string) $v['visible_scope'], $type );
		}
		if ( 1 === $v['queued'] ) {
			$states[] = self::state( 'queued', array( 'Q_QUEUED', 'A_QUEUED', 'C_QUEUED' ), (string) $v['queued_scope'], $type );
		}
		if ( 1 === $v['hidden'] ) {
			$states[] = self::state( 'hidden', array( 'Q_HIDDEN', 'A_HIDDEN', 'C_HIDDEN' ), (string) $v['hidden_scope'], $type );
		}
		if ( 1 === $v['closed'] ) {
			$states[] = self::state( 'closed', array( Post::QUESTION ), '*', $type, ' AND closed_by_id IS NOT NULL' );
		}

		return array_values( array_filter( $states ) );
	}

	/**
	 * Returns the conditions of the filters of a query, with their values for `$wpdb->prepare()`.
	 *
	 * Each in a form an index serves: the category as the column of its depth, a month as a
	 * range of dates.
	 *
	 * @since 1.0.1
	 *
	 * @param array<string, int|string> $v Values of the conditions, see values().
	 * @return array{0: literal-string, 1: list<int|string>} SQL with placeholders, each condition led by AND, and their values.
	 */
	private function filters( array $v ): array {
		/**
		 * Conditions of the filters.
		 *
		 * @var list<literal-string> $conditions
		 */
		$conditions = array();
		$args       = array();
		if ( 0 !== $v['category'] ) {
			$column = Question_Query::category_column( $this->categories, (int) $v['category'] );
			if ( null === $column ) {
				$conditions[] = ' AND 1 = 0';
			} else {
				$conditions[] = ' AND %i = %d';
				$args[]       = $column;
				$args[]       = (int) $v['category'];
			}
		}
		if ( 0 !== $v['user'] ) {
			$conditions[] = ' AND user_id = %d';
			$args[]       = (int) $v['user'];
		}
		if ( 1 === $v['ip_set'] ) {
			$conditions[] = ' AND created_ip = %s';
			$args[]       = (string) $v['ip'];
		}
		if ( '' !== $v['search'] ) {
			$conditions[] = ' AND (title LIKE %s OR content LIKE %s)';
			$args[]       = (string) $v['like'];
			$args[]       = (string) $v['like'];
		}
		if ( '' !== $v['month'] ) {
			$start        = substr( (string) $v['month'], 0, 4 ) . '-' . substr( (string) $v['month'], 4, 2 ) . '-01 00:00:00';
			$conditions[] = ' AND created >= %s AND created < %s';
			$args[]       = $start;
			$args[]       = gmdate( 'Y-m-d H:i:s', (int) strtotime( $start . ' UTC +1 month' ) );
		}

		return array( implode( '', $conditions ), $args );
	}

	/**
	 * Returns a state of posts: its types of the kind the type filter keeps, and the condition
	 * of the categories of the scope.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Returns the types and the further conditions apart, and names the state.
	 *
	 * @param string   $name  Name of the state.
	 * @param string[] $types Types of the state.
	 * @param string   $scope Categories, see scope(); empty for none.
	 * @param string   $type  Type filter, a first letter or empty.
	 * @param string   $extra Further condition, starting with AND.
	 * @phpstan-param list<literal-string> $types
	 * @phpstan-param literal-string $extra
	 * @return array{name: string, types: list<literal-string>, sql: literal-string, values: list<int|string>, everywhere: bool}|null Null if the state matches nothing.
	 */
	private static function state( string $name, array $types, string $scope, string $type, string $extra = '' ): ?array {
		$kept = array();
		foreach ( $types as $one ) {
			if ( '' === $type || str_starts_with( $one, $type ) ) {
				$kept[] = $one;
			}
		}
		if ( array() === $kept || '' === $scope ) {
			return null;
		}

		$sql    = '';
		$values = array();
		if ( '*' !== $scope ) {
			$values = array_map( 'intval', explode( ',', $scope ) );
			$sql    = ' AND category_id IN (' . implode( ',', array_fill( 0, count( $values ), '%d' ) ) . ')';
		}

		return array(
			'name'       => $name,
			'types'      => $kept,
			'sql'        => $sql . $extra,
			'values'     => $values,
			'everywhere' => '*' === $scope,
		);
	}

	/**
	 * Returns the values of the query conditions.
	 *
	 * Each state has a switch and the categories it is limited to, as category IDs
	 * separated by commas, or `*` for all; each filter is skipped if its value is empty.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor                $actor The moderator.
	 * @param string               $view  One of VIEWS.
	 * @param array<string, mixed> $args  Filters, see find().
	 * @return array<string, int|string>
	 */
	private function values( Actor $actor, string $view, array $args ): array {
		$ip_arg  = is_string( $args['ip'] ?? null ) ? $args['ip'] : null;
		$ip      = null === $ip_arg ? null : IP::to_binary( $ip_arg );
		$search  = is_string( $args['search'] ?? null ) ? trim( $args['search'] ) : '';
		$month   = is_string( $args['month'] ?? null ) && 1 === preg_match( '/^\d{6}$/', $args['month'] ) ? $args['month'] : '';
		$type    = is_string( $args['type'] ?? null ) ? ( self::TYPES[ $args['type'] ] ?? '' ) : '';
		$flagged = 'flagged' === $view;

		return array(
			// Visible posts: all of them, or the flagged ones where the actor may hide them.
			'visible'       => 'all' === $view || $flagged ? 1 : 0,
			'flagged'       => $flagged ? 1 : 0,
			'visible_scope' => $flagged ? $this->scope( $actor, array( 'permit_hide_show' ) ) : '*',
			'queued'        => 'all' === $view || 'pending' === $view ? 1 : 0,
			'queued_scope'  => $this->scope( $actor, array( 'permit_moderate' ) ),
			'hidden'        => 'all' === $view || 'hidden' === $view ? 1 : 0,
			'hidden_scope'  => $this->scope( $actor, array( 'permit_hide_show', 'permit_delete_hidden' ) ),
			'closed'        => 'closed' === $view ? 1 : 0,
			'type'          => $type,
			'category'      => is_int( $args['category_id'] ?? null ) ? $args['category_id'] : 0,
			'user'          => is_int( $args['user_id'] ?? null ) ? $args['user_id'] : 0,
			// An IP address that cannot be stored matches nothing.
			'ip_set'        => null === $ip_arg ? 0 : 1,
			'ip'            => (string) $ip,
			'search'        => $search,
			'like'          => '%' . DB::wpdb()->esc_like( $search ) . '%',
			'month'         => $month,
		);
	}

	/**
	 * Returns where an actor may act on posts with one of several permissions.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor    $actor   The actor.
	 * @param string[] $options Permission settings; any of them suffices.
	 * @return string `*` for everywhere; otherwise the IDs of the categories and their subcategories, separated by commas, possibly none.
	 */
	private function scope( Actor $actor, array $options ): string {
		$category_ids = array();
		foreach ( $options as $option ) {
			$scope = $this->permissions->category_scope( $option, $actor );
			if ( null === $scope ) {
				return '*';
			}
			foreach ( $scope as $category_id ) {
				$category_ids = array_merge( $category_ids, $this->categories->subtree_ids( $category_id ) );
			}
		}

		return implode( ',', array_unique( $category_ids ) );
	}
}
