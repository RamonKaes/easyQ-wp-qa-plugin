<?php
/**
 * Tests that the plugin calls nothing of WordPress that its minimum version lacks.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionFunction;

/**
 * The header of the plugin promises a minimum version of WordPress. Every function, class
 * and static method of core that the code names has to be in core since that version, and
 * must be neither deprecated nor private to core (`@access private`: "not supposed to be used
 * by extenders", F-367) in the WordPress the tests run on: all three are read from the docblocks
 * of `wp-includes/` and `wp-admin/` (`@since`, `@deprecated`, `@access`), as the code reference does.
 * A function that is defined nowhere, neither in PHP nor in core nor in the plugin, fails as
 * well, so the run on the minimum version sees a newer function whatever its docblock says.
 *
 * Does not see: methods called on an object (`$wpdb->…`, `$screen->…`), methods a core class
 * inherits, hooks, constants, parameters added to an older function, and block or script
 * APIs. PHPCS (`minimum_wp_version`) knows the deprecations of the WordPress versions before
 * its own release only; this test reads those of the WordPress it runs on.
 *
 * @coversNothing
 */
final class Core_Since_Test extends Test_Case {

	/**
	 * Names the plugin may use although they are newer than the minimum version or
	 * deprecated: name (lower case, a method with its class and two colons) to the reason, which says
	 * how the code keeps working without it. Each has to be used and has to need its entry.
	 *
	 * @var array<string, string>
	 */
	private const GUARDED = array();

	/**
	 * What core defines, read once.
	 *
	 * @var array{functions: array<string, array{since: ?string, deprecated: bool, private: bool}>, classes: array<string, array{since: ?string, deprecated: bool, private: bool}>, methods: array<string, array{since: ?string, deprecated: bool, private: bool}>}|null
	 */
	private static ?array $core = null;

