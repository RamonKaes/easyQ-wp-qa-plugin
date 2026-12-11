<?php
/**
 * Text processing helpers.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Splits text into words, parses tags, extracts plain text and censors words.
 *
 * Ported from Question2Answer `qa-include/util/string.php` and the basic viewer.
 * The functions work on UTF-8 strings; the regular expressions match bytes, as
 * in Question2Answer, which is safe because all separators are ASCII.
 *
 * @since 1.0.0
 */
final class Text {

	/**
	 * Characters that separate words in the search index. `$ & - _ # % @` are not separators.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const INDEX_WORD_SEPARATOR = '[\n\r\t\ \!\"\\\'\(\)\*\+\,\.\/\:\;\<\=\>\?\[\\\\\]\^\`\{\|\}\~]';

	/**
	 * Characters that separate words in block word lists. `*` is a wildcard, not a separator.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const BLOCK_WORD_SEPARATOR = '[\n\r\t\ \!\"\\\'\(\)\+\,\.\/\:\;\<\=\>\?\[\\\\\]\^\`\{\|\}\~\$\&\-\_\#\%\@]';

	/**
	 * Longest block word in characters, wildcards included.
	 *
	 * PCRE refuses the expression of one word of about 20,000 characters ("regular expression
	 * is too large"); no word a site needs to block comes near the bound, which keeps the
	 * expression of each word far below `MAX_REGEX_PART`. The settings refuse a longer word.
	 *
	 * @since 1.1.0
	 *
	 * @var int
	 */
	public const MAX_BLOCK_WORD_LENGTH = 100;

