<?php
/**
 * User points.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Points;

use EasyQ\Database\DB;
use EasyQ\Database\Row;
use EasyQ\Database\Schema;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Stats\Counts;

defined( 'ABSPATH' ) || exit;

/**
 * Calculates the statistics and points of users.
 *
 * Every statistic column of the userpoints table has a formula and a points
 * multiplier. The points column is the base points plus the sum of all columns
 * times their multiplier, plus the bonus set by an administrator.
 *
 * Ported from Question2Answer `qa-include/db/points.php`. Question2Answer builds
 * one statement with MySQL user variables; easyQ runs one prepared query per
 * column, because assigning user variables in expressions is deprecated in MySQL 8.
 *
 * @since 1.0.0
 */
final class Points {

	/**
	 * Smallest bonus: the lowest value of the `bonus` column (`int(11)`).
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const MIN_BONUS = -2147483648;

	/**
	 * Largest bonus: the highest value of the `bonus` column (`int(11)`).
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const MAX_BONUS = 2147483647;


	/**
	 * Points of users loaded during the current request, keyed by user ID.
	 *
	 * Pages show the points of the same authors many times. Every write forgets them.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, int>
	 */
	private array $loaded = array();

	/**
	 * Whether the users loaded during the current request have a row of points, keyed by user ID.
	 *
	 * Only an action in the Q&A area writes the row; see `User_Query::shown_ids()`.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, bool>
	 */
	private array $has_row = array();

	/**
	 * Statistic column: questions the user asked.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const QUESTIONS = 'questions';

	/**
	 * Statistic column: answers the user wrote.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWERS = 'answers';

	/**
	 * Statistic column: comments the user wrote.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COMMENTS = 'comments';

	/**
	 * Statistic column: best answers the user selected for own questions.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const SELECTIONS = 'selections';

	/**
	 * Statistic column: answers of the user selected as best answer.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWERS_SELECTED = 'answers_selected';

	/**
	 * Statistic column: upvotes the user gave to questions.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const QUESTION_UPVOTES = 'question_upvotes';

	/**
	 * Statistic column: downvotes the user gave to questions.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const QUESTION_DOWNVOTES = 'question_downvotes';

	/**
	 * Statistic column: upvotes the user gave to answers.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWER_UPVOTES = 'answer_upvotes';

	/**
	 * Statistic column: downvotes the user gave to answers.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWER_DOWNVOTES = 'answer_downvotes';

	/**
	 * Statistic column: upvotes the user gave to comments.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COMMENT_UPVOTES = 'comment_upvotes';

	/**
	 * Statistic column: downvotes the user gave to comments.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COMMENT_DOWNVOTES = 'comment_downvotes';

	/**
	 * Statistic column: net votes the questions of the user received.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const QUESTION_VOTE_POINTS = 'question_vote_points';

	/**
	 * Statistic column: net votes the answers of the user received.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWER_VOTE_POINTS = 'answer_vote_points';

	/**
	 * Statistic column: net votes the comments of the user received.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COMMENT_VOTE_POINTS = 'comment_vote_points';

	/**
	 * Statistic column: upvotes the posts of the user received.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const UPVOTES_RECEIVED = 'upvotes_received';

	/**
	 * Statistic column: downvotes the posts of the user received.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const DOWNVOTES_RECEIVED = 'downvotes_received';

	/**
	 * Column: the answers of the user under a question that is shown, which is what the
	 * list of their answers holds. A count, not a statistic of the points: it has no
	 * multiplier, and a question that is hidden takes the answers under it out of it.
	 *
	 * @since 1.0.1
	 *
	 * @var string
	 */
	public const ANSWERS_SHOWN = 'answers_shown';

	/**
	 * Settings that change how votes on each kind of post count, by the prefix of the vote points.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string> Post type by prefix.
	 */
	private const VOTE_PREFIXES = array(
		'q' => 'Q',
		'a' => 'A',
		'c' => 'C',
	);

	/**
	 * Recalculates the points of all users when the points settings change.
	 *
	 * The hooks use the current service, whose loaded points must be forgotten.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$option = Options::option_name( 'points' );

		add_action( "update_option_{$option}", array( self::class, 'settings_updated' ), 10, 2 );
		add_action( "add_option_{$option}", array( self::class, 'settings_added' ), 10, 2 );
	}

	/**
	 * Follows a change of the points settings.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $old   Settings before the change.
	 * @param mixed $value Settings after the change.
	 */
	public static function settings_updated( mixed $old, mixed $value ): void {
		Services::points()->apply_settings( is_array( $old ) ? $old : array(), is_array( $value ) ? $value : array() );
	}

