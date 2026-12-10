<?php
/**
 * Tests for the site-wide counts.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Stats\Counts;

/**
 * @covers \EasyQ\Stats\Counts
 */
final class Counts_Test extends Test_Case {

	public function test_caches_counts_until_invalidated(): void {
		$this->assertSame( 0, Counts::get( Counts::QUESTIONS ) );

		// Insert directly, bypassing the services that invalidate the count.
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'easyq_posts',
			array(
				'type'    => 'Q',
				'created' => current_time( 'mysql', true ),
			)
		);

		$this->assertSame( 0, Counts::get( Counts::QUESTIONS ) );

		Counts::invalidate( Counts::QUESTIONS );

		$this->assertSame( 1, Counts::get( Counts::QUESTIONS ) );
	}

	public function test_invalidating_without_names_clears_all_counts(): void {
		Counts::get( Counts::QUESTIONS );
		Counts::get( Counts::ANSWERS );

		Counts::invalidate();

		$this->assertSame( array(), get_option( Counts::OPTION ) );
	}

	/**
	 * A count that was taken while a post was added is not kept: the request that counted
	 * stores its number after the other request marked the counts as outdated, and before the
	 * fix that number stayed until the next post (suspicion of the review of 2026-12-09).
	 */
	public function test_a_count_taken_while_a_post_is_added_is_not_kept(): void {
		$author = $this->user();
		$this->ask( $author, 'The first question' );
		$this->assertSame( array(), get_option( Counts::OPTION, array() ), 'Nothing is stored when the count starts.' );

		// The other request: it adds a question after this one counted and before it stores.
		$added = false;
		$other = function ( $value ) use ( &$added, $author ) {
			if ( ! $added ) {
				$added = true;
				$this->ask( $author, 'A question of another request' );
			}

			return $value;
		};
		add_filter( 'pre_update_option_' . Counts::OPTION, $other );
		$this->assertSame( 1, Counts::get( Counts::QUESTIONS ), 'The number as it was when it was counted.' );
		remove_filter( 'pre_update_option_' . Counts::OPTION, $other );
		$this->assertTrue( $added );

		$this->assertSame( 2, Counts::get( Counts::QUESTIONS ) );
		$this->assertSame( 2, Counts::get( Counts::QUESTIONS ), 'And it is stored: the next read counts nothing.' );
		$queries = get_num_queries();
		Counts::get( Counts::QUESTIONS );
		$this->assertSame( $queries, get_num_queries() );
	}

	/**
	 * A request that stores one count does not bring back another count that was marked as
	 * outdated after it read them.
	 */
	public function test_storing_a_count_does_not_bring_back_an_outdated_one(): void {
		$author = $this->user();
		$this->ask( $author, 'The first question' );
		$this->assertSame( 1, Counts::get( Counts::QUESTIONS ) );

		$added = false;
		$other = function ( $value ) use ( &$added, $author ) {
			if ( ! $added ) {
				$added = true;
				$this->ask( $author, 'A question of another request' );
			}

			return $value;
		};
		add_filter( 'pre_update_option_' . Counts::OPTION, $other );
		// This request read the questions as 1 and now stores the answers.
		$this->assertSame( 0, Counts::get( Counts::ANSWERS ) );
		remove_filter( 'pre_update_option_' . Counts::OPTION, $other );

		$this->assertSame( 2, Counts::get( Counts::QUESTIONS ) );
	}

	public function test_the_counts_and_their_mark_load_with_the_other_options(): void {
		// Read on every page: an option that is not autoloaded costs a query of its own. Whichever
		// call creates the option decides, so each is asked on its own (F-411).
		delete_option( Counts::OPTION );
		delete_option( Counts::CHANGED_OPTION );
		Counts::get( Counts::QUESTIONS );
		$this->assertArrayHasKey( Counts::OPTION, wp_load_alloptions( true ), 'Created by get().' );

		delete_option( Counts::OPTION );
		Counts::invalidate();
		$autoloaded = wp_load_alloptions( true );
		$this->assertArrayHasKey( Counts::CHANGED_OPTION, $autoloaded, 'Created by invalidate().' );
		$this->assertArrayHasKey( Counts::OPTION, $autoloaded, 'Created by invalidate().' );
	}

	public function test_what_is_stored_and_is_no_count_is_counted_again_and_not_kept(): void {
		// The option may carry what another version or another plugin wrote (F-412).
		$this->ask( $this->user() );
		$mark = get_option( Counts::CHANGED_OPTION );
		$this->assertIsString( $mark );
		update_option(
			Counts::OPTION,
			array(
				'_changed'        => $mark,
				Counts::QUESTIONS => 'many',
				7                 => 5,
			)
		);

		$this->assertSame( 1, Counts::get( Counts::QUESTIONS ) );
		$this->assertSame(
			array(
				'_changed'        => $mark,
				Counts::QUESTIONS => 1,
			),
			get_option( Counts::OPTION )
		);
	}

	public function test_unknown_counts_are_zero(): void {
		$this->assertSame( 0, Counts::calculate( 'unknown' ) );
	}
}
