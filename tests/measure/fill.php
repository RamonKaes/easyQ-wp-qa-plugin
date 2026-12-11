<?php
/**
 * Fills the site of the measurement with a large stock, run with `wp eval-file tests/measure/fill.php [QUESTIONS]`.
 *
 * A site that has run for years cannot be made through the plugin in the time of a measurement: 200,000
 * questions with their answers, comments, votes, tags and word index would take hours. So the rows are written
 * in bulk from the sequence tables of MariaDB, with every stored counter derived from the rows it counts, and
 * the plugin itself computes what it has a set-based routine for (category paths). The stock is skewed on
 * purpose: a few users, tags, words and questions carry far more than the rest, as on a real site, since the
 * heavy ones are where a missing index shows.
 *
 * It refuses a site that already has posts, and `measure.sh` runs it only in the instance made for it.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Measure;

use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Stats\Counts;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * Runs one statement of the fill and says what it wrote.
 *
 * @param string $label What the statement writes.
 * @param string $sql   Statement, `{p}` for the prefix of the easyQ tables and `{w}` for the one of WordPress.
 */
function write( string $label, string $sql ): void {
	global $wpdb;

	$start = microtime( true );
	$sql   = str_replace( array( '{p}', '{w}' ), array( $wpdb->prefix . 'easyq_', $wpdb->prefix ), $sql );
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Fixed statements of the fill, numbers only.
	$rows = $wpdb->query( $sql );
	if ( false === $rows ) {
		\WP_CLI::error( "$label: {$wpdb->last_error}" );
	}
	\WP_CLI::log( sprintf( '%-28s %9d rows %6.1f s', $label, (int) $rows, microtime( true ) - $start ) );
}

/**
 * Returns an expression that picks one of `$count` numbers from 0 for the row `s.seq`, low numbers far more often.
 *
 * @param int   $salt  Prime that sets this pick apart from the others of the row.
 * @param int   $count How many numbers there are.
 * @param float $power 1 picks evenly; the higher, the more the low numbers get.
 * @return string SQL expression.
 */
function pick( int $salt, int $count, float $power ): string {
	return "FLOOR(POW(((s.seq * $salt) MOD 1000003) / 1000003, $power) * $count)";
}

/**
 * Fills the site.
 *
 * @param int $q Number of questions; everything else follows from it.
 */
