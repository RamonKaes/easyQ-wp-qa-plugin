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
		'easyq/unsubscribe'       => 'core/post-comments-form',
		'easyq/account'           => 'core/post-comments-form',
		'easyq/page-title'        => 'core/query-title',
		'easyq/categories'        => 'core/categories',
		'easyq/tags'              => 'core/tag-cloud',
		'easyq/tag-cloud'         => 'core/tag-cloud',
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
	 * Blocks without a counterpart in core (`docs/core-counterparts.md` says why) and the core
	 * block of their shape whose design tools they offer: a line of text as core's Date block,
	 * a list or a box as core's Archives block (F-407).
	 */
	private const MODELS = array(
		'easyq/post-activity'   => 'core/post-date',
		'easyq/post-extra'      => 'core/post-date',
		'easyq/post-status'     => 'core/post-date',
		'easyq/post-view-count' => 'core/post-date',
		'easyq/user-points'     => 'core/post-date',
		'easyq/user-title'      => 'core/post-date',
		'easyq/activity-count'  => 'core/archives',
		'easyq/user-stats'      => 'core/archives',
		'easyq/user-fields'     => 'core/archives',
		'easyq/sort-navigation' => 'core/archives',
		'easyq/user-navigation' => 'core/archives',
		'easyq/notices'         => 'core/archives',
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
	 * Attributes of the counterpart an easyQ block has under its own name (F-432).
	 */
	private const RENAMED_ATTRIBUTES = array(
		'easyq/post-excerpt'      => array( 'excerptLength' => 'length' ),
		'easyq/query-pagination'  => array( 'paginationArrow' => 'arrow' ),
		'easyq/categories'        => array( 'showPostCounts' => 'showCounts' ),
		'easyq/tags'              => array(
			'numberOfTags'  => 'perPage',
			'showTagCounts' => 'showCounts',
		),
		'easyq/user-avatar'       => array( 'size' => 'avatarSize' ),
		'easyq/related-questions' => array( 'postsToShow' => 'count' ),
	);

	/**
	 * Attributes of the counterpart an easyQ block leaves out, with the reason (F-432).
	 */
	private const OMITTED_ATTRIBUTES = array(
		'easyq/post-title'        => array(
			'placeholder' => 'The text the editor shows in an empty title; a question always has its title, and answers have none.',
		),
		'easyq/post-date'         => array(
			'datetime' => 'The date of core\'s block can be bound to any source; the date of a post is the date it was written.',
		),
		'easyq/post-tags'         => array(
			'term' => 'The taxonomy core\'s Post Terms shows; tags of questions are no taxonomy.',
		),
		'easyq/post-category'     => array(
			'term'      => 'The taxonomy core\'s Post Terms shows; categories of questions are no taxonomy.',
			'separator' => 'A question has one category.',
		),
		'easyq/question-query'    => array(
			'namespace' => 'Names the variation of a plugin built on core\'s Query block; easyQ has its own blocks.',
		),
		'easyq/user-query'        => array(
			'namespace' => 'Names the variation of a plugin built on core\'s Query block; easyQ has its own blocks.',
		),
		'easyq/search'            => array(
			'query' => 'The arguments of the Query Loop core\'s Search block sits in; easyQ searches questions.',
		),
		'easyq/ask-box'           => array(
			'query'   => 'The arguments of the Query Loop core\'s Search block sits in; the box starts a question.',
			'tagName' => 'Chooses between the search landmark and a search form; the box starts a question, which is no search, so it stays a form.',
		),
		'easyq/answer-list'       => array(
			'legacy' => 'Marks the old Post Comments block core converts; easyQ has no old block.',
		),
		'easyq/comment-list'      => array(
			'legacy' => 'Marks the old Post Comments block core converts; easyQ has no old block.',
		),
		'easyq/messages'          => array(
			'legacy' => 'Marks the old Post Comments block core converts; easyQ has no old block.',
		),
		'easyq/user-wall'         => array(
			'legacy' => 'Marks the old Post Comments block core converts; easyQ has no old block.',
		),
		'easyq/page-title'        => array(
			'type' => 'Core\'s Query Title is one block for archives, search and post types; this one titles every Q&A page by its route.',
		),
		'easyq/categories'        => array(
			'taxonomy' => 'Core\'s Categories lists any taxonomy; this block lists the categories of questions.',
		),
		'easyq/tags'              => array(
			'taxonomy'         => 'Core\'s Tag Cloud shows any taxonomy; this block lists the tags of questions.',
			'smallestFontSize' => 'A list of tags with their counts, as the tags page of Question2Answer; the cloud is easyq/tag-cloud.',
			'largestFontSize'  => 'A list of tags with their counts, as the tags page of Question2Answer; the cloud is easyq/tag-cloud.',
		),
		'easyq/tag-cloud'         => array(
			'taxonomy' => 'Core\'s Tag Cloud shows any taxonomy; this block shows the tags of questions.',
		),
		'easyq/user-avatar'       => array(
			'userId' => 'The user comes from the context of easyq/user, which chooses one.',
		),
		'easyq/breadcrumbs'       => array(
			'prefersTaxonomy' => 'Core chooses between the parent pages and the terms of a post; a question has only the path of its category.',
		),
		'easyq/related-questions' => array(
			'categories'              => 'Related questions are those with shared words, tags and category, as in Question2Answer, not a chosen category.',
			'selectedAuthor'          => 'Related questions are those with shared words, tags and category, as in Question2Answer, not a chosen author.',
			'order'                   => 'Related questions are ordered by how closely they relate, as in Question2Answer.',
			'orderBy'                 => 'Related questions are ordered by how closely they relate, as in Question2Answer.',
			'displayFeaturedImage'    => 'Questions have no featured image.',
			'featuredImageAlign'      => 'Questions have no featured image.',
			'featuredImageSizeSlug'   => 'Questions have no featured image.',
			'featuredImageSizeWidth'  => 'Questions have no featured image.',
			'featuredImageSizeHeight' => 'Questions have no featured image.',
			'addLinkToFeaturedImage'  => 'Questions have no featured image.',
		),
	);

	/**
	 * Attributes of the counterpart an easyQ block still lacks, with the finding that is open
	 * for them: no reason to leave them out, only work not done yet.
	 */
	private const OPEN_ATTRIBUTES = array();

	/**
	 * Attributes the counterparts had in WordPress 6.7 and core itself replaced before 7.0, with
	 * what took their place (F-480). They count only while the running core is older than 7.0;
	 * from then on `test_every_listed_attribute_is_one_core_has_and_the_block_lacks` holds that
	 * core no longer has them.
	 */
	private const SUPERSEDED_ATTRIBUTES = array(
		'core/post-title'         => array( 'textAlign' => 'The support typography.textAlign, which the easyQ block offers (6.7 applies it, wp-includes/block-supports/typography.php).' ),
		'core/post-date'          => array(
			'textAlign'   => 'The support typography.textAlign, which the easyQ block offers.',
			'displayType' => 'The binding of the date to the modified date; the easyQ block has showModified.',
		),
		'core/post-excerpt'       => array( 'textAlign' => 'The support typography.textAlign, which the easyQ block offers.' ),
		'core/post-terms'         => array( 'textAlign' => 'The support typography.textAlign, which the easyQ block offers.' ),
		'core/post-comments-form' => array( 'textAlign' => 'The support typography.textAlign, which the easyQ block offers.' ),
		'core/query-title'        => array( 'textAlign' => 'The support typography.textAlign, which the easyQ block offers.' ),
		'core/post-author-name'   => array( 'textAlign' => 'The support typography.textAlign, which the easyQ block offers.' ),
		'core/search'             => array( 'isSearchFieldHidden' => 'The state of the view of core\'s block (isSearchInputVisible), which the easyQ block prints with buttonPosition button-only.' ),
		'core/latest-posts'       => array(
			'postLayout' => 'The layout support of the grid view, which OMITTED leaves out of easyq/related-questions.',
			'columns'    => 'The layout support of the grid view, which OMITTED leaves out of easyq/related-questions.',
		),
		'core/group'              => array( 'allowedBlocks' => 'The support allowedBlocks, a key of the editor the tools leave out (INTERNAL).' ),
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

	public function test_a_block_without_a_counterpart_offers_the_design_tools_of_a_core_block_of_its_shape(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$own      = array_values( array_filter( array_keys( $registry->get_all_registered() ), static fn ( string $name ): bool => str_starts_with( $name, 'easyq/' ) ) );
		sort( $own );
		$listed = array_merge( array_keys( self::COUNTERPARTS ), array_keys( self::MODELS ) );
		sort( $listed );
		$this->assertSame( $own, $listed, 'Every block has a counterpart or a model, and none has both.' );

		$missing = array();
		foreach ( self::MODELS as $name => $model ) {
			$core = $registry->get_registered( $model );
			$this->assertNotNull( $core, $model );
			$block = $registry->get_registered( $name );
			$this->assertNotNull( $block, $name );
			foreach ( array_diff( self::tools( $core->supports ), self::tools( $block->supports ) ) as $tool ) {
				$missing[] = "$name lacks $tool of $model";
			}
			// A list or a box also casts a shadow, as the other lists of the plugin do.
			if ( 'core/archives' === $model ) {
				$this->assertContains( 'shadow', self::tools( $block->supports ), $name );
			}
		}
		$this->assertSame( array(), $missing );

		// The tools reach the page: the wrapper carries them.
		$this->ask( $this->user() );
		$markup = do_blocks( '<!-- wp:easyq/activity-count {"align":"wide","style":{"dimensions":{"minHeight":"7rem"},"shadow":"var:preset|shadow|natural","background":{"backgroundImage":{"url":"https://example.org/a.png"}}}} /-->' );
		$this->assertMatchesRegularExpression( '/^<ul(?=[^>]* class="[^"]*alignwide)(?=[^>]* style="[^"]*min-height:\s?7rem)(?=[^>]* style="[^"]*box-shadow)(?=[^>]* style="[^"]*background-image)/', $markup );
	}

	/**
	 * A support that skips serialization leaves the style to the render of the block
	 * (wp-includes/block-supports/shadow.php, `wp_should_skip_block_supports_serialization()`),
	 * as core's Search and Avatar blocks print the shadow on an inner element. A block that takes
	 * the flag over and prints nothing offers a control without effect (F-383).
	 */
	public function test_a_block_that_skips_the_serialization_of_a_support_prints_it_itself(): void {
		$author   = $this->user();
		$question = $this->ask( $author );
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'question', $question ) );

		$skipping = array();
		foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( ! str_starts_with( $name, 'easyq/' ) ) {
				continue;
			}
			foreach ( (array) $type->supports as $support => $value ) {
				if ( is_array( $value ) && ! empty( $value['__experimentalSkipSerialization'] ) ) {
					$skipping[ $name ][] = $support;
				}
			}
		}
		$this->assertSame(
			array(
				// The other supports of the two: Block_Settings_Test::test_search_fields_are_the_search_block_of_core_in_attributes_and_design.
				'easyq/ask-box'     => array( '__experimentalBorder', 'background', 'color', 'dimensions', 'shadow', 'typography' ),
				'easyq/search'      => array( '__experimentalBorder', 'background', 'color', 'dimensions', 'shadow', 'typography' ),
				'easyq/user-avatar' => array( 'shadow' ),
			),
			$this->sorted(
				array_map(
					static function ( array $supports ): array {
						sort( $supports );

						return $supports;
					},
					$skipping
				)
			),
			'A new support that skips serialization needs its style printed by the render, and its case here.'
		);

		$variants = array( array(), array( 'buttonPosition' => 'button-inside' ), array( 'buttonPosition' => 'no-button' ) );
		foreach ( array_keys( $skipping ) as $name ) {
			foreach ( $variants as $variant ) {
				$markup = ( new \WP_Block(
					array(
						'blockName'    => $name,
						'attrs'        => $variant + array( 'style' => array( 'shadow' => 'var:preset|shadow|natural' ) ),
						'innerBlocks'  => array(),
						'innerHTML'    => '',
						'innerContent' => array(),
					),
					array( 'easyq/userId' => (int) $author->user_id )
				) )->render();
				$this->assertStringContainsString( 'box-shadow:var(--wp--preset--shadow--natural)', $markup, "$name prints its shadow" );
				if ( 'easyq/user-avatar' === $name ) {
					// On the image, as core's Avatar block (wp-includes/blocks/avatar.php).
					$this->assertMatchesRegularExpression( '/<img[^>]* style="box-shadow/', $markup );
				}
				$without = ( new \WP_Block(
					array(
						'blockName'    => $name,
						'attrs'        => $variant,
						'innerBlocks'  => array(),
						'innerHTML'    => '',
						'innerContent' => array(),
					),
					array( 'easyq/userId' => (int) $author->user_id )
				) )->render();
				$this->assertStringNotContainsString( 'box-shadow', $without, "$name prints no shadow without one" );
			}
		}

		// Where core's Search block puts it: on the wrapper of a button inside, otherwise on field and button.
		$inside = do_blocks( '<!-- wp:easyq/search {"buttonPosition":"button-inside","style":{"shadow":"var:preset|shadow|natural"}} /-->' );
		$this->assertSame( 1, substr_count( $inside, 'box-shadow' ) );
		$this->assertMatchesRegularExpression( '/class="wp-block-search__inside-wrapper" style="box-shadow/', $inside );
		$outside = do_blocks( '<!-- wp:easyq/search {"style":{"shadow":"var:preset|shadow|natural"}} /-->' );
		$this->assertSame( 2, substr_count( $outside, 'box-shadow' ) );
		$this->assertMatchesRegularExpression( '/<input class="wp-block-search__input"[^>]* style="[^"]*box-shadow/', $outside );
		$this->assertMatchesRegularExpression( '/<button type="submit"[^>]* style="[^"]*box-shadow/', $outside );
	}

	/**
	 * Sorts a map by key.
	 *
	 * @param array<string, list<string>> $map Map.
	 * @return array<string, list<string>>
	 */
	private function sorted( array $map ): array {
		ksort( $map );

		return $map;
	}

	/**
	 * An attribute that core marks as content of its block (`"role": "content"`, which the
	 * editor reads for content-only editing) is content in the easyQ block of the same
	 * attribute too (F-386).
	 */
	public function test_an_attribute_core_marks_as_content_is_content_here_too(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$missing  = array();
		$compared = 0;
		foreach ( self::COUNTERPARTS as $name => $core_name ) {
			$own  = $registry->get_registered( $name );
			$core = $registry->get_registered( $core_name );
			$this->assertNotNull( $own, $name );
			// Core has some counterparts only in later versions, e.g. core/breadcrumbs from 7.0 (F-480).
			if ( null === $core && version_compare( get_bloginfo( 'version' ), '7.0', '<' ) ) {
				continue;
			}
			$this->assertNotNull( $core, $core_name );
			foreach ( (array) $core->attributes as $attribute => $schema ) {
				if ( 'content' !== ( $schema['role'] ?? null ) || ! isset( $own->attributes[ $attribute ] ) ) {
					continue;
				}
				++$compared;
				if ( 'content' !== ( $own->attributes[ $attribute ]['role'] ?? null ) ) {
					$missing[] = "$name: $attribute";
				}
			}
		}

		$this->assertGreaterThan( 5, $compared );
		$this->assertSame( array(), $missing );
	}

	/**
	 * Every option of the counterpart is an option of the easyQ block, under its name or the
	 * one RENAMED_ATTRIBUTES gives, unless OMITTED_ATTRIBUTES says why not or OPEN_ATTRIBUTES
	 * names the open finding (F-432: the supports were compared, the attributes not).
	 */
	public function test_each_block_has_the_options_of_its_core_counterpart(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$missing  = array();
		$compared = 0;
		$older    = version_compare( get_bloginfo( 'version' ), '7.0', '<' );
		foreach ( self::COUNTERPARTS as $name => $counterpart ) {
			$block = $registry->get_registered( $name );
			$this->assertNotNull( $block, $name );
			$core = $registry->get_registered( $counterpart );
			if ( null === $core ) {
				continue;
			}
			foreach ( array_keys( (array) $core->attributes ) as $attribute ) {
				// An attribute core replaced before 7.0 is no option of the newest WordPress (F-480).
				if ( $older && isset( self::SUPERSEDED_ATTRIBUTES[ $counterpart ][ $attribute ] ) ) {
					if ( 'textAlign' === $attribute ) {
						$this->assertContains( 'typography.textAlign', self::tools( $block->supports ), "$name aligns its text as core does from 7.0" );
					}
					continue;
				}
				++$compared;
				$own = self::RENAMED_ATTRIBUTES[ $name ][ $attribute ] ?? $attribute;
				// A support left out in OMITTED takes its attribute with it (`layout`, `ariaLabel`).
				if ( isset( $block->attributes[ $own ] ) || isset( self::OMITTED[ $name ][ $attribute ] ) || isset( self::OMITTED_ATTRIBUTES[ $name ][ $attribute ] ) || isset( self::OPEN_ATTRIBUTES[ $name ][ $attribute ] ) ) {
					continue;
				}
				$missing[] = "$name lacks $attribute of $counterpart";
			}
		}

		$this->assertGreaterThan( 100, $compared );
		$this->assertSame( array(), $missing );
	}

	public function test_every_listed_attribute_is_one_core_has_and_the_block_lacks(): void {
		// Older versions have fewer attributes; the lists hold for the newest WordPress.
		if ( version_compare( get_bloginfo( 'version' ), '7.0', '<' ) ) {
			$this->markTestSkipped( 'The lists name the attributes of WordPress 7.0 and later.' );
		}
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( array( self::OMITTED_ATTRIBUTES, self::OPEN_ATTRIBUTES ) as $list ) {
			foreach ( $list as $name => $attributes ) {
				$block = $registry->get_registered( $name );
				$core  = $registry->get_registered( self::COUNTERPARTS[ $name ] );
				$this->assertNotNull( $block, $name );
				$this->assertNotNull( $core, $name );
				foreach ( array_keys( $attributes ) as $attribute ) {
					$this->assertArrayHasKey( $attribute, (array) $core->attributes, "$name lists $attribute, which core does not have" );
					if ( ! isset( self::RENAMED_ATTRIBUTES[ $name ][ $attribute ] ) ) {
						$this->assertArrayNotHasKey( $attribute, (array) $block->attributes, "$name lists $attribute, which it has" );
					}
				}
			}
		}
		foreach ( self::SUPERSEDED_ATTRIBUTES as $counterpart => $attributes ) {
			$this->assertContains( $counterpart, self::COUNTERPARTS );
			$core = $registry->get_registered( $counterpart );
			$this->assertNotNull( $core, $counterpart );
			foreach ( array_keys( $attributes ) as $attribute ) {
				$this->assertArrayNotHasKey( $attribute, (array) $core->attributes, "$counterpart still has $attribute" );
			}
		}
		foreach ( self::RENAMED_ATTRIBUTES as $name => $names ) {
			$block = $registry->get_registered( $name );
			$this->assertNotNull( $block, $name );
			foreach ( $names as $attribute => $own ) {
				$this->assertArrayHasKey( $own, (array) $block->attributes, "$name has no $own for $attribute" );
			}
		}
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
