<?php
/**
 * Tests for activity lists.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Posts\Activity_Item;
use EasyQ\Posts\Activity_Query;
use EasyQ\Posts\Post;
use EasyQ\Services;

/**
 * @covers \EasyQ\Posts\Activity_Query
 * @covers \EasyQ\Posts\Activity_Item
 */
final class Activity_Query_Test extends Test_Case {

	/**
	 * Query under test.
	 *
	 * @var Activity_Query
	 */
	private Activity_Query $query;

	public function set_up(): void {
		parent::set_up();
		$this->query = Services::activity_query();
	}

	/**
	 * Moves the creation time of a post into the past.
	 *
	 * @param Post $post    Post.
	 * @param int  $seconds Seconds ago.
	 */
	private function age( Post $post, int $seconds ): void {
		$wpdb = DB::wpdb();
		$time = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created = %s WHERE id = %d', Schema::table( 'posts' ), $time, $post->id ) );
		Services::posts()->forget( $post->id );
	}

	public function test_lists_one_item_per_question_with_the_latest_activity(): void {
		$author   = $this->user();
		$first    = $this->ask( $author, 'The first question of the activity list' );
		$second   = $this->ask( $author, 'The second question of the activity list' );
		$answer   = $this->answer( $this->user(), $first );
		$question = $this->ask( $author, 'A question with a comment' );
		$comment  = $this->comment( $this->user(), $question, $question );
		$this->age( $first, 3000 );
		$this->age( $second, 2000 );
		$this->age( $answer, 1000 );
		$this->age( $question, 500 );

		$items = $this->query->recent( Activity_Query::KINDS, array(), 10 );

		$this->assertSame( array( $question->id, $first->id, $second->id ), array_map( static fn ( Activity_Item $item ): int => $item->question_id, $items ) );
		$this->assertSame( $comment->id, $items[0]->post_id );
		$this->assertSame( 'C', $items[0]->base_type );
		$this->assertSame( $answer->id, $items[1]->post_id );
		$this->assertSame( 'answered', $items[1]->label() );
		$this->assertSame( 'asked', $items[2]->label() );
	}

	public function test_a_post_edited_right_after_it_was_written_is_listed_as_written(): void {
		// As Question2Answer: an edit by the author within minutes counts as the post itself.
		$created = new Activity_Item( 7, 70, 'A', '2026-01-01 10:00:00', null, 5 );
		$edited  = new Activity_Item( 7, 70, 'A', '2026-01-01 10:01:00', Post::UPDATE_CONTENT, 5 );

		$this->assertSame( array( $created ), Activity_Query::sort_and_dedupe( array( $edited, $created ) ) );
	}

	public function test_a_reshown_question_is_named_so_also_for_its_author(): void {
		$question = $this->ask( $this->user() );

		$this->assertSame( 'reshown', ( new Activity_Item( $question->id, $question->id, 'Q', '2026-01-01 10:00:00', Post::UPDATE_VISIBLE, 5 ) )->label( $question ) );
		$own = new Activity_Item( $question->id, $question->id, 'Q', '2026-01-01 10:00:00', Post::UPDATE_VISIBLE, 5, true );
		$this->assertSame( 'your question reshown', $own->label( $question ) );
		Services::post_service()->set_question_status( Actor::system(), $question, Post::STATUS_HIDDEN );
		$this->assertSame( 'your question hidden', $own->label( $this->post( $question->id ) ) );
	}

	public function test_lists_answers_or_comments_only(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$this->comment( $this->user(), $question, $answer );

		$answers  = $this->query->recent( array( 'answers' ), array(), 10 );
		$comments = $this->query->recent( array( 'comments' ), array(), 10 );

		$this->assertSame( array( $answer->id ), array_map( static fn ( Activity_Item $item ): int => $item->post_id, $answers ) );
		$this->assertCount( 1, $comments );
		$this->assertSame( $question->id, $comments[0]->question_id );
	}

