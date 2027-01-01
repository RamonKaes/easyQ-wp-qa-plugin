<?php
/**
 * Tests for the block output.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Lists;
use EasyQ\Blocks\Render\Forms;
use EasyQ\Frontend\Flash;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\Templates;
use EasyQ\Frontend\URLs;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * @covers \EasyQ\Blocks\Blocks
 * @covers \EasyQ\Blocks\Renderer
 * @covers \EasyQ\Blocks\Render
 * @covers \EasyQ\Blocks\Render\Lists_Render
 * @covers \EasyQ\Blocks\Render\Post_Fields
 * @covers \EasyQ\Blocks\Render\Forms
 * @covers \EasyQ\Blocks\Render\Widgets
 * @covers \EasyQ\Blocks\Render\Query_Resolver
 * @covers \EasyQ\Blocks\Render\Users_Render
 * @covers \EasyQ\Blocks\Enhanced_Pagination
 */
final class Blocks_Test extends Test_Case {

	/**
	 * Rule of core's comment form styles that gives text fields a border and the font of the page.
	 */
	private const COMMENT_FORM_FIELD_RULE = '/:where\(\.wp-block-post-comments-form\)?\s?textarea\)?[^{]*\{[^}]*border[^}]*#949494[^}]*font-family:\s*inherit/';

	public function set_up(): void {
		parent::set_up();
		Lists::reset();
	}

	public function tear_down(): void {
		Block_Context::router()->set_current( null );
		unset( $_GET['sort'], $_GET[ Flash::QUERY_VAR ], $_GET['easyq_edit'], $_GET['easyq_close'], $_GET['easyq_hide'] );
		parent::tear_down();
	}

	/**
	 * Renders block markup on a route.
	 *
	 * @param string     $markup Block markup.
	 * @param Route|null $route  Route of the page.
	 * @return string
	 */
	private function render( string $markup, ?Route $route = null ): string {
		Block_Context::router()->set_current( $route );
		// Each call is a page of its own.
		\EasyQ\Blocks\Render::reset_ids();

		return do_blocks( $markup );
	}

	public function test_registers_all_blocks(): void {
		$names = array_filter( array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() ), static fn ( string $name ): bool => str_starts_with( $name, 'easyq/' ) );

