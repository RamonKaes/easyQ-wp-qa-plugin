<?php
/**
 * Tests for the dashboard, the dashboard widget, the tools screen and the tools endpoint.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Admin\Dashboard_Screen;
use EasyQ\Admin\Tools_Screen;
use EasyQ\Capabilities;
use EasyQ\Database\Schema;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Stats\Site_Stats;
use WP_REST_Request;

/**
 * @covers \EasyQ\Admin\Dashboard_Screen
 * @covers \EasyQ\Admin\Tools_Screen
 * @covers \EasyQ\REST\Tools_Controller
 * @covers \EasyQ\Stats\Site_Stats
 */
final class Dashboard_Tools_Screens_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		wp_set_current_user( $this->administrator() );

		global $wp_rest_server;
		$wp_rest_server = new \Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server, $title;
		$wp_rest_server = null;
		$title          = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		$_GET           = array();

		parent::tear_down();
	}

	/**
	 * Renders output of a callback.
	 *
	 * @param callable $render Renders.
	 * @param string   $name   Title of the screen, set by the admin header.
	 * @return string
	 */
	private function render( callable $render, string $name = 'Q&A Dashboard' ): string {
		global $title;
		$title = $name; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.

		ob_start();
		$render();

		return (string) ob_get_clean();
	}

	public function test_a_moderator_of_a_category_sees_the_queue_of_their_categories(): void {
		// As the menu and the list count it, and as Question2Answer hides the rest (app/admin.php,
		// `qa_admin_check_privileges()`): the queue of another category is not theirs (F-433).
		$own   = Services::categories()->create( null, 'Their category' );
		$other = Services::categories()->create( null, 'Another category' );
		$this->assertIsInt( $own );
		$this->assertIsInt( $other );
		$this->ask( $this->user(), 'Waiting elsewhere', 'x', array(), $other, true );
		$moderator = $this->user();
		Services::user_levels()->set_category_level( Actor::system(), (int) $moderator->user_id, $own, \EasyQ\Users\Levels::MODERATOR );
		wp_set_current_user( (int) $moderator->user_id );
		$this->assertTrue( current_user_can( \EasyQ\Capabilities::MODERATE ) );

		foreach ( array( 'render', 'render_widget' ) as $method ) {
			$html = $this->render( array( new Dashboard_Screen(), $method ) );
			$this->assertStringNotContainsString( 'awaiting approval', $html, $method );
		}

		$this->ask( $this->user(), 'Waiting in their category', 'x', array(), $own, true );
		$this->assertStringContainsString( '>1 post awaiting approval</a>', $this->render( array( new Dashboard_Screen(), 'render_widget' ) ) );
	}

	public function test_dashboard_shows_the_figures_and_the_queues(): void {
		$this->ask( $this->user(), 'A question by a user' );
		$this->ask( new Actor( null, null, '192.0.2.44' ), 'A question by a visitor' );
		$this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );

		$html = $this->render( array( new Dashboard_Screen(), 'render' ) );

		$this->assertStringContainsString( '<tr><th scope="row">Questions</th><td>2</td></tr>', $html );
		$this->assertStringContainsString( '<tr><th scope="row">Questions by visitors without account</th><td>1</td></tr>', $html );
		$this->assertStringContainsString( '<tr><th scope="row">Users who posted</th><td>2</td></tr>', $html );
		$this->assertStringContainsString( '>1 post awaiting approval</a>', $html );
		$this->assertStringContainsString( '<tr><th scope="row">easyQ version</th><td>' . \EasyQ\VERSION . '</td></tr>', $html );
		$this->assertMatchesRegularExpression( '/<th scope="row">Size of the Q&amp;A tables<\/th><td>\d/', $html );
		$this->assertStringContainsString( 'site-health.php?tab=debug', $html );
	}

	public function test_the_dashboard_counts_who_posted_and_who_voted_without_reading_every_post_and_vote(): void {
		global $wpdb;

		// F-360: on a site with 1,200,000 posts and a million votes the dashboard read both tables to count their users.
		$admin    = Actor::user( $this->administrator() );
		$asker    = $this->user();
		$question = $this->ask( $asker, 'A question two users vote on' );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		// Hidden posts have an author as well.
		Services::post_service()->set_question_status( $admin, $this->ask( $this->user(), 'A question that is hidden' ), Post::STATUS_HIDDEN );
		// An author with a shown and a hidden post is one author, and a visitor is none, shown or hidden.
		Services::post_service()->set_question_status( $admin, $this->ask( $asker, 'A second question of the asker, hidden' ), Post::STATUS_HIDDEN );
		$this->ask( new Actor( null, null, '192.0.2.44' ), 'A question by a visitor' );
		Services::post_service()->set_question_status( $admin, $this->ask( new Actor( null, null, '192.0.2.45' ), 'A hidden question by a visitor' ), Post::STATUS_HIDDEN );
		Options::update( 'viewing', array( 'voting_on_cs' => true ) );
		$up   = $this->user();
		$down = $this->user();
		$both = $this->user();
		$this->assertTrue( Services::votes()->vote( $up, $question, 1 ) );
		$this->assertTrue( Services::votes()->vote( $down, $answer, -1 ) );
		$this->assertTrue( Services::votes()->vote( $both, $comment, 1 ) );
		$this->assertTrue( Services::votes()->vote( $both, $question, -1 ) );
		$this->assertTrue( Services::votes()->vote( $this->user(), $comment, -1 ) );
		// A vote that was taken back and a flag are no votes.
		$gone = $this->user();
		$this->assertTrue( Services::votes()->vote( $gone, $question, 1 ) );
		$this->assertTrue( Services::votes()->vote( $gone, $question, 0 ) );
		$this->assertFalse( Services::votes()->flag( $this->user(), $answer, $question ), 'Flagged, and not hidden by its flags.' );

		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			$log[] = $query;
			return $query;
		};
		add_filter( 'query', $record );
		$posted = Site_Stats::users_who_posted();
		$voted  = Site_Stats::users_who_voted();
		remove_filter( 'query', $record );

		$this->assertSame( 4, $posted );
		$this->assertSame( 4, $voted );
		$this->assertCount( 2, $log );
		$this->assertStringNotContainsString( 'DISTINCT', implode( ' ', $log ) );
		$this->assertStringContainsString( "type NOT IN ('Q', 'A', 'C')", $log[0], 'Of the posts, only those that are not shown are read.' );
		$this->assertStringNotContainsString( Schema::table( 'uservotes' ), $log[1] );
		// The same as counting the rows themselves.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fixed statements of this test.
		$this->assertSame( (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT user_id) FROM ' . Schema::table( 'posts' ) . ' WHERE user_id IS NOT NULL' ), $posted );
		$this->assertSame( (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT user_id) FROM ' . Schema::table( 'uservotes' ) . ' WHERE vote <> 0' ), $voted );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_the_dashboard_counts_users_only_where_core_does(): void {
		$counted = 0;
		$spy     = static function ( mixed $result ) use ( &$counted ): mixed {
			++$counted;
			return $result;
		};
		add_filter( 'pre_count_users', $spy );

		$html = $this->render( array( new Dashboard_Screen(), 'render' ) );
		$this->assertMatchesRegularExpression( '~<tr><th scope="row">Registered users</th><td>\d+</td></tr>~', $html );
		$this->assertSame( 1, $counted );

		// On a large site core counts no users on its list (WP_Users_List_Table::get_views()).
		add_filter( 'wp_is_large_user_count', '__return_true' );
		$html = $this->render( array( new Dashboard_Screen(), 'render' ) );
		$this->assertStringNotContainsString( 'Registered users', $html );
		$this->assertStringContainsString( '<th scope="row">Users who posted</th>', $html );
		$this->assertSame( 1, $counted, 'count_users() is not called on a large site.' );
	}

	public function test_the_dashboard_links_flagged_posts(): void {
		$question = $this->ask( $this->user() );
		$this->assertNotInstanceOf( \WP_Error::class, Services::votes()->flag( $this->user(), $question, $question ) );

		$this->assertStringContainsString( '>1 flagged post</a>', $this->render( array( new Dashboard_Screen(), 'render' ) ) );
	}

	public function test_the_menu_and_its_dashboard_are_for_moderators(): void {
		global $menu, $submenu;

		// Core links the menu item to its first entry, so both ask for the same capability (F-216).
		( new Dashboard_Screen() )->add_menu();
		$top = array_column( $menu ?? array(), 1, 2 );
		$this->assertSame( Capabilities::MODERATE, $top[ Dashboard_Screen::PAGE ] ?? null );
		$this->assertSame( Capabilities::MODERATE, array_column( $submenu[ Dashboard_Screen::PAGE ] ?? array(), 1, 2 )[ Dashboard_Screen::PAGE ] ?? null );
	}

	public function test_users_who_wait_for_approval_show_beside_the_menu_and_on_the_dashboard(): void {
		global $menu;
		wp_set_current_user( $this->administrator() );
		$label = static function () use ( &$menu ): string {
			$menu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The menu of the test.
			( new Dashboard_Screen() )->add_menu();

			return (string) ( array_column( $menu, 0, 2 )[ Dashboard_Screen::PAGE ] ?? '' );
		};
		$page  = fn (): string => $this->render( array( new Dashboard_Screen(), 'render' ) );

		$this->assertSame( 'easyQ', $label() );
		$this->assertStringNotContainsString( 'awaiting approval', $page() );
		foreach ( self::factory()->user->create_many( 2 ) as $user ) {
			\EasyQ\Users\Site_Meta::update( $user, \EasyQ\Users\User_Status::UNAPPROVED_META, 1 );
		}

		// As core marks the comments that wait (wp-admin/menu.php).
		$this->assertSame( 'easyQ <span class="awaiting-mod count-2"><span class="pending-count" aria-hidden="true">2</span><span class="screen-reader-text">2 users awaiting approval</span></span>', $label() );
		$html = $page();
		$this->assertStringContainsString( '<li><a href="' . esc_url( \EasyQ\Admin\Users_Screen::awaiting_url() ) . '">2 users awaiting approval</a></li>', $html );
		$this->assertStringContainsString( 'No posts are waiting for moderators.', $html );

		// Who cannot open the users screen is not sent there.
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertSame( 'easyQ', $label() );
		$this->assertStringNotContainsString( 'users awaiting approval', $page() );
	}

	public function test_widget_is_for_moderators_only(): void {
		global $wp_meta_boxes;

		set_current_screen( 'dashboard' );
		( new Dashboard_Screen() )->add_widget();
		$this->assertArrayHasKey( 'easyq_dashboard', $wp_meta_boxes['dashboard']['normal']['core'] ?? array() );
		$this->ask( $this->user() );
		$this->assertStringContainsString( '<li>1 question</li>', $this->render( array( new Dashboard_Screen(), 'render_widget' ) ) );

		$wp_meta_boxes = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dashboard context.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		( new Dashboard_Screen() )->add_widget();
		$this->assertArrayNotHasKey( 'easyq_dashboard', $wp_meta_boxes['dashboard']['normal']['core'] ?? array() );
	}

	public function test_tools_screen_runs_one_batch_per_click_without_javascript(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->ask( $this->user(), 'Question number ' . $i . ' to index' );
		}
		$screen = new Tools_Screen();

		$this->assertNull(
			$screen->handle(
				array(
					'easyq_tool' => 'reindex',
					'step'       => '',
					'after'      => '0',
				)
			)
		);
		$html = $this->render( array( $screen, 'render' ), 'Q&A Tools' );
		$this->assertStringContainsString( 'Step 1 of 1: 3 of 3 done.', $html );
		$this->assertMatchesRegularExpression( '/data-easyq-tool="reindex".*?name="step" value="questions".*?>Continue<\/button>/s', $html );

		preg_match( '/data-easyq-tool="reindex".*?name="after" value="(\d+)".*?name="total" value="(\d+)".*?name="done" value="(\d+)".*?name="run" value="([a-z0-9-]*)"/s', $html, $matches );
		$this->assertSame(
			add_query_arg(
				array(
					'page'       => Tools_Screen::PAGE,
					'easyq_done' => 'reindex',
				),
				admin_url( 'admin.php' )
			),
			$screen->handle(
				array(
					'easyq_tool' => 'reindex',
					'step'       => 'questions',
					'after'      => $matches[1] ?? '0',
					'total'      => $matches[2] ?? '0',
					'done'       => $matches[3] ?? '0',
					// The token of the run, so the next click goes on with it.
					'run'        => $matches[4] ?? '',
				)
			)
		);
	}

	public function test_a_tool_waits_while_another_run_goes_on(): void {
		add_option( \EasyQ\Tools\Tools::RUN_OPTION, 'another-run|' . time(), '', false );
		$screen = new Tools_Screen();

		$this->assertNull( $screen->handle( array( 'easyq_tool' => 'reindex' ) ) );
		$this->assertStringContainsString( 'The tools are running already, from another screen or the command line.', $this->render( array( $screen, 'render' ), 'Q&A Tools' ) );
	}

	public function test_a_finished_tool_is_named(): void {
		$_GET['easyq_done'] = 'reindex';

		$this->assertStringContainsString( 'Finished: ' . \EasyQ\Tools\Tools::labels()['reindex'][0] . '.', $this->render( array( new Tools_Screen(), 'render' ), 'Q&A Tools' ) );
	}

	public function test_deleting_hidden_posts_needs_a_confirmation(): void {
		$question = $this->ask( $this->user() );
		Services::post_service()->set_question_status( Actor::system(), $question, Post::STATUS_HIDDEN );
		$screen = new Tools_Screen();

		$this->assertNull( $screen->handle( array( 'easyq_tool' => 'delete_hidden' ) ) );
		$this->assertNotNull( Services::posts()->find( $question->id ) );
		$this->assertStringContainsString( 'Please confirm first.', $this->render( array( $screen, 'render' ), 'Q&A Tools' ) );

		$state = array(
			'easyq_tool' => 'delete_hidden',
			'confirm'    => '1',
		);
		// Without JavaScript, each click runs one batch until the screen redirects.
		$calls = 0;
		do {
			$redirect = $screen->handle( $state );
			$html     = $this->render( array( $screen, 'render' ), 'Q&A Tools' );
			preg_match( '/data-easyq-tool="delete_hidden".*?name="step" value="([a-z]*)".*?name="after" value="(\d+)".*?name="total" value="(\d+)".*?name="done" value="(\d+)".*?name="run" value="([a-z0-9-]*)"/s', $html, $matches );
			$state['step']  = $matches[1] ?? '';
			$state['after'] = $matches[2] ?? '0';
			$state['total'] = $matches[3] ?? '0';
			$state['done']  = $matches[4] ?? '0';
			$state['run']   = $matches[5] ?? '';
			++$calls;
		} while ( null === $redirect && $calls < 10 );
		$this->assertNotNull( $redirect );
		$this->assertNull( Services::posts()->find( $question->id ) );
	}

	public function test_tools_endpoint_runs_batches_for_users_who_manage_easyq(): void {
		$request = new WP_REST_Request( 'POST', '/easyq/v1/tools/recount_posts' );

		// Without posts, the first step has nothing to do, so the response points to the second.
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'answers', $response->get_data()['step'] ?? null );
		$this->assertSame( 2, $response->get_data()['step_number'] ?? null );
		$this->assertSame( 3, $response->get_data()['steps'] ?? null );

		$request->set_param( 'step', 'no_such_step' );
		$this->assertSame( 400, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertSame( 404, rest_get_server()->dispatch( new WP_REST_Request( 'POST', '/easyq/v1/tools/no-such-tool' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_get_server()->dispatch( new WP_REST_Request( 'POST', '/easyq/v1/tools/recount_posts' ) )->get_status() );
	}

	public function test_only_users_who_manage_easyq_run_tools_on_the_screen(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->expectException( \WPDieException::class );
		( new Tools_Screen() )->handle( array( 'easyq_tool' => 'reindex' ) );
	}
}