	/**
	 * Follows the first save of the points settings.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Saved settings.
	 */
	public static function settings_added( string $name, mixed $value ): void {
		unset( $name );
		Services::points()->apply_settings( Options::defaults()['points'], is_array( $value ) ? $value : array() );
	}

	/**
	 * Recalculates the points of all users after the points settings changed.
	 *
	 * Question2Answer asks for a separate recalculation; here the stored points
	 * follow the settings right away, with one statement for each changed part.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $old   Settings before the change.
	 * @param array<mixed> $value Settings after the change.
	 * @return bool Whether anything was recalculated.
	 */
	public function apply_settings( array $old, array $value ): bool {
		$changed = self::changed_settings( $old, $value );
		if ( array() === $changed ) {
			return false;
		}

		foreach ( self::VOTE_PREFIXES as $prefix => $type ) {
			$keys = array( "points_per_{$prefix}_voted_up", "points_per_{$prefix}_voted_down", "points_{$prefix}_voted_max_gain", "points_{$prefix}_voted_max_loss" );
			if ( array() !== array_intersect( $keys, $changed ) ) {
				$this->recalculate_vote_points( $prefix );
			}
		}

		$this->recalculate_totals();

		return true;
	}

	/**
	 * Returns the points settings that differ between two versions of the settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $old   Settings before the change.
	 * @param array<mixed> $value Settings after the change.
	 * @return string[] Names of the changed settings; user titles do not count.
	 */
	public static function changed_settings( array $old, array $value ): array {
		$defaults = Options::defaults()['points'];
		// Stored settings may be numbers or numeric strings.
		$number  = static fn ( mixed $setting ): int => is_numeric( $setting ) ? (int) $setting : 0;
		$changed = array();
		foreach ( array_keys( $defaults ) as $key ) {
			if ( str_starts_with( $key, 'points_' ) && $number( $old[ $key ] ?? $defaults[ $key ] ) !== $number( $value[ $key ] ?? $defaults[ $key ] ) ) {
				$changed[] = $key;
			}
		}

		return $changed;
	}

