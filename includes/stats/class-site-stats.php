<?php
/**
 * Figures of the dashboard.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Stats;

use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Posts\Post;

defined( 'ABSPATH' ) || exit;

/**
 * Counts what the Question2Answer page `admin/stats` shows beyond the cached counts:
 * posts by visitors without an account, users who posted or voted, and the size of
 * the easyQ tables. These are counted when the dashboard is opened.
 *
 * @since 1.0.0
 */
final class Site_Stats {

	/**
	 * Counts the visible posts of a type by visitors without an account.
	 *
	 * @since 1.0.0
	 *
	 * @param string $type `Q`, `A` or `C`.
	 * @return int
	 */
	public static function anonymous( string $type ): int {
		$wpdb = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE type = %s AND user_id IS NULL', Schema::table( 'posts' ), $type ) );
	}

	/**
	 * Counts the users who wrote a question, answer or comment.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function users_who_posted(): int {
		$wpdb = DB::wpdb();

		// The points of a user count their visible questions, answers and comments; whoever wrote
		// none of those is found among the few posts that are not shown. Reading the authors of
		// the posts themselves reads every post of the site.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ( SELECT user_id FROM %i WHERE questions > 0 OR answers > 0 OR comments > 0 UNION SELECT user_id FROM %i WHERE type NOT IN (%s, %s, %s) AND user_id IS NOT NULL ) AS authors', Schema::table( 'userpoints' ), Schema::table( 'posts' ), Post::QUESTION, Post::ANSWER, Post::COMMENT ) );
	}

	/**
	 * Counts the users who voted.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function users_who_voted(): int {
		$wpdb = DB::wpdb();

		// The points of a user count the votes they gave, on questions, answers and comments, up
		// and down; reading the votes themselves reads every vote of the site.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE question_upvotes > 0 OR question_downvotes > 0 OR answer_upvotes > 0 OR answer_downvotes > 0 OR comment_upvotes > 0 OR comment_downvotes > 0', Schema::table( 'userpoints' ) ) );
	}

	/**
	 * Returns the size of the easyQ tables of the site, with their indexes.
	 *
	 * @since 1.0.0
	 *
	 * @return int Bytes.
	 */
	public static function tables_size(): int {
		$wpdb = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The size of tables has no WordPress API.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.TABLES WHERE table_schema = DATABASE() AND FIND_IN_SET(table_name, %s)',
				implode( ',', Schema::table_names( $wpdb->prefix ) )
			)
		);
	}
}
