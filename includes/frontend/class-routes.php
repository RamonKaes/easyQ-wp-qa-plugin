<?php
/**
 * Q&A routes.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Frontend;

use EasyQ\Feeds\Feeds;
use EasyQ\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Defines the Q&A pages below the base slug and builds their addresses.
 *
 * With pretty permalinks the pages live at `/{base}/…`, e.g. `/questions/42/my-question`;
 * without, query parameters are used, e.g. `/?easyq_route=question&easyq_id=42`.
 *
 * @since 1.0.0
 */
final class Routes {

	/**
	 * Query variable with the route name.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ROUTE_VAR = 'easyq_route';

	/**
	 * Query variable with a route argument, e.g. a question ID, tag or user name.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ARG_VAR = 'easyq_arg';

	/**
	 * Query variable with a second route argument, e.g. a profile section or the argument of a feed.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const SECTION_VAR = 'easyq_section';

	/**
	 * Routes without arguments and their path below the base slug.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	public const SIMPLE = array(
		'questions'   => 'questions',
		'ask'         => 'ask',
		'hot'         => 'hot',
		'unanswered'  => 'unanswered',
		'activity'    => 'activity',
		'answers'     => 'answers',
		'comments'    => 'comments',
		'tags'        => 'tags',
		'categories'  => 'categories',
		'users'       => 'users',
		'search'      => 'search',
		'account'     => 'account',
		'favorites'   => 'favorites',
		'updates'     => 'updates',
		'messages'    => 'messages',
		'feedback'    => 'feedback',
		'unsubscribe' => 'unsubscribe',
	);

	/**
	 * Lists that take the path of a category, and their path below the base slug: as in
	 * Question2Answer, whose pages `activity`, `answers`, `comments` and `qa` read the category
	 * from the rest of the path (`qa-include/pages/activity.php`, `default.php`). The questions
	 * of a category are the route `category`.
	 *
	 * @since 1.0.2
	 *
	 * @var array<string, string>
	 */
	public const IN_CATEGORY = array(
		'home'     => 'qa',
		'activity' => 'activity',
		'answers'  => 'answers',
		'comments' => 'comments',
	);

	/**
	 * Sections of user profiles.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const USER_SECTIONS = array( 'questions', 'answers', 'activity', 'wall' );

	/**
	 * Returns the Q&A pages other plugins added, as a `page` module adds a page to
	 * Question2Answer (a module of type `page`, which matches a request and returns its content).
	 *
	 * @since 1.0.2
	 *
	 * @return array<string, array{path: string, title: string, description: string, content: string}> Pages keyed by route name.
	 */
	public static function custom(): array {
		/**
		 * Filters the Q&A pages other plugins add below the base slug.
		 *
		 * Each page is keyed by its route name (lowercase letters, digits and underscores) and
		 * has a `path` (one part of the address: lowercase letters, digits and hyphens), a
		 * `title` and the block markup of its `content`; a `description` for the template is
		 * optional. The page gets the block template `easyq-{name}`, which a site owner can
		 * edit, and its address from `EasyQ\Frontend\Routes::url( $name )`. A name or path
		 * easyQ uses itself, and an entry that lacks a part, is left out.
		 *
		 * @since 1.0.2
		 *
		 * @param array<string, array<string, string>> $routes Pages keyed by route name.
		 */
		$routes = apply_filters( 'easyq_routes', array() );
		$taken  = array_merge( array_values( self::SIMPLE ), array( 'tag', 'user', 'message', 'feed', 'qa' ) );
		$names  = array_merge( array_keys( self::SIMPLE ), array( 'home', 'question', 'tag', 'category', 'user', 'message', 'feed', 'not_found' ) );
		// The template slugs of easyQ: a page named `user_wall` would take `easyq-user-wall` (F-428).
		$slugs  = array_merge(
			array_map( static fn ( string $name ): string => ( new Route( $name ) )->template_slug(), $names ),
			array_map( static fn ( string $section ): string => 'easyq-user-' . $section, self::USER_SECTIONS )
		);
		$custom = array();
		foreach ( is_array( $routes ) ? $routes : array() as $name => $route ) {
			if ( ! is_string( $name ) || ! is_array( $route ) || 1 !== preg_match( '/^[a-z][a-z0-9_]*$/', $name ) || in_array( $name, $names, true ) || in_array( ( new Route( $name ) )->template_slug(), $slugs, true ) ) {
				continue;
			}
			$path    = $route['path'] ?? null;
			$title   = $route['title'] ?? null;
			$content = $route['content'] ?? null;
			if ( ! is_string( $path ) || ! is_string( $title ) || ! is_string( $content ) || '' === $title || 1 !== preg_match( '/^[a-z][a-z0-9-]*$/', $path ) || in_array( $path, $taken, true ) ) {
				continue;
			}
			$taken[]         = $path;
			$custom[ $name ] = array(
				'path'        => $path,
				'title'       => $title,
				'description' => is_string( $route['description'] ?? null ) ? $route['description'] : '',
				'content'     => $content,
			);
		}

		return $custom;
	}

	/**
	 * Returns the routes without arguments and their path: those of `SIMPLE` and those other
	 * plugins added.
	 *
	 * @since 1.0.2
	 *
	 * @return array<string, string>
	 */
	public static function simple(): array {
		return self::SIMPLE + array_map( static fn ( array $route ): string => $route['path'], self::custom() );
	}

