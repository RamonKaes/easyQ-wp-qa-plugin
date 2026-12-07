<?php
/**
 * Stands in for the object cache of WordPress, which unit tests do not load.
 *
 * Loaded by Schema_Cache_Test, so the unqualified calls in EasyQ\Database resolve to these
 * functions. The test says what the cache can do and reads what it was asked to empty.
 *
 * @package easyQ
 */

namespace EasyQ\Database;

/**
 * Tells whether the cache of the test has a feature.
 *
 * @param string $feature Feature.
 * @return bool
 */
function wp_cache_supports( string $feature ): bool {
	return in_array( $feature, $GLOBALS['easyq_test_cache_features'] ?? array(), true );
}

/**
 * Records that the whole cache was emptied.
 *
 * @return bool
 */
function wp_cache_flush(): bool {
	$GLOBALS['easyq_test_cache_flushes'][] = '*'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The record of the test.

	return true;
}

/**
 * Records that a group was emptied.
 *
 * @param string $group Group.
 * @return bool
 */
function wp_cache_flush_group( string $group ): bool {
	$GLOBALS['easyq_test_cache_flushes'][] = $group; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The record of the test.

	return true;
}
