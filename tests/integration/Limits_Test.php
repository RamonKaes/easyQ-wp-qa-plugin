<?php
/**
 * Tests for rate limits.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Limits\Limits;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * @covers \EasyQ\Limits\Limits
 */
final class Limits_Test extends Test_Case {

	public function test_posting_counts_towards_the_limits(): void {
		$author = $this->user();
		$limits = Services::limits();

		$this->assertSame( 10, $limits->remaining( Limits::QUESTIONS, $author ) );

		$this->ask( $author );

		$this->assertSame( 9, $limits->remaining( Limits::QUESTIONS, $author ) );
	}

	public function test_the_lower_of_user_and_ip_limit_applies(): void {
		Options::update(
			'spam',
			array(
				'max_rate_user_as' => 5,
				'max_rate_ip_as'   => 2,
			)
		);
		$limits = Services::limits();
		$first  = new Actor( self::factory()->user->create(), null, '198.51.100.7' );
		$second = new Actor( self::factory()->user->create(), null, '198.51.100.7' );

		$limits->increment( Limits::ANSWERS, $first );
		$limits->increment( Limits::ANSWERS, $first );

		$this->assertSame( 0, $limits->remaining( Limits::ANSWERS, $second ) );
		$this->assertSame( 2, $limits->remaining( Limits::ANSWERS, new Actor( (int) $second->user_id, null, '198.51.100.8' ) ) );
	}

	public function test_counts_restart_every_hour(): void {
		global $wpdb;

		// The period is the hour: "10 questions an hour" with a longer period would be 10 a day.
		$before = intdiv( time(), HOUR_IN_SECONDS );
		$this->assertContains( Limits::period(), array( $before, intdiv( time(), HOUR_IN_SECONDS ) ) );

		$actor  = $this->user();
		$limits = Services::limits();
		$limits->increment( Limits::VOTES, $actor );

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET period = period - 1', $wpdb->prefix . 'easyq_userlimits' ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET period = period - 1', $wpdb->prefix . 'easyq_iplimits' ) );

		$this->assertSame( 300, $limits->remaining( Limits::VOTES, $actor ) );

		$limits->increment( Limits::VOTES, $actor );
		$this->assertSame( 299, $limits->remaining( Limits::VOTES, $actor ) );
	}

	public function test_delayed_events_are_not_counted_again(): void {
		$actor  = $this->user();
		$limits = Services::limits();

		$limits->count_event( 'q_post', array( 'delayed' => '2026-01-01 00:00:00' ), $actor );
		$limits->count_event( 'unknown_event', array(), $actor );

		$this->assertSame( 10, $limits->remaining( Limits::QUESTIONS, $actor ) );
	}

	public function test_blocks_ip_addresses(): void {
		Options::update( 'spam', array( 'block_ips_write' => '203.0.113.*' ) );

		$this->assertTrue( Services::limits()->is_ip_blocked( new Actor( null, null, '203.0.113.50' ) ) );
		$this->assertFalse( Services::limits()->is_ip_blocked( new Actor( null, null, '198.51.100.1' ) ) );
	}

	public function test_anonymized_addresses_share_a_limit(): void {
		Options::update(
			'spam',
			array(
				'ip_anonymize'      => true,
				'max_rate_ip_flags' => 3,
			)
		);
		$limits = Services::limits();

		$limits->increment( Limits::FLAGS, new Actor( null, null, '192.0.2.10' ) );

		$this->assertSame( 2, $limits->remaining( Limits::FLAGS, new Actor( null, null, '192.0.2.99' ) ) );
		$this->assertSame( 3, $limits->remaining( Limits::FLAGS, new Actor( null, null, '198.51.100.99' ) ) );
	}

	public function test_posts_sent_at_the_same_moment_do_not_pass_the_limit_together(): void {
		// F-350: fourteen questions sent at once all passed the check of the permissions before
		// one of them was counted, and thirteen were stored with a limit of ten. The posts are
		// created one after the other, under one lock; there the limit is asked again.
		Options::update( 'spam', array( 'max_rate_user_qs' => 1 ) );
		$author = $this->user();
		$this->assertSame( 1, Services::limits()->remaining( Limits::QUESTIONS, $author ) );
		// The request that came first is counted while this one waits for the lock.
		$this->ask( $author, 'The question that was counted first' );
		$created = false;

		$result = \EasyQ\Posts\Duplicates::create(
			$author,
			\EasyQ\Posts\Post::QUESTION,
			null,
			'A question that passed the check a moment ago',
			'With a text of its own.',
			'',
			static function () use ( &$created ): int {
				$created = true;
				return 0;
			}
		);

		$this->assertFalse( $created );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'easyq_limit', $result->get_error_code() );
		$this->assertSame( array( 'status' => 429 ), $result->get_error_data() );

		// And one that has its hour left goes through, also for answers and comments.
		Options::update( 'spam', array( 'max_rate_user_qs' => 2 ) );
		$this->assertSame( 7, \EasyQ\Posts\Duplicates::create( $author, \EasyQ\Posts\Post::QUESTION, null, 'Another question with an hour left', 'Text.', '', static fn (): int => 7 ) );
		Options::update( 'spam', array( 'max_rate_user_as' => 0 ) );
		$this->assertInstanceOf( \WP_Error::class, \EasyQ\Posts\Duplicates::create( $author, \EasyQ\Posts\Post::ANSWER, 1, '', 'An answer over the limit.', '', static fn (): int => 8 ) );
		Options::update( 'spam', array( 'max_rate_user_cs' => 0 ) );
		$this->assertInstanceOf( \WP_Error::class, \EasyQ\Posts\Duplicates::create( $author, \EasyQ\Posts\Post::COMMENT, 1, '', 'A comment over the limit.', '', static fn (): int => 9 ) );
	}
}
