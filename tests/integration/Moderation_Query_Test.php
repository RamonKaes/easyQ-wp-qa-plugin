<?php
/**
 * Tests for the moderation lists.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Schema;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Users\Levels;

/**
 * @covers \EasyQ\Posts\Moderation_Query
 * @covers \EasyQ\Users\Permissions::category_scope
 */
final class Moderation_Query_Test extends Test_Case {

	/**
	 * Returns the IDs of a view.
	 *
	 * @param Actor                $actor Moderator.
	 * @param array<string, mixed> $args  Query arguments.
	 * @return int[]
	 */
	private function ids( Actor $actor, array $args = array() ): array {
		return array_map( static fn ( Post $post ): int => $post->id, Services::moderation_query()->find( $actor, $args + array( 'per_page' => 100 ) )['posts'] );
	}

	/**
	 * Creates a category and fails the test if that does not work.
	 *
	 * @param int|null $parent_id Parent ID.
	 * @param string   $title     Name.
	 * @return int
	 */
	private function category( ?int $parent_id, string $title ): int {
		$id = Services::categories()->create( $parent_id, $title );
		$this->assertIsInt( $id );

		return $id;
	}

	public function test_lists_each_view_for_moderators_everywhere(): void {
		$admin    = Actor::user( $this->administrator() );
		$visible  = $this->ask( $this->user(), 'A visible question here' );
		$answer   = $this->answer( $this->user(), $visible );
		$queued   = $this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );
		$hidden   = $this->ask( $this->user(), 'A question that gets hidden' );
		$flagged  = $this->ask( $this->user(), 'A question with one flag' );
		$flagged2 = $this->ask( $this->user(), 'A question with two flags' );
		$closed   = $this->ask( $this->user(), 'A question that gets closed' );

		Services::post_service()->set_question_status( $admin, $hidden, Post::STATUS_HIDDEN );
		Services::votes()->flag( $this->user(), $flagged, $flagged );
		Services::votes()->flag( $this->user(), $flagged2, $flagged2 );
		Services::votes()->flag( $this->user(), $flagged2, $flagged2 );
		Services::post_service()->close_with_note( $admin, $closed, 'Off topic.' );

		$this->assertSame( array( $closed->id, $flagged2->id, $flagged->id, $hidden->id, $queued->id, $answer->id, $visible->id ), $this->ids( $admin ) );
		$this->assertSame( array( $queued->id ), $this->ids( $admin, array( 'view' => 'pending' ) ) );
		$this->assertSame( array( $flagged2->id, $flagged->id ), $this->ids( $admin, array( 'view' => 'flagged' ) ) );
		$this->assertSame( array( $hidden->id ), $this->ids( $admin, array( 'view' => 'hidden' ) ) );
		$this->assertSame( array( $closed->id ), $this->ids( $admin, array( 'view' => 'closed' ) ) );

