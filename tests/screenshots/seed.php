<?php
/**
 * Fills the test site with the Q&A content of the screenshots of the plugin directory.
 *
 * Run by `tests/screenshots/screenshots.spec.js` through `wp eval-file`. It empties the
 * content tables of easyQ and writes the same questions, answers, votes and users every
 * time, with the same dates, so that the pages look alike on every run. With the
 * arguments `reset <show_avatars>` it empties the tables again and restores the setting,
 * so that the end-to-end tests find the test site as before.
 *
 * @package easyQ
 */

use EasyQ\Actor;
use EasyQ\Database\Schema;
use EasyQ\Services;
use EasyQ\Settings\Options;

defined( 'ABSPATH' ) || exit;

global $wpdb;

foreach ( array( 'posts', 'categories', 'words', 'titlewords', 'contentwords', 'tagwords', 'posttags', 'uservotes', 'userpoints', 'userfavorites', 'usernotices', 'userevents', 'sharedevents', 'messages', 'userlimits', 'iplimits', 'cookies', 'postmeta', 'categorymeta', 'tagmeta' ) as $easyq_table ) {
	$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Schema::table( $easyq_table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A test site is reset.
}
wp_cache_flush();

if ( 'reset' === ( $args[0] ?? '' ) ) {
	update_option( 'show_avatars', (string) ( $args[1] ?? '1' ) );
	return;
}
$easyq_show_avatars = (string) get_option( 'show_avatars' );

// No Gravatar requests from the screenshots (privacy by design), no limits in the way.
update_option( 'show_avatars', '0' );
Options::update( 'general', array( 'tags_or_categories' => 'tc' ) );
Options::update( 'posting', array( 'block_bad_words' => '' ) );

$easyq_people = array();
foreach ( array(
	'maya'  => array( 'Maya Chen', 'Theme developer who likes clean templates.' ),
	'jonas' => array( 'Jonas Weber', 'Runs a few community sites on WordPress.' ),
	'priya' => array( 'Priya Nair', 'Writes about accessibility and the block editor.' ),
	'tom'   => array( 'Tom Fischer', 'Learns WordPress one question at a time.' ),
) as $easyq_login => $easyq_person ) {
	$easyq_user = get_user_by( 'login', 'shot-' . $easyq_login );
	$easyq_id   = $easyq_user ? $easyq_user->ID : wp_insert_user(
		array(
			'user_login' => 'shot-' . $easyq_login,
			'user_pass'  => wp_generate_password(),
			'user_email' => 'shot-' . $easyq_login . '@example.org',
			'role'       => 'author',
		)
	);
	wp_update_user(
		array(
			'ID'           => $easyq_id,
			'display_name' => $easyq_person[0],
			'nickname'     => $easyq_person[0],
			'description'  => $easyq_person[1],
		)
	);
	$easyq_people[ $easyq_login ] = new Actor( (int) $easyq_id, null, '192.0.2.10' );
}

$easyq_categories = array();
foreach ( array( 'Block themes', 'Plugins', 'Hosting' ) as $easyq_title ) {
	$easyq_categories[ $easyq_title ] = Services::categories()->create( null, $easyq_title );
}

$easyq_posts = Services::post_service();
$easyq_ago   = array();

/**
 * Asks a question and remembers how many minutes ago it was asked.
 */
$easyq_ask = static function ( string $who, string $title, string $content, array $tags, string $category, int $minutes ) use ( $easyq_people, $easyq_categories, $easyq_posts, &$easyq_ago ) {
	$id               = $easyq_posts->create_question( $easyq_people[ $who ], $title, $content, '', $tags, $easyq_categories[ $category ] );
	$easyq_ago[ $id ] = $minutes;

	return Services::posts()->find( $id );
};

/**
 * Answers a question and remembers how many minutes ago it was answered.
 */
$easyq_answer = static function ( string $who, $question, string $content, int $minutes ) use ( $easyq_people, $easyq_posts, &$easyq_ago ) {
	$id               = $easyq_posts->create_answer( $easyq_people[ $who ], $question, $content, '' );
	$easyq_ago[ $id ] = $minutes;

	return Services::posts()->find( $id );
};

$easyq_main = $easyq_ask( 'tom', 'How do I change the width of the content in a block theme?', "My posts look very narrow in Twenty Twenty-Five. I would like the text a little wider on large screens, but only for posts, not for pages.\n\nWhere do I set this without writing CSS?", array( 'theme-json', 'layout' ), 'Block themes', 190 );
$easyq_best = $easyq_answer( 'maya', $easyq_main, "Open Appearance → Editor → Styles → Layout and raise the content width. That changes it everywhere.\n\nFor posts only, edit the Single Posts template and set a wider content width on the Post Content block in its Layout settings.", 150 );
$easyq_more = $easyq_answer( 'priya', $easyq_main, 'Keep the line length in mind: about 70 characters per line stay easy to read, so do not make it too wide.', 120 );
$easyq_posts->create_comment( $easyq_people['tom'], $easyq_main, $easyq_best, 'The template setting was exactly what I needed, thanks!' );
$easyq_posts->select_answer( $easyq_people['tom'], $easyq_main, $easyq_best->id );

$easyq_others = array(
	$easyq_ask( 'jonas', 'Which caching plugin works with a members area?', 'Logged-in members should never see cached pages of other members. What do you use?', array( 'caching', 'performance' ), 'Plugins', 360 ),
	$easyq_ask( 'priya', 'How can I check the color contrast of my theme?', 'Is there a way to check all text and background colors of a theme at once?', array( 'accessibility', 'theme-json' ), 'Block themes', 720 ),
	$easyq_ask( 'maya', 'Do I need a staging site for small updates?', 'For a small site with a handful of plugins, is a staging copy worth the effort?', array( 'staging', 'updates' ), 'Hosting', 1500 ),
	$easyq_ask( 'tom', 'Can I add a contact form without a plugin?', 'I only need name, email and message. Is there a block for that in core?', array( 'forms' ), 'Plugins', 2900 ),
	$easyq_ask( 'jonas', 'What PHP version should my host run?', 'My host offers PHP 8.2 to 8.5. Which one should I pick for WordPress 7.1?', array( 'php', 'hosting' ), 'Hosting', 4400 ),
);
$easyq_answer( 'maya', $easyq_others[0], 'Any cache that skips logged-in users is fine; most do this by default.', 300 );
$easyq_answer( 'tom', $easyq_others[2], 'Most sites stay with the latest PHP version their plugins support; 8.4 is a safe choice today.', 1400 );
$easyq_answer( 'priya', $easyq_others[4], 'Take the newest version your plugins support. WordPress itself runs on all of them.', 4300 );

foreach ( array( 'maya', 'jonas', 'priya' ) as $easyq_who ) {
	Services::votes()->vote( $easyq_people[ $easyq_who ], $easyq_main, 1 );
}
foreach ( array( 'jonas', 'priya', 'tom' ) as $easyq_who ) {
	Services::votes()->vote( $easyq_people[ $easyq_who ], $easyq_best, 1 );
}
Services::votes()->vote( $easyq_people['jonas'], $easyq_more, 1 );
Services::votes()->vote( $easyq_people['maya'], $easyq_others[1], 1 );
Services::votes()->vote( $easyq_people['tom'], $easyq_others[1], 1 );

// Fixed dates long ago: lists and screens show the same dates on every run.
foreach ( $easyq_ago as $easyq_id => $easyq_minutes ) {
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created = %s - INTERVAL %d MINUTE, updated = NULL WHERE id = %d OR parent_id = %d AND type = %s', Schema::table( 'posts' ), '2026-06-15 14:00:00', $easyq_minutes, $easyq_id, $easyq_id, 'C' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A test site is set up.
}
wp_cache_flush();

echo wp_json_encode(
	array(
		'question'     => $easyq_main->id,
		'show_avatars' => $easyq_show_avatars,
		'user'         => get_user_by( 'login', 'shot-tom' )->user_nicename,
	)
);
