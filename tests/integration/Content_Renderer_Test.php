<?php
/**
 * Tests for the content output.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Posts\Content_Renderer;
use EasyQ\Posts\Post;
use EasyQ\Settings\Options;
use EasyQ\Util\IP;
use EasyQ\Util\Text;

/**
 * @covers \EasyQ\Posts\Content_Renderer
 */
final class Content_Renderer_Test extends Test_Case {

	public function test_escapes_plain_text_and_links_addresses(): void {
		$html = ( new Content_Renderer() )->html( "<b>bold</b>\n\nSee https://example.com", '' );

		$this->assertStringContainsString( '&lt;b&gt;bold&lt;/b&gt;', $html );
		$this->assertStringContainsString( '<a href="https://example.com" rel="nofollow ugc">', $html );
		$this->assertSame( 2, substr_count( $html, '<p>' ) );
	}

	public function test_links_to_the_site_itself_are_not_nofollow(): void {
		// As wp_rel_callback(): `nofollow` only for links away from the site (F-230).
		$internal = home_url( '/questions/1/' );
		$renderer = new Content_Renderer();

		$this->assertStringContainsString( '<a href="' . $internal . '" rel="ugc">', $renderer->html( 'See ' . $internal, '' ) );
		$this->assertStringContainsString( 'rel="ugc"', $renderer->html( '<a href="' . $internal . '">here</a>', 'html' ) );
		$this->assertStringContainsString( 'rel="nofollow ugc"', $renderer->html( '<a href="https://example.com/">there</a>', 'html' ) );
	}

	public function test_opens_links_in_new_windows_when_configured(): void {
		Options::update( 'viewing', array( 'links_in_new_window' => true ) );

		$this->assertStringContainsString( 'target="_blank"', ( new Content_Renderer() )->html( 'https://example.com', '' ) );

		Options::update( 'viewing', array( 'show_url_links' => false ) );
		$this->assertStringNotContainsString( '<a ', ( new Content_Renderer() )->html( 'https://example.com', '' ) );
	}

	public function test_filters_html(): void {
		$html = ( new Content_Renderer() )->html( '<p onclick="x()">Text<script>bad()</script></p>', 'html' );

		// The tags of comments have no paragraph: the text gets one on showing, as a comment of core.
		$this->assertSame( '<p>Text' . self::kept_script_text( 'bad()' ) . "</p>\n", $html );
		// From someone who may write unfiltered HTML, the post filter keeps the paragraph as written.
		$this->assertSame( '<p>Text' . self::kept_script_text( 'bad()' ) . '</p>', ( new Content_Renderer() )->html( '<p onclick="x()">Text<script>bad()</script></p>', 'html', Post::QUESTION, true ) );
	}

	public function test_censors_block_words_outside_of_tags(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn, class' ) );
		$renderer = new Content_Renderer();

		$this->assertSame( '<p class="x">**** it</p>', $renderer->html( '<p class="x">Darn it</p>', 'html', Post::QUESTION, true ) );
		$this->assertSame( 'A **** title', $renderer->text( 'A darn title' ) );
	}

	public function test_a_block_word_or_an_ip_rule_too_long_for_pcre_warns_of_nothing_and_the_others_still_block(): void {
		// Stored before the settings refused them (F-453): PCRE does not compile either one.
		$posting = array( 'block_bad_words' => str_repeat( 'ä*', 10000 ) . ' darn ' . str_repeat( '😀*', Text::MAX_BLOCK_WORD_LENGTH / 2 ) ) + Options::get_section( 'posting' );
		$spam    = array( 'block_ips_write' => str_repeat( '1*', 2500 ) . ', 192.0.2.7' ) + Options::get_section( 'spam' );
		add_filter( 'pre_option_' . Options::option_name( 'posting' ), static fn (): array => $posting );
		add_filter( 'pre_option_' . Options::option_name( 'spam' ), static fn (): array => $spam );

		// A warning fails the test; the other word, and the longest word the settings take, still censor.
		$renderer = new Content_Renderer();
		$this->assertSame( 'A **** title ' . str_repeat( '*', 50 ), $renderer->text( 'A darn title ' . str_repeat( '😀', 50 ) ) );
		$rules = Options::get_string( 'spam', 'block_ips_write' );
		$this->assertTrue( IP::is_blocked( '192.0.2.7', $rules ) );
		$this->assertFalse( IP::is_blocked( '111.111.111.111', $rules ) );
	}

	public function test_censors_block_words_where_lower_case_changes_the_byte_length(): void {
		Options::update( 'posting', array( 'block_bad_words' => 'darn' ) );
		$renderer = new Content_Renderer();

		// Turkish `İ` and `Ⱥ` get longer in lower case: the word is found, its neighbors stay.
		$this->assertSame( '<p>ȺȺȺȺ **** ok</p>', $renderer->html( '<p>ȺȺȺȺ darn ok</p>', 'html', Post::QUESTION, true ) );
		$this->assertSame( '<p>İİİ <b>****</b> ok</p>', $renderer->html( '<p>İİİ <b>darn</b> ok</p>', 'html', Post::QUESTION, true ) );
		$this->assertSame( "<p>İİİİİİ ****</p>\n", $renderer->html( 'İİİİİİ darn', '' ) );
		$this->assertSame( 'İstanbul ****', $renderer->text( 'İstanbul darn' ) );
	}

	public function test_the_largest_post_full_of_block_words_is_censored_in_time(): void {
		// Cell E × Volume: the cost grows with the square of the length, posts are limited.
		Options::update( 'posting', array( 'block_bad_words' => 'darn, heck*' ) );
		$renderer = new Content_Renderer();
		$limit    = \EasyQ\Posts\Post_Validator::MAX_CONTENT_LENGTH;
		$plain    = str_repeat( 'darn ', intdiv( $limit, 5 ) );
		$html     = str_repeat( '<b>da</b>rn heckle ', intdiv( $limit, 19 ) );
		$this->assertLessThanOrEqual( $limit, mb_strlen( $plain ) );
		$this->assertLessThanOrEqual( $limit, mb_strlen( $html ) );

		$start    = microtime( true );
		$censored = array( $renderer->html( $plain, '' ), $renderer->html( $html, 'html' ) );
		$seconds  = microtime( true ) - $start;

		$this->assertSame( intdiv( $limit, 5 ), substr_count( $censored[0], '****' ) );
		$this->assertStringNotContainsString( 'darn', $censored[0] );
		$this->assertSame( intdiv( $limit, 19 ), substr_count( $censored[1], '<b>**</b>** ******' ) );
		$this->assertLessThan( 2.0, $seconds, 'Censoring the largest post stays far below a request timeout.' );
	}

	public function test_a_link_without_an_address_gets_no_link_attributes(): void {
		$html = ( new Content_Renderer() )->html( '<p><a title="anchor">here</a> and <a href="https://example.com/">there</a></p>', 'html' );

		$this->assertStringContainsString( '<a title="anchor">here</a>', $html );
		$this->assertStringContainsString( 'rel="nofollow', $html );
	}
}