	/**
	 * Recalculates the points that all users received for votes on one kind of post.
	 *
	 * @since 1.0.0
	 *
	 * @param string $prefix `q`, `a` or `c`.
	 */
	public function recalculate_vote_points( string $prefix ): void {
		$wpdb   = DB::wpdb();
		$column = match ( $prefix ) {
			'q'     => self::QUESTION_VOTE_POINTS,
			'a'     => self::ANSWER_VOTE_POINTS,
			default => self::COMMENT_VOTE_POINTS,
		};

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS u LEFT JOIN (
					SELECT user_id, SUM(LEAST(%d * CAST(upvotes AS SIGNED), %d) - LEAST(%d * CAST(downvotes AS SIGNED), %d)) AS total
					FROM %i WHERE LEFT(type, 1) = %s AND user_id IS NOT NULL GROUP BY user_id
				) AS v ON v.user_id = u.user_id
				SET u.%i = COALESCE(v.total, 0)',
				Schema::table( 'userpoints' ),
				Options::get_int( 'points', "points_per_{$prefix}_voted_up" ),
				Options::get_int( 'points', "points_{$prefix}_voted_max_gain" ),
				Options::get_int( 'points', "points_per_{$prefix}_voted_down" ),
				Options::get_int( 'points', "points_{$prefix}_voted_max_loss" ),
				Schema::table( 'posts' ),
				self::VOTE_PREFIXES[ $prefix ] ?? 'C',
				$column
			)
		);
		$this->loaded  = array();
		$this->has_row = array();
	}

	/**
	 * Recalculates the total points of all users from their stored statistics.
	 *
	 * @since 1.0.0
	 */
	public function recalculate_totals(): void {
		$this->store_totals( null );
		$this->loaded  = array();
		$this->has_row = array();
	}

	/**
	 * Stores the total points from the statistics as they are stored at that moment, in one
	 * statement of the database.
	 *
	 * A total calculated in PHP from a row read before would be the total of that reading:
	 * two requests that change two statistics of one user at once would each store a total
	 * without the change of the other.
	 *
	 * @since 1.0.1
	 *
	 * @param int|null $user_id User ID, or null for all users.
	 */
	private function store_totals( ?int $user_id ): void {
		$wpdb = DB::wpdb();
		$m    = $this->multipliers();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET points = %d + bonus
					+ %d * questions + %d * answers + %d * comments + %d * selections + %d * answers_selected
					+ %d * question_upvotes + %d * question_downvotes + %d * answer_upvotes + %d * answer_downvotes
					+ %d * comment_upvotes + %d * comment_downvotes
					+ %d * question_vote_points + %d * answer_vote_points + %d * comment_vote_points
					+ %d * upvotes_received + %d * downvotes_received
					WHERE user_id = %d OR 0 = %d',
				Schema::table( 'userpoints' ),
				Options::get_int( 'points', 'points_base' ),
				$m[ self::QUESTIONS ],
				$m[ self::ANSWERS ],
				$m[ self::COMMENTS ],
				$m[ self::SELECTIONS ],
				$m[ self::ANSWERS_SELECTED ],
				$m[ self::QUESTION_UPVOTES ],
				$m[ self::QUESTION_DOWNVOTES ],
				$m[ self::ANSWER_UPVOTES ],
				$m[ self::ANSWER_DOWNVOTES ],
				$m[ self::COMMENT_UPVOTES ],
				$m[ self::COMMENT_DOWNVOTES ],
				$m[ self::QUESTION_VOTE_POINTS ],
				$m[ self::ANSWER_VOTE_POINTS ],
				$m[ self::COMMENT_VOTE_POINTS ],
				$m[ self::UPVOTES_RECEIVED ],
				$m[ self::DOWNVOTES_RECEIVED ],
				(int) $user_id,
				(int) $user_id
			)
		);
	}

	/**
	 * Updates statistic columns and the total points of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int|null $user_id User ID; nothing happens for null (anonymous authors).
	 * @param string[] $columns Columns to recalculate; the total is always updated.
	 */
	public function update( ?int $user_id, array $columns ): void {
		if ( null === $user_id || $user_id <= 0 ) {
			return;
		}

		// Read only when a plugin listens, so that a vote costs what it did.
		$before = has_action( 'easyq_updated_user_points' ) ? $this->get( $user_id ) : null;
		$this->forget( $user_id );

		$wpdb   = DB::wpdb();
		$table  = Schema::table( 'userpoints' );
		$values = array();

		foreach ( array_unique( $columns ) as $column ) {
			$values[ $column ] = $this->calculate( $user_id, $column );
		}

		// The row first, in a statement that two requests may send at once: the first two actions
		// of a new user can arrive together, and both find no row (F-349).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$inserted = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (user_id, points) VALUES (%d, %d) ON DUPLICATE KEY UPDATE user_id = user_id', $table, $user_id, Options::get_int( 'points', 'points_base' ) ) );
		if ( 1 === $inserted ) {
			Counts::invalidate( Counts::USERS_WITH_POINTS, Counts::AUTHORS );
		} elseif ( $this->becomes_author_or_not( $user_id, $values ) ) {
			Counts::invalidate( Counts::AUTHORS );
		}

		if ( array() !== $values ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			$wpdb->update( $table, $values, array( 'user_id' => $user_id ) );
		}
		$this->store_totals( $user_id );

		if ( null === $before ) {
			return;
		}
		$points = $this->get( $user_id );
		if ( $points !== $before ) {
			/**
			 * Fires after the points of a user changed through something that happened: a post,
			 * a vote, a selected answer, bonus points. Named as core's `updated_user_meta`.
			 *
			 * It does not fire when the totals of all users are calculated again in one statement,
			 * after a setting of the points changed.
			 *
			 * @since 1.1.0
			 *
			 * @param int $user_id User ID.
			 * @param int $points  Points now.
			 * @param int $before  Points before.
			 */
			do_action( 'easyq_updated_user_points', $user_id, $points, $before );
		}
	}

	/**
	 * Stores the posts a user wrote when that makes them an author or ends it, and says so.
	 *
	 * The site keeps the number of members with a visible question, answer or comment
	 * (`Counts::AUTHORS`). It changes only when all three statistics turn 0 or one of them stops
	 * being 0, and is dropped only then, as core drops its counts of posts only when a status
	 * changes (`_transition_post_status()` in wp-includes/post.php). The stored row is compared
	 * in the statement that writes it, so a change another request makes at the same moment is
	 * not compared with an older reading (as store_totals() adds up in the database).
	 *
	 * @since 1.0.2
	 *
	 * @param int                $user_id User ID; the row exists.
	 * @param array<string, int> $values  New statistics by column.
	 * @return bool Whether the user became an author or stopped being one.
	 */
	private function becomes_author_or_not( int $user_id, array $values ): bool {
		if ( ! isset( $values[ self::QUESTIONS ] ) && ! isset( $values[ self::ANSWERS ] ) && ! isset( $values[ self::COMMENTS ] ) ) {
			return false;
		}

		// A column without a new value keeps its own: IF(0, 0, column).
		$set_q = (int) isset( $values[ self::QUESTIONS ] );
		$set_a = (int) isset( $values[ self::ANSWERS ] );
		$set_c = (int) isset( $values[ self::COMMENTS ] );
		$q     = $values[ self::QUESTIONS ] ?? 0;
		$a     = $values[ self::ANSWERS ] ?? 0;
		$c     = $values[ self::COMMENTS ] ?? 0;
		$wpdb  = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET questions = IF(%d, %d, questions), answers = IF(%d, %d, answers), comments = IF(%d, %d, comments)
					WHERE user_id = %d AND (questions > 0 OR answers > 0 OR comments > 0) <> (IF(%d, %d, questions) > 0 OR IF(%d, %d, answers) > 0 OR IF(%d, %d, comments) > 0)',
				Schema::table( 'userpoints' ),
				$set_q,
				$q,
				$set_a,
				$a,
				$set_c,
				$c,
				$user_id,
				$set_q,
				$q,
				$set_a,
				$a,
				$set_c,
				$c
			)
		);

		return 1 === $changed;
	}

	/**
	 * Recalculates all statistics and the total points of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public function update_all( int $user_id ): void {
		$this->update( $user_id, array_keys( $this->formulas() ) );
	}

	/**
	 * Sets the bonus points of a user and updates the total.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @param int $bonus   Bonus points, may be negative.
	 */
	public function set_bonus( int $user_id, int $bonus ): void {
		$wpdb  = DB::wpdb();
		$table = Schema::table( 'userpoints' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (user_id, bonus) VALUES (%d, %d) ON DUPLICATE KEY UPDATE bonus = %d',
				$table,
				$user_id,
				$bonus,
				$bonus
			)
		);

		$this->update( $user_id, array() );
	}

	/**
	 * Returns the stored points of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return int Points; the base points if the user has none stored.
	 */
	public function get( int $user_id ): int {
		$wpdb = DB::wpdb();
		if ( ! isset( $this->loaded[ $user_id ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$points = $wpdb->get_var(
				$wpdb->prepare( 'SELECT points FROM %i WHERE user_id = %d', Schema::table( 'userpoints' ), $user_id )
			);

			$this->loaded[ $user_id ]  = null === $points ? Options::get_int( 'points', 'points_base' ) : (int) $points;
			$this->has_row[ $user_id ] = null !== $points;
		}

		return $this->loaded[ $user_id ];
	}

	/**
	 * Loads the points of several users at once, for lists that show them per item.
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $user_ids User IDs.
	 */
	public function prime( array $user_ids ): void {
		$wpdb    = DB::wpdb();
		$missing = array_values( array_diff( array_unique( array_map( 'intval', $user_ids ) ), array_keys( $this->loaded ) ) );
		if ( array() === $missing ) {
			return;
		}

		$this->loaded  += array_fill_keys( $missing, Options::get_int( 'points', 'points_base' ) );
		$this->has_row += array_fill_keys( $missing, false );

		$rows = DB::rows(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_results(
				$wpdb->prepare(
					'SELECT user_id, points FROM %i WHERE user_id IN (' . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ')',
					array_merge( array( Schema::table( 'userpoints' ) ), $missing )
				)
			)
		);
		foreach ( $rows as $row ) {
			$this->loaded[ Row::int( $row, 'user_id' ) ]  = Row::int( $row, 'points' );
			$this->has_row[ Row::int( $row, 'user_id' ) ] = true;
		}
	}

	/**
	 * Returns the users who have a row of points, that is who took part in the Q&A area.
	 *
	 * Loads what it does not know yet at once, and remembers it for the request.
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $user_ids User IDs.
	 * @return int[]
	 */
	public function with_row( array $user_ids ): array {
		$user_ids = array_values( array_unique( array_map( 'intval', $user_ids ) ) );
		$this->prime( $user_ids );

		return array_values( array_filter( $user_ids, fn ( int $id ): bool => $this->has_row[ $id ] ?? false ) );
	}

	/**
	 * Forgets the points of a user loaded during the current request.
	 *
	 * Call it after changing the userpoints table outside this class.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public function forget( int $user_id ): void {
		unset( $this->loaded[ $user_id ], $this->has_row[ $user_id ] );
	}

	/**
	 * Returns the stored statistics of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return array<string, int> Points, bonus and every statistic column; zero for users without activity.
	 */
	public function stats( int $user_id ): array {
		$wpdb = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$row   = DB::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', Schema::table( 'userpoints' ), $user_id ) ) );
		$stats = array(
			'points' => null === $row ? Options::get_int( 'points', 'points_base' ) : Row::int( $row, 'points' ),
			'bonus'  => null === $row ? 0 : Row::int( $row, 'bonus' ),
		);

		foreach ( array_keys( $this->multipliers() ) as $column ) {
			$stats[ $column ] = null === $row ? 0 : Row::int( $row, $column );
		}

		return $stats;
	}

	/**
	 * Returns how many answers of a user stand under a question that is shown.
	 *
	 * The kept count of the list of a user's answers: counting them reads the question of every
	 * answer, 44,000 rows for a member with 22,000 answers (F-364).
	 *
	 * @since 1.0.1
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public function answers_shown( int $user_id ): int {
		$wpdb = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT answers_shown FROM %i WHERE user_id = %d', Schema::table( 'userpoints' ), $user_id ) );
	}

	/**
	 * Counts the answers under shown questions again for every user, in one statement.
	 *
	 * For the upgrade that adds the column: the tool that recalculates the points counts them
	 * user by user.
	 *
	 * @since 1.0.1
	 */
	public function recount_answers_shown(): void {
		$wpdb  = DB::wpdb();
		$posts = Schema::table( 'posts' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i AS u LEFT JOIN (SELECT a.user_id, COUNT(*) AS total FROM %i AS a JOIN %i AS q ON q.id = a.parent_id WHERE a.type = 'A' AND q.type = 'Q' AND a.user_id IS NOT NULL GROUP BY a.user_id) AS x ON x.user_id = u.user_id SET u.answers_shown = COALESCE(x.total, 0)",
				Schema::table( 'userpoints' ),
				$posts,
				$posts
			)
		);
	}

	/**
	 * Returns the rank of a user by points.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return int|null Rank starting at 1, or null if the user has no points stored.
	 */
	public function rank( int $user_id ): ?int {
		$wpdb  = DB::wpdb();
		$table = Schema::table( 'userpoints' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$points = $wpdb->get_var( $wpdb->prepare( 'SELECT points FROM %i WHERE user_id = %d', $table, $user_id ) );
		if ( null === $points ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		return 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE points > %d', $table, (int) $points ) );
	}

	/**
	 * Returns the multiplier of every statistic column.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, int>
	 */
	public function multipliers(): array {
		$multiple = Options::get_int( 'points', 'points_multiple' );
		$option   = static fn ( string $name ): int => $multiple * Options::get_int( 'points', $name );

		return array(
			self::QUESTIONS            => $option( 'points_post_q' ),
			self::ANSWERS              => $option( 'points_post_a' ),
			self::COMMENTS             => 0,
			self::SELECTIONS           => $option( 'points_select_a' ),
			self::ANSWERS_SELECTED     => $option( 'points_a_selected' ),
			self::QUESTION_UPVOTES     => $option( 'points_vote_up_q' ),
			self::QUESTION_DOWNVOTES   => $option( 'points_vote_down_q' ),
			self::ANSWER_UPVOTES       => $option( 'points_vote_up_a' ),
			self::ANSWER_DOWNVOTES     => $option( 'points_vote_down_a' ),
			self::COMMENT_UPVOTES      => 0,
			self::COMMENT_DOWNVOTES    => 0,
			self::QUESTION_VOTE_POINTS => $multiple,
			self::ANSWER_VOTE_POINTS   => $multiple,
			self::COMMENT_VOTE_POINTS  => $multiple,
			self::UPVOTES_RECEIVED     => 0,
			self::DOWNVOTES_RECEIVED   => 0,
		);
	}

	/**
	 * Calculates the total points from statistic values.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $values Statistic values keyed by column; missing columns count as 0.
	 * @return int
	 */
	public function total( array $values ): int {
		$number = static fn ( string $key ): int => isset( $values[ $key ] ) && is_numeric( $values[ $key ] ) ? (int) $values[ $key ] : 0;
		$total  = Options::get_int( 'points', 'points_base' ) + $number( 'bonus' );

		foreach ( $this->multipliers() as $column => $multiplier ) {
			$total += $multiplier * $number( $column );
		}

		return $total;
	}

	/**
	 * Calculates one statistic column for a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $column  Column name.
	 * @return int
	 */
	public function calculate( int $user_id, string $column ): int {
		$formulas = $this->formulas();
		if ( ! isset( $formulas[ $column ] ) ) {
			return 0;
		}

		return (int) $formulas[ $column ]( $user_id );
	}

	/**
	 * Returns the database queries that calculate every statistic column.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, callable(int): (string|null)>
	 */
	private function formulas(): array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb  = DB::wpdb();
		$posts = Schema::table( 'posts' );
		$votes = Schema::table( 'uservotes' );

		$count_posts = static fn ( string $type ): callable => static fn ( int $user_id ): ?string => $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE user_id = %d AND type = %s',
				$posts,
				$user_id,
				$type
			)
);

		$count_votes = static fn ( string $base_type, string $direction ): callable => static fn ( int $user_id ): ?string => $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i AS v JOIN %i AS p ON v.post_id = p.id WHERE v.user_id = %d AND LEFT(p.type, 1) = %s AND v.vote * %d > 0',
				$votes,
				$posts,
				$user_id,
				$base_type,
				'up' === $direction ? 1 : -1
			)
);

		$vote_points = static function ( string $base_type, string $prefix ) use ( $wpdb, $posts ): callable {
			return static fn ( int $user_id ): ?string => $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COALESCE(SUM(LEAST(%d * CAST(upvotes AS SIGNED), %d) - LEAST(%d * CAST(downvotes AS SIGNED), %d)), 0) FROM %i WHERE LEFT(type, 1) = %s AND user_id = %d',
					Options::get_int( 'points', "points_per_{$prefix}_voted_up" ),
					Options::get_int( 'points', "points_{$prefix}_voted_max_gain" ),
					Options::get_int( 'points', "points_per_{$prefix}_voted_down" ),
					Options::get_int( 'points', "points_{$prefix}_voted_max_loss" ),
					$posts,
					$base_type,
					$user_id
				)
);
		};

		return array(
			self::QUESTIONS            => $count_posts( 'Q' ),
			self::ANSWERS              => $count_posts( 'A' ),
			self::ANSWERS_SHOWN        => static fn ( int $user_id ): ?string => $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i AS a JOIN %i AS q ON q.id = a.parent_id WHERE a.user_id = %d AND a.type = 'A' AND q.type = 'Q'",
					$posts,
					$posts,
					$user_id
				)
			),
			self::COMMENTS             => $count_posts( 'C' ),
			self::SELECTIONS           => static fn ( int $user_id ): ?string => $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i WHERE user_id = %d AND type = 'Q' AND selected_child_id IS NOT NULL",
					$posts,
					$user_id
				)
			),
			// Answers selected by someone other than the answer's author.
			self::ANSWERS_SELECTED     => static fn ( int $user_id ): ?string => $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i AS a JOIN %i AS q ON q.selected_child_id = a.id WHERE a.user_id = %d AND a.type = 'A' AND NOT (q.user_id <=> a.user_id)",
					$posts,
					$posts,
					$user_id
				)
),
			self::QUESTION_UPVOTES     => $count_votes( 'Q', 'up' ),
			self::QUESTION_DOWNVOTES   => $count_votes( 'Q', 'down' ),
			self::ANSWER_UPVOTES       => $count_votes( 'A', 'up' ),
			self::ANSWER_DOWNVOTES     => $count_votes( 'A', 'down' ),
			self::COMMENT_UPVOTES      => $count_votes( 'C', 'up' ),
			self::COMMENT_DOWNVOTES    => $count_votes( 'C', 'down' ),
			self::QUESTION_VOTE_POINTS => $vote_points( 'Q', 'q' ),
			self::ANSWER_VOTE_POINTS   => $vote_points( 'A', 'a' ),
			self::COMMENT_VOTE_POINTS  => $vote_points( 'C', 'c' ),
			self::UPVOTES_RECEIVED     => static fn ( int $user_id ): ?string => $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COALESCE(SUM(upvotes), 0) FROM %i WHERE user_id = %d',
					$posts,
					$user_id
				)
			),
			self::DOWNVOTES_RECEIVED   => static fn ( int $user_id ): ?string => $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COALESCE(SUM(downvotes), 0) FROM %i WHERE user_id = %d',
					$posts,
					$user_id
				)
			),
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
