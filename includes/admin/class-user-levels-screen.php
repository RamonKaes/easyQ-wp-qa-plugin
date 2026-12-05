<?php
/**
 * Q&A level of a user, for the administrators of a site.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Actor;
use EasyQ\Util\Number;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Sets the level, the levels in categories and the bonus points of a user from the users
 * list of a site.
 *
 * The Q&A section of the profile (`Profile_Screen`) sits on `user-edit.php`, which core
 * opens on a network only to those who may manage the users of the network
 * (`wp-admin/user-edit.php`, `edit_user` in `map_meta_cap()`). The level is a rank on the
 * site, as the role is, and core lets the administrators of a site change roles with
 * `promote_user` (`wp-admin/users.php`, case `promote`), for members of the site. This
 * screen does the same for the rank in the Q&A area: reached from a row action of the users
 * list, checked with `promote_user` and the membership, saved with the rules of the profile.
 *
 * @since 1.0.0
 */
final class User_Levels_Screen {

	/**
	 * Page slug.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PAGE = 'easyq-user-level';

	/**
	 * Nonce action, followed by the user ID.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const NONCE = 'easyq-user-level_';

	/**
	 * Hooks the screen into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_filter( 'user_row_actions', array( $this, 'row_actions' ), 10, 2 );
	}

	/**
	 * Adds the screen, without a menu item of its own: it belongs to one user, as the screen
	 * that edits a user, under Users.
	 *
	 * @since 1.0.0
	 */
	public function add_menu(): void {
		$hook = add_submenu_page( '', __( 'Q&A Level', 'easyq' ), '', 'promote_users', self::PAGE, array( $this, 'render' ) );
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Returns the address of the screen for a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function url( int $user_id ): string {
		return add_query_arg(
			array(
				'page'    => self::PAGE,
				'user_id' => $user_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Tells whether the current user may set the rank of a user here.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_edit( int $user_id ): bool {
		if ( ! current_user_can( 'promote_user', $user_id ) ) {
			return false;
		}

		// As core changes roles: only of members of the site.
		if ( is_multisite() && ! is_user_member_of_blog( $user_id ) ) {
			return false;
		}

		// The rules of the profile: managers of the Q&A area, not on their own account, up to their own level.
		return ( new Profile_Screen() )->may_set_rank( Actor::current(), $user_id );
	}

	/**
	 * Adds the row action to the users list.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $actions Row actions.
	 * @param mixed $user    User of the row.
	 * @return mixed
	 */
	public function row_actions( mixed $actions, mixed $user ): mixed {
		if ( ! is_array( $actions ) || ! $user instanceof WP_User || ! self::can_edit( $user->ID ) ) {
			return $actions;
		}

		$actions['easyq-level'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url( self::url( $user->ID ) ),
			/* translators: %s: user name. */
			esc_attr( sprintf( __( 'Change the Q&A level of %s', 'easyq' ), $user->display_name ) ),
			esc_html__( 'Q&A Level', 'easyq' )
		);

		return $actions;
	}

	/**
	 * Returns the user of the request.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private static function requested_user(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects the user; changes are verified in load().
		return isset( $_REQUEST['user_id'] ) && is_string( $_REQUEST['user_id'] ) ? Number::id( sanitize_text_field( wp_unslash( $_REQUEST['user_id'] ) ) ) : 0;
	}

	/**
	 * Checks the request and saves a submitted form before the page starts.
	 *
	 * @since 1.0.0
	 */
	public function load(): void {
		// Help as core's screens give it.
		get_current_screen()?->add_help_tab(
			array(
				'id'      => 'easyq-overview',
				'title'   => __( 'Overview', 'easyq' ),
				'content' => '<p>' . esc_html__( 'The level of a user in the Q&A area, their levels in categories and their bonus points. A level in a category also applies to its subcategories. You can give levels up to your own, not to yourself, as you change roles on the users list.', 'easyq' ) . '</p>',
			)
		);
		Q2A_Guide::add_help_tab( 'user-level' );
		Help::sidebar();

		$user_id = self::requested_user();
		if ( ! get_userdata( $user_id ) instanceof WP_User || ! self::can_edit( $user_id ) ) {
			Refusal::stop( __( 'Sorry, you are not allowed to edit this user.', 'easyq' ) );
		}

		// A screen without a menu item has no title and no parent menu for core to find
		// (get_admin_page_title(), get_admin_page_parent()). It gets both, on its own request,
		// from the globals core reads: its title, and the users list as its parent, as core's
		// screen that edits a user sets `$parent_file = 'users.php'`.
		global $title, $_wp_real_parent_file;
		$title = __( 'Q&A Level', 'easyq' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Read by admin-header.php.
		if ( ! is_array( $_wp_real_parent_file ) ) {
			$_wp_real_parent_file = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core's map of parent menus, see below.
		}
		$_wp_real_parent_file[''] = 'users.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Read by get_admin_page_parent() for the pages without a menu item.

		if ( ! isset( $_POST['submit'] ) ) {
			return;
		}

		check_admin_referer( self::NONCE . $user_id );
		$this->save( $user_id, wp_unslash( $_POST ) );

		wp_safe_redirect( add_query_arg( 'updated', '1', self::url( $user_id ) ) );
		exit;
	}

	/**
	 * Saves the rank of a user as the current user, with the rules of the profile.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $user_id User ID.
	 * @param mixed $input   Submitted values, unslashed.
	 * @return bool Whether the current user may set the rank here.
	 */
	public function save( int $user_id, mixed $input ): bool {
		if ( ! is_array( $input ) || ! self::can_edit( $user_id ) ) {
			return false;
		}

		$values = array();
		foreach ( array( 'easyq_bonus', 'easyq_level', 'easyq_category_levels' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$values[ $key ] = map_deep( $input[ $key ], 'sanitize_text_field' );
			}
		}
		( new Profile_Screen() )->save_rank( $user_id, $values, Actor::current() );

		return true;
	}

	/**
	 * Outputs the screen.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		$user = get_userdata( self::requested_user() );
		if ( ! $user instanceof WP_User ) {
			return;
		}

		echo '<div class="wrap">';
		/* translators: %s: user name. */
		printf( '<h1 class="wp-heading-inline">%s</h1>', esc_html( sprintf( __( 'Q&A Level of %s', 'easyq' ), $user->display_name ) ) );
		echo '<hr class="wp-header-end" />';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows the result of a verified save.
		if ( isset( $_GET['updated'] ) ) {
			wp_admin_notice(
				esc_html__( 'User updated.', 'easyq' ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}

		printf( '<p><a href="%s">%s</a></p>', esc_url( admin_url( 'users.php' ) ), esc_html__( '← Go to Users', 'easyq' ) );
		echo '<form method="post" action="' . esc_url( self::url( $user->ID ) ) . '">';
		wp_nonce_field( self::NONCE . $user->ID );
		echo '<table class="form-table" role="presentation">';
		( new Profile_Screen() )->render_rank_rows( Actor::current(), $user );
		echo '</table>';
		submit_button( __( 'Update User', 'easyq' ) );
		echo '</form></div>';
	}
}