	/**
	 * Largest part of an expression of block words, in bytes, that PCRE compiles with room to spare.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private const MAX_REGEX_PART = 8000;

	/**
	 * Thai, Chinese, Japanese and Korean ideographs in UTF-8; each one is treated as a word.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const CJK_IDEOGRAPHS = '\xE0[\xB8-\xB9][\x80-\xBF]|\xE2[\xBA-\xBF][\x80-\xBF]|\xE3[\x80\x88-\xBF][\x80-\xBF]|[\xE4-\xE9][\x80-\xBF][\x80-\xBF]|\xEF[\xA4-\xAB][\x80-\xBF]|\xF0[\xA0-\xAF][\x80-\xBF][\x80-\xBF]';

	/**
	 * HTML elements that end a line when extracting text.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const HTML_LINE_SEPARATORS = 'br|option';

	/**
	 * HTML elements that end a paragraph when extracting text.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const HTML_PARAGRAPH_SEPARATORS = 'address|applet|blockquote|center|cite|col|div|dd|dl|dt|embed|form|frame|frameset|h1|h2|h3|h4|h5|h6|hr|iframe|input|li|marquee|ol|p|pre|samp|select|spacer|table|tbody|td|textarea|tfoot|th|thead|tr|ul';

	/**
	 * Unicode punctuation converted to ASCII before splitting words.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	private const PUNCTUATION = array(
		"\xC2\xA1"     => ' ', // Inverted exclamation mark.
		"\xC2\xA6"     => ' ', // Broken bar.
		"\xC2\xAB"     => ' ', // Left-pointing double angle quotation mark.
		"\xC2\xB1"     => ' ', // Plus-minus sign.
		"\xC2\xBB"     => ' ', // Right-pointing double angle quotation mark.
		"\xC2\xBF"     => ' ', // Inverted question mark.
		"\xC3\x97"     => ' ', // Multiplication sign.
		"\xC3\xB7"     => ' ', // Division sign.
		"\xE2\x80\x80" => ' ', // En quad.
		"\xE2\x80\x81" => ' ', // Em quad.
		"\xE2\x80\x82" => ' ', // En space.
		"\xE2\x80\x83" => ' ', // Em space.
		"\xE2\x80\x84" => ' ', // Three-per-em space.
		"\xE2\x80\x85" => ' ', // Four-per-em space.
		"\xE2\x80\x86" => ' ', // Six-per-em space.
		"\xE2\x80\x87" => ' ', // Figure space.
		"\xE2\x80\x88" => ' ', // Punctuation space.
		"\xE2\x80\x89" => ' ', // Thin space.
		"\xE2\x80\x8A" => ' ', // Hair space.
		"\xE2\x80\x8B" => ' ', // Zero width space.
		"\xE2\x80\x8C" => ' ', // Zero width non-joiner.
		"\xE2\x80\x8E" => ' ', // Left-to-right mark.
		"\xE2\x80\x8F" => ' ', // Right-to-left mark.
		"\xE2\x80\x90" => '-', // Hyphen.
		"\xE2\x80\x91" => '-', // Non-breaking hyphen.
		"\xE2\x80\x92" => '-', // Figure dash.
		"\xE2\x80\x93" => '-', // En dash.
		"\xE2\x80\x94" => '-', // Em dash.
		"\xE2\x80\x95" => '-', // Horizontal bar.
		"\xE2\x80\x96" => ' ', // Double vertical line.
		"\xE2\x80\x98" => ' ', // Left single quotation mark.
		"\xE2\x80\x99" => "'", // Right single quotation mark.
		"\xE2\x80\x9A" => ' ', // Single low-9 quotation mark.
		"\xE2\x80\x9B" => ' ', // Single high-reversed-9 quotation mark.
		"\xE2\x80\x9C" => ' ', // Left double quotation mark.
		"\xE2\x80\x9D" => ' ', // Right double quotation mark.
		"\xE2\x80\x9E" => ' ', // Double low-9 quotation mark.
		"\xE2\x80\x9F" => ' ', // Double high-reversed-9 quotation mark.
		"\xE2\x80\xA2" => ' ', // Bullet.
		"\xE2\x80\xA4" => ' ', // One dot leader.
		"\xE2\x80\xA5" => ' ', // Two dot leader.
		"\xE2\x80\xA6" => ' ', // Horizontal ellipsis.
		"\xE2\x80\xB9" => ' ', // Single left-pointing angle quotation mark.
		"\xE2\x80\xBA" => ' ', // Single right-pointing angle quotation mark.
		"\xE2\x80\xBC" => ' ', // Double exclamation mark.
		"\xE2\x80\xBD" => ' ', // Interrobang.
		"\xE2\x81\x87" => ' ', // Double question mark.
		"\xE2\x81\x88" => ' ', // Question exclamation mark.
		"\xE2\x81\x89" => ' ', // Exclamation question mark.
		"\xE3\x80\x80" => ' ', // Ideographic space.
		"\xE3\x80\x81" => ' ', // Ideographic comma.
		"\xE3\x80\x82" => ' ', // Ideographic full stop.
	);

	/**
	 * Splits a string into words.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text            Input text.
	 * @param bool   $lowercase       Whether to convert the words to lowercase.
	 * @param bool   $delimiters      Whether to keep the delimiters after each word.
	 * @param bool   $split_ideographs Whether every CJK ideograph is a separate word.
	 * @param bool   $split_hyphens   Whether hyphens separate words.
	 * @return string[]
	 */
	public static function to_words( string $text, bool $lowercase = true, bool $delimiters = false, bool $split_ideographs = true, bool $split_hyphens = true ): array {
		if ( $lowercase ) {
			$text = self::lowercase( $text );
		}

		$text = strtr( $text, self::PUNCTUATION );

		$separator = self::INDEX_WORD_SEPARATOR;
		if ( $split_hyphens ) {
			$separator .= '|\-';
		}

		if ( $delimiters ) {
			if ( $split_ideographs ) {
				$separator .= '|' . self::CJK_IDEOGRAPHS;
			}
		} else {
			// Remove apostrophes within words.
			$text = (string) preg_replace( "/(\S)'(\S)/", '\1\2', $text );

			if ( $split_ideographs ) {
				$text = (string) preg_replace( '/' . self::CJK_IDEOGRAPHS . '/', ' \0 ', $text );
			}
		}

		$flags = PREG_SPLIT_NO_EMPTY | ( $delimiters ? PREG_SPLIT_DELIM_CAPTURE : 0 );
		$words = preg_split( '/(' . $separator . '+)/', $text, -1, $flags );

		return false === $words ? array() : $words;
	}

