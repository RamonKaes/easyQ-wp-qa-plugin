<?php
/**
 * Tests that the documentation names what exists and names all of it.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Templates;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;

/**
 * @coversNothing
 */
final class Docs_Test extends Test_Case {

	/**
	 * Blocks that the feature mapping names but that are not built: the updates page shows a question list.
	 *
	 * @var string[]
	 */
	private const PLANNED_BLOCKS = array( 'easyq/updates' );

	/**
	 * Returns the directory of the plugin.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname( __DIR__, 2 ) . '/';
	}

	/**
	 * Returns the contents of the documents, keyed by path below the plugin.
	 *
	 * @return array<string, string>
	 */
	private function documents(): array {
		$documents = array();
		foreach ( array_merge( (array) glob( self::root() . 'docs/*.md' ), array( self::root() . 'README.md', self::root() . 'readme.txt' ) ) as $file ) {
			$documents[ substr( $file, strlen( self::root() ) ) ] = $this->read( $file );
		}
		$this->assertGreaterThan( 4, count( $documents ) );

		return $documents;
	}

	/**
	 * Returns the contents of a file.
	 *
	 * @param string $file Path.
	 * @return string
	 */
	private function read( string $file ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		return (string) file_get_contents( $file );
	}

	/**
	 * Returns the PHP source of the plugin, keyed by path.
	 *
	 * @param string $directory Directory below the plugin.
	 * @return array<string, string>
	 */
	private function sources( string $directory ): array {
		$sources = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::root() . $directory, RecursiveDirectoryIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$sources[ $file->getPathname() ] = $this->read( $file->getPathname() );
			}
		}

		return $sources;
	}

	/**
	 * Lists the paths named in a text that do not exist.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private function missing_paths( string $text ): array {
		preg_match_all( '#`((?:includes|blocks|src|tests|docs|languages|\.github)/[\w./-]+)`#', $text, $matches );

		return array_values( array_filter( array_unique( $matches[1] ), static fn ( string $path ): bool => ! file_exists( self::root() . $path ) ) );
	}

	/**
	 * Tells whether the file of a class of the plugin exists, by the rules of the autoloader.
	 *
	 * @param string $name Class name.
	 * @return bool
	 */
	private function class_file_exists( string $name ): bool {
		$parts = explode( '\\', trim( $name, '\\' ) );
		array_shift( $parts );
		$file      = str_replace( '_', '-', strtolower( (string) array_pop( $parts ) ) );
		$directory = implode( '/', array_map( static fn ( string $part ): string => str_replace( '_', '-', strtolower( $part ) ), $parts ) );
		$base      = self::root() . 'includes/' . ( '' === $directory ? '' : $directory . '/' );

		foreach ( array( 'class-', 'interface-', 'trait-', 'enum-' ) as $prefix ) {
			if ( file_exists( $base . $prefix . $file . '.php' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Lists the classes named in a text that do not exist.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private function missing_classes( string $text ): array {
		preg_match_all( '/\\\\?EasyQ((?:\\\\[A-Z]\w*)+)/', $text, $matches );
		$names = array_map( static fn ( string $name ): string => 'EasyQ' . $name, array_unique( $matches[1] ) );

		return array_values( array_filter( $names, fn ( string $name ): bool => ! defined( $name ) && ! $this->class_file_exists( $name ) && ! str_contains( $name, 'EasyQ\\Tests' ) ) );
	}

	/**
	 * Lists the decision numbers named in a text that the decisions log does not have.
	 *
	 * @param string $text Text.
	 * @param string $log  Document with the decisions log.
	 * @return string[]
	 */
	private function missing_decisions( string $text, string $log ): array {
		preg_match_all( '/^\| (\d+) \|/m', substr( $log, (int) strpos( $log, '## 14. Decisions log' ) ), $known );
		preg_match_all( '/\b[Dd]ecisions? (\d+)(?:(?:, | and |–|-)(\d+))*/', $text, $named );

		return array_values( array_diff( array_unique( array_merge( $named[1], array_filter( $named[2] ) ) ), $known[1] ) );
	}

	/**
	 * Returns the filters the source applies, with dynamic parts as `{name}`.
	 *
	 * @param string $source Source.
	 * @return string[]
	 */
	private function applied_filters( string $source ): array {
		// Every filter easyQ applies: its own, and those of core and others it applies too.
		preg_match_all( '/\bapply_filters(?:_ref_array|_deprecated)?\(\s*[\'"]([a-z][^\'"]+)[\'"]/', $source, $matches );

		return array_map( static fn ( string $name ): string => (string) preg_replace( '/\{\$(\w+)\}/', '{$1}', $name ), $matches[1] );
	}

	/**
	 * Returns a route of the API with its parameters reduced to `{}`.
	 *
	 * @param string $route Route, as registered or as documented.
	 * @return string
	 */
	private function normal_route( string $route ): string {
		$route = (string) preg_replace( array( '/\(\?P<\w+>(?:[^()]|\([^()]*\))*\)/', '/\{\w+\}/' ), '{}', $route );

		return '/' === $route ? $route : rtrim( $route, '/' );
	}

	public function test_paths_classes_and_decisions_of_the_documents_exist(): void {
		$documents = $this->documents();
		$problems  = array();
		foreach ( $documents as $path => $text ) {
			foreach ( $this->missing_paths( $text ) as $missing ) {
				$problems[] = "$path: path $missing";
			}
			foreach ( $this->missing_classes( $text ) as $missing ) {
				$problems[] = "$path: class $missing";
			}
			foreach ( $this->missing_decisions( $text, $documents['docs/feature-mapping.md'] ) as $missing ) {
				$problems[] = "$path: decision $missing";
			}
		}

		$this->assertSame( array(), $problems );
	}

	public function test_covers_annotations_name_existing_classes(): void {
		$sources = $this->sources( 'tests' );
		$this->assertGreaterThan( 30, count( $sources ) );

		$missing = array();
		foreach ( $sources as $path => $source ) {
			preg_match_all( '/@covers\s+(\\\\EasyQ[\w\\\\]+)/', $source, $matches );
			foreach ( $matches[1] as $name ) {
				if ( ! $this->class_file_exists( $name ) ) {
					$missing[] = "$path: $name";
				}
			}
		}

		$this->assertSame( array(), $missing );
	}

	public function test_blocks_patterns_and_binding_sources_in_the_documents_exist(): void {
		$sources = array_keys( get_all_registered_block_bindings_sources() );
		$missing = array();
		$built   = array();
		foreach ( $this->documents() as $path => $text ) {
			preg_match_all( '#`(easyq/[a-z-]+)`#', $text, $matches );
			foreach ( array_unique( $matches[1] ) as $name ) {
				$exists = WP_Block_Type_Registry::get_instance()->is_registered( $name )
					|| WP_Block_Patterns_Registry::get_instance()->is_registered( $name )
					|| in_array( $name, $sources, true );
				if ( $exists && in_array( $name, self::PLANNED_BLOCKS, true ) ) {
					$built[] = $name;
				} elseif ( ! $exists && ! in_array( $name, self::PLANNED_BLOCKS, true ) ) {
					$missing[] = "$path: $name";
				}
			}
		}

		$this->assertSame( array(), $missing );
		$this->assertSame( array(), $built, 'No longer planned: remove them from the list.' );

		// And the other way: every binding source of easyQ is described in the document of hooks.
		$hooks = $this->read( self::root() . 'docs/hooks.md' );
		$own   = array_filter( $sources, static fn ( string $name ): bool => str_starts_with( $name, 'easyq/' ) );
		$this->assertContains( 'easyq/user', $own );
		$this->assertSame( array(), array_values( array_filter( $own, static fn ( string $name ): bool => ! str_contains( $hooks, "binding source `$name`" ) ) ), 'Binding sources without documentation.' );
	}

	public function test_git_archive_and_the_release_archive_leave_out_the_same_paths(): void {
		preg_match_all( '#^/(\S+)\s+export-ignore$#m', $this->read( self::root() . '.gitattributes' ), $ignored );
		$package = json_decode( $this->read( self::root() . 'package.json' ), true );
		$this->assertIsArray( $package );
		$files = (array) ( $package['files'] ?? array() );
		$this->assertContains( 'easyq.php', $files );
		// `plugin-zip` takes its list from npm-packlist, which adds package.json, the main file and,
		// whatever `files` says, the readmes and licences of the root (npm-packlist/index.js).
		$files[] = 'package.json';
		if ( isset( $package['main'] ) ) {
			$files[] = (string) $package['main'];
		}
		foreach ( array_diff( (array) scandir( self::root() ), array( '.', '..' ) ) as $name ) {
			if ( is_file( self::root() . $name ) && preg_match( '/^(?:readme|copying|license|licence|npm-shrinkwrap\.json$)/i', (string) $name ) ) {
				$files[] = (string) $name;
			}
		}
		$files = array_values( array_unique( $files ) );
		$this->assertContains( 'README.md', $files );
		// The paths Git keeps: neither ignored (also locally, in `.git/info/exclude`) nor empty folders.
		$patterns = array( '.git' );
		foreach ( array( '.gitignore', '.git/info/exclude' ) as $list ) {
			if ( is_file( self::root() . $list ) ) {
				$patterns = array_merge( $patterns, (array) preg_split( '/\R/', $this->read( self::root() . $list ) ) );
			}
		}
		$patterns = array_filter( array_map( static fn ( $pattern ): string => trim( (string) $pattern, " /\t" ), $patterns ), static fn ( string $pattern ): bool => '' !== $pattern && '#' !== $pattern[0] );
		$tracked  = array_filter(
			array_diff( (array) scandir( self::root() ), array( '.', '..' ) ),
			static function ( $name ) use ( $patterns ): bool {
				$path = self::root() . $name;
				foreach ( $patterns as $pattern ) {
					if ( fnmatch( $pattern, (string) $name ) ) {
						return false;
					}
				}

				return ! is_dir( $path ) || array() !== array_diff( (array) scandir( $path ), array( '.', '..' ) );
			}
		);

		$this->assertSame( array(), array_values( array_intersect( $ignored[1], $files ) ), 'Shipped paths are not export-ignored.' );
		$this->assertSame( array(), array_values( array_diff( $tracked, $files, $ignored[1] ) ), 'Every path is shipped or export-ignored.' );
		$this->assertStringContainsString( 'plugin-zip', $this->read( self::root() . '.gitattributes' ) );

		// A link of a shipped document leads to a shipped path or away from the archive.
		$dead = array();
		foreach ( array_filter( $files, static fn ( string $name ): bool => str_ends_with( $name, '.md' ) ) as $document ) {
			preg_match_all( '/\]\(([^)\s]+)\)/', $this->read( self::root() . $document ), $links );
			foreach ( $links[1] as $link ) {
				if ( ! preg_match( '#^(?:[a-z][a-z0-9+.-]*:|\#)#i', $link ) && ! in_array( strtok( ltrim( $link, './' ), '/#' ), $files, true ) ) {
					$dead[] = "$document: $link";
				}
			}
		}
		$this->assertSame( array(), $dead, 'Links of the release archive that lead nowhere.' );
	}

	public function test_each_string_has_one_comment_for_translators(): void {
		// make-pot warns of a string with several comments; translators then see only one of them.
		$sources = $this->sources( 'includes' );
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::root() . 'src', RecursiveDirectoryIterator::SKIP_DOTS ) ) as $file ) {
			if ( in_array( $file->getExtension(), array( 'js', 'jsx' ), true ) ) {
				$sources[ $file->getPathname() ] = $this->read( $file->getPathname() );
			}
		}
		$comments = array();
		foreach ( $sources as $source ) {
			preg_match_all( "#/\\* translators: ([^\\n]*?) \\*/\\s*(?:[\\w\\s(,]*?)\\b(?:__|_e|_x|_n|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'#s", $source, $found, PREG_SET_ORDER );
			foreach ( $found as [ , $comment, $text ] ) {
				$comments[ $text ][ $comment ] = true;
			}
		}
		$this->assertGreaterThan( 100, count( $comments ), 'The comments are read.' );

		$this->assertSame( array(), array_map( 'array_keys', array_filter( $comments, static fn ( array $seen ): bool => count( $seen ) > 1 ) ) );
	}

	public function test_docblocks_put_the_description_before_the_tags(): void {
		$sources = array_merge( $this->sources( 'includes' ), array( 'easyq.php' => $this->read( self::root() . 'easyq.php' ) ) );
		$late    = array();
		foreach ( $sources as $path => $source ) {
			preg_match_all( '#/\*\*.*?\*/#s', $source, $blocks );
			foreach ( $blocks[0] as $block ) {
				// After the first tag, a paragraph that is not a tag is description out of place.
				if ( preg_match( '/^\s*\* @\w.*?^\s*\*\n\s*\* [^@\s]/ms', $block ) ) {
					$late[] = basename( (string) $path ) . ': ' . strtok( trim( substr( $block, 3 ) ), "\n" );
				}
			}
		}

		$this->assertSame( array(), $late );
	}

	public function test_queries_are_prepared_in_the_call_that_runs_them(): void {
		// As core writes `$wpdb->query( $wpdb->prepare( ... ) )`: a query prepared apart needs an exception of the coding standards.
		$excepted = array();
		foreach ( array_merge( $this->sources( 'includes' ), array( 'uninstall.php' => $this->read( self::root() . 'uninstall.php' ) ) ) as $path => $source ) {
			if ( preg_match( '/PreparedSQL\.NotPrepared\b/', $source ) ) {
				$excepted[] = basename( (string) $path );
			}
		}

		$this->assertSame( array(), $excepted );
		$this->assertStringContainsString( '$wpdb->query( $wpdb->prepare(', $this->read( self::root() . 'includes/categories/class-categories.php' ) );
	}

	public function test_void_elements_close_themselves(): void {
		// The convention of README.md, as core writes `<br />` and `<input ... />`.
		$sources = $this->sources( 'includes' ) + $this->sources( 'blocks' );
		$open    = array();
		$seen    = 0;
		foreach ( $sources as $path => $source ) {
			preg_match_all( '/<(?:area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr)\b(?:[^>]|(?<=[-=])>)*>/', $source, $tags );
			foreach ( $tags[0] as $tag ) {
				// `<link>` without attributes is the element of a feed; a tag with PHP inside is closed after it.
				if ( '<link>' === $tag || str_contains( $tag, '<?php' ) ) {
					continue;
				}
				++$seen;
				if ( ! str_ends_with( $tag, ' />' ) ) {
					$open[] = basename( (string) $path ) . ': ' . $tag;
				}
			}
		}

		$this->assertGreaterThan( 50, $seen, 'The tags are read.' );
		$this->assertSame( array(), $open );
	}

	public function test_the_types_of_the_tags_are_whole(): void {
		$sources = array_merge(
			$this->sources( 'includes' ),
			array(
				'easyq.php'     => $this->read( self::root() . 'easyq.php' ),
				'uninstall.php' => $this->read( self::root() . 'uninstall.php' ),
			)
		);
		$broken  = array();
		$read    = 0;
		foreach ( $sources as $path => $source ) {
			preg_match_all( '/^\s*\* @(?:param|return|var)\s+(.*)$/m', $source, $tags );
			$read += count( $tags[1] );
			foreach ( $tags[1] as $tag ) {
				// `<` and `>` of a type come in pairs; arrows of the description are no brackets.
				$brackets = str_replace( array( '->', '=>' ), '', $tag );
				if ( substr_count( $brackets, '<' ) !== substr_count( $brackets, '>' ) ) {
					$broken[] = basename( (string) $path ) . ': ' . $tag;
				}
			}
		}

		$this->assertGreaterThan( 1000, $read, 'The tags are read.' );
		$this->assertSame( array(), $broken );
	}

	public function test_methods_said_to_be_called_by_tests_only_have_no_caller_in_the_plugin(): void {
		$sources = array_merge( $this->sources( 'includes' ), array( $this->read( self::root() . 'easyq.php' ), $this->read( self::root() . 'uninstall.php' ) ) );
		$methods = array();
		foreach ( $sources as $source ) {
			preg_match_all( '/\* [^\n]*Only the tests call it.*?\*\/\s*public (?:static )?function (\w+)\(/s', $source, $found );
			$methods = array_merge( $methods, $found[1] );
		}
		$this->assertContains( 'set_current', $methods, 'The docblocks are read.' );

		$called = array();
		foreach ( $methods as $method ) {
			foreach ( $sources as $source ) {
				if ( preg_match( '/(?:->|::)' . $method . '\(/', $source ) ) {
					$called[] = $method;
				}
			}
		}
		$this->assertSame( array(), $called );
	}

	public function test_the_readme_names_every_settings_tab(): void {
		preg_match( '/^In the admin menu under easyQ → Settings\. The tabs are (.*)$/m', $this->read( self::root() . 'readme.txt' ), $faq );
		$this->assertNotEmpty( $faq, 'The FAQ names the settings tabs.' );
		$missing = array_filter( \EasyQ\Settings\Fields::tabs(), static fn ( string $title ): bool => ! str_contains( $faq[1], $title ) );

		$this->assertSame( array(), $missing );
	}

	public function test_the_version_is_one_in_the_header_the_constant_the_readme_and_package_json(): void {
		$readme  = $this->read( self::root() . 'readme.txt' );
		$header  = get_file_data( \EasyQ\PLUGIN_FILE, array( 'version' => 'Version' ) )['version'];
		$package = json_decode( $this->read( self::root() . 'package.json' ), true );
		preg_match( '/^Stable tag:\s*(\S+)$/m', $readme, $stable );

		$this->assertSame( \EasyQ\VERSION, $header );
		$this->assertSame( \EasyQ\VERSION, $stable[1] ?? null, 'The directory offers the version the plugin says it is.' );
		$this->assertSame( \EasyQ\VERSION, is_array( $package ) ? ( $package['version'] ?? null ) : null );
		// The constant static analysis reads in place of the one of easyq.php.
		$this->assertSame( 1, preg_match( "/^const VERSION\\s*= '([^']+)';$/m", $this->read( self::root() . 'tests/phpstan-bootstrap.php' ), $analysed ) );
		$this->assertSame( \EasyQ\VERSION, $analysed[1] ?? null );
		$this->assertMatchesRegularExpression( '/^== Changelog ==\s+= ' . preg_quote( \EasyQ\VERSION, '/' ) . ' =$/m', $readme, 'The changelog starts with the version.' );
		$this->assertMatchesRegularExpression( '/^== Upgrade Notice ==\s+= ' . preg_quote( \EasyQ\VERSION, '/' ) . ' =\n.{1,300}$/m', $readme, 'The upgrade notice of the version has at most 300 characters.' );
		// The release workflow takes the notes of the draft release from changelog.txt, which holds the full list.
		$this->assertMatchesRegularExpression( '/\A== Changelog ==\s+= ' . preg_quote( \EasyQ\VERSION, '/' ) . ' =\n\* \S/', $this->read( self::root() . 'changelog.txt' ), 'changelog.txt starts with an entry for the version.' );
	}

	public function test_the_changelog_names_every_hook_added_since_the_last_release(): void {
		$released = require self::root() . 'tests/fixtures/released-hooks.php';
		$this->assertGreaterThan( 70, count( $released['hooks'] ), 'The hooks of the release are read.' );
		$this->assertTrue( version_compare( $released['version'], \EasyQ\VERSION, '<' ), 'The fixture holds a release before this version.' );

		preg_match_all( '/^\| `(easyq_[a-z0-9_{}$]+)`/m', $this->read( self::root() . 'docs/hooks.md' ), $rows );
		$added = array_values( array_diff( array_unique( $rows[1] ), $released['hooks'] ) );
		preg_match( '/\A== Changelog ==\s+= [^=\n]+ =\n(.*?)(?=\n= |\z)/s', $this->read( self::root() . 'changelog.txt' ), $entry );
		$this->assertNotEmpty( $entry[1] ?? '' );

		// F-457: the entry of 1.0.2 lacked `easyq_search_questions`.
		$missing = array_filter( $added, static fn ( string $hook ): bool => ! str_contains( $entry[1], "`$hook`" ) );
		$this->assertSame( array(), array_values( $missing ), 'changelog.txt names each hook added since ' . $released['version'] . '; after a release, tests/fixtures/released-hooks.php takes its hooks.' );
	}

	public function test_the_readme_has_the_sections_and_headers_of_the_plugin_directory(): void {
		// The readme standard of WordPress.org (https://wordpress.org/plugins/readme.txt) and its validator.
		$readme = $this->read( self::root() . 'readme.txt' );
		foreach ( array( 'Contributors', 'Tags', 'Requires at least', 'Tested up to', 'Requires PHP', 'Stable tag', 'License', 'License URI' ) as $header ) {
			$this->assertMatchesRegularExpression( '/^' . preg_quote( $header, '/' ) . ': \S/m', $readme, $header );
		}
		foreach ( array( 'Description', 'Installation', 'Frequently Asked Questions', 'Screenshots', 'Changelog', 'Upgrade Notice' ) as $section ) {
			$this->assertStringContainsString( "\n== $section ==\n", $readme, $section );
		}
		preg_match( '/^License URI: .+\n\n(.+)$/m', $readme, $short );
		$this->assertLessThanOrEqual( 150, mb_strlen( $short[1] ?? str_repeat( 'x', 151 ) ), 'The short description has at most 150 characters.' );
		$this->assertLessThanOrEqual( 5, count( explode( ',', (string) preg_replace( '/^.*^Tags: ([^\n]*).*$/ms', '$1', $readme ) ) ), 'At most five tags.' );
		$this->assertSame( get_file_data( \EasyQ\PLUGIN_FILE, array( 'php' => 'Requires PHP' ) )['php'], preg_replace( '/^.*^Requires PHP: ([^\n]*).*$/ms', '$1', $readme ) );
		$this->assertSame( get_file_data( \EasyQ\PLUGIN_FILE, array( 'wp' => 'Requires at least' ) )['wp'], preg_replace( '/^.*^Requires at least: ([^\n]*).*$/ms', '$1', $readme ) );
		$this->assertStringNotContainsString( 'not ready', $readme, 'Guideline 16: a plugin in the directory is complete.' );
		// The page How your readme.txt works of the handbook: larger than 10k may result in errors (F-316).
		$this->assertLessThanOrEqual( 10000, strlen( $readme ), 'The readme has at most 10k.' );
		// Where it promises that the data is removed, the readme says what stays: `Uninstaller::uninstall_site()` keeps the images (F-402).
		$this->assertMatchesRegularExpression( '/removes the questions[^\n]+user data of easyQ\. Profile pictures uploaded with easyQ 1\.0 stay in the Media Library\./', $readme );

		// The WordPress.org usernames (F-25), the same in the German readmes that are entered on translate.wordpress.org.
		preg_match( '/^Contributors: (.+)$/m', $readme, $contributors );
		$this->assertSame( 'ramon-kaes', $contributors[1] ?? null );
		foreach ( array( 'de_DE', 'de_DE_formal' ) as $locale ) {
			$this->assertStringContainsString( "\nContributors: ramon-kaes\n", $this->read( self::root() . ".wordpress-org/translations/readme-$locale.txt" ), $locale );
		}
	}

	public function test_every_screenshot_of_the_readme_has_its_picture(): void {
		// `npm run screenshots` makes the pictures (tests/screenshots); the directory numbers them by the captions.
		preg_match( '/^== Screenshots ==\n\n((?:\d+\. .+\n)+)/m', $this->read( self::root() . 'readme.txt' ), $section );
		$this->assertNotEmpty( $section );
		$captions = count( explode( "\n", trim( $section[1] ) ) );
		$pictures = array_map( 'basename', (array) glob( self::root() . '.wordpress-org/screenshot-*.png' ) );
		natsort( $pictures );

		$this->assertSame( array_map( static fn ( int $n ): string => "screenshot-$n.png", range( 1, $captions ) ), array_values( $pictures ) );
	}

	public function test_the_block_reference_names_every_block_and_attribute(): void {
		$text = $this->read( self::root() . 'docs/blocks.md' );
		preg_match_all( '/^### `(easyq\/[a-z-]+)`\n(.*?)(?=^### |\z)/ms', $text, $sections, PREG_SET_ORDER );
		$documented = array();
		foreach ( $sections as [ , $name, $body ] ) {
			preg_match_all( '/^\| `([A-Za-z]+)` \|/m', $body, $attributes );
			$documented[ $name ] = $attributes[1];
		}

		$registered = array();
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( str_starts_with( $name, 'easyq/' ) ) {
				$metadata            = wp_json_file_decode( self::root() . 'blocks/' . substr( $name, 6 ) . '/block.json', array( 'associative' => true ) );
				$registered[ $name ] = array_keys( is_array( $metadata ) ? (array) ( $metadata['attributes'] ?? array() ) : array() );
			}
		}
		ksort( $documented );
		ksort( $registered );

		$this->assertSame( $registered, $documented, 'docs/blocks.md lists each block with the attributes of its block.json.' );
	}

	public function test_the_command_document_names_every_tool_and_flag(): void {
		$doc = (string) ( new \ReflectionMethod( \EasyQ\CLI\Command::class, 'recalc' ) )->getDocComment();
		preg_match( '/options:\n((?:\s*\*\s+- [a-z-]+\n)+)/', $doc, $options );
		preg_match_all( '/- ([a-z-]+)/', $options[1] ?? '', $tools );
		preg_match_all( '/\[--([a-z-]+)\]/', $doc, $flags );
		$text = $this->read( self::root() . 'docs/cli.md' );
		preg_match_all( '/^\| `([a-z-]+)` \|/m', $text, $rows );

		$this->assertNotEmpty( $tools[1] );
		$this->assertSame( array_merge( $tools[1], array_map( static fn ( string $flag ): string => "--$flag", $flags[1] ) ), $rows[1] );
	}

	public function test_the_theming_document_names_every_template(): void {
		preg_match_all( '/^\| `(easyq-[a-z-]+)` \|/m', $this->read( self::root() . 'docs/theming.md' ), $rows );

		$this->assertSame( array_keys( ( new Templates( Block_Context::router() ) )->definitions() ), $rows[1] );
	}

	public function test_the_data_document_names_every_table_option_and_event(): void {
		global $wpdb;
		$text  = $this->read( self::root() . 'docs/data.md' );
		$names = array_map( static fn ( string $table ): string => substr( $table, strlen( $wpdb->prefix ) ), Schema::table_names( $wpdb->prefix ) );
		preg_match_all( '/^\| `(easyq_[a-z]+)` \|/m', $text, $tables );
		$listed = array_values( array_intersect( $tables[1], $names ) );
		sort( $names );
		sort( $listed );
		$this->assertSame( $names, $listed, 'docs/data.md names every table.' );

		// Every option the plugin names, read from its constants (`*OPTION*` with a text as value), so
		// that a new option without a line here fails (F-456); arrays such as Installer::REMOVED_OPTIONS
		// are lists of other names.
		$options = array();
		foreach ( $this->sources( 'includes' ) as $path => $source ) {
			preg_match_all( "/const\\s+(\\w*OPTION\\w*)\\s*=\\s*'([^']+)'/", $source, $found, PREG_SET_ORDER );
			foreach ( $found as $constant ) {
				$options[ $constant[2] ] = basename( $path ) . ' ' . $constant[1];
			}
		}
		$this->assertGreaterThanOrEqual( 13, count( $options ), 'The constants are read.' );
		$this->assertArrayHasKey( \EasyQ\Database\Installer::SITES_OPTION, $options );
		foreach ( $options as $name => $constant ) {
			$this->assertStringContainsString( "`$name", $text, "docs/data.md names $name ($constant)." );
		}
		$this->assertSame( array(), array_values( array_diff( array_filter( $tables[1], static fn ( string $name ): bool => ! str_starts_with( $name, 'easyq_settings' ) ), $names, array_keys( $options ) ) ), 'Only tables and options in the tables of docs/data.md.' );

		foreach ( array( \EasyQ\Database\Installer::REMOVED_ATTACHMENT_META, \EasyQ\Privacy\IP_Retention::CRON_HOOK ) as $name ) {
			$this->assertStringContainsString( "`$name", $text, "docs/data.md names $name." );
		}
	}

	public function test_every_parameter_and_setting_of_the_rest_api_is_documented(): void {
		$document = $this->read( self::root() . 'docs/rest-api.md' );
		$missing  = array();
		foreach ( rest_get_server()->get_routes( 'easyq/v1' ) as $route => $handlers ) {
			// The parameters of the path are named by the path.
			preg_match_all( '/\(\?P<(\w+)>/', $route, $path );
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( (array) ( $handler['args'] ?? array() ) ) as $arg ) {
					if ( 'namespace' !== $arg && ! in_array( $arg, $path[1], true ) && ! str_contains( $document, "`$arg`" ) ) {
						$missing[] = "$route: $arg";
					}
				}
			}
		}
		foreach ( array_keys( get_registered_settings() ) as $setting ) {
			if ( str_starts_with( $setting, 'easyq_' ) && ! str_contains( $document, "`$setting`" ) ) {
				$missing[] = "setting $setting";
			}
		}

		$this->assertSame( array(), array_values( array_unique( $missing ) ) );
	}

	public function test_filters_and_events_match_the_hooks_document(): void {
		$hooks  = $this->read( self::root() . 'docs/hooks.md' );
		$source = implode( "\n", $this->sources( 'includes' ) );

		$applied = array_unique( $this->applied_filters( $source ) );
		$this->assertContains( 'easyq_client_ip', $applied );
		$this->assertSame( array(), array_values( array_filter( $applied, static fn ( string $name ): bool => ! str_contains( $hooks, "`$name`" ) ) ), 'Filters without documentation.' );

		$filters = substr( $hooks, (int) strpos( $hooks, '## Filters' ) );
		$filters = substr( $filters, 0, (int) strpos( $filters, "\n## ", 1 ) );
		preg_match_all( '/^\| `(easyq_[^`]+)` \|/m', $filters, $documented );
		preg_match_all( '/\bdo_action(?:_ref_array|_deprecated)?\(\s*[\'"]([a-z][^\'"]+)[\'"]/', $source, $actions );
		// Every action fired with a name of its own is documented: those of others, and easyQ's own
		// (`easyq_event` and the events, whose dynamic `easyq_{event}` stands for the list below).
		$literal = array_filter( array_unique( $actions[1] ), static fn ( string $name ): bool => ! str_contains( $name, '{' ) );
		$this->assertContains( 'easyq_event', $literal );
		$this->assertSame( array(), array_values( array_filter( $literal, static fn ( string $name ): bool => ! str_contains( $hooks, "`$name`" ) ) ), 'Actions easyQ fires without documentation.' );
		$this->assertNotSame( array(), $documented[1] );
		$this->assertSame( array(), array_values( array_diff( $documented[1], $applied ) ), 'Documented filters that do not exist.' );

		// The events of the plugin are one list, which dispatch() holds every event to; each row of
		// the document names the actions and, in the same order, the events of Question2Answer.
		preg_match_all( '/Events::dispatch\(\s*\'(\w+)\'/', $source, $events );
		$this->assertSame( array(), array_values( array_diff( array_unique( $events[1] ), array_keys( \EasyQ\Events\Events::HOOKS ) ) ), 'Events missing from Events::HOOKS.' );
		$section = substr( $hooks, (int) strpos( $hooks, '## Events' ) );
		$section = substr( $section, 0, (int) strpos( $section, "\n## ", 1 ) );
		preg_match_all( '/^\| (`easyq_[^|]+) \| ([^|]+) \|/m', $section, $cells, PREG_SET_ORDER );
		$documented = array();
		foreach ( $cells as [ , $actions, $names ] ) {
			preg_match_all( '/`easyq_([a-z_]+)`/', $actions, $action );
			preg_match_all( '/`([a-z_]+)`/', $names, $name );
			$this->assertCount( count( $action[1] ), $name[1], $actions );
			$documented += array_combine( $name[1], $action[1] );
		}
		ksort( $documented );
		$expected = \EasyQ\Events\Events::HOOKS;
		ksort( $expected );
		$this->assertSame( $expected, $documented, 'Events of the document and of Events::HOOKS.' );
		$this->assertGreaterThan( 70, count( \EasyQ\Events\Events::HOOKS ) );
	}

	/**
	 * Section 7 of the mapping lists the events of Question2Answer that easyQ fires; each is an
	 * event of `Events::HOOKS`, and each event of the list is in the section (F-391: `search`
	 * stood in the mapping and was fired nowhere).
	 */
	public function test_the_events_of_the_mapping_are_the_events_of_the_plugin(): void {
		$mapping = $this->read( dirname( __DIR__, 2 ) . '/docs/feature-mapping.md' );
		$section = substr( $mapping, (int) strpos( $mapping, '## 7. Events' ) );
		$table   = substr( $section, (int) strpos( $section, '| Group | Events |' ) );
		$table   = substr( $table, 0, (int) strpos( $table, "\n\n" ) );
		preg_match_all( '/`([a-z{},_]+)`/', $table, $names );
		$listed = array();
		foreach ( $names[1] as $name ) {
			if ( 1 === preg_match( '/^\{([a-z,]+)\}(_[a-z_]+)$/', $name, $parts ) ) {
				foreach ( explode( ',', $parts[1] ) as $prefix ) {
					$listed[] = $prefix . $parts[2];
				}
			} else {
				$listed[] = $name;
			}
		}
		$this->assertGreaterThan( 60, count( $listed ) );
		$this->assertSame( array(), array_values( array_diff( $listed, array_keys( \EasyQ\Events\Events::HOOKS ) ) ), 'Events of the mapping that easyQ does not fire.' );

		// The favorites of questions, tags and categories are new names next to those of users.
		$own = array( 'q_favorite', 'q_unfavorite', 'tag_favorite', 'tag_unfavorite', 'cat_favorite', 'cat_unfavorite' );
		$this->assertSame( array(), array_values( array_diff( array_keys( \EasyQ\Events\Events::HOOKS ), $listed, $own ) ), 'Events of easyQ that the mapping does not list.' );

		// And each event of the list is dispatched somewhere.
		$source = '';
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/includes', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$source .= $this->read( $file->getPathname() );
		}
		$unfired = array_values( array_filter( array_keys( \EasyQ\Events\Events::HOOKS ), static fn ( string $event ): bool => ! str_contains( $source, "'" . $event . "'" ) ) );
		$this->assertSame( array( 'search' ), array_values( array_intersect( array( 'search' ), array_keys( \EasyQ\Events\Events::HOOKS ) ) ) );
		$this->assertLessThan( 30, count( $unfired ), 'Events built from a type (q_, a_, c_) are not named literally; the others are.' );
		$this->assertNotContains( 'search', $unfired );
	}

	public function test_actions_are_named_as_core_names_its_actions(): void {
		$wrong = array();
		foreach ( \EasyQ\Events\Events::HOOKS as $event => $hook ) {
			$parts = explode( '_', $hook );
			// Written out (no `q`, `a`, `c`, `u`, `cat`, `clearflags`), verb first, `before_` as a prefix
			// as in `before_delete_post`, and no name of core's own actions.
			$short = array_intersect( $parts, array( 'q', 'a', 'c', 'u', 'cat', 'clearflags', 'nil' ) );
			if ( 1 !== preg_match( '/^[a-z]+(?:_[a-z]+)+$/', $hook ) || array() !== $short || in_array( 'before', array_slice( $parts, 1 ), true ) ) {
				$wrong[] = "$event: $hook";
			}
			if ( 'before' === $parts[0] && ! in_array( 'deleted_' . implode( '_', array_slice( $parts, 2 ) ), \EasyQ\Events\Events::HOOKS, true ) ) {
				$wrong[] = "$event: $hook without its deleted_";
			}
		}
		$core = array( 'user_register', 'wp_login', 'wp_logout', 'wp_set_password', 'password_reset', 'after_password_reset', 'delete_user', 'deleted_user' );
		$this->assertSame( array(), $wrong );
		$this->assertSame( array(), array_values( array_intersect( \EasyQ\Events\Events::HOOKS, $core ) ) );

		// Every listener of easyQ waits on an action easyQ fires.
		preg_match_all( '/add_action\(\s*\'easyq_([a-z_]+)\'/', implode( "\n", $this->sources( 'includes' ) ), $listened );
		$fired = array_merge( array_values( \EasyQ\Events\Events::HOOKS ), array( 'event' ) );
		$this->assertNotSame( array(), $listened[1] );
		$this->assertSame( array(), array_values( array_filter( array_unique( $listened[1] ), static fn ( string $name ): bool => ! in_array( $name, $fired, true ) ) ), 'Listeners of actions that are not fired.' );

		// The dynamic action is documented as core documents its own: the dynamic portion, and every name.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		$source = (string) file_get_contents( self::root() . 'includes/events/class-events.php' );
		$this->assertStringContainsString( 'The dynamic portion of the hook name, `$hook`, refers to', $source );
		$this->assertStringContainsString( 'Possible hook names include:', $source );
		foreach ( \EasyQ\Events\Events::HOOKS as $hook ) {
			$this->assertStringContainsString( "*  - `easyq_{$hook}`\n", $source );
		}
	}

	public function test_routes_match_the_rest_api_document(): void {
		$routes = array();
		foreach ( array_keys( rest_get_server()->get_routes( 'easyq/v1' ) ) as $route ) {
			$routes[] = $this->normal_route( '/' . ltrim( substr( $route, strlen( '/easyq/v1' ) ), '/' ) );
		}
		$routes = array_values( array_diff( array_unique( $routes ), array( '/' ) ) );

		$document = $this->read( self::root() . 'docs/rest-api.md' );
		preg_match_all( '/^\| ([^|]*) \|/m', substr( $document, (int) strpos( $document, '## Endpoints' ) ), $cells );
		preg_match_all( '#/[a-z][\w/{}-]*#', implode( "\n", $cells[1] ), $named );
		$documented = array_unique( array_map( array( $this, 'normal_route' ), $named[0] ) );

		$this->assertGreaterThan( 20, count( $routes ) );
		$this->assertSame( array(), array_values( array_diff( $routes, $documented ) ), 'Routes without documentation.' );
		$this->assertSame( array(), array_values( array_diff( $documented, $routes ) ), 'Documented routes that do not exist.' );

		// And the methods of each route, as the server has them and as the first cell names them.
		$served = array();
		foreach ( rest_get_server()->get_routes( 'easyq/v1' ) as $route => $handlers ) {
			$path = $this->normal_route( '/' . ltrim( substr( $route, strlen( '/easyq/v1' ) ), '/' ) );
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( (array) ( $handler['methods'] ?? array() ) ) as $method ) {
					if ( '/' !== $path && 'HEAD' !== $method ) {
						$served[] = "$method $path";
					}
				}
			}
		}
		$named = array();
		foreach ( $cells[1] as $cell ) {
			// `GET`, `PUT`/`PATCH /a/{id}`: methods without a path belong to the next path.
			$pending = array();
			preg_match_all( '/`([^`]*)`/', $cell, $parts );
			foreach ( $parts[1] as $part ) {
				preg_match_all( '/\b(GET|POST|PUT|PATCH|DELETE)\b/', $part, $methods );
				$pending = array_merge( $pending, $methods[1] );
				if ( preg_match( '#/[a-z][\w/{}-]*#', $part, $path ) ) {
					foreach ( $pending as $method ) {
						$named[] = $method . ' ' . $this->normal_route( $path[0] );
					}
					$pending = array();
				}
			}
		}
		$served = array_values( array_unique( $served ) );
		$named  = array_values( array_unique( $named ) );
		sort( $served );
		sort( $named );
		$this->assertContains( 'PATCH /posts/{}/vote', $served );
		$this->assertSame( $served, $named, 'The methods of the routes as documented.' );
	}

	public function test_the_values_route_parameters_take_are_documented(): void {
		$document = $this->read( self::root() . 'docs/rest-api.md' );
		$row      = static function ( string $route ) use ( $document ): string {
			// Every row of the route, one per method.
			preg_match_all( '/^\| (?:`[A-Z]+`(?:\/|, |; | or ))*`[A-Z]+ ' . preg_quote( $route, '/' ) . '` \|.*$/m', $document, $match );
			return implode( "\n", $match[0] );
		};
		$missing  = array();

		foreach ( array_keys( \EasyQ\Tools\Tools::STEPS ) as $tool ) {
			if ( ! str_contains( $row( '/tools/{tool}' ), '`' . $tool . '`' ) ) {
				$missing[] = "tool $tool";
			}
		}
		// The fields that change a post besides its text, in the row of its route.
		foreach ( array( 'questions', 'answers', 'comments' ) as $base ) {
			foreach ( rest_get_server()->get_routes( 'easyq/v1' )[ '/easyq/v1/' . $base . '/(?P<id>\d+)' ] ?? array() as $handler ) {
				if ( empty( ( $handler['methods'] ?? array() )['PATCH'] ) ) {
					continue;
				}
				foreach ( array_intersect( array_keys( (array) $handler['args'] ), array( 'status', 'author', 'selected_answer', 'closed', 'duplicate_of', 'note' ) ) as $arg ) {
					if ( ! str_contains( $row( '/' . $base . '/{id}' ), '`' . $arg . '`' ) && ! str_contains( $row( '/questions/{id}' ), '`' . $arg . '`' ) ) {
						$missing[] = "field $arg of $base";
					}
				}
			}
		}
		// Path parameters that list their values, such as `(?P<action>start|cancel|test)`.
		foreach ( array_keys( rest_get_server()->get_routes( 'easyq/v1' ) ) as $route ) {
			if ( preg_match_all( '/\(\?P<(\w+)>([a-z_-]+(?:\|[a-z_-]+)+)\)/', $route, $lists, PREG_SET_ORDER ) ) {
				foreach ( $lists as [ , , $values ] ) {
					foreach ( explode( '|', $values ) as $value ) {
						if ( ! str_contains( $document, '/' . $value . '`' ) && ! str_contains( $document, '`' . $value . '`' ) ) {
							$missing[] = "value $value of $route";
						}
					}
				}
			}
		}

		$this->assertNotSame( '', $row( '/tools/{tool}' ) );
		$this->assertSame( array(), $missing );
	}

	public function test_the_inventory_commands_of_the_review_find_what_they_look_for(): void {
		$review = $this->read( self::root() . 'docs/review.md' );
		$start  = (int) strpos( $review, '```bash', (int) strpos( $review, '## Entry classes' ) );
		$block  = substr( $review, $start + 7, (int) strpos( $review, '```', $start + 7 ) - $start - 7 );
		$lines  = array_values( array_filter( array_map( 'trim', explode( "\n", $block ) ) ) );
		$empty  = array();

		foreach ( $lines as $index => $line ) {
			$command = trim( (string) preg_replace( '/\s+#.*$/', '', $line ) );
			if ( str_starts_with( $command, 'grep' ) && ! str_contains( $command, ' -' ) ) {
				$empty[] = "no options: $command";
			}
			// Fixed strings, so that a shell whose grep reads `$` as an anchor finds the same.
			if ( str_contains( $command, 'grep' ) && 1 !== preg_match( '/grep -\w*F/', $command ) ) {
				$empty[] = "not fixed strings: $command";
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- Runs the commands of the document in a test.
			$output = (string) shell_exec( 'cd ' . escapeshellarg( self::root() ) . ' && ' . $command . ' 2>/dev/null' );
			$last   = count( $lines ) - 1 === $index;
			if ( $last ? '' !== trim( $output ) : '' === trim( $output ) ) {
				$empty[] = ( $last ? 'not empty: ' : 'empty: ' ) . $command;
			}
		}

		$this->assertGreaterThan( 15, count( $lines ) );
		$this->assertSame( array(), $empty );

		// Every way into the plugin that core registers is searched for: each function of core
		// named register_* the plugin calls (but registering a user, which is no way in).
		$called = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . 'includes', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'php' === $file->getExtension() && preg_match_all( '/(?<![>:\w$])(register_\w+)\s*\(/', $this->read( $file->getPathname() ), $found ) ) {
				$called = array_merge( $called, $found[1] );
			}
		}
		// Functions of core, not of the plugin and not of PHP.
		$core = array_filter(
			array_unique( $called ),
			static fn ( string $name ): bool => function_exists( $name ) && ( new \ReflectionFunction( $name ) )->isUserDefined() && ! str_contains( (string) ( new \ReflectionFunction( $name ) )->getFileName(), '/plugins/' )
		);
		// `grep -F` finds a name that starts with a searched string.
		preg_match_all( "/-e '([^']+)'/", $block, $searched );
		$missing = array_values(
			array_filter(
				array_diff( $core, array( 'register_new_user' ) ),
				static fn ( string $name ): bool => array() === array_filter( $searched[1], static fn ( string $text ): bool => str_starts_with( $name . '(', $text ) )
			)
		);
		$this->assertContains( 'register_block_bindings_source', $core );
		$this->assertSame( array(), $missing );
	}

	public function test_templates_are_in_the_feature_mapping(): void {
		$mapping     = $this->read( self::root() . 'docs/feature-mapping.md' );
		$definitions = ( new Templates( Block_Context::router() ) )->definitions();
		$this->assertGreaterThan( 10, count( $definitions ) );

		$this->assertSame( array(), array_values( array_filter( array_keys( $definitions ), static fn ( string $slug ): bool => ! str_contains( $mapping, "`$slug`" ) ) ) );
	}

	public function test_the_checks_find_what_is_missing(): void {
		$this->assertSame( array( 'includes/not-there.php' ), $this->missing_paths( '`includes/not-there.php` and `includes/class-plugin.php`' ) );
		$this->assertSame( array( 'EasyQ\\Not\\There' ), $this->missing_classes( '`EasyQ\\Not\\There` and `EasyQ\\Posts\\Post` and `EasyQ\\REST\\Controller::context()`' ) );
		$log = "## 14. Decisions log\n| 1 | a |\n| 2 | b |\n";
		$this->assertSame( array( '9' ), $this->missing_decisions( 'decision 1, decisions 2 and 9', $log ) );
		$this->assertSame( array( 'easyq_email_{name}', 'easyq_a', 'other' ), $this->applied_filters( 'apply_filters( "easyq_email_{$name}", $a ); apply_filters( \'easyq_a\', 1 ); apply_filters( \'other\', 1 );' ), 'Filters of others count too.' );
		$this->assertSame( array( 'easyq_b', 'easyq_c' ), $this->applied_filters( 'apply_filters_ref_array( \'easyq_b\', array( 1 ) ); apply_filters_deprecated( \'easyq_c\', array( 1 ), \'0.2.0\' );' ), 'Every form of applying a filter counts.' );
		$this->assertSame( '/posts/{}/actions/{}', $this->normal_route( '/posts/(?P<id>[\d]+)/actions/(?P<action>[a-z_]+)' ) );
		$this->assertSame( '/posts/{}', $this->normal_route( '/posts/{id}' ) );
	}
}
