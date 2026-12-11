<?php
/**
 * Lists what the measurement requests, run with `wp eval-file tests/measure/urls.php FIRST_MEMBER`.
 *
 * One line for a request: who asks (`guest`, `member`, `admin`), a name, and the address. The set is read from
 * the plugin, so a new page or route is measured without a change here: the pages from `Routes::SIMPLE`,
 * `Routes::USER_SECTIONS` and `Feeds::TYPES`, the sort orders from `Question_Query::sources()` and
 * `User_Query::SORTS`, the REST routes from the server (every route of `easyq/v1` that answers GET, with each
 * value of an `enum` argument of a list). The admin screens are read from the menu by `measure.sh`, which is
 * signed in. What a route needs as an argument comes from the stock of `fill.php`: the heaviest question, tag,
 * category and member are the ones with the lowest numbers.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Measure;

use EasyQ\Blocks\Lists;
use EasyQ\Feeds\Feeds;
use EasyQ\Frontend\Routes;
use EasyQ\Posts\Question_Query;
use EasyQ\Users\User_Query;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * Prints one request.
 *
 * @param string $who  Who asks.
 * @param string $name Name of the request, unique in the list.
 * @param string $url  Address.
 */
function line( string $who, string $name, string $url ): void {
	echo "$who\t$name\t$url\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Read by the shell.
}

/**
 * Prints the requests.
 *
 * @param int $member ID of the first member of the fill, the one with the most of everything.
 */
