<?php
/**
 * Tests for question lists.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Services;

/**
 * @covers \EasyQ\Posts\Question_Query
 */
final class Question_Query_Test extends Test_Case {

	/**
	 * Returns the IDs of a question list.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return int[]
	 */
	private function ids( array $args ): array {
		return array_map( static fn ( $post ): int => $post->id, Services::question_query()->find( $args )['posts'] );
	}

	public function test_a_list_takes_a_hundred_questions_a_page_at_most(): void {
		$author = $this->user();
		for ( $i = 0; $i < 101; $i++ ) {
			$this->ask( $author, "Question number $i of a long list" );
		}

		// The limit of the query, not of the REST argument: a block asks for its number directly.
		$this->assertCount( 100, $this->ids( array( 'per_page' => 500 ) ) );
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'questions' ) );
		$html = do_blocks( '<!-- wp:easyq/question-query {"query":{"perPage":500}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- /wp:easyq/question-query -->' );
		$this->assertSame( 100, substr_count( $html, 'of a long list' ) );
	}

	public function test_unanswered_lists_follow_their_conditions_and_leave_out_closed_questions(): void {
		$author    = $this->user();
		$no_answer = $this->ask( $author, 'Question without any answer' );
		$plain     = $this->ask( $author, 'Question with a plain answer' );
		$selected  = $this->ask( $author, 'Question with a selected answer' );
		$closed    = $this->ask( $author, 'Question that was closed' );
		$this->answer( $this->user(), $plain );
		$selected_a = $this->answer( $this->user(), $selected );
		Services::votes()->vote( $this->user(), $selected_a, 1 );
		Services::post_service()->select_answer( $author, $this->post( $selected->id ), $selected_a->id );
		Services::post_service()->close_with_note( Actor::system(), $closed, 'Closed.' );

		$this->assertSame( array( $no_answer->id ), $this->ids( array( 'source' => 'unanswered' ) ) );
		$this->assertEqualsCanonicalizing( array( $no_answer->id, $plain->id ), $this->ids( array( 'source' => 'unselected' ) ) );
		$this->assertEqualsCanonicalizing( array( $no_answer->id, $plain->id ), $this->ids( array( 'source' => 'unupvoted' ) ) );
		$this->assertContains( $closed->id, $this->ids( array( 'source' => 'recent' ) ) );
	}

	public function test_filters_by_author_and_by_parent_category(): void {
		$author = $this->user();
		$other  = $this->user();
		$parent = Services::categories()->create( null, 'Parent' );
		$this->assertIsInt( $parent );
		$child = Services::categories()->create( $parent, 'Child' );
		$this->assertIsInt( $child );
		$in_child = $this->ask( $author, 'Question in the child category', 'x', array(), $child );
		$by_other = $this->ask( $other, 'Question by another user' );

		$this->assertSame( array( $by_other->id ), $this->ids( array( 'user_id' => (int) $other->user_id ) ) );
		$this->assertSame( array( $in_child->id ), $this->ids( array( 'category_id' => $parent ) ) );
		$this->assertSame( array( $in_child->id ), $this->ids( array( 'category_id' => $child ) ) );
		$this->assertSame( array(), $this->ids( array( 'category_id' => 999999 ) ) );
	}

	public function test_finds_a_tag_whatever_its_case(): void {
		$question = $this->ask( $this->user(), 'A question with a tag', 'Text.', array( 'café' ) );

		// As Question2Answer finds the tag of a page in lower case (`qa_db_tag_recent_qs_selectspec()`).
		foreach ( array( 'café', 'CAFÉ', 'Café' ) as $tag ) {
			$this->assertSame( array( $question->id ), $this->ids( array( 'tag' => $tag ) ), $tag );
		}
		$this->assertSame( array(), $this->ids( array( 'tag' => 'cafe' ) ) );
	}

	public function test_sorts_by_hotness_and_views(): void {
		$author = $this->user();
		$first  = $this->ask( $author, 'First question asked' );
		$second = $this->ask( $author, 'Second question asked' );
		// Hotness values from the Question2Answer formula are large; fixed ones make the order clear.
		DB::wpdb()->update( Schema::table( 'posts' ), array( 'hotness' => 2.0 ), array( 'id' => $first->id ) );
		DB::wpdb()->update( Schema::table( 'posts' ), array( 'hotness' => 1.0 ), array( 'id' => $second->id ) );
		Services::posts()->increment_views( $first->id );
		Services::posts()->forget( $first->id );

		$this->assertSame( array( $second->id, $first->id ), $this->ids( array( 'source' => 'recent' ) ) );
		$this->assertSame( array( $first->id, $second->id ), $this->ids( array( 'source' => 'hot' ) ) );
		$this->assertSame( array( $first->id, $second->id ), $this->ids( array( 'source' => 'views' ) ) );
		$this->assertSame( 2, Services::question_query()->find( array( 'source' => 'views' ) )['total'] );
	}

	public function test_questions_of_a_category_three_levels_down_are_found_by_its_path(): void {
		$categories = Services::categories();
		$top        = $categories->create( null, 'Top' );
		$middle     = $categories->create( (int) $top, 'Middle' );
		$bottom     = $categories->create( (int) $middle, 'Bottom' );
		$this->assertIsInt( $bottom );
		$question = $this->ask( $this->user(), 'A question three levels down', 'Text.', array(), $bottom );

		$found = Services::question_query()->find( array( 'category_id' => $bottom ) );

		$this->assertSame( array( $question->id ), array_map( static fn ( $post ): int => $post->id, $found['posts'] ) );
	}

	/**
	 * Returns the statements a list sends to the posts table.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return string[]
	 */
	private function statements( array $args ): array {
		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			if ( str_contains( $query, Schema::table( 'posts' ) ) && ! str_contains( $query, 'WHERE id IN' ) ) {
				$log[] = $query;
			}
			return $query;
		};
		// Once before: the first list after a new post stores the count the next ones read.
		Services::question_query()->find( $args );
		add_filter( 'query', $record );
		Services::question_query()->find( $args );
		remove_filter( 'query', $record );

		return $log;
	}

	public function test_every_list_reads_its_page_through_an_index_and_takes_its_total_from_a_kept_count(): void {
		// F-353: on a site with 200,000 questions every list read the whole table for its total, and the hot list sorted every question.
		$category = Services::categories()->create( null, 'Kept' );
		$this->assertIsInt( $category );
		$this->ask( $this->user(), 'Question with a tag in a category', 'x', array( 'kept' ), $category );

		$indexes = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The indexes of the installed table.
		foreach ( DB::wpdb()->get_results( DB::wpdb()->prepare( 'SHOW INDEX FROM %i', Schema::table( 'posts' ) ) ) as $row ) {
			$indexes[ $row->Key_name ][ (int) $row->Seq_in_index ] = $row->Column_name; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Columns of SHOW INDEX.
		}

		$sources = \EasyQ\Posts\Question_Query::sources();
		$this->assertGreaterThanOrEqual( 8, count( $sources ) );
		foreach ( $sources as $source ) {
			$kept = ! in_array( $source, array( 'unanswered', 'unselected', 'unupvoted' ), true );
			foreach ( array( array(), array( 'category_id' => $category ), array( 'tag' => 'kept' ), array( 'user_id' => 1 ), array( 'favorites_of' => 1 ) ) as $filter ) {
				$label      = $source . ' ' . wp_json_encode( $filter );
				$statements = $this->statements( array( 'source' => $source ) + $filter );
				$counting   = array_values( array_filter( $statements, static fn ( string $query ): bool => str_contains( $query, 'COUNT(' ) ) );
				$listing    = array_values( array_filter( $statements, static fn ( string $query ): bool => str_starts_with( $query, 'SELECT p.id' ) ) );
				$this->assertCount( 1, $listing, $label );
				$this->assertStringNotContainsString( ' OR ', $listing[0], "$label: a condition that is switched off inside the statement hides the index." );
				if ( array() === $filter || ( $kept && ! isset( $filter['user_id'] ) && ! isset( $filter['favorites_of'] ) ) ) {
					$this->assertSame( array(), $counting, "$label: the total is a count the site keeps." );
				}

				if ( array() !== $filter ) {
					continue;
				}
				// What the statement compares and then orders by is an index of the table, in this order.
				$this->assertSame( 1, preg_match( '/ORDER BY (.+) LIMIT/', $listing[0], $order ), $label );
				$order = array_map( static fn ( string $part ): string => (string) preg_replace( '/^p\.(\w+) DESC$/', '$1', trim( $part ) ), explode( ',', $order[1] ) );
				$this->assertSame( 'id', array_pop( $order ), "$label: the ID ends the order, as it ends every index." );
				preg_match_all( '/p\.(\w+) (?:= |IS NULL)/', $listing[0], $compared );
				$compared = array_values( array_diff( $compared[1], array( 'closed_by_id' ) ) );
				$served   = array_filter(
					$indexes,
					static function ( array $columns ) use ( $compared, $order ): bool {
						$columns = array_values( $columns );
						$first   = array_slice( $columns, 0, count( $compared ) );
						sort( $first );
						sort( $compared );
						return $first === $compared && array_slice( $columns, count( $compared ) ) === $order;
					}
				);
				$this->assertNotEmpty( $served, "$label: no index has " . implode( ', ', $compared ) . ' and then ' . implode( ', ', $order ) . '.' );
			}
		}

		// The questions of a tag by time come from the index of the tags, which keeps the time.
		$this->assertStringContainsString( 'ORDER BY t.post_created DESC, t.post_id DESC', $this->statements( array( 'tag' => 'kept' ) )[0] );
	}

	public function test_the_total_of_a_list_is_the_number_of_its_questions(): void {
		$author   = $this->user();
		$category = Services::categories()->create( null, 'Counted' );
		$this->assertIsInt( $category );
		$selected = $this->ask( $author, 'Question with a selected answer that has a vote', 'x', array( 'counted', 'first' ), $category );
		$upvoted  = $this->ask( $author, 'Question with an answer that has a vote', 'x', array( 'counted' ), $category );
		$answered = $this->ask( $this->user(), 'Question with a plain answer', 'x', array( 'counted' ) );
		$this->ask( $this->user(), 'Question without an answer', 'x', array( 'other' ), $category );
		$chosen = $this->answer( $this->user(), $selected );
		Services::votes()->vote( $this->user(), $chosen, 1 );
		Services::post_service()->select_answer( $author, $this->post( $selected->id ), $chosen->id );
		Services::votes()->vote( $this->user(), $this->answer( $this->user(), $upvoted ), 1 );
		$this->answer( $this->user(), $answered );
		Services::favorites()->set( $author, 'question', $selected->id, true );
		Services::favorites()->set( $author, 'question', $answered->id, true );

		$filters = array(
			'no filter'                => array(),
			'a category'               => array( 'category_id' => $category ),
			'a tag'                    => array( 'tag' => 'counted' ),
			'a tag in a category'      => array(
				'tag'         => 'counted',
				'category_id' => $category,
			),
			'an author'                => array( 'user_id' => (int) $author->user_id ),
			'the favorites'            => array( 'favorites_of' => (int) $author->user_id ),
			'the favorites with a tag' => array(
				'favorites_of' => (int) $author->user_id,
				'tag'          => 'first',
			),
		);
		$check   = function () use ( $filters ): array {
			$totals = array();
			foreach ( \EasyQ\Posts\Question_Query::sources() as $source ) {
				foreach ( $filters as $name => $filter ) {
					$found = Services::question_query()->find( array( 'source' => $source ) + $filter );
					$this->assertSame( count( $found['posts'] ), $found['total'], "$source with $name" );
					$totals[ $source ][ $name ] = $found['total'];
				}
			}
			return $totals;
		};

		$totals = $check();
		$this->assertSame(
			array( 4, 4, 4, 4, 4, 1, 3, 2 ),
			array_map( static fn ( string $source ): int => $totals[ $source ]['no filter'], array( 'recent', 'hot', 'votes', 'answers', 'views', 'unanswered', 'unselected', 'unupvoted' ) )
		);
		$this->assertSame( 3, $totals['recent']['a category'] );
		$this->assertSame( 3, $totals['hot']['a tag'] );
		$this->assertSame( 2, $totals['unselected']['a category'] );
		$this->assertSame( 2, $totals['recent']['the favorites'] );

		// A hidden question leaves every total.
		Services::post_service()->set_question_status( \EasyQ\Actor::system(), $this->post( $upvoted->id ), \EasyQ\Posts\Post::STATUS_HIDDEN );
		$totals = $check();
		$this->assertSame( 3, $totals['recent']['no filter'] );
		$this->assertSame( 2, $totals['views']['a category'] );
		$this->assertSame( 2, $totals['votes']['a tag'] );
		$this->assertSame( 1, $totals['unupvoted']['a category'] );
	}
}
