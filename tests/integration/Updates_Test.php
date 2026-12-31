<?php
/**
 * Tests for the event streams behind the updates page.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Lists;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\Templates;
use EasyQ\Posts\Activity_Item;
use EasyQ\Posts\Post;
use EasyQ\Privacy\Privacy;
use EasyQ\Services;
use EasyQ\Tools\Tools;
use EasyQ\Updates\Updates;

/**
 * @covers \EasyQ\Updates\Updates
 */
final class Updates_Test extends Test_Case {

	/**
	 * Returns the updates of a user.
	 *
	 * @param Actor $actor User.
	 * @param bool  $favorites Whether to include favorites.
	 * @param bool  $content   Whether to include own content.
	 * @return list<Activity_Item>
	 */
	private function items( Actor $actor, bool $favorites = true, bool $content = true ): array {
		return Services::updates()->items( (int) $actor->user_id, $favorites, $content );
	}

	/**
	 * Counts rows of a stream table.
	 *
	 * @param string $table Table.
	 * @param string $where Condition.
	 * @return int
	 */
	private function count_rows( string $table, string $where = '1 = 1' ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed conditions of this test.
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( $table ) . " WHERE $where" );
	}

	public function test_tells_the_author_of_answers_comments_and_selections(): void {
		$asker    = $this->user();
		$helper   = $this->user();
		$question = $this->ask( $asker );
		$answer   = $this->answer( $helper, $question );

		$item = $this->items( $asker )[0];
		$this->assertSame( $answer->id, $item->post_id );
		$this->assertTrue( $item->personal );
		$this->assertSame( 'your question answered', $item->label( $this->post( $answer->id ) ) );

		$this->comment( $asker, $this->post( $question->id ), $this->post( $answer->id ) );
		$this->assertSame( 'your answer commented', $this->items( $helper )[0]->label() );

		Services::post_service()->select_answer( $asker, $this->post( $question->id ), $answer->id );
		$this->assertSame( 'your answer selected', $this->items( $helper )[0]->label() );

		// The one who did it hears nothing of it.
		$this->assertSame( array(), $this->items( $this->user() ) );
	}

	public function test_followers_of_every_entity_hear_of_new_questions(): void {
		$author   = $this->user();
		$category = Services::categories()->create( null, 'Parent' );
		$this->assertIsInt( $category );
		$child = Services::categories()->create( $category, 'Child' );
		$this->assertIsInt( $child );
		$this->ask( $author, 'Seed the tag', 'Text.', array( 'followed' ) );

		$of_user     = $this->user();
		$of_tag      = $this->user();
		$of_category = $this->user();
		Services::favorites()->set( $of_user, 'user', (int) $author->user_id, true );
		Services::favorites()->set( $of_tag, 'tag', 'followed', true );
		Services::favorites()->set( $of_category, 'category', $category, true );
		foreach ( array( $of_user, $of_tag ) as $follower ) {
			$this->assertCount( 1, $this->items( $follower ), 'Recent events are copied on following.' );
		}
		$this->assertSame( array(), $this->items( $of_category ) );

		$new = $this->ask( $author, 'A new question to hear of', 'Text.', array( 'followed' ), $child );

		foreach ( array( $of_user, $of_tag, $of_category ) as $follower ) {
			$items = $this->items( $follower, content: false );
			$this->assertSame( $new->id, $items[0]->question_id );
			$this->assertFalse( $items[0]->personal );
			$this->assertSame( array(), $this->items( $follower, favorites: false ) );
		}
	}

	public function test_unfollowing_removes_the_events(): void {
		$question = $this->ask( $this->user() );
		$fan      = $this->user();
		Services::favorites()->set( $fan, 'question', $question->id, true );
		$this->answer( $this->user(), $this->post( $question->id ) );
		$this->assertNotSame( array(), $this->items( $fan ) );

		Services::favorites()->set( $fan, 'question', $question->id, false );
		$this->assertSame( array(), $this->items( $fan ) );
	}

	public function test_popular_entities_move_to_the_shared_stream(): void {
		update_option( Updates::THRESHOLD_OPTION, 2, false );
		$question = $this->ask( $this->user() );
		$fans     = array( $this->user(), $this->user(), $this->user() );
		foreach ( $fans as $fan ) {
			Services::favorites()->set( $fan, 'question', $question->id, true );
		}
		$this->assertSame( 3, $this->count_rows( 'userfavorites', "entity_type = 'Q' AND no_user_events = 1" ) );

		$before = $this->count_rows( 'userevents' );
		$answer = $this->answer( $this->user(), $this->post( $question->id ) );

		$this->assertSame( $before + 1, $this->count_rows( 'userevents' ), 'Only the author gets a copy.' );
		foreach ( $fans as $fan ) {
			$this->assertSame( $answer->id, $this->items( $fan )[0]->post_id );
		}

		// The same when all happened in one second and the copies in the own streams have the
		// higher IDs: the two tables count apart, and the shared stream holds the later event (F-524).
		global $wpdb;
		foreach ( array( 'userevents', 'sharedevents' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Puts the events of this test into one second.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET updated = %s', Schema::table( $table ), '2026-01-01 10:00:00' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lifts the IDs of the own streams above those of the shared ones.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET id = id + 1000000 ORDER BY id DESC', Schema::table( 'userevents' ) ) );
		foreach ( $fans as $fan ) {
			$this->assertSame( $answer->id, $this->items( $fan )[0]->post_id );
		}
	}

	public function test_streams_keep_their_limits(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		$answer   = $this->answer( $this->user(), $question );
		$fan      = $this->user();
		Services::favorites()->set( $fan, 'question', $question->id, true );

		for ( $i = 0; $i < 8; $i++ ) {
			$this->comment( $this->user(), $this->post( $question->id ), $this->post( $answer->id ), "Comment number $i" );
		}

		$this->assertSame( 5, $this->count_rows( 'sharedevents', "entity_type = 'Q' AND entity_id = " . $question->id ) );
		$this->assertSame( 5, $this->count_rows( 'userevents', 'user_id = ' . (int) $fan->user_id ) );

		// And fifty events in all, as `max_store_user_updates` of Question2Answer: here one per question of a followed user.
		$star     = $this->user();
		$follower = $this->user();
		$this->ask( $star, 'A first question, so that the user can be followed' );
		$this->assertTrue( Services::favorites()->set( $follower, 'user', (int) $star->user_id, true ) );
		for ( $i = 0; $i < 52; $i++ ) {
			$this->ask( $star, "Question number $i of a followed user" );
		}
		$this->assertSame( 50, $this->count_rows( 'userevents', 'user_id = ' . (int) $follower->user_id ) );
	}

	public function test_hidden_posts_and_deleted_posts_leave_the_list(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker );
		$answer   = $this->answer( $this->user(), $question );
		$fan      = $this->user();
		Services::favorites()->set( $fan, 'question', $question->id, true );

		Services::post_service()->set_answer_status( Actor::system(), $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		$this->assertSame( $question->id, $this->items( $fan )[0]->post_id, 'Followers no longer see the hidden answer.' );

		Services::post_service()->delete_answer( Actor::system(), $this->post( $answer->id ), $this->post( $question->id ) );
		$this->assertSame( 0, $this->count_rows( 'userevents', 'last_post_id = ' . $answer->id ) );
		$this->assertSame( 0, $this->count_rows( 'sharedevents', 'last_post_id = ' . $answer->id ) );

		Services::post_service()->set_question_status( Actor::system(), $this->post( $question->id ), Post::STATUS_HIDDEN );
		Services::post_service()->delete_question( Actor::system(), $this->post( $question->id ) );
		$this->assertSame( 0, $this->count_rows( 'sharedevents', 'question_id = ' . $question->id ) );
	}

	public function test_the_page_shows_what_the_viewer_may_see_by_filter(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker, 'My own question' );
		$this->answer( $this->user(), $question );
		$other = $this->ask( $this->user(), 'A followed question' );
		Services::favorites()->set( $asker, 'question', $other->id, true );
		wp_set_current_user( (int) $asker->user_id );

		$page = function ( string $show = '' ): string {
			$_GET['show'] = $show;
			Lists::reset();
			Block_Context::router()->set_current( new Route( 'updates' ) );
			$html = do_blocks( ( new Templates( Block_Context::router() ) )->definitions()['easyq-updates']['content'] );
			unset( $_GET['show'] );

			return $html;
		};

		$all = $page();
		$this->assertStringContainsString( 'My own question', $all );
		$this->assertStringContainsString( 'A followed question', $all );
		$this->assertStringContainsString( 'your question answered', $all );
		$this->assertStringNotContainsString( 'A followed question', $page( 'content' ) );
		$this->assertStringNotContainsString( 'My own question', $page( 'favorites' ) );
	}

	public function test_the_tool_refills_the_streams(): void {
		$asker    = $this->user();
		$helper   = $this->user();
		$question = $this->ask( $asker, 'Refilled question', 'Text.', array( 'refilled' ) );
		$answer   = $this->answer( $helper, $question );
		$first    = $this->comment( $this->user(), $this->post( $question->id ), $this->post( $answer->id ) );
		$this->comment( $helper, $this->post( $question->id ), $this->post( $answer->id ), 'A later comment here.' );
		$fan = $this->user();
		Services::favorites()->set( $fan, 'tag', 'refilled', true );
		$author_of_first = $this->post( $first->id )->user_id;

		$expected = array(
			$this->items( $asker )[0]->question_id,
			$this->items( $fan )[0]->question_id,
		);

		Services::updates()->truncate();
		$this->assertSame( array(), $this->items( $asker ) );

		$tools = new Tools();
		$step  = '';
		$after = 0;
		$total = null;
		$done  = 0;
		$run   = '';
		do {
			// The state of the run goes back with each batch, as the tools screen sends it.
			$result = $tools->run( Actor::system(), 'refill_events', $step, $after, $total, $done, $run );
			$this->assertIsArray( $result );
			$step  = $result['step'];
			$after = $result['after'];
			$total = 0 === $after ? null : $result['total'];
			$done  = $result['done'];
			$run   = $result['run'];
		} while ( ! $result['complete'] );

		$this->assertSame( $expected, array( $this->items( $asker )[0]->question_id, $this->items( $fan )[0]->question_id ) );
		$this->assertContains( true, array_column( $this->items( $helper ), 'personal' ), 'The comment on the answer of the helper is news about their own post again.' );
		$this->assertSame( 'your comment followed', Services::updates()->items( (int) $author_of_first )[0]->label() );
	}

	public function test_the_tool_keeps_the_events_no_post_keeps(): void {
		// A post stores its time (`DB::now()`) before its event takes its own (`current_time()`), as
		// Question2Answer runs NOW() in two queries. Here a second passes between the question and
		// its event: the refill reads the time of the post and adds no event the stream holds, or
		// the copy would push out the older row (F-483).
		$wait = static function ( string $event ): void {
			if ( 'q_post' === $event ) {
				time_sleep_until( floor( microtime( true ) ) + 1 );
			}
		};
		add_action( 'easyq_event', $wait, 5 );
		$helper   = $this->user();
		$question = $this->ask( $this->user(), 'A question with an answer edited twice', 'Text.', array( 'kept' ) );
		$answer   = $this->answer( $helper, $question );
		Services::favorites()->set( $this->user(), 'tag', 'kept', true );
		$first_editor = $this->user( 'editor' );
		// The answer keeps the second edit only: the first is an event of the streams alone.
		Services::post_service()->edit_answer( $first_editor, $this->post( $answer->id ), $this->post( $question->id ), 'Changed by a first editor.', '', null );
		Services::post_service()->edit_answer( $this->user( 'editor' ), $this->post( $answer->id ), $this->post( $question->id ), 'Changed by a second editor.', '', null );
		remove_action( 'easyq_event', $wait, 5 );

		global $wpdb;
		$rows   = static function () use ( $wpdb ): array {
			$all = array();
			foreach ( array( 'userevents', 'sharedevents' ) as $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the streams as they are stored.
				foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', Schema::table( $table ) ), ARRAY_A ) as $row ) {
					unset( $row['id'] );
					$all[] = $table . ' ' . wp_json_encode( $row );
				}
			}

			return $all;
		};
		$before = $rows();
		$by     = static fn (): array => array_map( 'intval', array_column( $wpdb->get_results( $wpdb->prepare( 'SELECT last_user_id FROM %i', Schema::table( 'userevents' ) ), ARRAY_A ), 'last_user_id' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the stream as it is stored.
		$this->assertContains( (int) $first_editor->user_id, $by() );

		// As `dorefillevents` of Question2Answer, which deletes nothing.
		$tools  = new Tools();
		$result = array(
			'step'  => '',
			'after' => 0,
			'total' => null,
			'done'  => 0,
			'run'   => '',
		);
		do {
			$result = $tools->run( Actor::system(), 'refill_events', $result['step'], $result['after'], 0 === $result['after'] ? null : $result['total'], $result['done'], $result['run'] );
			$this->assertIsArray( $result );
		} while ( ! $result['complete'] );

		$this->assertContains( (int) $first_editor->user_id, $by(), 'The first edit is still told.' );
		$this->assertSame( array(), array_values( array_diff( $before, $rows() ) ) );
	}

	public function test_privacy_tools_export_and_erase_the_user(): void {
		$asker    = $this->user();
		$helper   = $this->user();
		$question = $this->ask( $asker, 'Question with personal events' );
		$this->answer( $helper, $question );
		$email = get_userdata( (int) $asker->user_id )->user_email;

		$export = Privacy::export_updates( $email );
		$this->assertStringContainsString( 'Question with personal events', (string) wp_json_encode( $export['data'] ) );

		$other = get_userdata( (int) $helper->user_id )->user_email;
		$this->assertTrue( Privacy::erase_updates( $other )['items_removed'] );
		$this->assertSame( 0, $this->count_rows( 'sharedevents', 'last_user_id = ' . (int) $helper->user_id ) );
		$this->assertSame( 0, $this->count_rows( 'userevents', 'last_user_id = ' . (int) $helper->user_id ) );
		$this->assertTrue( Privacy::erase_updates( $email )['items_removed'] );
		$this->assertSame( array(), Privacy::export_updates( $email )['data'] );
	}

	public function test_deleted_users_leave_the_streams(): void {
		$asker    = $this->user();
		$helper   = $this->user();
		$question = $this->ask( $asker );
		$this->answer( $helper, $question );

		do_action( 'easyq_event', 'u_delete', array( 'user_id' => (int) $helper->user_id ), Actor::system() );

		$this->assertSame( 0, $this->count_rows( 'sharedevents', 'last_user_id = ' . (int) $helper->user_id ) );
		$this->assertNotSame( array(), $this->items( $asker ) );
	}

	public function test_the_stream_of_a_user_goes_with_the_user_whether_erased_or_deleted(): void {
		// What a followed user did is their stream: the followers read it under the name of the
		// user (entity `U`), so it is personal data of the user as the posts are.
		update_option( Updates::THRESHOLD_OPTION, 2, false );
		$stream = static fn ( int $user_id ): string => "entity_type = 'U' AND entity_id = " . $user_id;
		foreach ( array( 'erase', 'delete' ) as $way ) {
			$star = $this->user();
			$fans = array( $this->user(), $this->user(), $this->user() );
			$this->ask( $star, "A question of the star to $way" );
			foreach ( $fans as $fan ) {
				Services::favorites()->set( $fan, 'user', (int) $star->user_id, true );
			}
			$this->ask( $star, "A second question of the star to $way" );
			$this->assertGreaterThan( 0, $this->count_rows( 'sharedevents', $stream( (int) $star->user_id ) ), $way );
			$this->assertGreaterThan( 0, $this->count_rows( 'userevents', $stream( (int) $star->user_id ) ), $way );

			if ( 'erase' === $way ) {
				$this->assertTrue( Privacy::erase_updates( get_userdata( (int) $star->user_id )->user_email )['items_removed'] );
			} else {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				if ( is_multisite() ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
				}
				// On a network a user leaves the install with `wpmu_delete_user()`, not a site.
				is_multisite() ? wpmu_delete_user( (int) $star->user_id ) : wp_delete_user( (int) $star->user_id );
			}

			$this->assertSame( 0, $this->count_rows( 'sharedevents', $stream( (int) $star->user_id ) ), $way );
			$this->assertSame( 0, $this->count_rows( 'userevents', $stream( (int) $star->user_id ) ), $way );
			foreach ( $fans as $fan ) {
				$this->assertSame( array(), $this->items( $fan, content: false ), $way );
			}
		}
	}

	public function test_the_author_hears_that_a_hidden_answer_or_comment_is_shown_again(): void {
		$helper   = $this->user();
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $helper, $question );
		$comment  = $this->comment( $helper, $this->post( $question->id ), $this->post( $answer->id ) );
		$service  = Services::post_service();

		// Only what showing it again records: the hiding is told on its own.
		$service->set_answer_status( Actor::system(), $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		Services::updates()->truncate();
		$service->set_answer_status( Actor::system(), $this->post( $answer->id ), $this->post( $question->id ), Post::STATUS_NORMAL );
		$item = $this->items( $helper )[0];
		$this->assertSame( array( $answer->id, Post::UPDATE_VISIBLE ), array( $item->post_id, $item->update_type ) );

		$service->set_comment_status( Actor::system(), $this->post( $comment->id ), $this->post( $question->id ), $this->post( $answer->id ), Post::STATUS_HIDDEN );
		Services::updates()->truncate();
		$service->set_comment_status( Actor::system(), $this->post( $comment->id ), $this->post( $question->id ), $this->post( $answer->id ), Post::STATUS_NORMAL );
		$item = $this->items( $helper )[0];
		$this->assertSame( array( $comment->id, Post::UPDATE_VISIBLE ), array( $item->post_id, $item->update_type ) );
	}

	public function test_what_happened_to_the_own_post_is_listed_at_its_own_time_even_with_a_later_change(): void {
		global $wpdb;
		$asker  = $this->user();
		$first  = $this->ask( $asker, 'The own question of the asker' );
		$second = $this->ask( $this->user(), 'A question the asker follows' );
		Services::favorites()->set( $asker, 'question', $first->id, true );
		Services::favorites()->set( $asker, 'question', $second->id, true );
		$answer = $this->answer( $this->user(), $first );
		$other  = $this->answer( $this->user(), $this->post( $second->id ) );
		Services::post_service()->edit_answer( $this->user( 'editor' ), $this->post( $answer->id ), $this->post( $first->id ), 'Changed by an editor.', '', null );
		// The questions at 9:00, the answer to the own question at 10:00, the other question at 10:01, the change at 10:02.
		$table = Schema::table( 'userevents' );
		foreach ( array(
			array( $first->id, 'IS NULL', '09:00:00' ),
			array( $second->id, 'IS NULL', '09:00:00' ),
			array( $answer->id, 'IS NULL', '10:00:00' ),
			array( $other->id, 'IS NULL', '10:01:00' ),
			array( $answer->id, "= 'E'", '10:02:00' ),
		) as [ $post_id, $type, $time ] ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed conditions of this test.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET updated = %s WHERE last_post_id = %d AND update_type $type", $table, '2026-01-01 ' . $time, $post_id ) );
		}

		$items = $this->items( $asker );

		// The personal item wins over the change two minutes later, and stands where its time puts it.
		$this->assertSame( array( $second->id, $first->id ), array_map( static fn ( Activity_Item $item ): int => $item->question_id, $items ) );
		$this->assertTrue( $items[1]->personal );

		// Five minutes is the span: a change six minutes later is the news of the question, at its own time.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Moves the change of this test.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET updated = %s WHERE last_post_id = %d AND update_type = 'E'", $table, '2026-01-01 10:06:00', $answer->id ) );
		$items = $this->items( $asker );
		$this->assertSame( array( $first->id, $second->id ), array_map( static fn ( Activity_Item $item ): int => $item->question_id, $items ) );
		$this->assertFalse( $items[0]->personal );
	}

	public function test_the_refill_records_edits_and_leaves_out_close_notes(): void {
		global $wpdb;
		$helper   = $this->user();
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $helper, $question );
		Services::post_service()->edit_answer( $this->user( 'editor' ), $this->post( $answer->id ), $this->post( $question->id ), 'Changed by an editor.', '', null );
		Services::post_service()->close_with_note( Actor::system(), $this->post( $question->id ), 'Closed with a note.' );
		$note = Services::posts()->close_note_of( $this->post( $question->id ) );
		$this->assertNotNull( $note );

		Services::updates()->truncate();
		Services::updates()->refill( $question->id );

		$item = $this->items( $helper )[0];
		$this->assertSame( array( $answer->id, Post::UPDATE_CONTENT ), array( $item->post_id, $item->update_type ) );
		$this->assertSame( 0, $this->count_rows( 'userevents', 'last_post_id = ' . (int) $note->id ) );
	}

	public function test_the_threshold_of_shared_streams_grows_with_the_followers_who_read_most_of_them(): void {
		update_option( Updates::THRESHOLD_OPTION, 2, false );
		$fans = array( $this->user(), $this->user() );
		foreach ( array( $this->ask( $this->user(), 'First shared' ), $this->ask( $this->user(), 'Second shared' ), $this->ask( $this->user(), 'Third shared' ) ) as $question ) {
			foreach ( $fans as $fan ) {
				Services::favorites()->set( $fan, 'question', $question->id, true );
			}
		}

		$this->assertSame( 3, (int) get_option( Updates::THRESHOLD_OPTION ) );
	}

	public function test_the_list_ends_at_its_limit_however_many_streams_the_member_reads(): void {
		global $wpdb;

		// F-355: the page of a member who follows hundreds of popular tags listed every question of every stream and ran out of time.
		$reader = $this->user();
		$author = $this->user();
		$total  = Updates::MAX_SHOWN + 5;
		$newest = 0;
		for ( $i = 1; $i <= $total; $i++ ) {
			$newest = $this->ask( $author, "Question number $i of the streams" )->id;
			// Three shared streams, as three tags with many followers have them; each within the fifty a stream keeps.
			$entity = 1 + $i % 3;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Rows of this test.
			$wpdb->insert(
				Schema::table( 'sharedevents' ),
				array(
					'entity_type'  => 'T',
					'entity_id'    => $entity,
					'question_id'  => $newest,
					'last_post_id' => $newest,
					'last_user_id' => $author->user_id,
					'updated'      => gmdate( 'Y-m-d H:i:s', time() - 1000 + $i ),
				)
			);
		}
		foreach ( array( 1, 2, 3 ) as $entity ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Rows of this test.
			$wpdb->insert(
				Schema::table( 'userfavorites' ),
				array(
					'user_id'        => $reader->user_id,
					'entity_type'    => 'T',
					'entity_id'      => $entity,
					'no_user_events' => 1,
				)
			);
		}

		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			if ( str_contains( $query, Schema::table( 'sharedevents' ) ) ) {
				$log[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		$items = $this->items( $reader );
		remove_filter( 'query', $record );

		$this->assertCount( Updates::MAX_SHOWN, $items );
		$this->assertSame( $newest, $items[0]->question_id, 'The newest question comes first.' );
		$this->assertCount( 1, $log );
		$this->assertMatchesRegularExpression( '/ORDER BY e\.updated DESC, e\.shared DESC, e\.id DESC\s+LIMIT ' . ( 5 * Updates::MAX_SHOWN ) . '$/', $log[0], 'The database ends the list, not PHP.' );
	}
}