	/**
	 * Parses tags as entered by a user.
	 *
	 * @since 1.0.0
	 *
	 * @param string $input           Tags entered in a form field.
	 * @param bool   $comma_separated Whether tags are separated by commas (and may contain spaces).
	 * @return string[] Unique lowercase tags, each as tag() normalizes it.
	 */
	public static function parse_tags( string $input, bool $comma_separated ): array {
		$tags = $comma_separated ? explode( ',', $input ) : self::to_words( $input, lowercase: true, delimiters: false, split_ideographs: false, split_hyphens: false );

		return self::unique_tags( $tags );
	}

	/**
	 * Normalizes tags passed programmatically as an array or comma-separated string.
	 *
	 * @since 1.0.0
	 *
	 * @param string|string[] $tags Tags.
	 * @return string[] Unique lowercase tags, each as tag() normalizes it.
	 */
	public static function normalize_tags( string|array $tags ): array {
		return self::unique_tags( explode( ',', is_array( $tags ) ? implode( ',', $tags ) : $tags ) );
	}

	/**
	 * Normalizes one tag: the one cleaning of a tag, on writing it and on reading it from its
	 * address (`Router::resolve()`), so that every tag that is stored can be reached.
	 *
	 * Its text without markup, as plain_text() cleans it (no control characters, one space
	 * between words), lowercase, with `/` as a space (an address cannot carry it, as
	 * Question2Answer: `qa_get_tags_field_value()`) and without the controls of the
	 * bidirectional algorithm that embed, override or isolate (U+202A to U+202E, U+2066 to
	 * U+2069): a tag is printed inside other text without isolation, so such a control would turn
	 * the text after it around.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tag Tag as typed or as read from an address.
	 * @return string The tag, or '' if nothing is left.
	 */
	public static function tag( string $tag ): string {
		$tag = (string) preg_replace( '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', wp_check_invalid_utf8( $tag ) );

		return self::lowercase( self::plain_text( strtr( wp_strip_all_tags( $tag, true ), '/', ' ' ) ) );
	}

	/**
	 * Normalizes tags with tag() and drops empty ones and repeats.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $tags Tags.
	 * @return string[]
	 */
	private static function unique_tags( array $tags ): array {
		return array_values( array_unique( array_filter( array_map( array( self::class, 'tag' ), $tags ), static fn ( string $tag ): bool => '' !== $tag ) ) );
	}

	/**
	 * Converts tags into the string stored in the database.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $tags Tags.
	 * @return string
	 */
	public static function tags_to_string( array $tags ): string {
		return implode( ',', $tags );
	}

	/**
	 * Converts a stored tag string into tags.
	 *
	 * @since 1.0.0
	 *
	 * @param string|null $tag_string Stored tag string.
	 * @return string[]
	 */
	public static function string_to_tags( ?string $tag_string ): array {
		return ( null === $tag_string || '' === $tag_string ) ? array() : explode( ',', $tag_string );
	}

	/**
	 * Extracts the plain text of post content, used for indexing and length checks.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Stored content.
	 * @param string $format  Content format: '' for plain text or 'html'.
	 * @return string
	 */
	public static function content_to_text( string $content, string $format ): string {
		if ( 'html' !== $format ) {
			return $content;
		}

		$text = strtr( $content, "\n\r\t", '   ' );
		$text = (string) preg_replace( '/<\s*(' . self::HTML_LINE_SEPARATORS . ')[^A-Za-z0-9]/i', "\n\\0", $text );
		$text = (string) preg_replace( '/<\s*(' . self::HTML_PARAGRAPH_SEPARATORS . ')[^A-Za-z0-9]/i', "\n\n\\0", $text );
		$text = wp_strip_all_tags( $text );
		$text = (string) preg_replace( '/  +/', ' ', $text );
		$text = (string) preg_replace( '/ *\n */', "\n", $text );
		$text = (string) preg_replace( '/\n\n\n+/', "\n\n", $text );
		$text = strtr(
			// Not covered: Xdebug does not count this line; Text_Fragments_Test reads the result.
			$text,
			array(
				// Not covered: Xdebug does not count this line; Text_Fragments_Test reads the result.
				'&#34;'  => "\x22",
				'&#38;'  => "\x26",
				'&#39;'  => "\x27",
				'&#60;'  => "\x3C",
				'&#62;'  => "\x3E",
				'&nbsp;' => ' ',
				'&quot;' => "\x22",
				'&amp;'  => "\x26",
				'&lt;'   => "\x3C",
				'&gt;'   => "\x3E",
			)
		);

		return trim( $text );
	}