	/**
	 * PHP files below a directory.
	 *
	 * @param string $directory Directory.
	 * @return string[]
	 */
	private static function php_files( string $directory ): array {
		$files = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * What the docblock above a declaration says: the first `@since` and whether it is deprecated.
	 *
	 * Core separates the docblock from the declaration by attributes (`#[AllowDynamicProperties]`)
	 * and now and then by an empty line.
	 *
	 * @param string[] $lines Lines of the file.
	 * @param int      $index Index of the line of the declaration.
	 * @return array{since: ?string, deprecated: bool, private: bool}
	 */
	private static function doc( array $lines, int $index ): array {
		$at = $index - 1;
		while ( $at >= 0 && ( '' === trim( $lines[ $at ] ) || str_starts_with( trim( $lines[ $at ] ), '#[' ) ) ) {
			--$at;
		}
		if ( $at < 0 || '*/' !== trim( $lines[ $at ] ) ) {
			return array(
				'since'      => null,
				'deprecated' => false,
				'private'    => false,
			);
		}
		$text = '';
		for ( ; $at >= 0; --$at ) {
			$text = $lines[ $at ] . "\n" . $text;
			if ( str_starts_with( trim( $lines[ $at ] ), '/**' ) ) {
				break;
			}
		}
		return array(
			'since'      => 1 === preg_match( '/@since\s+(?:MU \()?(\d+\.\d+(?:\.\d+)?)/', $text, $match ) ? $match[1] : null,
			'deprecated' => 1 === preg_match( '/^\s*\*\s*@deprecated\b/m', $text ),
			'private'    => 1 === preg_match( '/^\s*\*\s*@access\s+private\b/m', $text ),
		);
	}

	/**
	 * Functions, classes and methods a source declares, each with its docblock.
	 *
	 * Core indents nothing at the top level and closes a class with a brace in the first
	 * column, so the lines say where a class ends.
	 *
	 * @param string $source Source of a PHP file.
	 * @return array{functions: array<string, array{since: ?string, deprecated: bool, private: bool}>, classes: array<string, array{since: ?string, deprecated: bool, private: bool}>, methods: array<string, array{since: ?string, deprecated: bool, private: bool}>}
	 */
	private static function declarations( string $source ): array {
		$found = array(
			'functions' => array(),
			'classes'   => array(),
			'methods'   => array(),
		);
		$lines = explode( "\n", $source );
		$class = null;
		foreach ( $lines as $index => $line ) {
			if ( 1 === preg_match( '/^(?:final |abstract )*(?:class|interface|trait) (\w+)/', $line, $match ) ) {
				$class                      = strtolower( $match[1] );
				$found['classes'][ $class ] = self::doc( $lines, $index );
			} elseif ( '}' === rtrim( $line ) ) {
				$class = null;
			} elseif ( 1 === preg_match( '/^(\t*)(?:(?:final|abstract|public|protected|private|static) )*function &?(\w+)\s*\(/', $line, $match ) ) {
				$name = strtolower( $match[2] );
				if ( null !== $class && '' !== $match[1] ) {
					$found['methods'][ $class . '::' . $name ] = self::doc( $lines, $index );
				} elseif ( null === $class ) {
					$found['functions'][ $name ] = self::doc( $lines, $index );
				}
			}
		}
		return $found;
	}

	/**
	 * What the WordPress of this run defines.
	 *
	 * A name declared twice (`wp-admin/includes/noop.php` repeats functions without a
	 * docblock) keeps the declaration that says since when.
	 *
	 * @return array{functions: array<string, array{since: ?string, deprecated: bool, private: bool}>, classes: array<string, array{since: ?string, deprecated: bool, private: bool}>, methods: array<string, array{since: ?string, deprecated: bool, private: bool}>}
	 */
	private static function core(): array {
		if ( null === self::$core ) {
			self::$core = array(
				'functions' => array(),
				'classes'   => array(),
				'methods'   => array(),
			);
			$files      = array_merge( (array) glob( ABSPATH . '*.php' ), self::php_files( ABSPATH . 'wp-admin' ), self::php_files( ABSPATH . WPINC ) );
			foreach ( $files as $file ) {
				foreach ( self::declarations( (string) file_get_contents( (string) $file ) ) as $kind => $names ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					foreach ( $names as $name => $doc ) {
						if ( ! isset( self::$core[ $kind ][ $name ] ) || null === self::$core[ $kind ][ $name ]['since'] ) {
							self::$core[ $kind ][ $name ] = $doc;
						}
					}
				}
			}
		}
		return self::$core;
	}

	/**
	 * The names a source uses and declares.
	 *
	 * @param string $source Source of a PHP file.
	 * @return array{functions: string[], classes: string[], methods: string[], own: string[]}
	 */
	private static function names( string $source ): array {
		$names  = array(
			'functions' => array(),
			'classes'   => array(),
			'methods'   => array(),
			'own'       => array(),
		);
		$tokens = array_values(
			array_filter(
				token_get_all( $source ),
				static fn ( $token ): bool => ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
			)
		);
		$id     = static fn ( $token ) => is_array( $token ) ? $token[0] : $token;
		foreach ( $tokens as $index => $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) ) {
				continue;
			}
			$name = strtolower( ltrim( $token[1], '\\' ) );
			if ( str_contains( $name, '\\' ) ) {
				continue;
			}
			$before = $id( $tokens[ $index - 1 ] ?? null );
			$after  = $id( $tokens[ $index + 1 ] ?? null );
			if ( in_array( $before, array( T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) ) {
				$names['own'][] = $name;
			} elseif ( in_array( $before, array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_CONST ), true ) ) {
				continue;
			} elseif ( T_DOUBLE_COLON === $after ) {
				$names['classes'][] = $name;
				$member             = $tokens[ $index + 2 ] ?? null;
				if ( is_array( $member ) && T_STRING === $member[0] && '(' === ( $tokens[ $index + 3 ] ?? null ) ) {
					$names['methods'][] = $name . '::' . strtolower( $member[1] );
				}
			} elseif ( in_array( $before, array( T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF ), true ) ) {
				$names['classes'][] = $name;
			} elseif ( '(' === $after ) {
				$names['functions'][] = $name;
			}
		}
		return $names;
	}

	/**
	 * A version with three parts, so that `6.7` and `6.7.0` compare as equal.
	 *
	 * @param string $version Version.
	 * @return string
	 */
	private static function three_parts( string $version ): string {
		return implode( '.', array_slice( array_merge( explode( '.', $version ), array( '0', '0' ) ), 0, 3 ) );
	}

	/**
	 * What is wrong with using a name of core, or an empty string.
	 *
	 * @param array{since: ?string, deprecated: bool, private: bool} $doc     What its docblock says.
	 * @param string                                                 $minimum Minimum version of the plugin.
	 * @return string
	 */
	private static function problem( array $doc, string $minimum ): string {
		if ( $doc['deprecated'] ) {
			return 'deprecated';
		}
		if ( $doc['private'] ) {
			return 'private to core';
		}
		if ( null === $doc['since'] ) {
			return 'core does not say since when';
		}
		return version_compare( self::three_parts( $doc['since'] ), self::three_parts( $minimum ), '>' ) ? 'since ' . $doc['since'] : '';
	}

	/**
	 * The minimum version of WordPress, from the header of the plugin.
	 *
	 * @return string
	 */
	private static function minimum(): string {
		return 1 === preg_match( '/^ \* Requires at least:\s*(\S+)$/m', (string) file_get_contents( dirname( __DIR__, 2 ) . '/easyq.php' ), $match ) ? $match[1] : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * The names of core the plugin uses, each with what is wrong with it.
	 *
	 * @return array{checked: array<string, string>, problems: array<string, string>}
	 */
	private static function findings(): array {
		$root  = dirname( __DIR__, 2 );
		$used  = array();
		$own   = array();
		$files = array_merge( array( $root . '/easyq.php', $root . '/uninstall.php' ), self::php_files( $root . '/includes' ) );
		foreach ( $files as $file ) {
			$names = self::names( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$own   = array_merge( $own, $names['own'] );
			foreach ( array( 'functions', 'classes', 'methods' ) as $kind ) {
				foreach ( $names[ $kind ] as $name ) {
					$used[ $kind ][ $name ] ??= substr( $file, strlen( $root ) + 1 );
				}
			}
		}
		$own      = array_flip( $own );
		$core     = self::core();
		$minimum  = self::minimum();
		$checked  = array();
		$problems = array();
		foreach ( $used as $kind => $names ) {
			foreach ( $names as $name => $file ) {
				// A class of the plugin may be named like one of a library core bundles.
				if ( isset( $own[ explode( '::', $name )[0] ] ) ) {
					continue;
				}
				$internal = 'functions' === $kind && function_exists( $name ) && ( new ReflectionFunction( $name ) )->isInternal();
				if ( $internal ) {
					continue;
				}
				if ( isset( $core[ $kind ][ $name ] ) ) {
					$checked[ $name ] = self::problem( $core[ $kind ][ $name ], $minimum );
				} elseif ( 'functions' === $kind ) {
					$checked[ $name ] = 'defined nowhere';
				} else {
					continue;
				}
				if ( '' !== $checked[ $name ] && ! isset( self::GUARDED[ $name ] ) ) {
					$problems[ $name ] = $checked[ $name ] . ' (' . $file . ')';
				}
			}
		}
		return array(
			'checked'  => $checked,
			'problems' => $problems,
		);
	}

	public function test_what_the_plugin_names_of_core_is_as_old_as_its_minimum_version_and_not_deprecated(): void {
		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/', self::minimum() );
		$found = self::findings();

		// Measured on 2026-12-07: 275 names of core. Far fewer means the scan lost its way.
		$this->assertGreaterThan( 200, count( $found['checked'] ) );
		foreach ( array( 'add_action', 'register_rest_route', 'wp_error', 'wp_list_table', 'wp_block_type_registry::get_instance' ) as $name ) {
			$this->assertSame( '', $found['checked'][ $name ] ?? 'not read', $name );
		}
		$this->assertSame( array(), $found['problems'] );
	}

	public function test_every_exception_is_used_and_needed(): void {
		$checked = self::findings()['checked'];
		foreach ( self::GUARDED as $name => $reason ) {
			$this->assertGreaterThan( 30, strlen( $reason ), $name );
			$this->assertNotSame( '', $checked[ $name ] ?? '', "$name needs no exception." );
		}
		$this->assertSame( array_map( 'strtolower', array_keys( self::GUARDED ) ), array_keys( self::GUARDED ) );
	}

	public function test_the_check_tells_old_from_new_and_reads_what_core_writes(): void {
		$old = array(
			'since'      => '6.7.0',
			'deprecated' => false,
			'private'    => false,
		);
		$this->assertSame( '', self::problem( $old, '6.7' ) );
		$this->assertSame( '', self::problem( array( 'since' => '2.1' ) + $old, '6.7' ) );
		$this->assertSame( 'since 6.7.1', self::problem( array( 'since' => '6.7.1' ) + $old, '6.7' ) );
		$this->assertSame( 'since 6.8.0', self::problem( array( 'since' => '6.8.0' ) + $old, '6.7' ) );
		$this->assertSame( 'since 10.0', self::problem( array( 'since' => '10.0' ) + $old, '6.7' ) );
		$this->assertSame( 'deprecated', self::problem( array( 'deprecated' => true ) + $old, '6.7' ) );
		$this->assertSame( 'private to core', self::problem( array( 'private' => true ) + $old, '6.7' ) );
		$this->assertSame( 'core does not say since when', self::problem( array( 'since' => null ) + $old, '6.7' ) );

		$source = "<?php\n/**\n * Old.\n *\n * @since MU (3.0.0)\n * @since 6.9.0 A parameter.\n */\nfunction old_one( \$a ) {\n}\n\n"
			. "/**\n * New.\n *\n * @since 6.8.0\n * @deprecated 7.0.0 Use old_one()\n */\n\nfunction &new_one() {\n}\n\n"
			. "function bare() {\n}\n\n"
			. "/**\n * A class.\n *\n * @since 4.4.0\n * @access private\n */\n#[AllowDynamicProperties]\nfinal class WP_Thing {\n\n\t/**\n\t * A method.\n\t *\n\t * @since 6.8.0\n\t */\n\tpublic static function make() {\n\t\t\$inner = function () {\n\t\t};\n\t}\n}\n";
		$this->assertSame(
			array(
				'functions' => array(
					'old_one' => array(
						'since'      => '3.0.0',
						'deprecated' => false,
						'private'    => false,
					),
					'new_one' => array(
						'since'      => '6.8.0',
						'deprecated' => true,
						'private'    => false,
					),
					'bare'    => array(
						'since'      => null,
						'deprecated' => false,
						'private'    => false,
					),
				),
				'classes'   => array(
					'wp_thing' => array(
						'since'      => '4.4.0',
						'deprecated' => false,
						'private'    => true,
					),
				),
				'methods'   => array(
					'wp_thing::make' => array(
						'since'      => '6.8.0',
						'deprecated' => false,
						'private'    => false,
					),
				),
			),
			self::declarations( $source )
		);

		$names = self::names( '<?php namespace N; use WP_Error; class Mine extends \WP_List_Table { function own() { $x = new WP_Error(); $y = \wp_fast_hash( $x ); $z = WP_Thing::make( $y ); $x->get_error_code(); self::own(); return $x instanceof WP_Post ? esc_html( $z ) : Mine::NAME; } }' );
		$this->assertSame( array( 'wp_fast_hash', 'esc_html' ), $names['functions'] );
		$this->assertSame( array( 'wp_list_table', 'wp_error', 'wp_thing', 'self', 'wp_post', 'mine' ), $names['classes'] );
		$this->assertSame( array( 'wp_thing::make', 'self::own' ), $names['methods'] );
		$this->assertSame( array( 'mine', 'own' ), $names['own'] );
	}
}
