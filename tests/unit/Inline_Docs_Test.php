<?php
/**
 * Tests that the code is documented inline the way core documents its own.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The PHP documentation standards of WordPress ask for a `@since` with a three-part
 * version on every class, function, method, property and constant, and for a docblock with
 * `@since` and one `@param` per argument above every hook; a hook of core fired again is
 * marked with the file of core that documents it. PHPCS checks that a docblock is there, not that
 * it says since when. This test reads `easyq.php`, `uninstall.php` and `includes/`.
 *
 * Does not see whether the version named is the right one, nor a `@param` that describes
 * the wrong argument.
 *
 * @coversNothing
 */
final class Inline_Docs_Test extends TestCase {

	/**
	 * Root of the plugin.
	 */
	private const ROOT = __DIR__ . '/../../';

	/**
	 * Hooks that are neither easyQ's nor core's, and hooks named by a variable: the name as
	 * written, or the file for a variable, to the reason. Core has no rule for them.
	 *
	 * @var array<string, string>
	 */
	private const NOT_CHECKED = array(
		"'wpml_register_single_string'"  => 'The public hook of WPML, also handled by Polylang; documented by WPML.',
		"'wpml_translate_single_string'" => 'The public hook of WPML, also handled by Polylang; documented by WPML.',
		'includes/feeds/class-feeds.php' => 'Feeds::output() fires the hooks of the feeds of core by name, each documented in wp-includes/feed-rss2.php.',
	);

	/**
	 * The PHP files of the plugin: path from its root to the source.
	 *
	 * @return array<string, string>
	 */
	private static function sources(): array {
		$sources = array();
		$root    = (string) realpath( self::ROOT );
		$files   = array( $root . '/easyq.php', $root . '/uninstall.php' );
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		sort( $files );
		foreach ( $files as $file ) {
			$sources[ substr( $file, strlen( $root ) + 1 ) ] = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test without WordPress.
		}
		return $sources;
	}

