<?php
/**
 * Moderation screen.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Actor;
use EasyQ\Capabilities;
use EasyQ\Posts\Moderation_Query;
use EasyQ\REST\Controller;
use EasyQ\REST\Post_Actions;
use EasyQ\REST\IPs_Controller;
use EasyQ\Services;
use EasyQ\Limits\IP_Blocks;
use EasyQ\Util\Number;
use WP_Admin_Bar;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Lists questions, answers and comments for moderators, with the posts awaiting
 * approval counted in the menu and the admin bar, and blocks IP addresses.
 *
 * Replaces the Question2Answer pages `admin/moderate`, `admin/flagged`,
 * `admin/hidden` and `ip/{ip}`. Every action goes through the REST API, so the
 * same checks apply as on the site.
 *
 * @since 1.0.0
 */
final class Posts_Screen {

	/**
	 * The list table, built when the screen loads, as `wp-admin/edit.php` builds its own, so
	 * that Screen Options can offer its columns.
	 *
	 * @since 1.0.0
	 *
	 * @var Posts_List_Table|null
	 */
	private ?Posts_List_Table $table = null;

	/**
	 * Page slug of the screen.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PAGE = 'easyq-posts';

	/**
	 * User option with the number of posts per page, set under Screen Options.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PER_PAGE_OPTION = 'easyq_posts_per_page';

	/**
	 * Number of posts per page until a user sets one, as on core's list screens.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const PER_PAGE_DEFAULT = 20;

	/**
	 * Actions of the IP address panel.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const IP_ACTIONS = array( 'block', 'unblock', 'hide-all' );

	/**
	 * Hooks the screen into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 10 );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_node' ), 60 );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
		// Core saves screen options before the admin menu exists, so the filter is added here.
		add_filter( 'set_screen_option_' . self::PER_PAGE_OPTION, array( $this, 'save_per_page' ), 10, 3 );
	}

	/**
	 * Removes the result of an action from the address once it is shown, as core does.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $args Query arguments.
	 * @return mixed
	 */
	public function removable_query_args( mixed $args ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $args ) ) {
			return $args;
		}

		return array_merge( $args, array( 'easyq_did', 'easyq_done', 'easyq_failed' ) );
	}

	/**
	 * Adds the screen to the easyQ menu, with the number of posts awaiting approval.
	 *
	 * @since 1.0.0
	 */
	public function add_menu(): void {
		$count = current_user_can( Capabilities::MODERATE ) ? Services::moderation_query()->count( Actor::current(), 'pending' ) : 0;
		$label = __( 'Posts', 'easyq' );
		if ( $count > 0 ) {
			$label .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
				$count,
				esc_html( number_format_i18n( $count ) ),
				/* translators: %s: number of posts. */
				esc_html( sprintf( _n( '%s post awaiting approval', '%s posts awaiting approval', $count, 'easyq' ), number_format_i18n( $count ) ) )
			);
		}

		$hook = add_submenu_page( Dashboard_Screen::PAGE, __( 'Q&A Posts', 'easyq' ), $label, Capabilities::MODERATE, self::PAGE, array( $this, 'render' ) );
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Adds the number of posts awaiting approval to the admin bar.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Admin_Bar $admin_bar Admin bar.
	 */
	public function add_admin_bar_node( WP_Admin_Bar $admin_bar ): void {
		if ( ! current_user_can( Capabilities::MODERATE ) ) {
			return;
		}

		$count = Services::moderation_query()->count( Actor::current(), 'pending' );
		if ( 0 === $count ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'easyq-pending',
				'title' => sprintf(
					'<span aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span>',
					/* translators: %s: number of posts. */
					esc_html( sprintf( __( 'Q&A %s', 'easyq' ), number_format_i18n( $count ) ) ),
					/* translators: %s: number of posts. */
					esc_html( sprintf( _n( '%s Q&A post awaiting approval', '%s Q&A posts awaiting approval', $count, 'easyq' ), number_format_i18n( $count ) ) )
				),
				'href'  => self::url( array( 'view' => 'pending' ) ),
			)
		);
	}

	/**
	 * Returns the address of the screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, int|string> $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Returns the address of a row action, with its nonce and the current filters.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action Action.
	 * @param int    $id     Post ID.
	 * @return string
	 */
	public static function action_url( string $action, int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => $action,
					'post'   => $id,
				),
				self::url( self::filter_args( self::filters() ) )
			),
			'easyq-post-' . $action . '_' . $id
		);
	}

	/**
	 * Carries out a row, bulk or IP action before the screen is shown, then redirects.
	 *
	 * @since 1.0.0
	 */
	public function load(): void {
		// Help as core's screens give it.
		Help::add( null === self::filters()['ip'] ? 'posts' : 'ip' );
		$this->table = new Posts_List_Table( self::filters() );
		get_current_screen()?->set_screen_reader_content(
			array(
				'heading_views'      => __( 'Filter posts list', 'easyq' ),
				'heading_pagination' => __( 'Posts list navigation', 'easyq' ),
				'heading_list'       => __( 'Posts list', 'easyq' ),
			)
		);

		// Posts per page under Screen Options, as on core's Posts and Comments screens.
		add_screen_option(
			'per_page',
			array(
				'default' => self::PER_PAGE_DEFAULT,
				'option'  => self::PER_PAGE_OPTION,
			)
		);

		$redirect = $this->handle();
		if ( null !== $redirect ) {
			wp_safe_redirect( $redirect );
			// Not covered: exit ends the process of the test; the redirect before it is tested.
			exit;
		}

		// A filter or search sends the nonce field of the list along; as `wp-admin/edit.php`, the
		// address of the list then goes on without it.
		$redirect = $this->without_form_fields();
		if ( null !== $redirect ) {
			// Not covered: redirect and exit; the address is tested through without_form_fields() (Admin_Capabilities_Test).
			wp_safe_redirect( $redirect );
			// Not covered: exit ends the process of the test; the redirect before it is tested.
			exit;
		}
	}

	/**
	 * Returns the address of the list without `_wpnonce` and `_wp_http_referer` after a filter or
	 * search, as `wp-admin/edit.php` redirects, or null if there is nothing to remove.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null
	 */
	public function without_form_fields(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the address is cleaned; nothing changes.
		if ( empty( $_GET['_wp_http_referer'] ) ) {
			return null;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return remove_query_arg( array( '_wp_http_referer', '_wpnonce' ), '' === $uri ? self::url( array() ) : $uri );
	}

	/**
	 * Saves the number of posts per page from Screen Options, within the range core allows
	 * for its own lists.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $screen_option Value to save; false to skip saving.
	 * @param string $option        Option name.
	 * @param mixed  $value         Submitted value.
	 * @return int|false
	 */
	public function save_per_page( mixed $screen_option, string $option, mixed $value ): int|false {
		$per_page = is_numeric( $value ) ? (int) $value : 0;

		return $per_page >= 1 && $per_page <= 999 ? $per_page : false;
	}

	/**
	 * Carries out the requested action.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Address to go to afterwards, or null if nothing was requested.
	 */
	public function handle(): ?string {
		$filters = self::filters();
		$back    = self::url( self::filter_args( $filters ) );

		// phpcs:disable WordPress.Security.NonceVerification -- Nonces are checked below, for each kind of action.
		$ip_action = isset( $_POST['easyq_ip_action'] ) && is_string( $_POST['easyq_ip_action'] ) ? sanitize_key( $_POST['easyq_ip_action'] ) : '';
		$action    = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) && '-1' !== $_REQUEST['action'] ? sanitize_key( $_REQUEST['action'] ) : '';
		if ( '' === $action && isset( $_REQUEST['action2'] ) && is_string( $_REQUEST['action2'] ) && '-1' !== $_REQUEST['action2'] ) {
			$action = sanitize_key( $_REQUEST['action2'] );
		}
		$ids = isset( $_REQUEST['post'] ) && ( is_array( $_REQUEST['post'] ) || is_string( $_REQUEST['post'] ) ) ? array_values( array_filter( wp_parse_id_list( wp_unslash( $_REQUEST['post'] ) ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification

		if ( in_array( $ip_action, self::IP_ACTIONS, true ) && null !== $filters['ip'] ) {
			check_admin_referer( 'easyq-ip_' . $filters['ip'] );
			// Blocking changes the address, hiding all its posts has a route of its own (IPs_Controller).
			$request = new WP_REST_Request( 'hide-all' === $ip_action ? 'POST' : 'PATCH', '/' . Controller::NAMESPACE . '/ips/' . $filters['ip'] . ( 'hide-all' === $ip_action ? '/hide-all' : '' ) );
			if ( 'hide-all' !== $ip_action ) {
				$request->set_param( 'blocked', 'block' === $ip_action );
			}
			$response = rest_do_request( $request );
			$data     = $response->get_data();
			$hidden   = is_array( $data ) && is_int( $data['hidden'] ?? null ) ? $data['hidden'] : 0;

			return add_query_arg(
				array(
					'easyq_did'  => $response->is_error() ? 'failed' : $ip_action,
					'easyq_done' => $hidden,
				),
				$back
			);
		}

		if ( ! isset( Posts_List_Table::action_labels()[ $action ] ) || array() === $ids ) {
			return null;
		}

		if ( isset( $_GET['_wpnonce'] ) && 1 === count( $ids ) && ! isset( $_REQUEST['_wp_http_referer'] ) ) {
			// As core's row actions, per action and post, for example `delete-comment_{id}`.
			check_admin_referer( 'easyq-post-' . $action . '_' . $ids[0] );
		} else {
			check_admin_referer( 'bulk-easyq-posts' );
		}

		$done   = 0;
		$failed = 0;
		foreach ( $ids as $id ) {
			$response = Post_Actions::run( $id, $action );
			if ( null === $response || $response->is_error() ) {
				++$failed;
			} else {
				++$done;
			}
		}

		return add_query_arg(
			array(
				'easyq_did'    => $action,
				'easyq_done'   => $done,
				'easyq_failed' => $failed,
			),
			$back
		);
	}

	/**
	 * Renders the screen.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		$filters = self::filters();
		$table   = $this->table ?? new Posts_List_Table( $filters );
		$table->prepare_items();

		echo '<div class="wrap">';
		printf( '<h1 class="wp-heading-inline">%s</h1>', esc_html__( 'Q&A Posts', 'easyq' ) );
		if ( '' !== $filters['search'] ) {
			// As wp-admin/edit.php: the search terms in bold.
			/* translators: %s: Search query. */
			printf( ' <span class="subtitle">' . esc_html__( 'Search results for: %s', 'easyq' ) . '</span>', '<strong>' . esc_html( $filters['search'] ) . '</strong>' );
		}
		echo '<hr class="wp-header-end" />';

		$this->render_notice();
		if ( null !== $filters['ip'] ) {
			$this->render_ip( $filters['ip'] );
		}

		$table->views();
		echo '<form method="get">';
		printf( '<input type="hidden" name="page" value="%s" />', esc_attr( self::PAGE ) );
		foreach ( self::filter_args( $filters ) as $key => $value ) {
			if ( in_array( $key, array( 'view', 'author', 'ip' ), true ) ) {
				printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $key ), esc_attr( (string) $value ) );
			}
		}
		$table->search_box( __( 'Search Posts', 'easyq' ), 'easyq-post' );
		$table->display();
		echo '</form></div>';
	}

	/**
	 * Renders the result of the last action.
	 *
	 * @since 1.0.0
	 */
	private function render_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows the result of an action that was checked before.
		$did    = isset( $_GET['easyq_did'] ) && is_string( $_GET['easyq_did'] ) ? sanitize_key( $_GET['easyq_did'] ) : '';
		$done   = isset( $_GET['easyq_done'] ) && is_string( $_GET['easyq_done'] ) ? Number::int_in_range( sanitize_text_field( wp_unslash( $_GET['easyq_done'] ) ), 0 ) ?? 0 : 0;
		$failed = isset( $_GET['easyq_failed'] ) && is_string( $_GET['easyq_failed'] ) ? Number::int_in_range( sanitize_text_field( wp_unslash( $_GET['easyq_failed'] ) ), 0 ) ?? 0 : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$text = match ( $did ) {
			/* translators: %s: number of posts. */
			'approve'     => _n( '%s post approved.', '%s posts approved.', $done, 'easyq' ),
			/* translators: %s: number of posts. */
			'reject'      => _n( '%s post rejected.', '%s posts rejected.', $done, 'easyq' ),
			/* translators: %s: number of posts. */
			'clear-flags' => _n( 'Flags cleared from %s post.', 'Flags cleared from %s posts.', $done, 'easyq' ),
			/* translators: %s: number of posts. */
			'hide'        => _n( '%s post hidden.', '%s posts hidden.', $done, 'easyq' ),
			/* translators: %s: number of posts. */
			'reshow'      => _n( '%s post shown again.', '%s posts shown again.', $done, 'easyq' ),
			/* translators: %s: number of questions. */
			'reopen'      => _n( '%s question reopened.', '%s questions reopened.', $done, 'easyq' ),
			/* translators: %s: number of posts. */
			'delete'      => _n( '%s post deleted permanently.', '%s posts deleted permanently.', $done, 'easyq' ),
			'block'       => __( 'The IP address is blocked.', 'easyq' ),
			'unblock'     => __( 'The IP address is no longer blocked.', 'easyq' ),
			/* translators: %s: number of posts. */
			'hide-all'    => _n( '%s post from this IP address hidden.', '%s posts from this IP address hidden.', $done, 'easyq' ),
			'failed'      => __( 'The action could not be carried out.', 'easyq' ),
			default       => '',
		};
		if ( '' === $text ) {
			return;
		}

		if ( ( $done > 0 || in_array( $did, array( 'block', 'unblock', 'hide-all' ), true ) ) && 'failed' !== $did ) {
			wp_admin_notice(
				esc_html( sprintf( $text, number_format_i18n( $done ) ) ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}
		if ( $failed > 0 || 'failed' === $did ) {
			if ( 'failed' === $did ) {
				$message = $text;
			} else {
				/* translators: %s: number of posts. */
				$message = sprintf( _n( '%s post could not be changed, for example because it changed in the meantime or you may not do this there.', '%s posts could not be changed, for example because they changed in the meantime or you may not do this there.', $failed, 'easyq' ), number_format_i18n( $failed ) );
			}
			wp_admin_notice(
				esc_html( $message ),
				array(
					'type'        => 'error',
					'dismissible' => true,
				)
			);
		}
	}

	/**
	 * Renders the panel of an IP address: whether it is blocked, and buttons to
	 * block or unblock it and to hide its posts.
	 *
	 * Unlike Question2Answer, the host name is not looked up, which would be a
	 * request to a name server.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ip IP address.
	 */
	private function render_ip( string $ip ): void {
		if ( ! current_user_can( 'easyq_view_ips' ) ) {
			// Not reachable: filters() keeps an address only for who may see addresses (F-414); a second net.
			return;
		}

		$actor = Actor::current();
		$rules = ( new IP_Blocks() )->matching_rules( $ip );

		/* translators: %s: IP address. */
		printf( '<h2>%s</h2>', esc_html( sprintf( __( 'IP address %s', 'easyq' ), $ip ) ) );
		if ( array() === $rules ) {
			$status = __( 'This address is not blocked.', 'easyq' );
		} else {
			/* translators: %s: blocking rules. */
			$status = sprintf( __( 'This address is blocked by: %s', 'easyq' ), implode( ', ', $rules ) );
		}
		printf( '<p>%s</p>', esc_html( $status ) );

		if ( ! IPs_Controller::can_block( $actor ) ) {
			return;
		}

		echo '<form method="post" action="' . esc_url( self::url( array( 'ip' => $ip ) ) ) . '"><p>';
		wp_nonce_field( 'easyq-ip_' . $ip );
		if ( array() === $rules ) {
			printf( '<button type="submit" class="button" name="easyq_ip_action" value="block">%s</button>', esc_html__( 'Block this IP address', 'easyq' ) );
		} else {
			printf( '<button type="submit" class="button" name="easyq_ip_action" value="unblock">%s</button>', esc_html__( 'Unblock this IP address', 'easyq' ) );
			if ( IPs_Controller::can_hide_all( $actor ) && array() !== ( new IP_Blocks() )->visible_post_ids( $ip ) ) {
				printf( ' <button type="submit" class="button" name="easyq_ip_action" value="hide-all">%s</button>', esc_html__( 'Hide all posts from this IP address', 'easyq' ) );
			}
		}
		echo '</p></form>';
	}

	/**
	 * Returns the filters of the current request.
	 *
	 * @since 1.0.0
	 *
	 * @return array{view: string, type: string, category_id: int|null, user_id: int|null, ip: string|null, search: string, month: string}
	 */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filters only select what to show.
		$get = static fn ( string $key ): string => isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$view = $get( 'view' );
		$type = $get( 'type' );
		$ip   = $get( 'ip' );

		return array(
			'view'        => in_array( $view, Moderation_Query::VIEWS, true ) ? $view : 'all',
			'type'        => isset( Moderation_Query::TYPES[ $type ] ) ? $type : '',
			'category_id' => Number::int_in_range( $get( 'category' ), 1 ),
			'user_id'     => Number::int_in_range( $get( 'author' ), 1 ),
			// Only who may see addresses lists by one, as the REST API (`Posts_Controller::list_permissions_check()`).
			'ip'          => false !== filter_var( $ip, FILTER_VALIDATE_IP ) && current_user_can( 'easyq_view_ips' ) ? $ip : null,
			'search'      => $get( 's' ),
			'month'       => 1 === preg_match( '/^\d{6}$/', $get( 'month' ) ) ? $get( 'month' ) : '',
		);
	}

	/**
	 * Returns the query arguments of filters that are set.
	 *
	 * @since 1.0.0
	 *
	 * @param array{view: string, type: string, category_id: int|null, user_id: int|null, ip: string|null, search: string, month: string} $filters Filters.
	 * @return array<string, int|string>
	 */
	private static function filter_args( array $filters ): array {
		return array_filter(
			array(
				'view'     => 'all' === $filters['view'] ? '' : $filters['view'],
				'type'     => $filters['type'],
				'category' => $filters['category_id'] ?? 0,
				'author'   => $filters['user_id'] ?? 0,
				'ip'       => $filters['ip'] ?? '',
				's'        => $filters['search'],
				'month'    => $filters['month'],
			)
		);
	}
}
