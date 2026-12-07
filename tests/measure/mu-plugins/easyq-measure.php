<?php
/**
 * Probe of the measurement: what a request cost the database.
 *
 * Mapped as a must-use plugin into the instance of the measurement only (`tests/measure/wp-env.json`). A request
 * that names itself in the header `X-EasyQ-Measure` leaves one line of JSON in `wp-content/easyq-measure.jsonl`:
 * the number of queries, the rows the storage engine read for them (the `Handler_read_*` counters of the
 * session, which is the connection of this request alone), the time, and the three slowest statements. It reads
 * and writes nothing else, and it grants nothing: the measurement signs in like a browser.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Measure;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the line of the request.
 */
function record(): void {
	global $wpdb;

	$name = isset( $_SERVER['HTTP_X_EASYQ_MEASURE'] ) && is_string( $_SERVER['HTTP_X_EASYQ_MEASURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_EASYQ_MEASURE'] ) ) : '';
	if ( '' === $name ) {
		return;
	}

	$queries = $wpdb->num_queries;
	$slowest = is_array( $wpdb->queries ) ? $wpdb->queries : array();
	usort( $slowest, static fn ( array $a, array $b ): int => $b[1] <=> $a[1] );

	$read = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The counters of this connection.
	foreach ( (array) $wpdb->get_results( "SHOW SESSION STATUS LIKE 'Handler_read%'", ARRAY_N ) as $row ) {
		$read[ strtolower( substr( (string) $row[0], 13 ) ) ] = (int) $row[1];
	}

	$line = array(
		'name'    => $name,
		'status'  => http_response_code(),
		'queries' => $queries,
		'rows'    => array_sum( $read ),
		'scanned' => ( $read['rnd_next'] ?? 0 ),
		'read'    => $read,
		'seconds' => round( timer_float(), 3 ),
		'slowest' => array_map(
			static fn ( array $query ): array => array( round( 1000 * $query[1], 1 ), substr( (string) preg_replace( '/\s+/', ' ', $query[0] ), 0, 400 ) ),
			array_slice( $slowest, 0, 3 )
		),
	);

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- One appended line; the instance exists for the measurement.
	file_put_contents( WP_CONTENT_DIR . '/easyq-measure.jsonl', wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );
}
add_action( 'shutdown', __NAMESPACE__ . '\record', PHP_INT_MAX );