	public function test_hidden_posts_and_posts_of_hidden_questions_are_left_out(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$visible  = $this->ask( $this->user(), 'A visible question stays in the list' );
		$hidden   = $this->answer( $this->user(), $visible );
		Services::post_service()->set_question_status( Actor::system(), $this->post( $question->id ), Post::STATUS_HIDDEN );
		Services::post_service()->set_answer_status( Actor::system(), $this->post( $hidden->id ), $this->post( $visible->id ), Post::STATUS_HIDDEN );

		$items = $this->query->recent( Activity_Query::KINDS, array(), 10 );

		// Two answers are left out for two reasons: one is hidden itself, the other is shown and its question is hidden.
		$this->assertTrue( $this->post( $hidden->id )->is_hidden() );
		$this->assertTrue( $this->post( $answer->id )->is_visible() );
		$this->assertSame( array( $visible->id ), array_map( static fn ( Activity_Item $item ): int => $item->question_id, $items ) );
		$this->assertSame( array( $visible->id ), array_map( static fn ( Activity_Item $item ): int => $item->post_id, $items ), 'The visible question is listed for itself, not for its hidden answer.' );
		$this->assertSame( array(), $this->query->recent( array( 'answers' ), array(), 10 ) );
	}

	public function test_edits_are_activity_of_the_editor(): void {
		$author   = $this->user();
		$editor   = $this->user( 'editor' );
		$question = $this->ask( $author );
		$this->age( $question, 3600 );
		Services::post_service()->edit_question( $editor, $this->post( $question->id ), 'An edited title for the activity', 'New content.', '', array( 'widgets' ), null );

		$items = $this->query->recent( Activity_Query::KINDS, array(), 10 );

		$this->assertSame( Post::UPDATE_CONTENT, $items[0]->update_type );
		$this->assertSame( $editor->user_id, $items[0]->user_id );
		$this->assertSame( 'edited', $items[0]->label() );
		$this->assertCount( 1, $this->query->recent( Activity_Query::KINDS, array( 'user_id' => $editor->user_id ), 10 ) );
	}

	public function test_a_quick_edit_by_the_author_shows_as_the_creation(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		Services::post_service()->edit_question( $author, $this->post( $question->id ), 'A title fixed right after asking', 'Content.', '', array( 'widgets' ), null );

		$items = $this->query->recent( Activity_Query::KINDS, array(), 10 );

		$this->assertCount( 1, $items );
		$this->assertNull( $items[0]->update_type );
	}

	public function test_filters_by_user_and_category(): void {
		$category = Services::categories()->create( null, 'Hardware' );
		$this->assertIsInt( $category );
		$author = $this->user();
		$in     = $this->ask( $author, 'A question inside the category', 'Content.', array(), $category );
		$this->ask( $this->user(), 'A question outside the category' );

		$by_category = $this->query->recent( Activity_Query::KINDS, array( 'category_id' => $category ), 10 );
		$by_user     = $this->query->recent( Activity_Query::KINDS, array( 'user_id' => $author->user_id ), 10 );

		$this->assertSame( array( $in->id ), array_map( static fn ( Activity_Item $item ): int => $item->question_id, $by_category ) );
		$this->assertSame( array( $in->id ), array_map( static fn ( Activity_Item $item ): int => $item->question_id, $by_user ) );
		$this->assertSame( array(), $this->query->recent( Activity_Query::KINDS, array( 'category_id' => 999999 ), 10 ) );
	}

	public function test_lists_the_answers_of_a_user_page_by_page(): void {
		$author   = $this->user();
		$question = $this->ask( $this->user() );
		$answers  = array();
		foreach ( array( 3000, 2000, 1000 ) as $age ) {
			$answer    = $this->answer( $author, $question, "An answer written $age seconds ago." );
			$answers[] = $answer->id;
			$this->age( $answer, $age );
		}

		$first  = $this->query->by_user( 'answers', (int) $author->user_id, 1, 2 );
		$second = $this->query->by_user( 'answers', (int) $author->user_id, 2, 2 );

		$this->assertSame( 3, $first['total'] );
		$this->assertSame( array( $answers[2], $answers[1] ), array_map( static fn ( Activity_Item $item ): int => $item->post_id, $first['items'] ) );
		$this->assertSame( array( $answers[0] ), array_map( static fn ( Activity_Item $item ): int => $item->post_id, $second['items'] ) );
		$this->assertSame( 0, $this->query->by_user( 'edits', (int) $author->user_id, 1, 2 )['total'] );
	}

