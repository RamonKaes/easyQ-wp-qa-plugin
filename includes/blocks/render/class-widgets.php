<?php
/**
 * Rendering of navigation and overview blocks.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Blocks\Render;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Render;
use EasyQ\Categories\Category;
use EasyQ\Frontend\Flash;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\URLs;
use EasyQ\Posts\Content_Renderer;
use EasyQ\Posts\Post;
use EasyQ\Posts\Tags;
use EasyQ\Search\Search;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Stats\Counts;
use EasyQ\Util\Number;
use EasyQ\Util\Text;
use WP_Block;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Renders page titles, sorting, tags, categories, related questions, statistics, breadcrumbs and notices.
 *
 * @since 1.0.0
 */
final class Widgets {

	/**
	 * Characters of a question title in the breadcrumbs.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private const BREADCRUMB_LENGTH = 30;

	/**
	 * Renders the title of the current Q&A page.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	public static function page_title( array $attributes ): string {
		// As core's Query Title: `showPrefix` leaves the kind of an archive out of its title,
		// `showSearchTerm` names what was searched for.
		$title = self::title_of_page( (bool) ( $attributes['showPrefix'] ?? true ), (bool) ( $attributes['showSearchTerm'] ?? true ) );
		// Not reachable today: every route has a title; an empty one renders no heading.
		if ( '' === $title ) {
			return '';
		}

		$level = Number::clamp( $attributes['level'] ?? null, 1, 1, 6 );

		return sprintf( '<h%1$d %2$s>%3$s</h%1$d>', $level, get_block_wrapper_attributes( array( 'class' => 'wp-block-post-title' ) ), esc_html( $title ) );
	}

	/**
	 * Returns the title of the current Q&A page, also used for the document title.
	 *
	 * Without the prefix, a list of a tag, a category or a user is titled with the name
	 * alone, as core titles an archive without `get_the_archive_title_prefix`.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Added the `$prefix` and `$search_term` parameters.
	 *
	 * @param bool $prefix      Whether the title says the kind of list, e.g. "Questions tagged".
	 * @param bool $search_term Whether the title of the search names the search terms.
	 * @return string
	 */
	public static function title_of_page( bool $prefix = true, bool $search_term = true ): string {
		$route = Block_Context::router()->current();
		if ( null === $route ) {
			return __( 'Questions', 'easyq' );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading list filters for the title.
		$sort = isset( $_GET['sort'] ) && is_string( $_GET['sort'] ) ? sanitize_key( $_GET['sort'] ) : '';
		$by   = isset( $_GET['by'] ) && is_string( $_GET['by'] ) ? sanitize_key( $_GET['by'] ) : '';
		$q    = Query_Resolver::search_term();
		$show = isset( $_GET['show'] ) && is_string( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// A list in a category, with the titles of Question2Answer (`recent_activity_in_x` and its like).
		$category = $route->category();
		if ( null !== $category && isset( Routes::IN_CATEGORY[ $route->name ] ) ) {
			if ( ! $prefix ) {
				return $category->title;
			}

			return match ( $route->name ) {
				/* translators: %s: category. */
				'activity' => sprintf( __( 'Recent activity in %s', 'easyq' ), $category->title ),
				/* translators: %s: category. */
				'answers'  => sprintf( __( 'Recently answered questions in %s', 'easyq' ), $category->title ),
				/* translators: %s: category. */
				'comments' => sprintf( __( 'Recently commented questions in %s', 'easyq' ), $category->title ),
				/* translators: %s: category. */
				default    => sprintf( __( 'Recent questions and answers in %s', 'easyq' ), $category->title ),
			};
		}

		if ( ! $prefix && in_array( $route->name, array( 'tag', 'user' ), true ) ) {
			return 'tag' === $route->name ? (string) $route->tag() : (string) $route->user()?->display_name;
		}

		return match ( $route->name ) {
			'home'       => __( 'Recent questions and answers', 'easyq' ),
			'questions'  => self::sort_titles()[ $sort ] ?? __( 'Recent questions', 'easyq' ),
			'hot'        => __( 'Hot questions', 'easyq' ),
			'unanswered' => self::unanswered_labels()[ $by ] ?? __( 'Questions without answers', 'easyq' ),
			/* translators: %s: tag. */
			'tag'        => sprintf( __( 'Questions tagged “%s”', 'easyq' ), (string) $route->tag() ),
			'category'   => (string) $route->category()?->title,
			/* translators: %s: search terms. */
			'search'     => '' === $q || ! $search_term ? __( 'Search', 'easyq' ) : sprintf( __( 'Results for “%s”', 'easyq' ), $q ),
			'ask'        => __( 'Ask a question', 'easyq' ),
			'tags'       => __( 'Tags', 'easyq' ),
			'categories' => __( 'Categories', 'easyq' ),
			'question'   => null === Block_Context::router()->shown_question() ? __( 'Question', 'easyq' ) : Services::content_renderer()->text( (string) $route->question()?->title ),
			'activity'   => __( 'Recent activity', 'easyq' ),
			'answers'    => __( 'Recent answers', 'easyq' ),
			'comments'   => __( 'Recent comments', 'easyq' ),
			'users'      => self::user_sort_labels()[ $sort ] ?? __( 'Top users', 'easyq' ),
			'user'       => self::user_title( $route ),
			'account'    => __( 'My account', 'easyq' ),
			'favorites'  => __( 'My favorites', 'easyq' ),
			'messages'   => 'sent' === Messages_Render::box_name() ? __( 'Sent messages', 'easyq' ) : __( 'Private messages', 'easyq' ),
			'message'    => __( 'Send a private message', 'easyq' ),
			'updates'    => self::update_labels()[ $show ] ?? __( 'Recent updates for me', 'easyq' ),
			'unsubscribe' => __( 'Stop emails', 'easyq' ),
			'not_found'  => __( 'Page not found', 'easyq' ),
			default      => Routes::custom()[ $route->name ]['title'] ?? __( 'Questions', 'easyq' ),
		};
	}

	/**
	 * Returns the titles of the updates page, by the value of `show`.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private static function update_labels(): array {
		return array(
			'favorites' => __( 'Recent updates for my favorites', 'easyq' ),
			'content'   => __( 'Recent updates for my content', 'easyq' ),
		);
	}

	/**
	 * Renders links to sort the question list.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function sort_navigation(): string {
		$route = Block_Context::router()->current();

		if ( 'unanswered' === $route?->name ) {
			$param   = 'by';
			$labels  = self::unanswered_labels();
			$default = 'unanswered';
			$base    = Routes::url( 'unanswered' );
		} elseif ( 'updates' === $route?->name ) {
			$param   = 'show';
			$labels  = array(
				'all'       => __( 'All my updates', 'easyq' ),
				'favorites' => __( 'My favorites', 'easyq' ),
				'content'   => __( 'My content', 'easyq' ),
			);
			$default = 'all';
			$base    = Routes::url( 'updates' );
		} elseif ( 'users' === $route?->name ) {
			$param   = 'sort';
			$labels  = array_filter(
				self::user_sort_labels(),
				static fn ( string $sort ): bool => null === Users_Render::permission_error( $sort ),
				ARRAY_FILTER_USE_KEY
			);
			$default = 'points';
			$base    = Routes::url( 'users' );
		} else {
			$param   = 'sort';
			$labels  = self::sort_labels();
			$default = 'recent';
			$base    = 'category' === $route?->name && null !== $route->category() ? URLs::category( $route->category() ) : Routes::url( 'questions' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Marks the current sort order.
		$requested = isset( $_GET[ $param ] ) && is_string( $_GET[ $param ] ) ? sanitize_key( wp_unslash( $_GET[ $param ] ) ) : '';
		$current   = isset( $labels[ $requested ] ) ? $requested : $default;
		$items     = '';

		foreach ( $labels as $key => $label ) {
			$url    = $key === $default ? $base : add_query_arg( $param, $key, $base );
			$items .= sprintf(
				'<a href="%s"%s>%s</a>',
				esc_url( $url ),
				$key === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}

		$label = 'users' === $route?->name ? __( 'Sort users', 'easyq' ) : __( 'Sort questions', 'easyq' );

		return sprintf( '<nav %s aria-label="%s">%s</nav>', get_block_wrapper_attributes(), esc_attr( $label ), $items );
	}

	/**
	 * Renders popular tags.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	public static function tags( array $attributes ): string {
		$count  = Number::int_in_range( $attributes['perPage'] ?? null, 1 ) ?? Options::get_int( 'lists', 'page_size_tags' );
		$result = empty( $attributes['favorites'] )
			// The block lists one page, so the tags are not counted (core's Tag Cloud reads through the cached `get_terms()`).
			? ( new Tags() )->popular( '', 1, $count, false )
			: array( 'tags' => Services::favorites()->tags( (int) Block_Context::viewer()->user_id ) );
		if ( array() === $result['tags'] ) {
			return empty( $attributes['favorites'] ) ? '' : sprintf( '<p %s>%s</p>', get_block_wrapper_attributes(), esc_html__( 'No favorite tags yet.', 'easyq' ) );
		}

		$show_counts = $attributes['showCounts'] ?? true;
		$items       = '';
		foreach ( $result['tags'] as $tag ) {
			$items .= sprintf(
				'<li><a href="%s" rel="tag">%s</a>%s</li>',
				esc_url( URLs::tag( $tag['name'] ) ),
				esc_html( Services::content_renderer()->text( $tag['name'] ) ),
				$show_counts ? ' <span>(' . esc_html( number_format_i18n( $tag['count'] ) ) . ')</span>' : ''
			);
		}

		return sprintf( '<ul %s>%s</ul>', get_block_wrapper_attributes(), $items );
	}

	/**
	 * Renders the popular tags as a cloud that sizes each tag by how often it is used: the tag
	 * cloud widget of Question2Answer (`qa-plugin/tag-cloud-widget/qa-tag-cloud.php`) as the Tag
	 * Cloud block of core, with its attributes, its markup, its scaling and its filters
	 * (`render_block_core_tag_cloud()` in wp-includes/blocks/tag-cloud.php, `wp_generate_tag_cloud()`).
	 *
	 * As in the widget, a tag that holds a blocked word is left out. The tags stand in the order
	 * of core, by name; the widget lists them by use.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	public static function tag_cloud( array $attributes ): string {
		$number   = Number::int_in_range( $attributes['numberOfTags'] ?? null, 1, 100 ) ?? 45;
		$renderer = Services::content_renderer();
		$terms    = array();
		// The block shows one page, so the tags are not counted (core reads through the cached `get_terms()`).
		foreach ( ( new Tags() )->popular( '', 1, $number, false )['tags'] as $index => $tag ) {
			if ( $renderer->text( $tag['name'] ) !== $tag['name'] ) {
				continue;
			}
			// What `wp_tag_cloud()` hands to `wp_generate_tag_cloud()`: terms with `id` and `link`; the name and the link are escaped there.
			$terms[] = new WP_Term(
				(object) array(
					'term_id' => $index + 1,
					'id'      => $index + 1,
					'name'    => $tag['name'],
					'slug'    => sanitize_title( $tag['name'] ),
					'link'    => URLs::tag( $tag['name'] ),
					'count'   => $tag['count'],
				)
			);
		}

		// Sizes and unit as core's block reads them from the same attributes.
		$smallest = is_string( $attributes['smallestFontSize'] ?? null ) ? $attributes['smallestFontSize'] : '8pt';
		$largest  = is_string( $attributes['largestFontSize'] ?? null ) ? $attributes['largestFontSize'] : '22pt';
		$unit     = 1 === preg_match( '/^[0-9.]+(?P<unit>[a-z%]+)$/i', $smallest, $match ) ? $match['unit'] : 'pt';

		$cloud = array() === $terms ? '' : wp_generate_tag_cloud(
			$terms,
			// @phpstan-ignore argument.type (the stub types the sizes as int; core's docblock says int|float, and core's block hands floats: wp-includes/blocks/tag-cloud.php)
			array(
				'smallest'                  => (float) $smallest,
				'largest'                   => (float) $largest,
				'unit'                      => $unit,
				'show_count'                => ! empty( $attributes['showTagCounts'] ),
				'topic_count_text_callback' => array( self::class, 'tag_count_text' ),
			)
		);
		if ( ! is_string( $cloud ) || '' === $cloud ) {
			// As core's block: the editor says why it is empty, the page shows nothing.
			if ( ! wp_is_serving_rest_request() ) {
				return '';
			}
			// Not covered: only in a REST request of the editor (the constant REST_REQUEST), which a test can define in a process of its own only, and the measurement does not count such a process.
			$cloud = esc_html__( 'There is no content to show here yet.', 'easyq' );
		}

		// The class of core's block, whose style sheet block.json names, so that its rules and those of themes for it apply.
		return sprintf( '<p %s>%s</p>', get_block_wrapper_attributes( array( 'class' => 'wp-block-tag-cloud' ) ), $cloud );
	}

	/**
	 * Returns the text that names how many questions a tag of the cloud has, for the label of
	 * its link (`topic_count_text_callback` of `wp_generate_tag_cloud()`).
	 *
	 * @since 1.0.2
	 *
	 * @param int $count Number of questions.
	 * @return string
	 */
	public static function tag_count_text( int $count ): string {
		/* translators: %s: number of questions. */
		return sprintf( _n( '%s question', '%s questions', $count, 'easyq' ), number_format_i18n( $count ) );
	}

	/**
	 * Renders the categories as nested list.
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Says "No categories" without any, and the dropdown keeps its first option, as core.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	public static function categories( array $attributes ): string {
		$parent_id = null;
		if ( ! empty( $attributes['showChildrenOfCurrent'] ) ) {
			$current = Block_Context::router()->current()?->category();
			if ( null === $current ) {
				return '';
			}
			$parent_id = $current->id;
		}

		if ( ! empty( $attributes['favorites'] ) ) {
			return self::favorite_categories( (bool) ( $attributes['showCounts'] ?? true ) );
		}

		$options = array(
			'counts'    => (bool) ( $attributes['showCounts'] ?? true ),
			'hierarchy' => (bool) ( $attributes['showHierarchy'] ?? true ),
			'empty'     => (bool) ( $attributes['showEmpty'] ?? true ),
			'all'       => ! empty( $attributes['showAll'] ),
			'label'     => is_string( $attributes['label'] ?? null ) && '' !== $attributes['label'] ? $attributes['label'] : __( 'Categories', 'easyq' ),
			'show'      => (bool) ( $attributes['showLabel'] ?? true ),
		);
		$tree    = self::category_tree( $parent_id, $options['empty'] );
		// As `showOnlyTopLevel` of core's Categories block (`parent` 0 in wp-includes/blocks/categories.php).
		if ( ! empty( $attributes['showOnlyTopLevel'] ) ) {
			$tree = array_values( array_filter( $tree, static fn ( array $node ): bool => 0 === $node['depth'] ) );
		}
		// Without categories the dropdown keeps its first option and the list says so, as core's
		// Categories block passes `show_option_none` to `wp_dropdown_categories()` and `wp_list_categories()`.
		if ( ! empty( $attributes['displayAsDropdown'] ) ) {
			return self::category_dropdown( $tree, $options );
		}

		$all = '';
		if ( array() === $tree ) {
			$all = sprintf( '<li class="cat-item-none">%s</li>', esc_html__( 'No categories', 'easyq' ) );
		} elseif ( $options['all'] ) {
			// "All categories" of Question2Answer (`qa_category_navigation_sub()`), in the markup of `show_option_all` of `wp_list_categories()`.
			$route   = Block_Context::router()->current();
			$current = null !== $route && null === $route->category() && ( 'questions' === $route->name || isset( Routes::IN_CATEGORY[ $route->name ] ) );
			$all     = sprintf(
				'<li class="cat-item-all%s"><a href="%s"%s>%s</a></li>',
				$current ? ' current-cat' : '',
				esc_url( self::category_link( null ) ),
				$current ? ' aria-current="page"' : '',
				esc_html__( 'All categories', 'easyq' )
			);
		}

		return sprintf(
			'<ul %s>%s%s</ul>',
			get_block_wrapper_attributes( array( 'class' => 'wp-block-categories wp-block-categories-list' ) ),
			$all,
			self::category_items( $tree, $options['counts'], $options['hierarchy'] )
		);
	}

	/**
	 * Returns the categories below a parent in tree order with their depth, without empty ones if asked.
	 *
	 * As `hide_empty` of `wp_list_categories()`, an empty category stays when it has categories with questions below it.
	 *
	 * @since 1.0.0
	 *
	 * @param int|null $parent_id  Parent category, null for the top level.
	 * @param bool     $show_empty Whether to keep categories without questions.
	 * @param int      $depth      Depth of the children below the first parent.
	 * @return list<array{category: Category, depth: int}>
	 */
	private static function category_tree( ?int $parent_id, bool $show_empty, int $depth = 0 ): array {
		$nodes = array();
		foreach ( Services::categories()->children( $parent_id ) as $category ) {
			$children = self::category_tree( $category->id, $show_empty, $depth + 1 );
			if ( $show_empty || $category->question_count > 0 || array() !== $children ) {
				$nodes[] = array(
					'category' => $category,
					'depth'    => $depth,
				);
				array_push( $nodes, ...$children );
			}
		}

		return $nodes;
	}

	/**
	 * Renders the categories as a select that opens the chosen category.
	 *
	 * Core's Categories block navigates with a script; this form works without JavaScript: it sends
	 * the route, the path of the category and the sort order the links keep as the query variables
	 * the router reads.
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Keeps the sort order of the question lists, as the links do.
	 *
	 * @param list<array{category: Category, depth: int}>                                             $tree    Categories in tree order.
	 * @param array{counts: bool, hierarchy: bool, empty: bool, all: bool, label: string, show: bool} $options Display options.
	 * @return string
	 */
	private static function category_dropdown( array $tree, array $options ): string {
		$current = Block_Context::router()->current()?->category();
		$sort    = self::category_sort()['sort'] ?? '';
		$id      = wp_unique_id( 'easyq-categories-' );
		$items   = '';
		foreach ( $tree as $node ) {
			$category = $node['category'];
			$items   .= sprintf(
				'<option value="%s"%s>%s%s%s</option>',
				esc_attr( implode( '/', $category->path_slugs() ) ),
				selected( $current?->id, $category->id, false ),
				$options['hierarchy'] ? str_repeat( '&nbsp;&nbsp;&nbsp;', $node['depth'] ) : '',
				esc_html( $category->title ),
				$options['counts'] ? '&nbsp;&nbsp;(' . esc_html( number_format_i18n( $category->question_count ) ) . ')' : ''
			);
		}

		return sprintf(
			'<form method="get" action="%s" %s><label class="wp-block-categories__label%s" for="%s">%s</label><input type="hidden" name="%s" value="%s" />%s<select id="%s" name="%s" required><option value="">%s</option>%s</select> <button type="submit" class="wp-element-button">%s</button></form>',
			esc_url( home_url( '/' ) ),
			get_block_wrapper_attributes( array( 'class' => 'wp-block-categories wp-block-categories-dropdown' ) ),
			// The label of core's block: its own text, shown or kept for screen readers.
			$options['show'] ? '' : ' screen-reader-text',
			esc_attr( $id ),
			esc_html( $options['label'] ),
			esc_attr( Routes::ROUTE_VAR ),
			// The list of the page stays, as in the links of the list.
			esc_attr( isset( Routes::IN_CATEGORY[ (string) Block_Context::router()->current()?->name ] ) ? (string) Block_Context::router()->current()?->name : 'category' ),
			// And its sort order, as the links of the list keep it (F-445).
			'' === $sort ? '' : sprintf( '<input type="hidden" name="sort" value="%s" />', esc_attr( $sort ) ),
			esc_attr( $id ),
			esc_attr( Routes::ARG_VAR ),
			esc_html__( 'Select category', 'easyq' ),
			$items,
			esc_html__( 'Go', 'easyq' )
		);
	}

	/**
	 * Renders the categories the viewer follows.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $show_counts Whether to show the number of questions.
	 * @return string
	 */
	private static function favorite_categories( bool $show_counts ): string {
		$items = '';
		foreach ( Services::favorites()->ids( (int) Block_Context::viewer()->user_id, 'category' ) as $id ) {
			$category = Services::categories()->find( $id );
			if ( null !== $category ) {
				$items .= sprintf(
					'<li class="%s"><a href="%s">%s</a>%s</li>',
					esc_attr( 'cat-item cat-item-' . $category->id ),
					esc_url( URLs::category( $category ) ),
					esc_html( $category->title ),
					$show_counts ? ' (' . esc_html( number_format_i18n( $category->question_count ) ) . ')' : ''
				);
			}
		}

		return '' === $items
			? sprintf( '<p %s>%s</p>', get_block_wrapper_attributes(), esc_html__( 'No favorite categories yet.', 'easyq' ) )
			: sprintf( '<ul %s>%s</ul>', get_block_wrapper_attributes( array( 'class' => 'wp-block-categories wp-block-categories-list' ) ), $items );
	}

	/**
	 * Renders the button to add the current question, user, tag or category to the favorites.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function favorite_button( array $attributes, string $content, WP_Block $block ): string {
		$viewer = Block_Context::viewer()->user_id;
		if ( null === $viewer ) {
			return '';
		}

		$route         = Block_Context::router()->current();
		$post          = Block_Context::post( $block );
		$user          = Block_Context::user( $block );
		[ $type, $id ] = match ( true ) {
			null !== $post                  => array( 'question', $post->id ),
			null !== $user                  => array( 'user', $user->ID ),
			null !== $route?->tag()         => array( 'tag', $route->tag() ),
			null !== $route?->category()    => array( 'category', $route->category()->id ),
			default                         => array( '', 0 ),
		};

		if ( '' === $type || ( 'user' === $type && $id === $viewer ) || null === Services::favorites()->entity_id( $type, $id ) ) {
			return '';
		}

		Render::rest_state();

		$favorite = Services::favorites()->has( $viewer, $type, $id );
		$labels   = array(
			'add'    => __( 'Add to favorites', 'easyq' ),
			'remove' => __( 'Remove from favorites', 'easyq' ),
		);

		return sprintf(
			'<div %s data-wp-interactive="easyq" %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => 'wp-block-buttons' ) ),
			wp_interactivity_data_wp_context(
				array(
					'favoriteType' => $type,
					'favoriteId'   => $id,
					'favorite'     => $favorite,
					'label'        => $favorite ? $labels['remove'] : $labels['add'],
					'labels'       => $labels,
					// Said after the change in place, as the new count is said after a vote.
					'spoken'       => array(
						'add'    => __( 'Added to favorites.', 'easyq' ),
						'remove' => __( 'Removed from favorites.', 'easyq' ),
					),
				)
			),
			Render::action_button(
				'favorite',
				0,
				$favorite ? $labels['remove'] : $labels['add'],
				array(
					'type'     => $type,
					'id'       => $id,
					'favorite' => $favorite ? 0 : 1,
				),
				array( 'data-wp-text' => 'context.label' ),
				'data-wp-on--submit="actions.favorite"'
			)
		);
	}

	/**
	 * Renders the questions most related to the current question: by the words of the title,
	 * the tags and the category, as the widget of Question2Answer (`qa-widget-related-qs.php`).
	 *
	 * The list is the Latest Posts block of core (`render_block_core_latest_posts()` in
	 * wp-includes/blocks/latest-posts.php): its classes, and its author, date and excerpt of each
	 * item. Without a match the heading says so, as in Question2Answer. In the editor, which has
	 * no current question, the newest questions stand in.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Shows author, date and excerpt; says when nothing is related.
	 * @since 1.1.0 Shows the whole post with `displayPostContentRadio` set to `full_post`.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function related_questions( array $attributes, string $content, WP_Block $block ): string {
		$question = Block_Context::post( $block );
		$count    = Number::clamp( $attributes['count'] ?? null, Query_Resolver::RELATED, 1 );
		if ( null !== $question && Post::QUESTION === $question->base_type() ) {
			$ids = Query_Resolver::related( $question, $count );
		} elseif ( null === $question && wp_is_rest_endpoint() ) {
			$ids = array_map(
				static fn ( Post $post ): int => $post->id,
				Services::question_query()->find(
					array(
						'source'   => 'recent',
						'page'     => 1,
						'per_page' => $count,
					)
				)['posts']
			);
		} else {
			return '';
		}

		$posts = Services::posts()->find_many( $ids );
		$ids   = array_values( array_filter( $ids, static fn ( int $id ): bool => isset( $posts[ $id ] ) ) );
		if ( array() === $ids ) {
			$heading = Render::heading( $attributes, __( 'No related questions found', 'easyq' ) );

			return '' === $heading ? '' : sprintf( '<section %s>%s</section>', get_block_wrapper_attributes(), $heading );
		}

		$author = ! empty( $attributes['displayAuthor'] );
		$date   = ! empty( $attributes['displayPostDate'] );
		// The content as core's Latest Posts shows it: an excerpt, or with `full_post` the whole post.
		$full    = ! empty( $attributes['displayPostContent'] ) && 'full_post' === ( $attributes['displayPostContentRadio'] ?? null );
		$excerpt = ! empty( $attributes['displayPostContent'] ) && ! $full;
		$length  = Number::clamp( $attributes['excerptLength'] ?? null, 55, 10, 100 );
		$items   = '';
		foreach ( $ids as $id ) {
			$post   = $posts[ $id ];
			$title  = esc_html( Services::content_renderer()->text( (string) $post->title ) );
			$items .= sprintf( '<li><a class="wp-block-latest-posts__post-title" href="%s">%s</a>', esc_url( URLs::question( $post ) ), $title );
			if ( $author ) {
				/* translators: byline. %s: author. */
				$items .= sprintf( '<div class="wp-block-latest-posts__post-author">%s</div>', esc_html( sprintf( __( 'by %s', 'easyq' ), Render::author_name( $post ) ) ) );
			}
			if ( $date ) {
				$items .= sprintf(
					'<time datetime="%s" class="wp-block-latest-posts__post-date">%s</time>',
					esc_attr( (string) wp_date( 'c', (int) strtotime( $post->created . ' UTC' ) ) ),
					esc_html( Render::date( $post->created, 'absolute' ) )
				);
			}
			$text = $excerpt ? trim( Services::content_renderer()->text( $post->text() ) ) : '';
			if ( '' !== $text ) {
				// Escaped first: `wp_trim_words()` strips tags, and this is plain text in which
				// angle brackets are text (F-427). Cut is what has more words; it also tidies the white space.
				$text  = esc_html( $text );
				$short = wp_trim_words( $text, $length, '' );
				$more  = wp_trim_words( $text, PHP_INT_MAX - 1, '' ) === $short ? '' : sprintf(
					/* translators: 1: URL of a question, 2: question title, hidden accessibility text. */
					__( '… <a class="wp-block-latest-posts__read-more" href="%1$s">Read more<span class="screen-reader-text">: %2$s</span></a>', 'easyq' ),
					esc_url( URLs::question( $post ) ),
					$title
				);
				$items .= sprintf( '<div class="wp-block-latest-posts__post-excerpt">%s%s</div>', $short, Content_Renderer::kses_post( $more ) );
			}
			if ( $full ) {
				$items .= sprintf( '<div class="wp-block-latest-posts__post-full-content">%s</div>', Services::content_renderer()->html( (string) $post->content, $post->format, $post->base_type() ) );
			}
			$items .= '</li>';
		}