function urls( int $member ): void {
	global $wpdb;

	$posts = $wpdb->prefix . 'easyq_posts';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Samples from the stock of the fill.
	$question = (int) $wpdb->get_var( "SELECT id FROM $posts WHERE type = 'Q' ORDER BY answer_count DESC, id LIMIT 1" );
	$quiet    = (int) $wpdb->get_var( "SELECT MAX(id) FROM $posts WHERE type = 'Q' AND answer_count > 0" );
	$answer   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(id) FROM $posts WHERE type = 'A' AND parent_id = %d", $question ) );
	$comment  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(id) FROM $posts WHERE type = 'C' AND parent_id = %d", $question ) );
	$last     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $posts WHERE type = 'Q'" );
	// phpcs:enable
	$login = (string) get_userdata( $member )?->user_nicename;
	$pages = array(
		'p2'   => 2,
		'deep' => max( 2, intdiv( $last, 40 ) ),
	);

	// Pages of the router.
	line( 'guest', 'page home', Routes::url( 'home' ) );
	foreach ( Routes::SIMPLE as $route => $path ) {
		line( 'guest', "page $route", Routes::url( $route ) );
		line( 'member', "page $route (member)", Routes::url( $route ) );
	}
	foreach ( array( 'questions', 'activity', 'answers', 'comments', 'unanswered', 'tags', 'users' ) as $route ) {
		foreach ( $pages as $name => $page ) {
			line( 'guest', "page $route $name", Routes::url( $route, null, null, array( Lists::MAIN_PAGE_VAR => $page ) ) );
		}
	}
	foreach ( Question_Query::sources() as $source ) {
		line( 'guest', "page questions sort=$source", Routes::url( 'questions', null, null, array( 'sort' => $source ) ) );
		line( 'guest', "page unanswered by=$source", Routes::url( 'unanswered', null, null, array( 'by' => $source ) ) );
		line( 'guest', "page category sort=$source", Routes::url( 'category', 'category-1', null, array( 'sort' => $source ) ) );
	}
	foreach ( array_keys( User_Query::SORTS ) as $sort ) {
		line( 'admin', "page users sort=$sort (admin)", Routes::url( 'users', null, null, array( 'sort' => $sort ) ) );
	}
	line( 'guest', 'page question, most answers', Routes::url( 'question', $question ) );
	line( 'member', 'page question, most answers (member)', Routes::url( 'question', $question ) );
	line( 'admin', 'page question, most answers (admin)', Routes::url( 'question', $question ) );
	line( 'guest', 'page question, answers p2', Routes::url( 'question', $question, null, array( Lists::ANSWERS_PAGE_VAR => 2 ) ) );
	line( 'guest', 'page question, recent', Routes::url( 'question', $quiet ) );
	line( 'guest', 'page tag, most used', Routes::url( 'tag', 'tag1' ) );
	line( 'guest', 'page tag, most used p2', Routes::url( 'tag', 'tag1', null, array( Lists::MAIN_PAGE_VAR => 2 ) ) );
	line( 'guest', 'page tag, rare', Routes::url( 'tag', 'tag40' ) );
	line( 'guest', 'page category', Routes::url( 'category', 'category-1' ) );
	line( 'guest', 'page category deep', Routes::url( 'category', 'category-1', null, array( Lists::MAIN_PAGE_VAR => 50 ) ) );
	line( 'guest', 'page subcategory', Routes::url( 'category', 'category-1/category-21' ) );
	line( 'guest', 'page search, common words', Routes::url( 'search', null, null, array( 'q' => 'word1+word2' ) ) );
	line(
		'guest',
		'page search, common words p2',
		Routes::url(
			'search',
			null,
			null,
			array(
				'q'                  => 'word1+word2',
				Lists::MAIN_PAGE_VAR => 2,
			)
		)
	);
	line( 'guest', 'page search, rare word', Routes::url( 'search', null, null, array( 'q' => 'word4900' ) ) );
	line( 'guest', 'page search, tag', Routes::url( 'search', null, null, array( 'q' => 'tag1' ) ) );
	line( 'guest', 'page search, no hit', Routes::url( 'search', null, null, array( 'q' => 'zebracorn' ) ) );
	line( 'guest', 'page user', Routes::url( 'user', $login ) );
	line( 'member', 'page user (own)', Routes::url( 'user', $login ) );
	foreach ( Routes::USER_SECTIONS as $section ) {
		line( 'guest', "page user $section", Routes::url( 'user', $login, $section ) );
		line( 'guest', "page user $section p2", Routes::url( 'user', $login, $section, array( Lists::MAIN_PAGE_VAR => 2 ) ) );
	}
	line( 'member', 'page message', Routes::url( 'message', (string) get_userdata( $member + 1 )?->user_nicename ) );
	line( 'member', 'page messages sent', Routes::url( 'messages', null, null, array( 'box' => 'sent' ) ) );
	foreach ( array( 'favorites', 'content' ) as $show ) {
		line( 'member', "page updates show=$show", Routes::url( 'updates', null, null, array( 'show' => $show ) ) );
	}

	// Feeds and sitemaps.
	foreach ( array_keys( Feeds::TYPES ) as $type ) {
		$section = match ( $type ) {
			'tag'    => 'tag1',
			'search' => 'word1',
			default  => null,
		};
		line( 'guest', "feed $type", Routes::url( 'feed', $type, $section ) );
	}
	$sitemaps = wp_sitemaps_get_server();
	$provider = $sitemaps->registry->get_provider( 'easyq' );
	line( 'guest', 'sitemap index', $sitemaps->index->get_index_url() );
	foreach ( null === $provider ? array() : $provider->get_object_subtypes() as $subtype => $object ) {
		line( 'guest', "sitemap $subtype", $provider->get_sitemap_url( (string) $subtype, 1 ) );
		line( 'guest', "sitemap $subtype, last page", $provider->get_sitemap_url( (string) $subtype, max( 1, $provider->get_max_num_pages( (string) $subtype ) ) ) );
	}

	// REST: every route that answers GET.
	$samples = array(
		'#^/questions/#'       => $question,
		'#^/answers/#'         => $answer,
		'#^/comments/#'        => $comment,
		'#^/posts/#'           => $question,
		'#^/users/#'           => $member,
		'#^/favorites/#'       => $question,
		'#^/categories/#'      => 1,
		'#^/messages/#'        => $member + 1,
		'#^/ips/#'             => '198.51.2.2',
		'#^/email-templates/#' => 'q_answered',
		'#^/user-fields/#'     => 1,
	);
	foreach ( rest_get_server()->get_routes( 'easyq/v1' ) as $route => $handlers ) {
		foreach ( $handlers as $handler ) {
			if ( empty( $handler['methods']['GET'] ) ) {
				continue;
			}
			$path = substr( $route, strlen( '/easyq/v1' ) );
			$path = (string) preg_replace( '#\(\?P<type>[^)]*\)#', 'question', $path );
			foreach ( $samples as $pattern => $sample ) {
				if ( preg_match( $pattern, $path ) ) {
					$path = (string) preg_replace( '#\(\?P<[^>]+>.*?\)(?=/|$)#', (string) $sample, $path, 1 );
					break;
				}
			}
			if ( str_contains( $path, '(?P<' ) ) {
				// A route the samples do not know is named, never dropped: the measurement counts it as a finding.
				line( 'guest', "rest $path", 'UNKNOWN' );
				continue;
			}
			$base = rest_url( 'easyq/v1' . $path );
			$args = is_array( $handler['args'] ?? null ) ? $handler['args'] : array();
			if ( ! empty( $args['title']['required'] ) ) {
				$base = add_query_arg( 'title', rawurlencode( 'How does word1 work with word2?' ), $base );
			}
			foreach ( array( 'guest', 'member', 'admin' ) as $who ) {
				line( $who, "rest $path ($who)", $base );
			}
			if ( isset( $args['per_page'] ) ) {
				line( 'admin', "rest $path per_page=100", add_query_arg( 'per_page', 100, $base ) );
				line( 'admin', "rest $path page=50", add_query_arg( 'page', 50, $base ) );
			}
			if ( isset( $args['search'] ) ) {
				line( 'admin', "rest $path search", add_query_arg( 'search', 'word1', $base ) );
			}
			foreach ( $args as $name => $arg ) {
				foreach ( is_array( $arg ) && isset( $arg['enum'] ) && isset( $args['per_page'] ) && 'context' !== $name ? (array) $arg['enum'] : array() as $value ) {
					line( 'admin', "rest $path $name=$value", add_query_arg( $name, $value, $base ) );
				}
			}
			foreach ( array(
				'tag'      => 'tag1',
				'category' => 1,
				'author'   => $member,
				'user'     => $member,
			) as $name => $value ) {
				if ( isset( $args[ $name ] ) ) {
					line( 'guest', "rest $path $name", add_query_arg( $name, $value, $base ) );
				}
			}
		}
	}

	// Admin screens of core that easyQ adds to; its own come from the menu.
	line( 'admin', 'admin dashboard', admin_url( 'index.php' ) );
	line( 'admin', 'admin users', admin_url( 'users.php' ) );
	line( 'admin', 'admin users search', admin_url( 'users.php?s=member1' ) );
	line( 'admin', 'admin user profile', admin_url( "user-edit.php?user_id=$member" ) );
	line( 'admin', 'admin site health info', admin_url( 'site-health.php?tab=debug' ) );
	foreach ( array( 'pending', 'flagged', 'hidden', 'closed' ) as $view ) {
		line( 'admin', "admin posts view=$view", admin_url( "admin.php?page=easyq-posts&view=$view" ) );
	}
	line( 'admin', 'admin posts search', admin_url( 'admin.php?page=easyq-posts&s=word1' ) );
	line( 'admin', 'admin posts page 2', admin_url( 'admin.php?page=easyq-posts&paged=2' ) );
	line( 'admin', 'admin posts type=answer', admin_url( 'admin.php?page=easyq-posts&type=answer' ) );
	line( 'admin', 'admin posts category', admin_url( 'admin.php?page=easyq-posts&category=1' ) );
	line( 'admin', 'admin posts month', admin_url( 'admin.php?page=easyq-posts&month=' . gmdate( 'Ym' ) ) );
	line( 'admin', 'admin posts ip', admin_url( 'admin.php?page=easyq-posts&ip=198.51.2.2' ) );
	line( 'admin', 'admin posts of a member', admin_url( "admin.php?page=easyq-posts&author=$member" ) );
	// The sortable columns of the posts screen (F-434), each in both directions, as the column headers link them.
	foreach ( array( 'author', 'response', 'date' ) as $orderby ) {
		foreach ( array( 'asc', 'desc' ) as $order ) {
			line( 'admin', "admin posts orderby=$orderby&order=$order", admin_url( "admin.php?page=easyq-posts&orderby=$orderby&order=$order" ) );
		}
	}
	line( 'admin', 'admin posts orderby=author view=hidden', admin_url( 'admin.php?page=easyq-posts&orderby=author&order=asc&view=hidden' ) );
	line( 'admin', 'admin posts orderby=response page 2', admin_url( 'admin.php?page=easyq-posts&orderby=response&order=asc&paged=2' ) );
}

urls( (int) ( $args[0] ?? 0 ) );
