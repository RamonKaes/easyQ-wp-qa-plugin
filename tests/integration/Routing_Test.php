<?php
/**
 * Tests for Q&A routes.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\Templates;
use EasyQ\Frontend\URLs;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * @covers \EasyQ\Frontend\Routes
 * @covers \EasyQ\Frontend\Router
 * @covers \EasyQ\Frontend\Route
 * @covers \EasyQ\Frontend\URLs
 * @covers \EasyQ\Frontend\Templates
 */
final class Routing_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		Block_Context::router()->add_rewrite_rules();
		flush_rewrite_rules( false );
	}

	public function test_builds_pretty_addresses(): void {
		$this->assertSame( home_url( '/questions/' ), Routes::url( 'home' ) );
		$this->assertSame( home_url( '/questions/tag/block%20themes/' ), Routes::url( 'tag', 'block themes' ) );
		$this->assertSame( home_url( '/questions/categories/a/b/' ), Routes::url( 'category', 'a/b' ) );
		$this->assertSame( home_url( '/questions/user/ada/wall/' ), Routes::url( 'user', 'ada', 'wall' ) );
		$this->assertSame( home_url( '/questions/ask/?follow=3' ), Routes::url( 'ask', null, null, array( 'follow' => 3 ) ) );
	}

	public function test_builds_query_addresses_without_pretty_permalinks(): void {
		$this->set_permalink_structure( '' );

		$this->assertSame( home_url( '/?easyq_route=tag&easyq_arg=php' ), Routes::url( 'tag', 'php' ) );
	}

	public function test_question_addresses_contain_a_shortened_title(): void {
		Options::update( 'viewing', array( 'q_urls_title_length' => 20 ) );
		$question = $this->ask( $this->user(), 'How do I configure the widget settings page?' );

		$this->assertSame( home_url( '/questions/' . $question->id . '/how-do-i-configure/' ), URLs::question( $question ) );
		$this->assertSame( 'question', URLs::slug( '!!!' ) );
	}

	public function test_uses_the_configured_base_slug(): void {
		Options::update( 'general', array( 'base_slug' => 'fragen' ) );

		$this->assertSame( home_url( '/fragen/' ), Routes::url( 'home' ) );
		$this->assertArrayHasKey( '^fragen/?$', Routes::rewrite_rules() );
	}

	/**
	 * Every tag that is written can be reached at its address, and the address of a tag as typed
	 * leads to it (F-265, F-289): writing and the router clean a tag the same way.
	 */
	public function test_every_written_tag_is_reached_at_its_address(): void {
		Options::update( 'posting', array( 'tag_separator_comma' => true ) );
		$typed = array( "x\0y", '<b>Bold</b>  Tag', "a \t b", "\u{202E}abc", 'x/y' );
		$tags  = \EasyQ\REST\Post_Input::tags( implode( ',', $typed ) );
		$this->assertSame( $tags, \EasyQ\REST\Post_Input::tags( $typed ) );
		$this->ask( $this->user(), 'A question with tags typed in many ways', 'Text.', $tags );

		$router = Block_Context::router();
		$this->assertCount( 5, $tags );
		foreach ( $tags as $index => $tag ) {
			$path = (string) wp_parse_url( URLs::tag( $tag ), PHP_URL_PATH );
			$this->assertSame( $tag, $router->resolve( 'tag', rawurldecode( basename( $path ) ), null )->tag(), $tag );
			$this->assertSame( $tag, $router->resolve( 'tag', $typed[ $index ], null )->tag(), $typed[ $index ] );
			$this->assertDoesNotMatchRegularExpression( '/[\x{0}-\x{1F}\x{7F}<>\x{202A}-\x{202E}]|  /u', $tag );
		}
	}

	public function test_resolves_routes(): void {
		$router   = Block_Context::router();
		$question = $this->ask( $this->user() );
		$category = Services::categories()->create( null, 'Software' );
		$this->assertIsInt( $category );
		$child = Services::categories()->create( $category, 'Plugins' );
		$this->assertIsInt( $child );
		$user = self::factory()->user->create_and_get( array( 'user_nicename' => 'ada' ) );
		$this->take_part( $user->ID );

		$this->assertSame( $question->id, $router->resolve( 'question', (string) $question->id, null )->question()?->id );
		$this->assertSame( 'not_found', $router->resolve( 'question', '999999', null )->name );
		$this->assertSame( 'widgets', $router->resolve( 'tag', 'widgets', null )->tag() );
		$this->assertSame( 'not_found', $router->resolve( 'tag', 'block themes', null )->name, 'No question uses the tag.' );
		$this->assertSame( $child, $router->resolve( 'category', 'software/plugins', null )->category()?->id );
		$this->assertSame( 'not_found', $router->resolve( 'category', 'plugins', null )->name );
		$this->assertSame( $user->ID, $router->resolve( 'user', 'ada', 'wall' )->user()?->ID );
		$this->assertNull( $router->resolve( 'user', 'ada', 'bogus' )->section );
		$this->assertSame( 'not_found', $router->resolve( 'unknown', null, null )->name );
		$this->assertSame( 'easyq-ask', $router->resolve( 'ask', null, null )->template_slug() );
		$this->assertSame( 'easyq-user-answers', $router->resolve( 'user', 'ada', 'answers' )->template_slug() );
		$this->assertSame( 'easyq-user', $router->resolve( 'user', 'ada', null )->template_slug() );
	}

	public function test_an_address_of_the_q_and_a_that_is_not_found_is_a_404_of_wordpress(): void {
		// The status alone is not the whole answer: themes, plugins and core ask `is_404()`, and
		// the visitor gets the 404 template of the theme, not the template of a Q&A page.
		$question = $this->ask( $this->user() );
		// Built from the route: replacing the ID in the address would also hit the same digits in the port.
		$this->go_to( Routes::url( 'question', '999999' ) );
		$this->assertSame( 'not_found', Block_Context::router()->current()?->name );

		$template = ( new Templates( Block_Context::router() ) )->template_include( 'index.php' );

		$this->assertTrue( is_404() );
		$this->assertSame( get_404_template(), $template );
		$this->assertNotSame( 'index.php', $template );

		// And a route without a template of its own, on a request core has found something for.
		$this->go_to( URLs::question( $question ) );
		$this->assertFalse( is_404() );
		Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'a-route-without-a-template' ) );
		$this->assertSame( get_404_template(), ( new Templates( Block_Context::router() ) )->template_include( 'index.php' ) );
		$this->assertTrue( is_404() );
	}

	public function test_requests_are_routed_without_404(): void {
		$question = $this->ask( $this->user() );

		$this->go_to( URLs::question( $question ) );

		$this->assertSame( 'question', Block_Context::router()->current()?->name );
		$this->assertFalse( is_404() );
		$this->assertSame( array(), $GLOBALS['wp_query']->posts );
	}

	/**
	 * Core takes its public query variables from the address and from the posted form
	 * (WP::parse_request()), so `name` (the name of a guest in the answer form) or `attachment`
	 * made the query of a Q&A page singular without a post, and get_body_class() read the post
	 * of a singular query: two PHP warnings per page under block themes (F-300).
	 */
	public function test_query_variables_of_single_posts_leave_a_q_and_a_page_without_a_post(): void {
		$question = $this->ask( $this->user() );
		$requests = array(
			'name in the address'       => array( add_query_arg( 'name', 'hello-world', Routes::url( 'questions' ) ), array() ),
			'attachment in the address' => array( add_query_arg( 'attachment', 'photo', URLs::question( $question ) ), array() ),
			'name of a guest, posted'   => array( URLs::question( $question ), array( 'name' => 'A guest' ) ),
		);

		foreach ( $requests as $label => [ $url, $post ] ) {
			// go_to() empties $_POST; the form is posted as WP::parse_request() starts.
			$send = static function ( $parse ) use ( $post ) {
				$_POST = $post;
				return $parse;
			};
			add_filter( 'do_parse_request', $send );
			$this->go_to( $url );
			remove_filter( 'do_parse_request', $send );
			$_POST = array();

			$this->assertNotNull( Block_Context::router()->current(), $label );
			$this->assertFalse( is_404(), $label );
			$this->assertFalse( is_singular(), $label );
			$this->assertFalse( is_single() || is_page() || is_attachment(), $label );
			// Fails with a PHP warning while the query is singular without a post.
			$this->assertNotContains( 'wp-singular', get_body_class(), $label );
		}
	}

	public function test_the_questions_page_has_its_own_address_and_template(): void {
		$this->assertSame( home_url( '/questions/questions/' ), Routes::url( 'questions' ) );
		$this->go_to( Routes::url( 'questions', null, null, array( 'sort' => 'votes' ) ) );

		$route = Block_Context::router()->current();
		$this->assertSame( 'questions', $route?->name );
		$this->assertFalse( is_404() );
		$this->assertSame( 'easyq-questions', $route?->template_slug() );
		$this->assertArrayHasKey( 'easyq-questions', ( new Templates( Block_Context::router() ) )->definitions() );
		$this->assertSame( 'home', Block_Context::router()->resolve( 'home', null, null )->name );
	}

	/**
	 * The lists of activity, answers and comments and the start list take the path of a
	 * category, as the pages of Question2Answer read it from the rest of their path, and the
	 * categories keep the list of the page (F-395).
	 */
	public function test_lists_take_the_path_of_a_category_and_the_categories_keep_the_list(): void {
		$cooking = (int) Services::categories()->create( null, 'Cooking' );
		$pasta   = (int) Services::categories()->create( $cooking, 'Pasta' );
		$garden  = (int) Services::categories()->create( null, 'Garden' );
		Services::reset();
		$author  = $this->user();
		$boiled  = $this->ask( $author, 'How long to boil it', 'x', array(), $pasta );
		$planted = $this->ask( $author, 'When to plant beans', 'x', array(), $garden );
		$this->answer( $this->user(), $boiled, 'Ten minutes are enough.' );
		$this->answer( $this->user(), $planted, 'In late spring.' );
		$this->comment( $this->user(), $boiled, $boiled, 'With salt.' );
		$this->comment( $this->user(), $planted, $planted, 'After the frost.' );
		$list = '<!-- wp:easyq/question-query {"query":{"inherit":true}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- /wp:easyq/question-query -->';

		$this->assertSame( home_url( '/questions/activity/cooking/pasta/' ), Routes::url( 'activity', 'cooking/pasta' ) );
		$this->assertSame( home_url( '/questions/qa/cooking/' ), Routes::url( 'home', 'cooking' ) );
		$this->assertSame( home_url( '/questions/' ), Routes::url( 'home' ) );
		// Other routes take no category behind their path.
		$this->assertSame( Routes::url( 'hot' ), Routes::url( 'hot', 'cooking' ) );

		$titles = array(
			'home'     => 'Recent questions and answers in Cooking',
			'activity' => 'Recent activity in Cooking',
			'answers'  => 'Recently answered questions in Cooking',
			'comments' => 'Recently commented questions in Cooking',
		);
		$this->assertSame( array_keys( Routes::IN_CATEGORY ), array_keys( $titles ) );
		foreach ( $titles as $name => $title ) {
			foreach ( array( '/%postname%/', '' ) as $structure ) {
				$this->set_permalink_structure( $structure );
				$this->go_to( Routes::url( $name, 'cooking' ) );
				$route = \EasyQ\Blocks\Block_Context::router()->current();
				$this->assertSame( $name, $route?->name, "$name $structure" );
				$this->assertSame( $cooking, $route?->category()?->id, "$name $structure" );
				$this->assertSame( 'easyq-' . $name, $route?->template_slug() );
				$this->assertFalse( is_404() );
			}
			$this->set_permalink_structure( '/%postname%/' );
			$this->assertSame( $title, \EasyQ\Blocks\Render\Widgets::title_of_page() );

			// The list holds what the category and those below it hold.
			$html = do_blocks( $list );
			$this->assertStringContainsString( 'How long to boil it', $html, $name );
			$this->assertStringNotContainsString( 'When to plant beans', $html, $name );

			// The categories keep the list; "All categories" leads back to it.
			$categories = do_blocks( '<!-- wp:easyq/categories {"showAll":true} /-->' );
			$this->assertStringContainsString( 'href="' . esc_url( Routes::url( $name, 'cooking/pasta' ) ) . '"', $categories, $name );
			$this->assertStringContainsString( '<li class="cat-item-all"><a href="' . esc_url( Routes::url( $name ) ) . '"', $categories, $name );
			$this->assertMatchesRegularExpression( '~<li class="cat-item cat-item-' . $cooking . ' current-cat"><a aria-current="page"~', $categories, $name );
			$dropdown = do_blocks( '<!-- wp:easyq/categories {"displayAsDropdown":true} /-->' );
			$this->assertStringContainsString( '<input type="hidden" name="easyq_route" value="' . $name . '" />', $dropdown );

			// The feed of the list in the category.
			$this->assertSame( array( 'home' === $name ? 'qa' : $name, 'cooking' ), \EasyQ\Feeds\Feeds::for_route( $route ) );

			// Without a category the list is whole and "All categories" is the current entry.
			$this->go_to( Routes::url( $name ) );
			$this->assertNull( \EasyQ\Blocks\Block_Context::router()->current()?->category() );
			$this->assertStringContainsString( 'When to plant beans', do_blocks( $list ), $name );
			$this->assertStringContainsString( '<li class="cat-item-all current-cat">', do_blocks( '<!-- wp:easyq/categories {"showAll":true} /-->' ), $name );

			// A category that does not exist is not found.
			$this->go_to( Routes::url( $name, 'no-such-category' ) );
			$this->assertSame( 'not_found', \EasyQ\Blocks\Block_Context::router()->current()?->name, $name );
		}

		// The questions keep their sort order; elsewhere the categories open their questions.
		$_GET['sort'] = 'votes';
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'questions' ) );
		$sorted = do_blocks( '<!-- wp:easyq/categories {"showAll":true} /-->' );
		$this->assertStringContainsString( 'href="' . esc_url( Routes::url( 'category', 'cooking', null, array( 'sort' => 'votes' ) ) ) . '"', $sorted );
		$this->assertStringContainsString( 'href="' . esc_url( Routes::url( 'questions', null, null, array( 'sort' => 'votes' ) ) ) . '"', $sorted );
		// The dropdown sends it along, as the links keep it (F-445).
		$sorted = do_blocks( '<!-- wp:easyq/categories {"displayAsDropdown":true} /-->' );
		$this->assertStringContainsString( '<input type="hidden" name="easyq_route" value="category" /><input type="hidden" name="sort" value="votes" /><select', $sorted );
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'tags' ) );
		$this->assertStringContainsString( 'href="' . esc_url( URLs::category( Services::categories()->find( $cooking ) ) ) . '"', do_blocks( '<!-- wp:easyq/categories /-->' ) );
		$this->assertStringNotContainsString( 'name="sort"', do_blocks( '<!-- wp:easyq/categories {"displayAsDropdown":true} /-->' ) );
		$_GET['sort'] = 'bogus';
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'questions' ) );
		$this->assertStringNotContainsString( 'bogus', do_blocks( '<!-- wp:easyq/categories /-->' ) );
		$this->assertStringNotContainsString( 'name="sort"', do_blocks( '<!-- wp:easyq/categories {"displayAsDropdown":true} /-->' ) );
		unset( $_GET['sort'] );
	}

	/**
	 * Other plugins add Q&A pages, as a `page` module adds one to Question2Answer (F-392).
	 */
	public function test_other_plugins_add_pages_with_an_address_a_title_and_a_template(): void {
		$this->assertSame( array(), Routes::custom() );
		$this->go_to( home_url( '/questions/rules/' ) );
		$this->assertNull( \EasyQ\Blocks\Block_Context::router()->current(), 'No Q&A page before a plugin adds it.' );

		$add = static fn ( array $routes ): array => $routes + array(
			'rules'     => array(
				'path'    => 'rules',
				'title'   => 'House rules',
				'content' => '<!-- wp:easyq/page-title /--><!-- wp:paragraph --><p>Be kind.</p><!-- /wp:paragraph -->',
			),
			'top_week'  => array(
				'path'        => 'best-of-week',
				'title'       => 'Best of the week',
				'description' => 'The best questions of the week.',
				'content'     => '<!-- wp:easyq/page-title /-->',
			),
			// Left out: names and paths of easyQ, a path with a slash, a missing part, a path twice.
			'questions' => array(
				'path'    => 'mine',
				'title'   => 'x',
				'content' => 'x',
			),
			'taken'     => array(
				'path'    => 'ask',
				'title'   => 'x',
				'content' => 'x',
			),
			'deep'      => array(
				'path'    => 'a/b',
				'title'   => 'x',
				'content' => 'x',
			),
			'bare'      => array( 'path' => 'bare' ),
			'twice'     => array(
				'path'    => 'rules',
				'title'   => 'x',
				'content' => 'x',
			),
			'Bad-Name'  => array(
				'path'    => 'bad',
				'title'   => 'x',
				'content' => 'x',
			),
		);
		// Left out too: a name whose template slug is that of a section of the profile (F-428).
		$sections = static function ( array $routes ): array {
			foreach ( Routes::USER_SECTIONS as $section ) {
				$routes[ 'user_' . $section ] = array(
					'path'    => 'other-' . $section,
					'title'   => 'x',
					'content' => '<!-- wp:paragraph --><p>Not the profile.</p><!-- /wp:paragraph -->',
				);
			}
			return $routes;
		};
		add_filter( 'easyq_routes', $add );
		add_filter( 'easyq_routes', $sections );
		$this->assertSame( array( 'rules', 'top_week' ), array_keys( Routes::custom() ) );
		// A request registers the rules on `init` and rebuilds them when they changed (`Router::maybe_flush_rules()`).
		$hash = get_option( \EasyQ\Frontend\Router::RULES_OPTION );
		Block_Context::router()->add_rewrite_rules();
		Block_Context::router()->maybe_flush_rules();
		$this->assertNotSame( $hash, get_option( \EasyQ\Frontend\Router::RULES_OPTION ), 'New pages rebuild the rules.' );

		$this->assertSame( home_url( '/questions/rules/' ), Routes::url( 'rules' ) );
		$this->assertSame( home_url( '/questions/best-of-week/' ), Routes::url( 'top_week' ) );
		foreach ( array( '/%postname%/', '' ) as $structure ) {
			$this->set_permalink_structure( $structure );
			Block_Context::router()->add_rewrite_rules();
			flush_rewrite_rules( false );
			foreach ( array(
				'rules'    => 'House rules',
				'top_week' => 'Best of the week',
			) as $name => $title ) {
				$this->go_to( Routes::url( $name ) );
				$this->assertSame( $name, \EasyQ\Blocks\Block_Context::router()->current()?->name, "$name $structure" );
				$this->assertFalse( is_404(), "$name $structure" );
				$this->assertSame( $title, \EasyQ\Blocks\Render\Widgets::title_of_page() );
			}
		}
		$this->set_permalink_structure( '/%postname%/' );

		// Each page has its template, which a site owner can edit.
		$definitions = ( new \EasyQ\Frontend\Templates( \EasyQ\Blocks\Block_Context::router() ) )->definitions();
		$this->assertSame( 'Q&A: House rules', $definitions['easyq-rules']['title'] );
		$this->assertStringContainsString( 'Be kind.', $definitions['easyq-rules']['content'] );
		$this->assertSame( 'The best questions of the week.', $definitions['easyq-top-week']['description'] );
		$this->assertArrayHasKey( 'easyq-questions', $definitions );
		foreach ( Routes::USER_SECTIONS as $section ) {
			$this->assertStringNotContainsString( 'Not the profile.', $definitions[ 'easyq-user-' . $section ]['content'], $section );
		}
		$this->assertStringNotContainsString( 'mine', (string) wp_json_encode( Routes::rewrite_rules() ) );

		// The pages of easyQ stay where they are.
		$this->go_to( Routes::url( 'ask' ) );
		$this->assertSame( 'ask', \EasyQ\Blocks\Block_Context::router()->current()?->name );

		// A filter that returns no list adds nothing.
		remove_filter( 'easyq_routes', $add );
		remove_filter( 'easyq_routes', $sections );
		add_filter( 'easyq_routes', '__return_false' );
		$this->assertSame( array(), Routes::custom() );
		remove_filter( 'easyq_routes', '__return_false' );
	}

	public function test_unknown_addresses_below_the_base_are_not_found(): void {
		$this->go_to( home_url( '/questions/999999/missing/' ) );

		$this->assertSame( 'not_found', Block_Context::router()->current()?->name );
	}


	public function test_profile_pages_use_their_section_template(): void {
		switch_theme( 'twentytwentyfive' );
		// Block themes get the support for block templates on `after_setup_theme`, which does not run again in tests.
		wp_enable_block_templates();
		$this->take_part( self::factory()->user->create( array( 'user_nicename' => 'grace' ) ) );
		$this->go_to( Routes::url( 'user', 'grace', 'activity' ) );
		$templates = new Templates( Block_Context::router() );

		$template = $templates->template_include( 'index.php' );

		$this->assertFalse( is_404() );
		$this->assertStringContainsString( 'template-canvas.php', $template );
		// Core prefixes the ID of the resolved template with the theme, so only the slug is compared.
		$this->assertStringEndsWith( '//easyq-user-activity', (string) ( $GLOBALS['_wp_current_template_id'] ?? '' ) );
	}

	/**
	 * Opens a Q&A page in the classic theme Twenty Twenty-One and returns the template file.
	 *
	 * @param string $url Address of the page.
	 * @return string
	 */
	private function open_in_classic_theme( string $url ): string {
		switch_theme( 'twentytwentyone' );
		$this->assertFalse( wp_is_block_theme() );
		$this->go_to( $url );

		return ( new Templates( Block_Context::router() ) )->template_include( 'index.php' );
	}

	public function test_classic_themes_show_q_and_a_pages_with_their_page_template(): void {
		wp_set_current_user( $this->administrator() );
		$question = $this->ask( $this->user() );
		$other    = self::factory()->post->create();
		$this->go_to( get_permalink( $other ) );
		the_post();
		$this->assertNotSame( '', (string) get_edit_post_link(), 'Other posts keep their edit link.' );
		$this->assertSame( '<p>Post</p>', trim( (string) apply_filters( 'the_content', 'Post' ) ) );

		$template = $this->open_in_classic_theme( Routes::url( 'question', $question->id ) );

		$this->assertSame( get_theme_root() . '/twentytwentyone/page.php', $template );
		$this->assertTrue( is_page() );
		$this->assertFalse( is_404() );
		$this->assertTrue( have_posts() );
		the_post();
		$this->assertSame( 'How do I configure the widget?', get_the_title() );
		$content = (string) apply_filters( 'the_content', '' );
		$this->assertStringContainsString( 'wp-block-easyq-post-content', $content );
		// The theme prints the title; the content has no heading of its own and no paragraphs added by `wpautop()`.
		$this->assertStringNotContainsString( '<h1', $content );
		$this->assertSame( Templates::classic_html(), $content );
		$this->assertSame( '', get_edit_post_link() );
		// A post the page shows elsewhere, e.g. in a widget of the theme, keeps its link.
		$this->assertNotSame( '', (string) get_edit_post_link( $other ), 'Another post on a Q&A page keeps its edit link.' );
		remove_filter( 'get_edit_post_link', array( Templates::class, 'classic_edit_link' ) );
		$this->assertStringContainsString( 'post=0', (string) get_edit_post_link(), 'Without the filter, core links to editing post 0.' );
		$this->assertStringEndsWith( '/includes/frontend/views/no-comments.php', (string) apply_filters( 'comments_template', 'comments.php' ) );
	}

	public function test_classic_themes_whose_templates_are_filtered_away_show_the_view_of_the_plugin(): void {
		$question = $this->ask( $this->user() );
		foreach ( array( 'page_template', 'singular_template', 'index_template' ) as $hook ) {
			add_filter( $hook, '__return_empty_string' );
		}

		$template = $this->open_in_classic_theme( Routes::url( 'question', $question->id ) );

		$this->assertSame( \EasyQ\PLUGIN_DIR . '/includes/frontend/views/classic.php', $template );
		$this->assertStringContainsString( 'wp-block-easyq-post-content', Templates::classic_html() );
		// Tests do not load the functions of a theme, which its header calls.
		require_once get_template_directory() . '/functions.php';
		ob_start();
		require $template;
		$page = (string) ob_get_clean();
		$this->assertStringContainsString( '<div class="entry-content">' . "\n\t" . Templates::classic_html(), $page );
		$this->assertStringContainsString( 'How do I configure the widget?', $page );
		$this->assertMatchesRegularExpression( '#</html>\s*$#', $page, 'The theme prints its header and footer around the page.' );
	}

	public function test_the_comments_template_of_classic_themes_loads_no_comments(): void {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		$question = $this->ask( $this->user() );
		$this->open_in_classic_theme( Routes::url( 'question', $question->id ) );
		the_post();
		$queries = 0;
		add_filter(
			'comments_clauses',
			static function ( array $clauses ) use ( &$queries ): array {
				++$queries;
				return $clauses;
			}
		);

		// Core queries the comments of post ID 0, which are those of the whole site, before it picks the template.
		$args = (array) apply_filters( 'comments_template_query_args', array( 'post_id' => 0 ) );
		$this->assertSame( array(), ( new \WP_Comment_Query( $args ) )->comments );
		$this->assertSame( 0, ( new \WP_Comment_Query( $args + array( 'count' => true ) ) )->get_comments() );
		$this->assertSame( 0, $queries );
		// Other comment queries on the page, e.g. of a widget, still run.
		$this->assertCount( 1, ( new \WP_Comment_Query( array( 'post_id' => $post_id ) ) )->comments );
	}

	public function test_block_templates_use_the_template_parts_of_the_theme_areas(): void {
		$this->assertSame( 'header', Templates::template_part( 'header' ) );

		add_filter(
			'wp_theme_json_data_theme',
			static fn (): \WP_Theme_JSON_Data => new \WP_Theme_JSON_Data(
				array(
					'version'       => 3,
					'templateParts' => array(
						array(
							'name' => 'site-footer',
							'area' => 'footer',
						),
						array(
							'name' => 'site-header',
							'area' => 'header',
						),
					),
				),
				'theme'
			)
		);
		wp_clean_theme_json_cache();

		$this->assertSame( 'site-header', Templates::template_part( 'header' ) );
		$this->assertSame( 'site-footer', Templates::template_part( 'footer' ) );
		wp_clean_theme_json_cache();
	}

	public function test_the_chosen_template_parts_are_those_of_the_index_template_of_each_theme(): void {
		$original = get_stylesheet();
		$checked  = array();
		$parts    = static function ( array $blocks ) use ( &$parts ): array {
			$slugs = array();
			foreach ( $blocks as $block ) {
				if ( 'core/template-part' === $block['blockName'] && is_string( $block['attrs']['slug'] ?? null ) ) {
					$slugs[] = $block['attrs']['slug'];
				}
				$slugs = array_merge( $slugs, $parts( $block['innerBlocks'] ) );
			}

			return $slugs;
		};

		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$index = $theme->get_stylesheet_directory() . '/templates/index.html';
			$used  = $theme->is_block_theme() && is_readable( $index ) ? $parts( parse_blocks( (string) file_get_contents( $index ) ) ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local theme file.
			if ( array() === $used ) {
				continue;
			}

			switch_theme( $stylesheet );
			wp_clean_theme_json_cache();
			// Some themes list variants of a part too, e.g. `vertical-header`; the main part must win.
			$checked[ $stylesheet ] = array( Templates::template_part( 'header' ), Templates::template_part( 'footer' ) );
			$this->assertSame( array( $used[0], $used[ count( $used ) - 1 ] ), $checked[ $stylesheet ], $stylesheet );
		}

		switch_theme( $original );
		wp_clean_theme_json_cache();
		$this->assertGreaterThanOrEqual( 4, count( $checked ), (string) wp_json_encode( $checked ) );
	}

	public function test_classic_page_titles_are_escaped_and_censored(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );
		$question = $this->ask( $this->user(), 'Darn widgets & <b>bold</b> plans?' );

		$this->open_in_classic_theme( Routes::url( 'question', $question->id ) );

		$this->assertSame( esc_html( '**** widgets & <b>bold</b> plans?' ), $GLOBALS['post']->post_title );
		$this->assertStringContainsString( '**** widgets', wp_get_document_title() );
	}

	public function test_classic_pages_keep_headings_below_the_title(): void {
		$this->ask( $this->user(), 'Which hooks exist?' );

		$this->open_in_classic_theme( Routes::url( 'home' ) );

		$this->assertSame( 'Recent questions and answers', get_the_title( $GLOBALS['post'] ) );
		$this->assertStringNotContainsString( '<h1', Templates::classic_html() );
		$this->assertMatchesRegularExpression( '/<h2 [^>]*><a href="[^"]+">Which hooks exist\?<\/a><\/h2>/', Templates::classic_html() );
	}

	public function test_other_requests_are_left_alone(): void {
		$post_id = self::factory()->post->create();

		$this->go_to( get_permalink( $post_id ) );

		$this->assertNull( Block_Context::router()->current() );
		$this->assertTrue( is_single() );
	}

	public function test_a_visitor_sees_their_own_waiting_question_on_its_page(): void {
		global $wpdb;
		$router = \EasyQ\Blocks\Block_Context::router();
		$cookie = 4242;
		$wpdb->insert(
			\EasyQ\Database\Schema::table( 'cookies' ),
			array(
				'id'      => $cookie,
				'created' => current_time( 'mysql', true ),
			)
		);
		$question = $this->ask( new \EasyQ\Actor( null, $cookie ), 'A question of a visitor that waits', 'x', array(), null, true );
		$name     = \EasyQ\Util\Cookies::name( \EasyQ\Users\Visitor_Cookie::NAME );

		// As the REST API shows it (F-219): with the visitor cookie of the post, not without, not with another.
		$_COOKIE[ $name ] = (string) $cookie;
		$this->assertSame( $question->id, $router->resolve( 'question', (string) $question->id, null )->question()?->id );
		unset( $_COOKIE[ $name ] );
		$this->assertSame( 'not_found', $router->resolve( 'question', (string) $question->id, null )->name );
		$_COOKIE[ $name ] = '4343';
		$this->assertSame( 'not_found', $router->resolve( 'question', (string) $question->id, null )->name );
		unset( $_COOKIE[ $name ] );
	}

	public function test_the_page_of_a_waiting_question_is_never_cached(): void {
		$router  = \EasyQ\Blocks\Block_Context::router();
		$visible = $this->ask( $this->user() );
		$queued  = $this->ask( $this->user(), 'A question that waits for approval', 'x', array(), null, true );
		$defined = defined( 'DONOTCACHEPAGE' );

		// A page cache does not know the visitor cookie that shows a waiting post to its author.
		$router->set_current( new \EasyQ\Frontend\Route( 'question', $visible ) );
		$this->assertTrue( $router->handle_404( false ) );
		if ( ! $defined ) {
			$this->assertFalse( defined( 'DONOTCACHEPAGE' ), 'A public question may be cached.' );
		}

		$router->set_current( new \EasyQ\Frontend\Route( 'question', $queued ) );
		$this->assertTrue( $router->handle_404( false ) );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
		$router->set_current( null );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_question_page_seen_with_the_visitor_cookie_is_never_cached(): void {
		global $wpdb;
		$router = \EasyQ\Blocks\Block_Context::router();
		$router->set_current( new \EasyQ\Frontend\Route( 'question', $this->ask( $this->user() ) ) );
		$this->assertTrue( $router->handle_404( false ) );
		$this->assertFalse( defined( 'DONOTCACHEPAGE' ), 'A public question without the cookie may be cached.' );

		// With the cookie the page may show the visitor's own waiting answers and comments.
		$wpdb->insert(
			\EasyQ\Database\Schema::table( 'cookies' ),
			array(
				'id'      => 4242,
				'created' => current_time( 'mysql', true ),
			)
		);
		$_COOKIE[ \EasyQ\Util\Cookies::name( \EasyQ\Users\Visitor_Cookie::NAME ) ] = '4242';
		$this->assertTrue( $router->handle_404( false ) );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
		unset( $_COOKIE[ \EasyQ\Util\Cookies::name( \EasyQ\Users\Visitor_Cookie::NAME ) ] );
		$router->set_current( null );
	}

	/**
	 * A page that shows a visitor a form bound to the key of their browser is never cached
	 * (F-549): the next visitor would get a form their key does not fit.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_page_with_a_form_bound_to_the_key_of_a_visitor_is_never_cached(): void {
		$question = $this->ask( $this->user() );

		wp_set_current_user( (int) $this->user()->user_id );
		\EasyQ\Frontend\Form_Handler::hidden_fields( 'answer', $question->id );
		$this->assertFalse( defined( 'DONOTCACHEPAGE' ), 'The nonce of a user is bound to their session, which page caches know.' );

		wp_set_current_user( 0 );
		\EasyQ\Frontend\Form_Handler::hidden_fields( 'unsubscribe' );
		$this->assertFalse( defined( 'DONOTCACHEPAGE' ), 'A form that needs no key.' );

		\EasyQ\Frontend\Form_Handler::hidden_fields( 'answer', $question->id );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
	}
}
