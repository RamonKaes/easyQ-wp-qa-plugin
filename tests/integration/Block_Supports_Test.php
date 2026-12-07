<?php
/**
 * Tests that the blocks offer the design tools of their core counterparts.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

/**
 * Site owners style easyQ blocks with the tools they know from core blocks (F-326): every block
 * support of the nearest core block, read from the registry of the running WordPress, is a
 * support of the easyQ block as well, unless OMITTED names it with the reason.
 *
 * @coversNothing
 */
final class Block_Supports_Test extends Test_Case {

	/**
	 * The nearest core block of each easyQ block that has one.
	 */
	private const COUNTERPARTS = array(
		'easyq/post-title'        => 'core/post-title',
		'easyq/post-date'         => 'core/post-date',
		'easyq/post-author'       => 'core/post-author',
		'easyq/post-excerpt'      => 'core/post-excerpt',
		'easyq/post-content'      => 'core/post-content',
		'easyq/post-tags'         => 'core/post-terms',
		'easyq/post-category'     => 'core/post-terms',
		'easyq/question-query'    => 'core/query',
		'easyq/user-query'        => 'core/query',
		'easyq/question-template' => 'core/post-template',
		'easyq/user-template'     => 'core/post-template',
		'easyq/query-pagination'  => 'core/query-pagination',
		'easyq/query-no-results'  => 'core/query-no-results',
		'easyq/search'            => 'core/search',
		'easyq/ask-box'           => 'core/search',
		'easyq/answer-list'       => 'core/comments',
		'easyq/comment-list'      => 'core/comments',
		'easyq/messages'          => 'core/comments',
		'easyq/user-wall'         => 'core/comments',
		'easyq/answer-template'   => 'core/comment-template',
		'easyq/comment-template'  => 'core/comment-template',
		'easyq/answer-form'       => 'core/post-comments-form',
		'easyq/comment-form'      => 'core/post-comments-form',
		'easyq/ask-form'          => 'core/post-comments-form',
		'easyq/feedback-form'     => 'core/post-comments-form',
		'easyq/unsubscribe'       => 'core/post-comments-form',
		'easyq/account'           => 'core/post-comments-form',
		'easyq/page-title'        => 'core/query-title',
		'easyq/categories'        => 'core/categories',
		'easyq/tags'              => 'core/tag-cloud',
		'easyq/user-avatar'       => 'core/avatar',
		'easyq/user-name'         => 'core/post-author-name',
		'easyq/breadcrumbs'       => 'core/breadcrumbs',
		'easyq/related-questions' => 'core/latest-posts',
		'easyq/post-actions'      => 'core/buttons',
		'easyq/post-votes'        => 'core/buttons',
		'easyq/favorite-button'   => 'core/buttons',
		'easyq/question'          => 'core/group',
		'easyq/user'              => 'core/group',
		'easyq/post-answer-count' => 'core/post-comments-count',
	);

	/**
	 * Supports of the counterpart an easyQ block leaves out on purpose, with the reason.
	 */
	private const OMITTED = array(
		'easyq/question'          => array(
			'position.sticky' => 'A question with its answers is taller than the screen; core offers sticky groups for headers.',
			'ariaLabel'       => 'Core labels a group whose element is a landmark (tagName); the container is a div.',
		),
		'easyq/user'              => array(
			'position.sticky' => 'A profile is taller than the screen; core offers sticky groups for headers.',
			'ariaLabel'       => 'Core labels a group whose element is a landmark (tagName); the container is a div.',
		),
		'easyq/related-questions' => array(
			'layout'           => 'Core\'s Latest Posts uses its layout for its grid view (postLayout); the related questions are a list of links.',
			'spacing.blockGap' => 'The gap of core\'s Latest Posts belongs to its grid view, see layout.',
		),
		'easyq/favorite-button'   => array(
			'layout'           => 'A single button; core\'s Buttons block arranges several.',
			'spacing.blockGap' => 'A single button; core\'s Buttons block arranges several.',
		),
	);