		return sprintf(
			'<section %s>%s<ul class="wp-block-latest-posts wp-block-latest-posts__list%s%s">%s</ul></section>',
			get_block_wrapper_attributes(),
			Render::heading( $attributes, __( 'Related questions', 'easyq' ) ),
			$date ? ' has-dates' : '',
			$author ? ' has-author' : '',
			$items
		);
	}

	/**
	 * Renders the numbers of questions, answers, comments and users.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes; `rows` lists the numbers shown.
	 * @return string
	 */
	public static function activity_count( array $attributes = array() ): string {
		$counts = array(
			'questions' => Counts::QUESTIONS,
			'answers'   => Counts::ANSWERS,
			'comments'  => Counts::COMMENTS,
			'users'     => Counts::USERS_WITH_POINTS,
		);

		// Without comments on questions and on answers the row is left out, as in the widget of
		// Question2Answer (`qa-include/plugins/qa-widget-activity-count.php`).
		if ( ! Options::get_bool( 'posting', 'comment_on_qs' ) && ! Options::get_bool( 'posting', 'comment_on_as' ) ) {
			unset( $counts['comments'] );
		}

		$items = '';
		foreach ( Render::rows( $attributes, array_keys( $counts ) ) as $row ) {
			$number = Counts::get( $counts[ $row ] );
			$format = match ( $row ) {
				/* translators: %s: number of questions. */
				'questions' => _n( '%s question', '%s questions', $number, 'easyq' ),
				/* translators: %s: number of answers. */
				'answers'   => _n( '%s answer', '%s answers', $number, 'easyq' ),
				/* translators: %s: number of comments. */
				'comments'  => _n( '%s comment', '%s comments', $number, 'easyq' ),
				/* translators: %s: number of users. */
				default     => _n( '%s user', '%s users', $number, 'easyq' ),
			};
			$items .= sprintf( '<li>%s</li>', esc_html( sprintf( $format, Render::number( $number ) ) ) );
		}

		return '' === $items ? '' : sprintf( '<ul %s>%s</ul>', get_block_wrapper_attributes(), $items );
	}

	/**
	 * Renders the path to the current page.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function breadcrumbs( array $attributes, string $content, WP_Block $block ): string {
		$route = Block_Context::router()->current();
		$items = array(
			array(
				'label' => __( 'Questions', 'easyq' ),
				'url'   => Routes::url( 'home' ),
			),
		);

		$post     = Block_Context::post( $block );
		$category = null;
		if ( null !== $post && null !== $post->category_id ) {
			$category = Services::categories()->find( $post->category_id );
		} elseif ( null !== $route && null !== $route->category() ) {
			$category = $route->category();
		}

		if ( null !== $category ) {
			foreach ( Services::categories()->path( $category->id ) as $ancestor ) {
				$items[] = array(
					'label' => $ancestor->title,
					'url'   => URLs::category( $ancestor ),
				);
			}
		}

		// The question itself, as block.json promises; shortened, as its heading follows in full
		// and a long word would not fit a narrow screen (WCAG 1.4.10).
		$question = null === $post ? null : Services::post_service()->question_of( $post );
		if ( null !== $question && Services::permissions()->shows( $question, Block_Context::viewer() ) ) {
			$title   = Services::content_renderer()->text( (string) $question->title );
			$items[] = array(
				'label' => Text::length( $title ) > self::BREADCRUMB_LENGTH ? mb_substr( $title, 0, self::BREADCRUMB_LENGTH - 1 ) . '…' : $title,
				'url'   => URLs::question( $question ),
			);
		}

		// The Q&A home alone is the home page of the Q&A, shown only on request, as core's
		// `showOnHomePage`.
		if ( count( $items ) < 2 && ! ( $attributes['showOnHomePage'] ?? false ) ) {
			return '';
		}

		// The options of core/breadcrumbs: without the home item, and without the current page,
		// whose parent then stays a link (`render_block_core_breadcrumbs()`).
		if ( ! ( $attributes['showHomeItem'] ?? true ) ) {
			array_shift( $items );
		}
		$show_current = (bool) ( $attributes['showCurrentItem'] ?? true );
		if ( ! $show_current ) {
			array_pop( $items );
		}
		if ( array() === $items ) {
			return '';
		}

		$separator = is_string( $attributes['separator'] ?? null ) ? $attributes['separator'] : '/';
		$last      = $show_current ? count( $items ) - 1 : -1;

		// As core/breadcrumbs (WordPress 7.0 and later): an ordered list, the last item is the
		// current page; the separator is a custom property the style of core shows, so it
		// follows the direction of the text.
		if ( wp_style_is( 'wp-block-breadcrumbs', 'registered' ) ) {
			wp_enqueue_style( 'wp-block-breadcrumbs' );

			$list = '';
			foreach ( $items as $index => $item ) {
				$list .= $last === $index
					? '<li><span aria-current="page">' . esc_html( $item['label'] ) . '</span></li>'
					: '<li><a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a></li>';
			}

			$wrapper = get_block_wrapper_attributes(
				array(
					'class'      => 'wp-block-breadcrumbs',
					'style'      => '--separator: "' . addcslashes( $separator, '\\"' ) . '";',
					'aria-label' => __( 'Breadcrumbs', 'easyq' ),
				)
			);

			return sprintf( '<nav %s><ol>%s</ol></nav>', $wrapper, $list );
		}

		// Older versions have no style for the list, and easyQ brings none of its own: the items
		// stand in a line, divided by the separator, hidden from screen readers as the
		// pseudo-element of core is.
		$links = array();
		foreach ( $items as $index => $item ) {
			$links[] = $last === $index
				? '<span aria-current="page">' . esc_html( $item['label'] ) . '</span>'
				: '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
		}
		$wrapper = get_block_wrapper_attributes(
			array(
				'class'      => 'wp-block-breadcrumbs',
				'aria-label' => __( 'Breadcrumbs', 'easyq' ),
			)
		);

		return sprintf( '<nav %s><p>%s</p></nav>', $wrapper, implode( ' <span aria-hidden="true">' . esc_html( $separator ) . '</span> ', $links ) );
	}

	/**
	 * Renders the message after a form submission.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function notices(): string {
		$flash = Flash::current();

		// The element is always there, hidden when empty: it is a router region that answering updates in place, see src/view.
		// It takes the focus when the notice that held it is closed in place, so `tabindex`.
		$region = 'data-wp-interactive="easyq" data-wp-router-region="easyq/notices" tabindex="-1"';

		$items = '';
		foreach ( Services::notices()->for_actor( Block_Context::viewer() ) as $notice ) {
			Render::rest_state();
			$items .= sprintf(
				'<div data-wp-bind--hidden="context.dismissed" %s><div>%s</div>%s</div>',
				wp_interactivity_data_wp_context(
					array(
						'noticeId'  => $notice['id'],
						'dismissed' => false,
						'spoken'    => __( 'Notice dismissed.', 'easyq' ),
					)
				),
				$notice['content'],
				Render::buttons( Render::action_button( 'notice', 0, __( 'Dismiss this notice', 'easyq' ), array( 'easyq_notice' => $notice['id'] ), array(), 'data-wp-on--submit="actions.dismissNotice"' ) )
			);
		}

		// Forms show their own errors next to the fields, if they are on the page.
		$inline = null !== $flash && 'error' === $flash['type'] && in_array( $flash['form'], Forms::INLINE_NOTICES, true );
		if ( null === $flash || ( $inline && Forms::shows_its_error( $flash ) ) ) {
			return '' === $items
				? sprintf( '<div %s %s hidden></div>', get_block_wrapper_attributes(), $region )
				: sprintf( '<div %s %s>%s</div>', get_block_wrapper_attributes(), $region, $items );
		}

		// A form that is no longer on the page: its error here, and what was typed, to copy.
		$kept = $inline ? self::kept_text( $flash ) : '';

		return sprintf(
			'<div %s %s><p role="%s">%s</p>%s%s</div>',
			get_block_wrapper_attributes(),
			$region,
			'error' === $flash['type'] ? 'alert' : 'status',
			esc_html( $flash['message'] ),
			$kept,
			$items
		);
	}

	/**
	 * Returns what a user typed into a form that failed and is not on the page, to copy.
	 *
	 * @since 1.0.0
	 *
	 * @param array{form: string, target: int} $flash The kept message of the form (Flash::current()).
	 * @return string HTML; empty if nothing was typed.
	 */
	public static function kept_text( array $flash ): string {
		$typed = Flash::value( $flash['form'], 'content', $flash['target'] );

		return '' === $typed ? '' : sprintf(
			'<p><label for="%3$s">%1$s</label><br /><textarea id="%3$s" rows="4" readonly>%2$s</textarea></p>',
			esc_html__( 'What you wrote, which was not sent:', 'easyq' ),
			esc_textarea( $typed ),
			esc_attr( Render::unique_id( 'easyq-notice-typed' ) )
		);
	}

	/**
	 * Returns the address of a category that keeps the list of the page, as the category
	 * navigation of Question2Answer does (`qa_category_navigation()` with the path prefix and
	 * the parameters of the page, `qa-include/app/q-list.php`): recent activity stays recent
	 * activity, the questions keep their sort order.
	 *
	 * @since 1.0.2
	 *
	 * @param Category|null $category Category, or null for all categories.
	 * @return string
	 */
	private static function category_link( ?Category $category ): string {
		$route = Block_Context::router()->current();
		$path  = null === $category ? null : implode( '/', $category->path_slugs() );
		if ( null !== $route && isset( Routes::IN_CATEGORY[ $route->name ] ) ) {
			return Routes::url( $route->name, $path );
		}

		$query = self::category_sort();

		return null === $path ? Routes::url( 'questions', null, null, $query ) : Routes::url( 'category', $path, null, $query );
	}

	/**
	 * Returns the sort order of the question lists the categories keep: on the questions of all
	 * or of one category, any order but the default.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, string> `sort` with the order, or nothing.
	 */
	private static function category_sort(): array {
		$route = Block_Context::router()->current();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the sort order of the page.
		$sort = isset( $_GET['sort'] ) && is_string( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : '';

		return in_array( $route?->name, array( 'questions', 'category' ), true ) && 'recent' !== $sort && in_array( $sort, Query_Resolver::SORTS, true ) ? array( 'sort' => $sort ) : array();
	}

	/**
	 * Renders categories as the list items of `wp_list_categories()` (`Walker_Category` in
	 * wp-includes/class-walker-category.php): `cat-item` with the ID, the current category
	 * and its ancestors marked, the number of questions after the link, the children in
	 * `ul.children`.
	 *
	 * As in the category navigation of Question2Answer (`qa_category_navigation_sub()`), the
	 * description is the title of the link and a favorite of the viewer is marked.
	 *
	 * @since 1.0.2
	 *
	 * @param list<array{category: Category, depth: int}> $tree        Categories in tree order.
	 * @param bool                                        $show_counts Whether to show the number of questions.
	 * @param bool                                        $hierarchy   Whether to nest the children.
	 * @return string
	 */
	private static function category_items( array $tree, bool $show_counts, bool $hierarchy ): string {
		$current   = Block_Context::router()->current()?->category();
		$ancestors = array();
		for ( $parent = $current; null !== $parent && null !== $parent->parent_id; ) {
			$parent = Services::categories()->find( $parent->parent_id );
			if ( null !== $parent ) {
				$ancestors[] = $parent->id;
			}
		}
		$viewer    = Block_Context::viewer()->user_id;
		$favorites = null === $viewer ? array() : Services::favorites()->ids( $viewer, 'category' );

		$html     = '';
		$previous = 0;
		foreach ( $tree as $index => $node ) {
			$depth = $hierarchy ? $node['depth'] : 0;
			if ( $index > 0 ) {
				// In tree order a category is at most one level deeper than the one before it.
				$html .= $depth > $previous ? "<ul class='children'>" : '</li>' . str_repeat( '</ul></li>', $previous - $depth );
			}
			$previous = $depth;
			$category = $node['category'];
			$classes  = array( 'cat-item', 'cat-item-' . $category->id );
			if ( $current?->id === $category->id ) {
				$classes[] = 'current-cat';
			} elseif ( $current?->parent_id === $category->id ) {
				$classes[] = 'current-cat-parent';
			}
			if ( in_array( $category->id, $ancestors, true ) ) {
				$classes[] = 'current-cat-ancestor';
			}
			$favorite = in_array( $category->id, $favorites, true );
			if ( $favorite ) {
				$classes[] = 'is-favorite';
			}
			$title = trim( wp_strip_all_tags( $category->description ) );
			$html .= sprintf(
				'<li class="%s"><a%s href="%s"%s>%s</a>%s%s',
				esc_attr( implode( ' ', $classes ) ),
				$current?->id === $category->id ? ' aria-current="page"' : '',
				esc_url( self::category_link( $category ) ),
				'' === $title ? '' : sprintf( ' title="%s"', esc_attr( $title ) ),
				esc_html( $category->title ),
				$favorite ? sprintf( ' <span class="screen-reader-text">%s</span>', esc_html__( '(favorite)', 'easyq' ) ) : '',
				$show_counts ? ' (' . esc_html( number_format_i18n( $category->question_count ) ) . ')' : ''
			);
		}

		return '' === $html ? '' : $html . '</li>' . str_repeat( '</ul></li>', $previous );
	}

	/**
	 * Returns the sort orders of question lists with their names.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private static function sort_labels(): array {
		return array(
			'recent'  => __( 'Recent questions', 'easyq' ),
			'hot'     => __( 'Hot', 'easyq' ),
			'votes'   => __( 'Most votes', 'easyq' ),
			'answers' => __( 'Most answers', 'easyq' ),
			'views'   => __( 'Most views', 'easyq' ),
		);
	}

	/**
	 * Returns the titles of the questions page for each sort order, as in Question2Answer.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private static function sort_titles(): array {
		return array(
			'recent'  => __( 'Recent questions', 'easyq' ),
			'hot'     => __( 'Hot questions', 'easyq' ),
			'votes'   => __( 'Highest voted questions', 'easyq' ),
			'answers' => __( 'Most answered questions', 'easyq' ),
			'views'   => __( 'Most viewed questions', 'easyq' ),
		);
	}

	/**
	 * Returns the sort orders of user lists with their names.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private static function user_sort_labels(): array {
		return array(
			'points'  => __( 'Top users', 'easyq' ),
			'newest'  => __( 'Newest users', 'easyq' ),
			'special' => __( 'Special users', 'easyq' ),
		);
	}

	/**
	 * Returns the title of a profile page.
	 *
	 * @since 1.0.0
	 *
	 * @param Route $route Route of a profile page.
	 * @return string
	 */
	private static function user_title( Route $route ): string {
		$name = (string) $route->user()?->display_name;

		return match ( $route->section ) {
			/* translators: %s: user name. */
			'questions' => sprintf( __( 'Questions by %s', 'easyq' ), $name ),
			/* translators: %s: user name. */
			'answers'   => sprintf( __( 'Answers by %s', 'easyq' ), $name ),
			/* translators: %s: user name. */
			'activity'  => sprintf( __( 'Recent activity by %s', 'easyq' ), $name ),
			default     => $name,
		};
	}

	/**
	 * Returns the kinds of unanswered lists with their names.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private static function unanswered_labels(): array {
		return array(
			'unanswered' => __( 'Questions without answers', 'easyq' ),
			'unselected' => __( 'Questions without a selected answer', 'easyq' ),
			'unupvoted'  => __( 'Questions without upvoted answers', 'easyq' ),
		);
	}
}
