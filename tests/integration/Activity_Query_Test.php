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

	public function test_a_comment_under_a_hidden_answer_is_left_out(): void {
		$author   = $this->user();
		$question = $this->ask( $this->user(), 'A question whose answer gets hidden' );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $author, $question, $answer );
		Services::post_service()->edit_comment( $this->user(), $comment, $question, $answer, 'The comment after a change by someone else.', '', null );
		$this->assertCount( 1, $this->query->recent( array( 'comments' ), array(), 10 ) );
		$this->assertSame( array( $comment->id ), array_map( static fn ( Activity_Item $item ): int => $item->post_id, $this->query->recent( array( 'edits' ), array(), 10 ) ) );
		$this->assertSame( 1, $this->query->by_user( 'comments', (int) $author->user_id, 1, 10 )['total'] );

		Services::post_service()->set_answer_status( Actor::system(), $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );

		$this->assertTrue( $this->post( $comment->id )->is_visible(), 'The comment itself is not hidden.' );
		$this->assertSame( array(), $this->query->recent( array( 'comments' ), array(), 10 ) );
		$this->assertSame( array(), $this->query->recent( array( 'edits' ), array(), 10 ) );
		$this->assertSame( 0, $this->query->by_user( 'comments', (int) $author->user_id, 1, 10 )['total'] );
		$this->assertSame( array( $question->id ), array_map( static fn ( Activity_Item $item ): int => $item->post_id, $this->query->recent( Activity_Query::KINDS, array(), 10 ) ) );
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

	public function test_every_kind_of_activity_reads_its_newest_posts_through_an_index(): void {
		// F-354: on a site with 600,000 answers the start page took ten seconds. Each statement carried its
		// filters switched off, and the database joined every answer to its question before it sorted.
		$author   = $this->user();
		$category = Services::categories()->create( null, 'Indexed' );
		$this->assertIsInt( $category );
		$question = $this->ask( $author, 'Question with every kind of activity', 'x', array(), $category );
		$answer   = $this->answer( $author, $question );
		$this->comment( $author, $question, $answer );
		Services::post_service()->edit_answer( $author, $this->post( $answer->id ), $question, 'The answer after a change.', '', null );

		$indexes = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The indexes of the installed table.
		foreach ( DB::wpdb()->get_results( DB::wpdb()->prepare( 'SHOW INDEX FROM %i', Schema::table( 'posts' ) ) ) as $row ) {
			$indexes[ $row->Key_name ][] = $row->Column_name; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Columns of SHOW INDEX.
		}

		$log     = array();
		$record  = static function ( string $query ) use ( &$log ): string {
			if ( str_contains( $query, ' AS question_id' ) || str_starts_with( $query, 'SELECT COUNT(*)' ) ) {
				$log[] = $query;
			}
			return $query;
		};
		$filters = array(
			array(),
			array( 'category_id' => $category ),
			array( 'user_id' => (int) $author->user_id ),
			array(
				'category_id' => $category,
				'user_id'     => (int) $author->user_id,
			),
		);
		add_filter( 'query', $record );
		foreach ( $filters as $filter ) {
			$this->assertNotEmpty( $this->query->recent( Activity_Query::KINDS, $filter, 10 ) );
		}
		foreach ( array( 'questions', 'answers', 'comments' ) as $kind ) {
			$found = $this->query->by_user( $kind, (int) $author->user_id, 1, 10 );
			$this->assertSame( 1, $found['total'], $kind );
			$this->assertCount( 1, $found['items'], $kind );
		}
		remove_filter( 'query', $record );

		// Each kind of a user's posts is read and counted, but for the answers, whose total the points keep (F-364).
		$this->assertCount( count( Activity_Query::KINDS ) * count( $filters ) + 5, $log );
		$orders = array();
		foreach ( $log as $statement ) {
			$this->assertStringNotContainsString( '= 0 OR', $statement, 'A filter that is switched off inside the statement hides the index.' );
			if ( 1 !== preg_match( '/ORDER BY (.+) LIMIT/', $statement, $order ) ) {
				continue;
			}
			// What the statement orders by, after the type it compares, is an index of the table that ends with the ID.
			$alias   = substr( $order[1], 0, 1 );
			$columns = array_map( static fn ( string $part ): string => (string) preg_replace( '/^\w\.(\w+) DESC$/', '$1', trim( $part ) ), explode( ',', $order[1] ) );
			$this->assertSame( 'id', array_pop( $columns ), $statement );
			if ( 1 === preg_match( "/ $alias\\.type = '/", $statement ) ) {
				array_unshift( $columns, 'type' );
			}
			$this->assertContains( $columns, $indexes, $statement );
			$orders[ implode( ', ', $columns ) ] = true;
		}
		$this->assertSame( array( 'type, created', 'updated, type' ), array_keys( $orders ) );
	}
	public function test_each_kind_of_activity_reads_its_posts_before_their_questions_whatever_the_statistics_say(): void {
		// F-494: on a site with 319,050 questions the newest answers read 1,732,874 rows after a bulk load. The
		// optimizer read the questions first, through `type_hotness` into a temporary table and a filesort, because
		// the statistics InnoDB sampled made that look cheap. Here few questions are visible and answers under hidden ones fill
		// the table, which makes the questions first the plan the optimizer likes; the statement must keep
		// the posts of the kind first, so the newest of them end the read after the rows of one page.
		$wpdb  = DB::wpdb();
		$posts = Schema::table( 'posts' );
		$add   = static function ( string $type, int $parent_id, int $ago ) use ( $wpdb, $posts ): int {
			$time = gmdate( 'Y-m-d H:i:s', time() - $ago );
			$row  = array(
				'type'      => $type,
				'parent_id' => $parent_id ? $parent_id : null,
				'title'     => str_starts_with( $type, 'Q' ) ? "Question $ago" : null,
				'created'   => $time,
				'updated'   => 'Q_HIDDEN' === $type ? null : $time,
			);
			$wpdb->insert( $posts, $row );
			return (int) $wpdb->insert_id;
		};
		for ( $i = 0; $i < 3; $i++ ) {
			$add( 'Q', 0, $i );
		}
		for ( $i = 0; $i < 20; $i++ ) {
			$question = $add( 'Q_HIDDEN', 0, 10 + $i );
			for ( $j = 0; $j < 50; $j++ ) {
				$answer = $add( 'A', $question, 1000 + 50 * $i + $j );
			}
			$add( 'C', $answer, 1000 + 50 * $i + 50 );
		}

		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			if ( str_contains( $query, ' AS question_id' ) ) {
				$log[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		$this->query->recent( Activity_Query::KINDS, array(), 10 );
		remove_filter( 'query', $record );

		$this->assertCount( count( Activity_Query::KINDS ), $log );
		foreach ( $log as $statement ) {
			$explain = (array) $wpdb->get_results( 'EXPLAIN ' . $statement, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement the plugin prepared and sent.
			$first   = (string) preg_replace( '/^SELECT .*? FROM `[^`]+` AS (\w+).*$/s', '$1', $statement );
			$this->assertSame( $first, $explain[0]['table'] ?? null, "The posts of the kind are read first: $statement" );
			foreach ( $explain as $index => $row ) {
				$this->assertStringNotContainsString( 'temporary', (string) $row['Extra'], $statement );
				$this->assertStringNotContainsString( 'filesort', (string) $row['Extra'], $statement );
				if ( 0 < $index ) {
					$this->assertSame( array( 'eq_ref', 'PRIMARY' ), array( $row['type'], $row['key'] ), "The parent and the question of each post are read by their key: $statement" );
				}
			}
		}
	}
}
