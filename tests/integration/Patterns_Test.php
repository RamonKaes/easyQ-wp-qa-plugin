<?php
/**
 * Tests for the block patterns.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Patterns;
use WP_Block_Pattern_Categories_Registry;
use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;

/**
 * @covers \EasyQ\Blocks\Patterns
 * @covers \EasyQ\Blocks\Layouts
 */
final class Patterns_Test extends Test_Case {

	public function test_registers_the_category_and_the_patterns(): void {
		$this->assertTrue( WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( Patterns::CATEGORY ) );

		$registry = WP_Block_Patterns_Registry::get_instance();
		foreach ( array( 'home', 'question-page', 'profile', 'navigation', 'recent-questions', 'top-users' ) as $name ) {
			$this->assertTrue( $registry->is_registered( 'easyq/' . $name ), $name );
			$this->assertContains( Patterns::CATEGORY, $registry->get_registered( 'easyq/' . $name )['categories'] ?? array(), $name );
		}
	}

	/**
	 * The pattern "Q&A navigation" is a navigation of core with the Q&A pages every visitor can
	 * open, each the link variation the Navigation Link block offers, so its address follows the
	 * settings and the current page is marked.
	 */
	public function test_the_navigation_links_the_pages_every_visitor_can_open(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'easyq/navigation' );
		$blocks  = parse_blocks( (string) ( $pattern['content'] ?? '' ) );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/navigation', $blocks[0]['blockName'] );
		$this->assertTrue( $pattern['inserter'] ?? true );

		$links = array_values( array_filter( $blocks[0]['innerBlocks'], static fn ( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertSame( Patterns::NAVIGATION_ROUTES, array_column( array_column( $links, 'attrs' ), 'type' ) );
		$this->assertGreaterThanOrEqual( 5, count( $links ) );
		$variations = array_column( array_column( WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation-link' )->get_variations(), 'attributes' ), null, 'type' );
		foreach ( $links as $link ) {
			$this->assertSame( 'core/navigation-link', $link['blockName'] );
			// Exactly the attributes of the variation.
			$this->assertEquals( $variations[ $link['attrs']['type'] ] ?? null, $link['attrs'], $link['attrs']['type'] );
		}
		// No page that needs an account, and none a visitor may be kept from by a setting of its own.
		$this->assertSame( array(), array_intersect( Patterns::NAVIGATION_ROUTES, array( 'favorites', 'updates', 'messages', 'account' ) ) );

		// Rendered, a link takes the address of today and marks the current page.
		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'tags' ) );
		$html = do_blocks( (string) $pattern['content'] );
		$this->assertStringContainsString( 'href="' . esc_url( \EasyQ\Frontend\Routes::url( 'ask' ) ) . '"', $html );
		$this->assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
	}

	public function test_offers_page_layouts_for_their_templates(): void {
		$registry = WP_Block_Patterns_Registry::get_instance();

		$this->assertSame( array( 'easyq-home' ), $registry->get_registered( 'easyq/home' )['templateTypes'] ?? null );
		$this->assertSame( array( 'easyq-question' ), $registry->get_registered( 'easyq/question-page' )['templateTypes'] ?? null );
		$this->assertFalse( $registry->get_registered( 'easyq/question-page' )['inserter'] ?? true, 'The question page only works in its template.' );
		$this->assertFalse( $registry->get_registered( 'easyq/profile' )['inserter'] ?? true, 'The profile only works in its template.' );
		$this->assertTrue( $registry->get_registered( 'easyq/recent-questions' )['inserter'] ?? true );
	}

	public function test_patterns_consist_of_registered_blocks(): void {
		foreach ( ( new Patterns() )->definitions() as $name => $pattern ) {
			$names = array();
			$walk  = static function ( array $blocks ) use ( &$walk, &$names ): void {
				foreach ( $blocks as $block ) {
					if ( null !== $block['blockName'] ) {
						$names[] = $block['blockName'];
					}
					$walk( $block['innerBlocks'] );
				}
			};
			$walk( parse_blocks( $pattern['content'] ) );

			$this->assertNotSame( array(), $names, $name );
			foreach ( array_unique( $names ) as $block_name ) {
				$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( $block_name ), "$name uses $block_name" );
			}
		}
	}

	public function test_compact_lists_show_recent_questions_and_top_users(): void {
		$author = $this->user();
		$this->ask( $author, 'Question for the compact list' );

		$questions = do_blocks( ( new Patterns() )->definitions()['recent-questions']['content'] );
		$users     = do_blocks( ( new Patterns() )->definitions()['top-users']['content'] );

		$this->assertStringContainsString( 'Recent questions', $questions );
		$this->assertStringContainsString( 'Question for the compact list', $questions );
		$this->assertStringContainsString( 'Top users', $users );
		$this->assertStringContainsString( (string) get_userdata( (int) $author->user_id )?->display_name, $users );
	}

	public function test_sidebar_lists_get_their_id_from_the_editor(): void {
		// A fixed ID would be shared by every copy of the pattern, so the lists would page together.
		foreach ( array( 'recent-questions', 'top-users' ) as $name ) {
			$content = ( new Patterns() )->definitions()[ $name ]['content'];
			$this->assertStringNotContainsString( '"queryId"', $content, $name );
		}
	}
}
