<?php
/**
 * Tests for user points.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Installer;
use EasyQ\Database\Schema;
use EasyQ\Points\Points;
use EasyQ\Posts\Post;
use EasyQ\Privacy\Post_Data;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Stats\Counts;

/**
 * @covers \EasyQ\Points\Points
 */
final class Points_Test extends Test_Case {

	public function test_users_without_activity_have_the_base_points(): void {
		$this->assertSame( 100, Services::points()->get( self::factory()->user->create() ) );
	}

	public function test_total_uses_multipliers_and_bonus(): void {
		$points = new Points();

		$this->assertSame(
			100 + 5 + 2 * 20 + 1 * 40 + 3 * 10,
			$points->total(
				array(
					'bonus'                      => 5,
					Points::QUESTIONS            => 2,
					Points::ANSWERS              => 1,
					Points::QUESTION_VOTE_POINTS => 3,
					Points::COMMENTS             => 7,
				)
			)
		);
	}

	public function test_bonus_points(): void {
		$user = self::factory()->user->create();

		Services::points()->set_bonus( $user, 25 );

		$this->assertSame( 125, Services::points()->get( $user ) );
		$this->assertSame( 1, Counts::get( Counts::USERS_WITH_POINTS ) );
	}

	public function test_recalculates_all_statistics_with_changed_settings(): void {
		$author = $this->user();
		$this->ask( $author );
		Options::update( 'points', array( 'points_post_q' => 5 ) );

		Services::points()->update_all( (int) $author->user_id );

		$this->assertSame( 150, Services::points()->get( (int) $author->user_id ) );
	}

	public function test_answers_selected_by_their_own_author_do_not_count(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		$answer   = $this->answer( $author, $question );

		Services::post_service()->select_answer( $author, $question, $answer->id );

		$this->assertSame( 0, Services::points()->calculate( (int) $author->user_id, Points::ANSWERS_SELECTED ) );
		$this->assertSame( 1, Services::points()->calculate( (int) $author->user_id, Points::SELECTIONS ) );
	}

	public function test_anonymous_authors_get_no_points(): void {
		Services::points()->update( null, array( Points::QUESTIONS ) );

		$this->assertSame( 0, Counts::get( Counts::USERS_WITH_POINTS ) );
	}

	public function test_points_read_before_a_change_are_not_reused(): void {
		$user = self::factory()->user->create();
		$this->assertSame( 100, Services::points()->get( $user ) );

		Services::points()->set_bonus( $user, 25 );

		$this->assertSame( 125, Services::points()->get( $user ) );
	}

	public function test_changing_the_settings_recalculates_the_points_of_all_users(): void {
		$author   = $this->user();
		$voter    = $this->user();
		$question = $this->ask( $author );
		Services::votes()->vote( $voter, $question, 1 );
		$user_id = (int) $author->user_id;
		// Base 100, question 2 × 10, one up vote on it 1 × 10.
		$this->assertSame( 130, Services::points()->get( $user_id ) );

		Options::update( 'points', array( 'points_post_q' => 5 ) );
		$this->assertSame( 160, Services::points()->get( $user_id ) );

		// Vote points are recalculated from the votes on each post, with their limits.
		Options::update(
			'points',
			array(
				'points_per_q_voted_up'   => 20,
				'points_q_voted_max_gain' => 15,
			)
		);
		$this->assertSame( 300, Services::points()->get( $user_id ) );

		Options::update( 'points', array( 'points_multiple' => 1 ) );
		$this->assertSame( 120, Services::points()->get( $user_id ) );

		// The voter keeps the point for voting, recalculated with the new multiplier.
		$this->assertSame( 101, Services::points()->get( (int) $voter->user_id ) );
	}

	public function test_only_points_settings_count_as_changes(): void {
		$this->assertSame( array(), Points::changed_settings( array( 'user_titles' => array() ), array( 'user_titles' => array( 10 => 'New' ) ) ) );
		$this->assertSame( array(), Points::changed_settings( array( 'points_post_q' => '2' ), array( 'points_post_q' => 2 ) ) );
		$this->assertSame( array( 'points_base' ), Points::changed_settings( array(), array( 'points_base' => 0 ) ) );
	}

