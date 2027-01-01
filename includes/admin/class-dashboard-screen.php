<?php
/**
 * Dashboard screen and widget.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Actor;
use EasyQ\Capabilities;
use EasyQ\Database\Installer;
use EasyQ\Frontend\Routes;
use EasyQ\Services;
use EasyQ\Stats\Counts;
use EasyQ\Stats\Site_Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the easyQ menu with its dashboard: the figures of the Question2Answer page
 * `admin/stats`, the posts waiting for moderators and links to the other screens;
 * plus a widget on the WordPress dashboard.
 *
 * Unlike Question2Answer, the dashboard does not look up the latest version, which
 * would be an external request; PHP and database versions are in Site Health.
 *
 * @since 1.0.0
 */
final class Dashboard_Screen {

	/**
	 * Page slug of the dashboard, which is also the slug of the easyQ menu.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PAGE = 'easyq';

	/**
	 * Hooks the screen and the widget into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		// Before the other screens, which add their entries to this menu.
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
	}

	/**
	 * Adds the easyQ menu and the dashboard as its first entry.
	 *
	 * The menu is shown to moderators too, and so is the dashboard: core links the menu item of
	 * a plugin to its first entry (`wp-admin/menu-header.php`), whether the user may open it or
	 * not, so the first entry is one every user of the menu may open. What only managers use
	 * (the figures of users and of the system, the links to settings and tools) stays theirs.
	 *
	 * @since 1.0.0
	 */
	public function add_menu(): void {
		// Users who wait for approval show beside the menu, as core shows the comments that wait
		// (`wp-admin/menu.php`); the posts that wait show beside Posts.
		$count = Users_Screen::awaiting_count();
		$label = 'easyQ';
		if ( $count > 0 ) {
			$label .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
				$count,
				esc_html( number_format_i18n( $count ) ),
				/* translators: %s: number of users. */
				esc_html( sprintf( _n( '%s user awaiting approval', '%s users awaiting approval', $count, 'easyq' ), number_format_i18n( $count ) ) )
			);
		}
		$hook = add_menu_page( __( 'Q&A Dashboard', 'easyq' ), $label, Capabilities::MODERATE, self::PAGE, array( $this, 'render' ), 'dashicons-format-chat', 26 );
		add_submenu_page( self::PAGE, __( 'Q&A Dashboard', 'easyq' ), __( 'Dashboard', 'easyq' ), Capabilities::MODERATE, self::PAGE, array( $this, 'render' ) );
		add_action( 'load-' . $hook, array( $this, 'load' ) );
	}

	/**
	 * Adds the help of the screen, as core's screens give it.
	 *
	 * @since 1.0.0
	 */
	public function load(): void {
		// Help as core's screens give it.
		Help::add( 'dashboard' );
	}

	/**
	 * Adds the widget to the WordPress dashboard of moderators.
	 *
	 * @since 1.0.0
	 */
	public function add_widget(): void {
		if ( current_user_can( Capabilities::MODERATE ) ) {
			wp_add_dashboard_widget( 'easyq_dashboard', __( 'Questions and Answers', 'easyq' ), array( $this, 'render_widget' ) );
		}
	}

	/**
	 * Renders the dashboard.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		$this->render_queues();

		$questions = Counts::get( Counts::QUESTIONS );
		$answers   = Counts::get( Counts::ANSWERS );
		$comments  = Counts::get( Counts::COMMENTS );
		$anonymous = array(
			'Q' => Site_Stats::anonymous( 'Q' ),
			'A' => Site_Stats::anonymous( 'A' ),
			'C' => Site_Stats::anonymous( 'C' ),
		);

		printf( '<h2 id="easyq-figures-posts">%s</h2>', esc_html__( 'Posts', 'easyq' ) );
		$this->render_table(
			'easyq-figures-posts',
			array(
				__( 'Questions', 'easyq' )            => $questions,
				__( 'Unanswered questions', 'easyq' ) => Counts::get( Counts::UNANSWERED ),
				__( 'Questions by users', 'easyq' )   => $questions - $anonymous['Q'],
				__( 'Questions by visitors without account', 'easyq' ) => $anonymous['Q'],
				__( 'Answers', 'easyq' )              => $answers,
				__( 'Answers by users', 'easyq' )     => $answers - $anonymous['A'],
				__( 'Answers by visitors without account', 'easyq' ) => $anonymous['A'],
				__( 'Comments', 'easyq' )             => $comments,
				__( 'Comments by users', 'easyq' )    => $comments - $anonymous['C'],
				__( 'Comments by visitors without account', 'easyq' ) => $anonymous['C'],
			)
		);

		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			echo '</div>';
			return;
		}

		printf( '<h2 id="easyq-figures-users">%s</h2>', esc_html__( 'Users', 'easyq' ) );
		$users = array();
		// Counted only where that is cheap, as core's users list counts the users of each role
		// (`WP_Users_List_Table::get_views()`): count_users() reads every user of the site.
		if ( ! wp_is_large_user_count() ) {
			$users[ __( 'Registered users', 'easyq' ) ] = count_users()['total_users'];
		}
		$this->render_table(
			'easyq-figures-users',
			$users + array(
				__( 'Users with points', 'easyq' ) => Counts::get( Counts::USERS_WITH_POINTS ),
				__( 'Users who posted', 'easyq' )  => Site_Stats::users_who_posted(),
				__( 'Users who voted', 'easyq' )   => Site_Stats::users_who_voted(),
			)
		);

		printf( '<h2 id="easyq-figures-system">%s</h2>', esc_html__( 'System', 'easyq' ) );
		echo '<table class="widefat striped" aria-labelledby="easyq-figures-system"><tbody>';
		$this->render_row( __( 'easyQ version', 'easyq' ), \EasyQ\VERSION );
		$this->render_row( __( 'Database version', 'easyq' ), (string) Installer::installed_version() );
		$this->render_row( __( 'Size of the Q&A tables', 'easyq' ), (string) size_format( Site_Stats::tables_size(), 1 ) );
		echo '</tbody></table>';
		printf(
			'<p>%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'The PHP and database versions are in Site Health.', 'easyq' ),
			esc_url( admin_url( 'site-health.php?tab=debug' ) ),
			esc_html__( 'Open Site Health', 'easyq' )
		);

		printf(
			'<p><a class="button" href="%1$s">%2$s</a> <a class="button" href="%3$s">%4$s</a></p>',
			esc_url( add_query_arg( 'page', 'easyq-settings', admin_url( 'admin.php' ) ) ),
			esc_html__( 'Settings', 'easyq' ),
			esc_url( add_query_arg( 'page', Tools_Screen::PAGE, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Tools', 'easyq' )
		);

		// For sites that switch from Question2Answer: where things are now.
		printf( '<h2>%s</h2>', esc_html__( 'Coming from Question2Answer', 'easyq' ) );
		printf(
			'<p>%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'The Q&A pages are part of your theme: a block theme shows them with its header, footer and styles, and Appearance → Editor changes their templates like any other.', 'easyq' ),
			esc_url( Routes::url( 'home' ) ),
			esc_html__( 'View the Q&A pages', 'easyq' )
		);
		echo '<p>' . esc_html__( 'The options of the Question2Answer admin are under easyQ → Settings and on the screens beside it; some moved into WordPress itself. The help tab “Coming from Question2Answer” at the top of each screen lists where each option went.', 'easyq' ) . '</p>';
		echo '<p>' . esc_html__( 'Importing the questions, answers and users of a Question2Answer site is planned as a separate add-on plugin.', 'easyq' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Renders the widget: the number of posts and the posts waiting for moderators.
	 *
	 * @since 1.0.0
	 */
	public function render_widget(): void {
		$questions = Counts::get( Counts::QUESTIONS );
		$answers   = Counts::get( Counts::ANSWERS );
		$comments  = Counts::get( Counts::COMMENTS );

		echo '<ul>';
		/* translators: %s: number of questions. */
		$this->render_count( _n( '%s question', '%s questions', $questions, 'easyq' ), $questions );
		/* translators: %s: number of answers. */
		$this->render_count( _n( '%s answer', '%s answers', $answers, 'easyq' ), $answers );
		/* translators: %s: number of comments. */
		$this->render_count( _n( '%s comment', '%s comments', $comments, 'easyq' ), $comments );
		echo '</ul>';
		$this->render_queues();
	}

	/**
	 * Renders the posts waiting for moderators, with links to them.
	 *
	 * @since 1.0.0
	 */
	private function render_queues(): void {
		// The menu and the widget ask for this capability first; the check stays, as core checks again in its screens.
		if ( ! current_user_can( Capabilities::MODERATE ) ) {
			return;
		}

		// What the menu and the list count for this moderator: a moderator of a category sees the
		// queue of their categories, as Question2Answer shows it (F-433).
		$actor   = Actor::current();
		$pending = Services::moderation_query()->count( $actor, 'pending' );
		$flagged = Services::moderation_query()->count( $actor, 'flagged' );
		$users   = Users_Screen::awaiting_count();
		if ( 0 === $pending && 0 === $flagged ) {
			printf( '<p>%s</p>', esc_html__( 'No posts are waiting for moderators.', 'easyq' ) );
		}
		if ( 0 === $pending && 0 === $flagged && 0 === $users ) {
			return;
		}

		echo '<ul>';
		if ( $users > 0 ) {
			printf(
				'<li><a href="%1$s">%2$s</a></li>',
				esc_url( Users_Screen::awaiting_url() ),
				/* translators: %s: number of users. */
				esc_html( sprintf( _n( '%s user awaiting approval', '%s users awaiting approval', $users, 'easyq' ), number_format_i18n( $users ) ) )
			);
		}
		if ( $pending > 0 ) {
			printf(
				'<li><a href="%1$s">%2$s</a></li>',
				esc_url( Posts_Screen::url( array( 'view' => 'pending' ) ) ),
				/* translators: %s: number of posts. */
				esc_html( sprintf( _n( '%s post awaiting approval', '%s posts awaiting approval', $pending, 'easyq' ), number_format_i18n( $pending ) ) )
			);
		}
		if ( $flagged > 0 ) {
			printf(
				'<li><a href="%1$s">%2$s</a></li>',
				esc_url( Posts_Screen::url( array( 'view' => 'flagged' ) ) ),
				/* translators: %s: number of posts. */
				esc_html( sprintf( _n( '%s flagged post', '%s flagged posts', $flagged, 'easyq' ), number_format_i18n( $flagged ) ) )
			);
		}
		echo '</ul>';
	}

	/**
	 * Renders a table of figures.
	 *
	 * @since 1.0.0
	 *
	 * @param string             $heading ID of the heading that names the table.
	 * @param array<string, int> $figures Numbers keyed by their labels.
	 */
	private function render_table( string $heading, array $figures ): void {
		printf( '<table class="widefat striped" aria-labelledby="%s"><tbody>', esc_attr( $heading ) );
		foreach ( $figures as $label => $number ) {
			$this->render_row( $label, number_format_i18n( $number ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * Renders a row of a table.
	 *
	 * @since 1.0.0
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function render_row( string $label, string $value ): void {
		printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $label ), esc_html( $value ) );
	}

	/**
	 * Renders a count of the widget.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text  Text with a placeholder for the number.
	 * @param int    $count Number.
	 */
	private function render_count( string $text, int $count ): void {
		printf( '<li>%s</li>', esc_html( sprintf( $text, number_format_i18n( $count ) ) ) );
	}
}
