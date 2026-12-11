<?php
/**
 * Tests for the pages of the frontend on the ways no other test takes: templates and login,
 * navigation, feeds, and blocks that render nothing or a rare field.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Feeds\Feeds;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\Router;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\Templates;
use EasyQ\Frontend\URLs;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * @covers \EasyQ\Frontend\Templates
 * @covers \EasyQ\Frontend\Navigation
 * @covers \EasyQ\Feeds\Feeds
 * @covers \EasyQ\Blocks\Blocks
 * @covers \EasyQ\Blocks\Block_Context
 * @covers \EasyQ\Blocks\Render\Forms
 * @covers \EasyQ\Blocks\Render\Messages_Render
 * @covers \EasyQ\Blocks\Render\Post_Fields
 * @covers \EasyQ\Blocks\Render\Widgets
 */
final class Frontend_Page_Paths_Test extends Test_Case {

	/**
	 * Paths of the theme before a test changed them.
	 *
	 * @var array{0: mixed, 1: mixed}
	 */
	private array $theme_paths = array( null, null );

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		add_filter( 'wp_mail_from', array( $this, 'mail_from' ) );
		$this->theme_paths = array( $GLOBALS['wp_stylesheet_path'] ?? null, $GLOBALS['wp_template_path'] ?? null );
	}

	public function tear_down(): void {
		remove_filter( 'wp_mail_from', array( $this, 'mail_from' ) );
		Block_Context::router()->set_current( null );
		Newsletter::cancel();
		unset( $_GET['newsletter'], $_GET['user'], $_GET['key'], $_GET['sort'] );
		[ $GLOBALS['wp_stylesheet_path'], $GLOBALS['wp_template_path'] ] = $this->theme_paths;
		parent::tear_down();
	}

	/**
	 * Gives test mails a sender that PHPMailer accepts on localhost.
	 *
	 * @return string
	 */
	public function mail_from(): string {
		return 'wordpress@example.org';
	}

	/**
	 * Renders a block on a route, with the context the lists pass on.
	 *
	 * @param string               $name       Block name.
	 * @param Route|null           $route      Route of the page.
	 * @param array<string, mixed> $attributes Attributes.
	 * @param array<string, mixed> $context    Block context.
	 * @return string
	 */
	private function block( string $name, ?Route $route = null, array $attributes = array(), array $context = array() ): string {
		Block_Context::router()->set_current( $route );
		\EasyQ\Blocks\Render::reset_ids();

		return ( new \WP_Block(
			array(
				'blockName'    => $name,
				'attrs'        => $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			$context
		) )->render();
	}

	/**
	 * Calls a hook of `template_redirect` that may redirect, and returns the address.
	 *
	 * @param callable $call The hook.
	 * @return string|null Address of the redirect; null if the request went on.
	 */
	private function redirect_of( callable $call ): ?string {
		$redirect = null;
		$stop     = static function ( $location ) use ( &$redirect ): void {
			$redirect = (string) $location;
			throw new \RuntimeException( 'redirect' );
		};
		add_filter( 'wp_redirect', $stop );
		try {
			$call();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}

		return $redirect;
	}

	/**
	 * As `auth_redirect()`, the redirect of a visitor to the login is sent with the headers that
	 * keep caches from storing it (F-462). In a process of its own, where no output has sent the
	 * headers yet, so that `nocache_headers()` reaches its filter.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_redirect_to_the_login_is_not_cached(): void {
		$this->assertFalse( headers_sent(), 'The headers of this process are not sent yet.' );
		$asked = 0;
		$count = static function ( array $headers ) use ( &$asked ): array {
			++$asked;
			return $headers;
		};
		add_filter( 'nocache_headers', $count );
		wp_set_current_user( 0 );
		$_SERVER['REQUEST_URI'] = '/questions/favorites/';
		Block_Context::router()->set_current( new Route( 'favorites' ) );

		$this->assertNotNull( $this->redirect_of( array( new Templates( Block_Context::router() ), 'require_login' ) ) );
		$this->assertSame( 1, $asked );
		remove_filter( 'nocache_headers', $count );
		Block_Context::router()->set_current( null );
	}

	public function test_a_query_address_of_a_page_leads_to_its_pretty_address(): void {
		// The category dropdown sends `?easyq_route=…&easyq_arg=…`; with permalinks that is a second
		// address of the page, which core redirects (`redirect_canonical()`, F-431).
		$this->set_permalink_structure( '/%postname%/' );
		$parent = Services::categories()->create( null, 'Garden Tools' );
		$this->assertIsInt( $parent );
		$child = Services::categories()->create( $parent, 'Hand Tools' );
		$this->assertIsInt( $child );
		$router   = Block_Context::router();
		$sent     = array(
			'category' => array(
				Routes::ROUTE_VAR => 'category',
				Routes::ARG_VAR   => 'garden-tools/hand-tools',
			),
			'activity' => array(
				Routes::ROUTE_VAR => 'activity',
				Routes::ARG_VAR   => 'garden-tools',
				'sort'            => 'hot',
			),
		);
		$expected = array(
			'category' => Routes::url( 'category', 'garden-tools/hand-tools' ),
			'activity' => Routes::url( 'activity', 'garden-tools', null, array( 'sort' => 'hot' ) ),
		);
		foreach ( $sent as $name => $get ) {
			$_GET = $get;
			$router->set_current( $router->resolve( $get[ Routes::ROUTE_VAR ], $get[ Routes::ARG_VAR ], null ) );
			$this->assertSame( $expected[ $name ], $this->redirect_of( array( $router, 'redirect_canonical' ) ), $name );
		}

		// The pretty address itself, a page that is not found and a site without permalinks stay.
		$_GET = array( 'sort' => 'hot' );
		$this->assertNull( $this->redirect_of( array( $router, 'redirect_canonical' ) ) );
		$_GET = array(
			Routes::ROUTE_VAR => 'category',
			Routes::ARG_VAR   => 'no-such-category',
		);
		$router->set_current( $router->resolve( 'category', 'no-such-category', null ) );
		$this->assertNull( $this->redirect_of( array( $router, 'redirect_canonical' ) ) );
		$this->set_permalink_structure( '' );
		$_GET = $sent['category'];
		$router->set_current( $router->resolve( 'category', 'garden-tools/hand-tools', null ) );
		$this->assertNull( $this->redirect_of( array( $router, 'redirect_canonical' ) ) );
		$router->set_current( null );
	}

	public function test_pages_of_others_keep_the_template_core_chose(): void {
		Block_Context::router()->set_current( null );
		$templates = new Templates( Block_Context::router() );

		$this->assertSame( '/themes/any/single.php', $templates->template_include( '/themes/any/single.php' ) );
		$this->assertFalse( is_404() );
	}

	public function test_pages_about_the_logged_in_user_send_visitors_to_the_login_form(): void {
		$templates = new Templates( Block_Context::router() );
		$other     = get_userdata( (int) $this->user()->user_id );
		$this->assertInstanceOf( \WP_User::class, $other );
		$server               = $_SERVER;
		$_SERVER['HTTP_HOST'] = 'example.org';

		$pages = array(
			'favorites' => new Route( 'favorites' ),
			'updates'   => new Route( 'updates' ),
			'messages'  => new Route( 'messages' ),
			'message'   => new Route( 'message', $other ),
		);
		foreach ( $pages as $name => $route ) {
			wp_set_current_user( 0 );
			$_SERVER['REQUEST_URI'] = '/questions/' . $name . '/?box=sent';
			Block_Context::router()->set_current( $route );

			// As `auth_redirect()`: back to the requested page after logging in.
			$this->assertSame(
				wp_login_url( set_url_scheme( 'http://example.org/questions/' . $name . '/?box=sent' ) ),
				$this->redirect_of( array( $templates, 'require_login' ) ),
				$name
			);

			wp_set_current_user( $other->ID );
			$this->assertNull( $this->redirect_of( array( $templates, 'require_login' ) ), "$name: the user is logged in." );
		}

		// Pages for everybody, and pages of others, are left alone.
		wp_set_current_user( 0 );
		foreach ( array( new Route( 'questions' ), new Route( 'account' ), new Route( 'user', $other ), null ) as $route ) {
			Block_Context::router()->set_current( $route );
			$this->assertNull( $this->redirect_of( array( $templates, 'require_login' ) ), (string) $route?->name );
		}

		// Without the address of the request, the login form leads back to the front page.
		unset( $_SERVER['REQUEST_URI'] );
		Block_Context::router()->set_current( new Route( 'favorites' ) );
		$this->assertSame( wp_login_url( set_url_scheme( 'http://example.org/' ) ), $this->redirect_of( array( $templates, 'require_login' ) ) );

		$_SERVER = $server;
	}

	/**
	 * Opens a Q&A page in a classic theme and returns the template file.
	 *
	 * @param string $url   Address.
	 * @param string $child Directory of a child theme to stand in the place of the theme's; empty for none.
	 * @return string
	 */
	private function open_in_classic_theme( string $url, string $child = '' ): string {
		switch_theme( 'twentytwentyone' );
		$this->assertFalse( wp_is_block_theme() );
		$this->go_to( $url );
		if ( '' !== $child ) {
			// What `locate_template()` searches first: the directory of the active (child) theme.
			$GLOBALS['wp_stylesheet_path'] = $child;
		}

		return (string) ( new Templates( Block_Context::router() ) )->template_include( 'index.php' );
	}

	public function test_a_classic_theme_prints_the_page_with_its_own_file(): void {
		$question = $this->ask( $this->user(), 'A question the theme prints itself' );
		$theme    = dirname( __DIR__ ) . '/fixtures/classic-theme';

		$template = $this->open_in_classic_theme( Routes::url( 'question', $question->id ), $theme );

		$this->assertSame( $theme . '/easyq/classic.php', $template );
		// The file of the theme prints the whole page, so the blocks keep their heading, and the
		// query is not made a page for the page template of the theme.
		$this->assertStringContainsString( '<h1', Templates::classic_html() );
		$this->assertStringContainsString( 'A question the theme prints itself', Templates::classic_html() );
		$this->assertStringContainsString( 'wp-block-easyq-post-content', Templates::classic_html() );
		$this->assertFalse( is_page() );
		$this->assertFalse( has_filter( 'the_content', array( Templates::class, 'classic_content' ) ) );
		ob_start();
		require $template;
		$page = (string) ob_get_clean();
		$this->assertStringContainsString( '<main id="fixture-theme-page">', $page );
		$this->assertStringContainsString( Templates::classic_html(), $page );

		// A theme without the file shows the page with its page template, without the heading.
		$GLOBALS['wp_stylesheet_path'] = $this->theme_paths[0];
		$this->assertSame( get_theme_root() . '/twentytwentyone/page.php', $this->open_in_classic_theme( Routes::url( 'question', $question->id ) ) );
		$this->assertStringNotContainsString( '<h1', Templates::classic_html() );
	}

	public function test_a_classic_theme_that_asks_for_comments_gets_the_empty_template_of_the_plugin(): void {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_content' => 'A comment of the blog that is not about the question.',
			)
		);
		$question = $this->ask( $this->user() );
		$this->open_in_classic_theme( Routes::url( 'question', $question->id ) );
		the_post();
		$file = \EasyQ\PLUGIN_DIR . '/includes/frontend/views/no-comments.php';
		$this->assertFileExists( $file );

		// The page template of Twenty Twenty-One asks only if comments are open; others, such as
		// the default theme before it, call `comments_template()` on every page.
		ob_start();
		comments_template();
		$html = (string) ob_get_clean();

		$this->assertSame( '', $html, 'Neither the comments of the site nor a comment form.' );
		$this->assertContains( realpath( $file ), array_map( 'realpath', get_included_files() ), 'Core loaded the file of the plugin.' );
		$this->assertSame( array(), $GLOBALS['wp_query']->comments );

		// Without the page that stands for a Q&A page, the theme keeps its own template.
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		$this->assertSame( '/themes/any/comments.php', apply_filters( 'comments_template', '/themes/any/comments.php' ) );
	}

	public function test_only_the_navigation_link_block_gets_the_q_and_a_pages(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$names    = static fn ( string $block ): array => array_column( (array) $registry->get_registered( $block )?->get_variations(), 'name' );

		$this->assertContains( 'easyq-ask', $names( 'core/navigation-link' ) );
		foreach ( array( 'core/navigation-submenu', 'core/social-link', 'core/paragraph' ) as $block ) {
			$this->assertNotNull( $registry->get_registered( $block ), $block );
			$this->assertSame( array(), array_filter( $names( $block ), static fn ( $name ): bool => is_string( $name ) && str_starts_with( $name, 'easyq-' ) ), $block );
		}
		// The variations of another block arrive as they were.
		$given = array( array( 'name' => 'kept' ) );
		$this->assertSame( $given, apply_filters( 'get_block_type_variations', $given, $registry->get_registered( 'core/paragraph' ) ) );
	}

	public function test_the_lists_of_answers_and_comments_and_tag_pages_have_their_feeds(): void {
		$author   = $this->user();
		$question = $this->ask( $author, 'A question for the feeds', 'Text', array( 'pasta' ) );
		$answer   = $this->answer( $this->user(), $question, 'An answer for its feed.' );
		$this->comment( $this->user(), $question, $answer, 'A comment for its feed.' );
		Options::update(
			'feeds',
			array(
				'feed_for_hot'    => true,
				'feed_for_tag_qs' => true,
			)
		);
		$feeds = new Feeds( Block_Context::router() );

		$this->assertSame( array( 'answers', null ), Feeds::for_route( new Route( 'answers' ) ) );
		$this->assertSame( array( 'comments', null ), Feeds::for_route( new Route( 'comments' ) ) );
		$this->assertSame( array( 'tag', 'pasta' ), Feeds::for_route( new Route( 'tag', 'pasta' ) ) );
		// The questions page by its sort order, as in Question2Answer.
		$this->assertSame( array( 'questions', null ), Feeds::for_route( new Route( 'questions' ), '', '' ) );
		$this->assertSame( array( 'hot', null ), Feeds::for_route( new Route( 'questions' ), '', 'hot' ) );
		$this->assertNull( Feeds::for_route( new Route( 'questions' ), '', 'views' ) );

		$answers = $feeds->channel( 'answers', null, new Actor() );
		$this->assertNotNull( $answers );
		$this->assertSame( 'Recent answers', $answers['title'] );
		$this->assertSame( array( URLs::post( $this->post( $answer->id ) ) ), array_column( $answers['items'], 'link' ) );
		$comments = $feeds->channel( 'comments', null, new Actor() );
		$this->assertNotNull( $comments );
		$this->assertSame( 'Recent comments', $comments['title'] );
		$this->assertCount( 1, $comments['items'] );
		$this->assertStringContainsString( 'A comment for its feed.', (string) $comments['items'][0]['description'] );

		// The page links the feed it has.
		$link = function ( ?Route $route ) use ( $feeds ): string {
			Block_Context::router()->set_current( $route );
			ob_start();
			$feeds->discovery_link();
			return (string) ob_get_clean();
		};
		$this->assertStringContainsString( 'Recent answers Feed"', $link( new Route( 'answers' ) ) );
		$this->assertStringContainsString( esc_url( Feeds::url( 'answers' ) ), $link( new Route( 'answers' ) ) );
		$this->assertStringContainsString( 'Recent comments Feed"', $link( new Route( 'comments' ) ) );
		$this->assertStringContainsString( esc_url( Feeds::url( 'tag', 'pasta' ) ), $link( new Route( 'tag', 'pasta' ) ) );
		// A page of others has none, and neither have the answers once their feed is off.
		$this->assertSame( '', $link( null ) );
		Options::update( 'feeds', array( 'feed_for_activity' => false ) );
		$this->assertNull( Feeds::for_route( new Route( 'answers' ) ) );
		$this->assertNull( Feeds::for_route( new Route( 'comments' ) ) );
		$this->assertSame( '', $link( new Route( 'comments' ) ) );
		Options::update( 'feeds', array( 'feed_for_tag_qs' => false ) );
		$this->assertNull( Feeds::for_route( new Route( 'tag', 'pasta' ) ) );
	}

	public function test_core_blocks_show_address_author_and_date_of_a_post_and_points_and_title_of_a_user(): void {
		Options::update( 'points', array( 'user_titles' => array( 100 => 'Newcomer' ) ) );
		$author = $this->take_part( self::factory()->user->create( array( 'display_name' => 'Tom & Jerry' ) ) );
		$post   = $this->ask( new Actor( $author ), 'A bound question' );
		$block  = new \WP_Block( array( 'blockName' => 'core/paragraph' ) );
		Block_Context::router()->set_current( new Route( 'question', $post ) );
		$source = get_block_bindings_source( 'easyq/post' );
		$this->assertNotNull( $source );

		$this->assertSame( esc_url( URLs::post( $post ) ), $source->get_value( array( 'key' => 'url' ), $block, 'url' ) );
		$this->assertStringContainsString( (string) $post->id, (string) $source->get_value( array( 'key' => 'url' ), $block, 'url' ) );
		$this->assertSame( 'Tom &amp; Jerry', $source->get_value( array( 'key' => 'author' ), $block, 'content' ) );
		$this->assertSame( esc_html( \EasyQ\Blocks\Render::date( $post->created ) ), $source->get_value( array( 'key' => 'date' ), $block, 'content' ) );
		$this->assertStringEndsWith( ' ago', (string) $source->get_value( array( 'key' => 'date' ), $block, 'content' ) );
		$this->assertNull( $source->get_value( array( 'key' => 'no-such-key' ), $block, 'content' ) );

		$user = get_block_bindings_source( 'easyq/user' );
		$this->assertNotNull( $user );
		Block_Context::router()->set_current( new Route( 'user', get_userdata( $author ) ) );
		// A question is worth 20 points on the 100 every user starts with.
		$this->assertSame( '120', $user->get_value( array( 'key' => 'points' ), $block, 'content' ) );
		$this->assertSame( 'Newcomer', $user->get_value( array( 'key' => 'title' ), $block, 'content' ) );
		Options::update( 'points', array( 'user_titles' => array( 100 => 'Tom & Jerry fan' ) ) );
		Services::reset();
		$this->assertSame( 'Tom &amp; Jerry fan', $user->get_value( array( 'key' => 'title' ), $block, 'content' ) );
	}

	public function test_code_that_renders_before_the_plugin_set_its_router_gets_one(): void {
		$property = new \ReflectionProperty( Block_Context::class, 'router' );
		$set      = $property->getValue();
		$property->setValue( null, null );

		try {
			$router = Block_Context::router();
			$this->assertInstanceOf( Router::class, $router );
			$this->assertNotSame( $set, $router );
			$this->assertNull( $router->current(), 'No Q&A page yet.' );
			$this->assertSame( $router, Block_Context::router(), 'The same router from then on.' );
			// A block rendered that early is on no Q&A page.
			$this->assertSame( '', $this->block( 'easyq/categories', null, array( 'showChildrenOfCurrent' => true ) ) );
		} finally {
			$property->setValue( null, $set );
		}
	}

	public function test_the_account_form_offers_the_newsletter_and_says_how_far_the_subscription_is(): void {
		$user = (int) $this->user()->user_id;
		wp_set_current_user( $user );
		$form = fn (): string => $this->block( 'easyq/account', new Route( 'account' ) );

		$this->assertStringNotContainsString( 'name="newsletter"', $form(), 'There is no newsletter.' );

		Options::update(
			'newsletter',
			array(
				'mailing_enabled' => true,
				'mailing_subject' => 'News of the month',
				'mailing_body'    => 'Here is what happened.',
			)
		);
		$html = $form();
		// The hidden field says "no" when the box is not checked, as for the other switches.
		$this->assertStringContainsString( '<input type="hidden" name="newsletter" value="0" /><p><label><input type="checkbox" name="newsletter" value="1" /> Send me the newsletter</label></p>', $html );

		$this->assertTrue( Services::newsletter()->subscribe( get_userdata( $user ) ) );
		$this->assertSame( 'pending', Newsletter::state( $user ) );
		$html = $form();
		$this->assertStringContainsString( "<input type=\"checkbox\" name=\"newsletter\" value=\"1\" checked='checked' /> Send me the newsletter</label> (waiting for your confirmation by email)</p>", $html );

		$mails = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertSame( 1, preg_match( '/key=([A-Za-z0-9]+)/', (string) end( $mails )['body'], $match ) );
		$this->assertTrue( Services::newsletter()->confirm( $user, $match[1] ) );
		$html = $form();
		$this->assertStringContainsString( "name=\"newsletter\" value=\"1\" checked='checked' /> Send me the newsletter</label></p>", $html );
		$this->assertStringNotContainsString( 'waiting for your confirmation', $html );
	}

	public function test_the_link_of_the_confirmation_email_shows_a_form_that_asks_first(): void {
		$_GET['newsletter'] = 'confirm';
		$_GET['user']       = '17';
		$_GET['key']        = 'abc"x';

		$html = $this->block( 'easyq/unsubscribe', new Route( 'unsubscribe' ) );

		$this->assertStringContainsString( '<form method="post"', $html );
		$this->assertStringContainsString( '<input type="hidden" name="easyq_form" value="newsletter_confirm" />', $html );
		$this->assertStringContainsString( '<p>Do you want to get the newsletter?</p>', $html );
		$this->assertStringContainsString( '<input type="hidden" name="user" value="17" />', $html );
		$this->assertStringContainsString( '<input type="hidden" name="key" value="abc&quot;x" />', $html );
		$this->assertStringContainsString( '>Confirm the newsletter</button>', $html );
		$this->assertStringNotContainsString( 'name="easyq_post"', $html, 'The form is for no post.' );
		// The nonce of the form the handler checks.
		$this->assertStringContainsString( 'name="_easyq_nonce" value="' . wp_create_nonce( \EasyQ\Frontend\Form_Handler::nonce_action( 'newsletter_confirm' ) ) . '"', $html );
	}

	public function test_the_conversation_page_without_its_user_shows_nothing(): void {
		Options::update( 'users', array( 'allow_private_messages' => true ) );
		$other = get_userdata( $this->take_part( (int) $this->user()->user_id ) );
		$this->assertInstanceOf( \WP_User::class, $other );
		wp_set_current_user( $this->take_part( (int) $this->user()->user_id ) );

		$this->assertStringContainsString( '<form', $this->block( 'easyq/messages', new Route( 'message', $other ) ) );
		// The router answers such an address with "not found"; a route built without the user shows no form to nobody.
		$this->assertSame( '', $this->block( 'easyq/messages', new Route( 'message' ) ) );
	}

	public function test_the_votes_block_shows_nothing_where_votes_are_off_or_the_post_takes_none(): void {
		$question = $this->ask( $this->user() );
		$votes    = fn ( int $id ): string => $this->block( 'easyq/post-votes', new Route( 'question', $question ), array(), array( 'easyq/postId' => $id ) );
		$this->assertStringContainsString( 'wp-block-easyq-post-votes', $votes( $question->id ) );

		Options::update( 'viewing', array( 'voting_on_qs' => false ) );
		$this->assertSame( '', $votes( $question->id ) );
		Options::update( 'viewing', array( 'voting_on_qs' => true ) );
		$this->assertNotSame( '', $votes( $question->id ) );

		// The note of a closed question is a post without votes.
		$this->assertTrue( Services::post_service()->close_with_note( new Actor( $this->administrator() ), $question, 'Closed with a note.' ) );
		global $wpdb;
		$note = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s AND parent_id = %d', \EasyQ\Database\Schema::table( 'posts' ), Post::NOTE, $question->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored row.
		$this->assertGreaterThan( 0, $note );
		wp_set_current_user( $this->administrator() );
		$this->assertSame( '', $votes( $note ) );
	}

	public function test_blocks_about_the_page_show_nothing_on_a_page_without_their_subject(): void {
		$parent = Services::categories()->create( null, 'Cooking' );
		$this->assertIsInt( $parent );
		$this->assertIsInt( Services::categories()->create( $parent, 'Pasta' ) );
		$category = Services::categories()->find( $parent );
		$this->assertNotNull( $category );
		wp_set_current_user( (int) $this->user()->user_id );

		// The subcategories of the current category, where there is one.
		$children = array( 'showChildrenOfCurrent' => true );
		$this->assertStringContainsString( 'Pasta', $this->block( 'easyq/categories', new Route( 'category', $category ), $children ) );
		$this->assertStringNotContainsString( 'Cooking', $this->block( 'easyq/categories', new Route( 'category', $category ), $children ) );
		$this->assertSame( '', $this->block( 'easyq/categories', new Route( 'questions' ), $children ) );
		$this->assertStringContainsString( 'Cooking', $this->block( 'easyq/categories', new Route( 'questions' ) ) );

		// The favorite button, where the page is about something to follow.
		$this->assertStringContainsString( '<button', $this->block( 'easyq/favorite-button', new Route( 'category', $category ) ) );
		$this->assertSame( '', $this->block( 'easyq/favorite-button', new Route( 'questions' ) ) );
		$this->assertSame( '', $this->block( 'easyq/favorite-button', null ) );

		// The heading of the page, where the page has a title: a category page built without its category has none.
		$this->assertStringContainsString( '>Cooking</h1>', $this->block( 'easyq/page-title', new Route( 'category', $category ) ) );
		$this->assertSame( '', $this->block( 'easyq/page-title', new Route( 'category' ) ) );
	}
}