	/**
	 * The declarations of a source: `kind name` and line to the docblock above, or null.
	 *
	 * @param string $source Source of a PHP file.
	 * @return array<string, ?string>
	 */
	private static function declarations( string $source ): array {
		$found  = array();
		$tokens = token_get_all( $source );
		$doc    = null;
		$braces = 0;
		$parens = 0;
		$skip   = array( T_WHITESPACE, T_COMMENT, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY, T_VAR, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE );
		$next   = static function ( int $from ) use ( $tokens ) {
			for ( $at = $from + 1; isset( $tokens[ $at ] ); $at++ ) {
				if ( ! is_array( $tokens[ $at ] ) || T_WHITESPACE !== $tokens[ $at ][0] ) {
					return $tokens[ $at ];
				}
			}
			return null;
		};
		foreach ( $tokens as $index => $token ) {
			if ( ! is_array( $token ) ) {
				if ( '{' === $token ) {
					++$braces;
				} elseif ( '}' === $token ) {
					--$braces;
				} elseif ( '(' === $token ) {
					++$parens;
				} elseif ( ')' === $token ) {
					--$parens;
				}
				// A type as `?int` or `int|string` stands between the docblock and its property.
				if ( '?' !== $token && '|' !== $token ) {
					$doc = null;
				}
				continue;
			}
			if ( T_DOC_COMMENT === $token[0] ) {
				$doc = $token[1];
				continue;
			}
			if ( T_CURLY_OPEN === $token[0] || T_DOLLAR_OPEN_CURLY_BRACES === $token[0] ) {
				++$braces;
			}
			$kind  = null;
			$named = $next( $index );
			$name  = is_array( $named ) ? $named[1] : '';
			if ( in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) && is_array( $named ) && T_STRING === $named[0] ) {
				$kind = 'class';
			} elseif ( T_FUNCTION === $token[0] && $braces <= 1 && is_array( $named ) && T_STRING === $named[0] ) {
				$kind = 'function';
			} elseif ( T_CONST === $token[0] && $braces <= 1 ) {
				$kind = 'constant';
			} elseif ( T_VARIABLE === $token[0] && 1 === $braces && 0 === $parens ) {
				$kind = 'property';
				$name = $token[1];
			}
			if ( null !== $kind ) {
				$found[ "$kind $name, line {$token[2]}" ] = $doc;
			}
			if ( null !== $kind || ! in_array( $token[0], $skip, true ) ) {
				$doc = null;
			}
		}
		return $found;
	}

	/**
	 * The hooks a source fires: name and line to the comment above the statement and the
	 * number of arguments handed to the callbacks.
	 *
	 * @param string $source Source of a PHP file.
	 * @return array<string, array{doc: string, arguments: int}>
	 */
	private static function hooks( string $source ): array {
		$found = array();
		$lines = explode( "\n", $source );
		foreach ( $lines as $index => $line ) {
			if ( 1 !== preg_match( '/^(?!\s*(?:\/\/|\*)).*\b(do_action|apply_filters)(?:_ref_array)?\(\s*([^,)]+)(.*)$/', $line, $match ) ) {
				continue;
			}
			$doc = '';
			$at  = $index - 1;
			if ( $at >= 0 && str_ends_with( trim( $lines[ $at ] ), '*/' ) ) {
				for ( ; $at >= 0; --$at ) {
					$doc = $lines[ $at ] . "\n" . $doc;
					if ( str_starts_with( trim( $lines[ $at ] ), '/**' ) ) {
						break;
					}
				}
			}
			// Arguments at the top level of the call, the name of the hook left out.
			$depth     = 0;
			$arguments = 0;
			foreach ( str_split( $match[3] ) as $character ) {
				if ( '(' === $character || '[' === $character ) {
					++$depth;
				} elseif ( ')' === $character || ']' === $character ) {
					if ( 0 === $depth ) {
						break;
					}
					--$depth;
				} elseif ( ',' === $character && 0 === $depth ) {
					++$arguments;
				}
			}
			$found[ trim( $match[2] ) . ', line ' . ( $index + 1 ) ] = array(
				'doc'       => $doc,
				'arguments' => $arguments,
			);
		}
		return $found;
	}

	/**
	 * What is wrong with the comment above a hook, or an empty string.
	 *
	 * @param string $name      Name of the hook as written, with its quotes.
	 * @param string $doc       Comment above the statement.
	 * @param int    $arguments Number of arguments handed to the callbacks.
	 * @param string $core      Folder of WordPress, or an empty string where it is not at hand.
	 * @return string
	 */
	private static function hook_problem( string $name, string $doc, int $arguments, string $core ): string {
		if ( 1 === preg_match( '/^[\'"]easyq_/', $name ) ) {
			if ( 1 !== preg_match( '/@since\s+\d+\.\d+\.\d+/', $doc ) ) {
				return 'no @since';
			}
			$params = preg_match_all( '/^\s*\*\s*@param\s/m', $doc );
			return $params === $arguments ? '' : "$params @param for $arguments arguments";
		}
		if ( 1 !== preg_match( '/^[\'"]/', $name ) ) {
			return 'a name from a variable';
		}
		if ( 1 !== preg_match( '/^\s*\/\*\* This (?:action|filter) is documented in (wp-\S+) \*\/\s*$/', $doc, $match ) ) {
			return 'a hook of core without the file that documents it';
		}
		return '' === $core || is_file( $core . $match[1] ) ? '' : 'no such file in WordPress';
	}

	public function test_every_declaration_says_since_when(): void {
		$open  = array();
		$count = 0;
		foreach ( self::sources() as $path => $source ) {
			foreach ( self::declarations( $source ) as $name => $doc ) {
				++$count;
				if ( null === $doc || 1 !== preg_match( '/@since\s+\d+\.\d+\.\d+/', $doc ) ) {
					$open[] = "$path: $name";
				}
			}
		}
		// Measured on 2026-12-07: 2215 declarations.
		$this->assertGreaterThan( 2000, $count );
		$this->assertSame( array(), $open );
	}

	public function test_every_hook_is_documented_as_core_documents_its_hooks(): void {
		// The WordPress the plugin is developed in, where there is one (not in the pipeline).
		$core  = is_file( self::ROOT . '../../../wp-includes/version.php' ) ? (string) realpath( self::ROOT . '../../../' ) . '/' : '';
		$open  = array();
		$used  = array();
		$count = 0;
		foreach ( self::sources() as $path => $source ) {
			foreach ( self::hooks( $source ) as $name => $hook ) {
				++$count;
				$written = (string) preg_replace( '/, line \d+$/', '', $name );
				$problem = self::hook_problem( $written, $hook['doc'], $hook['arguments'], $core );
				if ( isset( self::NOT_CHECKED[ $written ] ) || ( 'a name from a variable' === $problem && isset( self::NOT_CHECKED[ $path ] ) ) ) {
					$key          = isset( self::NOT_CHECKED[ $written ] ) ? $written : $path;
					$used[ $key ] = ( $used[ $key ] ?? 0 ) + 1;
					continue;
				}
				if ( '' !== $problem ) {
					$open[] = "$path: $name: $problem";
				}
			}
		}
		// Measured on 2026-12-07: 23 hooks.
		$this->assertGreaterThan( 20, $count );
		$this->assertSame( array(), $open );
		$this->assertSame( array(), array_diff( array_keys( self::NOT_CHECKED ), array_keys( $used ) ), 'An exception no hook needs.' );
		// The exception for a file covers the two calls of Feeds::output() it names, and no third.
		$this->assertSame( 2, $used['includes/feeds/class-feeds.php'] );
	}

	public function test_the_check_finds_what_is_missing(): void {
		$source = "<?php\n/**\n * A class.\n *\n * @since 1.0.0\n */\nfinal class A extends B {\n\t/**\n\t * A constant.\n\t *\n\t * @since 1.0.0\n\t */\n\tpublic const ONE = 1;\n\n\tconst TWO = 2;\n\n"
			. "\t/**\n\t * A property.\n\t *\n\t * @since 1.0.0\n\t * @var ?int\n\t */\n\tprivate static ?int \$kept = null;\n\n\t/**\n\t * Another.\n\t *\n\t * @var int|string\n\t */\n\tprotected int|string \$other = 1;\n\n"
			. "\t/**\n\t * A method.\n\t *\n\t * @since 1.0\n\t */\n\tpublic function run( int \$a = 1 ): void {\n\t\t\$b = static function ( \$c ) {\n\t\t\treturn \$c;\n\t\t};\n\t\t\$d = A::class;\n\t}\n\n\tprivate function bare(): void {\n\t}\n}\n";
		$open   = array();
		foreach ( self::declarations( $source ) as $name => $doc ) {
			$open[ $name ] = null !== $doc && 1 === preg_match( '/@since\s+\d+\.\d+\.\d+/', $doc );
		}
		$this->assertSame(
			array(
				'class A, line 7'          => true,
				'constant ONE, line 13'    => true,
				'constant TWO, line 15'    => false,
				'property $kept, line 23'  => true,
				'property $other, line 30' => false,
				'function run, line 37'    => false,
				'function bare, line 44'   => false,
			),
			$open
		);

		$hooks = self::hooks( "<?php\n\t\t/**\n\t\t * Fires.\n\t\t *\n\t\t * @since 1.0.0\n\t\t *\n\t\t * @param int \$a A.\n\t\t */\n\t\tdo_action( 'easyq_one', \$a, array( 1, 2 ), f( \$b, \$c ) );\n\t\t// apply_filters( 'easyq_commented', 1 );\n\t\t\$x = apply_filters( \"easyq_{\$type}_two\", new WP_Error() ) ? 1 : g( 2, 3 );\n" );
		$this->assertSame( array( "'easyq_one', line 9", '"easyq_{$type}_two", line 11' ), array_keys( $hooks ) );
		$this->assertSame( 3, $hooks["'easyq_one', line 9"]['arguments'] );
		$this->assertSame( 1, $hooks['"easyq_{$type}_two", line 11']['arguments'] );
		$this->assertSame( '', $hooks['"easyq_{$type}_two", line 11']['doc'] );

		$doc = "/**\n * Filters.\n *\n * @since 1.0.1\n *\n * @param int \$a A.\n * @param int \$b B.\n */\n";
		$this->assertSame( '', self::hook_problem( "'easyq_x'", $doc, 2, '' ) );
		$this->assertSame( '2 @param for 3 arguments', self::hook_problem( "'easyq_x'", $doc, 3, '' ) );
		$this->assertSame( 'no @since', self::hook_problem( '"easyq_{$x}"', str_replace( '@since 1.0.1', '@since soon', $doc ), 2, '' ) );
		$this->assertSame( 'no @since', self::hook_problem( "'easyq_x'", '', 0, '' ) );
		$this->assertSame( 'a hook of core without the file that documents it', self::hook_problem( "'rss_update_period'", $doc, 2, '' ) );
		$this->assertSame( 'a hook of core without the file that documents it', self::hook_problem( "'rss_update_period'", "\t/** This filter is documented in the manual */\n", 1, '' ) );
		$this->assertSame( '', self::hook_problem( "'rss_update_period'", "\t/** This filter is documented in wp-includes/feed-rss2.php */\n", 1, '' ) );
		$this->assertSame( 'no such file in WordPress', self::hook_problem( "'rss_update_period'", "\t/** This filter is documented in wp-includes/not-there.php */\n", 1, __DIR__ . '/' ) );
		$this->assertSame( 'a name from a variable', self::hook_problem( '$hook', '', 0, '' ) );
	}
}
