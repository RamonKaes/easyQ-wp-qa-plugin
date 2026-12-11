<?php
/**
 * Tests the translations kept for translate.wordpress.org.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

/**
 * The translations are kept in `.wordpress-org/translations/` and imported into
 * translate.wordpress.org, which builds the language packs (decisions 2 and 86). GlotPress
 * refuses a translation whose placeholders differ from the original; this test refuses it
 * before the import, holds every file complete against the template and its plural forms to
 * those of the locale, and holds the form of address each German locale promises.
 *
 * @coversNothing
 */
final class Translations_Test extends Test_Case {

	/**
	 * The plural forms of each locale, as the core language packs of WordPress 7.1 declare
	 * them (translate.wordpress.org builds them from the locales of GlotPress).
	 *
	 * @var array<string, string>
	 */
	private const PLURAL_FORMS = array(
		'de_DE'        => 'nplurals=2; plural=n != 1;',
		'de_DE_formal' => 'nplurals=2; plural=n != 1;',
		'es_ES'        => 'nplurals=2; plural=n != 1;',
		'fr_FR'        => 'nplurals=2; plural=n > 1;',
		'it_IT'        => 'nplurals=2; plural=n != 1;',
		'ja'           => 'nplurals=1; plural=0;',
		'nl_NL'        => 'nplurals=2; plural=n != 1;',
		'pl_PL'        => 'nplurals=3; plural=(n == 1) ? 0 : ((n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? 1 : 2);',
		'pt_BR'        => 'nplurals=2; plural=n > 1;',
		'ru_RU'        => 'nplurals=3; plural=(n % 10 == 1 && n % 100 != 11) ? 0 : ((n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? 1 : 2);',
		'tr_TR'        => 'nplurals=2; plural=n > 1;',
		'zh_CN'        => 'nplurals=1; plural=0;',
	);

	/**
	 * Returns a translation file.
	 *
	 * @param string $locale Locale.
	 * @return \PO
	 */
	private static function po( string $locale ): \PO {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$po = new \PO();
		$po->import_from_file( \EasyQ\PLUGIN_DIR . "/.wordpress-org/translations/easyq-$locale.po" );

		return $po;
	}

	/**
	 * Returns the entries of a translation file.
	 *
	 * @param string $locale Locale.
	 * @return \Translation_Entry[]
	 */
	private static function entries( string $locale ): array {
		return array_values( self::po( $locale )->entries );
	}