		$this->assertSame(
			array(
				'all'     => 7,
				'pending' => 1,
				'flagged' => 2,
				'hidden'  => 1,
				'closed'  => 1,
			),
			Services::moderation_query()->counts( $admin )
		);
	}

	public function test_category_moderators_see_waiting_and_hidden_posts_only_in_their_categories(): void {
		$own      = $this->category( null, 'Own' );
		$own_sub  = $this->category( $own, 'Own sub' );
		$other    = $this->category( null, 'Other' );
		$author   = $this->user();
		$in_sub   = $this->ask( $author, 'Waiting in the subcategory', 'x', array(), $own_sub, true );
		$in_other = $this->ask( $author, 'Waiting in another category', 'x', array(), $other, true );
		$visible  = $this->ask( $author, 'Visible in another category', 'x', array(), $other );

		$moderator = $this->user();
		Services::user_levels()->set_category_level( Actor::system(), (int) $moderator->user_id, $own, Levels::MODERATOR );

		$this->assertSame( array( $in_sub->id ), $this->ids( $moderator, array( 'view' => 'pending' ) ) );
		// Visible posts are listed everywhere; others may see them on the site anyway.
		$this->assertSame( array( $visible->id, $in_sub->id ), $this->ids( $moderator ) );
		$this->assertSame( 1, Services::moderation_query()->count( $moderator, 'pending' ) );

		// Users without any moderation level see no waiting posts.
		$this->assertSame( array(), $this->ids( $this->user(), array( 'view' => 'pending' ) ) );
		$this->assertSame( array( $in_other->id, $in_sub->id ), $this->ids( Actor::user( $this->administrator() ), array( 'view' => 'pending' ) ) );
	}

	public function test_the_count_of_waiting_posts_is_counted_once_and_kept_until_a_post_changes(): void {
		global $wpdb;
		$admin  = Actor::user( $this->administrator() );
		$queued = $this->ask( $this->user(), 'A question awaiting approval', 'x', array(), null, true );
		$this->ask( $this->user(), 'Another question awaiting approval', 'x', array(), null, true );
		\EasyQ\Stats\Counts::invalidate();
		$counted = 0;
		$record  = static function ( string $query ) use ( &$counted ): string {
			// The count of the queue alone; the view "all" counts hidden posts with it.
			$counted += str_starts_with( $query, 'SELECT COUNT(*)' ) && str_contains( $query, 'Q_QUEUED' ) && ! str_contains( $query, 'Q_HIDDEN' ) ? 1 : 0;
			return $query;
		};
		add_filter( 'query', $record );
		// An admin page asks for it in the menu, the admin bar and the views of the list.
		for ( $page = 0; $page < 3; $page++ ) {
			$this->assertSame( 2, Services::moderation_query()->count( $admin, 'pending' ) );
		}
		$this->assertSame( 2, Services::moderation_query()->counts( $admin )['pending'] );
		remove_filter( 'query', $record );
		$this->assertSame( 1, $counted, 'One count, as core shares one cached wp_count_comments().' );

		// A post that leaves the queue changes it at once.
		Services::post_service()->set_question_status( $admin, $queued, Post::STATUS_NORMAL );
		$this->assertSame( 1, Services::moderation_query()->count( $admin, 'pending' ) );
	}

	public function test_filters_and_pages(): void {
		$admin    = Actor::user( $this->administrator() );
		$parent   = $this->category( null, 'Parent' );
		$child    = $this->category( $parent, 'Child' );
		$author   = $this->user();
		$from_ip  = new Actor( $this->user()->user_id, null, '198.51.100.7' );
		$in_child = $this->ask( $author, 'A question about widgets', 'x', array(), $child );
		$answer   = $this->answer( $from_ip, $in_child, 'An answer about gadgets.' );
		$other    = $this->ask( $this->user(), 'Something else entirely' );

		$this->assertSame(
			array( $in_child->id ),
			$this->ids(
				$admin,
				array(
					'type'        => 'question',
					'category_id' => $parent,
				)
			)
		);
		$this->assertSame( array( $answer->id ), $this->ids( $admin, array( 'type' => 'answer' ) ) );
		$this->assertSame( array( $answer->id, $in_child->id ), $this->ids( $admin, array( 'category_id' => $child ) ) );
		$this->assertSame( array( $in_child->id ), $this->ids( $admin, array( 'user_id' => $author->user_id ) ) );
		$this->assertSame( array( $answer->id ), $this->ids( $admin, array( 'ip' => '198.51.100.7' ) ) );
		$this->assertSame( array(), $this->ids( $admin, array( 'ip' => 'not an address' ) ) );
		$this->assertSame( array( $answer->id ), $this->ids( $admin, array( 'search' => 'gadget' ) ) );
		$this->assertSame( array( $other->id ), $this->ids( $admin, array( 'search' => 'ELSE' ) ) );
		$this->assertSame( array( $other->id, $answer->id, $in_child->id ), $this->ids( $admin, array( 'month' => gmdate( 'Ym' ) ) ) );
		$this->assertSame( array(), $this->ids( $admin, array( 'month' => '200001' ) ) );
		$this->assertSame( array( gmdate( 'Ym' ) ), Services::moderation_query()->months() );

		$page = Services::moderation_query()->find(
			$admin,
			array(
				'page'     => 2,
				'per_page' => 2,
			)
		);
		$this->assertSame( 3, $page['total'] );
		$this->assertSame( array( $in_child->id ), array_map( static fn ( Post $post ): int => $post->id, $page['posts'] ) );
	}

	public function test_a_month_holds_its_first_and_last_second_and_flags_order_the_flagged_view(): void {
		global $wpdb;
		$admin = new Actor( $this->administrator() );
		$posts = array();
		foreach ( array(
			'first'  => '2026-02-01 00:00:00',
			'last'   => '2026-02-28 23:59:59',
			'after'  => '2026-03-01 00:00:00',
			'before' => '2026-01-31 23:59:59',
		) as $name => $created ) {
			$posts[ $name ] = $this->ask( $this->user(), "A question created $name in the month" );
			$wpdb->update( \EasyQ\Database\Schema::table( 'posts' ), array( 'created' => $created ), array( 'id' => $posts[ $name ]->id ) );
		}
		$ids = static fn ( array $found ): array => array_map( static fn ( Post $post ): int => $post->id, $found['posts'] );

		$february = $ids( Services::moderation_query()->find( $admin, array( 'month' => '202602' ) ) );
		sort( $february );
		$this->assertSame( array( $posts['first']->id, $posts['last']->id ), $february );

		// The most flagged first, then the newest, as Question2Answer lists flagged posts.
		$wpdb->update( \EasyQ\Database\Schema::table( 'posts' ), array( 'flag_count' => 1 ), array( 'id' => $posts['after']->id ) );
		$wpdb->update( \EasyQ\Database\Schema::table( 'posts' ), array( 'flag_count' => 3 ), array( 'id' => $posts['before']->id ) );
		foreach ( $posts as $post ) {
			Services::posts()->forget( $post->id );
		}
		$this->assertSame( array( $posts['before']->id, $posts['after']->id ), $ids( Services::moderation_query()->find( $admin, array( 'view' => 'flagged' ) ) ) );
	}

	/**
	 * Returns the statements a callback sends to the posts table.
	 *
	 * @param callable $run What to run.
	 * @return string[]
	 */
	private function statements( callable $run ): array {
		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			if ( str_contains( $query, Schema::table( 'posts' ) ) && ! str_contains( $query, 'WHERE id IN' ) ) {
				$log[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		$run();
		remove_filter( 'query', $record );

		return $log;
	}

	/**
	 * Creates one post of every state and type the lists know, two of them flagged.
	 *
	 * @param Actor $admin Moderator.
	 */
	private function stock( Actor $admin ): void {
		$service  = Services::post_service();
		$question = $this->ask( $this->user(), 'A visible question of the stock' );
		$answer   = $this->answer( $this->user(), $question );
		$this->comment( $this->user(), $question, $answer );
		$this->ask( $this->user(), 'A waiting question of the stock', 'x', array(), null, true );
		$hidden = $this->ask( $this->user(), 'A hidden question of the stock' );
		$service->set_question_status( $admin, $hidden, Post::STATUS_HIDDEN );
		$gone = $this->answer( $this->user(), $question );
		$service->set_answer_status( $admin, $gone, $question, Post::STATUS_HIDDEN );
		$flagged = $this->answer( $this->user(), $question );
		Services::votes()->flag( $this->user(), $flagged, $question );
		$closed = $this->ask( $this->user(), 'A closed question of the stock' );
		$service->close_with_note( $admin, $closed, 'Off topic.' );
		Services::votes()->flag( $this->user(), $closed, $closed );
	}

	public function test_the_list_reads_the_newest_posts_of_each_type_and_the_total_from_the_kept_counts(): void {
		// F-356: on a site with 1,200,000 posts the list sorted every post and counted every post, two to four times per screen.
		$admin = Actor::user( $this->administrator() );
		$this->stock( $admin );
		$query = Services::moderation_query();
		// Once before: the first list after a new post stores the counts the next ones read.
		$query->counts( $admin );

		$log = $this->statements(
			static fn () => $query->find(
				$admin,
				array(
					'page'     => 3,
					'per_page' => 2,
				)
			)
		);
		// Every state of the list has a kept count, the hidden posts too (F-472).
		$this->assertCount( 1, $log, implode( "\n", $log ) );
		$this->assertSame( 9, preg_match_all( "/\\(SELECT id, created, flag_count FROM \S+ WHERE type = '[A-Z_]+' ORDER BY created DESC, id DESC LIMIT 6\\)/", $log[0] ), $log[0] );
		$this->assertStringEndsWith( 'ORDER BY created DESC, id DESC LIMIT 4, 2', $log[0] );
		$this->assertStringNotContainsString( ' OR ', $log[0] );

		foreach ( array( 'pending', 'flagged', 'hidden', 'closed' ) as $view ) {
			$log = $this->statements( static fn () => $query->find( $admin, array( 'view' => $view ) ) );
			$this->assertCount( 1, $log, "The $view view counts nothing: " . implode( "\n", $log ) );
		}

		$log = $this->statements( static fn () => $query->find( $admin, array( 'view' => 'flagged' ) ) );
		$this->assertSame( 3, preg_match_all( "/WHERE type = '[QAC]' AND flag_count > 0 ORDER BY flag_count DESC, created DESC, id DESC LIMIT 20\\)/", $log[0] ), $log[0] );

		// A filter is part of the statement of each type, in the form its index serves.
		$category = $this->category( null, 'Shelf' );
		$log      = $this->statements(
			static fn () => $query->find(
				$admin,
				array(
					'category_id' => $category,
					'user_id'     => 5,
					'type'        => 'answer',
				)
			)
		);
		$this->assertSame( 3, preg_match_all( "/WHERE type = 'A(_QUEUED|_HIDDEN)?' AND `category_path_1` = $category AND user_id = 5 ORDER BY/", $log[0] ), $log[0] );
		$this->assertStringContainsString( "AND `category_path_1` = $category AND user_id = 5", $log[1] );
	}

	public function test_the_total_of_every_view_and_type_is_the_number_of_its_posts(): void {
		$admin = Actor::user( $this->administrator() );
		$this->stock( $admin );
		$query = Services::moderation_query();

		$expected = array(
			'all'     => array( 8, 4, 3, 1 ),
			'pending' => array( 1, 1, 0, 0 ),
			'flagged' => array( 2, 1, 1, 0 ),
			'hidden'  => array( 2, 1, 1, 0 ),
			'closed'  => array( 1, 1, 0, 0 ),
		);
		foreach ( $expected as $view => $totals ) {
			foreach ( array( '', 'question', 'answer', 'comment' ) as $index => $type ) {
				$found = $query->find(
					$admin,
					array(
						'view'     => $view,
						'type'     => $type,
						'per_page' => 100,
					)
				);
				$this->assertSame( $totals[ $index ], $found['total'], "$view $type" );
				$this->assertCount( $totals[ $index ], $found['posts'], "$view $type" );
			}
		}

		// A category that does not exist holds nothing.
		$this->assertSame( 0, $query->find( $admin, array( 'category_id' => 999999 ) )['total'] );
		$this->assertSame( array(), $this->ids( $admin, array( 'category_id' => 999999 ) ) );
	}

	public function test_the_counts_of_the_views_are_kept_and_right_after_every_event(): void {
		global $wpdb;

		// F-472: the posts screen counted the hidden posts of the site three times on every page.
		$admin   = Actor::user( $this->administrator() );
		$service = Services::post_service();
		$query   = Services::moderation_query();
		$this->stock( $admin );
		$posts = Schema::table( 'posts' );
		$sql   = array(
			'all'     => "type IN ('Q', 'A', 'C', 'Q_QUEUED', 'A_QUEUED', 'C_QUEUED', 'Q_HIDDEN', 'A_HIDDEN', 'C_HIDDEN')",
			'pending' => "type IN ('Q_QUEUED', 'A_QUEUED', 'C_QUEUED')",
			'flagged' => "type IN ('Q', 'A', 'C') AND flag_count > 0",
			'hidden'  => "type IN ('Q_HIDDEN', 'A_HIDDEN', 'C_HIDDEN')",
			'closed'  => "type = 'Q' AND closed_by_id IS NOT NULL",
		);
		$holds = function ( string $after ) use ( $wpdb, $query, $admin, $posts, $sql ): void {
			$fresh = array();
			foreach ( $sql as $view => $where ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed conditions of the test.
				$fresh[ $view ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $posts ) );
			}
			$this->assertSame( $fresh, $query->counts( $admin ), "Views after: $after" );
			$this->assertSame( $fresh['all'], $query->find( $admin, array() )['total'], "Total after: $after" );
			// Kept: a second screen counts nothing.
			$log = $this->statements(
				static function () use ( $query, $admin ): void {
					$query->counts( $admin );
					$query->find( $admin, array() );
				}
			);
			$this->assertSame( array(), preg_grep( '/^SELECT COUNT/', $log ), "Counted again after: $after" );
		};
		$holds( 'the stock' );

		$question = $this->ask( $this->user(), 'A question for the events of the views' );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->comment( $this->user(), $question, $answer );
		$holds( 'three new posts' );

		$service->set_comment_status( $admin, $this->post( $comment->id ), $this->post( $question->id ), $this->post( $answer->id ), Post::STATUS_HIDDEN );
		$holds( 'a comment hidden' );
		$this->assertTrue( $service->delete_comment( $admin, $this->post( $comment->id ), $this->post( $question->id ), $this->post( $answer->id ) ) );
		$holds( 'the hidden comment deleted' );
		$service->set_answer_status( $admin, $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		$holds( 'an answer hidden' );
		$service->set_answer_status( $admin, $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_NORMAL );
		$holds( 'the answer shown again' );
		$service->set_answer_status( $admin, $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		$holds( 'the answer hidden again' );
		$this->assertTrue( $service->delete_answer( $admin, $this->post( $answer->id ), $this->post( $question->id ) ) );
		$holds( 'the hidden answer deleted' );

		$this->assertTrue( $service->close_with_note( $admin, $this->post( $question->id ), 'Answered elsewhere.' ) );
		$holds( 'a question closed' );
		$this->assertNotNull( $service->reopen( $admin, $this->post( $question->id ) ) );
		$holds( 'the question reopened' );
		$this->assertTrue( $service->close_with_note( $admin, $this->post( $question->id ), 'Answered elsewhere, again.' ) );
		$service->set_question_status( $admin, $this->post( $question->id ), Post::STATUS_HIDDEN );
		$holds( 'the closed question hidden' );
		$this->assertTrue( $service->delete_question( $admin, $this->post( $question->id ) ) );
		$holds( 'the hidden question deleted with its note' );

		$waiting = $this->ask( $this->user(), 'A question waiting for the events of the views', 'x', array(), null, true );
		$holds( 'a question waiting' );
		$service->set_question_status( $admin, $waiting, Post::STATUS_HIDDEN );
		$holds( 'the waiting question rejected' );
	}

	public function test_the_pages_of_the_list_follow_each_other_across_the_types(): void {
		$admin = Actor::user( $this->administrator() );
		$this->stock( $admin );

		$all   = $this->ids( $admin );
		$paged = array();
		for ( $page = 1; $page <= 4; $page++ ) {
			$paged = array_merge(
				$paged,
				$this->ids(
					$admin,
					array(
						'page'     => $page,
						'per_page' => 2,
					)
				)
			);
		}
		$this->assertCount( 8, $all );
		$this->assertSame( $all, $paged );

		$sorted = $all;
		rsort( $sorted );
		$this->assertSame( $sorted, $all, 'Posts of one second are listed by their ID, the newest first.' );
	}

	public function test_the_months_are_those_with_a_post_and_are_looked_up_in_the_index(): void {
		global $wpdb;

		$this->assertSame( array(), Services::moderation_query()->months() );

		$admin = Actor::user( $this->administrator() );
		$now   = $this->ask( $this->user(), 'A question of this month' );
		$old   = $this->ask( $this->user(), 'A question of last winter' );
		$older = $this->answer( $this->user(), $old );
		$note  = $this->ask( $this->user(), 'A question closed long ago' );
		Services::post_service()->close_with_note( $admin, $note, 'Off topic.' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dates of this test.
		$wpdb->update( Schema::table( 'posts' ), array( 'created' => '2025-02-28 23:59:59' ), array( 'id' => $old->id ) );
		$wpdb->update( Schema::table( 'posts' ), array( 'created' => '2024-11-01 00:00:00' ), array( 'id' => $older->id ) );
		// The note of a closed question is no post of the list.
		$wpdb->update( Schema::table( 'posts' ), array( 'created' => '2023-05-05 05:05:05' ), array( 'type' => Post::NOTE ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$months = array();
		$log    = $this->statements(
			static function () use ( &$months ): void {
				$months = Services::moderation_query()->months();
			}
		);
		$this->assertSame( array( substr( str_replace( '-', '', $now->created ), 0, 6 ), '202502', '202411' ), $months );
		$this->assertCount( 2, $log );
		$this->assertStringNotContainsString( 'DATE_FORMAT', implode( ' ', $log ) );
		$this->assertStringContainsString( 'MIN(created)', $log[0] );
		$this->assertStringContainsString( "created >= '2024-11-01 00:00:00' AND created < '2024-12-01 00:00:00' LIMIT 1)", $log[1] );
	}
}
