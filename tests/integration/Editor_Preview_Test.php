<?php
/**
 * Tests for the previews of blocks in the editor.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Editor_Preview;
use WP_Block_Type_Registry;
use WP_REST_Request;

/**
 * The editor shows a block as the server renders it: the block renderer of core gets the post
 * and the user of the block context of the editor with the request, and hands them to the block.
 *
 * @covers \EasyQ\Blocks\Editor_Preview
 */
final class Editor_Preview_Test extends REST_Test_Case {

	/**
	 * Asks the block renderer of core for a block, as the editor does.
	 *
	 * @param string $name    Block name.
	 * @param mixed  $context Context the editor names, null for none.
	 * @param string $route   Route prefix.
	 * @return string HTML.
	 */
	private function preview( string $name, mixed $context = null, string $route = '/wp/v2/block-renderer/' ): string {
		$request = new WP_REST_Request( 'POST', $route . $name );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array() );
		if ( null !== $context ) {
			$request->set_param( Editor_Preview::PARAM, $context );
		}
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status(), $name );
		$this->assertFalse( Editor_Preview::active(), 'The preview ends with its request.' );

		return $this->data( $response )['rendered'];
	}

	public function test_a_block_is_previewed_for_the_post_and_the_user_of_its_context(): void {
		$author   = $this->user();
		$question = $this->ask( $author, 'How do I preview the walrus?' );
		$answer   = $this->answer( $this->user(), $question, 'Feed it first.' );
		$this->comment( $this->user(), $question, $answer );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$of_question = array(
			'easyq/postId' => $question->id,
			'easyq/userId' => $author->user_id,
		);

		// Every block of the plugin answers the block renderer, with and without a context.
		$names = array();
		foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $name ) {
			if ( str_starts_with( $name, 'easyq/' ) ) {
				$names[] = $name;
				$this->preview( $name );
				$this->preview( $name, $of_question );
			}
		}
		$this->assertGreaterThan( 50, count( $names ) );

		// The blocks that showed only their name in the editor render what the page shows.
		$expected = array(
			'easyq/post-title'      => 'How do I preview the walrus?',
			'easyq/post-votes'      => '<button',
			'easyq/post-actions'    => '<button',
			'easyq/post-author'     => get_userdata( $author->user_id )->display_name,
			'easyq/post-tags'       => 'rel="tag"',
			'easyq/breadcrumbs'     => 'How do I preview the walrus?',
			'easyq/answer-form'     => '<textarea',
			'easyq/favorite-button' => '<button',
			'easyq/user-navigation' => '<a ',
			'easyq/user-stats'      => '<dt>',
			'easyq/user-wall'       => '<form',
		);
		foreach ( $expected as $name => $part ) {
			$this->assertStringContainsString( $part, $this->preview( $name, $of_question ), $name );
			$this->assertSame( '', $this->preview( $name ), $name . ' has nothing to show without its post or user.' );
			// The page is rendered as before: a block alone has no post and no user.
			$this->assertSame( '', do_blocks( '<!-- wp:' . $name . ' /-->' ), $name );
		}

		// The post of the context, not another one.
		$of_answer = array( 'easyq/postId' => $answer->id );
		$this->assertStringContainsString( 'Feed it first.', $this->preview( 'easyq/post-content', $of_answer ) );
		$this->assertStringContainsString( '<textarea', $this->preview( 'easyq/comment-form', $of_answer ) );

		// A value that is no ID, and a key the editor may not name, change nothing.
		foreach ( array( 'x', array( 'easyq/postId' => array( $question->id ) ), array( 'easyq/postId' => -1 ), array( 'easyq/postId' => 'abc' ), array( 'postId' => $question->id ), array( 'easyq/listId' => 7 ) ) as $wrong ) {
			$this->assertSame( '', $this->preview( 'easyq/post-title', $wrong ) );
		}
		$given = array();
		$spy   = static function ( $context ) use ( &$given ) {
			$given = $context;

			return $context;
		};
		add_filter( 'render_block_context', $spy, 99 );
		$this->preview( 'easyq/post-title', $of_question + array( 'easyq/listId' => 7 ) );
		remove_filter( 'render_block_context', $spy, 99 );
		$this->assertSame( $of_question, array_intersect_key( $given, $of_question + array( 'easyq/listId' => 0 ) ) );
	}

	public function test_a_preview_shows_no_post_and_no_user_its_reader_may_not_see(): void {
		$question = $this->ask( $this->user(), 'A hidden walrus' );
		$hidden   = array( 'easyq/postId' => $question->id );
		$author   = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->assertStringContainsString( 'A hidden walrus', $this->preview( 'easyq/post-title', $hidden ) );

		wp_set_current_user( $this->administrator() );
		$this->assertSame( 200, $this->request( 'PATCH', '/questions/' . $question->id, array( 'status' => 'hidden' ) )->get_status() );
		wp_set_current_user( $author );
		$this->assertSame( '', $this->preview( 'easyq/post-title', $hidden ) );
		$this->assertSame( '', $this->preview( 'easyq/post-content', $hidden ) );

		// Who may not edit posts gets no preview at all, as from core.
		wp_set_current_user( self::factory()->user->create() );
		$request = new WP_REST_Request( 'POST', '/wp/v2/block-renderer/easyq/post-title' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array() );
		$request->set_param( Editor_Preview::PARAM, $hidden );
		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertFalse( Editor_Preview::active() );
	}

	public function test_only_the_block_renderer_of_core_previews_and_only_blocks_of_easyq(): void {
		$question = $this->ask( $this->user(), 'The walrus of the page' );
		$context  = array( 'easyq/postId' => $question->id );
		wp_set_current_user( $this->administrator() );
		$seen = array();
		$spy  = static function ( $value ) use ( &$seen ) {
			$seen[] = Editor_Preview::active();

			return $value;
		};

		// Another block, and another route, are no preview of easyQ.
		add_filter( 'render_block_context', $spy );
		$this->preview( 'core/archives', $context );
		$this->assertSame( array( false ), $seen );
		remove_filter( 'render_block_context', $spy );
		$get = new WP_REST_Request( 'GET', '/easyq/v1/questions' );
		$get->set_param( Editor_Preview::PARAM, $context );
		rest_get_server()->dispatch( $get );
		$this->assertSame( '', do_blocks( '<!-- wp:easyq/post-title /-->' ) );

		// The route in another case is the same route, as core matches it.
		$this->assertStringContainsString( 'The walrus of the page', $this->preview( 'easyq/post-title', $context, '/WP/V2/block-renderer/' ) );

		// After a preview the page renders without its context.
		$this->preview( 'easyq/post-title', $context );
		$this->assertSame( '', do_blocks( '<!-- wp:easyq/post-title /-->' ) );
	}

	public function test_blocks_without_content_in_the_editor_show_an_example_there_and_only_there(): void {
		wp_set_current_user( $this->administrator() );

		// The pagination, as the Query Pagination block of core previews its links.
		$pagination = $this->preview( 'easyq/query-pagination' );
		$this->assertStringContainsString( 'wp-block-query-pagination-previous', $pagination );
		$this->assertStringContainsString( 'wp-block-query-pagination-next', $pagination );
		$this->assertSame( 3, preg_match_all( '~class="page-numbers~', $pagination ) );
		$this->assertSame( '', do_blocks( '<!-- wp:easyq/query-pagination /-->' ) );

		// The message of an empty list.
		$this->assertStringContainsString( 'No questions found.', $this->preview( 'easyq/query-no-results' ) );

		// The form a link of an email opens.
		$this->assertStringContainsString( 'Stop the emails', $this->preview( 'easyq/unsubscribe' ) );
		$this->assertStringContainsString( 'This link is not valid.', do_blocks( '<!-- wp:easyq/unsubscribe /-->' ) );
	}

	public function test_the_editor_names_the_context_the_server_takes(): void {
		$script = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/editor/edit.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( 1, preg_match( '~const PREVIEW_CONTEXT = \[([^\]]+)\];~', $script, $match ) );
		$this->assertSame( Editor_Preview::KEYS, array_map( static fn ( string $key ): string => trim( $key, " '\n\t" ), explode( ',', $match[1] ) ) );
		$this->assertStringContainsString( Editor_Preview::PARAM . ': previewContext', $script );

		// No block keeps a preview of its own beside the one of the server.
		$this->assertStringNotContainsString( 'FieldPreview', $script );
	}
}