	/**
	 * Splits a block word list as entered by the site owner.
	 *
	 * @since 1.0.0
	 *
	 * @param string $words Block words separated by spaces, commas or other punctuation; `*` is a wildcard.
	 * @return string[]
	 */
	public static function block_words_explode( string $words ): array {
		$list = preg_split( '/' . self::BLOCK_WORD_SEPARATOR . '+/', $words, -1, PREG_SPLIT_NO_EMPTY );

		return false === $list ? array() : $list;
	}

	/**
	 * Builds a regular expression fragment that matches the block words.
	 *
	 * A word longer than `MAX_BLOCK_WORD_LENGTH`, stored before the settings refused it, is left
	 * out: its expression may not compile, and every check would warn.
	 *
	 * @since 1.0.0
	 *
	 * @param string $words Block words, see block_words_explode().
	 * @return string Fragment for block_words_match_all(), or '' if there are no block words.
	 */
	public static function block_words_to_regex( string $words ): string {
		$patterns = array();

		foreach ( self::block_words_explode( $words ) as $word ) {
			if ( self::length( $word ) > self::MAX_BLOCK_WORD_LENGTH ) {
				continue;
			}

			$pattern = self::wildcard_pattern( self::lowercase( $word ) );

			// Require word boundaries unless the word starts or ends with an ideograph.
			if ( ! preg_match( '/^(' . self::CJK_IDEOGRAPHS . ')/', $word ) ) {
				$pattern = '(?<= )' . $pattern;
			}
			if ( ! preg_match( '/(' . self::CJK_IDEOGRAPHS . ')$/', $word ) ) {
				$pattern .= '(?= )';
			}

			$patterns[] = $pattern;
		}

		return implode( '|', $patterns );
	}

	/**
	 * Turns a block word with `*` into a pattern that matches within one word.
	 *
	 * Each part between stars but the last is matched at its first place, in an atomic group:
	 * for a pattern of stars only, the first place of a middle part always does if any does,
	 * and nothing is tried twice. With `[^ ]*` between all parts, as Question2Answer has it
	 * (`qa_block_words_to_preg()`), three stars and a long word reach the backtrack limit of
	 * PCRE, and the censoring stops without a word.
	 *
	 * @since 1.0.0
	 *
	 * @param string $word Lowercase block word.
	 * @return string
	 */
	private static function wildcard_pattern( string $word ): string {
		$parts = array_map( static fn ( string $part ): string => preg_quote( $part, '/' ), explode( '*', $word ) );
		$last  = array_pop( $parts );
		if ( array() === $parts ) {
			return $last;
		}

		$pattern = array_shift( $parts );
		foreach ( $parts as $part ) {
			$pattern .= '' === $part ? '' : '(?>[^ ]*?' . $part . ')';
		}

		return $pattern . '[^ ]*' . $last;
	}

