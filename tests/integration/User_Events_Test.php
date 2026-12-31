<?php
/**
 * Tests for user events and user deletion.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Services;
use EasyQ\Users\Levels;

/**
 * @covers \EasyQ\Users\User_Events
 */
final class User_Events_Test extends Test_Case {

	public function test_what_core_reports_fires_no_action_of_easyq_again(): void {
		// Registering, logging in and out, passwords and the WordPress profile have core's actions.
		$user_id = self::factory()->user->create();
		do_action( 'wp_login', 'login', get_userdata( $user_id ) );
		wp_set_current_user( $user_id );
		wp_update_user(
			array(
				'ID'         => $user_id,
				'first_name' => 'Ada',
			)
		);
		wp_set_password( 'A new password 1', $user_id );
		do_action( 'after_password_reset', get_userdata( $user_id ), 'Another password 2' );
		do_action( 'wp_logout', $user_id );
		$this->assertSame( array(), $this->event_names() );

		// What easyQ did on them still happens: the notice for new users, a profile change as a write.
		$this->assertSame( '1', (string) \EasyQ\Users\Site_Meta::get( $user_id, \EasyQ\Notices\Notices::WELCOME_META ) );
		$this->assertEqualsWithDelta( time(), (int) \EasyQ\Users\Site_Meta::get( $user_id, \EasyQ\Events\Activity_Tracker::LAST_WRITE_META ), 5 );
		\EasyQ\Users\Site_Meta::delete( $user_id, \EasyQ\Events\Activity_Tracker::LAST_WRITE_META );
		wp_set_password( 'A third password 3', $user_id );
		$this->assertEqualsWithDelta( time(), (int) \EasyQ\Users\Site_Meta::get( $user_id, \EasyQ\Events\Activity_Tracker::LAST_WRITE_META ), 5 );
	}

	/**
	 * @group ms-excluded
	 */
	public function test_deleting_a_user_keeps_posts_without_author(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$author   = $this->user();
		$voter    = $this->user();
		$question = $this->ask( $author );
		$answer   = $this->answer( $voter, $question );
		Services::votes()->vote( $voter, $question, 1 );
		Services::user_levels()->set_category_level( Actor::system(), (int) $voter->user_id, 1, Levels::EXPERT );

		wp_delete_user( (int) $voter->user_id );

		$this->assertNull( $this->post( $answer->id )->user_id );
		$this->assertSame( 0, $this->post( $question->id )->upvotes );
		$this->assertSame( 120, Services::points()->get( (int) $author->user_id ) );
		$this->assertSame( array(), Services::user_levels()->category_levels( (int) $voter->user_id ) );
		$this->assertSame( array( 'u_delete_before', 'u_delete' ), array_values( array_intersect( $this->event_names(), array( 'u_delete_before', 'u_delete' ) ) ) );
	}

	/**
	 * @group ms-excluded
	 */
	public function test_deleting_a_user_can_reassign_posts(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$author   = $this->user();
		$heir     = $this->user();
		$question = $this->ask( $author );

		wp_delete_user( (int) $author->user_id, (int) $heir->user_id );

		$this->assertSame( $heir->user_id, $this->post( $question->id )->user_id );
		$this->assertSame( 120, Services::points()->get( (int) $heir->user_id ) );
	}

	/**
	 * @group ms-excluded
	 */
	public function test_deleting_a_user_with_the_heir_0_keeps_posts_without_author(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';

		// F-492: 0 names no user, as null; the posts must not belong to the user 0.
		$author   = $this->user();
		$question = $this->ask( $author );

		wp_delete_user( (int) $author->user_id, 0 );

		$this->assertNull( $this->post( $question->id )->user_id );
	}

