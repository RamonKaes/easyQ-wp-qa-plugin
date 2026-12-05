<?php
/**
 * Writes `q2a-options.php`, the snapshot of the options of Question2Answer 1.8.8 that
 * `Q2A_Guide_Test` checks the guide "Coming from Question2Answer" against.
 *
 * The sources of Question2Answer are not part of this repository, so the test reads this
 * snapshot instead of them. To renew it, run from the plugin folder:
 *
 *     php tests/fixtures/extract-q2a-options.php ../../../question2answer-1.8.8 > tests/fixtures/q2a-options.php
 *     vendor/bin/phpcbf tests/fixtures/q2a-options.php
 *
 * It reads, without running any code of Question2Answer:
 * - `qa-include/pages/admin/admin-default.php`: the options each settings page shows
 *   (the string literals of a `case` of the page switch that `qa-lang-options.php` names,
 *   without those read through `qa_opt()` or `qa_get_options()`); the permissions page
 *   lists `qa_get_permit_options()` of `qa-include/app/options.php`, each with its
 *   `_points` option but `permit_view_q_page`, which has `allow_view_q_bots`;
 * - `qa-include/db/points.php`: `qa_db_points_option_names()`, the page `points`;
 * - `qa-include/pages/admin/admin-categories.php` and `admin-usertitles.php`: the options
 *   they save with `qa_set_option()`;
 * - `qa-include/app/options.php`: every option `qa_default_option()` knows, with the page
 *   `''` where no admin page shows it.
 *
 * Labels are those of the admin of Question2Answer, from `qa-lang-options.php` and, for
 * permissions, `qa-lang-profile.php`, without the trailing colon.
 *
 * @package easyQ
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DevelopmentFunctions -- A command-line script outside WordPress that writes PHP.

if ( 'cli' !== PHP_SAPI || ! isset( $argv[1] ) ) {
	exit( 1 );
}

$q2a     = rtrim( $argv[1], '/' ) . '/qa-include/';
$labels  = require $q2a . 'lang/qa-lang-options.php';
$profile = require $q2a . 'lang/qa-lang-profile.php';

/**
 * Returns the label of an option as the admin of Question2Answer shows it.
 *
 * @param string $key Option name.
 * @return string
 */
$label = static function ( string $key ) use ( $labels, $profile ): string {
	if ( str_ends_with( $key, '_points' ) && isset( $profile[ substr( $key, 0, -7 ) ] ) ) {
		return $profile[ substr( $key, 0, -7 ) ] . ' – points';
	}
	if ( 'permit_retag_cat_points' === $key ) {
		return $profile['permit_recat'] . ' / ' . $profile['permit_retag'] . ' – points';
	}
	if ( 'points_to_titles' === $key ) {
		return 'User titles';
	}
	if ( 'permit_retag_cat' === $key ) {
		return $profile['permit_recat'] . ' / ' . $profile['permit_retag'];
	}
	$text = $profile[ $key ] ?? $labels[ $key ] ?? '';
	return trim( rtrim( str_replace( array( '^1', '^2' ), '', $text ), ': ' ) );
};

$options = array();
$texts   = array();
$add     = static function ( string $key, string $q2a_page ) use ( &$options ): void {
	if ( ! isset( $options[ $key ] ) || '' === $options[ $key ] ) {
		$options[ $key ] = $q2a_page;
	}
};

// Settings pages.
$source = file_get_contents( $q2a . 'pages/admin/admin-default.php' );
$source = substr( $source, strpos( $source, 'switch ($adminsection)' ) );
$source = substr( $source, 0, strpos( $source, "\tdefault:" ) );
$source = preg_replace( '/qa_opt\(\'[a-z_]+\'\)|qa_get_options\(array\([^)]*\)\)/', '', $source );
foreach ( preg_split( '/\n\tcase \'/', $source ) as $index => $block ) {
	if ( 0 === $index ) {
		continue;
	}
	$q2a_page = strtok( $block, "'" );
	if ( 'permissions' === $q2a_page ) {
		$functions = file_get_contents( $q2a . 'app/options.php' );
		preg_match( '/function qa_get_permit_options\(\).*?\n}/s', $functions, $match );
		preg_match_all( '/\'(permit_[a-z_]+)\'/', preg_replace( '/qa_opt\(\'[a-z_]+\'\)/', '', $match[0] ), $permits );
		foreach ( $permits[1] as $permit ) {
			$add( $permit, $q2a_page );
			$add( 'permit_view_q_page' === $permit ? 'allow_view_q_bots' : $permit . '_points', $q2a_page );
		}
		continue;
	}
	preg_match_all( '/(?:\$showoptions\s*=\s*array\(|array_push\(\$showoptions,)(.*?)\);|\$showoptions\[\]\s*=\s*(\'[a-z_]+\')/s', $block, $statements, PREG_SET_ORDER );
	$previous = '';
	foreach ( $statements as $statement ) {
		preg_match_all( '/\'([a-z_]*)\'/', $statement[1] . ( $statement[2] ?? '' ), $literals );
		foreach ( $literals[1] as $literal ) {
			if ( '' === $literal ) {
				continue;
			}
			$add( $literal, $q2a_page );
			// A text field under its checkbox has no label of its own.
			if ( '' === $label( $literal ) ) {
				$texts[ $literal ] = $previous;
			}
			$previous = $literal;
		}
	}
}

// Points.
preg_match( '/function qa_db_points_option_names\(\).*?\n}/s', file_get_contents( $q2a . 'db/points.php' ), $match );
preg_match_all( '/\'([a-z_]+)\'/', $match[0], $literals );
foreach ( $literals[1] as $literal ) {
	$add( $literal, 'points' );
}

// Categories and user titles.
foreach ( array(
	'categories' => 'admin-categories.php',
	'usertitles' => 'admin-usertitles.php',
) as $q2a_page => $file ) {
	preg_match_all( '/qa_set_option\(\'([a-z_]+)\'/', file_get_contents( $q2a . 'pages/admin/' . $file ), $literals );
	foreach ( $literals[1] as $literal ) {
		$add( $literal, $q2a_page );
	}
}

// Every option with a default, also those no admin page shows.
preg_match( '/function qa_default_option\(.*?\n}/s', file_get_contents( $q2a . 'app/options.php' ), $match );
preg_match_all( '/^\t\t\'([a-z_]+)\' =>|case \'([a-z_]+)\':/m', $match[0], $literals );
foreach ( array_filter( array_merge( $literals[1], $literals[2] ) ) as $literal ) {
	$add( $literal, '' );
}



echo "<?php\n/**\n * Options of Question2Answer 1.8.8: name => [ admin page, label ]. Written by\n * `extract-q2a-options.php` in this folder, which says how; do not edit by hand.\n *\n * @package easyQ\n */\n\nreturn array(\n";
foreach ( $options as $key => $q2a_page ) {
	printf( "\t%s => array( %s, %s ),\n", var_export( $key, true ), var_export( $q2a_page, true ), var_export( '' === $q2a_page ? '' : ( isset( $texts[ $key ] ) ? $label( $texts[ $key ] ) . ' (text box)' : $label( $key ) ), true ) );
}
echo ");\n";
