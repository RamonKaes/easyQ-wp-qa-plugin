<?php
/**
 * Confirmation, approval and blocking of users.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Users;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Events\Events;
use EasyQ\Services;
use EasyQ\Settings\Options;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks whether users confirmed their email address, were approved and are blocked.
 *
 * WordPress itself has no such states, so they are stored as user meta. Users
 * without meta count as confirmed and need no approval; this keeps existing
 * users working when the plugin is installed or the settings change.
 *
 * - Users who register through the WordPress registration form are marked as
 *   unconfirmed if the site confirms email addresses, and as waiting for
 *   approval if the site approves new users.
 * - Setting the password through the link WordPress emails confirms the address.
 *
 * @since 1.0.0
 */
final class User_Status {

	/**
	 * User meta key set while the email address is not confirmed.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const UNCONFIRMED_META = 'easyq_unconfirmed';

	/**
	 * User meta key set while the user waits for approval.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const UNAPPROVED_META = 'easyq_unapproved';

	/**
	 * User meta key set once a moderator approved the user.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const APPROVED_META = 'easyq_approved';

	/**
	 * User meta key set while the user is blocked.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const BLOCKED_META = 'easyq_blocked';

	/**
	 * Hooks the status handling into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'register_new_user', array( $this, 'mark_new_registration' ) );
		// Every other way an account comes to be: a shop, a membership plugin, a social login.
		add_action( 'user_register', array( $this, 'mark_created_user' ) );
		add_action( 'after_password_reset', array( $this, 'confirm_after_password_reset' ) );
		// The sign-up of a network, where core creates the account on its activation and never
		// fires `register_new_user` (`wpmu_activate_signup()` in `wp-includes/ms-functions.php`).
		add_action( 'wpmu_activate_user', array( $this, 'mark_activated_signup' ) );
		add_action( 'wpmu_activate_blog', array( $this, 'mark_activated_site_signup' ), 10, 2 );
	}

	/**
	 * Marks a user whose sign-up on a network was activated as waiting for approval, on the main
	 * site of the network: `wp-signup.php` runs there only. The activation by email has confirmed
	 * the address.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $user_id ID of the new user.
	 */
	public function mark_activated_signup( mixed $user_id ): void {
		if ( ! is_numeric( $user_id ) ) {
			return;
		}

		$site     = get_main_site_id();
		$switched = get_current_blog_id() !== $site && switch_to_blog( $site );
		if ( Options::get_bool( 'spam', 'moderate_users' ) ) {
			Site_Meta::update( (int) $user_id, self::UNAPPROVED_META, 1 );
		}
		if ( $switched ) {
			restore_current_blog();
		}
	}

	/**
	 * Marks a user who signed up with a site of their own, as `mark_activated_signup()` marks a
	 * user alone: core then fires `wpmu_activate_blog` instead of `wpmu_activate_user`.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $blog_id ID of the new site, unused: the user waits on the main site.
	 * @param mixed $user_id ID of the new user.
	 */
	public function mark_activated_site_signup( mixed $blog_id, mixed $user_id ): void {
		unset( $blog_id );
		$this->mark_activated_signup( $user_id );
	}

