<?php
/**
 * Tests for user lists, titles and statistics.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Schema;
use EasyQ\Points\Points;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;

/**
 * @covers \EasyQ\Users\User_Query
 * @covers \EasyQ\Users\User_Titles
 * @covers \EasyQ\Points\Points
 */
final class User_Query_Test extends Test_Case {

	public function test_lists_users_by_points(): void {
		$top    = $this->user();
		$middle = $this->user();
		$this->ask( $top );
		$this->ask( $top, 'Another question for more points' );
		$this->ask( $middle );

		$found = Services::user_query()->find( 'points', 1, 10 );

		$this->assertSame( array( $top->user_id, $middle->user_id ), $found['ids'] );
		$this->assertSame( 2, $found['total'] );
		$this->assertSame( array( $middle->user_id ), Services::user_query()->find( 'points', 2, 1 )['ids'] );
	}

	public function test_the_list_by_points_is_read_along_the_index_and_its_total_from_the_kept_count(): void {
		// F-361: with 20,000 members a page of thirty sorted every row of the points and counted every row.
		$top = $this->user();
		$this->ask( $top );
		$this->ask( $top, 'Another question for more points' );
		$first  = $this->user();
		$second = $this->user();
		$this->ask( $first, 'A question of the first of two with the same points' );
		$this->ask( $second, 'A question of the second of two with the same points' );
		// Once before: the first list after a new member stores the count the next ones read.
		Services::user_query()->find( 'points', 1, 10 );

		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			if ( str_contains( $query, Schema::table( 'userpoints' ) ) ) {
				$log[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		$found = Services::user_query()->find( 'points', 1, 10 );
		remove_filter( 'query', $record );

		// Users with the same points: the later one first, the order in which the index is read backwards.
		$this->assertSame( array( $top->user_id, $second->user_id, $first->user_id ), $found['ids'] );
		$this->assertSame( 3, $found['total'] );
		$this->assertCount( 1, $log, implode( "\n", $log ) );
		$this->assertStringContainsString( 'ORDER BY points DESC, user_id DESC LIMIT 0, 10', $log[0] );

		// The kept count follows who takes part and who leaves.
		$late = $this->user();
		$this->ask( $late, 'A question of somebody who came late' );
		$this->assertSame( 4, Services::user_query()->find( 'points', 1, 10 )['total'] );
		// A user belongs to the whole network: there only wpmu_delete_user() removes them.
		is_multisite() ? wpmu_delete_user( (int) $late->user_id ) : wp_delete_user( (int) $late->user_id );
		$this->assertSame( 3, Services::user_query()->find( 'points', 1, 10 )['total'] );
	}

	public function test_lists_the_newest_users(): void {
		$older = self::factory()->user->create( array( 'user_registered' => '2020-01-01 00:00:00' ) );
		$newer = self::factory()->user->create( array( 'user_registered' => '2026-01-01 00:00:00' ) );

		$quiet = self::factory()->user->create( array( 'user_registered' => '2026-02-01 00:00:00' ) );
		$this->take_part( $older );
		$this->take_part( $newer );

		// Who may list users sees every user by registration, as core sorts users by it only for them.
		$ids = Services::user_query()->find( 'newest', 1, 100, $this->administrator() )['ids'];
		$this->assertLessThan( array_search( $older, $ids, true ), array_search( $newer, $ids, true ) );
		$this->assertContains( $quiet, $ids );

		// Others see the profiles they may open: users who took part (F-217).
		foreach ( array( null, (int) $this->user()->user_id ) as $viewer ) {
			$found = Services::user_query()->find( 'newest', 1, 100, $viewer );
			$this->assertSame( array( $newer, $older ), array_values( array_intersect( $found['ids'], array( $newer, $older, $quiet ) ) ) );
			$this->assertSame( count( $found['ids'] ), $found['total'] );
		}
	}

	public function test_lists_users_with_special_levels_highest_first(): void {
		Options::update( 'general', array( 'role_levels' => array( 'editor' => Levels::MODERATOR ) ) );
		$expert = self::factory()->user->create( array( 'display_name' => 'Expert' ) );
		$editor = self::factory()->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Editor',
			)
		);
		$basic  = self::factory()->user->create();
		Services::user_levels()->set_level( Actor::system(), $expert, Levels::EXPERT );

		$found = Services::user_query()->find( 'special', 1, 10, $this->administrator() );

		$this->assertSame( $editor, $found['ids'][0] );
		$this->assertContains( $expert, $found['ids'] );
		$this->assertNotContains( $basic, $found['ids'] );

		// Others see only the special users who took part (F-217).
		$this->take_part( $expert );
		$this->assertSame( array( $expert ), Services::user_query()->find( 'special', 1, 10, (int) $this->user()->user_id )['ids'] );
	}

	public function test_titles_come_from_points_also_for_experts(): void {
		Options::update(
			'points',
			array(
				'user_titles' => array(
					100   => 'Newcomer',
					150   => 'Regular',
					'bad' => 'Ignored',
				),
			)
		);
		$user   = $this->user();
		$expert = self::factory()->user->create();
		Services::user_levels()->set_level( Actor::system(), $expert, Levels::EXPERT );

		$this->assertSame( 'Newcomer', Services::user_titles()->title( (int) $user->user_id ) );
		$this->assertSame( 'Regular', Services::user_titles()->points_title( 200 ) );
		$this->assertSame( '', Services::user_titles()->points_title( 10 ) );
		// The level is shown apart from the title of the points (F-286): a new expert has the
		// points of a new user, so the same title, and not the label of the level.
		$this->assertSame( 'Newcomer', Services::user_titles()->title( $expert ) );
	}

	public function test_returns_statistics_and_rank(): void {
		$first  = $this->user();
		$second = $this->user();
		$this->ask( $first );
		$question = $this->ask( $second );
		$this->answer( $first, $question );

		$stats = Services::points()->stats( (int) $first->user_id );

		$this->assertSame( 1, $stats[ Points::QUESTIONS ] );
		$this->assertSame( 1, $stats[ Points::ANSWERS ] );
		$this->assertSame( 160, $stats['points'] );
		$this->assertSame( 1, Services::points()->rank( (int) $first->user_id ) );
		$this->assertSame( 2, Services::points()->rank( (int) $second->user_id ) );
		$this->assertNull( Services::points()->rank( self::factory()->user->create() ) );
		$this->assertSame( 0, Services::points()->stats( 999999 )[ Points::QUESTIONS ] );
	}

	/**
	 * @group ms-required
	 */
	public function test_users_of_other_sites_are_members_once_they_take_part(): void {
		$outsider = self::factory()->user->create_and_get();
		remove_user_from_blog( $outsider->ID, get_current_blog_id() );

		$this->assertFalse( Services::user_query()->is_member( $outsider ) );

		$this->ask( new Actor( $outsider->ID ) );

		$this->assertTrue( Services::user_query()->is_member( $outsider ) );
	}
}