	public function test_two_first_actions_of_a_user_at_once_are_both_counted(): void {
		// F-349: the first two actions of a new user arrive at the same moment. Both find no row
		// of points; the second insert failed, and each stored a total without the other's part.
		$wpdb    = DB::wpdb();
		$table   = Schema::table( 'userpoints' );
		$author  = $this->user();
		$user_id = (int) $author->user_id;
		$this->ask( $author );
		$wpdb->delete( $table, array( 'user_id' => $user_id ) );

		// The other request, between the moment this one looked for the row and its own insert:
		// it made the row, with a statistic of its own.
		$errors = array();
		$other  = function ( string $query ) use ( $wpdb, $table, $user_id, &$errors ): string {
			static $done = false;
			// What the statement before this one left: the database keeps an error until the next statement.
			$errors[] = $wpdb->last_error;
			if ( ! $done && str_contains( $query, 'INSERT INTO' ) && str_contains( $query, $table ) ) {
				$done = true;
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (user_id, points, answers) VALUES (%d, 0, 3)', $table, $user_id ) );
			}

			return $query;
		};
		add_filter( 'query', $other );
		$wpdb->suppress_errors( true );
		Services::points()->update( $user_id, array( Points::QUESTIONS ) );
		$errors[] = $wpdb->last_error;
		$wpdb->suppress_errors( false );
		remove_filter( 'query', $other );

		$this->assertGreaterThanOrEqual( 3, count( $errors ) );
		$this->assertSame( array(), array_values( array_filter( $errors ) ), 'No statement of the database fails.' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT questions, answers, points FROM %i WHERE user_id = %d', $table, $user_id ) );
		$this->assertIsObject( $row );
		$this->assertSame( array( 1, 3 ), array( (int) $row->questions, (int) $row->answers ) );
		// Base 100, question 2 × 10, three answers 4 × 10: the total of both requests.
		$this->assertSame( 240, (int) $row->points );
		$this->assertSame( 240, Services::points()->get( $user_id ) );
	}

	public function test_the_kept_count_of_a_users_answers_under_shown_questions_is_right_after_every_event(): void {
		global $wpdb;

		// F-364: the list of a user's answers counted them by reading the question of each.
		$posts   = Schema::table( 'posts' );
		$points  = Schema::table( 'userpoints' );
		$service = Services::post_service();
		$admin   = Actor::user( $this->administrator() );
		$author  = $this->user();
		$other   = $this->user();
		$id      = (int) $author->user_id;
		$holds   = function ( int $expected, string $after ) use ( $wpdb, $posts, $points, $id ): void {
			// Every user, against a count from the posts.
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, answers_shown FROM %i', $points ) ) as $row ) {
				$counted = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i AS a JOIN %i AS q ON q.id = a.parent_id WHERE a.user_id = %d AND a.type = 'A' AND q.type = 'Q'", $posts, $posts, $row->user_id ) );
				$this->assertSame( $counted, $row->answers_shown, "User {$row->user_id} after: $after" );
			}
			$this->assertSame( $expected, Services::points()->answers_shown( $id ), $after );
			$this->assertSame( $expected, Services::activity_query()->by_user( 'answers', $id, 1, 10 )['total'], $after );
		};

		$first  = $this->ask( $this->user(), 'The first question with answers' );
		$second = $this->ask( $this->user(), 'The second question with answers' );
		$third  = $this->ask( $this->user(), 'The third question with answers' );
		$one    = $this->answer( $author, $first );
		$this->answer( $other, $first );
		$two   = $this->answer( $author, $second );
		$three = $this->answer( $author, $third );
		$holds( 3, 'three answers' );

		$service->set_answer_status( $admin, $one, $first, Post::STATUS_HIDDEN );
		$holds( 2, 'an answer hidden' );
		$service->set_answer_status( $admin, $this->post( $one->id ), $first, Post::STATUS_NORMAL );
		$holds( 3, 'the answer shown again' );

		// The question hidden: the answers under it stay answers, and leave the lists of both authors.
		$service->set_question_status( $admin, $first, Post::STATUS_HIDDEN );
		$holds( 2, 'a question hidden' );
		$this->assertSame( 0, Services::points()->answers_shown( (int) $other->user_id ) );
		$this->assertSame( 3, Services::points()->stats( $id )[ Points::ANSWERS ], 'The points still count the answer.' );
		$service->set_question_status( $admin, $this->post( $first->id ), Post::STATUS_NORMAL );
		$holds( 3, 'the question shown again' );
		$this->assertSame( 1, Services::points()->answers_shown( (int) $other->user_id ) );

		// The question back in moderation after an edit, and approved.
		$this->assertTrue( $service->edit_question( $admin, $this->post( $second->id ), 'The second question, edited', 'Edited text.', '', array(), null, null, true ) );
		$this->assertSame( 'Q_QUEUED', $this->post( $second->id )->type );
		$holds( 2, 'a question queued again' );
		$service->set_question_status( $admin, $this->post( $second->id ), Post::STATUS_NORMAL );
		$holds( 3, 'the question approved' );

		// An answer back in moderation after an edit, and approved.
		$this->assertTrue( $service->edit_answer( $admin, $this->post( $one->id ), $first, 'The answer, edited.', '', null, null, true ) );
		$this->assertSame( 'A_QUEUED', $this->post( $one->id )->type );
		$holds( 2, 'an answer queued again' );
		$service->set_answer_status( $admin, $this->post( $one->id ), $first, Post::STATUS_NORMAL );
		$holds( 3, 'the answer approved' );

		// An answer becomes a comment, and an answer is deleted.
		$this->assertTrue( $service->answer_to_comment( $admin, $this->post( $two->id ), $this->post( $second->id ), $second->id, 'Now a comment.', '', null ) );
		$holds( 2, 'an answer made a comment' );
		$service->set_answer_status( $admin, $this->post( $three->id ), $third, Post::STATUS_HIDDEN );
		$this->assertTrue( $service->delete_answer( $admin, $this->post( $three->id ), $third ) );
		$holds( 1, 'an answer deleted' );

		// The answer of a visitor, claimed.
		$guests = $this->post( $service->create_answer( new Actor( null, 4712, '192.0.2.10' ), $third, 'An anonymous answer to claim.', '', null, 'Guest' ) );
		$service->claim( $author, $guests );
		$holds( 2, 'an answer claimed' );

		// The list is counted without reading the questions.
		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			if ( str_starts_with( $query, 'SELECT COUNT(*)' ) ) {
				$log[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		Services::activity_query()->by_user( 'answers', $id, 1, 10 );
		remove_filter( 'query', $record );
		$this->assertSame( array(), $log );

		// Counted again for every user at once, as the upgrade to the schema with the column does: with a
		// hidden question, the answers under which do not count.
		$service->set_question_status( $admin, $this->post( $first->id ), Post::STATUS_HIDDEN );
		$holds( 1, 'a question hidden before the upgrade' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET answers_shown = 77', $points ) );
		update_option( Installer::DB_VERSION_OPTION, 2 );
		Installer::install_site();
		$this->assertSame( Installer::DB_VERSION, Installer::installed_version() );
		$holds( 1, 'the upgrade' );
		$this->assertSame( 0, Services::points()->answers_shown( (int) $this->user()->user_id ), 'Nothing for who has no row.' );

		// Not again by an install that is no upgrade from before the column.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET answers_shown = 77 WHERE user_id = %d', $points, $id ) );
		update_option( Installer::DB_VERSION_OPTION, 3 );
		Installer::install_site();
		$this->assertSame( 77, Services::points()->answers_shown( $id ) );
		Services::points()->update_all( $id );
		$holds( 1, 'all statistics of the user counted again' );
	}

	public function test_the_kept_count_of_members_who_wrote_something_is_right_after_every_event(): void {
		global $wpdb;

		// F-473: every page of the sitemap of the users counted them with a scan of the points.
		$posts   = Schema::table( 'posts' );
		$table   = Schema::table( 'userpoints' );
		$service = Services::post_service();
		$admin   = Actor::user( $this->administrator() );
		$asker   = $this->user();
		$replier = $this->user();
		$claimer = $this->user();
		// Rows first: a new row drops the counts on its own.
		foreach ( array( $asker, $replier, $claimer ) as $member ) {
			$this->take_part( (int) $member->user_id );
		}
		$holds = function ( int $expected, string $after ) use ( $wpdb, $table ): void {
			$counted = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE questions > 0 OR answers > 0 OR comments > 0', $table ) );
			$this->assertSame( $expected, $counted, "Fresh count after: $after" );
			// Read, so the next event finds a stored count.
			$this->assertSame( $counted, Counts::get( Counts::AUTHORS ), "Kept count after: $after" );
		};
		$holds( 0, 'three members without posts' );

		$question = $this->ask( $asker, 'A question of the member who asks' );
		$holds( 1, 'a question' );
		$this->comment( $replier, $question, $question );
		$holds( 2, 'a comment' );

		$service->set_question_status( $admin, $this->post( $question->id ), Post::STATUS_HIDDEN );
		$holds( 1, 'the question hidden; the comment under it still counts' );
		$service->set_question_status( $admin, $this->post( $question->id ), Post::STATUS_NORMAL );
		$holds( 2, 'the question shown again' );

		// The answer of a visitor, claimed: the claim drops no count of its own.
		$guests = $this->post( $service->create_answer( new Actor( null, 4713, '192.0.2.11' ), $this->post( $question->id ), 'An anonymous answer to claim.', '', null, 'Guest' ) );
		$holds( 2, 'the answer of a visitor' );
		$service->claim( $claimer, $guests );
		$holds( 3, 'the answer claimed' );
		$service->set_answer_status( $admin, $this->post( $guests->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		$holds( 2, 'the answer hidden' );
		$service->set_answer_status( $admin, $this->post( $guests->id ), $this->post( $question->id ), Post::STATUS_NORMAL );
		$holds( 3, 'the answer shown again' );

		// Who still has other posts stays.
		$this->comment( $asker, $this->post( $question->id ), $this->post( $question->id ), 'A comment of the member who asked.' );
		$holds( 3, 'a comment of the member who asked' );
		$service->set_question_status( $admin, $this->post( $question->id ), Post::STATUS_HIDDEN );
		$holds( 3, 'the question hidden again; its author still has a comment' );
		$this->assertSame( 1, Services::points()->stats( (int) $asker->user_id )[ Points::COMMENTS ], 'The comment is kept.' );
		$service->set_question_status( $admin, $this->post( $question->id ), Post::STATUS_NORMAL );
		$holds( 3, 'the question shown once more' );

		// A change no service made, counted again as the tool that recalculates the points does.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET type = 'C_HIDDEN' WHERE user_id = %d", $posts, $replier->user_id ) );
		Services::points()->update_all( (int) $replier->user_id );
		$holds( 2, 'the statistics of the member who commented counted again' );

		// What changes nothing keeps the counts: neither a statistic of the posts that stays above 0, nor a vote.
		$mark = get_option( Counts::CHANGED_OPTION );
		Services::points()->update( (int) $asker->user_id, array( Points::QUESTIONS, Points::QUESTION_UPVOTES ) );
		Services::points()->update( (int) $replier->user_id, array( Points::COMMENTS, Points::ANSWERS ) );
		$this->assertSame( $mark, get_option( Counts::CHANGED_OPTION ), 'No count dropped without a change.' );

		// The posts of the member who asked erased for privacy, and the member who claimed deleted.
		$email = get_userdata( (int) $asker->user_id );
		$this->assertNotFalse( $email );
		Post_Data::erase_posts( $email->user_email );
		$holds( 1, 'the posts of a member erased' );
		if ( is_multisite() ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
			wpmu_delete_user( (int) $claimer->user_id );
		} else {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) $claimer->user_id );
		}
		$holds( 0, 'a member deleted' );
	}
}
