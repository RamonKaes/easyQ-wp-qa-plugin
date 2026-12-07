<?php
/**
 * Tests for the object cache groups that go with the tables.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use EasyQ\Database\Schema;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/seams/object-cache.php';

/**
 * The cache is a double (seams): the test says whether it can empty one group, as the caches
 * of drop-ins differ, and reads what the schema asked it to empty.
 *
 * @covers \EasyQ\Database\Schema
 */
final class Schema_Cache_Test extends TestCase {

	protected function setUp(): void {
		$GLOBALS['easyq_test_cache_features'] = array();
		$GLOBALS['easyq_test_cache_flushes']  = array();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['easyq_test_cache_features'], $GLOBALS['easyq_test_cache_flushes'] );
	}

	public function test_a_cache_that_empties_groups_loses_the_groups_of_the_tables_only(): void {
		$GLOBALS['easyq_test_cache_features'] = array( 'flush_group' );

		Schema::flush_caches();

		$groups = Schema::cache_groups();
		$this->assertGreaterThanOrEqual( 5, count( $groups ) );
		$this->assertSame( $groups, $GLOBALS['easyq_test_cache_flushes'] );
		$this->assertNotContains( '*', $GLOBALS['easyq_test_cache_flushes'] );
	}

	public function test_a_cache_that_cannot_empty_a_group_is_emptied_whole_and_once(): void {
		// Another feature of the cache does not count for this one.
		$GLOBALS['easyq_test_cache_features'] = array( 'flush_runtime' );

		Schema::flush_caches();

		$this->assertSame( array( '*' ), $GLOBALS['easyq_test_cache_flushes'] );
	}
}
