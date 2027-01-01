<?php
/**
 * Tests for the block settings that override site settings.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Lists;
use EasyQ\Blocks\Render\Forms;
use EasyQ\Blocks\Render\Query_Resolver;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\URLs;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use WP_Block;

/**
 * @covers \EasyQ\Blocks\Render\Forms
 * @covers \EasyQ\Blocks\Render\Lists_Render
 * @covers \EasyQ\Blocks\Render\Widgets
 * @covers \EasyQ\Blocks\Render\Post_Fields
 * @covers \EasyQ\Blocks\Render\Query_Resolver
 * @covers \EasyQ\Blocks\Render
 */
final class Block_Settings_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		Lists::reset();
	}

	public function tear_down(): void {
		unset( $_GET['q'], $_GET[ Forms::ANSWER_VAR ], $_GET[ Forms::COMMENT_VAR ] );
		Block_Context::router()->set_current( null );
		Services::reset();
		Lists::reset();
		parent::tear_down();
	}

	/**
	 * Renders the answers of a question with answer list settings.
	 *
	 * @param Post                 $question   Question.
	 * @param array<string, mixed> $attributes Answer list attributes.
	 * @return string
	 */
	private function answers( Post $question, array $attributes ): string {
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		return do_blocks(
			'<!-- wp:easyq/question --><!-- wp:easyq/answer-list ' . wp_json_encode( $attributes ) . ' --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-content /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->'
		);
	}

	public function test_a_date_is_told_as_a_span_for_the_days_of_the_setting_and_in_full_after_them(): void {
		Options::update( 'viewing', array( 'show_full_date_days' => 7 ) );
		$ago = static fn ( int $seconds ): string => gmdate( 'Y-m-d H:i:s', time() - $seconds );

		$this->assertStringContainsString( ' ago', \EasyQ\Blocks\Render::date( $ago( 6 * DAY_IN_SECONDS ) ) );
		$this->assertStringNotContainsString( ' ago', \EasyQ\Blocks\Render::date( $ago( 8 * DAY_IN_SECONDS ) ) );
		// The setting ships with a number of days: with none, every date would be full at once.
		$this->assertGreaterThan( 0, Options::defaults()['viewing']['show_full_date_days'] );
	}

	public function test_the_answer_list_can_override_order_and_page_size(): void {
		Options::update( 'viewing', array( 'sort_answers_by' => 'created' ) );
		$question = $this->ask( $this->user() );
		$this->answer( $this->user(), $question, 'The older answer here.' );
		$newer = $this->answer( $this->user(), $question, 'The newer, better answer.' );
		Services::votes()->vote( $this->user(), $newer, 1 );

		$site = $this->answers( $question, array() );
		$this->assertLessThan( strpos( $site, 'better answer' ), strpos( $site, 'older answer' ), 'The site setting sorts by date.' );

		$by_votes = $this->answers( $question, array( 'order' => 'votes' ) );
		$this->assertLessThan( strpos( $by_votes, 'older answer' ), strpos( $by_votes, 'better answer' ) );

		$one = $this->answers( $question, array( 'perPage' => 1 ) );
		$this->assertStringContainsString( 'older answer', $one );
		$this->assertStringNotContainsString( 'better answer', $one );
	}

	public function test_the_answer_list_can_turn_off_showing_the_best_answer_first(): void {
		Options::update(
			'viewing',
			array(
				'sort_answers_by'     => 'created',
				'show_selected_first' => true,
			)
		);
		$asker    = $this->user();
		$question = $this->ask( $asker );
		$this->answer( $this->user(), $question, 'The first answer here.' );
		$best = $this->answer( $this->user(), $question, 'The selected best answer.' );
		Services::post_service()->select_answer( $asker, $this->post( $question->id ), $best->id );

		$site = $this->answers( $this->post( $question->id ), array() );
		$this->assertLessThan( strpos( $site, 'first answer' ), strpos( $site, 'best answer' ) );

		$off = $this->answers( $this->post( $question->id ), array( 'selectedFirst' => 'no' ) );
		$this->assertLessThan( strpos( $off, 'best answer' ), strpos( $off, 'first answer' ) );
	}

	/**
	 * The address of an answer or comment opens the page of the answers it is on and shows the
	 * whole comment list it is in (F-544), as `show` of Question2Answer
	 * (`qa-include/pages/question.php`): before, the anchor of a post on a later page or among
	 * the comments left out led nowhere.
	 */
	public function test_the_address_of_an_answer_or_comment_opens_the_page_and_the_comments_it_is_in(): void {
		Options::update(
			'viewing',
			array(
				'page_size_q_as'      => 2,
				'show_fewer_cs_from'  => 2,
				'show_fewer_cs_count' => 1,
				'sort_answers_by'     => 'created',
			)
		);
		$question = $this->ask( $this->user() );
		$answers  = array();
		foreach ( array( 'one', 'two', 'three', 'four', 'five' ) as $number ) {
			$answers[ $number ] = $this->answer( $this->user(), $question, "Answer number $number here." );
		}
		$comments = array();
		foreach ( array( 'first', 'second', 'third' ) as $number ) {
			$comments[ $number ] = $this->comment( $this->user(), $question, $answers['five'], "The $number comment on answer five." );
		}
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$page = static function ( array $query ): string {
			$_GET = $query;
			\EasyQ\Blocks\Lists::reset();

			return do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-content /--><!-- wp:easyq/comment-list --><!-- wp:easyq/comment-template --><!-- wp:easyq/post-content /--><!-- /wp:easyq/comment-template --><!-- /wp:easyq/comment-list --><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->' );
		};
		$has  = static fn ( string $html, string $text ): bool => str_contains( $html, $text );

		// The address names the post and keeps the anchor.
		$url = URLs::post( $answers['five'] );
		$this->assertSame( add_query_arg( 'easyq_show', $answers['five']->id, URLs::question( $question ) ) . '#easyq-post-' . $answers['five']->id, $url );
		$this->assertSame( URLs::question( $question ), URLs::post( $question ) );
		$this->assertStringContainsString( 'easyq_show=' . $comments['first']->id . '#easyq-post-' . $comments['first']->id, URLs::post( $comments['first'] ) );

		// Without it: the first page, the comments shortened.
		$html = $page( array() );
		$this->assertTrue( $has( $html, 'Answer number one here.' ) );
		$this->assertFalse( $has( $html, 'Answer number five here.' ) );

		// An answer of the third page, its comments still shortened.
		$html = $page( array( 'easyq_show' => (string) $answers['five']->id ) );
		$this->assertTrue( $has( $html, 'id="easyq-post-' . $answers['five']->id . '"' ) );
		$this->assertFalse( $has( $html, 'Answer number one here.' ) );
		$this->assertTrue( $has( $html, 'The third comment on answer five.' ) );
		$this->assertFalse( $has( $html, 'The first comment on answer five.' ) );
		$this->assertTrue( $has( $page( array( 'easyq_show' => (string) $answers['three']->id ) ), 'Answer number four here.' ), 'The second page.' );
		$this->assertTrue( $has( $page( array( 'easyq_show' => (string) $answers['two']->id ) ), 'Answer number one here.' ), 'The last answer of the first page.' );
		$this->assertTrue( $has( $page( array( 'easyq_show' => (string) $answers['four']->id ) ), 'Answer number three here.' ), 'The last answer of the second page.' );

		// A comment left out of the shortened list, on an answer of the third page.
		$html = $page( array( 'easyq_show' => (string) $comments['first']->id ) );
		$this->assertTrue( $has( $html, 'id="easyq-post-' . $comments['first']->id . '"' ) );
		$this->assertTrue( $has( $html, 'The first comment on answer five.' ) );
		$this->assertFalse( $has( $html, 'previous comment' ) );

		// A page the address names itself wins; a post of another question changes nothing.
		$html = $page(
			array(
				'easyq_show'    => (string) $answers['five']->id,
				'easyq_answers' => '1',
			)
		);
		$this->assertTrue( $has( $html, 'Answer number one here.' ) );
		$other = $this->answer( $this->user(), $this->ask( $this->user(), 'Another question with an answer' ) );
		$this->assertTrue( $has( $page( array( 'easyq_show' => (string) $other->id ) ), 'Answer number one here.' ) );
		$this->assertTrue( $has( $page( array( 'easyq_show' => '99999999999999999999' ) ), 'Answer number one here.' ) );

		// Such an address is not indexed, as core's `replytocom`.
		$_GET   = array( 'easyq_show' => (string) $answers['five']->id );
		$robots = ( new \EasyQ\Frontend\Page_Meta( Block_Context::router() ) )->robots( array() );
		$this->assertTrue( $robots['noindex'] ?? false );
		$_GET = array();
		$this->assertArrayNotHasKey( 'noindex', ( new \EasyQ\Frontend\Page_Meta( Block_Context::router() ) )->robots( array() ) );
	}

	public function test_the_comment_list_can_override_when_comments_collapse(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		foreach ( array( 'one', 'two', 'three' ) as $number ) {
			$this->comment( $this->user(), $question, $answer, "Comment number $number here." );
		}
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		$html = do_blocks(
			'<!-- wp:easyq/question {"questionId":' . $question->id . '} --><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/comment-list {"showFewerFrom":2,"showFewerCount":1} --><!-- wp:easyq/comment-template --><!-- wp:easyq/post-content /--><!-- /wp:easyq/comment-template --><!-- /wp:easyq/comment-list --><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->'
		);

		$this->assertStringContainsString( 'Show 2 previous comments', $html );
		$this->assertStringContainsString( 'Comment number three here.', $html );
		$this->assertStringNotContainsString( 'Comment number one here.', $html );
		// The link is part of the list, so the layout classes of the block land on the list.
		$this->assertMatchesRegularExpression( '~<ul class="[^"]*wp-block-easyq-comment-template[^"]*is-layout-flow[^"]*"[^>]*><li><a [^>]*>Show 2 previous comments</a></li><li id="easyq-post-~', $html );
		// F-492: the link is a directive of the store, so the list is a region of it.
		$this->assertMatchesRegularExpression( '~<ul (?=[^>]*wp-block-easyq-comment-template)(?=[^>]*data-wp-interactive="easyq")[^>]*><li><a [^>]*data-wp-on--click="actions.navigate"[^>]*>Show 2 previous comments~', $html );
	}

	public function test_two_fixed_lists_on_one_page_are_paginated_separately(): void {
		foreach ( range( 1, 3 ) as $number ) {
			$this->ask( $this->user(), "Question number $number of enough length" );
		}
		Block_Context::router()->set_current( new Route( 'questions' ) );

		$list = static fn ( int $id, string $source ): string => '<!-- wp:easyq/question-query {"queryId":' . $id . ',"query":{"source":"' . $source . '","perPage":1,"inherit":false}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- wp:easyq/query-pagination /--><!-- /wp:easyq/question-query -->';
		$html = do_blocks( $list( 7, 'recent' ) . $list( 8, 'votes' ) );

		// The list IDs are numbers in the block markup; each list gets its own page parameter.
		$this->assertStringContainsString( 'easyq_page_7=2', $html );
		$this->assertStringContainsString( 'easyq_page_8=2', $html );
		$this->assertStringNotContainsString( 'easyq_page_=', $html );
		// Lists without an ID, e.g. patterns placed in a theme file, get one each when they render.
		$plain = static fn ( string $source ): string => '<!-- wp:easyq/question-query {"query":{"source":"' . $source . '","perPage":1,"inherit":false}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- wp:easyq/query-pagination /--><!-- /wp:easyq/question-query -->';
		$html  = do_blocks( $plain( 'recent' ) . $plain( 'votes' ) );
		$this->assertStringContainsString( 'easyq_page_1000=2', $html );
		$this->assertStringContainsString( 'easyq_page_1001=2', $html );
		$this->assertStringNotContainsString( 'easyq_page_=', $html );

		// The pagination is a flex layout of the theme, not a hard-coded class. WordPress 6.7 names the
		// layout class after the block without its namespace, 7.1 with it: from 7.1 on only that form.
		$name = version_compare( get_bloginfo( 'version' ), '7.1', '>=' ) ? 'easyq-' : '(easyq-)?';
		$this->assertMatchesRegularExpression( '~<nav class="[^"]*\bwp-block-' . $name . 'query-pagination-is-layout-flex\b~', $html );
	}

	public function test_the_date_can_be_relative_or_absolute(): void {
		$question = $this->ask( $this->user() );
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		$this->assertStringContainsString( ' ago', do_blocks( '<!-- wp:easyq/post-date {"display":"relative"} /-->' ) );
		$this->assertStringNotContainsString( ' ago', do_blocks( '<!-- wp:easyq/post-date {"display":"absolute"} /-->' ) );
	}

	public function test_votes_can_be_shown_separately(): void {
		$question = $this->ask( $this->user() );
		Services::votes()->vote( $this->user(), $question, 1 );
		Block_Context::router()->set_current( new Route( 'question', $this->post( $question->id ) ) );

		$net = do_blocks( '<!-- wp:easyq/post-votes {"display":"net"} /-->' );
		$this->assertStringContainsString( 'data-wp-text="context.netText"', $net );
		$this->assertStringNotContainsString( 'context.down', $net );

		$separated = do_blocks( '<!-- wp:easyq/post-votes {"display":"separated"} /-->' );
		$this->assertStringContainsString( 'Upvotes: </span><span data-wp-text="context.upText">1<', $separated );
		$this->assertStringContainsString( 'Downvotes: </span><span data-wp-text="context.downText">0<', $separated );

		Options::update( 'viewing', array( 'votes_separated' => true ) );
		$this->assertStringContainsString( 'context.up', do_blocks( '<!-- wp:easyq/post-votes /-->' ), 'The site setting applies without a block setting.' );
	}

	public function test_votes_can_show_the_count_without_buttons_as_q2a_lists_do(): void {
		$question = $this->ask( $this->user() );
		Services::votes()->vote( $this->user(), $question, 1 );
		Services::votes()->vote( $this->user(), $question, 1 );
		Block_Context::router()->set_current( new Route( 'question', $this->post( $question->id ) ) );

		// Q2A `voting_on_q_page_only`: the count stays in lists, the buttons do not (F-324).
		$count = do_blocks( '<!-- wp:easyq/post-votes {"showButtons":false} /-->' );
		$this->assertStringContainsString( '>2 votes</div>', $count );
		$this->assertStringNotContainsString( '<button', $count );
		$this->assertStringNotContainsString( 'data-wp-interactive', $count );

		$this->assertStringContainsString( '>2 up, 0 down</div>', do_blocks( '<!-- wp:easyq/post-votes {"showButtons":false,"display":"separated"} /-->' ) );
		$this->assertStringContainsString( 'aria-label="Vote up"', do_blocks( '<!-- wp:easyq/post-votes /-->' ), 'The buttons stay by default.' );
	}

	public function test_the_counts_of_votes_keep_the_number_format_of_the_site(): void {
		$question = $this->ask( $this->user() );
		$GLOBALS['wpdb']->update( \EasyQ\Database\Schema::table( 'posts' ), array( 'net_votes' => 12345 ), array( 'id' => $question->id ) );
		Services::posts()->forget( $question->id );
		Block_Context::router()->set_current( new Route( 'question', $this->post( $question->id ) ) );

		// The server processes the directive as the browser does, which printed the bare number.
		$html = do_blocks( '<!-- wp:easyq/post-votes {"display":"net"} /-->' );

		$this->assertStringContainsString( '>' . number_format_i18n( 12345 ) . '<', $html );
		$this->assertSame( ',', wp_interactivity_state( 'easyq' )['thousandsSeparator'] ?? null, 'The store writes the counts it changes alike.' );
	}

	public function test_pagination_offers_arrows_labels_and_numbers(): void {
		Lists::store( 'list', array( 1, 2 ), 6, 2, 2, 'easyq_page' );
		$render = static fn ( array $attributes ): string => ( new WP_Block(
			array(
				'blockName'    => 'easyq/query-pagination',
				'attrs'        => $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'easyq/listId' => 'list' )
		) )->render();

		$default = $render( array() );
		$this->assertStringContainsString( 'wp-block-query-pagination-numbers', $default );
		// A landmark of its own with a name, as core's Query Pagination block (F-283).
		$this->assertMatchesRegularExpression( '~^<nav [^>]*aria-label="Pagination"~', $default );
		$this->assertStringContainsString( '>Previous Page</a>', $default );
		$this->assertStringNotContainsString( '-arrow', $default );

		$arrows = $render(
			array(
				'arrow'       => 'chevron',
				'showLabel'   => false,
				'showNumbers' => false,
			)
		);
		$this->assertStringContainsString( 'is-arrow-chevron" aria-hidden="true">«</span><span class="screen-reader-text">Previous Page</span>', $arrows );
		$this->assertStringContainsString( '<span class="screen-reader-text">Next Page</span><span class="wp-block-query-pagination-next-arrow is-arrow-chevron" aria-hidden="true">»</span>', $arrows );
		$this->assertStringNotContainsString( 'wp-block-query-pagination-numbers', $arrows );

		$this->assertStringContainsString( '>Previous Page</a>', $render( array( 'showLabel' => false ) ), 'Without arrows the labels stay visible.' );
	}

	public function test_terms_have_a_prefix_and_suffix(): void {
		$category = (int) Services::categories()->create( null, 'Cooking' );
		$question = $this->ask( $this->user(), 'Terms question', 'x', array( 'pasta' ), $category );
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		$tags = do_blocks( '<!-- wp:easyq/post-tags {"prefix":"Tags: ","suffix":"."} /-->' );
		$this->assertStringContainsString( '<span class="wp-block-post-terms__prefix">Tags: </span>', $tags );
		$this->assertStringContainsString( '<span class="wp-block-post-terms__suffix">.</span>', $tags );

		$category_html = do_blocks( '<!-- wp:easyq/post-category {"prefix":"In "} /-->' );
		$this->assertStringContainsString( '<span class="wp-block-post-terms__prefix">In </span><a', $category_html );
		$this->assertStringNotContainsString( '__suffix', $category_html );
	}

	public function test_question_lists_can_show_the_questions_of_one_author(): void {
		$author = $this->user();
		$this->ask( $author, 'Asked by the chosen author' );
		$this->ask( $this->user(), 'Asked by someone else' );

		$this->assertSame(
			array(
				'source'  => 'recent',
				'user_id' => (int) $author->user_id,
			),
			Query_Resolver::arguments(
				array(
					'inherit' => false,
					'author'  => $author->user_id,
				)
			)
		);

		$html = do_blocks(
			'<!-- wp:easyq/question-query {"queryId":7,"query":{"inherit":false,"source":"recent","author":' . $author->user_id . '}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- /wp:easyq/question-query -->'
		);
		$this->assertStringContainsString( 'Asked by the chosen author', $html );
		$this->assertStringNotContainsString( 'Asked by someone else', $html );
	}

	public function test_question_lists_take_the_page_size_of_their_source(): void {
		$author = $this->user();
		foreach ( array( 'First', 'Second', 'Third', 'Fourth', 'Fifth' ) as $word ) {
			$this->ask( $author, $word . ' paging question about walruses', 'Text.', array( 'paging' ) );
		}
		Options::update(
			'lists',
			array(
				'page_size_qs'     => 5,
				'page_size_hot_qs' => 1,
				'page_size_una_qs' => 2,
				'page_size_tag_qs' => 3,
				'page_size_search' => 4,
			)
		);
		$count = static fn ( array $query ): int => count( Query_Resolver::questions( $query + array( 'inherit' => false ), 'size' )['ids'] );

		$this->assertSame( 5, $count( array( 'source' => 'recent' ) ) );
		$this->assertSame( 1, $count( array( 'source' => 'hot' ) ) );
		$this->assertSame( 2, $count( array( 'source' => 'unanswered' ) ) );
		$this->assertSame( 2, $count( array( 'source' => 'unselected' ) ) );
		$this->assertSame( 3, $count( array( 'tag' => 'paging' ) ) );
		// A page size of the block still wins.
		$this->assertSame(
			4,
			$count(
				array(
					'source'  => 'hot',
					'perPage' => 4,
				)
			)
		);

		Block_Context::router()->set_current( new Route( 'search' ) );
		$_GET['q'] = 'walruses';
		$this->assertSame( 4, count( Query_Resolver::questions( array( 'inherit' => true ), 'search' )['ids'] ) );
	}

	/**
	 * Renders the answer form of a question for the current user.
	 *
	 * @param Post $question Question.
	 * @return string
	 */
	private function answer_form( Post $question ): string {
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		// Each call is a page of its own.
		\EasyQ\Blocks\Render::reset_ids();

		return do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form /--><!-- /wp:easyq/question -->' );
	}

	public function test_visitors_are_asked_to_log_in_as_the_comment_form_of_core_asks(): void {
		wp_set_current_user( 0 );

		$html = $this->answer_form( $this->ask( $this->user() ) );

		$this->assertStringContainsString( '<p class="must-log-in">', $html );
	}

	public function test_the_answer_form_is_shown_right_away_as_the_setting_says(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker );
		wp_set_current_user( (int) $this->user()->user_id );

		// By default the form is shown while the question has no answers, as in Question2Answer.
		$html = $this->answer_form( $question );
		$this->assertStringContainsString( 'id="easyq-answer-content"', $html );
		$this->assertStringNotContainsString( 'actions.openAnswer', $html );

		$this->answer( $this->user(), $question );
		$question = Services::posts()->find( $question->id );
		$this->assertNotNull( $question );
		$html = $this->answer_form( $question );
		$this->assertStringContainsString( 'data-wp-on--click="actions.openAnswer"', $html );
		$this->assertStringContainsString( 'aria-controls="easyq-answer-body" aria-expanded="false"', $html );
		$this->assertStringContainsString( 'easyq_answer=' . $question->id, $html );
		$this->assertMatchesRegularExpression( '/<div id="easyq-answer-body" hidden[^>]*>.*id="easyq-answer-content"/s', $html );

		// The address of the button opens the form without JavaScript.
		$_GET[ Forms::ANSWER_VAR ] = (string) $question->id;
		$this->assertStringNotContainsString( 'actions.openAnswer', $this->answer_form( $question ) );
		unset( $_GET[ Forms::ANSWER_VAR ] );

		Options::update( 'viewing', array( 'show_a_form_immediate' => 'always' ) );
		$this->assertStringNotContainsString( 'actions.openAnswer', $this->answer_form( $question ) );

		// The author of the question gets the button while there are no answers, too.
		Options::update( 'viewing', array( 'show_a_form_immediate' => 'if_no_as' ) );
		wp_set_current_user( (int) $asker->user_id );
		$unanswered = $this->ask( $asker, 'A question nobody answered yet' );
		$this->assertStringContainsString( 'actions.openAnswer', $this->answer_form( $unanswered ) );

		Options::update( 'viewing', array( 'show_a_form_immediate' => 'never' ) );
		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertStringContainsString( 'actions.openAnswer', $this->answer_form( $unanswered ) );
	}

	public function test_forms_show_the_site_owners_text_above_them(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		wp_set_current_user( (int) $this->user()->user_id );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$forms = static function (): string {
			// Each call is a page of its own.
			\EasyQ\Blocks\Render::reset_ids();

			return do_blocks( '<!-- wp:easyq/ask-form /-->' )
				. do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form /--><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/comment-form /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->' );
		};

		Options::update(
			'posting',
			array(
				'custom_ask'     => '<p>Search <strong>first</strong>.</p><script>alert(1)</script>',
				'custom_answer'  => '<p>Answer kindly.</p>',
				'custom_comment' => '<p>Comment briefly.</p>',
			)
		);
		$this->assertStringNotContainsString( 'Answer kindly.', $forms() );

		Options::update(
			'posting',
			array(
				'show_custom_ask'     => true,
				'show_custom_answer'  => true,
				'show_custom_comment' => true,
			)
		);
		$_GET[ Forms::ANSWER_VAR ] = (string) $question->id;
		$html                      = $forms();
		$this->assertStringContainsString( '<div><p>Search <strong>first</strong>.</p>' . self::kept_script_text( 'alert(1)' ) . '</div>', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertMatchesRegularExpression( '/<div><p>Answer kindly\.<\/p><\/div>.*id="easyq-answer-content"/s', $html );
		$this->assertMatchesRegularExpression( '/<div><p>Comment briefly\.<\/p><\/div>.*id="easyq-comment-' . $answer->id . '-content"/s', $html );
	}

	public function test_the_question_block_shows_only_questions(): void {
		$question = $this->ask( $this->user(), 'The question of the question block' );
		$answer   = $this->answer( $this->user(), $question );
		$block    = static fn ( int $id ): string => do_blocks( '<!-- wp:easyq/question {"questionId":' . $id . '} --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question -->' );

		$this->assertStringContainsString( 'The question of the question block', $block( $question->id ) );
		$this->assertSame( '', trim( $block( $answer->id ) ) );
	}

	public function test_avatars_take_the_sizes_of_the_core_blocks(): void {
		$question = $this->ask( $this->user() );
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		// 48 pixels by default, as core's Post Author block.
		$this->assertStringContainsString( "height='48' width='48'", do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-author /--><!-- /wp:easyq/question -->' ) );

		// On the question page the question keeps that, answers show 40 as core's comment template.
		$page = \EasyQ\Blocks\Layouts::question_page();
		$this->assertSame( 1, substr_count( $page, '<!-- wp:easyq/post-author {"fontSize":"small"} /-->' ) );
		$this->assertSame( 1, substr_count( $page, '<!-- wp:easyq/post-author {"avatarSize":40,"fontSize":"small"} /-->' ) );
		$this->assertSame( 1, substr_count( $page, '<!-- wp:easyq/post-extra {"fontSize":"small"} /-->' ) );
	}

	public function test_the_author_shows_their_title_unless_turned_off(): void {
		Options::update( 'points', array( 'user_titles' => array( 0 => 'Walrus keeper' ) ) );
		$question = $this->ask( $this->user() );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$author = static fn ( string $attributes = '' ): string => do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-author ' . $attributes . ' /--><!-- /wp:easyq/question -->' );

		$this->assertStringContainsString( '<span>Walrus keeper</span>', $author() );
		$this->assertStringNotContainsString( 'Walrus keeper', $author( '{"showTitle":false}' ) );

		Options::update( 'viewing', array( 'show_user_titles' => false ) );
		$this->assertStringNotContainsString( 'Walrus keeper', $author() );
	}

	public function test_related_questions_must_match_as_closely_as_the_setting_says(): void {
		global $wpdb;

		$question = $this->ask( $this->user(), 'Feeding the walrus module', 'x', array() );
		$this->ask( $this->user(), 'A closely related question about a walrus', 'x', array() );
		$this->ask( $this->user(), 'A loosely related question about a module', 'x', array() );
		// The score of a shared word is the logarithm of 10,000 over the titles that have it: the counts of the
		// index are set to what a larger site would hold, 6.2 for the close question and 2.3 for the loose one.
		$words = Schema::table( 'words' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET title_count = 20 WHERE word = %s', $words, 'walrus' ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET title_count = 1000 WHERE word = %s', $words, 'module' ) );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$related = static fn (): string => do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/related-questions /--><!-- /wp:easyq/question -->' );

		// The default needs a score of 4, as `qa_match_to_min_score()` gives for 3.
		$html = $related();
		$this->assertStringContainsString( 'A closely related question', $html );
		$this->assertStringNotContainsString( 'A loosely related question', $html );

		Options::update( 'viewing', array( 'match_related_qs' => 5 ) );
		$this->assertStringContainsString( 'A loosely related question', $related() );

		// Nothing matches closely enough: the heading says so (F-400).
		Options::update( 'viewing', array( 'match_related_qs' => 1 ) );
		$this->assertStringNotContainsString( 'related question about', $related() );
		$this->assertStringContainsString( '<h2>No related questions found</h2>', $related() );
	}

	/**
	 * The related questions are the Latest Posts block of core with its author, date and excerpt
	 * (F-406); the number asked for is reached although a closer question may not be seen, and
	 * without a match the heading says so, as the widget of Question2Answer (F-400).
	 */
	public function test_related_questions_show_what_latest_posts_of_core_shows_and_fill_their_number(): void {
		global $wpdb;

		$registry = \WP_Block_Type_Registry::get_instance();
		$own      = (array) $registry->get_registered( 'easyq/related-questions' )?->attributes;
		$core     = (array) $registry->get_registered( 'core/latest-posts' )?->attributes;
		foreach ( array( 'displayPostContent', 'excerptLength', 'displayAuthor', 'displayPostDate' ) as $attribute ) {
			$this->assertArrayHasKey( $attribute, $own );
			$this->assertSame( $core[ $attribute ]['type'], $own[ $attribute ]['type'], $attribute );
			$this->assertSame( $core[ $attribute ]['default'], $own[ $attribute ]['default'], $attribute );
		}

		$author   = $this->user();
		$question = $this->ask( $author, 'Feeding the walrus module', 'x', array( 'walrus' ) );
		$hidden   = $this->ask( $author, 'The walrus module again', 'x', array( 'walrus' ) );
		$long     = $this->ask( $author, 'Walrus module in winter', implode( ' ', array_fill( 0, 30, 'word' ) ), array( 'walrus' ) );
		$short    = $this->ask( $author, 'About tusks', "Short  &\nplain, a<b or x>y.", array( 'walrus' ) );
		// A question the index still holds and the viewer may not see: it takes no place in the list.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET type = %s WHERE id = %d', Schema::table( 'posts' ), 'Q_HIDDEN', $hidden->id ) );
		wp_cache_flush();
		Services::reset();
		Options::update( 'viewing', array( 'match_related_qs' => 5 ) );
		Block_Context::router()->set_current( new Route( 'question', Services::posts()->find( $question->id ) ) );
		$related = static fn ( string $attrs = '' ): string => do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/related-questions ' . $attrs . ' /--><!-- /wp:easyq/question -->' );

		$this->assertSame( array( $long->id, $short->id ), Query_Resolver::related( Services::posts()->find( $question->id ), 2 ) );
		$two = $related( '{"count":2}' );
		$this->assertSame( 2, substr_count( $two, '<li>' ) );
		$this->assertStringNotContainsString( 'again', $two );
		$this->assertStringContainsString( '<ul class="wp-block-latest-posts wp-block-latest-posts__list">', $two );
		$this->assertStringNotContainsString( 'wp-block-latest-posts__post-', str_replace( 'wp-block-latest-posts__post-title', '', $two ) );

		// Author, date and excerpt, in the markup and order of `render_block_core_latest_posts()`.
		$name = get_userdata( (int) $author->user_id )->display_name;
		$full = $related( '{"displayAuthor":true,"displayPostDate":true,"displayPostContent":true,"excerptLength":10}' );
		$this->assertStringContainsString( '<ul class="wp-block-latest-posts wp-block-latest-posts__list has-dates has-author">', $full );
		$this->assertMatchesRegularExpression(
			'~<li><a class="wp-block-latest-posts__post-title" href="[^"]+">Walrus module in winter</a>'
			. '<div class="wp-block-latest-posts__post-author">by ' . preg_quote( esc_html( $name ), '~' ) . '</div>'
			. '<time datetime="\d{4}-\d\d-\d\dT[^"]+" class="wp-block-latest-posts__post-date">[^<]+</time>'
			. '<div class="wp-block-latest-posts__post-excerpt">word( word){9}… <a class="wp-block-latest-posts__read-more" href="[^"]+">Read more<span class="screen-reader-text">: Walrus module in winter</span></a></div></li>~',
			$full
		);
		// A text within the length is whole, escaped, without the link; text in angle brackets stays (F-427).
		$this->assertStringContainsString( '<div class="wp-block-latest-posts__post-excerpt">Short &amp; plain, a&lt;b or x&gt;y.</div></li>', $full );
		$this->assertSame( 1, substr_count( $full, 'read-more' ) );
		// A number of words outside the range of block.json gives the default, as core treats an invalid attribute.
		$this->assertSame( 0, substr_count( $related( '{"displayPostContent":true,"excerptLength":1}' ), 'read-more' ) );

		// A translation of the "Read more" sentence cannot bring a directive into the page.
		$translated = static fn ( string $text ): string => str_replace( '<a class=', '<a data-wp-on--click="actions.vote" class=', $text );
		add_filter( 'gettext_easyq', $translated );
		$read_more  = $related( '{"displayPostContent":true,"excerptLength":10}' );
		remove_filter( 'gettext_easyq', $translated );
		$this->assertStringContainsString( 'wp-block-latest-posts__read-more', $read_more );
		$this->assertStringNotContainsString( 'data-wp-on--click', $read_more );

		// Nothing related: the heading says so, as `no_related_qs_title` of Question2Answer; without a heading nothing shows.
		$alone = $this->ask( $author, 'Entirely different matter', 'x', array( 'other' ) );
		Block_Context::router()->set_current( new Route( 'question', $alone ) );
		$this->assertMatchesRegularExpression( '~<section class="[^"]*wp-block-easyq-related-questions[^"]*"><h3>No related questions found</h3></section>~', $related( '{"level":3}' ) );
		$this->assertStringNotContainsString( 'related-questions', $related( '{"showTitle":false}' ) );

		// Outside a question nothing shows; the editor, which has none, shows the newest questions.
		Block_Context::router()->set_current( new Route( 'questions' ) );
		$this->assertSame( '', do_blocks( '<!-- wp:easyq/related-questions /-->' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/block-renderer/easyq/related-questions' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array( 'count' => 2 ) );
		$preview = rest_get_server()->dispatch( $request )->get_data()['rendered'];
		$this->assertStringContainsString( '<h2>Related questions</h2>', $preview );
		$this->assertSame( 2, substr_count( $preview, '<li>' ) );
		wp_set_current_user( 0 );
	}

	/**
	 * The related questions are a source of the question list, so they can be laid out with the
	 * blocks of a question (F-406).
	 */
	public function test_the_question_list_can_list_the_questions_related_to_the_question_of_the_page(): void {
		$question = $this->ask( $this->user(), 'Feeding the walrus module', 'x', array( 'walrus' ) );
		$close    = $this->ask( $this->user(), 'The walrus module again', 'x', array( 'walrus' ) );
		$loose    = $this->ask( $this->user(), 'About tusks', 'x', array( 'walrus' ) );
		$this->ask( $this->user(), 'Something else entirely', 'x', array( 'other' ) );
		Options::update( 'viewing', array( 'match_related_qs' => 5 ) );
		$list = static fn ( string $query ): string => do_blocks( '<!-- wp:easyq/question-query {"query":' . $query . '} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- wp:easyq/post-date /--><!-- /wp:easyq/question-template --><!-- wp:easyq/query-pagination /--><!-- wp:easyq/query-no-results /--><!-- /wp:easyq/question-query -->' );

		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$html = $list( '{"source":"related"}' );
		$this->assertMatchesRegularExpression( '~The walrus module again.*About tusks~s', $html, 'The most related first.' );
		$this->assertStringNotContainsString( 'Something else', $html );
		$this->assertStringNotContainsString( 'Feeding the walrus', $html );
		$this->assertStringContainsString( '<time', $html );
		$this->assertStringNotContainsString( 'No questions found.', $html );
		$this->assertSame( array( $close->id, $loose->id ), Query_Resolver::questions( array( 'source' => 'related' ), 'x' )['ids'] );

		// The page size of the block is the number; there is one page.
		$one = $list( '{"source":"related","perPage":1}' );
		$this->assertStringContainsString( 'The walrus module again', $one );
		$this->assertStringNotContainsString( 'About tusks', $one );
		$this->assertStringNotContainsString( 'easyq_page_', $one );
		$this->assertSame(
			1,
			Query_Resolver::questions(
				array(
					'source'  => 'related',
					'perPage' => 1,
				),
				'y'
			)['total']
		);

		// Without a question of the page there are none.
		Block_Context::router()->set_current( new Route( 'questions' ) );
		$this->assertStringContainsString( 'No questions found.', $list( '{"source":"related"}' ) );
		Block_Context::router()->set_current( null );
	}

	public function test_buttons_take_the_font_size_of_their_block(): void {
		$question = $this->ask( $this->user() );
		wp_set_current_user( (int) $this->user()->user_id );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$votes = static fn ( string $attributes ): string => do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-votes ' . $attributes . ' /--><!-- /wp:easyq/question -->' );

		$this->assertMatchesRegularExpression( '/<button type="submit" class="wp-block-button__link wp-element-button has-small-font-size"/', $votes( '{"fontSize":"small"}' ) );
		$this->assertMatchesRegularExpression( '/<button type="submit" class="wp-block-button__link wp-element-button" style="font-size:1\.1rem;"/', $votes( '{"style":{"typography":{"fontSize":"1.1rem"}}}' ) );
		// Without a size the theme's size for buttons applies.
		$html = $votes( '{}' );
		$this->assertStringContainsString( '<button type="submit" class="wp-block-button__link wp-element-button" aria-label', $html );
		$this->assertStringNotContainsString( 'font-size', $html );
	}

	public function test_buttons_take_the_button_colors_of_their_block(): void {
		$question = $this->ask( $this->user() );
		wp_set_current_user( (int) $this->user()->user_id );
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		// Colors → Button of core's Group block, for the buttons a block renders itself (F-328).
		foreach ( array( 'easyq/post-votes', 'easyq/post-actions', 'easyq/favorite-button' ) as $name ) {
			$html = do_blocks( '<!-- wp:easyq/question --><!-- wp:' . $name . ' {"style":{"elements":{"button":{"color":{"text":"#ff0000","background":"#00ff00"}}}}} /--><!-- /wp:easyq/question -->' );
			$this->assertMatchesRegularExpression( '/class="[^"]*wp-elements-[0-9a-f]+/', $html, $name );
			$this->assertStringContainsString( 'wp-element-button', $html, $name );
		}
		$css = wp_style_engine_get_stylesheet_from_context( 'block-supports' );
		$this->assertMatchesRegularExpression( '/\.wp-elements-[0-9a-f]+ \.wp-element-button[^{]*\{[^}]*color:\s*#ff0000/', $css );
	}

	public function test_forms_use_the_markup_of_the_core_comment_form(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		Options::update( 'permissions', array( 'permit_post_a' => \EasyQ\Users\Permits::ALL ) );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$_GET[ Forms::ANSWER_VAR ] = (string) $question->id;

		$html = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form /--><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/comment-form /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->' );

		$this->assertStringContainsString( '<p class="comment-form-comment"><label for="easyq-answer-content">', $html );
		$this->assertStringContainsString( '<p class="comment-form-email"><label for="easyq-answer-email">', $html );
		$this->assertStringContainsString( '<p class="comment-form-author"><label for="easyq-answer-easyq_author">', $html );
		$this->assertStringContainsString( '<p class="comment-form-cookies-consent"><label><input type="checkbox" name="notify"', $html );
		$this->assertStringContainsString( '<p class="comment-notes"><small>', $html );
		$this->assertStringContainsString( '<p class="form-submit wp-block-button"><button type="submit" class="wp-block-button__link wp-element-button">Answer</button></p>', $html );
		$this->assertMatchesRegularExpression( '/<details class="wp-block-details wp-block-easyq-comment-form[^"]*"[^>]* id="easyq-comment-form-' . $answer->id . '"[ >]/', $html );
	}

	public function test_the_date_has_a_format_of_its_own(): void {
		$question = $this->ask( $this->user() );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$expected = (string) wp_date( 'd/m/Y', (int) strtotime( $question->created . ' UTC' ) );

		$this->assertStringContainsString( '>' . $expected . '</time>', do_blocks( '<!-- wp:easyq/post-date {"display":"absolute","format":"d/m/Y"} /-->' ) );
		$this->assertStringContainsString( '>' . wp_date( (string) get_option( 'date_format' ), (int) strtotime( $question->created . ' UTC' ) ) . '</time>', do_blocks( '<!-- wp:easyq/post-date {"display":"absolute"} /-->' ), 'Without a format the site format applies.' );
	}

	public function test_links_can_open_in_a_new_tab(): void {
		$author   = $this->user();
		$user     = get_userdata( (int) $author->user_id );
		$question = $this->ask( $author );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$this->assertInstanceOf( \WP_User::class, $user );

		$title = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-title {"isLink":true,"linkTarget":"_blank","rel":"nofollow"} /--><!-- /wp:easyq/question -->' );
		$this->assertMatchesRegularExpression( '~<a href="[^"]+" target="_blank" rel="nofollow">~', $title );
		$this->assertStringNotContainsString( 'target=', do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-title {"isLink":true} /--><!-- /wp:easyq/question -->' ) );

		$author_html = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-author {"isLink":false,"showAvatar":false} /--><!-- /wp:easyq/question -->' );
		$this->assertStringContainsString( '<span>' . $user->display_name . '</span>', $author_html );
		$this->assertStringNotContainsString( '<a ', $author_html );

		Block_Context::router()->set_current( new Route( 'user', $user ) );
		$this->assertStringContainsString( '" target="_blank">' . $user->display_name . '</a>', do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-name {"linkTarget":"_blank"} /--><!-- /wp:easyq/user -->' ) );
		$avatar = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-avatar {"isLink":true,"linkTarget":"_blank"} /--><!-- /wp:easyq/user -->' );
		$this->assertStringContainsString( 'target="_blank"', $avatar );
		$this->assertStringContainsString( "alt='" . $user->display_name . " (opens in a new tab)'", $avatar );
	}

	public function test_headings_can_be_hidden_or_take_another_level(): void {
		$question = $this->ask( $this->user() );
		$this->answer( $this->user(), $question );

		$this->assertStringContainsString( '<h2>1 answer</h2>', $this->answers( $question, array( 'order' => '' ) ) );
		$this->assertStringContainsString( '<h4>1 answer</h4>', $this->answers( $question, array( 'level' => 4 ) ) );
		$this->assertStringNotContainsString( '1 answer', $this->answers( $question, array( 'showTitle' => false ) ) );

		Options::update( 'permissions', array( 'permit_post_a' => \EasyQ\Users\Permits::ALL ) );
		$_GET[ Forms::ANSWER_VAR ] = (string) $question->id;
		$this->assertStringContainsString( '<h3>Your answer</h3>', do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form {"level":3} /--><!-- /wp:easyq/question -->' ) );
		$this->assertStringNotContainsString( '<h2>Your answer</h2>', do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form {"showTitle":false} /--><!-- /wp:easyq/question -->' ) );
	}

	public function test_search_fields_have_the_options_of_the_core_search_block(): void {
		$default = do_blocks( '<!-- wp:easyq/search /-->' );
		$this->assertMatchesRegularExpression( '~class="wp-block-search wp-block-search__button-outside wp-block-search__text-button wp-block-easyq-search~', $default );
		$this->assertStringContainsString( '<label class="wp-block-search__label" for=', $default );
		$this->assertStringContainsString( '>Search questions</label>', $default );
		$this->assertStringContainsString( '<button type="submit" class="wp-block-search__button wp-element-button" aria-label="Search">Search</button>', $default );

		$custom = do_blocks( '<!-- wp:easyq/search {"label":"Find","showLabel":false,"buttonText":"Go","buttonPosition":"button-inside"} /-->' );
		$this->assertStringContainsString( 'wp-block-search__button-inside', $custom );
		$this->assertStringContainsString( '<label class="wp-block-search__label screen-reader-text" for=', $custom );
		$this->assertStringContainsString( '>Find</label>', $custom );
		$this->assertStringContainsString( 'wp-element-button" aria-label="Go">Go</button>', $custom );

		$ask = do_blocks( '<!-- wp:easyq/ask-box {"buttonPosition":"no-button"} /-->' );
		$this->assertStringContainsString( 'wp-block-search__no-button', $ask );
		$this->assertStringNotContainsString( '<button', $ask );
		$this->assertStringNotContainsString( '__text-button', $ask );
		$this->assertStringContainsString( 'name="title"', $ask );
	}

	/**
	 * The search field and the ask box take every option of core's Search block and set the
	 * design tools where core sets them: on the field and the button, not on the form (F-404).
	 */
	public function test_search_fields_are_the_search_block_of_core_in_attributes_and_design(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$core     = (array) $registry->get_registered( 'core/search' )?->attributes;
		foreach ( array( 'easyq/search', 'easyq/ask-box' ) as $name ) {
			$own = (array) $registry->get_registered( $name )?->attributes;
			// `query` are the hidden fields of core's search; the address of the form is the plugin's.
			// The element `search` is the landmark of a search, which the ask box is not.
			$left_out = 'easyq/search' === $name ? array( 'query' ) : array( 'query', 'tagName' );
			foreach ( array( 'label', 'showLabel', 'placeholder', 'width', 'widthUnit', 'buttonText', 'buttonPosition', 'buttonUseIcon', 'tagName' ) as $attribute ) {
				// Core's block chooses its element from 7.0 on; the search field offers it on 6.7 too (F-480).
				if ( 'tagName' === $attribute && ! isset( $core[ $attribute ] ) && version_compare( get_bloginfo( 'version' ), '7.0', '<' ) ) {
					if ( ! in_array( $attribute, $left_out, true ) ) {
						$this->assertSame( 'string', $own[ $attribute ]['type'] ?? null, "$name $attribute" );
					}
					continue;
				}
				$this->assertArrayHasKey( $attribute, $core, "core/search has $attribute" );
				if ( ! in_array( $attribute, $left_out, true ) ) {
					$this->assertArrayHasKey( $attribute, $own, "$name has $attribute" );
					$this->assertSame( $core[ $attribute ]['type'], $own[ $attribute ]['type'], "$name $attribute" );
				}
			}

			// Width, as core: on the wrapper of field and button.
			$wide = do_blocks( '<!-- wp:' . $name . ' {"width":75,"widthUnit":"%"} /-->' );
			$this->assertMatchesRegularExpression( '/class="wp-block-search__inside-wrapper" style="width:\s?75%;?"/', $wide );
			foreach ( array( '{"width":75}', '{"width":75,"widthUnit":"x;color:red"}', '{"width":"a","widthUnit":"%"}', '{"width":1e20,"widthUnit":"px"}' ) as $attrs ) {
				$this->assertStringNotContainsString( 'width', do_blocks( '<!-- wp:' . $name . ' ' . $attrs . ' /-->' ), $attrs );
			}

			// The icon button of core, named for screen readers by the button text.
			$icon = do_blocks( '<!-- wp:' . $name . ' {"buttonUseIcon":true,"buttonText":"Go"} /-->' );
			$this->assertStringContainsString( 'wp-block-search__icon-button', $icon );
			$this->assertMatchesRegularExpression( '/<button type="submit" class="wp-block-search__button has-icon wp-element-button" aria-label="Go"><svg class="search-icon"/', $icon );
			$this->assertStringNotContainsString( '>Go</button>', $icon );

			// Colors, typography and border on the field and the button; the form carries none of them.
			$styled = do_blocks( '<!-- wp:' . $name . ' {"backgroundColor":"contrast","textColor":"base","fontSize":"large","borderColor":"accent-1","style":{"border":{"radius":"9px","width":"2px"},"typography":{"letterSpacing":"2px"}}} /-->' );
			$this->assertSame( 1, preg_match( '/<form[^>]*>/', $styled, $form ) );
			foreach ( array( 'has-background', 'has-contrast-background-color', 'has-large-font-size', 'has-border-color', 'style=' ) as $part ) {
				$this->assertStringNotContainsString( $part, $form[0], "The form of $name has no $part" );
			}
			$this->assertMatchesRegularExpression( '/<button type="submit" class="wp-block-search__button has-text-color has-base-color has-background has-contrast-background-color has-large-font-size has-border-color has-accent-1-border-color wp-element-button" style="[^"]*border-radius:\s?9px/', $styled );
			$this->assertMatchesRegularExpression( '/<input class="wp-block-search__input has-border-color has-accent-1-border-color has-large-font-size"[^>]* style="[^"]*border-radius:\s?9px[^"]*letter-spacing:\s?2px/', $styled );
			$this->assertMatchesRegularExpression( '/<label class="wp-block-search__label has-large-font-size"/', $styled );

			// With the button inside the border belongs to the wrapper, as in core.
			$inside = do_blocks( '<!-- wp:' . $name . ' {"buttonPosition":"button-inside","borderColor":"accent-1"} /-->' );
			$this->assertStringContainsString( 'class="wp-block-search__inside-wrapper has-border-color has-accent-1-border-color"', $inside );
			$this->assertStringContainsString( '<input class="wp-block-search__input"', $inside );

			// The button alone opens the field through the view of core's block, in the store of core.
			$only = do_blocks( '<!-- wp:' . $name . ' {"buttonPosition":"button-only","buttonText":"Go"} /-->' );
			$this->assertStringContainsString( 'wp-block-search__button-only', $only );
			$this->assertStringContainsString( 'data-wp-interactive="core/search"', $only );
			$this->assertStringNotContainsString( 'data-wp-interactive="easyq"', $only );
			// As core's block comes out of the directive processing of the server: the field hidden, the button collapsed.
			$this->assertSame( 1, preg_match( '/<input(?=[^>]* aria-hidden="true")(?=[^>]* data-wp-bind--tabindex="state.tabindex")[^>]* id="([^"]+)"/', $only, $field ), $only );
			$this->assertMatchesRegularExpression( '/<button(?=[^>]* aria-expanded="false")(?=[^>]* data-wp-bind--type="state.type")[^>]* data-wp-on--click="actions.openSearchInput"/', $only );
			$context = 1 === preg_match( "/data-wp-context='([^']+)'/", $only, $found ) ? json_decode( html_entity_decode( $found[1] ), true ) : null;
			$this->assertIsArray( $context );
			$this->assertSame( $field[1], $context['inputId'] );
			$this->assertSame( 'Go', $context['ariaLabelExpanded'] );
			$this->assertStringNotContainsString( 'data-wp-', do_blocks( '<!-- wp:' . $name . ' /-->' ) );
			// The hidden fields follow the field, as in core: its view focuses the first field of the wrapper.
			$this->assertMatchesRegularExpression( '/<div class="wp-block-search__inside-wrapper"><input class="wp-block-search__input"[^>]*\/><input type="hidden" name="easyq_route"/', do_blocks( '<!-- wp:' . $name . ' /-->' ) );
		}

		// The element of the search, as core: `search` on demand or where the theme asks for it.
		$this->assertMatchesRegularExpression( '/^<form role="search" method="get"/', do_blocks( '<!-- wp:easyq/search /-->' ) );
		$this->assertMatchesRegularExpression( '/^<search class="wp-block-search [^"]*wp-block-easyq-search[^"]*"><form method="get" action="[^"]+"><label/', do_blocks( '<!-- wp:easyq/search {"tagName":"search"} /-->' ) );
		add_theme_support( 'html5', array( 'search-element' ) );
		$this->assertStringStartsWith( '<search ', do_blocks( '<!-- wp:easyq/search /-->' ) );
		$this->assertStringStartsWith( '<form role="search"', do_blocks( '<!-- wp:easyq/search {"tagName":"form"} /-->' ) );
		$this->assertStringStartsWith( '<form method="get"', do_blocks( '<!-- wp:easyq/ask-box {"tagName":"search"} /-->' ) );
		remove_theme_support( 'html5' );
	}

	public function test_pagination_shows_as_many_page_numbers_as_mid_size_says(): void {
		Lists::store( 'list', array( 1, 2 ), 20, 5, 2, 'easyq_page' );
		$render = static fn ( array $attributes ): string => ( new WP_Block(
			array(
				'blockName'    => 'easyq/query-pagination',
				'attrs'        => $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'easyq/listId' => 'list' )
		) )->render();

		$number  = static fn ( int $page ): string => sprintf( '<a class="page-numbers" href="?easyq_page=%d">', $page );
		$default = $render( array() );
		$this->assertStringContainsString( $number( 3 ), $default );
		$this->assertStringContainsString( $number( 7 ), $default );
		$this->assertStringNotContainsString( $number( 8 ), $default );

		$narrow = $render( array( 'midSize' => 0 ) );
		$this->assertStringNotContainsString( $number( 4 ), $narrow );
		$this->assertStringContainsString( $number( 10 ), $narrow, 'The first and last page stay.' );
	}

	public function test_categories_can_be_flat_without_empty_ones_or_a_dropdown(): void {
		$software = (int) Services::categories()->create( null, 'Software' );
		$themes   = (int) Services::categories()->create( $software, 'Themes' );
		Services::categories()->create( null, 'Hardware' );
		$this->ask( $this->user(), 'A question about themes', 'x', array(), $themes );

		$nested = do_blocks( '<!-- wp:easyq/categories /-->' );
		$this->assertMatchesRegularExpression( '~>Software</a> \(\d+\)<ul class=\'children\'><li class="cat-item cat-item-' . $themes . '"><a [^>]+>Themes</a>~', $nested );
		$this->assertStringContainsString( '>Hardware</a>', $nested );

		$flat = do_blocks( '<!-- wp:easyq/categories {"showHierarchy":false,"showCounts":false} /-->' );
		$this->assertMatchesRegularExpression( '~>Software</a></li><li class="[^"]+"><a [^>]+>Themes</a></li>~', $flat );

		$filled = do_blocks( '<!-- wp:easyq/categories {"showEmpty":false} /-->' );
		$this->assertStringNotContainsString( 'Hardware', $filled );
		$this->assertStringContainsString( '>Themes</a>', $filled, 'An empty parent of a category with questions stays.' );

		$dropdown = do_blocks( '<!-- wp:easyq/categories {"displayAsDropdown":true,"showCounts":false} /-->' );
		$this->assertStringContainsString( '<input type="hidden" name="easyq_route" value="category" />', $dropdown );
		$this->assertMatchesRegularExpression( '~<select id="[^"]+" name="easyq_arg" required>~', $dropdown );
		$this->assertStringContainsString( '<option value="software/themes">&nbsp;&nbsp;&nbsp;Themes</option>', $dropdown );
		$this->assertStringContainsString( '<button type="submit" class="wp-element-button">Go</button>', $dropdown );
	}

	public function test_without_categories_the_block_says_so_as_core(): void {
		// render_block_core_categories() passes `show_option_none`: the list holds
		// "No categories", the dropdown keeps its first option (F-444).
		$list = do_blocks( '<!-- wp:easyq/categories {"showAll":true} /-->' );
		$this->assertMatchesRegularExpression( '~^<ul class="[^"]*\bwp-block-categories-list\b[^"]*"><li class="cat-item-none">No categories</li></ul>$~', trim( $list ) );
		$dropdown = do_blocks( '<!-- wp:easyq/categories {"displayAsDropdown":true} /-->' );
		$this->assertMatchesRegularExpression( '~<select id="[^"]+" name="easyq_arg" required><option value="">Select category</option></select>~', $dropdown );

		// Without questions in them, empty categories hidden: the same.
		Services::categories()->create( null, 'Hardware' );
		$this->assertStringContainsString( '<li class="cat-item-none">No categories</li>', do_blocks( '<!-- wp:easyq/categories {"showEmpty":false} /-->' ) );
		$this->assertStringNotContainsString( 'cat-item-none', do_blocks( '<!-- wp:easyq/categories /-->' ) );
	}

	/**
	 * The categories are the Categories block of core for the categories of questions: its
	 * attributes, its classes and the markup of `wp_list_categories()` (F-405), with what the
	 * category navigation of Question2Answer adds: "All categories", the current category,
	 * the favorites of the viewer and the description as title (F-399).
	 */
	public function test_categories_are_the_categories_block_of_core_with_the_marks_of_the_navigation(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$own      = (array) $registry->get_registered( 'easyq/categories' )?->attributes;
		$core     = (array) $registry->get_registered( 'core/categories' )?->attributes;
		// `taxonomy` is fixed; the counts keep their name `showCounts` of 1.0.0.
		foreach ( array( 'displayAsDropdown', 'showHierarchy', 'showOnlyTopLevel', 'showEmpty', 'label', 'showLabel' ) as $attribute ) {
			$this->assertArrayHasKey( $attribute, $core, "core/categories has $attribute" );
			$this->assertArrayHasKey( $attribute, $own, "easyq/categories has $attribute" );
			$this->assertSame( $core[ $attribute ]['type'], $own[ $attribute ]['type'] );
		}
		$this->assertSame( $core['showLabel']['default'], $own['showLabel']['default'] );
		$this->assertContains( 'wp-block-categories', (array) $registry->get_registered( 'easyq/categories' )?->style_handles );

		$software = (int) Services::categories()->create( null, 'Software' );
		$themes   = (int) Services::categories()->create( $software, 'Themes' );
		$blocks   = (int) Services::categories()->create( $themes, 'Blocks' );
		$hardware = (int) Services::categories()->create( null, 'Hardware' );
		Services::categories()->update( $hardware, 'Hardware', '', 'Boards & <b>chips</b>' );
		Services::reset();
		$member = $this->user();
		$this->ask( $member, 'A question about themes', 'x', array(), $themes );
		$render = static function ( string $attrs, ?Route $route ): string {
			\EasyQ\Blocks\Block_Context::router()->set_current( $route );

			return do_blocks( '<!-- wp:easyq/categories ' . $attrs . ' /-->' );
		};

		// The list is the block: one element with the classes of core's block and of its list.
		$list = $render( '', new Route( 'questions' ) );
		$this->assertMatchesRegularExpression( '~^<ul class="(?=[^"]*\bwp-block-categories\b)(?=[^"]*\bwp-block-categories-list\b)(?=[^"]*\bwp-block-easyq-categories\b)[^"]*"><li class="cat-item cat-item-\d+">~', $list );
		$this->assertStringNotContainsString( '<nav', $list );
		$this->assertStringNotContainsString( 'current-cat', $list );
		$this->assertStringNotContainsString( 'cat-item-all', $list );
		// The description is the title of the link, as text.
		$this->assertStringContainsString( 'title="Boards &amp; chips">Hardware</a>', $list );

		// The current category and those above it, as `Walker_Category` marks them.
		$current = $render( '', new Route( 'category', Services::categories()->find( $themes ) ) );
		$this->assertMatchesRegularExpression( '~<li class="cat-item cat-item-' . $themes . ' current-cat"><a aria-current="page" href="[^"]+">Themes</a>~', $current );
		$this->assertStringContainsString( '<li class="cat-item cat-item-' . $software . ' current-cat-parent current-cat-ancestor">', $current );
		$this->assertSame( 1, substr_count( $current, 'aria-current="page"' ) );
		$deep = $render( '', new Route( 'category', Services::categories()->find( $blocks ) ) );
		$this->assertStringContainsString( '<li class="cat-item cat-item-' . $software . ' current-cat-ancestor">', $deep );
		$this->assertStringContainsString( '<li class="cat-item cat-item-' . $themes . ' current-cat-parent current-cat-ancestor">', $deep );

		// "All categories" first, current on the list of all questions.
		$all = $render( '{"showAll":true}', new Route( 'questions' ) );
		$this->assertMatchesRegularExpression( '~^<ul [^>]+><li class="cat-item-all current-cat"><a href="[^"]+" aria-current="page">All categories</a></li><li class="cat-item ~', $all );
		$this->assertStringContainsString( '<li class="cat-item-all"><a href="', $render( '{"showAll":true}', new Route( 'category', Services::categories()->find( $themes ) ) ) );

		// Only the top level.
		$top = $render( '{"showOnlyTopLevel":true}', new Route( 'questions' ) );
		$this->assertStringContainsString( '>Software</a>', $top );
		$this->assertStringNotContainsString( '>Themes</a>', $top );
		$this->assertStringNotContainsString( 'children', $top );

		// A favorite of the viewer is marked, for them alone.
		$this->assertStringNotContainsString( 'is-favorite', $list );
		wp_set_current_user( (int) $member->user_id );
		$this->assertTrue( Services::favorites()->set( $member, 'category', $hardware, true ) );
		$marked = $render( '', new Route( 'questions' ) );
		$this->assertMatchesRegularExpression( '~<li class="cat-item cat-item-' . $hardware . ' is-favorite"><a [^>]+>Hardware</a> <span class="screen-reader-text">\(favorite\)</span>~', $marked );
		$this->assertSame( 1, substr_count( $marked, 'is-favorite' ) );
		$favorites = $render( '{"favorites":true}', new Route( 'favorites' ) );
		$this->assertMatchesRegularExpression( '~^<ul class="(?=[^"]*\bwp-block-categories\b)(?=[^"]*\bwp-block-categories-list\b)[^"]*"><li class="cat-item cat-item-' . $hardware . '">~', $favorites );
		wp_set_current_user( 0 );

		// The dropdown has the label of core's block: shown by default, its own text, or for screen readers.
		$dropdown = $render( '{"displayAsDropdown":true}', new Route( 'questions' ) );
		$this->assertMatchesRegularExpression( '~^<form method="get" action="[^"]+" class="(?=[^"]*\bwp-block-categories\b)(?=[^"]*\bwp-block-categories-dropdown\b)[^"]*"><label class="wp-block-categories__label" for="[^"]+">Categories</label>~', $dropdown );
		$labelled = $render( '{"displayAsDropdown":true,"label":"Topics <b>","showLabel":false}', new Route( 'questions' ) );
		$this->assertMatchesRegularExpression( '~<label class="wp-block-categories__label screen-reader-text" for="[^"]+">Topics &lt;b&gt;</label>~', $labelled );
		$this->assertStringContainsString( '>Categories</label>', $render( '{"displayAsDropdown":true,"label":["x"]}', new Route( 'questions' ) ) );
		\EasyQ\Blocks\Block_Context::router()->set_current( null );
	}

	/**
	 * The statistics name the comments only while a post can be commented on (F-401).
	 */
	public function test_the_statistics_leave_the_comments_out_while_comments_are_off(): void {
		$this->ask( $this->user() );
		foreach ( array( array( true, true, true ), array( true, false, true ), array( false, true, true ), array( false, false, false ) ) as [ $on_questions, $on_answers, $shown ] ) {
			Options::update(
				'posting',
				array(
					'comment_on_qs' => $on_questions,
					'comment_on_as' => $on_answers,
				)
			);
			foreach ( array( '', ' {"rows":["comments","questions"]}' ) as $attrs ) {
				$markup = do_blocks( '<!-- wp:easyq/activity-count' . $attrs . ' /-->' );
				$this->assertSame( $shown, str_contains( $markup, '0 comments' ), wp_json_encode( array( $on_questions, $on_answers, $attrs ) ) );
				$this->assertStringContainsString( '1 question', $markup );
			}
		}
	}

	public function test_rows_choose_what_counts_and_profiles_show(): void {
		$this->ask( $this->user() );
		$counts = do_blocks( '<!-- wp:easyq/activity-count {"rows":["questions"]} /-->' );
		$this->assertStringContainsString( '1 question', $counts );
		$this->assertStringNotContainsString( 'user', $counts );
		$this->assertStringContainsString( ' user</li>', do_blocks( '<!-- wp:easyq/activity-count /-->' ) );

		$id = self::factory()->user->create(
			array(
				'user_url'    => 'https://example.org',
				'description' => 'Keeps walruses.',
			)
		);
		Block_Context::router()->set_current( new Route( 'user', get_userdata( $id ) ) );
		// The user sees the row with the date of the registration, which others do not see.
		wp_set_current_user( $id );

		$stats = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-stats {"rows":["points","comments"]} /--><!-- /wp:easyq/user -->' );
		$this->assertStringContainsString( 'Points', $stats );
		$this->assertStringContainsString( 'Comments', $stats );
		$this->assertStringNotContainsString( 'Member for', $stats );
		$this->assertStringContainsString( 'Member for', do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-stats /--><!-- /wp:easyq/user -->' ) );

		$fields = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-fields {"rows":["about"]} /--><!-- /wp:easyq/user -->' );
		$this->assertStringContainsString( 'Keeps walruses.', $fields );
		$this->assertStringNotContainsString( 'example.org', $fields );
		$this->assertStringContainsString( 'example.org', do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-fields /--><!-- /wp:easyq/user -->' ) );
		$this->assertStringNotContainsString( '<dl', do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-fields {"rows":[]} /--><!-- /wp:easyq/user -->' ) );
	}

	public function test_comments_have_a_reply_button_that_opens_the_comment_form_of_their_parent(): void {
		$question = $this->ask( $this->user() );
		$answerer = $this->user();
		$answer   = $this->answer( $answerer, $question );
		$this->comment( $this->user(), $question, $answer );
		Options::update( 'permissions', array( 'permit_post_c' => \EasyQ\Users\Permits::ALL ) );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		wp_set_current_user( (int) $answerer->user_id );
		$page = static fn (): string => do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-actions /--><!-- wp:easyq/comment-list --><!-- wp:easyq/comment-template --><!-- wp:easyq/post-actions /--><!-- /wp:easyq/comment-template --><!-- /wp:easyq/comment-list --><!-- wp:easyq/comment-form /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->' );

		$html = $page();
		$this->assertMatchesRegularExpression( '~<a class="wp-block-button__link wp-element-button" rel="nofollow" href="[^"]*easyq_comment=' . $answer->id . '#easyq-comment-form-' . $answer->id . '" aria-label="Reply to [^"]+" aria-controls="easyq-comment-form-' . $answer->id . '" aria-expanded="false"[^>]*>Reply</a>~', $html );
		$this->assertMatchesRegularExpression( '~<details [^>]*id="easyq-comment-form-' . $answer->id . '"(?![^>]* open)[^>]*>~', $html, 'The form stays closed.' );
		// The addresses of answers have an anchor of their own, which gives way to the anchor of the form.
		$this->assertMatchesRegularExpression( '~href="[^"]*easyq_edit=' . $answer->id . '#easyq-post-' . $answer->id . '"~', $html );
		$this->assertStringNotContainsString( '#easyq-post-' . $answer->id . '#', $html );

		// Without JavaScript the link opens the form, as the Answer button does.
		$_GET[ Forms::COMMENT_VAR ] = (string) $answer->id;
		$this->assertMatchesRegularExpression( '~<details [^>]*id="easyq-comment-form-' . $answer->id . '"[^>]* open[ =>]~', $page() );
		$this->assertTrue( Forms::opens_a_form(), 'The address with the open form is not indexed.' );
		unset( $_GET[ Forms::COMMENT_VAR ] );

		Options::update( 'viewing', array( 'show_c_reply_buttons' => false ) );
		$this->assertStringNotContainsString( '>Reply</a>', $page() );

		Options::update( 'viewing', array( 'show_c_reply_buttons' => true ) );
		Options::update( 'posting', array( 'comment_on_as' => false ) );
		$this->assertStringNotContainsString( '>Reply</a>', $page(), 'Without comments on answers there is nothing to reply with.' );
	}

	public function test_the_tag_field_suggests_tags_only_when_the_setting_is_on(): void {
		wp_set_current_user( (int) $this->user()->user_id );
		Block_Context::router()->set_current( new Route( 'ask' ) );

		$html = do_blocks( '<!-- wp:easyq/ask-form /-->' );
		$this->assertMatchesRegularExpression( '~<input type="text" id="easyq-ask-tags" name="tags" value="" list="easyq-ask-tags-list" autocomplete="off" data-wp-on--input="actions.suggestTags"~', $html );
		$this->assertStringContainsString( '<datalist id="easyq-ask-tags-list">', $html );

		Options::update( 'posting', array( 'do_complete_tags' => false ) );
		$html = do_blocks( '<!-- wp:easyq/ask-form /-->' );
		$this->assertStringContainsString( 'name="tags"', $html );
		$this->assertStringNotContainsString( 'list="', $html );
		$this->assertStringNotContainsString( '<datalist', $html );
	}

	public function test_terms_carry_the_class_of_their_taxonomy_as_in_core(): void {
		$category = (int) Services::categories()->create( null, 'Cooking' );
		$question = $this->ask( $this->user(), 'Terms question', 'x', array( 'pasta' ), $category );
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		$this->assertMatchesRegularExpression( '~class="[^"]*wp-block-post-terms taxonomy-easyq-tag~', do_blocks( '<!-- wp:easyq/post-tags /-->' ) );
		$this->assertMatchesRegularExpression( '~class="[^"]*wp-block-post-terms taxonomy-easyq-category~', do_blocks( '<!-- wp:easyq/post-category /-->' ) );
	}
}
