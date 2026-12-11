<?php
/**
 * Rate limits.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Limits;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Row;
use EasyQ\Database\Schema;
use EasyQ\REST\REST_Errors;
use EasyQ\Settings\Options;
use EasyQ\Util\IP;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Limits how often users and IP addresses may perform actions per hour.
 *
 * Ported from Question2Answer `qa-include/app/limits.php`, `db/limits.php` and
 * the event module `qa-event-limits.php`.
 *
 * @since 1.0.0
 */
final class Limits {

	/**
	 * Rate limit of asking questions.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const QUESTIONS = 'Q';

	/**
	 * Rate limit of answering.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWERS = 'A';

	/**
	 * Rate limit of commenting.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COMMENTS = 'C';

	/**
	 * Rate limit of voting.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const VOTES = 'V';

	/**
	 * Rate limit of registrations.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const REGISTRATIONS = 'R';

	/**
	 * Rate limit of logins.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const LOGINS = 'L';

	/**
	 * Rate limit of uploads.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const UPLOADS = 'U';

	/**
	 * Rate limit of flagging posts.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const FLAGS = 'F';

	/**
	 * Rate limit of private messages.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const MESSAGES = 'M';

	/**
	 * Rate limit of wall posts.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const WALL_POSTS = 'W';

	/**
	 * Rate limit of feedback, a protection that Question2Answer leaves to its captcha.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const FEEDBACK = 'K';

	/**
	 * Settings with the maximum per user and per IP address for each action.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, array{0: string|null, 1: string}>
	 */
	private const SETTINGS = array(
		self::QUESTIONS     => array( 'max_rate_user_qs', 'max_rate_ip_qs' ),
		self::ANSWERS       => array( 'max_rate_user_as', 'max_rate_ip_as' ),
		self::COMMENTS      => array( 'max_rate_user_cs', 'max_rate_ip_cs' ),
		self::VOTES         => array( 'max_rate_user_votes', 'max_rate_ip_votes' ),
		self::REGISTRATIONS => array( null, 'max_rate_ip_registers' ),
		self::LOGINS        => array( null, 'max_rate_ip_logins' ),
		self::UPLOADS       => array( 'max_rate_user_uploads', 'max_rate_ip_uploads' ),
		self::FLAGS         => array( 'max_rate_user_flags', 'max_rate_ip_flags' ),
		self::MESSAGES      => array( 'max_rate_user_messages', 'max_rate_ip_messages' ),
		self::WALL_POSTS    => array( 'max_rate_user_messages', 'max_rate_ip_messages' ),
		self::FEEDBACK      => array( 'max_rate_user_feedback', 'max_rate_ip_feedback' ),
	);

	/**
	 * Seconds to wait for an action of the same user or address in progress.
	 *
	 * @since 1.0.1
	 *
	 * @var int
	 */
	private const LOCK_WAIT = 10;

	/**
	 * Events that count towards a limit.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	private const EVENT_ACTIONS = array(
		'q_queue'     => self::QUESTIONS,
		'q_post'      => self::QUESTIONS,
		'q_claim'     => self::QUESTIONS,
		'a_queue'     => self::ANSWERS,
		'a_post'      => self::ANSWERS,
		'a_claim'     => self::ANSWERS,
		'c_queue'     => self::COMMENTS,
		'c_post'      => self::COMMENTS,
		'c_claim'     => self::COMMENTS,
		'a_to_c'      => self::COMMENTS,
		'q_vote_up'   => self::VOTES,
		'q_vote_down' => self::VOTES,
		'q_vote_nil'  => self::VOTES,
		'a_vote_up'   => self::VOTES,
		'a_vote_down' => self::VOTES,
		'a_vote_nil'  => self::VOTES,
		'c_vote_up'   => self::VOTES,
		'c_vote_down' => self::VOTES,
		'c_vote_nil'  => self::VOTES,
		'q_flag'      => self::FLAGS,
		'a_flag'      => self::FLAGS,
		'c_flag'      => self::FLAGS,
		'u_message'   => self::MESSAGES,
		'u_wall_post' => self::WALL_POSTS,
		'feedback'    => self::FEEDBACK,
	);

	/**
	 * Hooks the limit counting into the easyQ events.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'easyq_event', array( $this, 'count_event' ), 10, 3 );
	}

	/**
	 * Counts an event towards its limit.
	 *
	 * Delayed events, e.g. `q_post` after a queued question was approved, were counted when they were first reported.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $event  Event name.
	 * @param array<string, mixed> $params Event parameters.
	 * @param Actor                $actor  Who caused the event.
	 */
	public function count_event( string $event, array $params, Actor $actor ): void {
		if ( isset( $params['delayed'] ) || ! isset( self::EVENT_ACTIONS[ $event ] ) ) {
			return;
		}

		$this->increment( self::EVENT_ACTIONS[ $event ], $actor );
	}