	public function test_a_rename_before_easyq_installed_its_tables_reads_none(): void {
		global $wpdb;

		// F-492: a name changed while easyQ is active but not yet installed on the site touches no table of easyQ.
		$user = self::factory()->user->create( array( 'display_name' => 'Before' ) );
		update_option( \EasyQ\Database\Installer::DB_VERSION_OPTION, 0 );
		$log    = array();
		$record = static function ( string $query ) use ( &$log, $wpdb ): string {
			if ( str_contains( $query, $wpdb->prefix . 'easyq_' ) ) {
				$log[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		wp_update_user(
			array(
				'ID'           => $user,
				'display_name' => 'After',
			)
		);
		remove_filter( 'query', $record );
		update_option( \EasyQ\Database\Installer::DB_VERSION_OPTION, \EasyQ\Database\Installer::DB_VERSION );

		$this->assertSame( array(), $log );
	}

	/**
	 * On a network, `wp_delete_user()` only removes the user from the site (`remove_user_from_blog()`
	 * in `wp-admin/includes/user.php`): their posts keep their author until the network deletes them.
	 *
	 * @group ms-required
	 */
	public function test_removing_a_user_from_a_site_of_a_network_keeps_their_posts(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$author   = $this->user();
		$question = $this->ask( $author );

		wp_delete_user( (int) $author->user_id );

		$this->assertSame( $author->user_id, $this->post( $question->id )->user_id );
		$this->assertSame( 120, Services::points()->get( (int) $author->user_id ) );
		$this->assertNotContains( 'u_delete', $this->event_names() );
	}

	/**
	 * @group ms-required
	 */
	public function test_deleting_a_user_from_the_network_removes_their_data(): void {
		require_once ABSPATH . 'wp-admin/includes/ms.php';

		$author   = $this->user();
		$question = $this->ask( $author );

		wpmu_delete_user( (int) $author->user_id );

		$this->assertNull( $this->post( $question->id )->user_id );
	}

	/**
	 * @group ms-required
	 */
	public function test_deleting_a_user_from_the_network_skips_sites_without_easyq(): void {
		require_once ABSPATH . 'wp-admin/includes/ms.php';
		global $wpdb;

		$this->activate_network_wide();
		$with = self::factory()->blog->create();
		update_site_option( 'active_sitewide_plugins', array() );
		$without = self::factory()->blog->create();
		$this->assertFalse( $this->table_exists( $wpdb->get_blog_prefix( $without ) . 'easyq_posts' ) );
		$author = $this->user();
		$this->ask( $author );

		$suppress = $wpdb->suppress_errors();
		$errors   = array();
		$record   = static function ( string $query ) use ( &$errors, $wpdb, $without ): string {
			if ( str_contains( $query, $wpdb->get_blog_prefix( $without ) . 'easyq_' ) ) {
				$errors[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		wpmu_delete_user( (int) $author->user_id );
		remove_filter( 'query', $record );
		$wpdb->suppress_errors( $suppress );

		$this->assertSame( array(), $errors, 'No query reaches the tables easyQ never created.' );
		$this->assertSame( 2, count( array_keys( $this->event_names(), 'u_delete', true ) ), "The main site and site $with." );
	}

	/**
	 * Deletes a user as a screen does that has not loaded easyQ: the screens of a network load
	 * the plugins of the main site only, and on a single site easyQ may be deactivated.
	 *
	 * @param int $user_id User ID.
	 */
	private static function delete_without_easyq( int $user_id ): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . 'wp-admin/includes/ms.php';
		foreach ( array( 'wpmu_delete_user', 'delete_user', 'deleted_user', 'remove_user_from_blog' ) as $hook ) {
			remove_all_actions( $hook );
		}

		if ( is_multisite() ) {
			wpmu_delete_user( $user_id );
		} else {
			wp_delete_user( $user_id );
		}
	}

	public function test_the_daily_run_removes_the_data_of_users_deleted_without_easyq(): void {
		global $wpdb;
		$author   = $this->user();
		$voter    = $this->user();
		$question = $this->ask( $author );
		$answer   = $this->answer( $voter, $question );
		Services::votes()->vote( $voter, $question, 1 );
		Services::user_levels()->set_category_level( Actor::system(), (int) $voter->user_id, 1, Levels::EXPERT );
		$points = static fn ( int $user_id ): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', \EasyQ\Database\Schema::table( 'userpoints' ), $user_id ) );
		$this->assertSame( 1, $points( (int) $voter->user_id ) );

		self::delete_without_easyq( (int) $voter->user_id );
		$this->assertSame( $voter->user_id, $this->post( $answer->id )->user_id, 'The data stays at first.' );

		\EasyQ\Privacy\IP_Retention::run();

		Services::posts()->forget( $answer->id );
		Services::posts()->forget( $question->id );
		$this->assertNull( $this->post( $answer->id )->user_id );
		$this->assertSame( 0, $this->post( $question->id )->upvotes );
		$this->assertSame( 0, $points( (int) $voter->user_id ) );
		$this->assertSame( array(), Services::user_levels()->category_levels( (int) $voter->user_id ) );
		$this->assertContains( 'u_delete', $this->event_names() );
		// The users who exist keep theirs.
		$this->assertSame( $author->user_id, $this->post( $question->id )->user_id );
		$this->assertSame( 1, $points( (int) $author->user_id ) );
	}

	public function test_the_daily_run_looks_at_every_column_that_names_a_user(): void {
		global $wpdb;
		$schema = array();
		foreach ( \EasyQ\Database\Schema::definitions( $wpdb->prefix, '' ) as $sql ) {
			if ( 1 === preg_match( '/CREATE TABLE ' . preg_quote( $wpdb->prefix, '/' ) . 'easyq_(\w+) \(/', $sql, $table ) ) {
				preg_match_all( '/^(\w*user_id) bigint/m', $sql, $columns );
				foreach ( $columns[1] as $column ) {
					$schema[] = $table[1] . '.' . $column;
				}
			}
		}
		$listed = array_map(
			static fn ( array $source ): string => $source[0] . '.' . $source[1],
			(array) ( new \ReflectionClassConstant( \EasyQ\Users\User_Events::class, 'USER_COLUMNS' ) )->getValue()
		);

		$this->assertGreaterThan( 10, count( $schema ) );
		$this->assertSame( array(), array_values( array_diff( $schema, $listed ) ) );
		// Favorites of a user name them in another column, and so does every table of entities
		// (`entity_type` and `entity_id`): there the type `U` is a user. The levels of a user
		// hold categories only (`User_Levels::ENTITY_CATEGORY`), as `qa_userlevels`.
		$entities = array();
		foreach ( \EasyQ\Database\Schema::definitions( $wpdb->prefix, '' ) as $sql ) {
			if ( 1 === preg_match( '/CREATE TABLE ' . preg_quote( $wpdb->prefix, '/' ) . 'easyq_(\w+) \(/', $sql, $table ) && 1 === preg_match( '/^entity_type /m', $sql ) && 1 === preg_match( '/^entity_id /m', $sql ) ) {
				$entities[] = $table[1] . '.entity_id';
			}
		}
		$this->assertContains( 'userlevels.entity_id', $entities );
		$entities = array_values( array_diff( $entities, array( 'userlevels.entity_id' ) ) );
		$this->assertContains( 'userfavorites.entity_id', $entities );
		$this->assertGreaterThanOrEqual( 3, count( $entities ) );
		$by_user = array_map(
			static fn ( array $source ): string => $source[0] . '.' . $source[1],
			array_filter( (array) ( new \ReflectionClassConstant( \EasyQ\Users\User_Events::class, 'USER_COLUMNS' ) )->getValue(), static fn ( array $source ): bool => 'U' === ( $source[2] ?? null ) )
		);
		$this->assertSame( array(), array_values( array_diff( $entities, $by_user ) ) );
	}

	public function test_the_daily_run_removes_a_deleted_user_who_is_only_a_favorite(): void {
		$fan  = $this->user();
		$star = $this->user();
		global $wpdb;
		$wpdb->insert(
			\EasyQ\Database\Schema::table( 'userfavorites' ),
			array(
				'user_id'     => (int) $fan->user_id,
				'entity_type' => 'U',
				'entity_id'   => (int) $star->user_id,
			)
		);
		$count = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entity_type = 'U' AND entity_id = %d", \EasyQ\Database\Schema::table( 'userfavorites' ), (int) $star->user_id ) );
		$this->assertSame( 1, $count() );
		self::delete_without_easyq( (int) $star->user_id );

		// A favorite question has a number no user has: it names no user.
		$wpdb->insert(
			\EasyQ\Database\Schema::table( 'userfavorites' ),
			array(
				'user_id'     => (int) $fan->user_id,
				'entity_type' => 'Q',
				'entity_id'   => 987654,
			)
		);

		( new \EasyQ\Users\User_Events( Services::posts(), Services::points() ) )->remove_data_of_deleted_users();

		$this->assertSame( 0, $count() );
		$deleted = array();
		foreach ( $this->events as $event ) {
			if ( 'u_delete' === $event['event'] ) {
				$deleted[] = $event['params']['user_id'];
			}
		}
		$this->assertSame( array( (int) $star->user_id ), $deleted );
	}

	public function test_the_daily_run_removes_deleted_users_a_part_at_a_time(): void {
		$events = new \EasyQ\Users\User_Events( Services::posts(), Services::points() );
		$asker  = $this->user();
		$voters = array( $this->user(), $this->user() );
		$this->ask( $asker, 'A question of the first user' );
		$target = $this->ask( $this->user(), 'A question to vote on' );
		foreach ( $voters as $voter ) {
			Services::votes()->vote( $voter, $target, 1 );
		}
		foreach ( array_merge( array( $asker ), $voters ) as $user ) {
			self::delete_without_easyq( (int) $user->user_id );
		}

		// One from the posts, two from the votes: the part holds two.
		$this->assertSame( 2, $events->remove_data_of_deleted_users( 2 ) );
		$this->assertSame( 1, $events->remove_data_of_deleted_users( 2 ) );
		$this->assertSame( 0, $events->remove_data_of_deleted_users( 2 ) );
	}

	/**
	 * On a network, wp_delete_user() removes the user from the site only.
	 *
	 * @group ms-excluded
	 */
	public function test_deleting_a_voter_brings_the_hotness_back(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$other    = $this->ask( $this->user(), 'Another question to vote on' );
		$before   = array( $this->post( $question->id )->hotness, $this->post( $other->id )->hotness );
		$voter    = $this->user();
		Services::votes()->vote( $voter, $answer, 1 );
		Services::votes()->vote( $voter, $other, 1 );
		$unupvoted = \EasyQ\Stats\Counts::get( \EasyQ\Stats\Counts::UNUPVOTED );
		Services::posts()->forget( $question->id );
		Services::posts()->forget( $other->id );
		$this->assertNotSame( $before, array( $this->post( $question->id )->hotness, $this->post( $other->id )->hotness ) );

		wp_delete_user( (int) $voter->user_id );

		Services::posts()->forget( $question->id );
		Services::posts()->forget( $other->id );
		$this->assertSame( $before, array( $this->post( $question->id )->hotness, $this->post( $other->id )->hotness ), 'The hotness counts the votes of the question, not of its answers.' );
		$this->assertSame( $unupvoted + 1, \EasyQ\Stats\Counts::get( \EasyQ\Stats\Counts::UNUPVOTED ), 'The question has no upvote again.' );
	}

	/**
	 * On a network, wp_delete_user() removes the user from the site only.
	 *
	 * @group ms-excluded
	 */
	public function test_the_heir_of_the_posts_keeps_no_vote_on_them(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$author   = $this->user();
		$heir     = $this->user();
		$question = $this->ask( $author );
		Services::votes()->vote( $heir, $question, -1 );
		$this->assertSame( 1, $this->post( $question->id )->downvotes );

		wp_delete_user( (int) $author->user_id, (int) $heir->user_id );

		// Users cannot vote on their own posts, nor change such a vote, as claim() removes it.
		Services::posts()->forget( $question->id );
		$this->assertSame( (int) $heir->user_id, $this->post( $question->id )->user_id );
		$this->assertSame( 0, $this->post( $question->id )->downvotes );
		$this->assertSame( 0, Services::votes()->vote_of( $question->id, (int) $heir->user_id ) );
	}

	public function test_an_heir_who_received_no_posts_costs_no_query(): void {
		global $wpdb;
		$events = new \EasyQ\Users\User_Events( Services::posts(), Services::points() );
		$heir   = (int) $this->user()->user_id;
		$before = $wpdb->num_queries;
		$events->remove_own_votes( $heir, array() );
		$this->assertSame( $before, $wpdb->num_queries, 'Nothing to remove, nothing asked.' );
	}
}