	public function test_items_survive_the_block_context(): void {
		$item = new Activity_Item( 1, 2, 'A', '2026-10-14 10:00:00', Post::UPDATE_SELECTED, 3 );

		$copy = Activity_Item::from_context( 1, $item->to_context() );

		$this->assertEquals( $item, $copy );
		$this->assertSame( 'answer selected', $item->label() );
		$this->assertNull( Activity_Item::from_context( 1, 'invalid' ) );
	}

	public function test_every_activity_has_a_sentence_that_says_what_its_label_says(): void {
		// The kinds of activity, read from the plugin: the base types, every kind of change of a
		// post and of the streams of updates, and the creation (null).
		$changes = array( null );
		foreach ( ( new \ReflectionClass( Post::class ) )->getConstants() as $name => $value ) {
			if ( str_starts_with( $name, 'UPDATE_' ) && is_string( $value ) ) {
				$changes[] = $value;
			}
		}
		foreach ( ( new \ReflectionClass( \EasyQ\Updates\Updates::class ) )->getConstants() as $value ) {
			if ( is_string( $value ) && 1 === preg_match( '/^[A-Z]$/', $value ) ) {
				$changes[] = $value;
			}
		}
		$this->assertGreaterThanOrEqual( 11, count( $changes ) );

		// The post in each state that changes the words: open, closed, hidden.
		$editor = $this->user( 'editor' );
		$open   = $this->ask( $this->user() );
		$closed = $this->ask( $this->user(), 'Which theme fits a Q&A site?' );
		Services::post_service()->close_with_note( $editor, $closed, 'Closed by hand.' );
		$hidden = $this->ask( $this->user(), 'How do I hide a question?' );
		Services::post_service()->set_question_status( $editor, $hidden, Post::STATUS_HIDDEN );
		$posts = array( $this->post( $open->id ), $this->post( $closed->id ), $this->post( $hidden->id ) );
		$this->assertTrue( $posts[1]->is_closed() );
		$this->assertTrue( $posts[2]->is_hidden() );

		$labels = array();
		$wrong  = array();
		foreach ( array( Post::QUESTION, Post::ANSWER, Post::COMMENT ) as $base ) {
			foreach ( $changes as $change ) {
				foreach ( array( false, true ) as $personal ) {
					foreach ( $posts as $post ) {
						$item  = new Activity_Item( 7, $post->id, $base, '2026-01-01 10:00:00', $change, 5, $personal );
						$label = $item->label( $post );
						$key   = ( $personal ? 'own-' : '' ) . $base . '-' . (string) $change;
						// One sentence per activity, which begins as its label and leaves the rest to the placeholders.
						if ( $label . ' %1$s by %2$s' !== $item->sentence( $post, true ) || $label . ' %s' !== $item->sentence( $post, false ) ) {
							$wrong[] = "$key: $label / " . $item->sentence( $post, true ) . ' / ' . $item->sentence( $post, false );
						}
						$labels[ $label ] = true;
					}
				}
			}
		}

		$this->assertSame( array(), $wrong );
		// Each kind has its own words; the default `edited` is not all there is.
		$this->assertGreaterThanOrEqual( 30, count( $labels ) );
		foreach ( array( 'asked', 'closed', 'reopened', 'answer selected', 'comment moved', 'your question hidden', 'your answer reshown', 'your comment followed', 'asked on your answer' ) as $expected ) {
			$this->assertArrayHasKey( $expected, $labels );
		}
	}
}
