<?php
/**
 * Tests for text from HTML with numeric entities and for fragments of block words that others build.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use EasyQ\Util\Text;
use PHPUnit\Framework\TestCase;

/**
 * @covers \EasyQ\Util\Text
 */
final class Text_Fragments_Test extends TestCase {

	public function test_the_entities_of_markup_become_their_characters_in_text(): void {
		$this->assertSame(
			'"5 < 6" & \'7 > 6\' and a space',
			Text::content_to_text( '<p>&#34;5 &#60; 6&#34; &#38; &#39;7 &#62; 6&#39;&nbsp;and a  space</p>', 'html' )
		);
		$this->assertSame( '"a" & <b>', Text::content_to_text( '<p>&quot;a&quot; &amp; &lt;b&gt;</p>', 'html' ) );
		// Text that is no HTML is left as typed.
		$this->assertSame( '&#34;a&#34; &amp; b', Text::content_to_text( '&#34;a&#34; &amp; b', '' ) );
	}

	public function test_a_long_fragment_is_not_split_at_an_escaped_bar(): void {
		$limit = ( new \ReflectionClassConstant( Text::class, 'MAX_REGEX_PART' ) )->getValue();
		$this->assertIsInt( $limit );

		// A fragment as block_words_to_regex() builds none: a word with an escaped bar. The word
		// before it is as long as a part may be, less twenty bytes, so a split at the escaped bar
		// would end the first part with the backslash.
		$escaped  = '(?<= )left\\|right(?= )';
		$long     = str_repeat( 'a', $limit - 20 - strlen( '(?<= )(?= )' ) );
		$fragment = '(?<= )' . $long . '(?= )|' . $escaped . '|(?<= )last(?= )';
		$this->assertGreaterThan( $limit, strlen( $fragment ) );
		$this->assertLessThanOrEqual( $limit, strlen( '(?<= )' . $long . '(?= )|(?<= )left\\' ) );

		$text = 'the last word, left or right, and ' . $long;

		// The words of every part are found, and PCRE has no part to complain about.
		$this->assertSame(
			array(
				4  => 4,
				34 => strlen( $long ),
			),
			Text::block_words_match_all( $text, $fragment )
		);
		$this->assertSame( 'the **** word, left or right, and ' . str_repeat( '*', strlen( $long ) ), Text::block_words_replace( $text, $fragment ) );
		$this->assertSame( PREG_NO_ERROR, preg_last_error() );
	}
}
