<?php
/**
 * User events and user deletion.
 *
 * @package easyQ
 * @since 0.1.0
 */

namespace EasyQ\Users;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Events\Events;
use EasyQ\Posts\Post_Repository;
use EasyQ\Points\Points;
use EasyQ\Stats\Counts;
use WP_User;
use EasyQ\Votes\Votes;
use EasyQ\Posts\Post;

defined( 'ABSPATH' ) || exit;

/**
 * Reports the WordPress user actions as easyQ events and removes Q&A data of deleted users.
 *
 * Ported from Question2Answer `qa-include/app/users-edit.php` (qa_delete_user).
 * Posts of deleted users stay; they are attributed to the user chosen when
 * deleting, or shown without author.
 *
 * @since 0.1.0
 */
final class User_Events {

	/**
	 * Sets up the handler.
	 *
	 * @since 0.1.0
	 *
	 * @param Post_Repository $posts  Post storage.
	 * @param Points          $points User points.
	 */
	public function __construct(
		private readonly Post_Repository $posts,
		private readonly Points $points
	) {
	}

	/**
	 * Hooks the handler into WordPress.
	 *
	 * @since 0.1.0
	 */
	public function register(): void {
		add_action( 'user_register', array( $this, 'registered' ) );
		add_action( 'wp_login', array( $this, 'logged_in' ), 10, 2 );
		add_action( 'wp_logout', array( $this, 'logged_out' ) );
		add_action( 'after_password_reset', array( $this, 'password_reset' ) );
		add_action( 'wp_set_password', array( $this, 'password_changed' ), 10, 2 );
		add_action( 'profile_update', array( $this, 'profile_updated' ) );
		add_action( 'delete_user', array( $this, 'deleting' ), 10, 2 );
		add_action( 'deleted_user', array( $this, 'deleted' ) );
		add_action( 'wpmu_delete_user', array( $this, 'deleting_from_network' ) );
	}

	/**
	 * Reports a new user.
	 *
	 * @since 0.1.0
	 *
	 * @param int $user_id User ID.
	 */
	public function registered( int $user_id ): void {
		Events::dispatch( 'u_register', array( 'user_id' => $user_id ), Actor::current() );
	}

	/**
	 * Reports a login.
	 *
	 * @since 0.1.0
	 *
	 * @param string  $login User login.
	 * @param WP_User $user  User.
	 */
	public function logged_in( string $login, WP_User $user ): void {
		Events::dispatch( 'u_login', array( 'user_id' => $user->ID ), new Actor( $user->ID, null, \EasyQ\Util\IP::current() ) );
	}

	/**
	 * Reports a logout.
	 *
	 * @since 0.1.0
	 *
	 * @param int $user_id User ID.
	 */
	public function logged_out( int $user_id ): void {
		Events::dispatch( 'u_logout', array( 'user_id' => $user_id ), new Actor( $user_id ) );
	}

	/**
	 * Reports a password reset through the emailed link.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_User $user User.
	 */
	public function password_reset( WP_User $user ): void {
		Events::dispatch( 'u_reset', array( 'user_id' => $user->ID ), new Actor( $user->ID ) );
	}

	/**
	 * Reports a password change.
	 *
	 * @since 0.1.0
	 *
	 * @param string $password New password (not passed on).
	 * @param int    $user_id  User ID.
	 */
	public function password_changed( string $password, int $user_id ): void {
		Events::dispatch( 'u_password', array( 'user_id' => $user_id ), Actor::current() );
	}

	/**
	 * Reports a profile change: `u_save` by the user, `u_edit` by someone else.
	 *
	 * @since 0.1.0
	 *
	 * @param int $user_id User ID.
	 */
	public function profile_updated( int $user_id ): void {
		$actor = Actor::current();

		Events::dispatch( $actor->user_id === $user_id ? 'u_save' : 'u_edit', array( 'user_id' => $user_id ), $actor );
	}

	/**
	 * Removes the Q&A data of a user who is being deleted from a single site.
	 *
	 * On multisite, deleting a user from a site only removes them from that site;
	 * their data is removed when they are deleted from the network.
	 *
	 * @since 0.1.0
	 *
	 * @param int      $user_id  User ID.
	 * @param int|null $reassign User who receives the posts, or null.
	 */
	public function deleting( int $user_id, ?int $reassign = null ): void {
		if ( is_multisite() ) {
			return;
		}

		Events::dispatch( 'u_delete_before', array( 'user_id' => $user_id ), Actor::current() );
		$this->remove_data( $user_id, $reassign );
	}

	/**
	 * Reports a deleted user.
	 *
	 * @since 0.1.0
	 *
	 * @param int $user_id User ID.
	 */
	public function deleted( int $user_id ): void {
		if ( is_multisite() ) {
			return;
		}

		Events::dispatch( 'u_delete', array( 'user_id' => $user_id ), Actor::current() );
	}

