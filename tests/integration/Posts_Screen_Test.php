<?php
/**
 * Tests for the moderation screen.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Admin\Dashboard_Screen;
use EasyQ\Admin\Posts_Screen;
use EasyQ\Posts\Post;
use EasyQ\Frontend\URLs;
use EasyQ\Services;
use EasyQ\Settings\Options;
use WP_Admin_Bar;

/**
 * @covers \EasyQ\Admin\Posts_Screen
 * @covers \EasyQ\Admin\Posts_List_Table
 */
final class Posts_Screen_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-includes/class-wp-admin-bar.php';
		wp_set_current_user( $this->administrator() );

		global $wp_rest_server;
		$wp_rest_server = new \Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		$_GET           = array();
		$_POST          = array();
		$_REQUEST       = array();

		parent::tear_down();
	}

	/**
	 * Sets the query of the request.
	 *
	 * @param array<string, mixed> $get  Query arguments.
	 * @param array<string, mixed> $post Form fields.
	 */
	private function request( array $get, array $post = array() ): void {
		$_GET     = $get;
		$_POST    = $post;
		$_REQUEST = $post + $get;
	}

	/**
	 * Renders the screen.
	 *
	 * @return string
	 */
	private function render(): string {
		// The screen of the page, as `wp-admin/admin.php` sets it; core keeps the columns per screen.
		set_current_screen( 'easyq_page_' . Posts_Screen::PAGE );
		ob_start();
		( new Posts_Screen() )->render();

		return (string) ob_get_clean();
	}

	public function test_the_views_the_months_and_the_column_in_response_to_say_what_they_select(): void {
		// F-492: the view links, the chosen month and the question of an answer, as in core's lists.
		$question = $this->ask( $this->user(), 'A question the answer responds to' );
		$this->answer( $this->user(), $question, 'An answer in the list of the screen.' );
		$month = gmdate( 'Ym' );
		$this->request( array( 'month' => $month ) );

		$html = $this->render();

		// The view All is the screen without a view, as core's `edit.php`; every other names its view.
		$this->assertMatchesRegularExpression( '~<li class=\'all\'><a href="[^"]*page=easyq-posts"[^>]*>All~', $html );
		foreach ( array( 'pending', 'flagged', 'hidden', 'closed' ) as $view ) {
			$this->assertMatchesRegularExpression( "~<li class='$view'><a href=\"[^\"]*view=$view\"~", $html );
		}
		// The month of the list is the chosen option of the dropdown.
		$this->assertMatchesRegularExpression( "~<select id=\"easyq-filter-month\" name=\"month\"><option value=\"\">All dates</option><option value=\"$month\" selected='selected'>~", $html );
		// The answer names its question with a link.
		$this->assertStringContainsString( sprintf( '<a href="%s">A question the answer responds to</a>', esc_url( URLs::question( $question ) ) ), $html );
	}

	public function test_screen_options_set_the_number_of_posts_per_page(): void {
		$author = $this->user();
		for ( $i = 0; $i < 3; $i++ ) {
			$this->ask( $author, 'Question listed on the screen ' . $i );
		}
		set_current_screen( 'easyq_page_' . Posts_Screen::PAGE );
		$screen = new Posts_Screen();
		$screen->register();
		$screen->load();

		// The screen offers the option, as core's Posts screen does.
		$this->assertSame( Posts_Screen::PER_PAGE_OPTION, get_current_screen()?->get_option( 'per_page', 'option' ) );
		$this->assertSame( Posts_Screen::PER_PAGE_DEFAULT, get_current_screen()?->get_option( 'per_page', 'default' ) );

		// Core saves it through the filter of the option, in the range of its own lists.
		$this->assertSame( 2, apply_filters( 'set_screen_option_' . Posts_Screen::PER_PAGE_OPTION, false, Posts_Screen::PER_PAGE_OPTION, '2' ) );
		$this->assertFalse( apply_filters( 'set_screen_option_' . Posts_Screen::PER_PAGE_OPTION, false, Posts_Screen::PER_PAGE_OPTION, '0' ) );
		$this->assertFalse( apply_filters( 'set_screen_option_' . Posts_Screen::PER_PAGE_OPTION, false, Posts_Screen::PER_PAGE_OPTION, '1000' ) );
		$this->assertSame( 999, \EasyQ\Posts\Moderation_Query::MAX_PER_PAGE, 'The query takes what the screen option takes, and no more.' );

		update_user_meta( get_current_user_id(), Posts_Screen::PER_PAGE_OPTION, 2 );
		$this->request( array( 'page' => Posts_Screen::PAGE ) );
		preg_match_all( '/Question listed on the screen (\d)/', $this->render(), $listed );
		$this->assertCount( 2, array_unique( $listed[1] ) );
	}

	public function test_every_number_of_the_screen_option_is_listed_and_counted(): void {
		$author = $this->user();
		for ( $i = 0; $i < 103; $i++ ) {
			$this->ask( $author, 'Many questions on the screen, number ' . $i );
		}
		set_current_screen( 'easyq_page_' . Posts_Screen::PAGE );
		$screen = new Posts_Screen();
		$screen->register();
		$screen->load();
		// More than the REST API lists at once, which the screen option allows as core does.
		update_user_meta( get_current_user_id(), Posts_Screen::PER_PAGE_OPTION, 101 );

		$this->request( array( 'page' => Posts_Screen::PAGE ) );
		preg_match_all( '/Many questions on the screen, number (\d+)/', $this->render(), $first );
		$this->request(
			array(
				'page'  => Posts_Screen::PAGE,
				'paged' => '2',
			)
		);
		preg_match_all( '/Many questions on the screen, number (\d+)/', $this->render(), $second );

		$this->assertCount( 101, array_unique( $first[1] ) );
		$this->assertCount( 2, array_unique( $second[1] ) );
		$this->assertSame( array(), array_intersect( $first[1], $second[1] ) );
	}

	public function test_row_actions_go_through_the_rest_api_with_a_nonce(): void {
		$queued = $this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );
		$link   = array(
			'page'   => Posts_Screen::PAGE,
			'view'   => 'pending',
			'action' => 'approve',
			'post'   => (string) $queued->id,
		);

		// As core's row actions: the nonce of another action on the post does not hold.
		$this->request( $link + array( '_wpnonce' => wp_create_nonce( 'easyq-post-hide_' . $queued->id ) ) );
		try {
			( new Posts_Screen() )->handle();
			$this->fail( 'The nonce of another action approved the post.' );
		} catch ( \WPDieException $refused ) {
			$this->assertFalse( $this->post( $queued->id )->is_visible() );
		}

		$this->request( $link + array( '_wpnonce' => wp_create_nonce( 'easyq-post-approve_' . $queued->id ) ) );
		$redirect = ( new Posts_Screen() )->handle();

		$this->assertSame(
			add_query_arg(
				array(
					'easyq_did'    => 'approve',
					'easyq_done'   => 1,
					'easyq_failed' => 0,
				),
				Posts_Screen::url( array( 'view' => 'pending' ) )
			),
			$redirect
		);
		$this->assertTrue( $this->post( $queued->id )->is_visible() );
	}

	public function test_refuses_actions_without_a_valid_nonce(): void {
		$queued = $this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );
		$this->request(
			array(
				'action'   => 'approve',
				'post'     => (string) $queued->id,
				'_wpnonce' => wp_create_nonce( 'easyq-post_' . ( $queued->id + 1 ) ),
			)
		);

		try {
			( new Posts_Screen() )->handle();
			$this->fail( 'The action was carried out without a valid nonce.' );
		} catch ( \WPDieException $exception ) {
			$this->assertTrue( $this->post( $queued->id )->is_queued() );
		}
	}

	public function test_bulk_actions_count_what_could_not_be_done(): void {
		$visible = $this->ask( $this->user(), 'A visible question here' );
		$hidden  = $this->ask( $this->user(), 'An already hidden question' );
		Services::post_service()->set_question_status( Actor::current(), $hidden, Post::STATUS_HIDDEN );
		$this->request(
			array(
				'action'           => 'hide',
				'post'             => array( (string) $visible->id, (string) $hidden->id ),
				'_wpnonce'         => wp_create_nonce( 'bulk-easyq-posts' ),
				'_wp_http_referer' => '/wp-admin/admin.php?page=easyq-posts',
			),
			// The form of the page that asks for the reason, sent without one.
			array( 'easyq_reason' => '' )
		);

		$redirect = (string) ( new Posts_Screen() )->handle();

		$this->assertStringContainsString( 'easyq_did=hide&easyq_done=1&easyq_failed=1', $redirect );
		$this->assertTrue( $this->post( $visible->id )->is_hidden() );

		// Filters and searches without an action do nothing.
		$this->request( array( 'action' => '-1' ) );
		$this->assertNull( ( new Posts_Screen() )->handle() );
	}

	/**
	 * Hiding and rejecting ask for the reason first, as `wp-admin/comment.php` shows a comment
	 * before it is marked as spam; the reason reaches the post and its author (F-496).
	 */
	public function test_hiding_and_rejecting_ask_for_the_reason_before_anything_changes(): void {
		$author  = self::factory()->user->create( array( 'display_name' => 'Pat & Co' ) );
		$visible = $this->ask( new Actor( $author, null, '192.0.2.1' ), 'A question <b>to hide', 'Its text.' );
		$queued  = $this->ask( $this->user(), 'A question to reject', 'x', array(), null, true );
		$hidden  = $this->ask( $this->user(), 'An already hidden question' );
		Services::post_service()->set_question_status( Actor::current(), $hidden, Post::STATUS_HIDDEN );

		// The row action leads to the page; nothing is hidden yet.
		$this->request(
			array(
				'action'   => 'hide',
				'post'     => (string) $visible->id,
				'_wpnonce' => wp_create_nonce( 'easyq-post-hide_' . $visible->id ),
			)
		);
		set_current_screen( 'easyq_page_' . Posts_Screen::PAGE );
		$screen = new Posts_Screen();
		$this->assertNull( $screen->handle() );
		ob_start();
		$screen->render();
		$html = (string) ob_get_clean();

		$this->assertTrue( $this->post( $visible->id )->is_visible() );
		$this->assertStringContainsString( '<h1>Hide Post</h1>', $html );
		$this->assertStringContainsString( 'You are about to hide the following post.', $html );
		$this->assertStringContainsString( '<strong>Pat &amp; Co:</strong> A question &lt;b&gt;to hide Its text.', $html );
		$this->assertStringContainsString( '<label for="easyq-reason">Reason</label>', $html );
		$this->assertMatchesRegularExpression( '/<textarea name="easyq_reason" id="easyq-reason"[^>]* maxlength="1000"/', $html );
		$this->assertStringContainsString( 'The author is told the reason by email and sees it on the post.', $html );
		$this->assertStringContainsString( '<input type="hidden" name="action" value="hide" />', $html );
		$this->assertStringContainsString( '<input type="hidden" name="post[]" value="' . $visible->id . '" />', $html );
		$this->assertStringContainsString( 'value="Hide Post"', $html );
		$this->assertStringContainsString( 'class="button-cancel">Cancel</a>', $html );
		$this->assertStringNotContainsString( 'wp-list-table', $html, 'The page stands in place of the list.' );

		// Without a nonce the page is not shown either.
		$this->request(
			array(
				'action' => 'hide',
				'post'   => (string) $visible->id,
			)
		);
		try {
			( new Posts_Screen() )->handle();
			$this->fail( 'The page was shown without a valid nonce.' );
		} catch ( \WPDieException $exception ) {
			$this->assertTrue( $this->post( $visible->id )->is_visible() );
		}

		// Its form hides the post with the reason, as typed.
		$this->request(
			array(),
			array(
				'action'       => 'hide',
				'post'         => array( (string) $visible->id ),
				'easyq_reason' => wp_slash( "  It's an <ad>.\r\nSee the rules.  " ),
				'_wpnonce'     => wp_create_nonce( 'bulk-easyq-posts' ),
			)
		);
		$this->assertStringContainsString( 'easyq_did=hide&easyq_done=1&easyq_failed=0', (string) ( new Posts_Screen() )->handle() );
		$this->assertTrue( $this->post( $visible->id )->is_hidden() );
		$this->assertSame( "It's an <ad>.\nSee the rules.", \EasyQ\Posts\Post_Service::hide_reason( $this->post( $visible->id ) ) );

		// A bulk action names its posts, says so when the setting keeps the emails back, and
		// leaves out what it cannot change, which is still counted afterwards.
		Options::update( 'emails', array( 'notify_author_hidden' => false ) );
		$this->request(
			array(
				'action'           => 'reject',
				'post'             => array( (string) $queued->id, (string) $hidden->id ),
				'_wpnonce'         => wp_create_nonce( 'bulk-easyq-posts' ),
				'_wp_http_referer' => '/wp-admin/admin.php?page=easyq-posts',
			)
		);
		$screen = new Posts_Screen();
		$this->assertNull( $screen->handle() );
		ob_start();
		$screen->render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<h1>Reject Post</h1>', $html );
		$this->assertStringContainsString( 'A question to reject', $html );
		$this->assertStringNotContainsString( 'An already hidden question', $html );
		$this->assertStringContainsString( 'Optional. The author sees the reason on the post.', $html );
		$this->assertStringContainsString( '<input type="hidden" name="post[]" value="' . $hidden->id . '" />', $html );
		$this->assertTrue( $this->post( $queued->id )->is_queued() );

		// With nothing it could change, there is nothing to ask: the result says what failed.
		$this->request(
			array(
				'action'   => 'hide',
				'post'     => (string) $hidden->id,
				'_wpnonce' => wp_create_nonce( 'easyq-post-hide_' . $hidden->id ),
			)
		);
		$this->assertStringContainsString( 'easyq_did=hide&easyq_done=0&easyq_failed=1', (string) ( new Posts_Screen() )->handle() );
	}

	public function test_lists_posts_with_views_filters_and_actions(): void {
		$queued = $this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );
		$this->ask( new Actor( null, null, '192.0.2.44' ), 'A question by a visitor' );
		$category = Services::categories()->create( null, 'Software' );
		$this->assertIsInt( $category );
		$this->request( array( 'view' => 'pending' ) );

		$html = $this->render();
		$this->assertStringContainsString( '<h1 class="wp-heading-inline">Q&amp;A Posts</h1>', $html );
		$this->assertStringContainsString( 'class="current" aria-current="page">Pending <span class="count">(1)</span>', $html );
		$this->assertStringContainsString( 'All <span class="count">(2)</span>', $html );
		$this->assertStringContainsString( 'A question awaiting approval', $html );
		$this->assertStringNotContainsString( 'A question by a visitor', $html );
		$this->assertStringContainsString( esc_url( Posts_Screen::action_url( 'approve', $queued->id ) ), $html );
		// Whole phrases as accessible names, as core names the actions of comments (F-230).
		$this->assertStringContainsString( 'aria-label="Approve this post"', $html );
		$this->assertStringContainsString( '<option value="approve">Approve</option>', $html );
		$this->assertStringNotContainsString( '<option value="delete">', $html );
		$this->assertStringContainsString( '>Software</option>', $html );

		// The IP address of an anonymous post links to its posts and its panel.
		$this->request( array() );
		$this->assertStringContainsString( '>192.0.2.44</a>', $this->render() );

		$this->request( array( 'ip' => '192.0.2.44' ) );
		$html = $this->render();
		$this->assertStringContainsString( '<h2>IP address 192.0.2.44</h2>', $html );
		$this->assertStringContainsString( 'value="block">Block this IP address</button>', $html );
		$this->assertStringContainsString( 'A question by a visitor', $html );
		$this->assertStringNotContainsString( 'A question awaiting approval', $html );
	}

	public function test_blocks_ip_addresses_from_the_panel(): void {
		$this->request(
			array( 'ip' => '192.0.2.44' ),
			array(
				'easyq_ip_action' => 'block',
				'_wpnonce'        => wp_create_nonce( 'easyq-ip_192.0.2.44' ),
			)
		);

		$redirect = (string) ( new Posts_Screen() )->handle();

		$this->assertStringContainsString( 'did=block', $redirect );
		$this->assertSame( '192.0.2.44', Options::get_string( 'spam', 'block_ips_write' ) );
		$this->assertStringContainsString( 'value="unblock">Unblock this IP address</button>', $this->render() );
	}

	public function test_the_bulk_action_below_the_list_counts_as_the_one_above(): void {
		$visible = $this->ask( $this->user(), 'A question hidden from below' );
		$this->request(
			array(
				'action'           => '-1',
				'action2'          => 'hide',
				'post'             => array( (string) $visible->id ),
				'_wpnonce'         => wp_create_nonce( 'bulk-easyq-posts' ),
				'_wp_http_referer' => '/wp-admin/admin.php?page=easyq-posts',
			),
			array( 'easyq_reason' => '' )
		);

		$this->assertStringContainsString( 'easyq_did=hide&easyq_done=1', (string) ( new Posts_Screen() )->handle() );
		$this->assertTrue( $this->post( $visible->id )->is_hidden() );
	}

	public function test_a_search_names_its_terms_as_core_does(): void {
		$this->request( array( 's' => 'widget' ) );

		// In bold, as wp-admin/edit.php and the other lists of easyQ (F-451), and escaped.
		$this->assertStringContainsString( '<span class="subtitle">Search results for: <strong>widget</strong></span>', $this->render() );
		$this->request( array( 's' => 'R&D "x"' ) );
		$this->assertStringContainsString( 'Search results for: <strong>R&amp;D &quot;x&quot;</strong></span>', $this->render() );
	}

	public function test_each_action_reports_what_it_did(): void {
		foreach ( array(
			'approve'     => '2 posts approved.',
			'reject'      => '2 posts rejected.',
			'clear-flags' => 'Flags cleared from 2 posts.',
			'hide'        => '2 posts hidden.',
			'reshow'      => '2 posts shown again.',
			'reopen'      => '2 questions reopened.',
			'delete'      => '2 posts deleted permanently.',
			'hide-all'    => '2 posts from this IP address hidden.',
		) as $did => $text ) {
			$this->request(
				array(
					'easyq_did'  => $did,
					'easyq_done' => '2',
				)
			);
			$this->assertStringContainsString( $text, $this->render(), $did );
		}
	}

	public function test_the_ip_panel_offers_its_buttons_only_to_those_who_may_use_them(): void {
		$visitor = new Actor( null, null, '192.0.2.45' );
		$this->ask( $visitor, 'A question from a blocked address' );
		Options::update( 'spam', array( 'block_ips_write' => '192.0.2.45' ) );
		$this->request( array( 'ip' => '192.0.2.45' ) );

		// A moderator may block and hide all posts of the address.
		$this->assertStringContainsString( 'value="hide-all">Hide all posts from this IP address</button>', $this->render() );

		// A Q&A editor sees addresses (default of `permit_anon_view_ips`) but may not block them.
		Options::update(
			'general',
			array(
				'role_levels' => array(
					'administrator' => \EasyQ\Users\Levels::ADMIN,
					'author'        => \EasyQ\Users\Levels::EDITOR,
				),
			)
		);
		wp_set_current_user( (int) $this->user( 'author' )->user_id );
		$html = $this->render();
		$this->assertStringContainsString( 'This address is blocked by: 192.0.2.45', $html );
		$this->assertStringNotContainsString( 'easyq_ip_action', $html );
	}

	public function test_the_list_names_closed_questions_and_links_their_category(): void {
		Options::update( 'general', array( 'tags_or_categories' => 'c' ) );
		$category = Services::categories()->create( null, 'Hardware' );
		$this->assertIsInt( $category );
		$question = $this->ask( $this->user(), 'A closed question in a category', 'x', array(), $category );
		Services::post_service()->close_with_note( Actor::current(), $question, 'Answered elsewhere.' );
		$this->request( array() );

		$html = $this->render();
		$this->assertStringContainsString( '<span class="post-state">Question</span> — <strong>Closed</strong></p><p><strong>A closed question in a category</strong>', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( Posts_Screen::url( array( 'category' => $category ) ) ) . '">Hardware</a>', $html );
	}

	public function test_counts_posts_awaiting_approval_in_the_menu_and_admin_bar(): void {
		global $submenu;

		$this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );
		$this->ask( $this->user(), 'Another question awaiting it', 'x', array(), null, true );
		$screen = new Posts_Screen();

		$screen->add_menu();
		$labels = array_column( $submenu[ Dashboard_Screen::PAGE ] ?? array(), 0, 2 );
		$this->assertStringContainsString( 'Posts <span class="awaiting-mod count-2"><span class="pending-count" aria-hidden="true">2</span><span class="screen-reader-text">2 posts awaiting approval</span></span>', $labels[ Posts_Screen::PAGE ] ?? '' );

		$admin_bar = new WP_Admin_Bar();
		$screen->add_admin_bar_node( $admin_bar );
		$node = $admin_bar->get_node( 'easyq-pending' );
		$this->assertNotNull( $node );
		$this->assertStringContainsString( '2 Q&amp;A posts awaiting approval', (string) $node->title );

		// Users who do not moderate see neither.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$admin_bar = new WP_Admin_Bar();
		$screen->add_admin_bar_node( $admin_bar );
		$this->assertNull( $admin_bar->get_node( 'easyq-pending' ) );
	}

	public function test_the_admin_bar_has_no_node_while_nothing_waits(): void {
		$admin_bar = new WP_Admin_Bar();
		( new Posts_Screen() )->add_admin_bar_node( $admin_bar );

		$this->assertNull( $admin_bar->get_node( 'easyq-pending' ) );
	}

	public function test_the_views_say_when_they_are_empty_and_offer_their_actions(): void {
		$this->request( array( 'view' => 'pending' ) );
		$this->assertStringContainsString( 'No posts are awaiting approval.', $this->render() );

		$question = $this->ask( $this->user() );
		Services::votes()->flag( $this->user(), $question, $question );
		$this->request( array( 'view' => 'flagged' ) );
		$html = $this->render();
		$this->assertStringContainsString( '<option value="clear-flags">', $html );
		$this->assertStringContainsString( '<option value="hide">', $html );
	}

	public function test_a_hidden_comment_with_flags_is_listed_as_such(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer, 'A comment that was flagged twice.' );
		Options::update( 'viewing', array( 'voting_on_cs' => true ) );
		Services::votes()->flag( $this->user(), $this->post( $comment->id ), $question );
		Services::votes()->flag( $this->user(), $this->post( $comment->id ), $question );
		Services::post_service()->set_comment_status( Actor::system(), $this->post( $comment->id ), $question, $answer, Post::STATUS_HIDDEN );
		$this->request( array( 'view' => 'hidden' ) );

		$html = $this->render();
		$this->assertStringContainsString( '<span class="post-state">Comment</span> — <strong>Hidden, 2 flags,', $html );

		$table = new \EasyQ\Admin\Posts_List_Table( Posts_Screen::filters() );
		$label = new \ReflectionMethod( $table, 'get_primary_column_aria_label' );
		$this->assertSame( 'Comment: A comment that was flagged twice.', $label->invoke( $table, $this->post( $comment->id ) ) );
	}

	public function test_a_failed_action_is_reported_as_an_error(): void {
		$this->request(
			array(
				'easyq_did'    => 'hide',
				'easyq_done'   => '1',
				'easyq_failed' => '2',
			)
		);
		$this->assertStringContainsString( '2 posts could not be changed', $this->render() );

		$this->request( array( 'easyq_did' => 'failed' ) );
		$this->assertMatchesRegularExpression( '/notice-error[^>]*><p>The action could not be carried out./', $this->render() );
	}

	public function test_row_headers_have_short_names(): void {
		$question = $this->ask( $this->user(), 'A question with a short name' );
		$answer   = $this->answer( $this->user(), $question, 'An answer that is longer than the eight words of its row header name.' );
		$table    = new \EasyQ\Admin\Posts_List_Table( Posts_Screen::filters() );
		$label    = new \ReflectionMethod( $table, 'get_primary_column_aria_label' );

		$this->assertSame( 'A question with a short name', $label->invoke( $table, $question ) );
		$this->assertSame( 'Answer: An answer that is longer than the eight&hellip;', $label->invoke( $table, $answer ) );

		// Core uses the name for the row header since WordPress 7.1.
		if ( method_exists( \WP_List_Table::class, 'get_primary_column_aria_label' ) ) {
			$this->assertStringContainsString( 'scope="row" aria-label="A question with a short name"', $this->render() );
		}
	}

	public function test_a_post_offers_only_the_row_actions_the_moderator_may_use(): void {
		wp_set_current_user( $this->administrator() );
		set_current_screen( 'easyq_page_easyq-posts' );
		$visible = $this->ask( $this->user(), 'A visible question in the list' );
		$hidden  = $this->ask( $this->user(), 'A hidden question in the list' );
		Services::post_service()->set_question_status( Actor::system(), $hidden, Post::STATUS_HIDDEN );
		$row = fn ( Post $post ): string => ( new \EasyQ\Admin\Posts_List_Table( array() ) )->column_content( $this->post( $post->id ) );

		// What the rules of the post allow, as the buttons of the question page.
		$this->assertStringContainsString( 'action=hide', $row( $visible ) );
		$this->assertStringNotContainsString( 'action=reshow', $row( $visible ) );
		$this->assertStringNotContainsString( 'action=delete', $row( $visible ) );
		$this->assertStringContainsString( 'action=reshow', $row( $hidden ) );
		$this->assertStringNotContainsString( 'action=hide', $row( $hidden ) );
	}
}