	/**
	 * Finds all block words in a string.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text  Text to search.
	 * @param string $regex Fragment from block_words_to_regex().
	 * @return array<int, int> Byte lengths of the matches keyed by byte offset.
	 */
	public static function block_words_match_all( string $text, string $regex ): array {
		if ( '' === $regex ) {
			return array();
		}

		// Replace separators with spaces of the same byte length so offsets stay valid.
		$same_length = array();
		foreach ( array_keys( self::PUNCTUATION ) as $character ) {
			$same_length[ $character ] = str_repeat( ' ', strlen( $character ) );
		}

		$text = strtr( self::lowercase_same_length( $text ), $same_length );
		$text = (string) preg_replace( '/' . self::BLOCK_WORD_SEPARATOR . '/', ' ', $text );

		$found = array();
		foreach ( self::regex_parts( $regex ) as $part ) {
			// Each part compiles: words are bounded (MAX_BLOCK_WORD_LENGTH) and parts too (regex_parts()).
			// Matching can still stop at the backtrack or JIT limit of PCRE, which warns of nothing;
			// that part then finds nothing, as preg_match_all() does in Question2Answer
			// (`qa_block_words_match_all()`), and the other parts still censor. Failing closed instead
			// would hide every post or refuse every name over a limit the site owner cannot see.
			if ( false === preg_match_all( '/' . $part . '/', ' ' . $text . ' ', $matches, PREG_OFFSET_CAPTURE ) ) {
				// Not covered: no test reaches a limit of PCRE with words of this length.
				continue;
			}
			foreach ( $matches[0] as $match ) {
				$found[ $match[1] - 1 ] = max( $found[ $match[1] - 1 ] ?? 0, strlen( $match[0] ) );
			}
		}

		// Matches of different parts may overlap (words with ideographs have no boundaries): one span each.
		ksort( $found, SORT_NUMERIC );
		$spans = array();
		$last  = null;
		foreach ( $found as $start => $length ) {
			if ( null !== $last && $start < $last + $spans[ $last ] ) {
				$spans[ $last ] = max( $spans[ $last ], $start + $length - $last );
				continue;
			}
			$spans[ $start ] = $length;
			$last            = $start;
		}

		return $spans;
	}

	/**
	 * Splits a fragment of block words into parts that each compile.
	 *
	 * PCRE refuses an expression of a few thousand words ("regular expression is too large",
	 * "lookbehind is too complicated"), and lists of bad words are that long; Question2Answer
	 * builds one expression and stops censoring silently. The alternatives are split at the
	 * top level, outside escapes and groups, into parts of at most `MAX_REGEX_PART` bytes.
	 *
	 * @since 1.0.0
	 *
	 * @param string $regex Fragment from block_words_to_regex().
	 * @return string[]
	 */
	private static function regex_parts( string $regex ): array {
		if ( strlen( $regex ) <= self::MAX_REGEX_PART ) {
			return array( $regex );
		}

		$alternatives = array();
		$current      = '';
		$depth        = 0;
		$length       = strlen( $regex );
		for ( $index = 0; $index < $length; $index++ ) {
			$character = $regex[ $index ];
			// Not reachable from block_words_to_regex(), which leaves no escape in the fragment; the branch keeps other fragments intact.
			if ( '\\' === $character && $index + 1 < $length ) {
				$current .= $character . $regex[ ++$index ];
				continue;
			}
			if ( '(' === $character ) {
				++$depth;
			} elseif ( ')' === $character ) {
				--$depth;
			} elseif ( '|' === $character && 0 === $depth ) {
				$alternatives[] = $current;
				$current        = '';
				continue;
			}
			$current .= $character;
		}
		$alternatives[] = $current;

		$parts = array( '' );
		foreach ( $alternatives as $alternative ) {
			$last = count( $parts ) - 1;
			if ( '' !== $parts[ $last ] && strlen( $parts[ $last ] ) + strlen( $alternative ) + 1 > self::MAX_REGEX_PART ) {
				$parts[] = $alternative;
			} else {
				$parts[ $last ] .= ( '' === $parts[ $last ] ? '' : '|' ) . $alternative;
			}
		}

		return $parts;
	}

	/**
	 * Replaces block words with a repeated character.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text      Text to censor.
	 * @param string $regex     Fragment from block_words_to_regex().
	 * @param string $character Replacement character.
	 * @return string
	 */
	public static function block_words_replace( string $text, string $regex, string $character = '*' ): string {
		$matches = self::block_words_match_all( $text, $regex );
		krsort( $matches, SORT_NUMERIC );

		foreach ( $matches as $start => $length ) {
			$replacement = str_repeat( $character, self::length( substr( $text, $start, $length ) ) );
			$text        = substr_replace( $text, $replacement, $start, $length );
		}

		return $text;
	}

