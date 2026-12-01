<?php
/**
 * Tests that the translations of easyQ come as core loads language packs.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Feeds\Feeds;

/**
 * The plugin bundles no translations (decision 86): `de_DE` and `de_DE_formal` come from
 * translate.wordpress.org as language packs in `WP_LANG_DIR/plugins`, which core loads just
 * in time (`_load_textdomain_just_in_time()`, `load_script_textdomain()`). The test lays out
 * such a pack as wordpress.org builds it and reads the strings back through the plugin.
 *
 * @coversNothing
 */
final class Translation_Loading_Test extends Test_Case {

	/**
	 * Files and directories the test created, removed in reverse order.
	 *
	 * @var string[]
	 */
	private array $created = array();

	/**
	 * Registry of core before the test.
	 *
	 * @var \WP_Textdomain_Registry
	 */
	private \WP_Textdomain_Registry $registry;

	public function set_up(): void {
		parent::set_up();
		global $wp_textdomain_registry;

		$this->registry         = $wp_textdomain_registry;
		$wp_textdomain_registry = new \WP_Textdomain_Registry();
		$wp_textdomain_registry->init();
		$this->unload();
	}

	/**
	 * Unloads the text domain so that the next string loads it just in time again;
	 * unload_textdomain() alone would mark it as unloaded for good (`$l10n_unloaded`).
	 */
	private function unload(): void {
		unload_textdomain( 'easyq' );
		unset( $GLOBALS['l10n_unloaded']['easyq'] );
	}

	public function tear_down(): void {
		global $wp_textdomain_registry;

		foreach ( array_reverse( $this->created ) as $path ) {
			if ( is_dir( $path ) ) {
				rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes what the test created.
			} elseif ( file_exists( $path ) ) {
				// Core keeps a loaded file by its path; the next test writes another one there.
				\WP_Translation_Controller::get_instance()->unload_file( $path, 'easyq' );
				wp_delete_file( $path );
			}
		}
		wp_cache_flush_group( 'translation_files' );
		$this->unload();
		\WP_Translation_Controller::get_instance()->set_locale( get_locale() );
		$wp_textdomain_registry = $this->registry;
		parent::tear_down();
	}

	/**
	 * Makes a locale the one of the request, as it is when a site or user has it from the
	 * start: determine_locale() and the translation controller of core agree.
	 *
	 * @param string $locale Locale.
	 */
	private function locale( string $locale ): void {
		add_filter( 'determine_locale', static fn (): string => $locale );
		\WP_Translation_Controller::get_instance()->set_locale( $locale );
		// A string used before (an email of the test data) left the domain empty for this request.
		$this->unload();
	}

