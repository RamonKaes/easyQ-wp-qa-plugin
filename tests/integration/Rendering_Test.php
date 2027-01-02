<?php
/**
 * Tests the markup the blocks render against what core renders.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Layouts;
use EasyQ\Blocks\Lists;
use EasyQ\Blocks\Render;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Page_Meta;
use EasyQ\Frontend\Route;
use EasyQ\Posts\Post;
use EasyQ\Search\Indexed_Post;
use EasyQ\Search\Search_Provider;
use EasyQ\Search\Search_Result;
use EasyQ\Services;
use EasyQ\Settings\Options;
use WP_Block;
use WP_Block_Type_Registry;

/**
 * @coversNothing
 */
final class Rendering_Test extends Test_Case {

	/**
	 * Renders every block of the plugin from the registry twice on one page, with a question.
	 *
	 * @param Post $question Question.
	 * @return array<string, string> HTML by block name.
	 */
	private function every_block_twice( Post $question ): array {
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$html = array();
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( ! str_starts_with( $name, 'easyq/' ) ) {
				continue;
			}
			$html[ $name ] = '';
			for ( $copy = 1; $copy <= 2; $copy++ ) {
				Lists::reset();
				$inner          = parse_blocks( '<!-- wp:easyq/post-title /--><!-- wp:easyq/post-votes /-->' );
				$html[ $name ] .= ( new WP_Block(
					array(
						'blockName'    => $name,
						'attrs'        => array( 'questionId' => $question->id ),
						'innerBlocks'  => $inner,
						'innerHTML'    => '',
						'innerContent' => array( null, null ),
					),
					array( 'easyq/postId' => $question->id )
				) )->render();
			}
		}