		$this->assertCount( 52, $names );
		$this->assertNotNull( get_block_bindings_source( 'easyq/post' ) );
	}

	public function test_blocks_have_keywords_and_an_inserter_preview_as_in_core(): void {
		$missing = array();
		foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( ! str_starts_with( $name, 'easyq/' ) ) {
				continue;
			}
			if ( array() === $type->keywords ) {
				$missing[] = "$name: keywords";
			}
			// Core leaves the preview out only on blocks that live inside another block, e.g. Post Template.
			if ( null === $type->example && null === $type->parent && null === $type->ancestor ) {
				$missing[] = "$name: example";
			}
		}

		$this->assertSame( array(), $missing );
	}


	public function test_forms_say_why_they_are_refused(): void {
		$messages = array(
			'confirm'   => 'Please confirm your email address to take part.',
			'approve'   => 'Your account must be approved by a moderator before you can take part.',
			'userblock' => 'Your account is blocked.',
			'ipblock'   => 'Posting is not possible from your IP address.',
			'limit'     => 'You have reached the limit for this hour. Please try again later.',
			'level'     => 'Sorry, you are not allowed to do that.',
		);
		foreach ( $messages as $reason => $message ) {
			$this->assertStringContainsString( $message, Forms::permission_message( $reason ), $reason );
		}

		// As a blocked user sees it on the ask form.
		$user = (int) $this->user()->user_id;
		\EasyQ\Users\User_Status::block( Actor::system(), $user );
		wp_set_current_user( $user );
		$this->assertStringContainsString( 'Your account is blocked.', $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) ) );
	}

	public function test_the_asker_can_unselect_the_selected_answer(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker, 'A question with a selected answer' );
		$answer   = $this->answer( $this->user(), $question, 'The answer that was selected.' );
		Services::post_service()->select_answer( $asker, $question, $answer->id );
		wp_set_current_user( (int) $asker->user_id );
		$definitions = ( new Templates( Block_Context::router() ) )->definitions();

		$html = $this->render( $definitions['easyq-question']['content'], new Route( 'question', $this->post( $question->id ) ) );

		$this->assertStringContainsString( 'value="unselect"', $html );
		$this->assertStringContainsString( '>Unselect<', $html );
	}

	public function test_a_category_page_lists_the_questions_of_its_category(): void {
		$category = Services::categories()->create( null, 'Gardening' );
		$this->assertIsInt( $category );
		$this->ask( $this->user(), 'A question about roses', 'Text.', array(), $category );
		$this->ask( $this->user(), 'A question about cars' );
		$definitions = ( new Templates( Block_Context::router() ) )->definitions();

		$html = $this->render( $definitions['easyq-category']['content'], new Route( 'category', Services::categories()->find( $category ) ) );

		$this->assertStringContainsString( 'A question about roses', $html );
		$this->assertStringNotContainsString( 'A question about cars', $html );
	}

	public function test_renders_the_question_page(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker, 'A question for the page', 'The <b>details</b>.' );
		$answer   = $this->answer( $this->user(), $question, 'An answer for the page.' );
		$this->answer( $this->user(), $question, 'Another answer for the page.' );
		$this->assertTrue( Services::post_service()->select_answer( $asker, $this->post( $question->id ), $answer->id ) );
		$definitions = ( new Templates( Block_Context::router() ) )->definitions();

		$html = $this->render( $definitions['easyq-question']['content'], new Route( 'question', $this->post( $question->id ) ) );

		// The count of votes stands in the middle under the button above it, not at the edge (F-320).
		$this->assertMatchesRegularExpression( '/class="(?=[^"]*wp-block-easyq-post-votes)(?=[^"]*is-content-justification-center)/', $html );

		// The question and each answer say when they were written, as their comments do (F-319).
		foreach ( array( $question->id, $answer->id ) as $id ) {
			$this->assertMatchesRegularExpression( '/id="easyq-post-' . $id . '"(?:(?!id="easyq-post-).)*<div class="wp-block-easyq-post-date[^"]*"><time datetime=/s', $html );
		}

		// Readers see which answer the asker selected, and only that one (F-318).
		$this->assertSame( 1, substr_count( $html, '<span>Best answer</span>' ) );
		$this->assertMatchesRegularExpression( '/id="easyq-post-' . $answer->id . '"(?:(?!id="easyq-post-).)*<span>Best answer<\/span>/s', $html );

		$this->assertStringContainsString( '<h1', $html );
		$this->assertStringContainsString( 'A question for the page', $html );
		$this->assertStringContainsString( 'The &lt;b&gt;details&lt;/b&gt;.', $html );
		$this->assertStringContainsString( 'An answer for the page.', $html );
		$this->assertStringContainsString( '2 answers', $html );
		$this->assertStringContainsString( 'id="easyq-post-' . $question->id . '"', $html );
		$this->assertStringContainsString( 'wp-block-post-template', $html );
	}

	public function test_the_own_profile_links_to_the_pages_of_the_user_as_in_q2a(): void {
		// As `qa_user_sub_navigation()` with `$ismyuser`: account, favorites and the inbox (F-322).
		$user    = $this->user();
		$profile = get_userdata( (int) $user->user_id );
		$this->assertInstanceOf( \WP_User::class, $profile );
		Block_Context::router()->set_current( new Route( 'user', $profile ) );
		$links = static fn (): string => do_blocks( '<!-- wp:easyq/user-navigation /-->' );
		$own   = array(
			'account'   => 'My account',
			'favorites' => 'My favorites',
			'messages'  => 'Private messages',
		);

		wp_set_current_user( (int) $user->user_id );
		foreach ( $own as $route => $label ) {
			$this->assertStringContainsString( '<a href="' . esc_url( Routes::url( $route ) ) . '">' . $label . '</a>', $links() );
		}
		$this->assertStringNotContainsString( 'Send a private message', $links() );

		// Without the inbox, no link to it.
		Options::update( 'users', array( 'show_message_history' => false ) );
		$this->assertStringNotContainsString( 'Private messages', $links() );
		$this->assertStringContainsString( 'My account', $links() );

		// Others see none of them, but may write to the user.
		Options::update( 'users', array( 'show_message_history' => true ) );
		wp_set_current_user( (int) $this->user()->user_id );
		foreach ( $own as $label ) {
			$this->assertStringNotContainsString( $label, $links() );
		}
		$this->assertStringContainsString( 'Send a private message', $links() );
	}

	public function test_hidden_questions_render_nothing_for_visitors(): void {
		$question = $this->ask( $this->user() );
		Services::post_service()->set_question_status( Actor::system(), $question, Post::STATUS_HIDDEN );

		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question -->', new Route( 'question', $this->post( $question->id ) ) );

		$this->assertSame( '', trim( $html ) );
	}

	public function test_lists_questions_with_pagination(): void {
		Options::update( 'lists', array( 'page_size_qs' => 2 ) );
		$author = $this->user();
		foreach ( array( 'First', 'Second', 'Third' ) as $word ) {
			$this->ask( $author, "$word question in the list" );
		}
		$definitions = ( new Templates( Block_Context::router() ) )->definitions();

		$html = $this->render( $definitions['easyq-questions']['content'], new Route( 'questions' ) );

		$this->assertStringContainsString( 'Third question in the list', $html );
		$this->assertStringContainsString( 'Second question in the list', $html );
		$this->assertStringNotContainsString( 'First question in the list', $html );
		$this->assertStringContainsString( 'wp-block-query-pagination', $html );
		$this->assertStringContainsString( 'easyq_page=2', $html );
		$this->assertStringContainsString( 'Recent questions', $html );
		// Each question is a compact row, as Q2A, Stack Exchange and easyq.info list them: the
		// count of votes in words without the buttons of the theme, which the question page
		// keeps (F-325, F-320 there), and a short excerpt under the title.
		$this->assertMatchesRegularExpression( '/class="[^"]*wp-block-easyq-post-votes[^"]*"[^>]*>0 votes<\/div>/', $html );
		$this->assertStringNotContainsString( 'aria-label="Vote up"', $html );
		$this->assertStringContainsString( 'wp-block-easyq-post-excerpt', $html );
	}

	public function test_start_page_lists_recent_questions_and_answers_as_in_q2a(): void {
		Options::update( 'lists', array( 'page_size_home' => 2 ) );
		$author   = $this->user();
		$answered = $this->ask( $author, 'Asked first and answered last' );
		$newest   = $this->ask( $author, 'Asked second' );
		$this->ask( $author, 'Asked last but commented on' );
		$this->answer( $this->user(), $answered );
		// Comments do not count on the start page, unlike the activity page.
		$this->comment( $this->user(), $newest, $newest );
		$definitions = ( new Templates( Block_Context::router() ) )->definitions();

		$html = $this->render( $definitions['easyq-home']['content'], new Route( 'home' ) );

		$this->assertStringContainsString( '>Recent questions and answers</h1>', $html );
		$this->assertStringNotContainsString( 'wp-block-easyq-sort-navigation', $html );
		// Newest event first, one item per question, as many as `page_size_home`, without further pages.
		$this->assertLessThan( (int) strpos( $html, 'Asked last but commented on' ), (int) strpos( $html, 'Asked first and answered last' ) );
		$this->assertStringContainsString( 'Asked last but commented on', $html );
		$this->assertStringNotContainsString( 'Asked second', $html );
		$this->assertSame( 1, substr_count( $html, 'Asked first and answered last' ) );
		$this->assertStringNotContainsString( 'wp-block-query-pagination', $html );

		$activity = $this->render( $definitions['easyq-activity']['content'], new Route( 'activity' ) );
		$this->assertStringContainsString( 'Asked second', $activity, 'The activity page counts the comment.' );
	}

	public function test_questions_page_has_the_titles_of_q2a(): void {
		$titles = array(
			''        => 'Recent questions',
			'hot'     => 'Hot questions',
			'votes'   => 'Highest voted questions',
			'answers' => 'Most answered questions',
			'views'   => 'Most viewed questions',
		);
		foreach ( $titles as $sort => $title ) {
			$_GET['sort'] = $sort;
			$this->assertStringContainsString( ">$title</h1>", $this->render( '<!-- wp:easyq/page-title /-->', new Route( 'questions' ) ), $sort );
		}
	}

	public function test_shows_a_message_for_empty_lists(): void {
		$html = $this->render( '<!-- wp:easyq/question-query {"queryId":7,"query":{"inherit":true}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- wp:easyq/query-no-results /--><!-- /wp:easyq/question-query -->', new Route( 'home' ) );

		$this->assertStringContainsString( 'No questions found.', $html );
	}

	public function test_lists_follow_the_sort_parameter(): void {
		$author = $this->user();
		$low    = $this->ask( $author, 'Question with few votes' );
		$high   = $this->ask( $author, 'Question with many votes' );
		Services::votes()->vote( $this->user(), $low, 1 );
		$_GET['sort'] = 'votes';

		$html = $this->render( '<!-- wp:easyq/question-query {"queryId":3,"query":{"inherit":true}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- /wp:easyq/question-query -->', new Route( 'questions' ) );

		$this->assertLessThan( strpos( $html, 'many votes' ), strpos( $html, 'few votes' ) );
		$this->assertNotFalse( strpos( $html, (string) $high->title ) );
	}

	public function test_fixed_queries_ignore_the_page(): void {
		$tagged = $this->ask( $this->user(), 'Question tagged for the block', 'x', array( 'fixed' ) );
		$this->ask( $this->user(), 'Question without the tag' );

		$html = $this->render( '<!-- wp:easyq/question-query {"queryId":4,"query":{"inherit":false,"tag":"fixed"}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- /wp:easyq/question-query -->', new Route( 'home' ) );

		$this->assertStringContainsString( (string) $tagged->title, $html );
		$this->assertStringNotContainsString( 'without the tag', $html );
	}

	public function test_vote_buttons_and_interactivity(): void {
		$question = $this->ask( $this->user() );
		wp_set_current_user( (int) $this->user()->user_id );

		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-votes /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );

		$this->assertStringContainsString( 'data-wp-interactive="easyq"', $html );
		$this->assertStringContainsString( 'aria-label="Vote up"', $html );
		$this->assertStringContainsString( 'name="easyq_form" value="vote"', $html );
	}

	/**
	 * Counts the buttons that are not inside a buttons block. The submit field of a form is left
	 * out, as the core comment form block renders it as `p.form-submit.wp-block-button` on its own.
	 *
	 * @param string $html Rendered HTML.
	 * @return int
	 */
	private function loose_buttons( string $html ): int {
		$document = new \DOMDocument();
		$document->loadHTML( '<!DOCTYPE html><meta charset="utf-8">' . $html, LIBXML_NOERROR );
		$has = static fn ( string $name ): string => "contains(concat(' ', normalize-space(@class), ' '), ' $name ')";

		return (int) ( new \DOMXPath( $document ) )->evaluate( 'count(//*[' . $has( 'wp-block-button' ) . '][not(' . $has( 'form-submit' ) . ')][not(ancestor::*[' . $has( 'wp-block-buttons' ) . '])])' );
	}

	public function test_buttons_sit_in_a_buttons_block_as_in_core(): void {
		$question = $this->ask( $this->user() );
		$this->answer( $this->user(), $question );
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );

		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-votes /--><!-- wp:easyq/post-actions /--><!-- wp:easyq/answer-form /--><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-votes /--><!-- wp:easyq/post-actions /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->', new Route( 'question', $question ) );

		// The votes and actions of the question and its answer.
		$this->assertSame( 2, substr_count( $html, 'aria-label="Vote up"' ) );
		$this->assertSame( 2, substr_count( $html, '">Hide</a>' ) );
		$this->assertSame( 0, $this->loose_buttons( $html ) );
		// The check finds a button outside a buttons block.
		$this->assertSame( 1, $this->loose_buttons( '<div class="wp-block-group"><form class="wp-block-button is-style-outline"><button class="wp-block-button__link">▲</button></form></div>' ) );
	}

	public function test_post_actions_follow_the_permissions(): void {
		$question = $this->ask( $this->user() );
		$markup   = '<!-- wp:easyq/question --><!-- wp:easyq/post-actions /--><!-- /wp:easyq/question -->';

		$this->assertStringNotContainsString( '>Hide<', $this->render( $markup, new Route( 'question', $question ) ) );

		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$html = $this->render( $markup, new Route( 'question', $question ) );

		// Hiding the post of someone else opens the page in the state `hide`, which asks for the reason (F-496).
		$this->assertStringNotContainsString( 'value="hide"', $html );
		$this->assertMatchesRegularExpression( '/rel="nofollow" href="[^"]*easyq_hide=' . $question->id . '#easyq-hide-' . $question->id . '">Hide<\/a>/', $html );
		$this->assertStringContainsString( 'easyq_edit=' . $question->id, $html );
		// Closing opens the question page in the state `close`, as in Question2Answer.
		$this->assertStringContainsString( 'easyq_close=' . $question->id . '#easyq-close-' . $question->id . '">Close</a>', $html );
		// Links that open a form in place are `nofollow`, like core's reply links of comments.
		$this->assertMatchesRegularExpression( '/rel="nofollow" href="[^"]*easyq_edit=' . $question->id . '[^"]*">Edit<\/a>/', $html );
		$this->assertMatchesRegularExpression( '/rel="nofollow" href="[^"]*easyq_close=' . $question->id . '[^"]*">Close<\/a>/', $html );
		$this->assertStringNotContainsString( 'name="note"', $html );
	}

	public function test_close_form_appears_below_the_question_when_requested(): void {
		$question = $this->ask( $this->user(), 'Question to close', 'The question text.' );
		$markup   = '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- /wp:easyq/question -->';
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );

		$this->assertStringNotContainsString( 'name="note"', $this->render( $markup, new Route( 'question', $question ) ) );

		// The request address as in the browser; the cancel link is built from it.
		$this->go_to( add_query_arg( 'easyq_close', $question->id, URLs::question( $question ) ) );
		$this->assertTrue( Forms::closing( $question ) );
		$html   = $this->render( $markup, new Route( 'question', $question ) );
		$cancel = $this->cancel_link( $html );

		$this->assertStringContainsString( 'The question text.', $html );
		$this->assertLessThan( (int) strpos( $html, 'id="easyq-close-' . $question->id . '"' ), (int) strpos( $html, 'The question text.' ) );
		$this->assertStringContainsString( '<h2 id="easyq-close-' . $question->id . '-title">Close this question</h2>', $html );
		$this->assertStringContainsString( 'name="easyq_action" value="close"', $html );
		$this->assertStringContainsString( 'name="note"', $html );
		$this->assertStringContainsString( 'name="duplicate_of"', $html );
		$this->assertStringContainsString( '>Close question</button>', $html );
		$this->assertStringContainsString( (string) wp_parse_url( URLs::question( $question ), PHP_URL_PATH ), $cancel );
		$this->assertStringNotContainsString( 'easyq_close=', $cancel );
		// Back to the question, as core's link to cancel a reply goes back to the comment form.
		$this->assertStringEndsWith( '#easyq-post-' . $question->id, $cancel );

		// Not for users who may not close it, and not for another question.
		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertStringNotContainsString( 'name="note"', $this->render( $markup, new Route( 'question', $question ) ) );
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$_GET['easyq_close'] = (string) ( $question->id + 1 );
		$this->assertStringNotContainsString( 'name="note"', $this->render( $markup, new Route( 'question', $question ) ) );
	}

	public function test_hiding_the_post_of_someone_else_asks_for_the_reason_below_the_post(): void {
		$author   = $this->user();
		$question = $this->ask( $author, 'Question to hide', 'The question text.' );
		$markup   = '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- wp:easyq/post-actions /--><!-- /wp:easyq/question -->';
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );

		$this->assertStringNotContainsString( 'name="reason"', $this->render( $markup, new Route( 'question', $question ) ) );

		$this->go_to( add_query_arg( 'easyq_hide', $question->id, URLs::question( $question ) ) );
		$this->assertTrue( Forms::hiding( $question ) );
		$this->assertTrue( Forms::opens_a_form() );
		$html   = $this->render( $markup, new Route( 'question', $question ) );
		$cancel = $this->cancel_link( $html );

		$this->assertLessThan( (int) strpos( $html, 'id="easyq-hide-' . $question->id . '"' ), (int) strpos( $html, 'The question text.' ) );
		$this->assertStringContainsString( '<h2 id="easyq-hide-' . $question->id . '-title">Hide Post</h2>', $html );
		$this->assertStringContainsString( 'name="easyq_action" value="hide"', $html );
		$this->assertSame( 1, preg_match( '/<textarea[^>]*name="reason"[^>]*>/', $html, $field ) );
		$this->assertStringContainsString( 'maxlength="' . \EasyQ\Posts\Post_Service::MAX_REASON_LENGTH . '"', $field[0] );
		$this->assertStringNotContainsString( 'required', $field[0] );
		// The hint belongs to the field and follows the setting.
		$this->assertSame( 1, preg_match( '/aria-describedby="([^"]+)"/', $field[0], $described ) );
		$this->assertMatchesRegularExpression( '/id="' . preg_quote( $described[1], '/' ) . '"[^>]*>Optional\. The author is told the reason by email and sees it on the post\./', $html );
		Options::update( 'emails', array( 'notify_author_hidden' => false ) );
		$this->assertStringContainsString( 'Optional. The author sees the reason on the post.', $this->render( $markup, new Route( 'question', $question ) ) );
		$this->assertStringContainsString( '>Hide Post</button>', $html );
		$this->assertStringNotContainsString( 'easyq_hide=', $cancel );
		$this->assertStringEndsWith( '#easyq-post-' . $question->id, $cancel );

		// Not for another post, not for a user who may not hide it, and not for the author:
		// nobody is told about what they hid themselves, so their button hides at once.
		$_GET['easyq_hide'] = (string) ( $question->id + 1 );
		$this->assertStringNotContainsString( 'name="reason"', $this->render( $markup, new Route( 'question', $question ) ) );
		$_GET['easyq_hide'] = (string) $question->id;
		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertStringNotContainsString( 'name="reason"', $this->render( $markup, new Route( 'question', $question ) ) );
		wp_set_current_user( (int) $author->user_id );
		$own = $this->render( $markup, new Route( 'question', $question ) );
		$this->assertStringNotContainsString( 'name="reason"', $own );
		$this->assertStringContainsString( 'value="hide"', $own );
		$this->assertStringNotContainsString( '>Hide</a>', $own );
	}

	public function test_a_post_without_an_account_asks_everyone_but_the_visitor_who_wrote_it(): void {
		$name = \EasyQ\Util\Cookies::name( \EasyQ\Users\Visitor_Cookie::NAME );
		wp_set_current_user( 0 );
		$cookie   = \EasyQ\Users\Visitor_Cookie::ensure( new Actor() );
		$kept     = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ?? '' ) );
		$question = $this->ask( new Actor( null, $cookie ) );
		$this->assertNull( $question->user_id );

		// The visitor who wrote it, known by the cookie, is the author.
		$this->assertFalse( Forms::asks_for_reason( $question ) );

		// Another visitor is not, and neither is a moderator, whose button asks.
		unset( $_COOKIE[ $name ] );
		$this->assertTrue( Forms::asks_for_reason( $question ) );
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertTrue( Forms::asks_for_reason( $question ) );
		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-actions /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );
		$this->assertMatchesRegularExpression( '/easyq_hide=' . $question->id . '#easyq-hide-' . $question->id . '">Hide<\/a>/', $html );

		// A moderator who wrote it as a visitor before, with the cookie still there, has an account
		// the post does not belong to; the cookie decides for a post without an account.
		$_COOKIE[ $name ] = $kept;
		$this->assertFalse( Forms::asks_for_reason( $question ) );
		unset( $_COOKIE[ $name ] );
	}

	public function test_rejecting_a_waiting_post_asks_for_the_reason_too(): void {
		$question = $this->ask( $this->user(), 'Question to reject', 'The question text.', queued: true );
		$this->assertTrue( $question->is_queued() );
		$markup = '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- wp:easyq/post-actions /--><!-- /wp:easyq/question -->';
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );

		$html = $this->render( $markup, new Route( 'question', $question ) );
		$this->assertStringContainsString( 'value="approve"', $html );
		$this->assertStringNotContainsString( 'value="reject"', $html );
		$this->assertMatchesRegularExpression( '/easyq_hide=' . $question->id . '#easyq-hide-' . $question->id . '">Reject<\/a>/', $html );

		$_GET['easyq_hide'] = (string) $question->id;
		$html               = $this->render( $markup, new Route( 'question', $question ) );
		$this->assertStringContainsString( '<h2 id="easyq-hide-' . $question->id . '-title">Reject Post</h2>', $html );
		$this->assertStringContainsString( 'name="easyq_action" value="reject"', $html );
	}

	/**
	 * Returns the address of the cancel link of a form.
	 *
	 * @param string $html Rendered HTML.
	 * @return string
	 */
	private function cancel_link( string $html ): string {
		$this->assertSame( 1, preg_match( '/<a href="([^"]*)">Cancel<\/a>/', $html, $match ) );

		return html_entity_decode( $match[1] );
	}

	public function test_edit_form_replaces_the_content_for_editors(): void {
		$author             = $this->user();
		$question           = $this->ask( $author );
		$_GET['easyq_edit'] = (string) $question->id;

		$markup = '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- /wp:easyq/question -->';
		$this->assertStringNotContainsString( 'name="easyq_form" value="edit"', $this->render( $markup, new Route( 'question', $question ) ) );

		wp_set_current_user( (int) $author->user_id );
		$html = $this->render( $markup, new Route( 'question', $question ) );
		$this->assertStringContainsString( 'name="easyq_form" value="edit"', $html );
		$this->assertStringEndsWith( '#easyq-post-' . $question->id, $this->cancel_link( $html ) );
	}

	public function test_after_a_failure_each_form_shows_what_was_typed_for_its_own_post(): void {
		$author   = $this->user();
		$question = $this->ask( $author, 'Question with forms', 'The question text.' );
		$answer   = $this->answer( $this->user(), $question );
		// Comments on questions too, so that the page has two comment forms.
		Options::update( 'posting', array( 'comment_on_qs' => true ) );
		$markup = '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- wp:easyq/comment-form /--><!-- /wp:easyq/question --><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-content /--><!-- wp:easyq/comment-form /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list -->';
		wp_set_current_user( (int) $this->user()->user_id );

		Flash::keep( 'Please check the form.', 'comment', $answer->id, array( 'content' => 'The comment is too short.' ), array( 'content' => 'Typed below the answer' ) );
		$html = $this->render( $markup, new Route( 'question', $question ) );

		$this->assertStringContainsString( 'id="easyq-comment-form-' . $question->id . '"', $html );
		$this->assertSame( 1, substr_count( $html, 'Typed below the answer' ), 'Only the form of the answer shows the comment.' );
		$this->assertStringContainsString( '>Typed below the answer</textarea>', $html );
		$this->assertMatchesRegularExpression( '/<details[^>]*id="easyq-comment-form-' . $answer->id . '"[^>]* open[ >]/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<details[^>]*id="easyq-comment-form-' . $question->id . '"[^>]* open[ >]/', $html );
		$this->assertSame( 1, substr_count( $html, 'The comment is too short.' ) );
		$this->assertSame( 1, substr_count( $html, 'Please check the form.' ) );

		// A field the user emptied stays empty.
		wp_set_current_user( (int) $author->user_id );
		$_GET['easyq_edit'] = (string) $question->id;
		Flash::keep(
			'Please check the form.',
			'edit',
			$question->id,
			array( 'title' => 'The title is too short.' ),
			array(
				'title'   => 'Typed title',
				'content' => '',
			)
		);
		$html = $this->render( $markup, new Route( 'question', $question ) );
		$this->assertStringContainsString( 'name="title" value="Typed title"', $html );
		$this->assertStringContainsString( 'name="content" cols="45" rows="8"></textarea>', $html );
		unset( $_GET['easyq_edit'] );

		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->go_to( add_query_arg( 'easyq_close', $question->id, URLs::question( $question ) ) );
		Flash::keep( 'Please check the form.', 'action', $question->id, array(), array( 'note' => 'Typed reason for closing' ) );
		$this->assertStringContainsString( '>Typed reason for closing</textarea>', $this->render( $markup, new Route( 'question', $question ) ) );
	}

	public function test_the_sentences_around_links_are_translated_whole(): void {
		// A translation of each sentence as one string, as a translator sees it.
		$german = static fn ( string $translation, string $text ): string => match ( $text ) {
			'<a href="%1$s">Log in</a> or <a href="%2$s">register</a> to take part.' => '<a href="%1$s">Melde dich an</a> oder <a href="%2$s">registriere dich</a>, um mitzumachen.',
			'<a href="%s">Log in</a> to take part.' => '<a href="%s">Melde dich an</a>, um mitzumachen.',
			'Posting without an account stores a cookie in your browser, so you can edit your post later. See the <a href="%s">privacy policy</a>.' => 'Ohne Konto speichert der Beitrag ein Cookie. Siehe die <a href="%s">Datenschutzerklärung</a>.',
			default => $translation,
		};
		add_filter( 'gettext', $german, 10, 2 );

		// On a network core reads `users_can_register` from the network setting `registration`.
		update_option( 'users_can_register', 1 );
		if ( is_multisite() ) {
			update_site_option( 'registration', 'user' );
		}
		$this->assertStringContainsString( '">Melde dich an</a> oder <a href="' . esc_url( wp_registration_url() ) . '">registriere dich</a>, um mitzumachen.', Forms::permission_message( 'login' ) );
		update_option( 'users_can_register', 0 );
		if ( is_multisite() ) {
			update_site_option( 'registration', 'none' );
		}
		$this->assertStringContainsString( '">Melde dich an</a>, um mitzumachen.</p>', Forms::permission_message( 'login' ) );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $page );
		Options::update( 'permissions', array( 'permit_post_q' => \EasyQ\Users\Permits::ALL ) );
		$html = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		remove_filter( 'gettext', $german, 10 );

		$this->assertStringContainsString( 'Siehe die <a href="' . esc_url( (string) get_permalink( $page ) ) . '">Datenschutzerklärung</a>.', $html );
	}

	public function test_required_fields_carry_the_marker_of_the_core_comment_form(): void {
		wp_set_current_user( (int) $this->user()->user_id );
		Services::categories()->create( null, 'Software' );
		$html = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );

		$this->assertStringContainsString( 'Your question in one sentence ' . wp_required_field_indicator() . '</label>', $html );
		$this->assertStringContainsString( '<p class="comment-notes">' . wp_required_field_message() . '</p>', $html );
		$this->assertStringNotContainsString( 'More information for the question ' . wp_required_field_indicator(), $html );

		// Every required field says so in its label, the select of the category too (F-317), in
		// every form with fields: ask, comment, answer, account, edit and close.
		$question = $this->ask( $this->user() );
		Options::update( 'posting', array( 'comment_on_qs' => true ) );
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$html .= $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-actions /--><!-- wp:easyq/comment-form /--><!-- wp:easyq/answer-form /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) )
			. do_blocks( '<!-- wp:easyq/account /-->' );
		foreach ( array( 'easyq_edit', 'easyq_close' ) as $arg ) {
			$_GET[ $arg ] = (string) $question->id;
			$html        .= $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );
			unset( $_GET[ $arg ] );
		}
		$this->assertCount( 6, $this->field_forms( $html ) );
		$this->assertSame( array(), self::required_without_marker( $html ) );
		$this->assertSame( array( 'x' ), self::required_without_marker( '<p><label for="x">X</label><select id="x" required></select></p>' ) );
	}

	/**
	 * Returns the IDs of required fields whose label lacks the marker of the core comment form.
	 *
	 * @param string $html Rendered HTML.
	 * @return list<string>
	 */
	private static function required_without_marker( string $html ): array {
		$document = new \DOMDocument();
		$document->loadHTML( '<!DOCTYPE html><meta charset="utf-8">' . $html, LIBXML_NOERROR );
		$xpath   = new \DOMXPath( $document );
		$missing = array();
		$fields  = $xpath->query( '//*[@required]' );
		self::assertInstanceOf( \DOMNodeList::class, $fields );
		foreach ( $fields as $field ) {
			self::assertInstanceOf( \DOMElement::class, $field );
			$id     = $field->getAttribute( 'id' );
			$labels = $xpath->query( '//label[@for="' . $id . '"]//span[@class="required"]' );
			if ( false === $labels || 0 === $labels->length ) {
				$missing[] = $id;
			}
		}

		return $missing;
	}

	public function test_the_ask_form_takes_the_title_of_the_ask_box_as_typed(): void {
		wp_set_current_user( (int) $this->user()->user_id );
		// As a title is stored (F-262): `%ab`, `<div>` and quotes stay, escaped on output; a quote
		// that reached the attribute raw would end it (F-274).
		$_GET['title'] = wp_slash( "Why does <div> collapse at 100%ab, \" autofocus onfocus=\"alert(1)?\n" );
		$html          = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		unset( $_GET['title'] );

		$this->assertStringContainsString( 'value="Why does &lt;div&gt; collapse at 100%ab, &quot; autofocus onfocus=&quot;alert(1)?"', $html );
		$this->assertStringNotContainsString( ' onfocus="', $html );
	}

	public function test_the_fields_of_a_guest_are_filled_by_the_browser_as_core_fills_them(): void {
		Options::update( 'permissions', array( 'permit_post_q' => \EasyQ\Users\Permits::ALL ) );
		Options::update( 'posting', array( 'allow_anonymous_naming' => true ) );
		$html = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );

		// As `comment_form()` (WCAG 1.3.5, F-266).
		$this->assertMatchesRegularExpression( '/<input type="email"[^>]* name="email"[^>]* autocomplete="email"/', $html );
		$this->assertMatchesRegularExpression( '/<input type="text"[^>]* name="easyq_author"[^>]* autocomplete="name"/', $html );
	}

	public function test_forms_ask_visitors_to_log_in(): void {
		$question = $this->ask( $this->user() );

		$this->assertStringContainsString( 'Log in', $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) ) );
		$this->assertStringContainsString( 'Log in', $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) ) );

		wp_set_current_user( (int) $this->user()->user_id );
		$html = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertStringContainsString( 'name="title"', $html );
		$this->assertStringContainsString( 'name="tags"', $html );
	}

	public function test_breadcrumbs_follow_core_breadcrumbs(): void {
		$parent = Services::categories()->create( null, 'Software' );
		$this->assertIsInt( $parent );
		$child = Services::categories()->create( $parent, 'Themes' );
		$this->assertIsInt( $child );
		$question = $this->ask( $this->user(), 'Which theme fits a <shop>?', 'Text.', array(), $child );

		// Core has core/breadcrumbs and its style from WordPress 7.0; the CI also runs 6.7.
		$core_breadcrumbs = wp_style_is( 'wp-block-breadcrumbs', 'registered' );
		$this->assertSame( version_compare( get_bloginfo( 'version' ), '7.0', '>=' ), $core_breadcrumbs );
		$category = Services::categories()->find( $child );
		$this->assertNotNull( $category );

		if ( ! $core_breadcrumbs ) {
			$html = $this->render( '<!-- wp:easyq/breadcrumbs /-->', new Route( 'category', $category ) );
			$this->assertStringContainsString( '>Software</a> <span aria-hidden="true">/</span> <span aria-current="page">Themes</span></p></nav>', $html );
		} else {
			// As wp-includes/blocks/breadcrumbs.php: a list in a labelled navigation, the current page last.
			$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/breadcrumbs /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );
			$this->assertMatchesRegularExpression( '/<nav [^>]*class="[^"]*wp-block-breadcrumbs[^"]*"[^>]*aria-label="Breadcrumbs"[^>]*><ol>/', $html );
			$this->assertSame( 4, substr_count( $html, '<li>' ) );
			$this->assertStringContainsString( '<li><span aria-current="page">Which theme fits a &lt;shop&gt;?</span></li></ol>', $html );
			$this->assertStringContainsString( '>Themes</a></li>', $html );
			$this->assertStringNotContainsString( '›', $html, 'The separator comes from the style, so it follows the direction of the text.' );
			$this->assertTrue( wp_style_is( 'wp-block-breadcrumbs', 'enqueued' ) );

			// On a category page the category is the current page.
			$html = $this->render( '<!-- wp:easyq/breadcrumbs /-->', new Route( 'category', $category ) );
			$this->assertStringContainsString( '<li><span aria-current="page">Themes</span></li></ol>', $html );
			$this->assertSame( 3, substr_count( $html, '<li>' ) );
		}

		// A long title is shortened: its heading follows in full, and a long word must fit 320 pixels.
		$long = $this->ask( $this->user(), 'Donaudampfschifffahrtsgesellschaftskapitaensmuetzen' );
		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/breadcrumbs /--><!-- /wp:easyq/question -->', new Route( 'question', $long ) );
		$this->assertStringContainsString( '<span aria-current="page">Donaudampfschifffahrtsgesells…</span>', $html );

		// Before WordPress 7.0 core has no style for the list, and easyQ registers none of its
		// own, neither under the handle of core nor under any other (README: no stylesheet).
		$core = wp_styles()->registered['wp-block-breadcrumbs'] ?? null;
		wp_deregister_style( 'wp-block-breadcrumbs' );
		$handles = array_keys( wp_styles()->registered );
		try {
			$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/breadcrumbs /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );
			$this->assertSame( $handles, array_keys( wp_styles()->registered ) );
			$this->assertFalse( wp_style_is( 'wp-block-breadcrumbs', 'registered' ) );
			$this->assertMatchesRegularExpression( '/<nav [^>]*class="[^"]*wp-block-breadcrumbs[^"]*"[^>]*aria-label="Breadcrumbs"[^>]*><p>/', $html );
			$this->assertStringNotContainsString( '<ol>', $html, 'A list without the style of core shows as a numbered column.' );
			// Core's default separator, which reads the same in both directions, hidden as its pseudo-element is.
			$this->assertSame( 3, substr_count( $html, ' <span aria-hidden="true">/</span> ' ) );
			$this->assertStringContainsString( '>Themes</a> <span aria-hidden="true">/</span> <span aria-current="page">Which theme fits a &lt;shop&gt;?</span></p></nav>', $html );
		} finally {
			if ( $core instanceof \_WP_Dependency ) {
				wp_styles()->registered['wp-block-breadcrumbs'] = $core;
			}
		}
	}

	/**
	 * The options of the core counterparts, as their render functions apply them (F-432):
	 * wp-includes/blocks/breadcrumbs.php, post-author.php, post-date.php, post-excerpt.php,
	 * query-title.php.
	 */
	public function test_blocks_offer_the_options_of_their_core_counterparts(): void {
		$parent = Services::categories()->create( null, 'Software' );
		$this->assertIsInt( $parent );
		$author = $this->user();
		wp_update_user(
			array(
				'ID'          => (int) $author->user_id,
				// Core keeps the bio as filtered HTML (`pre_user_description`); easyQ prints it as text.
				'description' => "Writes themes & plugins.\nAnd more.",
			)
		);
		$question = $this->ask( $author, 'Which theme fits a shop?', 'A shop needs a theme that shows products well and loads fast.', array( 'themes' ), $parent );
		$category = Services::categories()->find( $parent );
		$this->assertNotNull( $category );
		$in_question = static fn ( string $block ): string => '<!-- wp:easyq/question -->' . $block . '<!-- /wp:easyq/question -->';
		$core        = wp_style_is( 'wp-block-breadcrumbs', 'registered' );

		// Breadcrumbs: the separator, without the home item, without the current page.
		$html = $this->render( $in_question( '<!-- wp:easyq/breadcrumbs {"separator":"›"} /-->' ), new Route( 'question', $question ) );
		$this->assertStringContainsString( $core ? '--separator: &quot;›&quot;' : '<span aria-hidden="true">›</span>', $html );
		$html = $this->render( $in_question( '<!-- wp:easyq/breadcrumbs {"showHomeItem":false} /-->' ), new Route( 'question', $question ) );
		$this->assertStringNotContainsString( '>Questions</a>', $html );
		$this->assertStringContainsString( '>Software</a>', $html );
		$html = $this->render( $in_question( '<!-- wp:easyq/breadcrumbs {"showCurrentItem":false} /-->' ), new Route( 'question', $question ) );
		$this->assertStringNotContainsString( 'aria-current', $html );
		$this->assertStringNotContainsString( 'Which theme fits a shop?', $html );
		$this->assertStringContainsString( '>Software</a>', $html, 'The parent of the current page stays a link.' );
		// The Q&A home alone is shown only on request, as core's `showOnHomePage`.
		$this->assertSame( '', $this->render( '<!-- wp:easyq/breadcrumbs /-->', new Route( 'home' ) ) );
		$this->assertStringContainsString( '<span aria-current="page">Questions</span>', $this->render( '<!-- wp:easyq/breadcrumbs {"showOnHomePage":true} /-->', new Route( 'home' ) ) );
		// Without the home item the home page has no item left, and core's block renders nothing then.
		$this->assertSame( '', $this->render( '<!-- wp:easyq/breadcrumbs {"showOnHomePage":true,"showHomeItem":false} /-->', new Route( 'home' ) ) );

		// Post Author: byline, bio, link target and alignment; the byline loses directives.
		$html = $this->render_for_post(
			'easyq/post-author',
			$question->id,
			array(),
			array(
				'byline'     => 'Asked by <em data-wp-on--click="actions.vote">us</em>',
				'showBio'    => true,
				'linkTarget' => '_blank',
				'textAlign'  => 'center',
			)
		);
		$this->assertMatchesRegularExpression( '/<p class="wp-block-post-author__byline">Asked by <em\s*>us<\/em><\/p>/', $html );
		$this->assertStringContainsString( '<p class="wp-block-post-author__bio">Writes themes &amp; plugins.<br />' . "\n" . 'And more.</p>', $html );
		$this->assertMatchesRegularExpression( '/<a href="[^"]+" target="_blank">/', $html );
		$this->assertStringContainsString( 'has-text-align-center', $html );
		$plain = $this->render_for_post( 'easyq/post-author', $question->id );
		$this->assertStringNotContainsString( 'wp-block-post-author__', $plain );
		$this->assertStringNotContainsString( 'target=', $plain );

		// Post Date: `isLink` links the date to the post.
		$this->assertMatchesRegularExpression( '/<a href="' . preg_quote( esc_url( URLs::post( $question ) ), '/' ) . '"><time /', $this->render_for_post( 'easyq/post-date', $question->id, array(), array( 'isLink' => true ) ) );
		$this->assertStringNotContainsString( '<a ', $this->render_for_post( 'easyq/post-date', $question->id ) );

		// Post Excerpt: the link with `moreText`, on its own line or after the excerpt.
		$more = '<a class="wp-block-post-excerpt__more-link" href="' . esc_url( URLs::post( $question ) ) . '">Read on</a>';
		$html = $this->render_for_post( 'easyq/post-excerpt', $question->id, array(), array( 'moreText' => 'Read on' ) );
		$this->assertStringContainsString( '</p><p class="wp-block-post-excerpt__more-text">' . $more . '</p></div>', $html );
		$html = $this->render_for_post(
			'easyq/post-excerpt',
			$question->id,
			array(),
			array(
				'moreText'          => 'Read on',
				'showMoreOnNewLine' => false,
			)
		);
		$this->assertStringContainsString( 'loads fast. ' . $more . '</p></div>', $html );

		// Page title: without the kind of list, and the search without its terms.
		$this->assertStringContainsString( '>Questions tagged “themes”</h1>', $this->render( '<!-- wp:easyq/page-title /-->', new Route( 'tag', 'themes' ) ) );
		$this->assertStringContainsString( '>themes</h1>', $this->render( '<!-- wp:easyq/page-title {"showPrefix":false} /-->', new Route( 'tag', 'themes' ) ) );
		$this->assertStringContainsString( '>Software</h1>', $this->render( '<!-- wp:easyq/page-title {"showPrefix":false} /-->', new Route( 'activity', $category ) ) );
		$this->assertStringContainsString( '>' . esc_html( get_userdata( (int) $author->user_id )->display_name ) . '</h1>', $this->render( '<!-- wp:easyq/page-title {"showPrefix":false} /-->', new Route( 'user', get_userdata( (int) $author->user_id ), 'questions' ) ) );
		$_GET['q'] = 'theme';
		$this->assertStringContainsString( '>Results for “theme”</h1>', $this->render( '<!-- wp:easyq/page-title /-->', new Route( 'search' ) ) );
		$this->assertStringContainsString( '>Search</h1>', $this->render( '<!-- wp:easyq/page-title {"showSearchTerm":false} /-->', new Route( 'search' ) ) );
	}

	public function test_containers_offer_the_elements_of_their_core_counterparts(): void {
		$author   = $this->user();
		$question = $this->ask( $author, 'Which element wraps a question?' );
		$answer   = $this->answer( $this->user(), $question );
		$this->comment( $this->user(), $question, $answer );
		$route       = new Route( 'question', $question );
		$element     = static function ( string $html, string $class_name ): string {
			preg_match( '/<([a-z]+)\b[^>]*class="[^"]*\b' . preg_quote( $class_name, '/' ) . '\b/', $html, $match );

			return $match[1] ?? '';
		};
		$in_question = static fn ( string $inner, string $attrs = '' ): string => '<!-- wp:easyq/question ' . $attrs . ' -->' . $inner . '<!-- /wp:easyq/question -->';

		// Each keeps its element without a choice, takes one core offers, and ignores any other.
		$this->assertSame( 'article', $element( $this->render( $in_question( '<!-- wp:easyq/post-title /-->' ), $route ), 'wp-block-easyq-question' ) );
		$this->assertSame( 'section', $element( $this->render( $in_question( '<!-- wp:easyq/post-title /-->', '{"tagName":"section"}' ), $route ), 'wp-block-easyq-question' ) );
		$this->assertSame( 'article', $element( $this->render( $in_question( '<!-- wp:easyq/post-title /-->', '{"tagName":"script"}' ), $route ), 'wp-block-easyq-question' ) );
		$this->assertSame( 'div', $element( $this->render( $in_question( '<!-- wp:easyq/post-content /-->' ), $route ), 'wp-block-easyq-post-content' ) );
		$this->assertSame( 'main', $element( $this->render( $in_question( '<!-- wp:easyq/post-content {"tagName":"main"} /-->' ), $route ), 'wp-block-easyq-post-content' ) );
		$list = '<!-- wp:easyq/answer-list %s --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-content /--><!-- wp:easyq/comment-list %s --><!-- wp:easyq/comment-template --><!-- wp:easyq/post-content /--><!-- /wp:easyq/comment-template --><!-- /wp:easyq/comment-list --><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list -->';
		$html = $this->render( $in_question( sprintf( $list, '', '' ) ), $route );
		$this->assertSame( 'section', $element( $html, 'wp-block-easyq-answer-list' ) );
		$this->assertSame( 'div', $element( $html, 'wp-block-easyq-comment-list' ) );
		$html = $this->render( $in_question( sprintf( $list, '{"tagName":"aside"}', '{"tagName":"section"}' ) ), $route );
		$this->assertSame( 'aside', $element( $html, 'wp-block-easyq-answer-list' ) );
		$this->assertSame( 'section', $element( $html, 'wp-block-easyq-comment-list' ) );
		$this->assertStringContainsString( '</aside>', $html );

		$user = get_userdata( (int) $author->user_id );
		$this->assertInstanceOf( \WP_User::class, $user );
		$profile = new Route( 'user', $user );
		$this->assertSame( 'div', $element( $this->render( '<!-- wp:easyq/user --><!-- wp:easyq/user-name /--><!-- /wp:easyq/user -->', $profile ), 'wp-block-easyq-user' ) );
		$this->assertSame( 'header', $element( $this->render( '<!-- wp:easyq/user {"tagName":"header"} --><!-- wp:easyq/user-name /--><!-- /wp:easyq/user -->', $profile ), 'wp-block-easyq-user' ) );

		$query = '<!-- wp:easyq/question-query %s --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- /wp:easyq/question-query -->';
		$this->assertSame( 'div', $element( $this->render( sprintf( $query, '' ), new Route( 'questions' ) ), 'wp-block-easyq-question-query' ) );
		$this->assertSame( 'main', $element( $this->render( sprintf( $query, '{"tagName":"main"}' ), new Route( 'questions' ) ), 'wp-block-easyq-question-query' ) );
		$users = '<!-- wp:easyq/user-query %s --><!-- wp:easyq/user-template --><!-- wp:easyq/user-name /--><!-- /wp:easyq/user-template --><!-- /wp:easyq/user-query -->';
		$this->assertSame( 'div', $element( $this->render( sprintf( $users, '' ), new Route( 'users' ) ), 'wp-block-easyq-user-query' ) );
		$this->assertSame( 'aside', $element( $this->render( sprintf( $users, '{"tagName":"aside"}' ), new Route( 'users' ) ), 'wp-block-easyq-user-query' ) );
	}

	public function test_lists_page_without_a_reload_as_core_query_loop(): void {
		$config = new \ReflectionProperty( \WP_Interactivity_API::class, 'config_data' );
		$config->setValue( wp_interactivity(), array() );
		Options::update( 'lists', array( 'page_size_qs' => 1 ) );
		$author = $this->user();
		$this->ask( $author, 'First question to page through' );
		$this->ask( $author, 'Second question to page through' );
		$query = static fn ( string $attrs, string $inner = '' ): string => '<!-- wp:easyq/question-query ' . $attrs . ' --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /-->' . $inner . '<!-- /wp:easyq/question-template --><!-- wp:easyq/query-pagination /--><!-- /wp:easyq/question-query -->';

		// Without the option the list reloads the page, as core's default.
		$html = $this->render( $query( '{"queryId":7}' ), new Route( 'questions' ) );
		$this->assertStringContainsString( 'wp-block-query-pagination', $html );
		$this->assertStringNotContainsString( 'data-wp-router-region', $html );
		$this->assertStringNotContainsString( 'navigateList', $html );

		// With it the list is a region of the router, as render_block_core_query() makes it,
		// and the links carry the directives of core's pagination links.
		$html = $this->render( $query( '{"queryId":7,"enhancedPagination":true}' ), new Route( 'questions' ) );
		$tag  = static function ( string $html, string $class_name ): array {
			$tags = new \WP_HTML_Tag_Processor( $html );
			$tags->next_tag( array( 'class_name' => $class_name ) );
			$found = array();
			foreach ( (array) $tags->get_attribute_names_with_prefix( 'data-wp-' ) as $name ) {
				$found[ $name ] = $tags->get_attribute( $name );
			}

			return $found;
		};
		$this->assertSame(
			array(
				'data-wp-context'       => '{}',
				'data-wp-interactive'   => 'easyq',
				'data-wp-key'           => '7',
				'data-wp-router-region' => 'easyq/query-7',
			),
			$tag( $html, 'wp-block-easyq-question-query' )
		);
		$this->assertSame(
			array(
				'data-wp-key'            => 'query-pagination-next',
				'data-wp-on--click'      => 'actions.navigateList',
				'data-wp-on--mouseenter' => 'actions.prefetchList',
				'data-wp-watch'          => 'callbacks.prefetchList',
			),
			$tag( $html, 'wp-block-query-pagination-next' )
		);
		$this->assertSame( array( 'data-wp-key' => 'index-0' ), $tag( $html, 'current' ) );
		$this->assertMatchesRegularExpression( '/<a data-wp-key="index-1" data-wp-on--click="actions.navigateList" class="page-numbers"/', $html );
		$this->assertArrayNotHasKey( 'clientNavigationDisabled', wp_interactivity()->config( 'core/router' ) );
		$this->assertContains( 'easyq-view', $this->enqueued_modules() );

		// A block inside without client navigation makes the router load whole pages, as
		// block_core_query_disable_enhanced_pagination() does for core's Query Loop.
		$this->render( $query( '{"queryId":7,"enhancedPagination":true}', '<!-- wp:shortcode -->[gallery]<!-- /wp:shortcode -->' ), new Route( 'questions' ) );
		$this->assertTrue( wp_interactivity()->config( 'core/router' )['clientNavigationDisabled'] ?? false );
		$config->setValue( wp_interactivity(), array() );

		// The same for users; only `true` turns it on, as in core.
		$this->take_part( (int) $author->user_id );
		$users = '<!-- wp:easyq/user-query %s --><!-- wp:easyq/user-template --><!-- wp:easyq/user-name /--><!-- /wp:easyq/user-template --><!-- /wp:easyq/user-query -->';
		$this->assertStringContainsString( 'data-wp-router-region="easyq/query-8"', $this->render( sprintf( $users, '{"queryId":8,"enhancedPagination":true}' ), new Route( 'users' ) ) );
		$this->assertStringNotContainsString( 'data-wp-router-region', $this->render( sprintf( $users, '{"queryId":8,"enhancedPagination":"true"}' ), new Route( 'users' ) ) );
		$this->assertArrayNotHasKey( 'clientNavigationDisabled', wp_interactivity()->config( 'core/router' ) );
	}

	/**
	 * Returns the IDs of the script modules enqueued on the page: a queue since WordPress 6.9,
	 * a flag of each registered module before.
	 *
	 * @return string[]
	 */
	private function enqueued_modules(): array {
		$modules = wp_script_modules();
		if ( property_exists( $modules, 'queue' ) ) {
			$queue = ( new \ReflectionProperty( $modules, 'queue' ) )->getValue( $modules );

			return is_array( $queue ) ? array_map( 'strval', $queue ) : array();
		}
		$registered = ( new \ReflectionProperty( $modules, 'registered' ) )->getValue( $modules );

		return array_map( 'strval', array_keys( array_filter( is_array( $registered ) ? $registered : array(), static fn ( $module ): bool => is_array( $module ) && ! empty( $module['enqueue'] ) ) ) );
	}

	public function test_related_questions_show_the_whole_post_as_core_latest_posts(): void {
		$question = $this->ask( $this->user(), 'Configure the walrus module', 'x', array( 'walrus' ) );
		$this->ask( $this->user(), 'Another walrus module question', "The whole text of the walrus question.\n\nWith a second paragraph.", array( 'walrus' ) );
		$related = static fn ( string $attrs ): string => '<!-- wp:easyq/question --><!-- wp:easyq/related-questions ' . $attrs . ' /--><!-- /wp:easyq/question -->';

		$html = $this->render( $related( '{"displayPostContent":true,"displayPostContentRadio":"full_post","excerptLength":10}' ), new Route( 'question', $question ) );
		$this->assertMatchesRegularExpression( '/<div class="wp-block-latest-posts__post-full-content"><p>The whole text of the walrus question.<\/p>\s*<p>With a second paragraph.<\/p>/', $html );
		$this->assertStringNotContainsString( 'wp-block-latest-posts__post-excerpt', $html );
		$html = $this->render( $related( '{"displayPostContent":true}' ), new Route( 'question', $question ) );
		$this->assertStringContainsString( 'wp-block-latest-posts__post-excerpt', $html );
		$this->assertStringNotContainsString( 'wp-block-latest-posts__post-full-content', $html );
		$this->assertStringNotContainsString( 'wp-block-latest-posts__post-full-content', $this->render( $related( '{"displayPostContentRadio":"full_post"}' ), new Route( 'question', $question ) ) );
	}

	public function test_ask_form_follows_the_category_settings(): void {
		$parent = Services::categories()->create( null, 'Software' );
		$this->assertIsInt( $parent );
		$child = Services::categories()->create( $parent, 'Themes' );
		$this->assertIsInt( $child );
		wp_set_current_user( (int) $this->user()->user_id );

		$html = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertStringContainsString( '<select id="easyq-ask-category" name="category" required="required">', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . $parent . '"\s+disabled=\'disabled\'>Software<\/option>/', $html );
		$this->assertStringContainsString( '<option value="' . $child . '">— Themes</option>', $html );

		Options::update(
			'posting',
			array(
				'allow_no_category'     => true,
				'allow_no_sub_category' => true,
			)
		);
		$html = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertStringContainsString( '<select id="easyq-ask-category" name="category">', $html );
		$this->assertStringContainsString( '<option value="' . $parent . '">Software</option>', $html );
	}

	/**
	 * Returns the forms with fields to fill in, each with the class of its parent element.
	 *
	 * @param string $html Rendered HTML.
	 * @return array<int, array{form: string, parent: string, breaks: int}>
	 */
	private function field_forms( string $html ): array {
		$document = new \DOMDocument();
		$document->loadHTML( '<!DOCTYPE html><meta charset="utf-8">' . $html, LIBXML_NOERROR );
		$xpath = new \DOMXPath( $document );
		$forms = array();
		$nodes = $xpath->query( '//form[.//textarea or .//input[not(@type="hidden") and not(@type="checkbox") and not(@type="submit")]]' );
		$this->assertInstanceOf( \DOMNodeList::class, $nodes );
		foreach ( $nodes as $form ) {
			$this->assertInstanceOf( \DOMElement::class, $form );
			$parents = $xpath->query( '..', $form );
			$parent  = false === $parents ? null : $parents->item( 0 );
			$forms[] = array(
				'form'   => $form->getAttribute( 'class' ),
				'parent' => $parent instanceof \DOMElement ? $parent->getAttribute( 'class' ) : '',
				// Line breaks between a label and its text field.
				'breaks' => (int) $xpath->evaluate( 'count(.//label/following-sibling::*[1][self::br][following-sibling::*[1][self::textarea or self::input]])', $form ),
			);
		}

		return $forms;
	}

	public function test_forms_take_on_the_markup_and_styles_of_the_comment_form(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		Services::categories()->create( null, 'Software' );
		Options::update( 'posting', array( 'comment_on_qs' => true ) );

		/*
		 * Core registers the style of the comment form block when it registers the block on `init`, and only
		 * while block assets load separately: in block themes, and since WordPress 7.1 in all themes. The test
		 * site of 6.7 starts with a classic theme, so this repeats that step with separate block assets.
		 */
		add_filter( 'should_load_separate_core_block_assets', '__return_true' );
		$block_json       = wp_normalize_path( ABSPATH . WPINC . '/blocks/post-comments-form/block.json' );
		$metadata         = (array) wp_json_file_decode( $block_json, array( 'associative' => true ) );
		$metadata['file'] = $block_json;
		$this->assertSame( 'wp-block-post-comments-form', register_block_style_handle( $metadata, 'style', 0 ) );
		$this->assertTrue( wp_style_is( 'wp-block-post-comments-form', 'registered' ) );
		wp_dequeue_style( 'wp-block-post-comments-form' );
		$this->assertFalse( wp_style_is( 'wp-block-post-comments-form' ) );

		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$html               = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) )
			. $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-actions /--><!-- wp:easyq/comment-form /--><!-- wp:easyq/answer-form /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) )
			. do_blocks( '<!-- wp:easyq/account /-->' );
		$_GET['easyq_edit'] = (string) $question->id;
		$html              .= $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );
		unset( $_GET['easyq_edit'] );
		$_GET['easyq_close'] = (string) $question->id;
		$html               .= $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-content /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );

		$this->assertTrue( wp_style_is( 'wp-block-post-comments-form' ) );
		$forms = $this->field_forms( $html );
		// Ask, close, comment, answer, account and edit.
		$this->assertCount( 6, $forms );
		foreach ( $forms as $form ) {
			$this->assertSame( 'comment-form', $form['form'] );
			$this->assertContains( 'wp-block-post-comments-form', explode( ' ', $form['parent'] ) );
			$this->assertSame( 0, $form['breaks'] );
		}
		$this->assertStringContainsString( 'class="wp-block-post-comments-form wp-block-easyq-ask-form"', $html );

		// The check finds forms without the markup.
		$this->assertSame(
			array(
				array(
					'form'   => '',
					'parent' => '',
					'breaks' => 1,
				),
			),
			$this->field_forms( '<form method="post"><p><label for="x">X</label><br /><textarea id="x"></textarea></p></form>' )
		);
	}

	public function test_forms_get_the_comment_form_styles_from_the_block_library_otherwise(): void {
		// Without separate block assets core loads all block styles in one stylesheet.
		add_filter( 'should_load_separate_core_block_assets', '__return_false' );
		$this->assertFalse( wp_should_load_separate_core_block_assets() );

		$library = (string) file_get_contents( ABSPATH . WPINC . '/css/dist/block-library/style.css' );

		$this->assertStringContainsString( '.wp-block-post-comments-form .comment-form textarea', $library );
		// Border and font of the fields; WordPress 6.7 writes the selector as `:where(.wp-block-post-comments-form) textarea`.
		$this->assertMatchesRegularExpression( self::COMMENT_FORM_FIELD_RULE, $library );
		$this->assertDoesNotMatchRegularExpression( self::COMMENT_FORM_FIELD_RULE, '.wp-block-search__input{border:1px solid #949494;font-family:inherit}' );
	}

	public function test_category_errors_belong_to_the_select(): void {
		Services::categories()->create( null, 'Software' );
		wp_set_current_user( (int) $this->user()->user_id );
		Flash::keep(
			'Please check the form.',
			'ask',
			0,
			array(
				'category' => 'Please select a category.',
				'title'    => 'Please write a longer title.',
			)
		);

		$html = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );

		$this->assertStringContainsString( '<select id="easyq-ask-category" name="category" required="required" aria-invalid="true" aria-describedby="easyq-ask-category-error">', $html );
		$this->assertStringContainsString( '<strong id="easyq-ask-category-error" role="alert">Please select a category.</strong>', $html );
		// The errors of the other fields are announced the same way (F-283).
		$this->assertMatchesRegularExpression( '~<input type="text" id="easyq-ask-title" name="title"[^>]* aria-invalid="true" aria-describedby="easyq-ask-title-error"~', $html );
		$this->assertStringContainsString( '<strong id="easyq-ask-title-error" role="alert">Please write a longer title.</strong>', $html );
	}

	public function test_the_notification_checkbox_follows_the_default_of_the_site(): void {
		wp_set_current_user( (int) $this->user()->user_id );
		$checkbox = function (): string {
			preg_match( '~<input type="checkbox" name="notify"[^>]*>~', $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) ), $found );

			return $found[0] ?? '';
		};

		// Consent is not given in advance: unticked unless the site owner turns the default on.
		$this->assertFalse( Options::get_bool( 'posting', 'notify_users_default' ) );
		$this->assertNotSame( '', $checkbox() );
		$this->assertStringNotContainsString( 'checked', $checkbox() );

		Options::update( 'posting', array( 'notify_users_default' => true ) );
		$this->assertStringContainsString( "checked='checked'", $checkbox() );
	}

	public function test_closed_questions_have_no_answer_form(): void {
		$question = $this->ask( $this->user() );
		Services::post_service()->close_with_note( Actor::system(), $question, 'Closed.' );
		wp_set_current_user( (int) $this->user()->user_id );

		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form /--><!-- wp:easyq/post-status /--><!-- /wp:easyq/question -->', new Route( 'question', $this->post( $question->id ) ) );

		$this->assertStringNotContainsString( 'easyq-answer-form', $html );
		$this->assertStringContainsString( 'Closed: Closed.', $html );
	}

	public function test_closing_notes_censor_block_words(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );
		$question = $this->ask( $this->user() );
		Services::post_service()->close_with_note( Actor::system(), $question, 'Darn spam.' );

		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-status /--><!-- /wp:easyq/question -->', new Route( 'question', $this->post( $question->id ) ) );

		$this->assertStringContainsString( 'Closed: **** spam.', $html );
	}

	public function test_a_tag_with_a_blocked_word_is_left_out_of_the_tags_of_a_question(): void {
		// As Question2Answer (app/format.php, "skip censored tags"): a link would lead to a page
		// that names the word in its heading, title and address (F-430).
		$question = $this->ask( $this->user(), 'A tagged question here', 'x', array( 'php', 'darn' ) );
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );

		$html = $this->render_for_post( 'easyq/post-tags', $question->id );
		$this->assertStringContainsString( '>php</a>', $html );
		$this->assertStringNotContainsString( 'darn', $html );
		$this->assertStringNotContainsString( '****', $html );

		// A question whose every tag has a blocked word shows no tags, not an empty list.
		$censored = $this->ask( $this->user(), 'Another tagged question', 'x', array( 'darn' ) );
		$this->assertSame( '', $this->render_for_post( 'easyq/post-tags', $censored->id ) );
	}

	public function test_duplicate_notes_censor_the_original_title(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );
		$original = $this->ask( $this->user(), 'Darn widget settings' );
		$question = $this->ask( $this->user() );
		Services::post_service()->close_as_duplicate( Actor::system(), $question, $original->id );

		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/post-status /--><!-- /wp:easyq/question -->', new Route( 'question', $this->post( $question->id ) ) );

		$this->assertStringContainsString( '**** widget settings</a>', $html );
	}

	/**
	 * The tag cloud widget of Question2Answer (`qa-plugin/tag-cloud-widget/`) is a block of its
	 * own with the attributes, the markup, the styles and the style sheet of core's Tag Cloud
	 * block (F-398); and a block that shows one page of tags does not count them all (F-387).
	 */
	public function test_the_tag_cloud_is_the_tag_cloud_block_of_core_for_the_tags_of_questions(): void {
		$author = $this->user();
		$this->ask( $author, 'First tagged question', 'x', array( 'php', 'darn' ) );
		$this->ask( $author, 'Second tagged question', 'y', array( 'php', 'css' ) );
		$this->ask( $author, 'Third tagged question here', 'z', array( 'php' ) );
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );
		Services::reset();

		// The attributes and the styles are those of core's block, but for its taxonomy.
		$registry = \WP_Block_Type_Registry::get_instance();
		$own      = $registry->get_registered( 'easyq/tag-cloud' );
		$core     = $registry->get_registered( 'core/tag-cloud' );
		$this->assertNotNull( $own );
		$this->assertNotNull( $core );
		$shared = array_diff_key( (array) $core->attributes, array_flip( array( 'taxonomy', 'lock', 'metadata', 'className', 'style', 'align', 'anchor', 'backgroundColor', 'gradient', 'fontFamily', 'borderColor' ) ) );
		$this->assertGreaterThanOrEqual( 4, count( $shared ) );
		foreach ( $shared as $name => $definition ) {
			$this->assertSame( $definition, ( (array) $own->attributes )[ $name ] ?? null, "Attribute $name" );
		}
		$this->assertSame( array_column( (array) $core->styles, 'name' ), array_column( (array) $own->styles, 'name' ) );

		wp_dequeue_style( 'wp-block-tag-cloud' );
		$cloud = $this->render( '<!-- wp:easyq/tag-cloud {"showTagCounts":true,"smallestFontSize":"10px","largestFontSize":"30px","className":"is-style-outline"} /-->' );
		// One element as core renders it, with the class the rules of core and of themes are written for.
		$this->assertMatchesRegularExpression( '/^<p class="(?=[^"]*\bwp-block-tag-cloud\b)(?=[^"]*\bwp-block-easyq-tag-cloud\b)(?=[^"]*\bis-style-outline\b)[^"]*">/', $cloud );
		if ( wp_style_is( 'wp-block-tag-cloud', 'registered' ) ) {
			$this->assertTrue( wp_style_is( 'wp-block-tag-cloud', 'enqueued' ) || wp_style_is( 'wp-block-library', 'enqueued' ) );
		} else {
			// Core registers the style of each of its blocks only when it loads them separately
			// (`register_core_block_style_handles()`); otherwise every page loads them all in
			// wp-block-library. Classic themes, as the one of the tests, load them separately from
			// 6.9 on (`wp_load_classic_theme_block_styles_on_demand()`), not on 6.7 (F-480).
			$this->assertTrue( version_compare( get_bloginfo( 'version' ), '6.9', '<' ) );
			$this->assertFalse( wp_should_load_separate_core_block_assets() );
			$this->assertTrue( wp_style_is( 'wp-block-library', 'registered' ) );
		}
		$this->assertMatchesRegularExpression( '/<a href="[^"]+" class="tag-cloud-link[^"]*" style="font-size: 30px;" aria-label="php \(3 questions\)">php<span class="tag-link-count"> \(3\)<\/span><\/a>/', $cloud );
		$this->assertMatchesRegularExpression( '/style="font-size: 10px;" aria-label="css \(1 question\)">css/', $cloud );
		$this->assertStringNotContainsString( 'darn', $cloud );

		// The defaults of core: no counts, 8pt to 22pt. A value of another type changes nothing.
		$plain = $this->render( '<!-- wp:easyq/tag-cloud /-->' );
		$this->assertStringNotContainsString( 'tag-link-count', $plain );
		$this->assertStringContainsString( 'font-size: 22pt', $plain );
		$this->assertStringContainsString( 'font-size: 22pt', $this->render( '<!-- wp:easyq/tag-cloud {"largestFontSize":[],"smallestFontSize":7} /-->' ) );
		$this->assertSame( 1, substr_count( $this->render( '<!-- wp:easyq/tag-cloud {"numberOfTags":1} /-->' ), 'tag-cloud-link' ) );

		// Neither the cloud nor the list counts the tags; the list has no option of the cloud.
		$queries = array();
		$spy     = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;

			return $query;
		};
		add_filter( 'query', $spy );
		$list = $this->render( '<!-- wp:easyq/tags /-->' );
		$this->render( '<!-- wp:easyq/tag-cloud /-->' );
		remove_filter( 'query', $spy );
		$this->assertStringContainsString( '<ul', $list );
		$this->assertStringContainsString( 'rel="tag">php</a>', $list );
		$this->assertSame( array(), array_values( array_filter( $queries, static fn ( string $query ): bool => str_contains( $query, 'COUNT(*)' ) && str_contains( $query, 'tag_count' ) ) ) );
		$this->assertSame( 3, ( new \EasyQ\Posts\Tags() )->popular()['total'] );
		$this->assertArrayNotHasKey( 'displayAsCloud', (array) $registry->get_registered( 'easyq/tags' )?->attributes );

		// Without tags the page shows nothing.
		Options::update( 'posting', array( 'block_bad_words' => 'php css darn' ) );
		Services::reset();
		$this->assertSame( '', trim( $this->render( '<!-- wp:easyq/tag-cloud /-->' ) ) );
	}

	/**
	 * The ask form shows the questions that may be the same and example tags for its title, as
	 * the ask page of Question2Answer (`pages/ask.php`, `ajax/asktitle.php`); the mapping listed
	 * both as ported and no page used the route (F-388).
	 */
	public function test_the_ask_form_checks_its_title_for_the_same_question_and_example_tags(): void {
		$this->ask( $this->user(), 'Configure the hedgehog <plugin>', 'x', array( 'hedgehog' ) );
		wp_set_current_user( (int) $this->user()->user_id );
		$on = function ( bool $check, bool $examples ): void {
			Options::update(
				'posting',
				array(
					'do_ask_check_qs'    => $check,
					'match_ask_check_qs' => 1,
					'do_example_tags'    => $examples,
					'match_example_tags' => 1,
				)
			);
			Services::reset();
		};

		// Without a title: both regions are there and hidden, and the field asks on change.
		$on( true, true );
		$form = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertMatchesRegularExpression( '/<input[^>]* name="title"[^>]* data-wp-on--change="actions.checkTitle"/', $form );
		$this->assertMatchesRegularExpression( '/<div data-wp-interactive="easyq"><p><label for="easyq-ask-title">.*?<\/p><div data-wp-bind--hidden="!state.hasSimilar" hidden><p>Before proceeding, please check that your question was not asked already:<\/p><ul>/', $form );
		$this->assertMatchesRegularExpression( '/role="group" aria-labelledby="(easyq-ask-example-tags[^"]*)" data-wp-bind--hidden="!state.hasExampleTags" hidden><p id="\1">Example tags:<\/p><div class="wp-block-buttons/', $form );
		$this->assertStringNotContainsString( 'hedgehog', $form );
		$this->assertSame( 0, $this->loose_buttons( $form ) );
		$this->assertLessThan( strpos( $form, 'name="content"' ), strpos( $form, 'state.hasSimilar' ) );
		$this->assertGreaterThan( strpos( $form, 'name="tags"' ), strpos( $form, 'state.hasExampleTags' ) );

		// With the title of the ask box the server has asked already: the list is in the page, each
		// title as text, each link in a new tab and said so.
		$_GET['title'] = 'hedgehog plugin settings';
		$form          = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertMatchesRegularExpression( '/data-wp-bind--hidden="!state.hasSimilar"><p>Before proceeding/', $form );
		$this->assertMatchesRegularExpression( '~<li[^>]*><a [^>]*href="[^"]+"[^>]*target="_blank"[^>]*><span[^>]*>Configure the hedgehog &lt;plugin&gt;</span><span class="screen-reader-text"> \(opens in a new tab\)</span></a></li>~', $form );
		$this->assertMatchesRegularExpression( '~<button type="button" class="wp-block-button__link wp-element-button"[^>]*data-wp-on--click="actions.addExampleTag"[^>]*>hedgehog</button>~', $form );
		$this->assertDoesNotMatchRegularExpression( '/state\.hasExampleTags"[^>]* hidden>/', $form );

		// Each setting switches its own region.
		$on( false, true );
		$form = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertStringNotContainsString( 'state.hasSimilar', $form );
		$this->assertStringContainsString( '>hedgehog</button>', $form );
		$on( true, false );
		$form = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertStringContainsString( 'Configure the hedgehog', $form );
		$this->assertStringNotContainsString( 'state.hasExampleTags', $form );
		$on( false, false );
		$form = $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) );
		$this->assertStringNotContainsString( 'actions.checkTitle', $form );
		$this->assertStringNotContainsString( 'hedgehog', str_replace( 'value="hedgehog plugin settings"', '', $form ) );
		unset( $_GET['title'] );

		// The response of the route names the address the list links.
		$on( true, true );
		$request = new \WP_REST_Request( 'GET', '/easyq/v1/questions/similar' );
		$request->set_param( 'title', 'hedgehog plugin settings' );
		$data = rest_get_server()->response_to_data( rest_get_server()->dispatch( $request ), false );
		$this->assertSame( URLs::question( $this->post( (int) $data['questions'][0]['id'] ) ), $data['questions'][0]['link'] );
	}

	/**
	 * A category in the address of the ask form is selected there, and the ask box passes the
	 * category of its page on, as `ask?cat=` and the ask box widget of Question2Answer (F-393).
	 */
	public function test_the_ask_box_passes_the_category_of_the_page_to_the_ask_form(): void {
		Options::update( 'general', array( 'tags_or_categories' => 'tc' ) );
		Services::reset();
		$software = Services::categories()->create( null, 'Software' );
		$hardware = Services::categories()->create( null, 'Hardware' );
		$this->assertIsInt( $software );
		$this->assertIsInt( $hardware );
		$question = $this->ask( $this->user(), 'A question in the hardware category', 'x', array(), $hardware );
		wp_set_current_user( (int) $this->user()->user_id );
		$field = '<input type="hidden" name="category" value="%d" />';

		// The box: on a category page and on a question, not elsewhere.
		$this->assertStringContainsString( sprintf( $field, $software ), $this->render( '<!-- wp:easyq/ask-box /-->', new Route( 'category', Services::categories()->find( $software ) ) ) );
		$this->assertStringContainsString( sprintf( $field, $hardware ), $this->render( '<!-- wp:easyq/ask-box /-->', new Route( 'question', $question ) ) );
		$this->assertStringNotContainsString( 'name="category"', $this->render( '<!-- wp:easyq/ask-box /-->', new Route( 'questions' ) ) );
		// `cat` is a public query variable of core, which a form must not send.
		$this->assertStringNotContainsString( 'name="cat"', $this->render( '<!-- wp:easyq/ask-box /-->', new Route( 'category', Services::categories()->find( $software ) ) ) );

		// The form: the category of the address is selected, one that does not exist or is no number is not.
		$selected         = static fn ( string $html ): array => 1 === preg_match_all( '/<option value="(\d*)" selected=/', $html, $found ) ? $found[1] : array();
		$this->assertSame( array(), $selected( $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) ) ) );
		$_GET['category'] = (string) $hardware;
		$this->assertSame( array( (string) $hardware ), $selected( $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) ) ) );
		foreach ( array( '999999', 'abc', '-1', array( (string) $hardware ) ) as $value ) {
			$_GET['category'] = $value;
			$this->assertSame( array(), $selected( $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) ) ) );
		}

		// What the form was sent with wins over the address.
		$_GET['category'] = (string) $hardware;
		Flash::keep( 'Please check the form.', 'ask', 0, array(), array( 'category' => (string) $software ) );
		$this->assertSame( array( (string) $software ), $selected( $this->render( '<!-- wp:easyq/ask-form /-->', new Route( 'ask' ) ) ) );
		unset( $_GET['category'] );

		// Without categories the box sends none.
		Options::update( 'general', array( 'tags_or_categories' => 't' ) );
		Services::reset();
		$this->assertStringNotContainsString( 'name="category"', $this->render( '<!-- wp:easyq/ask-box /-->', new Route( 'question', $question ) ) );
	}

	public function test_page_titles_navigation_and_lists(): void {
		$this->ask( $this->user(), 'Tagged question title', 'x', array( 'php' ) );
		$category = Services::categories()->create( null, 'Software' );
		$this->assertIsInt( $category );

		$this->assertStringContainsString( 'Questions tagged “php”', $this->render( '<!-- wp:easyq/page-title /-->', new Route( 'tag', 'php' ) ) );
		$sorts = $this->render( '<!-- wp:easyq/sort-navigation /-->', new Route( 'questions' ) );
		$this->assertStringContainsString( 'aria-current="page">Recent questions', $sorts );
		$this->assertStringContainsString( 'href="' . esc_url( add_query_arg( 'sort', 'votes', Routes::url( 'questions' ) ) ) . '"', $sorts );
		$this->assertStringContainsString( 'rel="tag">php</a>', $this->render( '<!-- wp:easyq/tags /-->' ) );
		// A list of items with bullets, one below the other as core's Categories block lists them:
		// in a row, each bullet would stand right after the tag before it (F-323).
		$this->assertSame( 1, preg_match( '/<ul class="[^"]*wp-block-easyq-tags[^"]*(wp-container-easyq-tags-is-layout-[0-9a-f]+)/', $this->render( '<!-- wp:easyq/tags /-->' ), $container ) );
		$this->assertMatchesRegularExpression( '/\.' . $container[1] . '\s*\{[^}]*flex-direction:\s*column/', wp_style_engine_get_stylesheet_from_context( 'block-supports' ) );
		$this->assertStringContainsString( 'Software', $this->render( '<!-- wp:easyq/categories /-->' ) );
		$this->assertStringContainsString( '1 question', $this->render( '<!-- wp:easyq/activity-count /-->' ) );
		$this->assertStringContainsString( 'name="q"', $this->render( '<!-- wp:easyq/search /-->' ) );
	}

	/**
	 * The notices are one router region with one address; the editor offers the block once,
	 * as core offers `core/more` once (`supports.multiple`). F-385.
	 */
	public function test_the_notices_block_is_offered_once_and_names_its_field_once(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'easyq/notices' );
		$this->assertFalse( $type->supports['multiple'] ?? null );

		\EasyQ\Blocks\Render::reset_ids();
		$flash = array(
			'form'   => 'answer',
			'target' => 7,
		);
		wp_set_current_user( (int) $this->user()->user_id );
		Flash::keep( 'Please check the form.', 'answer', 7, array( 'content' => 'Too short.' ), array( 'content' => 'Typed text' ) );
		$html = \EasyQ\Blocks\Render\Widgets::kept_text( $flash ) . \EasyQ\Blocks\Render\Widgets::kept_text( $flash );
		preg_match_all( '/\sid="([^"]+)"/', $html, $ids );
		$this->assertCount( 2, $ids[1] );
		$this->assertCount( 2, array_unique( $ids[1] ) );
	}

	public function test_notices_show_the_message_of_a_submission(): void {
		$_GET[ Flash::QUERY_VAR ] = Flash::code( 'answer', true );

		$this->assertStringContainsString( 'Your post will be published once a moderator approved it.', $this->render( '<!-- wp:easyq/notices /-->' ) );

		// Only the messages of the forms: another value shows nothing, and nothing the address says.
		$_GET[ Flash::QUERY_VAR ] = 'Your account was deleted';
		$this->assertStringNotContainsString( 'account was deleted', $this->render( '<!-- wp:easyq/notices /-->' ) );
		$this->assertStringContainsString( ' hidden></div>', $this->render( '<!-- wp:easyq/notices /-->' ) );
	}

	public function test_core_blocks_can_show_post_data_through_bindings(): void {
		$question = $this->ask( $this->user(), 'Bound question title' );

		$html = $this->render(
			'<!-- wp:easyq/question --><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"easyq/post","args":{"key":"title"}}}}} --><p></p><!-- /wp:paragraph --><!-- /wp:easyq/question -->',
			new Route( 'question', $question )
		);

		$this->assertMatchesRegularExpression( '#<p[^>]*>Bound question title</p>#', $html );

		// The extra field only where question pages show it, as the Extra Field block.
		update_metadata( 'easyq_post', $question->id, \EasyQ\Posts\Post_Service::EXTRA_META, 'Debian 13' );
		$extra = fn (): string => $this->render(
			'<!-- wp:easyq/question --><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"easyq/post","args":{"key":"extra"}}}}} --><p>Placeholder</p><!-- /wp:paragraph --><!-- /wp:easyq/question -->',
			new Route( 'question', $question )
		);
		$this->assertMatchesRegularExpression( '#<p[^>]*></p>#', $extra() );
		// Each of the two settings alone shows nothing, as `qa-include/pages/question-view.php` asks both.
		foreach ( array( array( true, false ), array( false, true ) ) as [ $active, $display ] ) {
			Options::update(
				'posting',
				array(
					'extra_field_active'  => $active,
					'extra_field_display' => $display,
				)
			);
			$this->assertMatchesRegularExpression( '#<p[^>]*></p>#', $extra(), $active ? 'Active, not displayed.' : 'Displayed, not active.' );
		}
		Options::update(
			'posting',
			array(
				'extra_field_active'  => true,
				'extra_field_display' => true,
			)
		);
		$this->assertMatchesRegularExpression( '#<p[^>]*>Debian 13</p>#', $extra() );
	}

	/**
	 * The best answer is chosen among the answers readers see: a hidden or waiting answer has
	 * no button for it, as in Question2Answer (`qa-include/pages/question-view.php`,
	 * `!$answer['hidden'] && !$answer['queued']`), and the server refuses it (F-397).
	 */
	public function test_a_hidden_or_waiting_answer_cannot_be_selected_as_best(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker );
		$shown    = $this->answer( $this->user(), $question, 'A shown answer.' );
		$hidden   = $this->answer( $this->user(), $question, 'A hidden answer.' );
		$waiting  = $this->answer( $this->user(), $question, 'A waiting answer.', true );
		$this->assertTrue( Services::post_service()->set_answer_status( \EasyQ\Actor::system(), $hidden, $question, Post::STATUS_HIDDEN ) );
		// An administrator sees all three answers and may select for the asker.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Services::reset();
		$question = Services::posts()->find( $question->id );
		$html     = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-content /--><!-- wp:easyq/post-actions /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- /wp:easyq/question -->', new Route( 'question', $question ) );

		foreach ( array( 'A shown answer.', 'A hidden answer.', 'A waiting answer.' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		$this->assertSame( 1, substr_count( $html, 'Select as best answer' ) );
		$this->assertMatchesRegularExpression( '~name="answer" value="' . $shown->id . '"~', $html );
		$this->assertStringNotContainsString( 'name="answer" value="' . $hidden->id . '"', $html );
		$this->assertStringNotContainsString( 'name="answer" value="' . $waiting->id . '"', $html );

		foreach ( array( $hidden, $waiting ) as $answer ) {
			$request = new \WP_REST_Request( 'POST', '/easyq/v1/questions/' . $question->id );
			$request->set_param( 'selected_answer', $answer->id );
			$this->assertGreaterThanOrEqual( 400, rest_get_server()->dispatch( $request )->get_status() );
			$this->assertNull( Services::posts()->find( $question->id )?->selected_child_id );
		}
		$request = new \WP_REST_Request( 'POST', '/easyq/v1/questions/' . $question->id );
		$request->set_param( 'selected_answer', $shown->id );
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertSame( $shown->id, Services::posts()->find( $question->id )?->selected_child_id );
	}

	public function test_related_questions(): void {
		$question = $this->ask( $this->user(), 'Configure the walrus module', 'x', array( 'walrus' ) );
		$related  = $this->ask( $this->user(), 'Another walrus module question', 'x', array( 'walrus' ) );

		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/related-questions /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );

		$this->assertStringContainsString( (string) $related->title, $html );
		$this->assertSame( 1, substr_count( $html, (string) $question->title ) === 0 ? 1 : 0 );

		// As many as the block says, the most related first: the second question shares the tag only.
		$this->ask( $this->user(), 'Something about tusks', 'x', array( 'walrus' ) );
		$this->assertSame( 2, substr_count( $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/related-questions /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) ), '<li>' ) );
		$html = $this->render( '<!-- wp:easyq/question --><!-- wp:easyq/related-questions {"count":1} /--><!-- /wp:easyq/question -->', new Route( 'question', $question ) );
		$this->assertSame( 1, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( (string) $related->title, $html );
	}

	public function test_the_bindings_give_the_excerpt_of_a_post_and_the_address_of_a_user(): void {
		$author   = $this->take_part( (int) $this->user()->user_id );
		$question = $this->ask( new \EasyQ\Actor( $author ), 'A bound question', 'The text that becomes the excerpt.' );
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'question', $question ) );
		$block = new \WP_Block( array( 'blockName' => 'core/paragraph' ) );

		$this->assertSame( 'The text that becomes the excerpt.', get_block_bindings_source( 'easyq/post' )?->get_value( array( 'key' => 'excerpt' ), $block, 'content' ) );

		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'user', get_userdata( $author ) ) );
		$this->assertSame( esc_url( \EasyQ\Frontend\URLs::user( get_userdata( $author ) ) ), get_block_bindings_source( 'easyq/user' )?->get_value( array( 'key' => 'url' ), $block, 'url' ) );
		\EasyQ\Blocks\Block_Context::router()->set_current( null );
	}

	/**
	 * Renders a block of a post, with the post in the block context as the lists pass it.
	 *
	 * @param string               $name       Block name.
	 * @param int                  $post_id    Post ID.
	 * @param array<string, mixed> $context    Further context.
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	private function render_for_post( string $name, int $post_id, array $context = array(), array $attributes = array() ): string {
		\EasyQ\Blocks\Render::reset_ids();

		return ( new \WP_Block(
			array(
				'blockName'    => $name,
				'attrs'        => $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'easyq/postId' => $post_id ) + $context
		) )->render();
	}

	public function test_the_fields_of_answers_and_comments_show_votes_selection_and_solved_questions(): void {
		Options::update( 'viewing', array( 'voting_on_cs' => true ) );
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		Services::post_service()->select_answer( Actor::system(), $question, $answer->id );

		$this->assertNotSame( '', $this->render_for_post( 'easyq/post-votes', $comment->id ), 'Comments have votes once they are on.' );
		$this->assertStringContainsString( '1 answer (solved)', $this->render_for_post( 'easyq/post-answer-count', $question->id ) );
		// One sentence a language can order (F-464).
		$order = static fn ( string $text, string $single ): string => '%s answer (solved)' === $single ? '(solved:) %s' : $text;
		add_filter( 'ngettext_easyq', $order, 10, 2 );
		$this->assertStringContainsString( '(solved:) 1', $this->render_for_post( 'easyq/post-answer-count', $question->id ) );
		remove_filter( 'ngettext_easyq', $order );
		$this->assertStringContainsString( 'Best answer', $this->render_for_post( 'easyq/post-status', $answer->id ) );
	}

	public function test_the_date_names_who_changed_a_post_of_someone_else(): void {
		$question = $this->ask( $this->user() );
		$editor   = $this->user( 'editor' );
		Services::post_service()->edit_question( $editor, $question, 'A question an editor changed', 'Changed text.', '', array(), null );

		$this->assertMatchesRegularExpression( '/edited <time[^>]*>[^<]*<\/time> by ' . preg_quote( get_userdata( (int) $editor->user_id )->display_name, '/' ) . '/', $this->render_for_post( 'easyq/post-date', $question->id ) );
	}

	/**
	 * The date names the kind of the last change, as Question2Answer does (F-550,
	 * `qa_post_html_fields()` in `qa-include/app/format.php`): retagged, recategorized, moved,
	 * closed, reopened, hidden, reshown, and edited only for a change of the text; the selection
	 * of an answer is not told, and a change by the author within five minutes of the post only
	 * when it hid or closed the post.
	 */
	public function test_the_date_names_the_kind_of_the_last_change_as_question2answer(): void {
		global $wpdb;
		$author   = $this->user();
		$editor   = $this->user( 'editor' );
		$question = $this->ask( $author );
		$note     = $this->ask( $this->user(), 'A post that stands for the closing note' );
		wp_set_current_user( (int) $this->user( 'administrator' )->user_id );
		$created = '2026-06-01 10:00:00';

		$said = function ( array $row ) use ( $wpdb, $question, $created ): string {
			$row += array(
				'type'         => 'Q',
				'closed_by_id' => null,
				'created'      => $created,
			);
			$wpdb->update( \EasyQ\Database\Schema::table( 'posts' ), $row, array( 'id' => $question->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The state of a post, set directly in a test.
			$this->post( $question->id );
			$html = $this->render_for_post( 'easyq/post-date', $question->id );

			return 1 === preg_match( '/ · (.*)<\/div>$/s', $html, $match ) ? trim( (string) preg_replace( '/<time[^>]*>[^<]*<\/time>/', '@', $match[1] ) ) : '';
		};

		// Each kind of change the plugin stores has its word; read from the constants of Post.
		$words = array(
			Post::UPDATE_CONTENT  => array( 'edited', array() ),
			Post::UPDATE_TAGS     => array( 'retagged', array() ),
			Post::UPDATE_CATEGORY => array( 'recategorized', array() ),
			Post::UPDATE_TYPE     => array( 'moved', array() ),
			Post::UPDATE_PARENT   => array( 'moved', array() ),
			Post::UPDATE_VISIBLE  => array( 'reshown', array() ),
			Post::UPDATE_CLOSED   => array( 'reopened', array() ),
			Post::UPDATE_SELECTED => array( '', array() ),
		);
		$kinds = array_filter( ( new \ReflectionClass( Post::class ) )->getConstants(), static fn ( string $name ): bool => str_starts_with( $name, 'UPDATE_' ), ARRAY_FILTER_USE_KEY );
		$this->assertEqualsCanonicalizing( array_values( $kinds ), array_keys( $words ) );
		$name = get_userdata( (int) $editor->user_id )->display_name;
		foreach ( $words as $kind => [ $word ] ) {
			$by_other = array(
				'update_type'  => $kind,
				'updated'      => '2026-06-01 10:01:00',
				'last_user_id' => $editor->user_id,
			);
			$this->assertSame( '' === $word ? '' : "$word @ by $name", $said( $by_other ), $kind );
			$this->assertSame(
				'' === $word ? '' : "$word @",
				$said(
					array(
						'last_user_id' => $author->user_id,
						'updated'      => '2026-06-01 10:05:01',
					) + $by_other
				),
				$kind
			);
			// The author's own change within five minutes is the post itself.
			$this->assertSame(
				'',
				$said(
					array(
						'last_user_id' => $author->user_id,
						'updated'      => '2026-06-01 10:05:00',
					) + $by_other
				),
				$kind
			);
		}

		// Hidden and closed say so, also when the author did it right away.
		$own = array(
			'updated'      => '2026-06-01 10:00:30',
			'last_user_id' => $author->user_id,
		);
		$this->assertSame(
			'hidden @',
			$said(
				$own + array(
					'update_type' => Post::UPDATE_VISIBLE,
					'type'        => 'Q_HIDDEN',
				)
			)
		);
		$this->assertSame(
			'closed @',
			$said(
				$own + array(
					'update_type'  => Post::UPDATE_CLOSED,
					'closed_by_id' => $note->id,
				)
			)
		);
		$this->assertSame(
			"hidden @ by $name",
			$said(
				array(
					'last_user_id' => $editor->user_id,
					'update_type'  => Post::UPDATE_VISIBLE,
					'type'         => 'Q_HIDDEN',
				) + $own
			)
		);
		$this->assertSame(
			"closed @ by $name",
			$said(
				array(
					'last_user_id' => $editor->user_id,
					'update_type'  => Post::UPDATE_CLOSED,
					'closed_by_id' => $note->id,
				) + $own
			)
		);
		// A closed question edited within five minutes by its author says nothing: the edit is not the closing.
		$this->assertSame(
			'',
			$said(
				$own + array(
					'update_type'  => Post::UPDATE_CONTENT,
					'closed_by_id' => $note->id,
				)
			)
		);
	}

	public function test_the_fields_of_a_post_show_what_belongs_to_it_and_to_its_author(): void {
		// F-492: what a field shows depends on the post, its author and the settings, each in turn.
		Options::update(
			'viewing',
			array(
				'do_count_q_views' => true,
				'show_user_points' => true,
			)
		);
		$author   = $this->user();
		$question = $this->ask( $author );
		$answer   = $this->answer( $this->user(), $question );
		$name     = get_userdata( (int) $author->user_id )->display_name;

		// Views are counted for questions only.
		$this->assertStringContainsString( 'view', $this->render_for_post( 'easyq/post-view-count', $question->id ) );
		$this->assertSame( '', $this->render_for_post( 'easyq/post-view-count', $answer->id ) );

		// The avatar of the author, as core's Post Author block.
		$this->assertStringContainsString(
			sprintf( '<div class="wp-block-avatar">%s</div>', \EasyQ\Blocks\Render::avatar( (int) $author->user_id, 48, '' ) ),
			$this->render_for_post( 'easyq/post-author', $question->id )
		);

		// The points of the author of the activity, unless the block or the site leaves them out.
		$points = '/' . preg_quote( $name, '/' ) . '<\/a> \(\d+ points?\)/';
		$this->assertMatchesRegularExpression( $points, $this->render_for_post( 'easyq/post-activity', $question->id ) );
		$this->assertDoesNotMatchRegularExpression( $points, $this->render_for_post( 'easyq/post-activity', $question->id, array(), array( 'showPoints' => false ) ) );
		Options::update( 'viewing', array( 'show_user_points' => false ) );
		$this->assertDoesNotMatchRegularExpression( $points, $this->render_for_post( 'easyq/post-activity', $question->id ) );
	}

	public function test_the_widgets_of_a_user_page_belong_to_the_page_they_are_on(): void {
		// F-492: the current link, the favorite button and the title follow the page.
		// Members who wrote something, so their profiles are shown.
		$member = get_userdata( (int) $this->ask( $this->user() )->user_id );
		$other  = get_userdata( (int) $this->ask( $this->user() )->user_id );
		$block  = static function ( string $name, \WP_User $user ): string {
			\EasyQ\Blocks\Render::reset_ids();

			return ( new \WP_Block(
				array(
					'blockName'    => $name,
					'attrs'        => array(),
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				),
				array( 'easyq/userId' => $user->ID )
			) )->render();
		};

		// The navigation of a user marks the section only on the profile of that user.
		Block_Context::router()->set_current( new Route( 'user', $member, 'questions' ) );
		$this->assertStringContainsString( 'aria-current="page"', $block( 'easyq/user-navigation', $member ) );
		$this->assertStringNotContainsString( 'aria-current', $block( 'easyq/user-navigation', $other ) );
		Block_Context::router()->set_current( new Route( 'questions' ) );
		$this->assertStringNotContainsString( 'aria-current', $block( 'easyq/user-navigation', $member ) );

		// No favorite button for the own profile, as Q2A's `qa_page_user_profile` offers none.
		wp_set_current_user( $member->ID );
		$this->assertSame( '', $this->render( '<!-- wp:easyq/favorite-button /-->', new Route( 'user', $member ) ) );
		$this->assertStringContainsString( '"favoriteType":"user","favoriteId":' . $other->ID, $this->render( '<!-- wp:easyq/favorite-button /-->', new Route( 'user', $other ) ) );

		// The box of the messages names the page.
		$this->assertStringContainsString( '>Private messages</h1>', $this->render( '<!-- wp:easyq/page-title /-->', new Route( 'messages' ) ) );
		$_GET['box'] = 'sent';
		$this->assertStringContainsString( '>Sent messages</h1>', $this->render( '<!-- wp:easyq/page-title /-->', new Route( 'messages' ) ) );
		unset( $_GET['box'] );

		// A block takes the right to write, not to see the members (`qa_user_level_permit_error()` without blocks).
		\EasyQ\Users\Site_Meta::update( $member->ID, \EasyQ\Users\User_Status::BLOCKED_META, 1 );
		$this->assertNull( \EasyQ\Blocks\Render\Users_Render::permission_error( '' ) );
	}

	public function test_the_activity_names_visitors_and_leaves_out_unknown_users_of_changes(): void {
		$question = Services::post_service()->create_question( new Actor( null, null, '192.0.2.8' ), 'A question by a visitor', 'Text.', '', array(), null, null, 'Pat' );
		$this->assertIsInt( $question );

		$this->assertStringContainsString( 'Pat', $this->render_for_post( 'easyq/post-activity', $question ) );

		$change = array(
			'postId'     => $question,
			'baseType'   => 'Q',
			'time'       => current_time( 'mysql', true ),
			'updateType' => \EasyQ\Posts\Post::UPDATE_CONTENT,
			'userId'     => null,
		);
		$html   = $this->render_for_post( 'easyq/post-activity', $question, array( 'easyq/activity' => $change ) );
		$this->assertStringContainsString( '<time datetime=', $html, 'The change is told, without its user.' );
		$this->assertStringNotContainsString( 'Pat', $html );
		$this->assertStringNotContainsString( ' by ', $html );
	}

	public function test_the_list_without_answers_sorts_by_what_its_questions_lack(): void {
		$html = $this->render( '<!-- wp:easyq/sort-navigation /-->', new Route( 'unanswered' ) );

		$this->assertStringContainsString( 'Questions without a selected answer', $html );
		$this->assertStringContainsString( esc_url( add_query_arg( 'by', 'unselected', Routes::url( 'unanswered' ) ) ), $html );
	}

	public function test_the_title_outside_q_and_a_pages_is_the_questions(): void {
		$this->assertSame( 'Questions', \EasyQ\Blocks\Render\Widgets::title_of_page() );
	}

	public function test_the_address_of_a_conversation_names_the_other_user(): void {
		$this->set_permalink_structure( '/%postname%/' );

		$this->assertStringEndsWith( '/message/pat%20example/', Routes::url( 'message', 'pat example' ) );
		$this->set_permalink_structure( '' );
	}

	public function test_the_blocks_have_their_own_category_in_the_inserter(): void {
		$slugs = array_column( (array) apply_filters( 'block_categories_all', array(), new \WP_Block_Editor_Context() ), 'slug' );

		$this->assertContains( 'easyq', $slugs );
	}

	public function test_large_numbers_are_shown_in_thousands_while_the_setting_is_on(): void {
		$this->assertSame( '1.5k', \EasyQ\Blocks\Render::number( 1500 ) );
		Options::update( 'viewing', array( 'show_compact_numbers' => false ) );
		$this->assertSame( '1,500', \EasyQ\Blocks\Render::number( 1500 ) );
	}

	public function test_a_category_page_has_a_favorite_button_for_its_category(): void {
		Options::update( 'general', array( 'tags_or_categories' => 'c' ) );
		$category = Services::categories()->find( (int) Services::categories()->create( null, 'Birds' ) );
		$this->assertNotNull( $category );
		wp_set_current_user( (int) $this->user()->user_id );

		$html = $this->render( '<!-- wp:easyq/favorite-button /-->', new Route( 'category', $category ) );

		$this->assertStringContainsString( '"favoriteType":"category","favoriteId":' . $category->id, $html );
	}

	public function test_the_style_variations_of_block_themes_are_loaded_for_the_q_and_a_pages(): void {
		// A fresh registry, as in core's tests of styles: the queue of one test must not reach the pages of the next.
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Swapped and restored, as in core's tests.
		$styles                                = $GLOBALS['wp_styles'] ?? null;
		$GLOBALS['wp_styles']                  = new \WP_Styles();
		$GLOBALS['wp_styles']->default_version = get_bloginfo( 'version' );
		try {
			// As core registers it when it renders a block with a style variation (block-style-variations.php).
			wp_register_style( 'block-style-variation-styles', false, array( 'wp-block-library', 'global-styles' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Registered with the arguments of core.
			$this->assertFalse( wp_style_is( 'block-style-variation-styles', 'enqueued' ) );

			Templates::enqueue_style_variations();

			$this->assertTrue( wp_style_is( 'block-style-variation-styles', 'enqueued' ) );
		} finally {
			$GLOBALS['wp_styles'] = $styles;
		}
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public function test_a_related_question_and_the_answer_it_was_asked_about_name_each_other(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker, 'How do I feed the <walrus>?' );
		$answer   = $this->answer( $this->user(), $question, 'With a bucket & patience.' );
		$other    = $this->answer( $this->user(), $question, 'Another answer entirely.' );
		$related  = $this->post( Services::post_service()->create_question( $asker, 'Which bucket?', 'The answer says bucket.', '', array(), null, null, null, $answer ) );
		Services::post_service()->create_question( $this->user(), 'A waiting follow-up', 'x', '', array(), null, null, null, $answer, true );

		// The question names the question of the answer and leads to the answer.
		$status = $this->render_for_post( 'easyq/post-status', $related->id );
		$this->assertStringContainsString( 'Related to an answer for: <a href="' . esc_url( URLs::post( $answer ) ) . '">How do I feed the &lt;walrus&gt;?</a>', $status );
		$this->assertStringContainsString( 'easyq_show=' . $answer->id, $status );
		// The answer names the questions asked about it, not those that wait; another answer names none.
		$of_answer = $this->render_for_post( 'easyq/post-status', $answer->id );
		$this->assertStringContainsString( 'Related question: <a href="' . esc_url( URLs::question( $related ) ) . '">Which bucket?</a>', $of_answer );
		$this->assertSame( 1, substr_count( $of_answer, 'Related question:' ) );
		$this->assertSame( '', $this->render_for_post( 'easyq/post-status', $other->id ) );
		$this->assertSame( '', $this->render_for_post( 'easyq/post-status', $question->id ) );
		wp_set_current_user( $this->administrator() );
		$this->assertSame( 1, substr_count( $this->render_for_post( 'easyq/post-status', $answer->id ), 'Related question:' ), 'A waiting question is not named, also to a moderator.' );
		wp_set_current_user( 0 );

		// The form to ask shows the answer above its fields and sends it along.
		$form = static function ( mixed $follow ): string {
			$_GET['follow'] = $follow;
			$html           = do_blocks( '<!-- wp:easyq/ask-form /-->' );
			unset( $_GET['follow'] );

			return $html;
		};
		wp_set_current_user( (int) $asker->user_id );
		$asked = $form( (string) $answer->id );
		$this->assertMatchesRegularExpression( '~<p>Your question will be related to this answer:</p><blockquote class="wp-block-quote"><p>With a bucket &amp; patience\.</p>\s*</blockquote>~', $asked );
		$this->assertStringContainsString( 'name="follow" value="' . $answer->id . '"', $asked );
		$this->assertLessThan( strpos( $asked, 'name="title"' ), strpos( $asked, 'Your question will be related' ) );
		// A question, a post that is not there and no number are no answer to follow on from.
		foreach ( array( (string) $question->id, '999999', 'abc', array( (string) $answer->id ) ) as $wrong ) {
			$plain = $form( $wrong );
			$this->assertStringNotContainsString( 'Your question will be related', $plain );
			$this->assertStringNotContainsString( 'name="follow"', $plain );
			$this->assertStringContainsString( 'name="title"', $plain );
		}
		// Nor is the answer, once questions may not follow on from answers, or once it is hidden.
		Options::update( 'posting', array( 'follow_on_as' => false ) );
		$this->assertStringNotContainsString( 'With a bucket', $form( (string) $answer->id ) );
		Options::update( 'posting', array( 'follow_on_as' => true ) );
		// A visitor who may ask but not read questions is not shown the answer.
		Options::update(
			'permissions',
			array(
				'permit_post_q'      => \EasyQ\Users\Permits::ALL,
				'permit_view_q_page' => \EasyQ\Users\Permits::USERS,
			)
		);
		wp_set_current_user( 0 );
		$closed = $form( (string) $answer->id );
		$this->assertStringContainsString( 'name="title"', $closed );
		$this->assertStringNotContainsString( 'With a bucket', $closed );
		$this->assertStringNotContainsString( 'name="follow"', $closed );
		Options::update( 'permissions', array( 'permit_view_q_page' => \EasyQ\Users\Permits::ALL ) );
		wp_set_current_user( (int) $asker->user_id );
		Services::post_service()->set_answer_status( Actor::system(), $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		$this->assertStringNotContainsString( 'With a bucket', $form( (string) $answer->id ) );

		// With the answer hidden, the related question no longer names it.
		$this->assertSame( '', $this->render_for_post( 'easyq/post-status', $related->id ) );
	}

	public function test_moderators_see_the_flags_of_a_post_and_the_address_of_an_author_without_an_account(): void {
		$question = $this->ask( $this->user() );
		$guest    = $this->post( Services::post_service()->create_answer( new Actor( null, null, '203.0.113.5' ), $question, 'An answer from a visitor.', '', null, 'Pat <b>' ) );
		$member   = $this->answer( $this->user(), $question, 'An answer from a member.' );
		Services::votes()->flag( $this->user(), $guest, $question );
		Services::votes()->flag( $this->user(), $this->post( $guest->id ), $question );
		Services::votes()->flag( $this->user(), $question, $question );
		$status = fn ( Post $post ): string => $this->render_for_post( 'easyq/post-status', $post->id );
		$author = fn ( Post $post ): string => $this->render_for_post( 'easyq/post-author', $post->id );

		// Visitors and members see neither, as the REST API tells them neither.
		foreach ( array( 0, (int) $this->user()->user_id ) as $reader ) {
			wp_set_current_user( $reader );
			$this->assertStringNotContainsString( 'flag', $status( $guest ) );
			$this->assertStringNotContainsString( '203.0.113.5', $author( $guest ) );
			$this->assertStringNotContainsString( 'IP address', $author( $guest ) );
		}

		// A moderator sees the number of flags and the address, with a link to the posts of the address.
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertStringContainsString( '<span>2 flags</span>', $status( $guest ) );
		$this->assertStringContainsString( '<span>1 flag</span>', $status( $question ) );
		$this->assertSame( '', $status( $member ) );
		$this->assertStringContainsString( '<a href="' . esc_url( \EasyQ\Admin\Posts_Screen::url( array( 'ip' => '203.0.113.5' ) ) ) . '">IP address 203.0.113.5</a>', $author( $guest ) );
		$this->assertStringContainsString( 'Pat &lt;b&gt;', $author( $guest ) );
		// The address of a member is told nowhere.
		$this->assertStringNotContainsString( 'IP address', $author( $member ) );

		// Who may see addresses without moderating reads the address, without a link into the dashboard.
		Options::update( 'permissions', array( 'permit_anon_view_ips' => \EasyQ\Users\Permits::USERS ) );
		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertStringContainsString( '<span>IP address 203.0.113.5</span>', $author( $guest ) );
		$this->assertStringNotContainsString( 'wp-admin', $author( $guest ) );
		$this->assertStringNotContainsString( 'flag', $status( $guest ) );
		wp_set_current_user( 0 );
		$this->assertStringNotContainsString( 'IP address', $author( $guest ) );
	}
}
