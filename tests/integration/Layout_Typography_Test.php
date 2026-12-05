<?php
/**
 * Tests the font sizes the templates and patterns of easyQ give each part of a page.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Frontend\Templates;

/**
 * The templates and patterns look right without configuration (F-327): lines about a post or a
 * user (dates, authors, counts, tags, points, statistics, navigation) are set in the small
 * font size of the theme, the titles of questions in lists in the medium one, and titles of
 * pages keep the size of their heading, as the templates of the core themes leave it.
 *
 * @coversNothing
 */
final class Layout_Typography_Test extends Test_Case {

	/**
	 * Blocks that show a line about a post or a user, never its content or title.
	 */
	private const META = array(
		'easyq/breadcrumbs',
		'easyq/sort-navigation',
		'easyq/user-navigation',
		'easyq/post-date',
		'easyq/post-author',
		'easyq/post-activity',
		'easyq/post-tags',
		'easyq/post-category',
		'easyq/post-answer-count',
		'easyq/post-view-count',
		'easyq/post-votes',
		'easyq/post-status',
		'easyq/post-actions',
		'easyq/post-extra',
		'easyq/post-excerpt',
		'easyq/favorite-button',
		'easyq/user-points',
		'easyq/user-title',
		'easyq/user-stats',
		'easyq/related-questions',
	);

	/**
	 * Returns the markup of every template and pattern of easyQ, by name.
	 *
	 * @return array<string, string>
	 */
	private static function layouts(): array {
		$layouts = array();
		foreach ( ( new Templates( Block_Context::router() ) )->definitions() as $slug => $definition ) {
			$layouts[ "template $slug" ] = $definition['content'];
		}
		foreach ( \WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( str_starts_with( $pattern['name'], 'easyq/' ) ) {
				$layouts[ "pattern {$pattern['name']}" ] = $pattern['content'];
			}
		}

		return $layouts;
	}

	/**
	 * Calls a function for each block with the font size preset it has or inherits.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param callable                         $visit  Called with the block and its font size.
	 * @param string                           $size   Font size of the parent.
	 */
	private static function walk( array $blocks, callable $visit, string $size = '' ): void {
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] ) {
				continue;
			}
			$own = is_string( $block['attrs']['fontSize'] ?? null ) ? $block['attrs']['fontSize'] : $size;
			$visit( $block, $own );
			self::walk( $block['innerBlocks'], $visit, $own );
		}
	}

	public function test_lines_about_posts_and_users_are_small_in_every_template_and_pattern(): void {
		$wrong = array();
		foreach ( self::layouts() as $name => $markup ) {
			self::walk(
				parse_blocks( $markup ),
				static function ( array $block, string $size ) use ( $name, &$wrong ): void {
					if ( in_array( $block['blockName'], self::META, true ) && 'small' !== $size ) {
						$wrong[] = "{$block['blockName']} in $name";
					}
				}
			);
		}

		$this->assertSame( array(), $wrong );
	}

	public function test_the_parts_of_a_question_row_stand_close_together(): void {
		$wrong = array();
		foreach ( self::layouts() as $name => $markup ) {
			self::walk(
				parse_blocks( $markup ),
				static function ( array $block ) use ( $name, &$wrong ): void {
					if ( 'easyq/question-template' !== $block['blockName'] || 'core/columns' !== ( $block['innerBlocks'][0]['blockName'] ?? '' ) ) {
						return;
					}
					// Each column of a row of counts and title keeps the small gap of the theme.
					foreach ( $block['innerBlocks'][0]['innerBlocks'] as $column ) {
						$inner = 'core/column' === $column['blockName'] && 'core/group' === ( $column['innerBlocks'][0]['blockName'] ?? '' ) && 1 === count( $column['innerBlocks'] ) ? $column['innerBlocks'][0] : $column;
						if ( 'var:preset|spacing|20' !== ( $inner['attrs']['style']['spacing']['blockGap'] ?? null ) ) {
							$wrong[] = "a column of the rows in $name";
						}
						// The lines of tags and activity, which wrap, as close as the parts of the row.
						foreach ( $column['innerBlocks'] as $part ) {
							if ( 'core/group' === $part['blockName'] && $part !== $inner && 'var:preset|spacing|20' !== ( $part['attrs']['style']['spacing']['blockGap']['top'] ?? null ) ) {
								$wrong[] = "the lines of a row in $name";
							}
						}
					}
				}
			);
		}

		$this->assertSame( array(), $wrong );
	}

	public function test_titles_follow_the_hierarchy_of_the_page(): void {
		$wrong = array();
		foreach ( self::layouts() as $name => $markup ) {
			self::walk(
				parse_blocks( $markup ),
				static function ( array $block, string $size ) use ( $name, &$wrong ): void {
					$attributes = $block['attrs'];
					// A question in a list is a link, set in the medium size; the question of its
					// page is the heading of the page in the size of the theme, as core's Title
					// block in the single templates of the core themes.
					if ( 'easyq/post-title' === $block['blockName'] ) {
						$linked = true === ( $attributes['isLink'] ?? false );
						if ( $linked ? 'medium' !== $size : ( 1 !== ( $attributes['level'] ?? 2 ) || '' !== $size ) ) {
							$wrong[] = "post-title in $name";
						}
					}
					if ( 'easyq/page-title' === $block['blockName'] && '' !== $size ) {
						$wrong[] = "page-title in $name";
					}
				}
			);
		}

		$this->assertSame( array(), $wrong );
	}
}
