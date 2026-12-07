<?php
/**
 * Tests that the count of unselected questions reads the questions only (F-371).
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Database\Installer;
use EasyQ\Database\Schema;
use EasyQ\Stats\Counts;

/**
 * Answers and comments carry `selected_child_id` NULL as well, so an index led by that column
 * narrows the count of unselected questions to nothing: on a site with 200,000 questions it
 * read all 1.2 million posts. The index `type_selected_child_id` leads with the type.
 *
 * @covers \EasyQ\Database\Schema
 * @covers \EasyQ\Database\Installer
 * @covers \EasyQ\Stats\Counts
 */
final class Unselected_Count_Test extends Test_Case {

	/**
	 * Name of the index the count and the list of unselected questions read.
	 */
	private const KEY = 'type_selected_child_id';

	public function test_the_count_of_unselected_questions_reads_the_questions_only(): void {
		global $wpdb;
		$posts = Schema::table( 'posts' );
		$now   = current_time( 'mysql', true );
		for ( $i = 0; $i < 4; $i++ ) {
			$wpdb->insert(
				$posts,
				array(
					'type'    => 'Q',
					'created' => $now,
				)
			);
		}
		for ( $i = 0; $i < 60; $i++ ) {
			$wpdb->insert(
				$posts,
				array(
					'type'    => 0 === $i % 2 ? 'A' : 'C',
					'created' => $now,
				)
			);
		}
		$query = $this->count_query();

		$explain = $wpdb->get_row( 'EXPLAIN ' . $query, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement the plugin prepared and sent.
		$this->assertIsArray( $explain );
		$this->assertSame( self::KEY, $explain['key'], 'The count reads the index led by the type.' );

		// What reading the counters costs by itself, so that only the count is left.
		$before   = $this->rows_read();
		$overhead = $this->rows_read() - $before;
		Counts::invalidate( Counts::UNSELECTED );
		$before = $this->rows_read();
		$count  = Counts::get( Counts::UNSELECTED );
		$read   = $this->rows_read() - $before - $overhead;

		$this->assertSame( 4 + $this->unselected_before(), $count );
		$this->assertLessThan( 30, $read, "The count read $read rows for a few questions among 60 answers and comments." );
	}

	public function test_the_list_of_unselected_questions_can_read_the_same_index(): void {
		global $wpdb;
		$columns = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', Schema::table( 'posts' ) ), ARRAY_A ) as $row ) {
			if ( self::KEY === $row['Key_name'] ) {
				$columns[ (int) $row['Seq_in_index'] ] = $row['Column_name'];
			}
		}
		ksort( $columns );

		// type = 'Q' AND selected_child_id IS NULL AND closed_by_id IS NULL ORDER BY created DESC:
		// three equalities, then the order. With `closed_by_id` in it the count reads no row of
		// the table: without it the optimizer read every post rather than look each one up.
		$this->assertSame(
			array(
				1 => 'type',
				2 => 'selected_child_id',
				3 => 'closed_by_id',
				4 => 'created',
			),
			$columns
		);
	}

	public function test_an_upgrade_from_the_schema_of_1_0_0_adds_the_index(): void {
		global $wpdb;
		$this->assertGreaterThanOrEqual( 4, Installer::DB_VERSION, 'The index came with version 4 of the schema.' );

		// The table of 1.0.0, as a temporary table: the posts without the new index.
		$prefix = 'easyq_old_';
		$table  = Schema::definitions( $prefix, $wpdb->get_charset_collate() )[ $prefix . 'easyq_posts' ];
		$old    = preg_replace( '/^KEY ' . self::KEY . ' \([^)]*\),\n/m', '', $table );
		$this->assertIsString( $old );
		$this->assertNotSame( $table, $old );
		$wpdb->query( str_replace( 'CREATE TABLE', 'CREATE TEMPORARY TABLE', $old ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A definition of the plugin.

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$changes = dbDelta( $table );
		$names   = array_column( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $prefix . 'easyq_posts' ), ARRAY_A ), 'Key_name' );
		$wpdb->query( $wpdb->prepare( 'DROP TEMPORARY TABLE %i', $prefix . 'easyq_posts' ) );

		$this->assertContains( self::KEY, $names, implode( "\n", $changes ) );
		$this->assertCount( 1, $changes, 'The upgrade adds the index and changes nothing else.' );
	}

	/**
	 * The statement the count sends, read from the filter `query`.
	 *
	 * @return string The SQL.
	 */
	private function count_query(): string {
		$seen   = '';
		$listen = static function ( $query ) use ( &$seen ) {
			if ( is_string( $query ) && str_contains( $query, 'selected_child_id IS NULL' ) && str_starts_with( $query, 'SELECT COUNT(*)' ) ) {
				$seen = $query;
			}
			return $query;
		};
		add_filter( 'query', $listen );
		Counts::invalidate( Counts::UNSELECTED );
		Counts::get( Counts::UNSELECTED );
		remove_filter( 'query', $listen );
		$this->assertNotSame( '', $seen, 'The count of unselected questions sent no query.' );

		return $seen;
	}

	/**
	 * Unselected questions the site had before the test inserted its posts.
	 *
	 * @return int Number of questions.
	 */
	private function unselected_before(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'Q' AND selected_child_id IS NULL AND closed_by_id IS NULL", Schema::table( 'posts' ) ) ) - 4;
	}

	/**
	 * Rows the storage engine read for the connection so far.
	 *
	 * @return int Sum of the counters `Handler_read_*`.
	 */
	private function rows_read(): int {
		global $wpdb;
		$sum = 0;
		foreach ( (array) $wpdb->get_results( "SHOW SESSION STATUS LIKE 'Handler_read%'", ARRAY_A ) as $row ) {
			$sum += (int) $row['Value'];
		}
		return $sum;
	}
}