	/**
	 * Marks a user whose account was just created as waiting for approval, whoever created it:
	 * core fires `user_register` for every new account (`wp_insert_user()` in
	 * wp-includes/user.php), also for those a shop or a membership plugin creates, which
	 * `register_new_user` never sees (F-545). An account an administrator adds does not wait:
	 * who may create users on the users screen, through the REST API of core or at the command
	 * line has looked at the user already.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $user_id ID of the new user.
	 */
	public function mark_created_user( mixed $user_id ): void {
		if ( ! is_numeric( $user_id ) || ! Options::get_bool( 'spam', 'moderate_users' ) || current_user_can( 'create_users' ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		Site_Meta::update( (int) $user_id, self::UNAPPROVED_META, 1 );
	}

	/**
	 * Marks a user who registered through the registration form.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public function mark_new_registration( int $user_id ): void {
		if ( Options::get_bool( 'spam', 'confirm_user_emails' ) ) {
			update_user_meta( $user_id, self::UNCONFIRMED_META, 1 );
		}

		if ( Options::get_bool( 'spam', 'moderate_users' ) ) {
			Site_Meta::update( $user_id, self::UNAPPROVED_META, 1 );
		}
	}

	/**
	 * Confirms the email address of a user who set a password through the emailed link.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user User.
	 */
	public function confirm_after_password_reset( WP_User $user ): void {
		self::confirm( new Actor( $user->ID ), $user->ID );
	}

	/**
	 * Checks whether the email address of a user is confirmed.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_confirmed( int $user_id ): bool {
		return '' === get_user_meta( $user_id, self::UNCONFIRMED_META, true );
	}

	/**
	 * Checks whether a user waits for approval.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function awaits_approval( int $user_id ): bool {
		return '' !== Site_Meta::get( $user_id, self::UNAPPROVED_META );
	}

	/**
	 * Checks whether a moderator approved a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_approved( int $user_id ): bool {
		return '' !== Site_Meta::get( $user_id, self::APPROVED_META );
	}

	/**
	 * Checks whether a user is blocked.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_blocked( int $user_id ): bool {
		return '' !== Site_Meta::get( $user_id, self::BLOCKED_META );
	}

	/**
	 * Marks the email address of a user as confirmed.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor   Who confirms.
	 * @param int   $user_id User ID.
	 */
	public static function confirm( Actor $actor, int $user_id ): void {
		if ( self::is_confirmed( $user_id ) ) {
			return;
		}

		delete_user_meta( $user_id, self::UNCONFIRMED_META );
		Events::dispatch( 'u_confirmed', array( 'user_id' => $user_id ), $actor );
	}

	/**
	 * Marks the email address of a user as not confirmed, e.g. after it changed.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public static function unconfirm( int $user_id ): void {
		update_user_meta( $user_id, self::UNCONFIRMED_META, 1 );
	}

	/**
	 * Approves a user.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor   Moderator.
	 * @param int   $user_id User ID.
	 */
	public static function approve( Actor $actor, int $user_id ): void {
		if ( ( self::is_approved( $user_id ) && ! self::awaits_approval( $user_id ) ) || ! self::may_be_approved( $user_id ) ) {
			return;
		}

		Site_Meta::delete( $user_id, self::UNAPPROVED_META );
		Site_Meta::update( $user_id, self::APPROVED_META, 1 );

		Events::dispatch(
			'u_level',
			array(
				'user_id' => $user_id,
				'level'   => Levels::APPROVED,
			),
			$actor
		);
	}

	/**
	 * Puts a user back into the queue of users awaiting approval.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public static function unapprove( int $user_id ): void {
		Site_Meta::update( $user_id, self::UNAPPROVED_META, 1 );
		Site_Meta::delete( $user_id, self::APPROVED_META );
	}

	/**
	 * Checks whether a user may be approved: not while blocked, as Question2Answer offers the
	 * approve button (`qa-include/pages/user-profile.php:112-116`).
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function may_be_approved( int $user_id ): bool {
		return ! self::is_blocked( $user_id );
	}

	/**
	 * Checks whether a user may be blocked: only below the level Moderator, counting category
	 * levels, as Question2Answer offers the button (`qa-include/pages/user-profile.php:264`).
	 * Unblocking has no such limit: a user blocked before they became a moderator, also through
	 * their role in WordPress, could not be unblocked otherwise (F-552).
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function may_be_blocked( int $user_id ): bool {
		return ( Services::user_levels()->maximum_level( $user_id ) ?? Levels::BASIC ) < Levels::MODERATOR;
	}

	/**
	 * Checks whether an actor may approve, block and unblock a user, as Question2Answer lets a
	 * moderator do it on the profile page (`qa-include/pages/user-profile.php`): with the level
	 * of the whole site, not themselves, and only users below their own level, unless they are
	 * a super administrator. Who may edit
	 * the user in WordPress may too, as on the screens of core.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor   Moderator.
	 * @param int   $user_id User ID.
	 * @return bool
	 */
	public static function may_moderate( Actor $actor, int $user_id ): bool {
		if ( null === $actor->user_id || $actor->user_id === $user_id || false === get_userdata( $user_id ) ) {
			return false;
		}
		if ( user_can( $actor->user_id, 'edit_user', $user_id ) ) {
			return true;
		}

		// The level of the whole site, as `qa_get_logged_in_level()`: a level in one category
		// moderates its posts, not users. The user counts with their highest level, the stricter side.
		$levels = Services::user_levels();
		$level  = $levels->level( $actor->user_id ) ?? Levels::BASIC;
		$target = $levels->maximum_level( $user_id ) ?? Levels::BASIC;

		return $level >= Levels::MODERATOR && ( $level >= Levels::SUPER || $level > $target ) && ! self::is_blocked( $actor->user_id );
	}

	/**
	 * Blocks a user from posting, voting and changing anything.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor   Moderator.
	 * @param int   $user_id User ID.
	 */
	public static function block( Actor $actor, int $user_id ): void {
		if ( self::is_blocked( $user_id ) || ! self::may_be_blocked( $user_id ) ) {
			return;
		}

		Site_Meta::update( $user_id, self::BLOCKED_META, 1 );
		Events::dispatch( 'u_block', array( 'user_id' => $user_id ), $actor );
	}

	/**
	 * Unblocks a user, of any level.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor $actor   Moderator.
	 * @param int   $user_id User ID.
	 */
	public static function unblock( Actor $actor, int $user_id ): void {
		if ( ! self::is_blocked( $user_id ) ) {
			return;
		}

		Site_Meta::delete( $user_id, self::BLOCKED_META );
		Events::dispatch( 'u_unblock', array( 'user_id' => $user_id ), $actor );
	}

	/**
	 * Checks whether an actor may hide all posts of a user, as Question2Answer offers it on the
	 * profile page (`dohideall` in `qa-include/pages/user-profile.php`): who may block the user,
	 * with the permission to hide posts on the level of the whole site (`qa_user_permit_error()`).
	 *
	 * @since 1.1.0
	 *
	 * @param Actor $actor   Moderator.
	 * @param int   $user_id User ID.
	 * @return bool
	 */
	public static function may_hide_posts( Actor $actor, int $user_id ): bool {
		return self::may_moderate( $actor, $user_id ) && self::may_be_blocked( $user_id )
			&& null === Services::permissions()->error( 'permit_hide_show', $actor );
	}

	/**
	 * Returns the visible and queued questions, answers and comments of a user, as
	 * `qa_db_get_user_visible_postids()` of Question2Answer (`qa-include/db/admin.php`).
	 *
	 * @since 1.1.0
	 *
	 * @param int $user_id User ID.
	 * @return int[] Post IDs, comments and answers before their questions.
	 */
	public static function visible_post_ids( int $user_id ): array {
		$wpdb = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		return DB::int_col( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE user_id = %d AND type IN ('Q', 'A', 'C', 'Q_QUEUED', 'A_QUEUED', 'C_QUEUED') ORDER BY FIELD(LEFT(type, 1), 'C', 'A', 'Q'), id", Schema::table( 'posts' ), $user_id ) ) );
	}
}
