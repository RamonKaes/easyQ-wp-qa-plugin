<?php
/**
 * Request routing.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Frontend;

use EasyQ\Actor;
use EasyQ\Feeds\Feeds;
use EasyQ\Posts\Post;
use EasyQ\Posts\Tags;
use EasyQ\Services;
use EasyQ\Util\Text;
use WP;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Recognizes Q&A requests and resolves their route.
 *
 * Q&A pages are virtual: WordPress does not query posts for them, and the
 * page content comes from the block template of the route.
 *
 * @since 1.0.0
 */
final class Router {

	/**
	 * Option that remembers a hash of the rewrite rules WordPress has stored.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const RULES_OPTION = 'easyq_rewrite_rules_hash';

	/**
	 * Route of the current request, once resolved.
	 *
	 * @since 1.0.0
	 *
	 * @var Route|null
	 */
	private ?Route $current = null;

	/**
	 * Hooks the router into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'parse_request', array( $this, 'parse_request' ) );
		add_action( 'template_redirect', array( $this, 'redirect_canonical' ) );
		add_filter( 'posts_pre_query', array( $this, 'skip_posts_query' ), 10, 2 );
		add_filter( 'pre_handle_404', array( $this, 'handle_404' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_flush_rules' ) );
	}

	/**
	 * Adds the rewrite rules.
	 *
	 * @since 1.0.0
	 */
	public function add_rewrite_rules(): void {
		foreach ( Routes::rewrite_rules() as $regex => $query ) {
			add_rewrite_rule( $regex, $query, 'top' );
		}
	}

	/**
	 * Rebuilds the rewrite rules after they changed: a new base slug or new routes after an update.
	 *
	 * @since 1.0.0
	 */
	public function maybe_flush_rules(): void {
		$hash = md5( (string) wp_json_encode( Routes::rewrite_rules() ) );

		if ( get_option( self::RULES_OPTION ) !== $hash ) {
			flush_rewrite_rules( false );
			update_option( self::RULES_OPTION, $hash, true );
		}
	}

