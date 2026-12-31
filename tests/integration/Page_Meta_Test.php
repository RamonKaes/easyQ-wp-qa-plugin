<?php
/**
 * Tests for page meta data and view counting.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Lists;
use EasyQ\Frontend\Page_Meta;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\URLs;
use EasyQ\Services;

/**
 * @covers \EasyQ\Frontend\Page_Meta
 * @covers \EasyQ\Frontend\Templates
 */
final class Page_Meta_Test extends Test_Case {

	public function tear_down(): void {
		Block_Context::router()->set_current( null );
		parent::tear_down();
	}

	public function test_pages_that_open_a_form_are_not_indexed_as_in_core(): void {
		$question = $this->ask( $this->user() );
		$meta     = new Page_Meta( Block_Context::router() );
		update_option( 'blog_public', '1' );

		$this->go_to( URLs::question( $question ) );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		$this->assertArrayNotHasKey( 'noindex', $meta->robots( array() ) );

		// Like `?replytocom=`: noindex, but links are followed on a public site.
		foreach ( array( 'easyq_close', 'easyq_hide', 'easyq_edit' ) as $var ) {
			$this->go_to( add_query_arg( $var, $question->id, URLs::question( $question ) ) );
			Block_Context::router()->set_current( new Route( 'question', $question ) );
			$this->assertSame( wp_robots_no_robots( array() ), $meta->robots( array() ), $var );
		}
		$this->assertSame(
			array(
				'noindex' => true,
				'follow'  => true,
			),
			wp_robots_no_robots( array() )
		);
	}

	public function test_sets_titles_and_robots(): void {
		$meta = new Page_Meta( Block_Context::router() );
		Block_Context::router()->set_current( new Route( 'search' ) );

		$this->assertSame( 'Search', $meta->title( array( 'title' => 'x' ) )['title'] );
		$this->assertTrue( $meta->robots( array() )['noindex'] );

		Block_Context::router()->set_current( null );
		$this->assertSame( array( 'title' => 'x' ), $meta->title( array( 'title' => 'x' ) ) );
	}

	public function test_describes_questions_as_qa_pages(): void {
		$asker    = $this->user();
		$question = $this->ask( $asker, 'Structured data question' );
		$accepted = $this->answer( $this->user(), $question, 'The accepted answer text.' );
		$this->answer( $this->user(), $question, 'Another suggested answer.' );
		Services::post_service()->select_answer( $asker, $question, $accepted->id );

		$data = ( new Page_Meta( Block_Context::router() ) )->structured_data( $this->post( $question->id ) );

		$this->assertSame( 'QAPage', $data['@type'] );
		$this->assertSame( 'Structured data question', $data['mainEntity']['name'] );
		$this->assertSame( 2, $data['mainEntity']['answerCount'] );
		$this->assertStringContainsString( 'accepted answer', $data['mainEntity']['acceptedAnswer']['text'] );
		$this->assertCount( 1, $data['mainEntity']['suggestedAnswer'] );
	}

	public function test_prints_canonical_address_and_structured_data(): void {
		$question = $this->ask( $this->user() );
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		ob_start();
		( new Page_Meta( Block_Context::router() ) )->head();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'rel="canonical"', $html );
		$this->assertStringContainsString( 'application/ld+json', $html );

		// SEO plugins print their own; the filter leaves them to them.
		add_filter( 'easyq_print_seo_meta', '__return_false' );
		ob_start();
		( new Page_Meta( Block_Context::router() ) )->head();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	/**
	 * The constants of the SEO plugins whose canonical address and structured data easyQ leaves to them.
	 *
	 * @return array<string, array{string}>
	 */
	public static function provide_seo_plugins(): array {
		return array(
			'Yoast SEO' => array( 'WPSEO_VERSION' ),
			'Rank Math' => array( 'RANK_MATH_VERSION' ),
		);
	}

