<?php
/**
 * Helper of the abuse catalogue, run in the site with `wp eval-file tests/abuse/helper.php <command> [arguments]`.
 *
 * What the catalogue cannot do over HTTP: making its accounts, moving the stored times, running the daily
 * work, and reading the state it compares with the answers of the site. It changes the site it runs in and
 * belongs to the catalogue only; `setup.sh` runs it on a site made for the run.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Abuse;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * Returns the tables of easyQ with their columns of one kind.
 *
 * @param string $where Condition on `information_schema.COLUMNS`.
 * @return array<int, array{string, string}> Table and column.
 */
function columns( string $where ): array {
	global $wpdb;

	$found = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- A fixed condition of the catalogue.
	foreach ( (array) $wpdb->get_results( "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND $where" ) as $row ) {
		if ( str_starts_with( $row->t, $wpdb->prefix . 'easyq_' ) ) {
			$found[] = array( $row->t, $row->c );
		}
	}

	return $found;
}

/**
 * Runs a command of the catalogue.
 *
 * @param string[] $args Command and its arguments.
 */
function run( array $args ): void {
	$command = $args[0] ?? '';

	switch ( $command ) {
		// accounts PREFIX: an administrator, a moderator and twelve users, each with an application password.
		case 'accounts':
			$prefix = (string) ( $args[1] ?? 'abuse' );
			$roles  = array(
				'admin' => 'administrator',
				'mod'   => 'editor',
			);
			for ( $i = 1; $i <= 12; $i++ ) {
				$roles[ "u$i" ] = 'subscriber';
			}
			foreach ( $roles as $name => $role ) {
				$login = $prefix . $name;
				$id    = wp_insert_user(
					array(
						'user_login' => $login,
						'user_email' => "$login@example.org",
						'user_pass'  => wp_generate_password( 24 ),
						'role'       => $role,
					)
				);
				if ( is_wp_error( $id ) ) {
					\WP_CLI::error( $id->get_error_message() );
				}
				[ $password ] = \WP_Application_Passwords::create_new_application_password( $id, array( 'name' => 'abuse catalogue' ) );
				echo "$name $id $login $password\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Read by the shell.
			}
			break;

		// shift SECONDS: every stored time of easyQ that far back, as if that much time had passed.
		case 'shift':
			global $wpdb;
			$seconds = (int) ( $args[1] ?? 0 );
			$moved   = 0;
			foreach ( columns( "DATA_TYPE IN ('datetime', 'timestamp')" ) as [ $table, $column ] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom tables without a WordPress API.
				$moved += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i - INTERVAL %d SECOND WHERE %i IS NOT NULL', $table, $column, $column, $seconds, $column ) );
			}
			// The hour of the limits: `Limits::period()` counts hours since 1970.
			foreach ( columns( "COLUMN_NAME = 'period'" ) as [ $table, $column ] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom tables without a WordPress API.
				$moved += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i - %d', $table, $column, $column, intdiv( $seconds, HOUR_IN_SECONDS ) ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Every user at once.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET user_registered = user_registered - INTERVAL %d SECOND', $wpdb->users, $seconds ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Every transient at once.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = option_value - %d WHERE option_name LIKE %s', $wpdb->options, $seconds, $wpdb->esc_like( '_transient_timeout_' ) . '%' ) );
			wp_cache_flush();
			echo (int) $moved, "\n";
			break;

		// daily: the work WP-Cron does once a day for easyQ, and what is due of the rest.
		case 'daily':
			do_action( \EasyQ\Privacy\IP_Retention::CRON_HOOK ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The hook of the plugin.
			delete_expired_transients( true );
			echo "done\n";
			break;

		// sql QUERY: one value.
		case 'sql':
			global $wpdb;
			$query = str_replace( '{p}', $wpdb->prefix . 'easyq_', (string) ( $args[1] ?? '' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- A query of the catalogue, read only.
			$value = $wpdb->get_var( $query );
			echo null === $value ? 'NULL' : $value, "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Read by the shell.
			break;

		// set SECTION KEY VALUE: a setting of easyQ, as the settings screen saves it.
		case 'set':
			$name              = \EasyQ\Settings\Options::option_name( (string) $args[1] );
			$value             = (array) get_option( $name, array() );
			$json              = json_decode( (string) $args[3], true );
			$value[ $args[2] ] = null === $json ? (string) $args[3] : $json;
			update_option( $name, $value );
			\EasyQ\Services::reset();
			echo wp_json_encode( \EasyQ\Settings\Options::get( (string) $args[1], (string) $args[2] ) ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Read by the shell.
			break;

		// state: one value for everything the tools count again.
		case 'state':
			global $wpdb;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables without a WordPress API, read only.
			$points = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY user_id', $wpdb->prefix . 'easyq_userpoints' ), ARRAY_N );
			$posts  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, upvotes, downvotes, net_votes, flag_count, answer_count, selected_child_id, category_id FROM %i ORDER BY id', $wpdb->prefix . 'easyq_posts' ), ARRAY_N );
			// phpcs:enable
			if ( isset( $args[1] ) ) {
				// state FILE: every row, for the comparison of two states.
				foreach ( array_merge( $points, $posts ) as $row ) {
					echo implode( ' ', array_map( static fn ( mixed $value ): string => null === $value ? '-' : (string) $value, (array) $row ) ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Read by the shell.
				}
				break;
			}
			echo count( $points ), ' users ', count( $posts ), ' posts ', md5( (string) wp_json_encode( array( $points, $posts ) ) ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Read by the shell.
			break;

		// log: the number of lines of the debug log. log FROM: the errors of PHP and of the database after that line.
		case 'log':
			$file  = WP_CONTENT_DIR . '/debug.log';
			$lines = is_readable( $file ) ? (array) file( $file ) : array();
			if ( ! isset( $args[1] ) ) {
				echo count( $lines ), "\n";
				break;
			}
			$errors = preg_grep( '/PHP (Fatal error|Warning|Notice|Deprecated)|WordPress database error/', array_slice( $lines, (int) $args[1] ) );
			foreach ( (array) $errors as $line ) {
				fwrite( STDERR, substr( (string) $line, 0, 300 ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The log of the run.
			}
			echo count( (array) $errors ), "\n";
			break;

		// tables: the tables of easyQ with their time columns, for the log.
		case 'tables':
			echo count( array_unique( array_column( columns( '1 = 1' ), 0 ) ) ), ' tables, ', count( columns( "DATA_TYPE IN ('datetime', 'timestamp')" ) ), ' time columns, ', count( columns( "COLUMN_NAME = 'period'" ) ), " period columns\n";
			break;

		default:
			\WP_CLI::error( 'Unknown command.' );
	}
}

run( $args );