	/**
	 * Keys of the supports that are no tool of the site owner: how core applies a support, not whether.
	 */
	private const INTERNAL = array(
		'__experimentalDefaultControls',
		'__experimentalSkipSerialization',
		'__experimentalSelector',
		'__experimentalDefault',
		'__experimentalExposeControlsToChildren',
		'__experimentalOnEnter',
		'__experimentalOnMerge',
		'__experimentalSettings',
		'__experimentalSlashInserter',
		'__unstablePasteTextInline',
		'__experimentalMetadata',
		'allowSizingOnChildren',
		'allowSwitching',
		'allowEditing',
		'allowInheriting',
		'allowJustification',
		'allowOrientation',
		'allowVerticalAlignment',
		'allowWrap',
		'allowCustomContentAndWideSize',
		'interactivity',
		'html',
		'inserter',
		'multiple',
		'reusable',
		'renaming',
		'lock',
		'splitting',
		'className',
		'customClassName',
		'anchor',
		'units',
		'visibility',
		'blockVisibility',
		'listView',
		'contentRole',
		'customCSS',
		'allowedBlocks',
	);

	/**
	 * Returns the supports a site owner can set, as paths such as `color.heading`.
	 *
	 * @param array<string, mixed> $supports Supports of a block type.
	 * @param string               $prefix   Path of the parent key.
	 * @return list<string>
	 */
	private static function tools( array $supports, string $prefix = '' ): array {
		$paths = array();
		foreach ( $supports as $key => $value ) {
			if ( in_array( $key, self::INTERNAL, true ) || false === $value || null === $value || array() === $value ) {
				continue;
			}
			if ( 'align' === $key ) {
				$values = true === $value ? array( 'left', 'center', 'right', 'wide', 'full' ) : (array) $value;
				foreach ( $values as $align ) {
					$paths[] = $prefix . 'align.' . $align;
				}
				continue;
			}
			// A layout is one tool; its keys are how the editor offers it.
			if ( is_array( $value ) && 'layout' !== $key && ! array_is_list( $value ) ) {
				$inner = self::tools( $value, $prefix . $key . '.' );
				// A group that turns all of its tools off, as core's Avatar does with color, offers none.
				$off   = array() === array_filter( $value, static fn ( $tool ): bool => false !== $tool );
				$paths = array_merge( $paths, array() === $inner && ! $off ? array( $prefix . $key ) : $inner );
				continue;
			}
			// Core up to 6.x declares duotone as color.__experimentalDuotone, its selector, and
			// copies it to filter.duotone on registration
			// (WP_Duotone::migrate_experimental_duotone_support_flag()): the same tool.
			$paths[] = 'color.' === $prefix && '__experimentalDuotone' === $key ? 'filter.duotone' : $prefix . $key;
		}

		return array_values( array_unique( $paths ) );
	}

	public function test_each_block_offers_the_design_tools_of_its_core_counterpart(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$missing  = array();
		foreach ( self::COUNTERPARTS as $name => $counterpart ) {
			$block = $registry->get_registered( $name );
			$this->assertNotNull( $block, $name );
			$core = $registry->get_registered( $counterpart );
			// Core has some counterparts only in later versions, e.g. core/breadcrumbs from 7.0.
			if ( null === $core ) {
				continue;
			}

			$own = self::tools( $block->supports );
			foreach ( array_diff( self::tools( $core->supports ), $own ) as $tool ) {
				if ( ! isset( self::OMITTED[ $name ][ $tool ] ) ) {
					$missing[] = "$name lacks $tool of $counterpart";
				}
			}
		}

		$this->assertSame( array(), $missing );
	}

	public function test_reads_the_duotone_of_older_cores_as_the_same_tool(): void {
		// core/avatar of WordPress 6.7 as registered: block.json and core's migrated flag.
		$avatar = array(
			'color'  => array(
				'text'                  => false,
				'background'            => false,
				'__experimentalDuotone' => 'img',
			),
			'filter' => array( 'duotone' => true ),
		);

		$this->assertSame( array( 'filter.duotone' ), self::tools( $avatar ) );
	}

	public function test_every_omitted_support_is_one_that_core_offers(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( self::OMITTED as $name => $tools ) {
			$core = $registry->get_registered( self::COUNTERPARTS[ $name ] );
			$this->assertNotNull( $core );
			foreach ( array_keys( $tools ) as $tool ) {
				// Older versions offer fewer supports; the list holds for the newest WordPress.
				if ( version_compare( get_bloginfo( 'version' ), '7.0', '<' ) ) {
					continue;
				}
				$this->assertContains( $tool, self::tools( $core->supports ), "$name omits $tool, which core does not offer" );
			}
		}
	}
}
