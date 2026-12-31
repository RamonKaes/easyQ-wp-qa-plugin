<?php
/**
 * Tests that what a comment names exists.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_Block_Bindings_Registry;
use WP_Block_Pattern_Categories_Registry;
use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;

/**
 * The comments of easyQ give reasons, and reasons name things: a method, a function of
 * core, a file of core, a hook. A name goes stale in silence, because renaming the thing
 * does not touch the comment. `Docs_Test` reads the documents; this test reads the
 * comments and docblocks of the plugin and of its tests.
 *
 * A name counts when it stands in backticks. Checked are the forms a machine can decide:
 * a member with its class, a namespaced class, a function with its brackets, a class or
 * constant written with underscores, a path of the plugin or of core, a block name and a
 * name with the prefix of easyQ. Members and classes are read from the source of the
 * plugin and of the running WordPress, blocks and patterns from the registries.
 *
 * Not seen: a name without backticks; a sentence that is wrong about a thing that exists;
 * names of Question2Answer (`qa_…`, `qa-…`), whose source is not in the test environment;
 * in scripts only paths, classes and names of easyQ, as the functions of a script cannot
 * be asked for. A comment of a script is found by its form, so `//` inside a string counts
 * as one.
 *
 * @coversNothing
 */
final class Comment_Claim_Test extends Test_Case {

	/**
	 * Names in backticks that are no claim about the code, with the reason.
	 *
	 * @var array<string, string>
	 */
	private const NO_CLAIM = array(
		'EasyQ\\Database\\Schema_Manager'            => 'The example of the autoloader for how a name becomes a path.',
		'includes/database/class-schema-manager.php' => 'The example of the autoloader for how a name becomes a path.',
		'Schema_Manager'                             => 'The example of the autoloader for how a name becomes a path.',
		'filter_handle()'                            => 'A method of Question2Answer (qa-filter-basic.php), whose source is not in the test environment.',
		'easyq_x'                                    => 'The example of Schema for how core names a meta table.',
		'easyq_xmeta'                                => 'The example of Schema for how core names a meta table.',
		'easyq_x_id'                                 => 'The example of Schema for how core names a meta table.',
	);

	/**
	 * Names of core newer than the minimum version of the plugin, with the version that
	 * brought them. A comment may compare with them; on an older core they are not there,
	 * so they count only while the running WordPress is older, and are checked from then on.
	 *
	 * @var array<string, string>
	 */
	private const NEWER_CORE = array(
		'wp_print_speculation_rules()'                   => '6.8.0',
		'wp_is_valid_utf8()'                             => '6.9.0',
		'WP_AI_Client_Cache::clear()'                    => '7.0.0',
		'render_block_core_breadcrumbs()'                => '7.0.0',
		'wp_load_classic_theme_block_styles_on_demand()' => '6.9.0',
	);

	/**
	 * Classes and functions of WordPress, read from its source: most of the admin and of
	 * multisite is not loaded while the tests run.
	 *
	 * @var array{classes: array<string, array{file: string, parent: string}>, functions: array<string, true>, in: array<string, array<string, true>>}|null
	 */
	private static ?array $core = null;

	/**
	 * The names the plugin builds from a fixed part and a variable, as patterns.
	 *
	 * @var string[]
	 */
	private static array $built = array();

	/**
	 * Members of the classes of the plugin and of its tests, read from the source.
	 *
	 * @var array<string, array{file: string, members: array<string, true>}>|null
	 */
	private static ?array $index = null;

	/**
	 * Every method name of a class that is loaded.
	 *
	 * @var array<string, true>|null
	 */
	private static ?array $methods = null;

	/**
	 * The strings of the PHP source and the whole source of the scripts.
	 *
	 * @var string|null
	 */
	private static ?string $literals = null;

