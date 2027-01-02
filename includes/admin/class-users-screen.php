<?php
/**
 * Q&A additions to the users list.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Actor;
use EasyQ\Capabilities;
use EasyQ\Services;
use EasyQ\Users\Levels;
use EasyQ\Users\User_Status;
use WP_User_Query;
use EasyQ\Users\Site_Meta;
use EasyQ\Util\Number;

defined( 'ABSPATH' ) || exit;

/**
 * Adds level and points columns, views for users awaiting approval and blocked
 * users, and bulk actions to approve, block and unblock users.
 *
 * @since 1.0.0
 */
final class Users_Screen {

	/**
	 * Bulk actions of easyQ on the users list.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const BULK_ACTIONS = array( 'easyq_approve', 'easyq_block', 'easyq_unblock' );

	/**
	 * Query argument that selects a view.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const VIEW_ARG = 'easyq_status';

	/**
	 * The list table whose points are loaded.
	 *
	 * @since 1.0.0
	 *
	 * @var \WP_Users_List_Table|null
	 */
	private ?\WP_Users_List_Table $primed = null;

	/**
	 * Hooks the additions into the users screen.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_filter( 'manage_users_columns', array( $this, 'columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'column_value' ), 10, 3 );
		add_filter( 'views_users', array( $this, 'views' ) );
		add_filter( 'users_list_table_query_args', array( $this, 'list_query_args' ) );
		add_filter( 'bulk_actions-users', array( $this, 'bulk_actions' ) );
		add_filter( 'user_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_action( 'load-users.php', array( $this, 'handle_bulk_request' ) );
		add_action( 'load-users.php', array( Help::class, 'add_to_users_list' ) );
		add_action( 'load-users.php', array( $this, 'add_notice' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
	}

	/**
	 * Removes the result of a bulk action from the address once it is shown, as core does.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $args Query arguments to remove.
	 * @return mixed
	 */
	public function removable_query_args( mixed $args ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $args ) ) {
			return $args;
		}

		return array_merge( $args, array( 'easyq_done', 'easyq_count' ) );
	}

	/**
	 * Adds the level and points columns.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $columns Columns.
	 * @return mixed The columns with the level and the points; any other value as it came.
	 */
	public function columns( mixed $columns ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $columns ) ) {
			return $columns;
		}

		// Core prints column labels as HTML.
		$columns['easyq_level']  = esc_html__( 'Q&A level', 'easyq' );
		$columns['easyq_points'] = esc_html__( 'Points', 'easyq' );

		return $columns;
	}

	/**
	 * Returns the value of a Q&A column.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $output  Output so far.
	 * @param string $column  Column name.
	 * @param int    $user_id User ID.
	 * @return mixed
	 */
	public function column_value( mixed $output, string $column, int $user_id ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_string( $output ) ) {
			return $output;
		}

		if ( 'easyq_points' === $column ) {
			$this->prime_points();
			return esc_html( number_format_i18n( Services::points()->get( $user_id ) ) );
		}

		if ( 'easyq_level' !== $column ) {
			return $output;
		}

		$level  = Services::user_levels()->level( $user_id ) ?? Levels::BASIC;
		$labels = array( Levels::labels()[ $level ] ?? (string) $level );

		if ( User_Status::awaits_approval( $user_id ) ) {
			$labels[] = __( 'awaiting approval', 'easyq' );
		}
		if ( User_Status::is_blocked( $user_id ) ) {
			$labels[] = __( 'blocked', 'easyq' );
		}

		return esc_html( implode( ', ', $labels ) );
	}

	/**
	 * Loads the points and the levels in categories of every user of the list at once, at its first row.
	 *
	 * Core primes the meta of the users it lists (`cache_users()`), not the points of easyQ;
	 * the list table is the global that `wp-admin/users.php` sets.
	 *
	 * @since 1.0.0
	 */
	private function prime_points(): void {
		global $wp_list_table;

		if ( ! $wp_list_table instanceof \WP_Users_List_Table || $this->primed === $wp_list_table ) {
			return;
		}

		$this->primed = $wp_list_table;
		$user_ids     = array_map( static fn ( mixed $user ): int => $user instanceof \WP_User ? $user->ID : 0, (array) $wp_list_table->items );
		Services::points()->prime( $user_ids );
		// The row actions ask for the levels in categories of each user.
		Services::user_levels()->prime_category_levels( $user_ids );
	}

	/**
	 * Adds the views "Awaiting approval" and "Blocked".
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $views Views as HTML links.
	 * @return mixed The views with the two of easyQ; any other value as it came.
	 */
	public function views( mixed $views ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $views ) ) {
			return $views;
		}

		if ( ! current_user_can( Capabilities::MODERATE ) ) {
			return $views;
		}

		$current = $this->current_view();
		$items   = array(
			'unapproved' => array( _x( 'Awaiting approval', 'users view', 'easyq' ), Site_Meta::key( User_Status::UNAPPROVED_META ) ),
			'blocked'    => array( _x( 'Blocked', 'users view', 'easyq' ), Site_Meta::key( User_Status::BLOCKED_META ) ),
		);

		foreach ( $items as $view => [ $label, $meta_key ] ) {
			$count = self::count_with_meta( $meta_key, 'blocked' === $view );
			if ( 0 === $count && $current !== $view ) {
				continue;
			}

			$views[ 'easyq_' . $view ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( add_query_arg( self::VIEW_ARG, $view, admin_url( 'users.php' ) ) ),
				$current === $view ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return $views;
	}

	/**
	 * Limits the users list to the selected view.
	 *
	 * Hooked on the arguments of the list table only, as core offers them, so that other user
	 * queries on the screen, such as the counts of the views, stay as they are.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $args Arguments of the `WP_User_Query` of the users list table.
	 * @return mixed The arguments limited to the view; any other value as it came.
	 */
	public function list_query_args( mixed $args ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $args ) ) {
			return $args;
		}

		if ( ! current_user_can( Capabilities::MODERATE ) ) {
			return $args;
		}

		$meta_key = match ( $this->current_view() ) {
			'unapproved' => Site_Meta::key( User_Status::UNAPPROVED_META ),
			'blocked'    => Site_Meta::key( User_Status::BLOCKED_META ),
			default      => null,
		};

		if ( null !== $meta_key ) {
			$meta_query         = is_array( $args['meta_query'] ?? null ) ? $args['meta_query'] : array();
			$meta_query[]       = array(
				'key'     => $meta_key,
				'compare' => 'EXISTS',
			);
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Indexed by WordPress.
			// A user of the network may be blocked on a site without being its member (a profile of
			// the Q&A area can be blocked from the frontend): the key of the site finds them, as the
			// list of the network does without a site (`blog_id` 0, wp-admin/includes/class-wp-ms-users-list-table.php:52).
			if ( 'blocked' === $this->current_view() && is_multisite() ) {
				$args['blog_id'] = 0;
			}
		}

		return $args;
	}

	/**
	 * Adds the bulk actions.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $actions Bulk actions.
	 * @return mixed The bulk actions with those of easyQ; any other value as it came.
	 */
	public function bulk_actions( mixed $actions ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $actions ) ) {
			return $actions;
		}

		if ( current_user_can( Capabilities::MODERATE ) ) {
			$actions['easyq_approve'] = __( 'Approve for Q&A', 'easyq' );
			$actions['easyq_block']   = __( 'Block in Q&A', 'easyq' );
			$actions['easyq_unblock'] = __( 'Unblock in Q&A', 'easyq' );
		}

		return $actions;
	}

	/**
	 * Adds the actions of a moderator to the row of a user: approve while the user waits, block
	 * or unblock. Each is the bulk action for this one user, sent as core sends its row action
	 * "Remove" (`wp-admin/includes/class-wp-users-list-table.php`: `users.php?action=remove`
	 * with the nonce `bulk-users`), so one handler carries out both.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $actions Row actions as HTML links.
	 * @param mixed $user    User of the row.
	 * @return mixed The row actions with those of easyQ; any other value as it came.
	 */
	public function row_actions( mixed $actions, mixed $user ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $actions ) || ! $user instanceof \WP_User || ! current_user_can( Capabilities::MODERATE ) || ! User_Status::may_moderate( Actor::current(), $user->ID ) ) {
			return $actions;
		}

		$this->prime_points();
		$labels = array(
			'easyq_approve' => __( 'Approve for Q&A', 'easyq' ),
			'easyq_block'   => __( 'Block in Q&A', 'easyq' ),
			'easyq_unblock' => __( 'Unblock in Q&A', 'easyq' ),
		);
		foreach ( $labels as $action => $label ) {
			// Approve only while the user waits, unblock only while blocked.
			$applies = match ( $action ) {
				'easyq_approve' => User_Status::awaits_approval( $user->ID ),
				'easyq_unblock' => User_Status::is_blocked( $user->ID ),
				default         => true,
			};
			if ( ! $applies || ! self::offered( $action, $user->ID ) ) {
				continue;
			}

			$actions[ $action ] = sprintf(
				'<a href="%s">%s</a>',
				esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'action'  => $action,
								'users[]' => $user->ID,
							),
							'users.php'
						),
						'bulk-users'
					)
				),
				esc_html( $label )
			);
		}

		return $actions;
	}

	/**
	 * Tells whether an action is offered for a user, as the profile offers it: approve not while
	 * blocked, block below Moderator, unblock while blocked.
	 *
	 * @since 1.1.0
	 *
	 * @param string $action  One of `BULK_ACTIONS`.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	private static function offered( string $action, int $user_id ): bool {
		return match ( $action ) {
			'easyq_approve' => User_Status::may_be_approved( $user_id ),
			'easyq_block'   => ! User_Status::is_blocked( $user_id ) && User_Status::may_be_blocked( $user_id ),
			default         => User_Status::is_blocked( $user_id ),
		};
	}

	/**
	 * Returns the number of users who wait for approval, for those who can approve them on the
	 * users screen; 0 for everyone else.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public static function awaiting_count(): int {
		if ( ! current_user_can( Capabilities::MODERATE ) || ! current_user_can( 'list_users' ) ) {
			return 0;
		}

		return self::count_with_meta( Site_Meta::key( User_Status::UNAPPROVED_META ) );
	}

	/**
	 * Returns the address of the view of the users who wait for approval.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public static function awaiting_url(): string {
		return add_query_arg( self::VIEW_ARG, 'unapproved', admin_url( 'users.php' ) );
	}

	/**
	 * Carries out a bulk action of easyQ on the users list, on the request the form sends.
	 *
	 * Core runs `handle_bulk_actions-users` only after it redirected the form to an address
	 * without `_wpnonce` (the `default` branch of `wp-admin/users.php`), so the nonce can only be
	 * verified before that, here, as core verifies its own bulk actions with
	 * `check_admin_referer( 'bulk-users' )`.
	 *
	 * @since 1.0.0
	 */
	public function handle_bulk_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The nonce is verified once the action is ours.
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) && '-1' !== $_REQUEST['action'] ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( '' === $action && isset( $_REQUEST['action2'] ) && is_string( $_REQUEST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_REQUEST['action2'] ) );
		}
		$user_ids = isset( $_REQUEST['users'] ) && is_array( $_REQUEST['users'] ) ? array_map( array( Number::class, 'id' ), (array) wp_unslash( $_REQUEST['users'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each ID is read by Number::id().
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $action, self::BULK_ACTIONS, true ) ) {
			return;
		}

		check_admin_referer( 'bulk-users' );
		if ( ! current_user_can( Capabilities::MODERATE ) ) {
			Refusal::stop( __( 'Sorry, you are not allowed to moderate users.', 'easyq' ) );
		}

		$back = remove_query_arg( array( 'action', 'action2', 'users', '_wpnonce', '_wp_http_referer', 'easyq_done', 'easyq_count' ), (string) wp_get_referer() );
		wp_safe_redirect(
			add_query_arg(
				array(
					'easyq_done'  => $action,
					'easyq_count' => $this->perform( $action, $user_ids, Actor::current() ),
				),
				'' === $back ? admin_url( 'users.php' ) : $back
			)
		);
		// Not covered: exit after the redirect; Users_Screen_Test reads the address through a throwing wp_redirect filter.
		exit;
	}

	/**
	 * Carries out a bulk action on users the actor may edit, never on the actor.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action   Bulk action, one of `BULK_ACTIONS`.
	 * @param int[]  $user_ids Selected users.
	 * @param Actor  $actor    Who acts.
	 * @return int Number of users changed.
	 */
	public function perform( string $action, array $user_ids, Actor $actor ): int {
		$count = 0;
		foreach ( $user_ids as $user_id ) {
			// What the profile offers.
			if ( ! self::offered( $action, $user_id ) || ! User_Status::may_moderate( $actor, $user_id ) ) {
				continue;
			}

			match ( $action ) {
				'easyq_approve' => User_Status::approve( $actor, $user_id ),
				'easyq_block'   => User_Status::block( $actor, $user_id ),
				default         => User_Status::unblock( $actor, $user_id ),
			};
			++$count;
		}

		return $count;
	}

	/**
	 * Hooks the notice of a bulk action on the users screen of the site only, as core prints the
	 * messages of its bulk actions on that screen alone (`$messages` in `wp-admin/users.php`), so
	 * that a link cannot show "42 users blocked." on another screen.
	 *
	 * @since 1.1.0
	 */
	public function add_notice(): void {
		// The bulk actions are offered on the users screen of the site (`bulk_actions-users`), not of the network.
		if ( ! is_network_admin() ) {
			add_action( 'admin_notices', array( $this, 'notice' ) );
		}
	}

	/**
	 * Confirms a bulk action.
	 *
	 * @since 1.0.0
	 */
	public function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only displays the result of a verified action.
		$action = isset( $_GET['easyq_done'] ) && is_string( $_GET['easyq_done'] ) ? sanitize_key( wp_unslash( $_GET['easyq_done'] ) ) : '';
		$count  = Number::int_in_range( isset( $_GET['easyq_count'] ) && is_string( $_GET['easyq_count'] ) ? sanitize_text_field( wp_unslash( $_GET['easyq_count'] ) ) : null, 0 ) ?? 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$messages = array(
			/* translators: %s: number of users. */
			'easyq_approve' => _n( '%s user approved.', '%s users approved.', $count, 'easyq' ),
			/* translators: %s: number of users. */
			'easyq_block'   => _n( '%s user blocked.', '%s users blocked.', $count, 'easyq' ),
			/* translators: %s: number of users. */
			'easyq_unblock' => _n( '%s user unblocked.', '%s users unblocked.', $count, 'easyq' ),
		);

		if ( ! isset( $messages[ $action ] ) ) {
			return;
		}

		wp_admin_notice(
			esc_html( sprintf( $messages[ $action ], number_format_i18n( $count ) ) ),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Returns the selected view.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function current_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selecting a list view does not change data.
		return isset( $_GET[ self::VIEW_ARG ] ) && is_string( $_GET[ self::VIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW_ARG ] ) ) : '';
	}

	/**
	 * Counts users with a meta key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $meta_key Meta key.
	 * @param bool   $network  Whether users of the network who are not members of the site count.
	 * @return int
	 */
	private static function count_with_meta( string $meta_key, bool $network = false ): int {
		$args = array(
			'meta_key'     => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed by WordPress.
			'meta_compare' => 'EXISTS',
			'count_total'  => true,
			'fields'       => 'ID',
			'number'       => 1,
		);
		if ( $network && is_multisite() ) {
			$args['blog_id'] = 0;
		}
		$query = new WP_User_Query( $args );

		return $query->get_total();
	}
}
