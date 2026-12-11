<?php
/**
 * Tests for the command of easyQ on the command line, called directly.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\CLI\Command;
use EasyQ\Database\Schema;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Tests\Integration\Seams\CLI_Progress_Bar;
use EasyQ\Tools\Tools;
use EasyQ_Test_CLI_Exit;
use WP_CLI;

require_once __DIR__ . '/seams/class-cli-progress-bar.php';
require_once __DIR__ . '/seams/class-wp-cli.php';
require_once __DIR__ . '/seams/wp-cli-utils.php';

/**
 * The command is called as WP-CLI calls it, with the names and flags of the command line, and
 * the tests read what it reports and what it changes. WP-CLI itself is a double (seams): what
 * the real one does with the synopsis and the keyboard stays with the browser tests of the command.
 *
 * @covers \EasyQ\CLI\Command
 */
final class CLI_Command_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		WP_CLI::reset();
		CLI_Progress_Bar::reset();
	}

	/**
	 * Runs the command and returns the status it ends with: null when it runs to its end.
	 *
	 * @param string[]                   $args       Tools, with hyphens.
	 * @param array<string, bool|string> $assoc_args Flags.
	 * @return int|null
	 */
	private function recalc( array $args, array $assoc_args = array() ): ?int {
		try {
			( new Command() )->recalc( $args, $assoc_args );
		} catch ( EasyQ_Test_CLI_Exit $end ) {
			return $end->getCode();
		}

		return null;
	}

	/**
	 * Writes values of a post past the services.
	 *
	 * @param int                  $id     Post ID.
	 * @param array<string, mixed> $values Columns and values.
	 */
	private function corrupt( int $id, array $values ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'posts' ), $values, array( 'id' => $id ) );
		Services::posts()->forget( $id );
	}

	/**
	 * Creates a hidden question without answers.
	 *
	 * @return int Post ID.
	 */
	private function hidden_question(): int {
		$question = $this->ask( $this->user() );
		Services::post_service()->set_question_status( Actor::system(), $question, Post::STATUS_HIDDEN );

		return $question->id;
	}

	/**
	 * Tells whether a post is in the table.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	private function exists( int $id ): bool {
		global $wpdb;

		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', Schema::table( 'posts' ), $id ) );
	}

	public function test_the_command_registers_itself_under_its_name(): void {
		Command::register();

		$this->assertSame( array( 'easyq' => Command::class ), WP_CLI::$commands );
	}

	public function test_a_call_without_a_tool_and_one_with_tools_and_all_end_with_an_error(): void {
		$question = $this->ask( $this->user() );
		$this->corrupt( $question->id, array( 'answer_count' => 5 ) );

		// Each error says what is wrong, in the words of WP-CLI's commands (F-455).
		$calls = array(
			array( array(), array(), 'Please specify one or more tools, or use --all.' ),
			array( array( 'recount-posts' ), array( 'all' => true ), 'Tool names and --all cannot be used together.' ),
		);
		foreach ( $calls as [ $args, $flags, $error ] ) {
			WP_CLI::reset();
			$this->assertSame( 1, $this->recalc( $args, $flags ) );
			$this->assertSame( array( array( 'error', $error ) ), WP_CLI::$lines );
			$this->assertSame( 5, $this->post( $question->id )->answer_count, 'No tool has run.' );
			$this->assertFalse( get_option( Tools::RUN_OPTION ) );
		}
	}

	public function test_the_named_tools_run_in_the_order_of_the_tools_screen_and_say_so(): void {
		global $wpdb;
		$author   = $this->user();
		$question = $this->ask( $author );
		$this->answer( $this->user(), $question );
		$this->corrupt( $question->id, array( 'answer_count' => 5 ) );
		$wpdb->update( Schema::table( 'userpoints' ), array( 'points' => 999 ), array( 'user_id' => $author->user_id ) );
		Services::reset();
		$posts = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'posts' ) ) );

		// The names come with hyphens and in another order than the tools screen has them.
		$this->assertNull( $this->recalc( array( 'recalc-points', 'recount-posts' ) ) );

		$this->assertSame(
			array(
				array( 'log', 'Recount posts: done.' ),
				array( 'log', 'Recalculate points: done.' ),
				array( 'success', 'Ran 2 tools.' ),
			),
			WP_CLI::$lines
		);
		$this->assertSame( 1, $this->post( $question->id )->answer_count );
		Services::reset();
		$this->assertSame( 120, Services::points()->get( (int) $author->user_id ) );
		$this->assertFalse( get_option( Tools::RUN_OPTION ), 'The run has given its lock back.' );

		// One bar for each step with items, named after the tool and the step, moved by the items and ended once.
		$this->assertSame(
			array(
				'Recount posts, step 1 of 3',
				'Recount posts, step 2 of 3',
				'Recalculate points, step 1 of 2',
			),
			array_map( static fn ( CLI_Progress_Bar $bar ): string => $bar->message, CLI_Progress_Bar::$bars )
		);
		$this->assertSame( $posts, CLI_Progress_Bar::$bars[0]->total );
		$this->assertSame( 1, CLI_Progress_Bar::$bars[1]->total, 'The second step counts the questions.' );
		$this->assertSame( 2, CLI_Progress_Bar::$bars[2]->total, 'The two authors.' );
		foreach ( CLI_Progress_Bar::$bars as $bar ) {
			$this->assertSame( $bar->total, array_sum( $bar->ticks ), $bar->message );
			$this->assertSame( 1, $bar->finished, $bar->message );
		}
		$this->assertGreaterThanOrEqual( 5, CLI_Progress_Bar::$cache_clears, 'The cache of the process is emptied after every batch.' );

		// One tool is one tool.
		WP_CLI::reset();
		$this->assertNull( $this->recalc( array( 'recalc-categories' ) ) );
		$this->assertSame( array( 'Ran 1 tool.' ), WP_CLI::lines_of( 'success' ) );
		$this->assertSame( array( 'Recalculate categories: done.' ), WP_CLI::lines_of( 'log' ) );
	}

	public function test_a_step_of_several_batches_goes_on_where_the_batch_before_ended(): void {
		$asker = $this->user();
		for ( $i = 1; $i <= 25; $i++ ) {
			$this->ask( $asker, "Question number $i of the long run", "Text of question $i." );
		}
		$fresh  = static fn (): array => array_map( static fn ( $item ): int => $item->question_id, Services::updates()->items( (int) $asker->user_id ) );
		$this->answer( $this->user(), $this->ask( $asker, 'The question with an answer', 'Text.' ) );
		$before = $fresh();
		$this->assertNotSame( array(), $before );
		Services::updates()->truncate();
		$this->assertSame( array(), $fresh() );

		$this->assertNull( $this->recalc( array( 'refill-events' ) ) );

		$this->assertSame( array( array( 'log', 'Refill events: done.' ), array( 'success', 'Ran 1 tool.' ) ), WP_CLI::$lines );
		$this->assertSame( $before, $fresh(), 'Every batch has refilled its questions.' );
		$this->assertFalse( get_option( Tools::RUN_OPTION ) );

		// The step takes 20 questions with each batch: the bar shows what each batch did, never the sum twice.
		$this->assertCount( 1, CLI_Progress_Bar::$bars );
		$bar = CLI_Progress_Bar::$bars[0];
		$this->assertSame( 'Refill events, step 1 of 1', $bar->message );
		$this->assertSame( 26, $bar->total );
		$this->assertSame( array( 20, 6, 0 ), $bar->ticks );
		$this->assertSame( 1, $bar->finished );
		$this->assertSame( 3, CLI_Progress_Bar::$cache_clears, 'Three batches: the tool empties no stream first (F-454).' );
	}

	public function test_all_runs_every_tool_but_the_one_that_deletes(): void {
		$hidden = $this->hidden_question();

		$this->assertNull( $this->recalc( array(), array( 'all' => true ) ) );

		$this->assertSame(
			array(
				'Recount posts: done.',
				'Rebuild the search index: done.',
				'Recalculate points: done.',
				'Recalculate categories: done.',
				'Refill events: done.',
			),
			WP_CLI::lines_of( 'log' )
		);
		$this->assertSame( array( 'Ran 5 tools.' ), WP_CLI::lines_of( 'success' ) );
		$this->assertSame( array(), WP_CLI::lines_of( 'confirm' ) );
		$this->assertTrue( $this->exists( $hidden ) );
	}

	public function test_deleting_hidden_posts_asks_first_unless_told_not_to(): void {
		$question = 'Delete all hidden questions, answers and comments without answers or comments of their own? This cannot be undone.';
		$first    = $this->hidden_question();

		// Any answer but y ends the command, as the real one ends the process without an error.
		$this->assertSame( 0, $this->recalc( array( 'delete-hidden' ) ) );
		$this->assertSame( array( array( 'confirm', $question ) ), WP_CLI::$lines );
		$this->assertTrue( $this->exists( $first ) );

		WP_CLI::reset();
		WP_CLI::$answer = 'y';
		$this->assertNull( $this->recalc( array( 'delete-hidden' ) ) );
		$this->assertSame(
			array(
				array( 'confirm', $question ),
				array( 'log', 'Delete hidden posts: done.' ),
				array( 'success', 'Ran 1 tool.' ),
			),
			WP_CLI::$lines
		);
		$this->assertFalse( $this->exists( $first ) );

		// With the flag nobody is asked.
		$second = $this->hidden_question();
		$kept   = $this->ask( $this->user() );
		$this->answer( $this->user(), $kept );
		Services::post_service()->set_question_status( Actor::system(), $this->post( $kept->id ), Post::STATUS_HIDDEN );
		$shown = $this->ask( $this->user() );
		WP_CLI::reset();
		CLI_Progress_Bar::reset();
		$this->assertNull( $this->recalc( array( 'delete-hidden' ), array( 'yes' => true ) ) );
		$this->assertSame( array(), WP_CLI::lines_of( 'confirm' ) );
		$this->assertSame( array( 'Ran 1 tool.' ), WP_CLI::lines_of( 'success' ) );
		$this->assertFalse( $this->exists( $second ) );
		$this->assertTrue( $this->exists( $kept->id ), 'A hidden question with an answer stays.' );
		$this->assertTrue( $this->exists( $shown->id ) );

		// The deleted question has left the count of its step: the bar shows the one that is left and is never moved back.
		$this->assertSame( array( 'Delete hidden posts, step 3 of 3' ), array_map( static fn ( CLI_Progress_Bar $bar ): string => $bar->message, CLI_Progress_Bar::$bars ) );
		$this->assertSame( 1, CLI_Progress_Bar::$bars[0]->total );
		$this->assertSame( array( 1, 0 ), CLI_Progress_Bar::$bars[0]->ticks );
		$this->assertSame( 1, CLI_Progress_Bar::$bars[0]->finished );
	}

	public function test_a_run_that_meets_another_ends_with_the_reason(): void {
		$question = $this->ask( $this->user() );
		$this->corrupt( $question->id, array( 'answer_count' => 5 ) );
		$other = 'other|' . time();
		update_option( Tools::RUN_OPTION, $other, false );

		$this->assertSame( 1, $this->recalc( array( 'recount-posts', 'reindex' ) ) );

		$this->assertSame( array( array( 'error', 'The tools are running already, from another screen or the command line. Please wait until they are done.' ) ), WP_CLI::$lines );
		$this->assertSame( 5, $this->post( $question->id )->answer_count );
		wp_cache_delete( Tools::RUN_OPTION, 'options' );
		$this->assertSame( $other, get_option( Tools::RUN_OPTION ), 'The lock of the other run stays.' );
		$this->assertSame( array(), CLI_Progress_Bar::$bars );
	}
}