	/**
	 * Registers the query variables.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $vars Public query variables.
	 * @return mixed
	 */
	public function query_vars( mixed $vars ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $vars ) ) {
			return $vars;
		}

		return array_merge( $vars, array( Routes::ROUTE_VAR, Routes::ARG_VAR, Routes::SECTION_VAR ) );
	}

	/**
	 * Returns the question of the page if the viewer may see it.
	 *
	 * Without the permission to view questions the page stays, with the reason in the question
	 * block, but its title, address and data are not printed.
	 *
	 * @since 1.0.0
	 *
	 * @return Post|null
	 */
	public function shown_question(): ?Post {
		$question = $this->current?->question();

		return null !== $question && Services::permissions()->shows( $question, self::viewer() ) ? $question : null;
	}

	/**
	 * Returns who views the page: the user, or a visitor with the cookie of their posts, so
	 * that a visitor sees their own waiting post on its page, as the REST API shows it.
	 *
	 * @since 1.0.0
	 *
	 * @return Actor
	 */
	private static function viewer(): Actor {
		return Actor::current( \EasyQ\Users\Visitor_Cookie::current() );
	}

	/**
	 * Resolves the route of a Q&A request.
	 *
	 * @since 1.0.0
	 *
	 * @param WP $wp Request.
	 */
	public function parse_request( WP $wp ): void {
		$this->current = null;

		$name = $wp->query_vars[ Routes::ROUTE_VAR ] ?? null;
		if ( ! is_string( $name ) || '' === $name ) {
			return;
		}

		$arg           = $wp->query_vars[ Routes::ARG_VAR ] ?? null;
		$section       = $wp->query_vars[ Routes::SECTION_VAR ] ?? null;
		$this->current = $this->resolve( $name, is_string( $arg ) ? self::decode( $arg ) : null, is_string( $section ) ? self::decode( $section ) : null );
	}

	/**
	 * Redirects the query address of a Q&A page to its pretty address when the site has
	 * permalinks, as core's `redirect_canonical()` redirects `?cat=` or `?p=`: the category
	 * dropdown, which works without a script, sends one (F-431).
	 *
	 * @since 1.0.2
	 */
	public function redirect_canonical(): void {
		// Only a page that is read moves, as in core (wp-includes/canonical.php): a form sent without
		// a script to the query address is answered there, its text kept (F-481).
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared with two fixed words only.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads which address was asked for; changes nothing.
		$name = isset( $_GET[ Routes::ROUTE_VAR ] ) && is_string( $_GET[ Routes::ROUTE_VAR ] ) ? sanitize_key( $_GET[ Routes::ROUTE_VAR ] ) : '';
		if ( '' === $name || ! Routes::pretty() || null === $this->current || 'not_found' === $this->current->name ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- As above.
		$arg     = isset( $_GET[ Routes::ARG_VAR ] ) && is_string( $_GET[ Routes::ARG_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ Routes::ARG_VAR ] ) ) : null;
		$section = isset( $_GET[ Routes::SECTION_VAR ] ) && is_string( $_GET[ Routes::SECTION_VAR ] ) ? sanitize_key( $_GET[ Routes::SECTION_VAR ] ) : null;
		// The other parameters stay, as core keeps them; they are encoded again by add_query_arg().
		$query = array();
		foreach ( wp_unslash( $_GET ) as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Handed on as it came, encoded, as core keeps the query of the request.
			if ( is_string( $key ) && is_string( $value ) && ! in_array( $key, array( Routes::ROUTE_VAR, Routes::ARG_VAR, Routes::SECTION_VAR ), true ) ) {
				$query[ $key ] = rawurlencode( $value );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		wp_safe_redirect( Routes::url( $name, '' === $arg ? null : $arg, $section, $query ), 301 );
		// Not covered: exit ends the process of the test; the redirect before it is tested.
		exit;
	}

	/**
	 * Prevents the posts query on Q&A pages; they have no WordPress posts.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed    $posts Posts, or null to run the query.
	 * @param WP_Query $query Query.
	 * @return mixed
	 */
	public function skip_posts_query( mixed $posts, WP_Query $query ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! ( null === $posts || is_array( $posts ) ) ) {
			return $posts;
		}

		if ( null === $this->current || ! $query->is_main_query() ) {
			return $posts;
		}

		$query->is_home     = false;
		$query->is_404      = false;
		$query->found_posts = 0;
		// A Q&A page shows no post. Core takes its public query variables from the address and
		// from a posted form (WP::parse_request()), so `name` (also the name of a guest in the
		// answer form) or `attachment` would leave the query singular without a post, which
		// core never has: it answers such a query with a 404 (WP::handle_404()), which a Q&A
		// page skips, and get_body_class() reads the post of a singular query.
		$query->is_single     = false;
		$query->is_page       = false;
		$query->is_attachment = false;
		$query->is_singular   = false;

		return array();
	}

	/**
	 * Tells WordPress that Q&A pages exist even though no posts were found.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $handled Whether the 404 handling was already done.
	 * @return mixed
	 */
	public function handle_404( mixed $handled ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_bool( $handled ) ) {
			return $handled;
		}

		if ( null === $this->current || 'not_found' === $this->current->name ) {
			return $handled;
		}

		status_header( 200 );

		// A post waiting for approval or hidden is shown only to who may see it, the author by
		// their visitor cookie, which page caches do not know: such a page is never cached, nor
		// a question page seen with the cookie, which may show the visitor's own waiting answers
		// and comments.
		$question = $this->current->question();
		if ( null !== $question && ( ! $question->is_visible() || null !== \EasyQ\Users\Visitor_Cookie::current() ) ) {
			self::no_cache();
		}

		return true;
	}

	/**
	 * Keeps a page out of browser, proxy and page caches.
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Public: a page with a form bound to the key of a visitor calls it too.
	 */
	public static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// The constant page cache plugins read, as WooCommerce sets it for the cart.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant of the page caches, not one of easyQ.
		}
		if ( ! headers_sent() ) {
			// Not covered: PHPUnit prints before the tests run, so headers are always sent there; the constant above is checked (Routing_Test).
			nocache_headers();
		}
	}

	/**
	 * Returns the route of the current request.
	 *
	 * @since 1.0.0
	 *
	 * @return Route|null Null if the request is not a Q&A page.
	 */
	public function current(): ?Route {
		return $this->current;
	}

	/**
	 * Sets the current route. Only the tests call it; a request gets its route in
	 * `parse_request()`.
	 *
	 * @since 1.0.0
	 *
	 * @param Route|null $route Route.
	 */
	public function set_current( ?Route $route ): void {
		$this->current = $route;
	}

	/**
	 * Resolves a route from the request variables.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $name    Route name.
	 * @param string|null $arg     Route argument.
	 * @param string|null $section Second argument.
	 * @return Route A route; `not_found` if the request does not match anything.
	 */
	public function resolve( string $name, ?string $arg, ?string $section ): Route {
		switch ( $name ) {
			case 'question':
				$post = is_numeric( $arg ) ? Services::posts()->find( (int) $arg ) : null;
				// A hidden or queued question is not found for those who may not see it, as in the REST API and core.
				return null !== $post && Post::QUESTION === $post->base_type() && Services::permissions()->post_rules( $post, self::viewer() )['viewable'] ? new Route( 'question', $post ) : Route::not_found();

			case 'tag':
				// Cleaned as a tag is written (Text::tag()), so that every stored tag is reached.
				$tag = null === $arg ? '' : Text::tag( $arg );
				// A tag no visible question uses is not found, as core answers a term that does not exist.
				return '' === $tag || ! ( new Tags() )->exists( $tag ) ? Route::not_found() : new Route( 'tag', $tag );

			case 'category':
				$slugs    = explode( '/', (string) $arg );
				$category = Services::categories()->find_by_slugs( array_map( 'sanitize_title', $slugs ) );
				return null === $category ? Route::not_found() : new Route( 'category', $category );

			case 'user':
			case 'message':
				$user   = null === $arg ? false : get_user_by( 'slug', sanitize_title( $arg ) );
				$viewer = get_current_user_id();
				if ( false === $user || ! Services::user_query()->is_shown( $user, 0 === $viewer ? null : $viewer ) ) {
					return Route::not_found();
				}
				$section = 'user' === $name && in_array( $section, Routes::USER_SECTIONS, true ) ? $section : null;
				return new Route( $name, $user, $section );

			case 'feed':
				// The feed checks its argument itself; see Feeds::channel().
				return null !== $arg && isset( Feeds::TYPES[ $arg ] ) ? new Route( 'feed', $arg, null === $section || '' === $section ? null : $section ) : Route::not_found();

			default:
				if ( 'home' !== $name && ! isset( Routes::simple()[ $name ] ) ) {
					return Route::not_found();
				}
				// A list in a category, as Question2Answer reads the category from the rest of the path.
				if ( null !== $arg && '' !== $arg && isset( Routes::IN_CATEGORY[ $name ] ) ) {
					$category = Services::categories()->find_by_slugs( array_map( 'sanitize_title', explode( '/', $arg ) ) );

					return null === $category ? Route::not_found() : new Route( $name, $category );
				}

				return new Route( $name );
		}
	}

	/**
	 * Decodes a part of the address once: pretty addresses reach the router as they were
	 * sent, query parameters already decoded by PHP. `resolve()` gets decoded parts.
	 *
	 * @since 1.0.0
	 *
	 * @param string $part Part of the address.
	 * @return string
	 */
	public static function decode( string $part ): string {
		return Routes::pretty() ? rawurldecode( $part ) : $part;
	}
}
