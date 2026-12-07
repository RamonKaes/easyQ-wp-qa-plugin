<?php
/**
 * Lets a test take away a function of the admin area that an earlier test has loaded.
 *
 * The files of wp-admin cannot be unloaded, and the tests share one process: outside the admin
 * area a function such as the one that adds a settings error is not there, in the tests it
 * is as soon as any test before has loaded its file. Loaded by Guarded_Calls_Test before any
 * test runs, so the unqualified call in EasyQ\Mail resolves to this function.
 *
 * @package easyQ
 */

namespace EasyQ\Mail;

/**
 * Answers as PHP does, but for the functions a test names as missing.
 *
 * @param string $name Function name.
 * @return bool
 */
function function_exists( string $name ): bool {
	$missing = $GLOBALS['easyq_test_missing_functions'] ?? array();

	return ! ( is_array( $missing ) && in_array( $name, $missing, true ) ) && \function_exists( $name );
}
