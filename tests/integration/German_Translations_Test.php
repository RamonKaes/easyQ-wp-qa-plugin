<?php
/**
 * Tests the German translations kept for translate.wordpress.org.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

/**
 * The German translations, informal (`de_DE`) and formal (`de_DE_formal`), are kept in
 * `.wordpress-org/translations/` and imported into translate.wordpress.org, which builds the
 * language packs (decisions 2 and 86). GlotPress refuses a translation whose placeholders
 * differ from the original; this test refuses it before the import, and holds the form of
 * address each locale promises.
 *
 * @coversNothing
 */
final class German_Translations_Test extends Test_Case {

	/**
	 * Returns the entries of a translation file.
	 *
	 * @param string $locale Locale.
	 * @return \Translation_Entry[]
	 */
	private static function entries( string $locale ): array {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$po = new \PO();
		$po->import_from_file( \EasyQ\PLUGIN_DIR . "/.wordpress-org/translations/easyq-$locale.po" );

		return array_values( $po->entries );
	}

	/**
	 * Returns the printf placeholders of a text, sorted; numbered ones count by their number.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function placeholders( string $text ): array {
		preg_match_all( '/%(?:(\d+)\$)?[-+ 0#]*\d*(?:\.\d+)?[bcdeEfFgGosuxXl%]/', $text, $matches );
		$found = array_values( array_diff( $matches[0], array( '%%' ) ) );
		sort( $found );

		return $found;
	}

	/**
	 * Returns the HTML tags and email tokens of a text, sorted.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function markup( string $text ): array {
		preg_match_all( '/<\/?[a-z][a-z0-9]*|###[A-Z_]+###|\^[a-z_]+/', $text, $matches );
		$found = $matches[0];
		sort( $found );

		return $found;
	}

	/**
	 * Data: the two locales.
	 *
	 * @return array<string, array{string}>
	 */
	public static function locales(): array {
		return array(
			'informal' => array( 'de_DE' ),
			'formal'   => array( 'de_DE_formal' ),
		);
	}

	/**
	 * @dataProvider locales
	 *
	 * @param string $locale Locale.
	 */
	public function test_each_translation_keeps_the_placeholders_and_markup_of_its_original( string $locale ): void {
		$wrong = array();
		foreach ( self::entries( $locale ) as $entry ) {
			$originals = array( (string) $entry->singular, (string) ( $entry->plural ?? $entry->singular ) );
			foreach ( $entry->translations as $form => $translation ) {
				$original = $originals[ min( 1, (int) $form ) ];
				// A singular may name the number in words ("one answer"), the plural must not.
				$expected = self::placeholders( $original );
				$actual   = self::placeholders( (string) $translation );
				if ( ( $expected !== $actual && ! ( 0 === $form && null !== $entry->plural && array() === $actual ) ) || self::markup( $original ) !== self::markup( (string) $translation ) ) {
					$wrong[] = $original . ' => ' . $translation;
				}
			}
			if ( array() === array_filter( $entry->translations, 'strlen' ) ) {
				$wrong[] = 'Untranslated: ' . $entry->singular;
			}
		}

		$this->assertSame( array(), $wrong );
	}

	public function test_the_informal_translation_says_du_and_the_formal_one_sie(): void {
		$informal = array();
		foreach ( self::entries( 'de_DE_formal' ) as $entry ) {
			foreach ( $entry->translations as $translation ) {
				if ( preg_match( '/\b(du|dich|dir|dein|deine[mnrs]?)\b/iu', (string) preg_replace( '/deinstall\w*/i', '', (string) $translation ) ) ) {
					$informal[] = $translation;
				}
			}
		}
		$this->assertSame( array(), $informal, 'Deutsch (Sie) never says "du".' );

		$formal = array();
		foreach ( self::entries( 'de_DE' ) as $entry ) {
			foreach ( $entry->translations as $translation ) {
				// Inside a sentence, "Sie" and "Ihnen" can only be the formal address.
				if ( preg_match( '/[\p{Ll},] (Sie|Ihnen)\b/u', (string) $translation ) ) {
					$formal[] = $translation;
				}
			}
		}
		$this->assertSame( array(), $formal, 'Deutsch says "du".' );
	}

	public function test_both_files_translate_every_string_of_the_template(): void {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$pot = new \PO();
		$pot->import_from_file( \EasyQ\PLUGIN_DIR . '/languages/easyq.pot' );
		$template = array_keys( $pot->entries );
		sort( $template );

		foreach ( array( 'de_DE', 'de_DE_formal' ) as $locale ) {
			$keys = array_map( static fn ( \Translation_Entry $entry ): string => (string) $entry->key(), self::entries( $locale ) );
			sort( $keys );
			$this->assertSame( $template, $keys, "$locale follows languages/easyq.pot; run the import again after a string changes." );
		}
	}
}