	/**
	 * Creates a directory if it is missing and remembers it.
	 *
	 * @param string $dir Directory.
	 */
	private function directory( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			$this->directory( dirname( $dir ) );
			mkdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A directory of the test, removed in tear_down().
			$this->created[] = $dir;
		}
	}

	/**
	 * Writes a file and remembers it.
	 *
	 * @param string $path    File.
	 * @param string $content Content.
	 */
	private function file( string $path, string $content ): void {
		$this->directory( dirname( $path ) );
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A file of the test, removed in tear_down().
		$this->created[] = $path;
	}

	/**
	 * Lays out a language pack of easyQ for a locale, as translate.wordpress.org builds it:
	 * `easyq-{locale}.mo` and one JSON file per script, named by the MD5 of its path in
	 * the plugin.
	 *
	 * @param string                $locale  Locale.
	 * @param array<string, string> $php     Translations of PHP strings; a key `context\x04text` has a context.
	 * @param array<string, string> $scripts Translation of one string per script path.
	 */
	private function language_pack( string $locale, array $php, array $scripts ): void {
		$mo = new \MO();
		$mo->set_header( 'Language', $locale );
		$mo->set_header( 'Plural-Forms', 'nplurals=2; plural=(n != 1);' );
		foreach ( $php as $original => $translation ) {
			$parts = explode( "\4", $original, 2 );
			$entry = array( 'translations' => array( $translation ) );
			if ( 2 === count( $parts ) ) {
				$entry['context']  = $parts[0];
				$entry['singular'] = $parts[1];
			} else {
				$entry['singular'] = $original;
			}
			$mo->add_entry( new \Translation_Entry( $entry ) );
		}
		$this->directory( WP_LANG_DIR . '/plugins' );
		$this->created[] = WP_LANG_DIR . "/plugins/easyq-$locale.mo";
		$this->assertTrue( $mo->export_to_file( WP_LANG_DIR . "/plugins/easyq-$locale.mo" ) );

		foreach ( $scripts as $path => $translation ) {
			$this->file(
				WP_LANG_DIR . "/plugins/easyq-$locale-" . md5( $path ) . '.json',
				(string) wp_json_encode(
					array(
						'locale_data' => array(
							'messages' => array(
								''                  => array(
									'domain' => 'messages',
									'lang'   => $locale,
								),
								'Original ' . $path => array( $translation ),
							),
						),
					)
				)
			);
		}
		wp_cache_flush_group( 'translation_files' );
	}

	/**
	 * Data: the two German locales easyQ is translated into (decision 2).
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function locales(): array {
		return array(
			'informal' => array( 'de_DE', 'Neueste Fragen' ),
			'formal'   => array( 'de_DE_formal', 'Neueste Fragen (Sie)' ),
		);
	}

	/**
	 * @dataProvider locales
	 *
	 * @param string $locale Locale.
	 * @param string $recent Translation of "Recent questions".
	 */
	public function test_php_strings_and_block_titles_come_from_the_language_pack_of_core( string $locale, string $recent ): void {
		$this->language_pack(
			$locale,
			array(
				'Recent questions'     => $recent,
				"block title\4Account" => 'Konto ' . $locale,
			),
			array()
		);
		$this->locale( $locale );

		$channel = ( new Feeds( Block_Context::router() ) )->channel( 'questions', null, new Actor() );
		$this->assertSame( $recent, $channel['title'] ?? null, 'Loaded just in time from WP_LANG_DIR/plugins.' );

		$metadata = wp_json_file_decode( \EasyQ\PLUGIN_DIR . '/blocks/account/block.json', array( 'associative' => true ) );
		$this->assertIsArray( $metadata );
		$this->assertSame( 'easyq', $metadata['textdomain'] ?? null );
		$translated = translate_settings_using_i18n_schema( wp_json_file_decode( ABSPATH . WPINC . '/block-i18n.json' ), $metadata, 'easyq' );
		$this->assertSame( 'Konto ' . $locale, $translated['title'] );
	}

	/**
	 * @dataProvider locales
	 *
	 * @param string $locale Locale.
	 */
	public function test_script_translations_come_from_the_language_pack_and_nothing_in_the_plugin_overrides_them( string $locale ): void {
		( new \EasyQ\Admin\Tools_Screen() )->enqueue();
		$this->language_pack(
			$locale,
			array(),
			array(
				'build/editor.js' => 'Editor ' . $locale,
				'build/tools.js'  => 'Werkzeuge ' . $locale,
			)
		);
		// A stale file in the plugin's folder, named as a bundled translation would be.
		$this->file( \EasyQ\PLUGIN_DIR . "/languages/easyq-$locale-easyq-editor.json", '{"locale_data":{"messages":{"":{"domain":"messages"},"Original build/editor.js":["Stale"]}}}' );
		$this->locale( $locale );

		foreach ( array(
			'easyq-editor' => 'Editor ',
			'easyq-tools'  => 'Werkzeuge ',
		) as $handle => $expected ) {
			$script = wp_scripts()->registered[ $handle ] ?? null;
			$this->assertInstanceOf( \_WP_Dependency::class, $script, "$handle is registered." );
			$this->assertSame( 'easyq', $script->textdomain );
			$this->assertSame( '', (string) $script->translations_path, "$handle names no folder of the plugin, which load_script_textdomain() would read first." );

			$json = load_script_textdomain( $handle, 'easyq' );
			$this->assertIsString( $json );
			$this->assertStringContainsString( $expected . $locale, $json );
			$this->assertStringNotContainsString( 'Stale', $json );
		}
	}

	public function test_only_the_scripts_that_have_strings_load_translations_and_no_module_has_strings(): void {
		// Script modules get translations only from WordPress 7.0 (wp_set_script_module_translations()),
		// above the minimum of easyQ: the interactivity module must take its texts from the server.
		$calls = '/\b(?:__|_x|_n|_nx|sprintf)\s*\(|@wordpress\/i18n/';
		foreach ( array( 'view', 'settings' ) as $entry ) {
			foreach ( (array) glob( \EasyQ\PLUGIN_DIR . "/src/$entry/*.js" ) as $file ) {
				$this->assertDoesNotMatchRegularExpression( $calls, (string) file_get_contents( $file ), basename( dirname( $file ) ) . '/' . basename( $file ) . ' has no translatable strings.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A source file of the plugin.
			}
		}
		foreach ( array( 'editor', 'tools' ) as $entry ) {
			$sources = implode( '', array_map( 'file_get_contents', (array) glob( \EasyQ\PLUGIN_DIR . "/src/$entry/*.js" ) ) );
			$this->assertMatchesRegularExpression( $calls, $sources, "src/$entry has strings, so its script loads translations (test above)." );
		}
	}

	public function test_words_that_are_a_verb_in_one_place_and_a_noun_in_another_have_a_context(): void {
		// The Plugin Handbook, "Disambiguation by context": German says "Antworten" on the button
		// and "Antwort" for the kind of a post, "Melden" on the button and "Meldung" in an export.
		// The data first: its emails switch the locale, which a filter added later would undo.
		$question = $this->ask( $this->user() );
		$person   = $this->user();
		$answer   = $this->answer( $this->user(), $question );
		\EasyQ\Services::votes()->vote( $person, $answer, 1 );
		\EasyQ\Services::votes()->flag( $person, $question, $question );
		$user = get_userdata( (int) $person->user_id );

		$this->language_pack(
			'de_DE',
			array(
				'Answer'                => 'Antwort',
				"verb\4Answer"          => 'Antworten',
				'Flag'                  => 'Melden',
				"noun\4Flag"            => 'Meldung',
				'Up'                    => 'Hoch',
				"vote\4Up"              => 'Positiv',
				'Search'                => 'Suche',
				"submit button\4Search" => 'Suchen',
			),
			array()
		);
		$this->locale( 'de_DE' );

		wp_set_current_user( $this->administrator() );
		Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'question', $question ) );
		\EasyQ\Blocks\Render::reset_ids();
		$html = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form /--><!-- /wp:easyq/question -->' );
		Block_Context::router()->set_current( null );
		// The link that opens the form and the button that sends it.
		$this->assertSame( 2, substr_count( $html, '>Antworten<' ) );
		$this->assertStringNotContainsString( '>Antwort<', $html );

		// The button of the search form says "Suchen", as core's search form (`'submit button'`).
		$search = do_blocks( '<!-- wp:easyq/search /-->' );
		$this->assertStringContainsString( '>Suchen<', $search );

		$items = array_column( \EasyQ\Privacy\Post_Data::export_votes( $user instanceof \WP_User ? $user->user_email : '' )['data'], 'data', 'item_id' );
		$this->assertSame( 'Positiv', array_column( $items[ "easyq-vote-{$answer->id}" ], 'value', 'name' )['Vote'] ?? null );
		$this->assertArrayHasKey( 'Meldung', array_column( $items[ "easyq-vote-{$question->id}" ], 'value', 'name' ) );
	}
}