	/**
	 * Returns the directory of the plugin.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname( __DIR__, 2 ) . '/';
	}

	/**
	 * Returns the files with a given extension below the source directories.
	 *
	 * @param string $extension Extension.
	 * @return string[] Paths below the plugin.
	 */
	private static function files( string $extension ): array {
		$files = 'php' === $extension ? array( 'easyq.php', 'uninstall.php' ) : array();
		foreach ( array( 'includes', 'blocks', 'src', 'tests' ) as $directory ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::root() . $directory, RecursiveDirectoryIterator::SKIP_DOTS ) ) as $file ) {
				if ( $extension === $file->getExtension() ) {
					$files[] = substr( $file->getPathname(), strlen( self::root() ) );
				}
			}
		}
		sort( $files );

		return $files;
	}

	/**
	 * Returns the contents of a file of the plugin.
	 *
	 * @param string $path Path below the plugin.
	 * @return string
	 */
	private static function read( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		return (string) file_get_contents( self::root() . $path );
	}

	/**
	 * Returns the comments of a PHP source.
	 *
	 * @param string $source Source.
	 * @return string
	 */
	private static function php_comments( string $source ): string {
		$comments = '';
		foreach ( token_get_all( $source ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$comments .= $token[1] . "\n";
			}
		}

		return $comments;
	}

	/**
	 * Returns the comments of a script.
	 *
	 * @param string $source Source.
	 * @return string
	 */
	private static function script_comments( string $source ): string {
		preg_match_all( '~/\*.*?\*/|//[^\n]*~s', $source, $matches );

		return implode( "\n", $matches[0] );
	}

	/**
	 * Returns the names in backticks of a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function names( string $text ): array {
		preg_match_all( '/`([^`\n]+)`/', $text, $matches );

		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Returns the classes of the plugin and of its tests with their members.
	 *
	 * @return array<string, array{file: string, members: array<string, true>}>
	 */
	private static function index(): array {
		if ( null !== self::$index ) {
			return self::$index;
		}
		self::$index = array();
		foreach ( self::files( 'php' ) as $path ) {
			$tokens    = token_get_all( self::read( $path ) );
			$count     = count( $tokens );
			$namespace = '';
			$class     = '';
			for ( $i = 0; $i < $count; $i++ ) {
				$token = $tokens[ $i ];
				if ( ! is_array( $token ) ) {
					continue;
				}
				$next   = static function ( int $from ) use ( $tokens, $count ): array {
					for ( $j = $from + 1; $j < $count; $j++ ) {
						if ( ! is_array( $tokens[ $j ] ) || ! in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
							return is_array( $tokens[ $j ] ) ? $tokens[ $j ] : array( 0, $tokens[ $j ] );
						}
					}

					return array( 0, '' );
				};
				$before = static function ( int $from ) use ( $tokens ): int {
					for ( $j = $from - 1; $j >= 0; $j-- ) {
						if ( ! is_array( $tokens[ $j ] ) || T_WHITESPACE !== $tokens[ $j ][0] ) {
							return is_array( $tokens[ $j ] ) ? $tokens[ $j ][0] : 0;
						}
					}

					return 0;
				};
				if ( T_NAMESPACE === $token[0] ) {
					$namespace = $next( $i )[1];
				} elseif ( in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) && T_STRING === $next( $i )[0] && ! in_array( $before( $i ), array( T_DOUBLE_COLON, T_NEW ), true ) ) {
					$class                 = ltrim( $namespace . '\\' . $next( $i )[1], '\\' );
					self::$index[ $class ] = array(
						'file'    => $path,
						'members' => array(),
					);
				} elseif ( '' !== $class && T_FUNCTION === $token[0] && T_STRING === $next( $i )[0] ) {
					self::$index[ $class ]['members'][ $next( $i )[1] . '()' ] = true;
				} elseif ( '' !== $class && in_array( $token[0], array( T_CONST, T_CASE ), true ) ) {
					// The name of a constant is the last word before `=`, so a typed constant counts too.
					for ( $j = $i + 1; $j < $count; $j++ ) {
						if ( '=' === $tokens[ $j ] || ';' === $tokens[ $j ] || ':' === $tokens[ $j ] ) {
							break;
						}
						if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) {
							$name = $tokens[ $j ][1];
						}
					}
					if ( isset( $name ) ) {
						self::$index[ $class ]['members'][ $name ] = true;
						unset( $name );
					}
				} elseif ( '' !== $class && T_VARIABLE === $token[0] && in_array( $before( $i ), array( T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_READONLY, T_STRING, T_ARRAY, T_VAR ), true ) ) {
					self::$index[ $class ]['members'][ $token[1] ] = true;
				}
			}
		}

		return self::$index;
	}

	/**
	 * Returns the classes a written name can mean.
	 *
	 * @param string $name Class name as written.
	 * @param string $path File of the comment.
	 * @return string[]
	 */
	private static function classes( string $name, string $path ): array {
		$name  = ltrim( $name, '\\' );
		$found = array();
		foreach ( self::index() as $class => $entry ) {
			$short = substr( (string) strrchr( '\\' . $class, '\\' ), 1 );
			if ( in_array( $name, array( 'self', 'static' ), true ) ? $entry['file'] === $path : ( $class === $name || 'EasyQ\\' . $name === $class || ( $short === $name ) || str_ends_with( $class, '\\' . $name ) ) ) {
				$found[] = $class;
			}
		}
		if ( class_exists( $name ) || interface_exists( $name ) || trait_exists( $name ) || enum_exists( $name ) || isset( self::core()['classes'][ $name ] ) ) {
			$found[] = $name;
		}

		return array_values( array_unique( $found ) );
	}

	/**
	 * Returns the classes and functions the source of WordPress declares.
	 *
	 * @return array{classes: array<string, array{file: string, parent: string}>, functions: array<string, true>, in: array<string, array<string, true>>}
	 */
	private static function core(): array {
		if ( null !== self::$core ) {
			return self::$core;
		}
		self::$core = array(
			'classes'   => array(),
			'functions' => array(),
			'in'        => array(),
		);
		$files      = array_map( static fn ( string $path ): \SplFileInfo => new \SplFileInfo( $path ), (array) glob( ABSPATH . '*.php' ) );
		foreach ( array( 'wp-admin', 'wp-includes' ) as $directory ) {
			$files = array_merge( $files, iterator_to_array( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH . $directory, RecursiveDirectoryIterator::SKIP_DOTS ) ), false ) );
		}
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
			$source = (string) file_get_contents( $file->getPathname() );
			preg_match_all( '/^\s*(?:(?:abstract|final)\s+)?(?:class|interface|trait)\s+(\w+)(?:\s+extends\s+\\\\?(\w+))?/m', $source, $classes, PREG_SET_ORDER );
			foreach ( $classes as $class ) {
				self::$core['classes'][ $class[1] ] = array(
					'file'   => $file->getPathname(),
					'parent' => $class[2] ?? '',
				);
			}
			preg_match_all( '/\bfunction\s+&?\s*(\w+)\s*\(/', $source, $functions );
			foreach ( $functions[1] as $function ) {
				self::$core['functions'][ strtolower( $function ) ]                  = true;
				self::$core['in'][ $file->getPathname() ][ strtolower( $function ) ] = true;
			}
		}

		return self::$core;
	}

	/**
	 * Tells whether a class has a member, in its source or by what it inherits.
	 *
	 * @param string $class_name Class name.
	 * @param string $member     Member as written: `name()`, `$name` or `NAME`.
	 * @return bool
	 */
	private static function has_member( string $class_name, string $member ): bool {
		if ( isset( self::index()[ $class_name ]['members'][ $member ] ) ) {
			return true;
		}
		if ( ! class_exists( $class_name ) && ! interface_exists( $class_name ) && ! trait_exists( $class_name ) && ! enum_exists( $class_name ) ) {
			// A class of WordPress that is not loaded: the methods of its file, then of its parents.
			$core = self::core();
			for ( $name = $class_name; isset( $core['classes'][ $name ] ); $name = $core['classes'][ $name ]['parent'] ) {
				if ( isset( $core['in'][ $core['classes'][ $name ]['file'] ][ strtolower( substr( $member, 0, -2 ) ) ] ) && str_ends_with( $member, '()' ) ) {
					return true;
				}
			}

			return false;
		}
		if ( str_ends_with( $member, '()' ) ) {
			return method_exists( $class_name, substr( $member, 0, -2 ) );
		}

		return str_starts_with( $member, '$' ) ? property_exists( $class_name, substr( $member, 1 ) ) : defined( $class_name . '::' . $member );
	}

	/**
	 * Tells whether a method of that name exists in the plugin or in a loaded class.
	 *
	 * @param string $name Method name.
	 * @return bool
	 */
	private static function is_method( string $name ): bool {
		if ( null === self::$methods ) {
			self::$methods = array();
			foreach ( self::index() as $entry ) {
				foreach ( array_keys( $entry['members'] ) as $member ) {
					if ( str_ends_with( $member, '()' ) ) {
						self::$methods[ strtolower( substr( $member, 0, -2 ) ) ] = true;
					}
				}
			}
			foreach ( get_declared_classes() as $class ) {
				foreach ( get_class_methods( $class ) as $method ) {
					self::$methods[ strtolower( $method ) ] = true;
				}
			}
		}

		return isset( self::$methods[ strtolower( $name ) ] ) || isset( self::core()['functions'][ strtolower( $name ) ] );
	}

	/**
	 * Tells whether a word stands in a string of the PHP source or in a script.
	 *
	 * @param string $word Word.
	 * @return bool
	 */
	private static function is_written( string $word ): bool {
		if ( null === self::$literals ) {
			self::$literals = '';
			// This test is no evidence: it names what is not there on purpose.
			$plugin = static fn ( string $path ): bool => 'tests/integration/Comment_Claim_Test.php' !== $path;
			foreach ( array_filter( self::files( 'php' ), $plugin ) as $path ) {
				$template = null;
				foreach ( token_get_all( self::read( $path ) ) as $token ) {
					if ( '"' === $token ) {
						if ( null !== $template && str_contains( $template, "\0" ) ) {
							self::$built[] = $template;
						}
						$template = null === $template ? '' : null;
					} elseif ( null !== $template ) {
						// Inside a string with variables: the fixed parts, and a mark for each variable.
						$fixed     = is_array( $token ) && T_ENCAPSED_AND_WHITESPACE === $token[0];
						$template .= $fixed ? $token[1] : ( str_ends_with( $template, "\0" ) ? '' : "\0" );
					}
					if ( is_array( $token ) && in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
						self::$literals .= $token[1] . "\n";
					}
				}
			}
			foreach ( array_filter( array_merge( self::files( 'js' ), self::files( 'json' ) ), $plugin ) as $path ) {
				// The comments of a script are no evidence for a comment.
				self::$literals .= preg_replace( '~/\*.*?\*/|//[^\n]*~s', '', self::read( $path ) ) . "\n";
			}
		}

		if ( 1 === preg_match( '/(?<![\w])' . preg_quote( $word, '/' ) . '(?![\w])/', self::$literals ) ) {
			return true;
		}

		// A name built from a fixed part and a variable, as `"easyq_{$type}_errors"`.
		foreach ( self::$built as $template ) {
			$parts = explode( "\0", $template );
			if ( 2 === count( $parts ) && '' === $parts[1] ) {
				// Nothing fixed after the variable: the rest must be a whole string of the plugin.
				$rest = str_starts_with( $word, $parts[0] ) && '' !== $parts[0] ? substr( $word, strlen( $parts[0] ) ) : '';
				if ( '' !== $rest && 1 === preg_match( '/([\'"])' . preg_quote( $rest, '/' ) . '\1/', self::$literals ) ) {
					return true;
				}
			} elseif ( '' !== $parts[0] && 1 === preg_match( '/^' . implode( '[a-z0-9_]+', array_map( static fn ( string $part ): string => preg_quote( $part, '/' ), $parts ) ) . '$/', $word ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Says what is wrong with a name of a comment, or nothing.
	 *
	 * @param string $name   Name as written between the backticks.
	 * @param string $path   File of the comment.
	 * @param bool   $script Whether the comment is one of a script.
	 * @return string Empty when the name exists or is of no form that is checked.
	 */
	private function problem( string $name, string $path, bool $script = false ): string {
		if ( isset( self::NO_CLAIM[ $name ] ) || str_contains( $name, '{' ) || str_contains( $name, '…' ) || str_contains( $name, '*' ) || 1 === preg_match( '/^\\\\?qa[_-]/i', $name ) ) {
			return '';
		}
		if ( isset( self::NEWER_CORE[ $name ] ) && version_compare( (string) get_bloginfo( 'version' ), self::NEWER_CORE[ $name ], '<' ) ) {
			return '';
		}

		// A path of the plugin or of core.
		if ( 1 === preg_match( '#^(includes|blocks|src|tests|docs|languages|\.github)/[\w./-]+$#', $name ) ) {
			return file_exists( self::root() . $name ) ? '' : 'no such path in the plugin';
		}
		if ( 1 === preg_match( '#^(wp-admin|wp-includes)/[\w./-]+$#', $name ) ) {
			return file_exists( ABSPATH . $name ) ? '' : 'no such path in WordPress';
		}

		// A member with its class.
		if ( 1 === preg_match( '/^(\\\\?(?:\w+\\\\)*\w+)::(\$?\w+(?:\(\))?)$/', $name, $parts ) ) {
			if ( 'parent' === $parts[1] ) {
				return '';
			}
			$classes = self::classes( $parts[1], $path );
			if ( array() === $classes ) {
				return $script && ! str_contains( $parts[1], '_' ) ? '' : 'no such class';
			}
			foreach ( $classes as $class ) {
				if ( self::has_member( $class, $parts[2] ) ) {
					return '';
				}
			}

			return 'no such member';
		}

		// A namespaced class.
		if ( 1 === preg_match( '/^\\\\?[A-Z]\w*(?:\\\\[A-Z]\w*)+$/', $name ) ) {
			return array() === self::classes( $name, $path ) ? 'no such class' : '';
		}

		// A block, pattern, pattern category, binding source or namespace of easyQ.
		if ( 1 === preg_match( '#^easyq/[a-z0-9-]+$#', $name ) ) {
			$known = WP_Block_Type_Registry::get_instance()->is_registered( $name )
				|| WP_Block_Patterns_Registry::get_instance()->is_registered( $name )
				|| WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( $name )
				|| WP_Block_Bindings_Registry::get_instance()->is_registered( $name )
				|| in_array( $name, rest_get_server()->get_namespaces(), true )
				|| self::is_written( $name );

			return $known ? '' : 'no such block, pattern, source or namespace';
		}

		// A name with the prefix of easyQ: a hook, option, capability, table, cookie, function.
		if ( 1 === preg_match( '/^easyq_\w+(\(\))?$/', $name ) ) {
			$word = rtrim( $name, '()' );

			return function_exists( $word ) || self::is_written( $word ) ? '' : 'no such name in the plugin';
		}

		if ( $script ) {
			return '';
		}

		// A function, or a method named without its class.
		if ( 1 === preg_match( '/^(\w+)\(\)$/', $name, $parts ) ) {
			// PHP comments name functions of the scripts too; then a script has the word.
			return function_exists( $parts[1] ) || self::is_method( $parts[1] ) || self::is_written( $parts[1] ) ? '' : 'no such function or method';
		}

		// A class or a constant written with underscores.
		if ( 1 === preg_match( '/^[A-Z][A-Za-z0-9]*(?:_[A-Z0-9][A-Za-z0-9]*)+$/', $name ) ) {
			$known = defined( $name ) || array() !== self::classes( $name, $path ) || self::is_written( $name );
			foreach ( self::index() as $entry ) {
				$known = $known || isset( $entry['members'][ $name ] );
			}

			return $known ? '' : 'no such class or constant';
		}

		return '';
	}

	/**
	 * Lists the names in the comments of the plugin that do not exist.
	 *
	 * @return array{0: string[], 1: int} The problems and the number of names read.
	 */
	private function problems(): array {
		$problems = array();
		$read     = 0;
		foreach ( array(
			'php' => false,
			'js'  => true,
		) as $extension => $script ) {
			foreach ( self::files( $extension ) as $path ) {
				$source   = self::read( $path );
				$comments = $script ? self::script_comments( $source ) : self::php_comments( $source );
				foreach ( self::names( $comments ) as $name ) {
					++$read;
					$problem = $this->problem( $name, $path, $script );
					if ( '' !== $problem ) {
						$problems[] = "$path: `$name`: $problem";
					}
				}
			}
		}

		return array( $problems, $read );
	}

	public function test_every_name_a_comment_gives_exists(): void {
		list( $problems, $read ) = $this->problems();

		$this->assertGreaterThan( 1000, $read, 'The comments are read.' );
		$this->assertSame( array(), $problems );
	}

	public function test_the_check_tells_a_real_name_from_an_invented_one(): void {
		$here = 'tests/integration/Comment_Claim_Test.php';
		$real = array(
			'EasyQ\\Posts\\Post_Service::create_answer()',
			'Post_Service::create_answer()',
			'\\EasyQ\\Posts\\Post_Service',
			'Posts\\Post_Service',
			'self::NO_CLAIM',
			'self::$index',
			'static::problem()',
			'WP_List_Table::get_columns()',
			'wpdb::prepare()',
			'wp_mail()',
			'prepare()',
			'WP_Terms_List_Table::column_cb()',
			'WP_Terms_List_Table::get_columns()',
			'WP_Upgrader::create_lock()',
			'wpmu_activate_signup()',
			'validate_blog_signup()',
			'easyq_answer_errors',
			'easyq_upvote_question',
			'WP_List_Table',
			'Post_Service',
			'HOUR_IN_SECONDS',
			'includes/class-plugin.php',
			'wp-admin/edit-tags.php',
			'wp-includes/class-wpdb.php',
			'easyq/question',
			'easyq/v1',
			'easyq_event',
			'easyq_manage',
		);
		foreach ( $real as $name ) {
			$this->assertSame( '', $this->problem( $name, $here ), $name );
		}

		$invented = array(
			'EasyQ\\Posts\\Post_Service::not_there()' => 'no such member',
			'Post_Service::not_there()'               => 'no such member',
			'Post_Service::NOT_THERE'                 => 'no such member',
			'Post_Service::$not_there'                => 'no such member',
			'Not_There::create()'                     => 'no such class',
			'self::NOT_THERE'                         => 'no such member',
			'WP_List_Table::not_there()'              => 'no such member',
			'WP_Terms_List_Table::not_there()'        => 'no such member',
			'easyq_answer_mistakes'                   => 'no such name in the plugin',
			'easyq_upvote_nothing'                    => 'no such name in the plugin',
			'\\EasyQ\\Posts\\Not_There'               => 'no such class',
			'Posts\\Not_There'                        => 'no such class',
			'wp_not_there()'                          => 'no such function or method',
			'WP_Not_There'                            => 'no such class or constant',
			'NOT_THERE_IN_SECONDS'                    => 'no such class or constant',
			'includes/class-not-there.php'            => 'no such path in the plugin',
			'wp-admin/not-there.php'                  => 'no such path in WordPress',
			'easyq/not-there'                         => 'no such block, pattern, source or namespace',
			'easyq_not_there'                         => 'no such name in the plugin',
		);
		foreach ( $invented as $name => $problem ) {
			$this->assertSame( $problem, $this->problem( $name, $here ), $name );
		}

		// In a script only paths, classes and names of easyQ are asked for.
		$this->assertSame( '', $this->problem( 'useSelect()', 'src/editor/edit.js', true ) );
		$this->assertSame( '', $this->problem( 'Array::from()', 'src/editor/edit.js', true ) );
		$this->assertSame( 'no such member', $this->problem( 'Post_Service::not_there()', 'src/editor/edit.js', true ) );
		$this->assertSame( 'no such name in the plugin', $this->problem( 'easyq_not_there', 'src/editor/edit.js', true ) );

		// What is read: comments and docblocks of PHP, both comments of a script, a name once.
		$this->assertSame( "// `a()`\n/** `B::c()` */\n# `d`\n", self::php_comments( "<?php\n\$x = '`no`'; // `a()`\n/** `B::c()` */\n# `d`\n" ) );
		$this->assertSame( "/* `a` */\n// `b`", self::script_comments( "const x = 1; /* `a` */\nconst y = 2; // `b`\n" ) );
		$this->assertSame( array( 'a()', 'B::c()' ), self::names( "`a()` and `B::c()`,\nagain `a()`" ) );
	}

	public function test_every_name_that_is_no_claim_still_stands_in_a_comment(): void {
		$names = array();
		foreach ( self::files( 'php' ) as $path ) {
			$names = array_merge( $names, self::names( self::php_comments( self::read( $path ) ) ) );
		}
		foreach ( self::files( 'js' ) as $path ) {
			$names = array_merge( $names, self::names( self::script_comments( self::read( $path ) ) ) );
		}

		$this->assertSame( array(), array_values( array_diff( array_keys( self::NO_CLAIM ), $names ) ) );
	}

	public function test_every_newer_name_of_core_is_newer_than_the_minimum_and_still_stands_in_a_comment(): void {
		$header = (string) file_get_contents( self::root() . 'easyq.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( 1, preg_match( '/^ \\* Requires at least:\\s*(\\S+)$/m', $header, $match ) );
		$this->assertSame( 1, preg_match( '/^Tested up to:\s*(\d+\.\d+)$/m', self::read( 'readme.txt' ), $tested ) );
		$names = array();
		foreach ( self::files( 'php' ) as $path ) {
			$names = array_merge( $names, self::names( self::php_comments( self::read( $path ) ) ) );
		}
		foreach ( self::NEWER_CORE as $name => $version ) {
			$this->assertTrue( version_compare( $version, $match[1], '>' ), "$name came with $version." );
			// Not newer than the WordPress the plugin is tested with: a version that never comes would
			// keep the name out of the check on every WordPress.
			$this->assertTrue( version_compare( $version, $tested[1] . '.999', '<=' ), "$name: no WordPress $version yet." );
			$this->assertContains( $name, $names );
		}
	}
}
