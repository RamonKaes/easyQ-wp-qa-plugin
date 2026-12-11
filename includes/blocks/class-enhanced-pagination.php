<?php
/**
 * Pages of a list without a reload, as core's Query block offers them.
 *
 * @package easyQ
 * @since 1.1.0
 */

namespace EasyQ\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * The `enhancedPagination` of the question and user lists, built as core builds it for its
 * Query block (wp-includes/blocks/query.php): the list becomes a region of the Interactivity
 * API router, its pagination links load the next page into it, and a block inside that does
 * not support client navigation makes the router load whole pages again.
 *
 * @since 1.1.0
 */
final class Enhanced_Pagination {

	/**
	 * The lists that offer it.
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	private const LISTS = array( 'easyq/question-query', 'easyq/user-query' );

	/**
	 * IDs of the enhanced lists being rendered, the innermost last.
	 *
	 * @since 1.1.0
	 *
	 * @var array<int, string>
	 */
	private static array $stack = array();

	/**
	 * IDs of the enhanced lists with a block inside that does not support client navigation.
	 *
	 * @since 1.1.0
	 *
	 * @var array<string, true>
	 */
	private static array $dirty = array();

	/**
	 * Hooks the check of the inner blocks into WordPress.
	 *
	 * @since 1.1.0
	 */
	public static function register(): void {
		add_filter( 'render_block_data', array( self::class, 'watch' ) );
	}

	/**
	 * Returns the `queryId` of a list that pages without a reload, or null: the list pages so
	 * with the attribute and a scalar `queryId`, as `render_block_core_query()` asks.
	 *
	 * @since 1.1.0
	 *
	 * @param array<mixed> $attributes Attributes of the list.
	 * @return string|null
	 */
	private static function key( array $attributes ): ?string {
		$id = $attributes['queryId'] ?? null;

		return true === ( $attributes['enhancedPagination'] ?? null ) && is_scalar( $id ) ? (string) $id : null;
	}

	/**
	 * Notes an enhanced list before its inner blocks render, and marks the lists around a block
	 * without client navigation, as `block_core_query_disable_enhanced_pagination()` does for
	 * core's Query block.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $parsed_block Parsed block.
	 * @return mixed The block as it came.
	 */
	public static function watch( mixed $parsed_block ): mixed {
		if ( ! is_array( $parsed_block ) ) {
			return $parsed_block;
		}

		$name  = $parsed_block['blockName'] ?? null;
		$attrs = is_array( $parsed_block['attrs'] ?? null ) ? $parsed_block['attrs'] : array();
		$key   = self::key( $attrs );
		if ( null !== $key && in_array( $name, self::LISTS, true ) ) {
			self::$stack[] = $key;

			return $parsed_block;
		}

		// `core/null` wraps the inner blocks easyQ renders once per item (Render::inner_blocks()).
		if ( array() === self::$stack || ! is_string( $name ) || 'core/null' === $name ) {
			return $parsed_block;
		}

		$type     = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$supports = is_array( $type?->supports ) ? $type->supports : array();
		$client   = true === ( $supports['interactivity'] ?? null )
			|| ( is_array( $supports['interactivity'] ?? null ) && true === ( $supports['interactivity']['clientNavigation'] ?? null ) );
		if ( ! $client ) {
			foreach ( self::$stack as $id ) {
				self::$dirty[ $id ] = true;
			}
		}

		return $parsed_block;
	}

	/**
	 * Makes the rendered list a region of the router, as `render_block_core_query()` does, and
	 * loads the module whose actions follow the pagination links.
	 *
	 * @since 1.1.0
	 *
	 * @param string       $html       Markup of the list.
	 * @param array<mixed> $attributes Attributes of the list.
	 * @return string
	 */
	public static function region( string $html, array $attributes ): string {
		$id = self::key( $attributes );
		if ( null === $id ) {
			return $html;
		}

		array_pop( self::$stack );
		if ( isset( self::$dirty[ $id ] ) ) {
			// Disable navigation in the router store config, as core does.
			wp_interactivity_config( 'core/router', array( 'clientNavigationDisabled' => true ) );
			unset( self::$dirty[ $id ] );
		}

		wp_enqueue_script_module( 'easyq-view' );

		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-wp-interactive', 'easyq' );
			$tags->set_attribute( 'data-wp-router-region', 'easyq/query-' . $id );
			$tags->set_attribute( 'data-wp-context', '{}' );
			$tags->set_attribute( 'data-wp-key', $id );
			$html = $tags->get_updated_html();
		}

		return $html;
	}

	/**
	 * Adds the directives of core's pagination links to the links of a pagination in an
	 * enhanced list: the next and previous link are followed, prefetched on hover and after a
	 * page was loaded (`render_block_core_query_pagination_next()`,
	 * `render_block_core_query_pagination_previous()`), the page
	 * numbers are followed and keyed by their place (`render_block_core_query_pagination_numbers()`).
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Markup of the pagination.
	 * @return string
	 */
	public static function links( string $html ): string {
		$tags  = new \WP_HTML_Tag_Processor( $html );
		$index = 0;
		while ( $tags->next_tag() ) {
			foreach ( array( 'next', 'previous' ) as $direction ) {
				if ( 'A' === $tags->get_tag() && $tags->has_class( 'wp-block-query-pagination-' . $direction ) ) {
					$tags->set_attribute( 'data-wp-key', 'query-pagination-' . $direction );
					$tags->set_attribute( 'data-wp-on--click', 'actions.navigateList' );
					$tags->set_attribute( 'data-wp-on--mouseenter', 'actions.prefetchList' );
					$tags->set_attribute( 'data-wp-watch', 'callbacks.prefetchList' );
				}
			}
			if ( $tags->has_class( 'page-numbers' ) ) {
				$tags->set_attribute( 'data-wp-key', 'index-' . $index );
				++$index;
				if ( 'A' === $tags->get_tag() ) {
					$tags->set_attribute( 'data-wp-on--click', 'actions.navigateList' );
				}
			}
		}

		return $tags->get_updated_html();
	}
}