	/**
	 * Returns how many more times an actor may perform an action in the current hour.
	 *
	 * The lower of the user limit and the IP address limit applies.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action One of the class constants.
	 * @param Actor  $actor  The actor.
	 * @return int
	 */
	public function remaining( string $action, Actor $actor ): int {
		if ( ! isset( self::SETTINGS[ $action ] ) ) {
			return 0;
		}

		[ $user_setting, $ip_setting ] = self::SETTINGS[ $action ];

		$period = self::period();
		$wpdb   = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$ip_row    = DB::row( $wpdb->get_row( $wpdb->prepare( 'SELECT period, count FROM %i WHERE ip = %s AND action = %s', Schema::table( 'iplimits' ), self::ip_key( $actor ), $action ) ) );
		$remaining = array( Options::get_int( 'spam', $ip_setting ) - $this->used( $ip_row, $period ) );

		if ( null !== $user_setting ) {
			$user_row = null;
			if ( null !== $actor->user_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
				$user_row = DB::row( $wpdb->get_row( $wpdb->prepare( 'SELECT period, count FROM %i WHERE user_id = %d AND action = %s', Schema::table( 'userlimits' ), $actor->user_id, $action ) ) );
			}
			$remaining[] = Options::get_int( 'spam', $user_setting ) - $this->used( $user_row, $period );
		}

		return max( 0, min( $remaining ) );
	}

	/**
	 * Records that an actor performed an action.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action One of the class constants.
	 * @param Actor  $actor  The actor.
	 */
	public function increment( string $action, Actor $actor ): void {
		$period = self::period();
		$wpdb   = DB::wpdb();

		if ( null !== $actor->user_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (user_id, action, period, count) VALUES (%d, %s, %d, 1) ON DUPLICATE KEY UPDATE count = IF(period = %d, count + 1, 1), period = %d',
					Schema::table( 'userlimits' ),
					$actor->user_id,
					$action,
					$period,
					$period,
					$period
				)
			);
		}

		$ip = self::ip_key( $actor );
		if ( '' !== $ip ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (ip, action, period, count) VALUES (%s, %s, %d, 1) ON DUPLICATE KEY UPDATE count = IF(period = %d, count + 1, 1), period = %d',
					Schema::table( 'iplimits' ),
					$ip,
					$action,
					$period,
					$period,
					$period
				)
			);
		}
	}

	/**
	 * Runs an action that counts towards a limit, one at a time per user and per address, and
	 * asks the limit again before it.
	 *
	 * The check of the permissions and the count of the action are two steps of a request:
	 * requests sent at the same moment all passed the check before one of them was counted
	 * (F-352). Under the lock of the user and of the address the count is exact. Posts have
	 * the lock of `Duplicates::create()` for it.
	 *
	 * @since 1.0.1
	 *
	 * @template T
	 * @param string        $action Action, one of the constants of this class.
	 * @param Actor         $actor  The actor.
	 * @param callable(): T $act    The action; it counts itself, through its event.
	 * @return T|WP_Error What the action returns, or the error `easyq_limit` with status 429.
	 */
	public function within( string $action, Actor $actor, callable $act ): mixed {
		$wpdb  = DB::wpdb();
		$names = array( $wpdb->prefix . 'easyq_limit_' . md5( $action . '|ip|' . self::ip_key( $actor ) ) );
		if ( null !== $actor->user_id ) {
			array_unshift( $names, $wpdb->prefix . 'easyq_limit_' . md5( $action . '|user|' . $actor->user_id ) );
		}
		$held = array();
		foreach ( $names as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
			if ( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::LOCK_WAIT ) ) ) {
				$held[] = $name;
			}
		}

		try {
			// Asked also when a lock stayed taken past the wait (or the database has no locks): a
			// spent hour refuses either way; only the race with room left is not closed then (F-459).
			if ( $this->remaining( $action, $actor ) <= 0 ) {
				return REST_Errors::permission( 'limit' );
			}

			return $act();
		} finally {
			foreach ( array_reverse( $held ) as $name ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
			}
		}
	}

	/**
	 * Says whether an error from within() is the refusal of the limit.
	 *
	 * @since 1.0.1
	 *
	 * @param WP_Error $result Error from within().
	 * @return bool
	 */
	public static function refused( WP_Error $result ): bool {
		return 'easyq_limit' === $result->get_error_code();
	}

	/**
	 * Checks whether the IP address of the actor is blocked from writing.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor The actor.
	 * @return bool
	 */
	public function is_ip_blocked( Actor $actor ): bool {
		return IP::is_blocked( $actor->ip, Options::get_string( 'spam', 'block_ips_write' ) );
	}

	/**
	 * Returns the current period: the number of hours since the Unix epoch.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function period(): int {
		return intdiv( time(), HOUR_IN_SECONDS );
	}

	/**
	 * Returns how often an action was performed in the current period.
	 *
	 * @since 1.0.0
	 *
	 * @param object|null $row    Row with the period and count columns.
	 * @param int         $period Current period.
	 * @return int
	 */
	private function used( ?object $row, int $period ): int {
		return null !== $row && Row::int( $row, 'period' ) === $period ? Row::int( $row, 'count' ) : 0;
	}

	/**
	 * Returns the stored address a limit per IP counts under.
	 *
	 * Requests without a valid address share one limit, the unspecified address `::`, so they
	 * are not free of limits.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor Actor.
	 * @return string
	 */
	private static function ip_key( Actor $actor ): string {
		return $actor->stored_ip() ?? (string) IP::to_binary( '::' );
	}
}