	/**
	 * Returns the number of forms and the plural form of each number from 0 to 1000.
	 *
	 * @param string $header Value of the Plural-Forms header.
	 * @return array{int, int[]}|null Null if the header is not one gettext reads.
	 */
	private static function plural_forms( string $header ): ?array {
		if ( ! preg_match( '/^\s*nplurals\s*=\s*(\d+)\s*;\s+plural\s*=\s*(.+)$/', $header, $matches ) ) {
			return null;
		}
		try {
			$forms = new \Plural_Forms( rtrim( trim( $matches[2] ), ';' ) );
		} catch ( \Exception $e ) {
			return null;
		}

		return array( (int) $matches[1], array_map( array( $forms, 'get' ), range( 0, 1000 ) ) );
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
	 * Data: the locales.
	 *
	 * @return array<string, array{string}>
	 */
	public static function locales(): array {
		$locales = array();
		foreach ( array_keys( self::PLURAL_FORMS ) as $locale ) {
			$locales[ $locale ] = array( $locale );
		}

		return $locales;
	}

	public function test_every_translation_file_is_one_of_the_tested_locales(): void {
		$files = array_map(
			static fn ( string $path ): string => (string) preg_replace( '/^easyq-(.+)\.po$/', '$1', basename( $path ) ),
			(array) glob( \EasyQ\PLUGIN_DIR . '/.wordpress-org/translations/easyq-*.po' )
		);
		sort( $files );
		$locales = array_keys( self::PLURAL_FORMS );
		sort( $locales );

		$this->assertSame( $locales, $files );
	}

	/**
	 * @dataProvider locales
	 *
	 * @param string $locale Locale.
	 */
	public function test_each_file_declares_its_locale_and_the_plural_forms_of_it( string $locale ): void {
		$po = self::po( $locale );

		$this->assertSame( $locale, $po->get_header( 'Language' ) );
		$this->assertSame( 'text/plain; charset=UTF-8', $po->get_header( 'Content-Type' ) );
		$this->assertSame( 'easyq', $po->get_header( 'X-Domain' ) );
		$actual = self::plural_forms( (string) $po->get_header( 'Plural-Forms' ) );
		$this->assertNotNull( $actual, 'gettext reads the Plural-Forms header.' );
		// The same forms for every number, however the formula is written.
		$this->assertSame( self::plural_forms( self::PLURAL_FORMS[ $locale ] ), $actual );
	}

	/**
	 * @dataProvider locales
	 *
	 * @param string $locale Locale.
	 */
	public function test_each_translation_has_every_plural_form_of_its_locale( string $locale ): void {
		[ $nplurals ] = (array) self::plural_forms( self::PLURAL_FORMS[ $locale ] );
		$wrong        = array();
		foreach ( self::entries( $locale ) as $entry ) {
			$expected = null === $entry->plural ? 1 : $nplurals;
			if ( count( $entry->translations ) !== $expected || count( array_filter( $entry->translations, 'strlen' ) ) !== $expected ) {
				$wrong[] = $entry->singular . ' => ' . count( array_filter( $entry->translations, 'strlen' ) ) . " of $expected forms";
			}
		}

		$this->assertSame( array(), $wrong );
	}

	/**
	 * @dataProvider locales
	 *
	 * @param string $locale Locale.
	 */
	public function test_each_translation_keeps_the_placeholders_and_markup_of_its_original( string $locale ): void {
		[ , $numbers ] = (array) self::plural_forms( self::PLURAL_FORMS[ $locale ] );
		// A form used for the number one alone may name it in words ("one answer"); it
		// translates the singular. Every other form stands for other numbers, too.
		$only_one = array();
		foreach ( array_unique( $numbers ) as $form ) {
			$only_one[ $form ] = array( 1 ) === array_keys( $numbers, $form, true );
		}

		$wrong = array();
		foreach ( self::entries( $locale ) as $entry ) {
			foreach ( $entry->translations as $form => $translation ) {
				$original = null === $entry->plural || ! empty( $only_one[ $form ] ) ? (string) $entry->singular : (string) $entry->plural;
				$expected = self::placeholders( $original );
				$actual   = self::placeholders( (string) $translation );
				if ( ( $expected !== $actual && ! ( ! empty( $only_one[ $form ] ) && null !== $entry->plural && array() === $actual ) ) || self::markup( $original ) !== self::markup( (string) $translation ) ) {
					$wrong[] = $original . ' => ' . $translation;
				}
			}
			if ( array() === array_filter( $entry->translations, 'strlen' ) ) {
				$wrong[] = 'Untranslated: ' . $entry->singular;
			}
		}

		$this->assertSame( array(), $wrong );
	}

	public function test_the_menu_names_a_screen_with_the_word_of_its_title(): void {
		global $submenu, $menu, $_registered_pages;

		// The entries of the menu, read from the plugin: where the title of a screen is the word
		// of the menu with more around it ("Posts", "Q&A Posts"), a translation keeps that word.
		wp_set_current_user( $this->administrator() );
		$saved = array( $submenu, $menu, $_registered_pages );
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh admin menu for the test.
		$submenu           = array();
		$menu              = array();
		$_registered_pages = array();
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		foreach ( self::admin_classes() as $class ) {
			( new $class() )->register();
		}
		do_action( 'admin_menu' );
		$pairs = array();
		foreach ( (array) ( $submenu['easyq'] ?? array() ) as $entry ) {
			$word  = trim( (string) preg_replace( '/<span.*$/s', '', (string) $entry[0] ) );
			$title = (string) $entry[3];
			if ( '' !== $word && $word !== $title && str_contains( $title, $word ) ) {
				$pairs[ $word ] = $title;
			}
		}
		[ $submenu, $menu, $_registered_pages ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored as it was, for the tests after this one.
		$this->assertGreaterThanOrEqual( 4, count( $pairs ) );
		$this->assertSame( 'Q&A Posts', $pairs['Posts'] ?? null );

		$other = array();
		foreach ( array_keys( self::PLURAL_FORMS ) as $locale ) {
			$entries = self::po( $locale )->entries;
			foreach ( $pairs as $word => $title ) {
				$this->assertArrayHasKey( $word, $entries, $locale );
				$this->assertArrayHasKey( $title, $entries, $locale );
				$menu_word  = (string) $entries[ $word ]->translations[0];
				$page_title = (string) $entries[ $title ]->translations[0];
				// As far as the first letters: a language may inflect the end of the word in the title.
				$stem = mb_substr( $menu_word, 0, max( 2, mb_strlen( $menu_word ) - 2 ) );
				if ( false === mb_stripos( $page_title, $stem ) ) {
					$other[] = "$locale: $menu_word / $page_title";
				}
			}
		}

		$this->assertSame( array(), $other );
	}

	public function test_the_informal_german_translation_says_du_and_the_formal_one_sie(): void {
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

	/**
	 * @dataProvider locales
	 *
	 * @param string $locale Locale.
	 */
	public function test_each_file_translates_every_string_of_the_template( string $locale ): void {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$pot = new \PO();
		$pot->import_from_file( \EasyQ\PLUGIN_DIR . '/languages/easyq.pot' );
		$template = array_keys( $pot->entries );
		sort( $template );

		$keys = array_map( static fn ( \Translation_Entry $entry ): string => (string) $entry->key(), self::entries( $locale ) );
		sort( $keys );
		$this->assertSame( $template, $keys, "$locale follows languages/easyq.pot; run the import again after a string changes." );
	}

	/**
	 * F-470: make-pot attaches a comment for translators only when it stands right before the
	 * line of the call; inside a `?:` it is lost and translators see a bare placeholder.
	 */
	public function test_each_string_with_a_placeholder_reaches_the_template_with_its_comment_for_translators(): void {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$pot = new \PO();
		$pot->import_from_file( \EasyQ\PLUGIN_DIR . '/languages/easyq.pot' );

		$bare    = array();
		$checked = 0;
		foreach ( $pot->entries as $entry ) {
			if ( ! preg_match( '/%(?:\d+\$)?[sdf]/', (string) $entry->singular ) ) {
				continue;
			}
			++$checked;
			if ( ! str_contains( (string) $entry->extracted_comments, 'translators:' ) ) {
				$bare[] = $entry->singular;
			}
		}

		$this->assertGreaterThan( 100, $checked, 'The strings with placeholders are read.' );
		$this->assertSame( array(), $bare, 'Strings with a placeholder but no comment for translators in languages/easyq.pot.' );
	}
}