		return $html;
	}

	public function test_blocks_with_directives_declare_interactivity_and_give_unique_ids(): void {
		$author = $this->user();
		wp_set_current_user( (int) $author->user_id );
		$question = $this->ask( $author );
		$this->answer( $this->user(), $question );
		$html     = $this->every_block_twice( $question );
		$page     = implode( '', $html );
		$registry = WP_Block_Type_Registry::get_instance();

		// Each block alone, without inner blocks, so the region is its own; as an administrator
		// with comments on and the question in edit mode, so that every form and action shows.
		\EasyQ\Settings\Options::update( 'posting', array( 'comment_on_qs' => true ) );
		wp_set_current_user( $this->administrator() );
		$_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] = (string) $question->id;
		foreach ( array_keys( $html ) as $name ) {
			Lists::reset();
			$markup      = ( new WP_Block(
				array(
					'blockName'    => $name,
					'attrs'        => array( 'questionId' => $question->id ),
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				),
				array( 'easyq/postId' => $question->id )
			) )->render();
			$type        = $registry->get_registered( $name );
			$interactive = $type->supports['interactivity'] ?? null;
			// Any directive, not only the region: the handbook asks every block with directives to say so.
			if ( 1 === preg_match( '/\sdata-wp-[a-z]/', $markup ) ) {
				$this->assertTrue( true === $interactive || true === ( $interactive['interactive'] ?? null ), "$name prints directives and declares supports.interactivity" );
			}
			// A block with directives loads the module of its store itself, as core's blocks do
			// (viewScriptModule of core/search, core/navigation): in a template of its own, without
			// the question around it, its buttons would do nothing.
			if ( true === $interactive || true === ( $interactive['interactive'] ?? null ) ) {
				if ( in_array( $name, array( 'easyq/search', 'easyq/ask-box' ), true ) ) {
					// Their only directives are those of core's Search block for the button that opens the
					// field, in the store of core, whose view the render enqueues as core's render does
					// (wp-includes/blocks/search.php); `search.spec.js` opens the field in the browser.
					$this->assertStringNotContainsString( 'data-wp-', $markup, "$name prints no directive without the button that opens the field" );
					$opening = do_blocks( '<!-- wp:' . $name . ' {"buttonPosition":"button-only"} /-->' );
					$this->assertSame( 1, preg_match_all( '/data-wp-interactive="([^"]+)"/', $opening, $stores ) );
					$this->assertSame( array( 'core/search' ), $stores[1] );
				} elseif ( in_array( $name, array( 'easyq/question-query', 'easyq/user-query' ), true ) ) {
					// Their directives come with `enhancedPagination`, and the render enqueues the module
					// then, as core's Query Loop enqueues its view (render_block_core_query()).
					$this->assertStringNotContainsString( 'data-wp-', $markup, "$name prints no directive without enhancedPagination" );
					$enhanced = do_blocks( '<!-- wp:' . $name . ' {"queryId":5,"enhancedPagination":true} /-->' );
					$this->assertStringContainsString( 'data-wp-interactive="easyq"', $enhanced );
					$modules = wp_script_modules();
					$queue   = property_exists( $modules, 'queue' ) ? ( new \ReflectionProperty( $modules, 'queue' ) )->getValue( $modules ) : array_keys( array_filter( (array) ( new \ReflectionProperty( $modules, 'registered' ) )->getValue( $modules ), static fn ( $module ): bool => is_array( $module ) && ! empty( $module['enqueue'] ) ) );
					$this->assertContains( 'easyq-view', (array) $queue, "$name has directives and loads the module of the store" );
				} else {
					$this->assertContains( 'easyq-view', $type->view_script_module_ids, "$name has directives and loads the module of the store" );
				}
			}
			// Every block says whether it can be navigated to in place, as core's blocks do: one that
			// does not turns off the enhanced pagination of a Query it stands in
			// (wp-includes/blocks/query.php, as core reads the flag there).
			$this->assertTrue( true === $interactive || true === ( $interactive['clientNavigation'] ?? null ), "$name supports client navigation" );
		}
		unset( $_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] );

		preg_match_all( '/\sid="([^"]+)"/', $page, $ids );
		$counts = array_count_values( $ids[1] );
		$this->assertNotEmpty( $counts );
		$this->assertSame( array(), array_keys( array_filter( $counts, static fn ( int $count ): bool => $count > 1 ) ), 'Every ID once on the page.' );
		preg_match_all( '/\sfor="([^"]+)"/', $page, $labels );
		$this->assertSame( array(), array_values( array_diff( $labels[1], $ids[1] ) ), 'Every label points to a field.' );
	}

	/**
	 * Since WordPress 7.0 core prints the anchor as `id` of the wrapper
	 * (wp-includes/block-supports/anchor.php). A block that needs an `id` of its own hands it to
	 * `get_block_wrapper_attributes()`, where it takes the place of the anchor; printed next to
	 * the wrapper the element had two, and the browser kept the anchor (F-382).
	 */
	public function test_no_element_has_two_ids_when_a_block_has_an_anchor(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		$this->answer( $this->user(), $question );
		Options::update( 'posting', array( 'comment_on_qs' => true ) );
		wp_set_current_user( $this->administrator() );

		$seen = array();
		// The answer form behind its button (the question has an answer) and open at once (F-382).
		foreach ( array( 'if_no_as', 'always' ) as $immediate ) {
			Options::update( 'viewing', array( 'show_a_form_immediate' => $immediate ) );
			foreach ( array( new Route( 'question', $question ), new Route( 'user', get_userdata( (int) $author->user_id ) ) ) as $route ) {
				Block_Context::router()->set_current( $route );
				foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
					if ( ! str_starts_with( $name, 'easyq/' ) || ! block_has_support( $type, 'anchor' ) ) {
						continue;
					}
					Lists::reset();
					$markup = ( new WP_Block(
						array(
							'blockName'    => $name,
							'attrs'        => array(
								'questionId' => $question->id,
								'anchor'     => 'mine',
							),
							'innerBlocks'  => array(),
							'innerHTML'    => '',
							'innerContent' => array(),
						),
						array( 'easyq/postId' => $question->id )
					) )->render();
					$this->assertSame( 0, preg_match( '/<[a-z][^>]*\sid="[^"]*"[^>]*\sid="/', $markup ), "$name prints one id on an element ($immediate)" );
					if ( '' !== $markup ) {
						$seen[ $name ] = true;
					}
				}
			}
		}

		foreach ( array( 'easyq/answer-form', 'easyq/comment-form', 'easyq/user-wall', 'easyq/question', 'easyq/comment-list' ) as $name ) {
			$this->assertArrayHasKey( $name, $seen, "$name was rendered" );
		}
	}

	public function test_the_server_renders_the_pressed_vote(): void {
		$voter    = $this->user();
		$question = $this->ask( $this->user() );
		Services::votes()->vote( $voter, $question, 1 );
		wp_set_current_user( (int) $voter->user_id );
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		$html = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-votes /--><!-- /wp:easyq/question -->' );

		$this->assertSame( 1, substr_count( $html, 'aria-pressed="true"' ), $html );
		$this->assertSame( 1, substr_count( $html, 'aria-pressed="false"' ) );

		// Also where a site turns off the processing of directives on the server, as core allows
		// (`interactivity_process_directives`, class-wp-block.php): then only the attribute the
		// button is rendered with tells assistive technology which vote is pressed (F-283).
		add_filter( 'interactivity_process_directives', '__return_false' );
		$html = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-votes /--><!-- /wp:easyq/question -->' );
		remove_filter( 'interactivity_process_directives', '__return_false' );
		$this->assertStringContainsString( 'data-wp-bind--aria-pressed', $html, 'The directives are left unprocessed.' );
		$this->assertSame( 1, substr_count( $html, 'aria-pressed="true"' ), $html );
		$this->assertSame( 1, substr_count( $html, 'aria-pressed="false"' ) );
	}

	public function test_links_in_html_are_marked_as_core_marks_them(): void {
		$renderer = Services::content_renderer();
		$html     = $renderer->html( '<p><a href="https://example.org/" rel="author">Link</a></p>', 'html', Post::ANSWER, true );
		$this->assertStringContainsString( 'rel="author nofollow ugc"', $html );
		$this->assertStringNotContainsString( 'target=', $html );

		Options::update( 'viewing', array( 'links_in_new_window' => true ) );
		$html = $renderer->html( '<p><a href="https://example.org/">Link</a></p>', 'html', Post::COMMENT );
		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringContainsString( 'rel="nofollow ugc noopener"', $html );
	}

	public function test_censoring_keeps_entities_and_finds_words_split_by_tags(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn amp' ) );
		$renderer = Services::content_renderer();

		$this->assertSame( '<p>Tom &amp; Jerry **** it</p>', $renderer->html( '<p>Tom &amp; Jerry darn it</p>', 'html', Post::QUESTION, true ) );
		$this->assertSame( '<p>**<b></b>** and <em>****</em></p>', $renderer->html( '<p>da<b></b>rn and <em>darn</em></p>', 'html', Post::QUESTION, true ) );
		$this->assertSame( '<p>dar</p><p>n ****</p>', $renderer->html( '<p>dar</p><p>n darn</p>', 'html', Post::QUESTION, true ), 'Words do not continue across paragraphs.' );
		$this->assertSame( '<p>Größe ****</p>', $renderer->html( '<p>Größe darn</p>', 'html', Post::QUESTION, true ) );
	}

	public function test_structured_data_is_plain_text_that_closes_no_element(): void {
		global $wpdb;
		$question = $this->ask( $this->user(), 'It\'s a question & more', "It's text & more." );
		// A title that comes in without the REST API, e.g. an import.
		$wpdb->update( Schema::table( 'posts' ), array( 'title' => '</script><script>alert(1)</script>' ), array( 'id' => $question->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		Block_Context::router()->set_current( new Route( 'question', $this->post( $question->id ) ) );

		ob_start();
		( new Page_Meta( Block_Context::router() ) )->head();
		$head = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<script>alert', $head );
		$this->assertSame( 1, preg_match( '~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $head, $json ), $head );
		$data = json_decode( trim( $json[1] ), true );
		$this->assertSame( "It's text & more.", $data['mainEntity']['text'] );
		$this->assertSame( '</script><script>alert(1)</script>', $data['mainEntity']['name'] );
	}

	public function test_comment_lists_never_announce_a_negative_number(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		foreach ( range( 1, 3 ) as $i ) {
			$this->comment( $this->user(), $question, $answer, "Comment number $i here." );
		}
		Options::update(
			'viewing',
			array(
				'show_fewer_cs_from'  => 1,
				'show_fewer_cs_count' => 5,
			)
		);
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		$html = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/comment-list --><!-- wp:easyq/comment-template --><!-- wp:easyq/post-content /--><!-- /wp:easyq/comment-template --><!-- /wp:easyq/comment-list --><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->' );

		$this->assertStringNotContainsString( 'previous comment', $html );
		$this->assertSame( 3, substr_count( $html, 'here.' ) );
	}

	public function test_layouts_serialize_attributes_as_core(): void {
		$attributes = array(
			'message' => 'a -- "b" \\ c <!-- d --> & e',
			'number'  => 3,
		);

		$this->assertSame( serialize_block_attributes( $attributes ), Layouts::json( $attributes ) );
	}

	public function test_searches_of_another_provider_show_only_what_the_user_may_see(): void {
		$author = $this->user();
		$hidden = $this->ask( $author, 'A hidden question about widgets' );
		Services::post_service()->set_question_status( Actor::system(), $hidden, Post::STATUS_HIDDEN );
		$visible = $this->ask( $author, 'A visible question about widgets' );
		$current = $this->ask( $author, 'The question of the page' );
		$ids     = array( $hidden->id, $visible->id );
		add_filter(
			'easyq_search_providers',
			static fn ( array $providers ): array => array_merge(
				$providers,
				array(
					new class( $ids ) implements Search_Provider {
						/**
						 * @param int[] $ids Questions it finds.
						 */
						public function __construct( private array $ids ) {
						}
						public function id(): string {
							return 'everything';
						}
						public function label(): string {
							return 'Everything';
						}
						public function index_post( Indexed_Post $post ): void {
						}
						public function unindex_post( int $post_id ): void {
						}
						public function move_post( int $post_id, ?int $category_id ): void {
						}
						public function search( string $query, int $start, int $count, ?int $user_id ): array {
							return array_map( static fn ( int $id ): Search_Result => new Search_Result( $id, 100.0, 'Q', $id ), $this->ids );
						}
					},
				)
			)
		);
		Services::reset();
		Options::update( 'lists', array( 'search_provider' => 'everything' ) );

		$found = array_map( static fn ( Search_Result $result ): int => $result->question_id, Services::search()->search( 'widgets', 0, 10 ) );
		$this->assertSame( array( $visible->id ), $found );

		Block_Context::router()->set_current( new Route( 'question', $current ) );
		$related = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/related-questions /--><!-- /wp:easyq/question -->' );
		$this->assertStringContainsString( 'A visible question', $related );
		$this->assertStringNotContainsString( 'A hidden question', $related );

		wp_set_current_user( $this->administrator() );
		$this->assertContains( $hidden->id, array_map( static fn ( Search_Result $result ): int => $result->question_id, Services::search()->search( 'widgets', 0, 10, get_current_user_id() ) ), 'Moderators find hidden questions.' );
	}

	public function test_unique_ids_restart_on_a_new_page(): void {
		$this->assertSame( 'easyq-x', Render::unique_id( 'easyq-x' ) );
		$this->assertSame( 'easyq-x-2', Render::unique_id( 'easyq-x' ) );
		Render::reset_ids();
		$this->assertSame( 'easyq-x', Render::unique_id( 'easyq-x' ) );
	}

	/**
	 * Returns the names of the fields of the forms in HTML, by method.
	 *
	 * @param string $html HTML.
	 * @return array{get: array<string, true>, post: array<string, true>, forms: array<string, true>}
	 */
	private static function form_fields( string $html ): array {
		$found = array(
			'get'   => array(),
			'post'  => array(),
			'forms' => array(),
		);
		preg_match_all( '~<form\b([^>]*)>(.*?)</form>~s', $html, $forms, PREG_SET_ORDER );
		foreach ( $forms as $form ) {
			$method = 1 === preg_match( '/\smethod="post"/i', $form[1] ) ? 'post' : 'get';
			preg_match_all( '/<(?:input|select|textarea|button)\b[^>]*\sname="([^"]+)"/', $form[2], $names );
			foreach ( $names[1] as $name ) {
				$found[ $method ][ html_entity_decode( $name ) ] = true;
			}
			if ( 1 === preg_match( '/name="easyq_form" value="([a-z_]+)"/', $form[2], $name ) ) {
				$found['forms'][ $name[1] ] = true;
			}
		}

		return $found;
	}

	public function test_no_field_of_a_form_is_named_like_a_public_query_variable(): void {
		global $wp;
		// The public query variables core takes from a request, posted or not (`WP::parse_request()`):
		// its list, the filter, and the query variables of viewable post types and taxonomies.
		$public = apply_filters( 'query_vars', $wp->public_query_vars );
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( is_post_type_viewable( $type ) && is_string( $type->query_var ) && '' !== $type->query_var ) {
				$public[] = $type->query_var;
			}
		}
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			if ( is_string( $taxonomy->query_var ) && '' !== $taxonomy->query_var ) {
				$public[] = $taxonomy->query_var;
			}
		}
		$this->assertContains( 'name', $public );
		$this->assertContains( 'author', $public, 'Core\'s comment form names its field `author` because it posts to wp-comments-post.php.' );
		$this->assertContains( \EasyQ\Frontend\Routes::ROUTE_VAR, $public );

		// The pages of easyQ with every form: as a guest who may name themselves and as an
		// administrator, with comments on and the question in edit mode and closing.
		Options::update(
			'posting',
			array(
				'comment_on_qs'          => true,
				'allow_anonymous_naming' => true,
			)
		);
		Options::update(
			'permissions',
			array(
				'permit_post_q' => \EasyQ\Users\Permits::ALL,
				'permit_post_a' => \EasyQ\Users\Permits::ALL,
				'permit_post_c' => \EasyQ\Users\Permits::ALL,
			)
		);
		$author   = $this->user();
		$other    = $this->user();
		$question = $this->ask( $author );
		$answer   = $this->answer( $other, $question );
		$this->comment( $author, $question, $answer );
		$routes = array(
			new Route( 'question', $question ),
			new Route( 'ask' ),
			new Route( 'account' ),
			new Route( 'messages' ),
			new Route( 'user', get_userdata( (int) $other->user_id ) ),
			new Route( 'unsubscribe' ),
		);
		$found  = array(
			'get'   => array(),
			'post'  => array(),
			'forms' => array(),
		);
		foreach ( array( 0, $this->administrator(), (int) $author->user_id ) as $viewer ) {
			wp_set_current_user( $viewer );
			$_GET = array(
				\EasyQ\Blocks\Render\Forms::EDIT_VAR => (string) $question->id,
			);
			foreach ( $routes as $route ) {
				Block_Context::router()->set_current( $route );
				foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
					if ( ! str_starts_with( $name, 'easyq/' ) ) {
						continue;
					}
					Lists::reset();
					$html  = ( new WP_Block(
						array(
							'blockName'    => $name,
							'attrs'        => array( 'questionId' => $question->id ),
							'innerBlocks'  => parse_blocks( '<!-- wp:easyq/post-title /--><!-- wp:easyq/post-votes /-->' ),
							'innerHTML'    => '',
							'innerContent' => array( null, null ),
						),
						array( 'easyq/postId' => $question->id )
					) )->render();
					$found = array_merge_recursive( $found, self::form_fields( $html ) );
				}
			}
		}
		$_GET = array();
		Block_Context::router()->set_current( null );

		$this->assertSame( array(), array_values( array_intersect( array_keys( $found['post'] ), $public ) ), 'A posted field named like a public query variable becomes one; one that differs from the address ends in "A variable mismatch has been detected."' );
		$own = array( \EasyQ\Frontend\Routes::ROUTE_VAR, \EasyQ\Frontend\Routes::ARG_VAR, \EasyQ\Frontend\Routes::SECTION_VAR );
		$this->assertSame( array(), array_values( array_diff( array_intersect( array_keys( $found['get'] ), $public ), $own ) ), 'A search form of easyQ sends no query variable of core.' );
		$this->assertArrayHasKey( 'easyq_author', $found['post'], 'The form of a guest who may name themselves was reached.' );

		// The forms rendered here are the forms the handler takes, with their fields; the fields
		// of a form not reached here are checked from the list of the handler.
		$fields = (array) ( new \ReflectionClassConstant( \EasyQ\Frontend\Form_Handler::class, 'FIELDS' ) )->getValue();
		$this->assertSame( array(), array_values( array_diff( array_keys( $found['forms'] ), array_keys( $fields ) ) ) );
		$this->assertGreaterThanOrEqual( 10, count( $found['forms'] ), implode( ', ', array_keys( $found['forms'] ) ) );
		foreach ( $fields as $form => $names ) {
			$this->assertSame( array(), array_values( array_intersect( (array) $names, $public ) ), "Fields of the form $form" );
		}
	}
}