	/**
	 * A constant cannot be undefined again, so each runs in a process of its own.
	 *
	 * @dataProvider provide_seo_plugins
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $constant Constant the SEO plugin defines.
	 */
	public function test_an_active_seo_plugin_prints_the_canonical_address_and_the_structured_data_itself( string $constant ): void {
		// F-495: the default of `easyq_print_seo_meta` follows the two plugins; no test defined their constants.
		$question = $this->ask( $this->user() );
		Block_Context::router()->set_current( new Route( 'question', $question ) );
		define( $constant, '99.0' );

		$default = null;
		$read    = static function ( $value ) use ( &$default ) {
			$default = $value;
			return $value;
		};
		add_filter( 'easyq_print_seo_meta', $read );
		ob_start();
		( new Page_Meta( Block_Context::router() ) )->head();
		$this->assertSame( '', (string) ob_get_clean(), "With $constant easyQ prints nothing." );
		$this->assertFalse( $default );
		remove_filter( 'easyq_print_seo_meta', $read );

		// A site that wants them anyway asks the filter.
		add_filter( 'easyq_print_seo_meta', '__return_true' );
		ob_start();
		( new Page_Meta( Block_Context::router() ) )->head();
		$this->assertStringContainsString( 'rel="canonical"', (string) ob_get_clean() );
		remove_filter( 'easyq_print_seo_meta', '__return_true' );
		Block_Context::router()->set_current( null );
	}

	public function test_keeps_the_account_page_out_of_search_engines(): void {
		$meta = new Page_Meta( Block_Context::router() );

		Block_Context::router()->set_current( new Route( 'account' ) );
		$this->assertTrue( $meta->robots( array() )['noindex'] );

		Block_Context::router()->set_current( new Route( 'users' ) );
		$this->assertArrayNotHasKey( 'noindex', $meta->robots( array() ) );
	}

	public function test_keeps_empty_lists_out_of_search_engines(): void {
		$meta = new Page_Meta( Block_Context::router() );
		Block_Context::router()->set_current( new Route( 'unanswered' ) );

		Lists::store( '1', array(), 0, 1, 20, Lists::MAIN_PAGE_VAR );
		$this->assertTrue( $meta->robots( array() )['noindex'] );

		Lists::reset();
		Lists::store( '1', array( 5 ), 1, 1, 20, Lists::MAIN_PAGE_VAR );
		Lists::store( '2', array(), 0, 1, 20, 'easyq_answers' );
		$this->assertArrayNotHasKey( 'noindex', $meta->robots( array() ), 'Only the main list counts.' );

		Lists::reset();
	}

	public function test_prints_the_canonical_address_of_profile_sections(): void {
		$user = get_userdata( (int) $this->user()->user_id );
		$this->assertInstanceOf( \WP_User::class, $user );
		Block_Context::router()->set_current( new Route( 'user', $user, 'answers' ) );

		ob_start();
		( new Page_Meta( Block_Context::router() ) )->head();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( sprintf( '<link rel="canonical" href="%s" />', esc_url( URLs::user( $user, 'answers' ) ) ), $html );
		$this->assertStringNotContainsString( 'application/ld+json', $html );
	}

	public function test_registers_block_templates(): void {
		$this->assertNotNull( get_block_template( 'easyq//easyq-question' ) );
		$this->assertNotNull( get_block_template( 'easyq//easyq-home' ) );
		$this->assertNotNull( get_block_template( 'easyq//easyq-user' ) );
		$this->assertNotNull( get_block_template( 'easyq//easyq-account' ) );
	}

	/**
	 * The Site Editor names the author of the templates with `get_plugin_data()`, which runs the
	 * name through `wp_kses()`; an `&` comes back as `&amp;` and the editor escapes it once more.
	 */
	public function test_plugin_name_survives_the_sanitizing_of_core(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$file   = dirname( __DIR__, 2 ) . '/easyq.php';
		$header = get_file_data( $file, array( 'Name' => 'Plugin Name' ) )['Name'];

		$this->assertSame( 'easyQ Questions and Answers', $header );
		$this->assertSame( $header, get_plugin_data( $file, false, false )['Name'] );
		$this->assertSame( $header, get_plugin_data( $file )['Name'] );
	}
}
