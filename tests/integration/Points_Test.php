<?php
/**
 * Tests for user points.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Points\Points;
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
}