	/**
	 * Removes the Q&A data of a user on every site of the network.
	 *
	 * @since 0.1.0
	 *
	 * @param int $user_id User ID.
	 */
	public function deleting_from_network( int $user_id ): void {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			if ( \EasyQ\Database\Installer::installed_version() > 0 ) {
				Events::dispatch( 'u_delete_before', array( 'user_id' => $user_id ), Actor::current() );
				$this->remove_data( $user_id, null );
				Events::dispatch( 'u_delete', array( 'user_id' => $user_id ), Actor::current() );
			}
			restore_current_blog();
		}
	}

	/**
	 * Columns that name a user, for remove_data_of_deleted_users(): table, column, and a
	 * condition on the row where the column names other things too. Every column of the
	 * schema that ends in `user_id` is one of them (User_Events_Test).
	 *
	 * @since 0.1.0
	 *
	 * @var array<int, array{0: string, 1: string, 2?: string}>
	 */
	private const USER_COLUMNS = array(
		array( 'posts', 'user_id' ),
		array( 'posts', 'last_user_id' ),
		array( 'uservotes', 'user_id' ),
		array( 'userpoints', 'user_id' ),
		array( 'userlevels', 'user_id' ),
		array( 'userlimits', 'user_id' ),
		array( 'userevents', 'user_id' ),
		array( 'userevents', 'last_user_id' ),
		array( 'sharedevents', 'last_user_id' ),
		array( 'usernotices', 'user_id' ),
		array( 'userfavorites', 'user_id' ),
		array( 'userfavorites', 'entity_id', "t.entity_type = 'U'" ),
		array( 'messages', 'from_user_id' ),
		array( 'messages', 'to_user_id' ),
	);

	/**
	 * Removes the Q&A data on the current site of users who no longer exist, as if they had
	 * been deleted with easyQ loaded.
	 *
	 * A user is deleted without easyQ when it is not loaded at that moment: on a network the
	 * screens of the network load the plugins of the main site only, so `wpmu_delete_user`
	 * never reaches a site where easyQ is active on its own; on a single site easyQ may be
	 * deactivated. The daily run of the site (IP_Retention::run()) catches up, next to the data
	 * of deleted sites, a part at a time: the users of whom a column of easyQ still has a row
	 * and that `$wpdb->users` no longer has.
	 *
	 * @since 0.1.0
	 *
	 * @param int $limit Users to handle at most in this run.
	 * @return int Number of users whose data was removed.
	 */
	public function remove_data_of_deleted_users( int $limit = 100 ): int {
		$wpdb    = DB::wpdb();
		$deleted = array();
		foreach ( self::USER_COLUMNS as $source ) {
			[ $table, $column ] = $source;
			// The condition is a constant of this class.
			$condition = isset( $source[2] ) ? ' AND ' . $source[2] : '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom tables without a WordPress API; the condition is a constant.
			$ids     = DB::int_col( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT t.%i FROM %i t LEFT JOIN %i u ON u.ID = t.%i WHERE t.%i IS NOT NULL AND u.ID IS NULL{$condition} LIMIT %d", $column, Schema::table( $table ), $wpdb->users, $column, $column, $limit ) ) );
			$deleted = array_slice( array_unique( array_merge( $deleted, $ids ) ), 0, $limit );
			if ( count( $deleted ) >= $limit ) {
				break;
			}
		}

		foreach ( $deleted as $user_id ) {
			Events::dispatch( 'u_delete_before', array( 'user_id' => $user_id ), Actor::system() );
			$this->remove_data( $user_id, null );
			Avatars::remove( $user_id );
			Events::dispatch( 'u_delete', array( 'user_id' => $user_id ), Actor::system() );
		}

		return count( $deleted );
	}

	/**
	 * Removes the Q&A data of a user on the current site.
	 *
	 * @since 0.1.0
	 *
	 * @param int      $user_id  User ID.
	 * @param int|null $reassign User who receives the posts, or null to keep them without author.
	 */
	public function remove_data( int $user_id, ?int $reassign ): void {
		$wpdb  = DB::wpdb();
		$posts = Schema::table( 'posts' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$own_ids = DB::int_col( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d', $posts, $user_id ) ) );

		if ( null !== $reassign && $reassign > 0 ) {
			$sql = $wpdb->prepare( 'UPDATE %i SET user_id = %d WHERE user_id = %d', $posts, $reassign, $user_id );
			if ( null !== $sql ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
				$wpdb->query( $sql );
			}
			$this->remove_own_votes( $reassign, $own_ids );
		} else {
			$sql = $wpdb->prepare( 'UPDATE %i SET user_id = NULL WHERE user_id = %d', $posts, $user_id );
			if ( null !== $sql ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
				$wpdb->query( $sql );
			}
		}
		$sql = $wpdb->prepare( 'UPDATE %i SET last_user_id = NULL WHERE last_user_id = %d', $posts, $user_id );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}

		$this->remove_votes( $user_id );
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', Schema::table( 'userpoints' ), $user_id );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}
		$this->points->forget( $user_id );
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', Schema::table( 'userlevels' ), $user_id );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', Schema::table( 'userlimits' ), $user_id );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', Schema::table( 'userevents' ), $user_id );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', Schema::table( 'usernotices' ), $user_id );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}
		$sql = $wpdb->prepare( "DELETE FROM %i WHERE user_id = %d OR (entity_type = 'U' AND entity_id = %d)", Schema::table( 'userfavorites' ), $user_id, $user_id );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}

		foreach ( $own_ids as $post_id ) {
			$this->posts->forget( $post_id );
		}

		if ( null !== $reassign && $reassign > 0 ) {
			$this->points->update_all( $reassign );
		}

		Counts::invalidate( Counts::USERS_WITH_POINTS, Counts::FLAGGED );
	}

	/**
	 * Removes the votes and flags of a user and recounts the posts and the points of their authors.
	 *
	 * As `qa_delete_user()`, which deletes the votes with the user.
	 *
	 * @since 0.1.0
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Posts to handle at most, as the personal data eraser pages; 0 for all.
	 * @return int Number of posts the user had voted on or flagged that were handled.
	 */
	public function remove_votes( int $user_id, int $limit = 0 ): int {
		$wpdb  = DB::wpdb();
		$votes = Schema::table( 'uservotes' );

		// Posts the user voted on or flagged need their counts updated afterwards; at most $limit,
		// or all of them (a limit of PHP_INT_MAX).
		$limit = $limit > 0 ? $limit : PHP_INT_MAX;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$voted_ids = DB::int_col( $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE user_id = %d AND (vote != 0 OR flag != 0) ORDER BY post_id LIMIT %d', $votes, $user_id, $limit ) ) );

		// The rows of these posts, and those that hold neither vote nor flag.
		$ids = array() === $voted_ids ? array( 0 ) : $voted_ids;
		$sql = $wpdb->prepare(
			'DELETE FROM %i WHERE user_id = %d AND ( (vote = 0 AND flag = 0) OR post_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') )',
			array_merge( array( $votes, $user_id ), $ids )
		);
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}
		Votes::forget();

		$authors = $this->recount_voted( $voted_ids );

		foreach ( array_keys( $authors ) as $author_id ) {
			$this->points->update( $author_id, array( Points::QUESTION_VOTE_POINTS, Points::ANSWER_VOTE_POINTS, Points::COMMENT_VOTE_POINTS, Points::UPVOTES_RECEIVED, Points::DOWNVOTES_RECEIVED ) );
		}
		$this->points->update( $user_id, array( Points::QUESTION_UPVOTES, Points::QUESTION_DOWNVOTES, Points::ANSWER_UPVOTES, Points::ANSWER_DOWNVOTES, Points::COMMENT_UPVOTES, Points::COMMENT_DOWNVOTES ) );
		Counts::invalidate( Counts::FLAGGED );
		Counts::invalidate( Counts::UNUPVOTED );

		return count( $voted_ids );
	}

	/**
	 * Recounts posts after votes or flags on them were removed, as a vote does: the votes and
	 * flags, the highest vote of the answers of a question, and the hotness of a question.
	 *
	 * @since 0.1.0
	 *
	 * @param int[] $post_ids Posts.
	 * @return array<int, true> The authors of the posts, keyed by user ID.
	 */
	private function recount_voted( array $post_ids ): array {
		$authors   = array();
		$questions = array();
		foreach ( $post_ids as $post_id ) {
			$this->posts->forget( $post_id );
			$this->posts->recount_votes( $post_id );
			$this->posts->recount_flags( $post_id );

			$post = $this->posts->find( $post_id );
			if ( null !== $post && null !== $post->user_id ) {
				$authors[ $post->user_id ] = true;
			}
			// The highest vote of the answers of the question follows, as a vote does.
			if ( null !== $post && Post::ANSWER === $post->base_type() && null !== $post->parent_id ) {
				$this->posts->recount_answers( $post->parent_id );
			}
			// And the hotness of a question, which counts its own votes.
			if ( null !== $post && Post::QUESTION === $post->base_type() ) {
				$questions[ $post->id ] = true;
			}
		}
		foreach ( array_keys( $questions ) as $question_id ) {
			$this->posts->update_hotness( $question_id );
		}

		return $authors;
	}

	/**
	 * Removes the votes and flags of a user on posts that became their own, as claim() does:
	 * users cannot vote on their own posts, nor change such a vote any more.
	 *
	 * @since 0.1.0
	 *
	 * @param int   $user_id  User ID.
	 * @param int[] $post_ids Posts the user received.
	 */
	public function remove_own_votes( int $user_id, array $post_ids ): void {
		if ( array() === $post_ids ) {
			return;
		}

		$wpdb  = DB::wpdb();
		$votes = Schema::table( 'uservotes' );
		$in    = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per post; custom tables without a WordPress API.
		$voted = DB::int_col( $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE user_id = %d AND (vote != 0 OR flag != 0) AND post_id IN ($in)", array_merge( array( $votes, $user_id ), $post_ids ) ) ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder per post.
		$sql = $wpdb->prepare( "DELETE FROM %i WHERE user_id = %d AND post_id IN ($in)", array_merge( array( $votes, $user_id ), $post_ids ) );
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom tables without a WordPress API.
			$wpdb->query( $sql );
		}
		Votes::forget();

		$this->recount_voted( $voted );
		Counts::invalidate( Counts::FLAGGED, Counts::UNUPVOTED );
	}
}
