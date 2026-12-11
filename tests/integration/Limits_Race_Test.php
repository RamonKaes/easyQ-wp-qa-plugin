<?php
/**
 * Tests the limits of an hour against requests sent at the same moment.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Limits\Limits;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * The check of the permissions and the count of an action are two steps of a request. Requests
 * sent at the same moment all passed the check before one of them was counted: with a limit
 * of five flags an hour, six of eight flags sent at once went through (F-352, found by the
 * abuse catalogue). An action that counts now runs under a lock of its user and its address,
 * where the limit is asked again.
 *
 * @covers \EasyQ\Limits\Limits::within
 * @covers \EasyQ\Limits\Limits::refused
 */
final class Limits_Race_Test extends REST_Test_Case {

	/**
	 * Uses up the limit of an action for an actor, as the requests that came first did.
	 *
	 * @param string $action  Action.
	 * @param int    $user_id User.
	 */
	private function use_up( string $action, int $user_id ): void {
		$actor = \EasyQ\Actor::user( $user_id );
		for ( $i = Services::limits()->remaining( $action, $actor ); $i > 0; $i-- ) {
			Services::limits()->increment( $action, $actor );
		}
	}

	/**
	 * Data: each action of a request that counts towards a limit, with what it would store.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function actions(): array {
		return array(
			'a vote'            => array( Limits::VOTES, 'vote', 'uservotes' ),
			'a flag'            => array( Limits::FLAGS, 'flag', 'uservotes' ),
			'a post on a wall'  => array( Limits::WALL_POSTS, 'wall', 'messages' ),
			'a private message' => array( Limits::MESSAGES, 'message', 'messages' ),
		);
	}

	/**
	 * @dataProvider actions
	 *
	 * @param string $action Action.
	 * @param string $kind   Which request.
	 * @param string $table  Table the action writes to.
	 */
	public function test_a_request_that_passed_the_check_is_refused_when_the_limit_is_reached_meanwhile( string $action, string $kind, string $table ): void {
		$question = $this->ask( $this->user() );
		$other    = (int) $this->user()->user_id;
		$this->take_part( $other );
		$user_id = $this->login();
		$this->take_part( $user_id );
		[ $route, $params ] = match ( $kind ) {
			'vote'    => array( "/posts/$question->id/vote", array( 'vote' => 1 ) ),
			'flag'    => array( "/posts/$question->id/flag", array( 'flag' => true ) ),
			'wall'    => array( "/users/$other/wall", array( 'content' => 'A post on the wall of another user.' ) ),
			'message' => array(
				'/messages',
				array(
					'to'      => $other,
					'content' => 'A private message to another user.',
				),
			),
		};
		$wpdb   = DB::wpdb();
		$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( $table ) ) );

		// The requests sent at the same moment are counted after this one passed its check and
		// before it acts: core runs this filter between the two (WP_REST_Server::respond_to_request()).
		$meanwhile = function ( mixed $result ) use ( $action, $user_id ): mixed {
			$this->use_up( $action, $user_id );
			return $result;
		};
		add_filter( 'rest_dispatch_request', $meanwhile );
		$response = $this->request( 'POST', $route, $params );
		remove_filter( 'rest_dispatch_request', $meanwhile );

		$this->assertSame( 429, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'easyq_limit', $this->data( $response )['code'] ?? null );
		$this->assertSame( $before, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( $table ) ) ), 'Nothing is stored.' );
	}

	/**
	 * @dataProvider actions
	 *
	 * @param string $action Action.
	 * @param string $kind   Which request.
	 */
	public function test_the_same_request_goes_through_while_the_hour_has_room( string $action, string $kind ): void {
		$question = $this->ask( $this->user() );
		$other    = (int) $this->user()->user_id;
		$this->take_part( $other );
		$user_id = $this->login();
		$this->take_part( $user_id );
		[ $route, $params ] = match ( $kind ) {
			'vote'    => array( "/posts/$question->id/vote", array( 'vote' => 1 ) ),
			'flag'    => array( "/posts/$question->id/flag", array( 'flag' => true ) ),
			'wall'    => array( "/users/$other/wall", array( 'content' => 'A post on the wall of another user.' ) ),
			'message' => array(
				'/messages',
				array(
					'to'      => $other,
					'content' => 'A private message to another user.',
				),
			),
		};
		$left = Services::limits()->remaining( $action, \EasyQ\Actor::user( $user_id ) );

		$response = $this->request( 'POST', $route, $params );

		$this->assertContains( $response->get_status(), array( 200, 201 ), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( $left - 1, Services::limits()->remaining( $action, \EasyQ\Actor::user( $user_id ) ), 'The action is counted once.' );
	}

	public function test_the_action_runs_under_the_locks_of_its_user_and_its_address_which_are_free_afterwards(): void {
		$wpdb  = DB::wpdb();
		$actor = $this->user();
		$names = array(
			$wpdb->prefix . 'easyq_limit_' . md5( Limits::FLAGS . '|user|' . $actor->user_id ),
			$wpdb->prefix . 'easyq_limit_' . md5( Limits::FLAGS . '|ip|' . $actor->stored_ip() ),
		);
		$free  = static fn (): array => array_map( static fn ( string $name ): string => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $name ) ), $names );

		$this->assertSame( array( '1', '1' ), $free() );
		$inside = Services::limits()->within( Limits::FLAGS, $actor, $free );
		$this->assertSame( array( '0', '0' ), $inside, 'Both locks are held while the action runs.' );
		$this->assertSame( array( '1', '1' ), $free() );

		// Also when the action throws, and when the limit refuses it.
		try {
			Services::limits()->within(
				Limits::FLAGS,
				$actor,
				static function (): never {
					throw new \RuntimeException( 'The action failed.' );
				}
			);
			$this->fail( 'The exception of the action is handed on.' );
		} catch ( \RuntimeException $exception ) {
			$this->assertSame( array( '1', '1' ), $free() );
		}
		Options::update( 'spam', array( 'max_rate_user_flags' => 0 ) );
		$refused = Services::limits()->within( Limits::FLAGS, $actor, static fn (): string => 'ran' );
		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertTrue( Limits::refused( $refused ) );
		$this->assertFalse( Limits::refused( new \WP_Error( 'easyq_duplicate' ) ) );
		$this->assertSame( array( '1', '1' ), $free() );
	}

	public function test_a_lock_that_stays_taken_does_not_let_a_spent_hour_pass(): void {
		// A lock another request keeps past the wait is not got (`GET_LOCK` gives 0, played by
		// Cores filter `query`): the limit is still asked, and a spent hour refuses (F-459).
		$actor = $this->user();
		$taken = static fn ( string $query ): string => str_starts_with( $query, 'SELECT GET_LOCK(' ) ? 'SELECT 0' : $query;
		add_filter( 'query', $taken );
		Options::update( 'spam', array( 'max_rate_user_flags' => 0 ) );
		$refused = Services::limits()->within( Limits::FLAGS, $actor, static fn (): string => 'ran' );
		Options::update( 'spam', array( 'max_rate_user_flags' => 10 ) );
		$room = Services::limits()->within( Limits::FLAGS, $actor, static fn (): string => 'ran' );
		remove_filter( 'query', $taken );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertTrue( Limits::refused( $refused ) );
		$this->assertSame( 'ran', $room, 'With room in the hour the action runs, as without locks before.' );
	}

	public function test_every_action_with_a_limit_of_a_request_is_asked_again_under_a_lock(): void {
		// The actions, read from the plugin: every constant of one letter of Limits.
		$actions = array();
		foreach ( ( new \ReflectionClass( Limits::class ) )->getReflectionConstants() as $constant ) {
			if ( $constant->isPublic() && is_string( $constant->getValue() ) && 1 === strlen( $constant->getValue() ) ) {
				$actions[] = $constant->getName();
			}
		}
		$this->assertGreaterThanOrEqual( 11, count( $actions ) );

		$source = '';
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( \EasyQ\PLUGIN_DIR . '/includes', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$source .= (string) file_get_contents( (string) $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin.
		}
		// Registrations and failed logins are counted by core's forms, which easyQ does not run:
		// `Account_Limits` refuses them on core's hooks, without a step of its own in between.
		$elsewhere = array( 'REGISTRATIONS', 'LOGINS' );
		$open      = array();
		foreach ( array_diff( $actions, $elsewhere ) as $name ) {
			$under_post_lock = 1 === preg_match( '/Post::[A-Z]+\s*=> Limits::' . $name . ',/', $source );
			$under_own_lock  = 1 === preg_match( '/->within\(\s*Limits::' . $name . ',/', $source );
			if ( ! $under_post_lock && ! $under_own_lock ) {
				$open[] = $name;
			}
		}

		$this->assertSame( array(), $open );
	}
}
