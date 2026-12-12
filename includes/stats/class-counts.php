<?php
/**
 * Site-wide counters.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Stats;

use EasyQ\Database\DB;
use EasyQ\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Caches site-wide counts such as the number of questions.
 *
 * Question2Answer updates these counts incrementally on every change. easyQ
 * invalidates them instead and recalculates a count the next time it is read,
 * which keeps them correct without bookkeeping in every code path.
 *
 * @since 1.0.0
 */
final class Counts {

	/**
	 * Option that stores the cached counts.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const OPTION = 'easyq_counts';

	/**
	 * Option with the mark of the last change of the counts, as core keeps `last_changed` for
	 * its query caches (`wp_cache_set_last_changed()`): the stored counts carry the mark they
	 * were counted under and are valid only while it is the current one.
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	public const CHANGED_OPTION = 'easyq_counts_changed';

	/**
	 * Key of the mark in the stored counts.
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	private const MARK = '_changed';

	/**
	 * Count of visible questions.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const QUESTIONS = 'questions';

	/**
	 * Count of visible answers.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWERS = 'answers';

	/**
	 * Count of visible comments.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COMMENTS = 'comments';

	/**
	 * Count of questions without answers.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const UNANSWERED = 'unanswered';

	/**
	 * Count of questions without a selected answer.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const UNSELECTED = 'unselected';

	/**
	 * Count of questions without upvoted answers.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const UNUPVOTED = 'unupvoted';

	/**
	 * Count of posts waiting for approval.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const QUEUED = 'queued';

	/**
	 * Count of flagged posts.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const FLAGGED = 'flagged';

	/**
	 * Count of hidden posts, for the view Hidden of the posts screen.
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	public const HIDDEN = 'hidden';

	/**
	 * Count of closed questions that are shown, for the view Closed of the posts screen.
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	public const CLOSED = 'closed';

	/**
	 * Count of tags used by visible questions.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const TAGS = 'tags';

	/**
	 * Count of users who took part in the Q&A area.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const USERS_WITH_POINTS = 'users_with_points';

	/**
	 * Count of members who wrote a visible question, answer or comment: the profiles the
	 * sitemap of users lists. The statistics of the points count these posts of a user
	 * (`Points::update()` drops the count when one of them changes from or to 0).
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	public const AUTHORS = 'authors';

	/**
	 * Counts that depend on visible questions.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const QUESTION_COUNTS = array( self::QUESTIONS, self::UNANSWERED, self::UNSELECTED, self::UNUPVOTED, self::CLOSED, self::TAGS );

	/**
	 * Returns a count, calculating it if it is not cached.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name One of the class constants.
	 * @return int
	 */
	public static function get( string $name ): int {
		// The mark is read before the count: a change that comes while this request counts
		// sets another mark, and what is stored under the old one is not read again.
		$mark   = self::mark();
		$counts = self::stored( $mark );

		if ( ! isset( $counts[ $name ] ) ) {
			$counts[ $name ] = self::calculate( $name );
			update_option( self::OPTION, array( self::MARK => $mark ) + $counts, true );
		}

		return $counts[ $name ];
	}

	/**
	 * Marks counts as outdated.
	 *
	 * All counts are counted again, also when only some are named: two requests that each
	 * kept the counts the other one marked would bring both back.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Sets the mark of the last change, so a count taken meanwhile is not kept.
	 *
	 * @param string ...$names Count names; all counts if none are given.
	 */
	public static function invalidate( string ...$names ): void {
		unset( $names );
		update_option( self::CHANGED_OPTION, wp_generate_uuid4(), true );
		if ( array() !== get_option( self::OPTION ) ) {
			update_option( self::OPTION, array(), true );
		}
	}

	/**
	 * Returns the mark of the last change of the counts.
	 *
	 * @since 1.0.2
	 *
	 * @return string Empty before the first change.
	 */
	private static function mark(): string {
		$mark = get_option( self::CHANGED_OPTION, '' );

		return is_string( $mark ) ? $mark : '';
	}

	/**
	 * Calculates a count from the database.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name One of the class constants.
	 * @return int
	 */
	public static function calculate( string $name ): int {
		$wpdb  = DB::wpdb();
		$posts = Schema::table( 'posts' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$count = match ( $name ) {
			self::QUESTIONS         => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'Q'", $posts ) ),
			self::ANSWERS           => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'A'", $posts ) ),
			self::COMMENTS          => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'C'", $posts ) ),
			self::UNANSWERED        => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'Q' AND answer_count = 0 AND closed_by_id IS NULL", $posts ) ),
			self::UNSELECTED        => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'Q' AND selected_child_id IS NULL AND closed_by_id IS NULL", $posts ) ),
			self::UNUPVOTED         => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'Q' AND answer_max_votes = 0 AND closed_by_id IS NULL", $posts ) ),
			self::QUEUED            => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type IN ('Q_QUEUED', 'A_QUEUED', 'C_QUEUED')", $posts ) ),
			self::FLAGGED           => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE flag_count > 0 AND type IN ('Q', 'A', 'C')", $posts ) ),
			self::HIDDEN            => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type IN ('Q_HIDDEN', 'A_HIDDEN', 'C_HIDDEN')", $posts ) ),
			self::CLOSED            => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'Q' AND closed_by_id IS NOT NULL", $posts ) ),
			// Not reachable from the plugin: no screen reads the count of tags today; it stays for other code.
			self::TAGS              => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE tag_count > 0', Schema::table( 'words' ) ) ),
			self::USERS_WITH_POINTS => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'userpoints' ) ) ),
			self::AUTHORS           => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE questions > 0 OR answers > 0 OR comments > 0', Schema::table( 'userpoints' ) ) ),
			default                 => null,
		};
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return (int) $count;
	}

	/**
	 * Returns the cached counts that were counted under the current mark.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Added the `$mark` parameter.
	 *
	 * @param string $mark Mark of the last change.
	 * @return array<string, int>
	 */
	private static function stored( string $mark ): array {
		$stored = get_option( self::OPTION, array() );
		$counts = array();
		// Counts stored before 1.0.2 carry no mark; they are valid until the first change.
		if ( ! is_array( $stored ) || ( $stored[ self::MARK ] ?? '' ) !== $mark ) {
			return $counts;
		}

		foreach ( $stored as $name => $count ) {
			if ( is_string( $name ) && self::MARK !== $name && is_numeric( $count ) ) {
				$counts[ $name ] = (int) $count;
			}
		}

		return $counts;
	}
}