function fill( int $q ): void {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom tables without a WordPress API.
	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}easyq_posts" ) > 0 ) {
		\WP_CLI::error( 'This site already has posts. The fill runs in the instance of the measurement only.' );
	}

	$a     = 3 * $q;
	$c     = 2 * $q;
	$u     = max( 100, intdiv( $q, 10 ) );
	$v     = 5 * $q;
	$t     = max( 50, intdiv( $q, 100 ) );
	$w     = 5000;
	$first = 1 + (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->users}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The next free ID.
	$user  = static fn ( int $salt ): string => "$first + " . pick( $salt, $u, 3 );
	$ip    = "INET6_ATON(CONCAT('198.51.', s.seq MOD 250, '.', s.seq MOD 199))";

	write( 'now', 'SET @now = UTC_TIMESTAMP()' );

	// Users, as subscribers of the site.
	write( 'users', "INSERT INTO {w}users (ID, user_login, user_pass, user_nicename, user_email, user_registered, display_name) SELECT $first + s.seq - 1, CONCAT('member', s.seq), '', CONCAT('member', s.seq), CONCAT('member', s.seq, '@example.org'), @now - INTERVAL ($u - s.seq) HOUR, CONCAT('Member ', s.seq) FROM seq_1_to_$u AS s" );
	write( 'user roles', "INSERT INTO {w}usermeta (user_id, meta_key, meta_value) SELECT $first + s.seq - 1, '{w}capabilities', 'a:1:{s:10:\"subscriber\";b:1;}' FROM seq_1_to_$u AS s" );
	write( 'user levels', "INSERT INTO {w}usermeta (user_id, meta_key, meta_value) SELECT $first + s.seq - 1, '{w}user_level', '0' FROM seq_1_to_$u AS s" );

	// Categories: twenty at the top, four below each.
	write( 'categories', "INSERT INTO {p}categories (id, parent_id, title, slug, position) SELECT s.seq, IF(s.seq > 20, 1 + (s.seq - 21) MOD 20, NULL), CONCAT('Category ', s.seq), CONCAT('category-', s.seq), IF(s.seq > 20, 1 + (s.seq - 21) DIV 20, s.seq) FROM seq_1_to_100 AS s" );
	Services::categories()->recalc_backpaths( range( 1, 100 ) );

	// Words: the tags first, then the vocabulary of titles and contents.
	write( 'words', "INSERT INTO {p}words (id, word) SELECT s.seq, IF(s.seq <= $t, CONCAT('tag', s.seq), CONCAT('word', s.seq - $t)) FROM seq_1_to_" . ( $t + $w ) . ' AS s' );

	// Questions; one in a hundred hidden, one in two hundred waiting, one in ten edited.
	write(
		'questions',
		"INSERT INTO {p}posts (id, type, category_id, user_id, created_ip, views, created, updated, update_type, last_user_id, title, content)
		SELECT s.seq, CASE WHEN s.seq MOD 100 = 0 THEN 'Q_HIDDEN' WHEN s.seq MOD 200 = 1 THEN 'Q_QUEUED' ELSE 'Q' END,
			IF(s.seq MOD 20 = 7, NULL, 1 + (s.seq * 37) MOD 100), {$user( 7919 )}, $ip, (s.seq * 13) MOD 5000,
			@now - INTERVAL ($q - s.seq) * 400 SECOND,
			IF(s.seq MOD 10 = 0, @now - INTERVAL ($q - s.seq) * 399 SECOND, NULL), IF(s.seq MOD 10 = 0, 'E', NULL), IF(s.seq MOD 10 = 0, {$user( 7919 )}, NULL),
			CONCAT('How does word', 1 + " . pick( 104729, $w, 2 ) . ", ' work with word', 1 + " . pick( 15485863, $w, 2 ) . ", ' (', s.seq, ')?'),
			CONCAT('The question ', s.seq, ' in a few sentences. It names what was tried, what happened and what was expected instead.')
		FROM seq_1_to_$q AS s"
	);

	// Answers and comments: a few questions get most of them. They carry the category of their question.
	write(
		'answers',
		"INSERT INTO {p}posts (id, type, parent_id, category_id, user_id, created_ip, created, content)
		SELECT $q + s.seq, IF(s.seq MOD 100 = 0, 'A_HIDDEN', 'A'), p.id, p.category_id, {$user( 6007 )}, $ip,
			LEAST(@now, p.created + INTERVAL s.seq MOD 2592000 SECOND), CONCAT('The answer ', s.seq, ' with a reason and a way to check it.')
		FROM seq_1_to_$a AS s JOIN {p}posts AS p ON p.id = 1 + " . pick( 4409, $q, 1.5 )
	);
	write(
		'comments',
		"INSERT INTO {p}posts (id, type, parent_id, category_id, user_id, created_ip, created, content)
		SELECT $q + $a + s.seq, 'C', p.id, p.category_id, {$user( 3571 )}, $ip,
			LEAST(@now, p.created + INTERVAL s.seq MOD 2592000 SECOND), CONCAT('The comment ', s.seq, '.')
		FROM seq_1_to_$c AS s JOIN {p}posts AS p ON p.id = IF(s.seq MOD 2 = 0, 1 + " . pick( 2203, $q, 1.5 ) . ", $q + 1 + " . pick( 2203, $a, 1.5 ) . ')'
	);
	for ( $from = 1; $from <= $q + $a + $c; $from += 100000 ) {
		Services::posts()->calc_category_path( $from, $from + 99999 );
		Services::posts()->calc_sort_keys( $from, $from + 99999 );
	}
	\WP_CLI::log( 'category paths and sort keys' );
	write( 'category counts', "UPDATE {p}categories AS c SET question_count = (SELECT COUNT(*) FROM {p}posts AS p WHERE p.type = 'Q' AND (p.category_path_1 = c.id OR p.category_path_2 = c.id))" );

	// Tags: three for a question, the first from the few that everybody uses.
	foreach ( array( pick( 1303, $t, 3 ), "s.seq MOD $t", "(s.seq + 1 + (s.seq DIV $t) MOD ($t - 1)) MOD $t" ) as $i => $tag ) {
		write( 'tags ' . ( $i + 1 ), "INSERT IGNORE INTO {p}posttags (post_id, word_id, post_created) SELECT p.id, 1 + $tag, p.created FROM seq_1_to_$q AS s JOIN {p}posts AS p ON p.id = s.seq" );
	}
	write( 'tag words', 'INSERT INTO {p}tagwords (post_id, word_id) SELECT post_id, word_id FROM {p}posttags' );
	write( 'tags of the questions', 'UPDATE {p}posts AS p JOIN (SELECT pt.post_id, GROUP_CONCAT(CONVERT(w.word USING utf8mb4) ORDER BY pt.word_id) AS tags FROM {p}posttags AS pt JOIN {p}words AS w ON w.id = pt.word_id GROUP BY pt.post_id) AS x ON x.post_id = p.id SET p.tags = x.tags' );

	// Word index: the two words of the title, six of the content of a question, two of an answer.
	foreach ( array( 104729, 15485863 ) as $salt ) {
		write( 'title words', "INSERT IGNORE INTO {p}titlewords (post_id, word_id) SELECT s.seq, $t + 1 + " . pick( $salt, $w, 2 ) . " FROM seq_1_to_$q AS s" );
	}
	foreach ( array( 101, 211, 307, 401, 503, 601 ) as $salt ) {
		write( 'content words Q', "INSERT IGNORE INTO {p}contentwords (post_id, word_id, count, type, question_id) SELECT s.seq, $t + 1 + " . pick( $salt, $w, 2 ) . ", 1 + s.seq MOD 3, 'Q', s.seq FROM seq_1_to_$q AS s" );
	}
	foreach ( array( 701, 809 ) as $salt ) {
		write( 'content words A', "INSERT IGNORE INTO {p}contentwords (post_id, word_id, count, type, question_id) SELECT p.id, $t + 1 + " . pick( $salt, $w, 2 ) . ", 1, 'A', p.parent_id FROM seq_1_to_$a AS s JOIN {p}posts AS p ON p.id = $q + s.seq" );
	}
	write( 'word counts: tags', 'UPDATE {p}words AS w JOIN (SELECT word_id, COUNT(*) AS n FROM {p}posttags GROUP BY word_id) AS x ON x.word_id = w.id SET w.tag_count = x.n, w.tagword_count = x.n' );
	write( 'word counts: titles', 'UPDATE {p}words AS w JOIN (SELECT word_id, COUNT(*) AS n FROM {p}titlewords GROUP BY word_id) AS x ON x.word_id = w.id SET w.title_count = x.n' );
	write( 'word counts: contents', 'UPDATE {p}words AS w JOIN (SELECT word_id, COUNT(*) AS n FROM {p}contentwords GROUP BY word_id) AS x ON x.word_id = w.id SET w.content_count = x.n' );

	// Votes on questions and answers, one in eight down; a few flags.
	write( 'votes', "INSERT IGNORE INTO {p}uservotes (post_id, user_id, vote, flag, vote_created) SELECT 1 + (s.seq * 104729) MOD ($q + $a), {$user( 9973 )}, IF(s.seq MOD 8 = 0, -1, 1), 0, @now - INTERVAL s.seq MOD 30000000 SECOND FROM seq_1_to_$v AS s" );
	write( 'flags', "INSERT IGNORE INTO {p}uservotes (post_id, user_id, vote, flag) SELECT 1 + (s.seq * 7919) MOD ($q + $a + $c), {$user( 5003 )}, 0, 1 FROM seq_1_to_" . max( 20, intdiv( $q, 100 ) ) . ' AS s' );
	write( 'votes of the posts', 'UPDATE {p}posts AS p JOIN (SELECT post_id, SUM(vote > 0) AS up, SUM(vote < 0) AS down, SUM(flag) AS flags FROM {p}uservotes GROUP BY post_id) AS x ON x.post_id = p.id SET p.upvotes = x.up, p.downvotes = x.down, p.net_votes = x.up - x.down, p.flag_count = LEAST(255, x.flags)' );
	write( 'answers of the questions', "UPDATE {p}posts AS p JOIN (SELECT parent_id, COUNT(*) AS n, GREATEST(0, MAX(net_votes)) AS best, MIN(id) AS first FROM {p}posts WHERE type = 'A' GROUP BY parent_id) AS x ON x.parent_id = p.id SET p.answer_count = x.n, p.answer_max_votes = x.best, p.selected_child_id = IF(p.id MOD 3 = 0, x.first, NULL)" );
	write( 'hotness', "UPDATE {p}posts SET hotness = UNIX_TIMESTAMP(created) * 60 + answer_count * 50000 + net_votes * 30000 + views * 100 WHERE type LIKE 'Q%'" );

	// Points: every member has a row, as after the first action.
	write(
		'points',
		"INSERT INTO {p}userpoints (user_id, points, questions, answers, comments, upvotes_received, downvotes_received)
		SELECT u.ID, 100 + 2 * COALESCE(x.questions, 0) + 4 * COALESCE(x.answers, 0) + COALESCE(x.up, 0), COALESCE(x.questions, 0), COALESCE(x.answers, 0), COALESCE(x.comments, 0), COALESCE(x.up, 0), COALESCE(x.down, 0)
		FROM {w}users AS u LEFT JOIN (SELECT user_id, SUM(type = 'Q') AS questions, SUM(type = 'A') AS answers, SUM(type = 'C') AS comments, SUM(upvotes) AS up, SUM(downvotes) AS down FROM {p}posts GROUP BY user_id) AS x ON x.user_id = u.ID
		WHERE u.ID >= $first"
	);

	// The count behind the list of a user's answers, with the statement of the upgrade that added it.
	Services::points()->recount_answers_shown();
	\WP_CLI::log( 'answers under shown questions' );

	// Favorites, the streams of the updates page, and messages.
	write( 'favorites: questions', "INSERT IGNORE INTO {p}userfavorites (user_id, entity_type, entity_id) SELECT {$user( 1009 )}, 'Q', 1 + (s.seq * 31) MOD $q FROM seq_1_to_" . ( 3 * $u ) . ' AS s' );
	write( 'favorites: tags', "INSERT IGNORE INTO {p}userfavorites (user_id, entity_type, entity_id) SELECT {$user( 1013 )}, 'T', 1 + (s.seq * 31) MOD $t FROM seq_1_to_$u AS s" );
	write( 'favorites: users', "INSERT IGNORE INTO {p}userfavorites (user_id, entity_type, entity_id) SELECT {$user( 1019 )}, 'U', $first + (s.seq * 31) MOD $u FROM seq_1_to_$u AS s" );
	write( 'favorites: categories', "INSERT IGNORE INTO {p}userfavorites (user_id, entity_type, entity_id) SELECT {$user( 1021 )}, 'C', 1 + s.seq MOD 100 FROM seq_1_to_$u AS s" );
	write( 'shared events: questions', "INSERT INTO {p}sharedevents (entity_type, entity_id, question_id, last_post_id, last_user_id, updated) SELECT 'Q', id, id, id, user_id, created FROM {p}posts WHERE type = 'Q'" );
	write( 'shared events: users', "INSERT INTO {p}sharedevents (entity_type, entity_id, question_id, last_post_id, last_user_id, updated) SELECT 'U', user_id, id, id, user_id, created FROM {p}posts WHERE type = 'Q'" );
	write( 'shared events: tags', "INSERT INTO {p}sharedevents (entity_type, entity_id, question_id, last_post_id, last_user_id, updated) SELECT 'T', pt.word_id, p.id, p.id, p.user_id, p.created FROM {p}posttags AS pt JOIN {p}posts AS p ON p.id = pt.post_id WHERE p.type = 'Q'" );
	write( 'user events', "INSERT INTO {p}userevents (user_id, entity_type, entity_id, question_id, last_post_id, update_type, last_user_id, updated) SELECT {$user( 1031 )}, '-', 0, p.id, p.id, NULL, p.user_id, p.created FROM seq_1_to_" . ( 2 * $q ) . " AS s JOIN {p}posts AS p ON p.id = 1 + (s.seq * 53) MOD $q" );
	// The streams as the plugin keeps them: `Updates` stores fifty events per member and per entity,
	// and an entity with ten followers tells them through its shared stream alone.
	write( 'user events: the kept fifty', 'DELETE e FROM {p}userevents AS e JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY updated DESC, id DESC) AS n FROM {p}userevents) AS x ON x.id = e.id WHERE x.n > 50' );
	write( 'shared events: the kept fifty', 'DELETE e FROM {p}sharedevents AS e JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY entity_type, entity_id ORDER BY updated DESC, id DESC) AS n FROM {p}sharedevents) AS x ON x.id = e.id WHERE x.n > 50' );
	write( 'favorites: shared streams', 'UPDATE {p}userfavorites AS f JOIN (SELECT entity_type, entity_id FROM {p}userfavorites GROUP BY entity_type, entity_id HAVING COUNT(*) >= 10) AS x ON x.entity_type = f.entity_type AND x.entity_id = f.entity_id SET f.no_user_events = 1' );
	write( 'wall posts', "INSERT INTO {p}messages (type, from_user_id, to_user_id, content, created) SELECT 'public', {$user( 1033 )}, {$user( 1039 )}, CONCAT('Wall post ', s.seq), @now - INTERVAL s.seq * 600 SECOND FROM seq_1_to_" . intdiv( $q, 8 ) . ' AS s' );
	write( 'private messages', "INSERT INTO {p}messages (type, from_user_id, to_user_id, content, created) SELECT 'private', {$user( 1049 )}, {$user( 1051 )}, CONCAT('Message ', s.seq), @now - INTERVAL s.seq * 600 SECOND FROM seq_1_to_" . intdiv( $q, 8 ) . ' AS s' );

	// Every feed and sitemap the site can switch on is on, so that each one is measured.
	foreach ( Options::defaults() as $section => $values ) {
		$on = array();
		foreach ( $values as $key => $value ) {
			if ( is_bool( $value ) && 1 === preg_match( '/^(feed|sitemap)_/', (string) $key ) ) {
				$on[ $key ] = true;
			}
		}
		if ( array() !== $on ) {
			Options::update( $section, $on );
		}
	}

	// The optimizer decides from the statistics, as it does on a site that has run for a while.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The tables of the plugin, read from the database.
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'easyq_' ) . '%' ) ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Statistics of a custom table.
	}
	$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i, %i', $wpdb->users, $wpdb->usermeta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Statistics after the bulk insert.
	// The number of users core keeps, which its scheduled event counts twice a day: from it core
	// and the dashboard of easyQ know a site with many users (`wp_is_large_user_count()`).
	wp_update_user_counts();
	// The counts the plugin keeps, as a site that has run for a while has them stored. Without
	// them the first request that needs one pays its count, and which request that is depends on
	// the order of the run. The count after each new post is F-363 in the ledger of
	// `docs/findings.md`, measured there on its own.
	foreach ( ( new \ReflectionClass( Counts::class ) )->getConstants() as $name => $count ) {
		if ( is_string( $count ) && 'OPTION' !== $name ) {
			Counts::get( $count );
		}
	}
	wp_cache_flush();

	\WP_CLI::success( "Filled: $q questions, $a answers, $c comments, $u members, first member $first." );
}

fill( max( 100, (int) ( $args[0] ?? 200000 ) ) );