	/**
	 * Returns the base slug of the Q&A area.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function base(): string {
		$base = trim( Options::get_string( 'general', 'base_slug' ), '/' );

		return '' === $base ? 'questions' : $base;
	}

	/**
	 * Returns the rewrite rules of the Q&A area.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Query strings keyed by regular expression.
	 */
	public static function rewrite_rules(): array {
		$base   = preg_quote( self::base(), '#' );
		$route  = self::ROUTE_VAR;
		$arg    = self::ARG_VAR;
		$simple = implode( '|', array_map( static fn ( string $path ): string => preg_quote( $path, '#' ), self::simple() ) );
		// The path of a page another plugin added may differ from its name.
		$custom = array();
		foreach ( self::custom() as $name => $page ) {
			if ( $name !== $page['path'] ) {
				$custom[ "^{$base}/" . preg_quote( $page['path'], '#' ) . '/?$' ] = "index.php?{$route}={$name}";
			}
		}

		$feeds = implode( '|', array_keys( Feeds::TYPES ) );

		return $custom + array(
			"^{$base}/?$"                            => "index.php?{$route}=home",
			"^{$base}/([0-9]+)(?:/[^/]*)?/?$"        => "index.php?{$route}=question&{$arg}=\$matches[1]",
			"^{$base}/({$simple})/?$"                => "index.php?{$route}=\$matches[1]",
			"^{$base}/tag/([^/]+)/?$"                => "index.php?{$route}=tag&{$arg}=\$matches[1]",
			"^{$base}/categories/(.+?)/?$"           => "index.php?{$route}=category&{$arg}=\$matches[1]",
			"^{$base}/qa/(.+?)/?$"                   => "index.php?{$route}=home&{$arg}=\$matches[1]",
			"^{$base}/(activity|answers|comments)/(.+?)/?$" => "index.php?{$route}=\$matches[1]&{$arg}=\$matches[2]",
			"^{$base}/user/([^/]+)/(" . implode( '|', self::USER_SECTIONS ) . ')/?$' => "index.php?{$route}=user&{$arg}=\$matches[1]&" . self::SECTION_VAR . '=$matches[2]',
			"^{$base}/user/([^/]+)/?$"               => "index.php?{$route}=user&{$arg}=\$matches[1]",
			"^{$base}/message/([^/]+)/?$"            => "index.php?{$route}=message&{$arg}=\$matches[1]",
			"^{$base}/feed/({$feeds})(?:/(.+?))?/?$" => 'index.php?feed=' . Feeds::FEED . "&{$route}=feed&{$arg}=\$matches[1]&" . self::SECTION_VAR . '=$matches[2]',
		);
	}

	/**
	 * Checks whether the site uses pretty permalinks.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function pretty(): bool {
		$structure = get_option( 'permalink_structure' );

		return is_string( $structure ) && '' !== $structure;
	}

	/**
	 * Returns the address of a route.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $route   Route name, e.g. `home`, `question` or `tag`.
	 * @param string|int|null      $arg     Route argument; for a list of `IN_CATEGORY` the path of a category.
	 * @param string|null          $section Second argument, e.g. a profile section.
	 * @param array<string, mixed> $query   Further query parameters.
	 * @return string
	 */
	public static function url( string $route, string|int|null $arg = null, ?string $section = null, array $query = array() ): string {
		if ( ! self::pretty() ) {
			$params = 'feed' === $route ? array( 'feed' => Feeds::FEED ) : array();
			$params = $params + array( self::ROUTE_VAR => $route );
			// Encoded as in a pretty address: PHP decodes the query once, as WordPress decodes the path.
			$encode = static fn ( string $value ): string => implode( '/', array_map( 'rawurlencode', explode( '/', $value ) ) );
			if ( null !== $arg ) {
				$params[ self::ARG_VAR ] = 'question' === $route ? (string) $arg : $encode( (string) $arg );
			}
			if ( null !== $section ) {
				$params[ self::SECTION_VAR ] = 'feed' === $route ? $encode( $section ) : $section;
			}

			return add_query_arg( array_merge( $params, $query ), home_url( '/' ) );
		}

		$path = match ( $route ) {
			'home'     => '',
			'question' => (string) $arg,
			'tag'      => 'tag/' . rawurlencode( (string) $arg ),
			'category' => 'categories/' . implode( '/', array_map( 'rawurlencode', explode( '/', (string) $arg ) ) ),
			'user'     => 'user/' . rawurlencode( (string) $arg ) . ( null === $section ? '' : '/' . $section ),
			'message'  => 'message/' . rawurlencode( (string) $arg ),
			'feed'     => 'feed/' . rawurlencode( (string) $arg ) . ( null === $section ? '' : '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $section ) ) ) ),
			default    => self::simple()[ $route ] ?? '',
		};
		// The path of a category behind a list, as `activity/{category}` of Question2Answer.
		if ( isset( self::IN_CATEGORY[ $route ] ) && null !== $arg && '' !== (string) $arg ) {
			$path = self::IN_CATEGORY[ $route ] . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', (string) $arg ) ) );
		}

		$url = home_url( user_trailingslashit( self::base() . ( '' === $path ? '' : '/' . $path ) ) );

		return array() === $query ? $url : add_query_arg( $query, $url );
	}
}