	/**
	 * Shortens a string to a single line, removing words from about two thirds into it.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text     Text to shorten.
	 * @param int    $length   Maximum length in characters.
	 * @param string $ellipsis Text that replaces the removed words.
	 * @return string
	 */
	public static function shorten_line( string $text, int $length, string $ellipsis = ' ... ' ): string {
		$text = strtr( $text, "\r\n\t", '   ' );

		if ( self::length( $text ) <= $length ) {
			return $text;
		}

		$remaining = $length - self::length( $ellipsis );
		$words     = self::to_words( $text, lowercase: false, delimiters: true );
		$count     = count( $words );
		$prefix    = '';
		$suffix    = '';

		// Order: prefix, suffix, prefix, prefix, suffix, prefix, ...
		for ( $index = 0; $index < $count; $index++ ) {
			$to_suffix   = 1 === $index % 3;
			$word        = (string) ( $to_suffix ? array_pop( $words ) : array_shift( $words ) );
			$word_length = self::length( $word );

			if ( $word_length > $remaining ) {
				break;
			}

			if ( $to_suffix ) {
				$suffix = $word . $suffix;
			} else {
				$prefix .= $word;
			}

			$remaining -= $word_length;
		}

		return $prefix . $ellipsis . $suffix;
	}

	/**
	 * Returns the length of a string in characters.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Input string.
	 * @return int
	 */
	public static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Converts a string to lowercase.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Input string.
	 * @return string
	 */
	public static function lowercase( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Returns a text in lower case with the byte length of each character kept.
	 *
	 * Offsets found in the result are offsets in the text. A character whose lower case has
	 * another byte length (`İ`, `Ⱥ`, the Kelvin sign) stays as it is; Question2Answer assumes
	 * that lower case never changes the length (`qa_block_words_match_all()`), and with such a
	 * character the stars of block words landed beside the word or past the end of the text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lowercase_same_length( string $text ): string {
		if ( 1 !== preg_match( '/[^\x00-\x7F]/', $text ) ) {
			return strtolower( $text );
		}

		$lower = preg_replace_callback(
			'/./us',
			static function ( array $character ): string {
				$lower = self::lowercase( $character[0] );

				return strlen( $lower ) === strlen( $character[0] ) ? $lower : $character[0];
			},
			$text
		);

		// Text that is not valid UTF-8: only ASCII letters, byte for byte.
		return $lower ?? strtolower( $text );
	}

	/**
	 * Cleans a line of plain text as typed: a title, a name, a search.
	 *
	 * The text stays as typed and is escaped on output, as core keeps a search query
	 * (`get_search_query()`) and Question2Answer a title (`qa_post_text()`).
	 * `sanitize_text_field()` would not do: it removes `%xx` and every `<word>` and turns a
	 * lone `<` into `&lt;`, which then reaches plain-text emails and the search index and
	 * makes the text longer than its column. Removed are what a line of text cannot hold:
	 * invalid UTF-8, control characters, and line breaks and tabs (spaces, as
	 * `sanitize_text_field()` does).
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain_text( string $text ): string {
		$text = (string) preg_replace( '/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}-\x{9F}]/u', '', wp_check_invalid_utf8( $text ) );

		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', $text ) );
	}

	/**
	 * Cleans plain text of several lines as typed: the value of a profile field of several lines.
	 *
	 * As `plain_text()`, for text that keeps its lines, where `sanitize_textarea_field()` would
	 * remove `%xx` and every `<word>` and store a lone `<` as `&lt;` (F-420). Removed are invalid
	 * UTF-8 and control characters other than line breaks and tabs; line breaks become `\n`, as
	 * `sanitize_textarea_field()` keeps them.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain_lines( string $text ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", wp_check_invalid_utf8( $text ) );

		return trim( (string) preg_replace( '/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}-\x{9F}]/u', '', $text ) );
	}
}
