<?php
/**
 * Tests that blocks, routes and scripts are built the way core builds its own.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Settings_Screen;
use EasyQ\Admin\Tools_Screen;
use EasyQ\Util\Assets;
use ReflectionProperty;
use WP_REST_Controller;

/**
 * Structure probes against the counterpart in the WordPress the tests run on: the metadata
 * of every block against a block of core, every route against `WP_REST_Controller`, every
 * script against what the build wrote and what core registers. Each set is read from the
 * plugin (the folder of the blocks, the routes of the server, the registered scripts), so a
 * new block, route or script is held without a line here.
 *
 * Does not see: what a block renders (`Blocks_Test`, `Rendering_Test`), the supports of a
 * block (`Block_Supports_Test`), what a route answers (`REST_Schemas_Test`,
 * `REST_Roles_Test`), and whether a script works (the end-to-end tests).
 *
 * @coversNothing
 */
final class Core_Structure_Test extends Test_Case {

	/**
	 * Root of the plugin.
	 */
	private const ROOT = __DIR__ . '/../../';

	/**
	 * A JSON file as an array.
	 *
	 * @param string $path Path.
	 * @return array<string, mixed>
	 */
	private static function json( string $path ): array {
		$data = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_array( $data ) ? $data : array();
	}

	/**
	 * What is wrong with the metadata of a block next to a block of core.
	 *
	 * @param array<string, mixed> $block  `block.json` of the block.
	 * @param string               $folder Folder of the block.
	 * @param array<string, mixed> $core   `block.json` of a block of core.
	 * @return string[]
	 */
	private static function metadata_problems( array $block, string $folder, array $core ): array {
		$problems = array();
		foreach ( array( '$schema', 'apiVersion' ) as $key ) {
			if ( ( $block[ $key ] ?? null ) !== $core[ $key ] ) {
				$problems[] = "$key is not that of core";
			}
		}
		if ( ( $block['name'] ?? '' ) !== 'easyq/' . $folder ) {
			$problems[] = 'the name is not easyq/ and the folder';
		}
		if ( 'easyq' !== ( $block['textdomain'] ?? '' ) ) {
			$problems[] = 'the text domain is not easyq';
		}
		// Every block of core has these four; without the text domain the three texts stay English.
		foreach ( array( 'title', 'description', 'category' ) as $key ) {
			if ( ! is_string( $block[ $key ] ?? null ) || '' === trim( $block[ $key ] ) ) {
				$problems[] = "no $key";
			}
		}
		return $problems;
	}

	public function test_every_block_declares_what_a_block_of_core_declares(): void {
		$core = self::json( ABSPATH . WPINC . '/blocks/paragraph/block.json' );
		$this->assertArrayHasKey( '$schema', $core );
		$this->assertArrayHasKey( 'apiVersion', $core );
		foreach ( array( 'title', 'description', 'category', 'textdomain' ) as $key ) {
			$this->assertArrayHasKey( $key, $core, 'The block of core has no ' . $key . ' any more: the probe needs another counterpart.' );
		}

		$files = (array) glob( self::ROOT . 'blocks/*/block.json' );
		$this->assertGreaterThan( 50, count( $files ) );
		$open = array();
		foreach ( $files as $file ) {
			$folder = basename( dirname( (string) $file ) );
			foreach ( self::metadata_problems( self::json( (string) $file ), $folder, $core ) as $problem ) {
				$open[] = "$folder: $problem";
			}
			$this->assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'easyq/' . $folder ), $folder );
		}
		$this->assertSame( array(), $open );

		$good = array(
			'$schema'     => $core['$schema'],
			'apiVersion'  => $core['apiVersion'],
			'name'        => 'easyq/thing',
			'title'       => 'Thing',
			'category'    => 'easyq',
			'description' => 'A thing.',
			'textdomain'  => 'easyq',
		);
		$this->assertSame( array(), self::metadata_problems( $good, 'thing', $core ) );
		$this->assertSame( array( 'apiVersion is not that of core' ), self::metadata_problems( array( 'apiVersion' => 2 ) + $good, 'thing', $core ) );
		$this->assertSame( array( '$schema is not that of core' ), self::metadata_problems( array_diff_key( $good, array( '$schema' => 1 ) ), 'thing', $core ) );
		$this->assertSame( array( 'the name is not easyq/ and the folder' ), self::metadata_problems( $good, 'other', $core ) );
		$this->assertSame( array( 'the text domain is not easyq' ), self::metadata_problems( array( 'textdomain' => 'default' ) + $good, 'thing', $core ) );
		$this->assertSame( array( 'no description' ), self::metadata_problems( array( 'description' => ' ' ) + $good, 'thing', $core ) );
	}

	public function test_every_route_is_served_by_a_controller_of_core_under_the_namespace_of_the_plugin(): void {
		$handlers = 0;
		$open     = array();
		foreach ( rest_get_server()->get_routes() as $route => $endpoints ) {
			foreach ( $endpoints as $endpoint ) {
				$callback = $endpoint['callback'] ?? null;
				$object   = is_array( $callback ) ? ( $callback[0] ?? null ) : null;
				$class    = is_object( $object ) ? get_class( $object ) : ( is_string( $object ) ? $object : '' );
				$inside   = str_starts_with( $route, '/easyq/v1' );
				if ( ! str_starts_with( $class, 'EasyQ\\' ) ) {
					// The index of the namespace is core's own callback.
					if ( $inside && '/easyq/v1' !== $route ) {
						$open[] = "$route is served by something that is no class of the plugin";
					}
					continue;
				}
				++$handlers;
				if ( ! $inside ) {
					$open[] = "$route is a route of the plugin outside easyq/v1";
				}
				if ( ! is_subclass_of( $class, WP_REST_Controller::class ) ) {
					$open[] = "$route is served by $class, which is no WP_REST_Controller";
				}
				if ( ! is_callable( $endpoint['permission_callback'] ?? null ) ) {
					$open[] = "$route has no permission callback";
				}
			}
		}
		// Measured on 2026-12-07: more than 80 handlers.
		$this->assertGreaterThan( 60, $handlers );
		$this->assertSame( array(), $open );
	}

	public function test_the_scripts_are_registered_as_the_build_wrote_them_and_only_where_they_are_needed(): void {
		wp_set_current_user( $this->administrator() );
		set_current_screen( 'dashboard' );
		wp_dequeue_script( 'easyq-settings' );
		wp_dequeue_script( 'easyq-tools' );
		$settings = new Settings_Screen();
		$tools    = new Tools_Screen();
		$settings->register();
		$tools->register();
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		do_action( 'admin_enqueue_scripts', 'index.php' );
		$this->assertFalse( wp_script_is( 'easyq-settings', 'enqueued' ), 'The settings script loads on its screen only.' );
		$this->assertFalse( wp_script_is( 'easyq-tools', 'enqueued' ), 'The tools script loads on its screen only.' );

		// Core fires `load-{page}` on the screen itself, and only there.
		$settings->load();
		$tools->load();
		do_action( 'admin_enqueue_scripts', 'easyq_page_easyq-settings' );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertTrue( wp_script_is( 'easyq-settings', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'easyq-tools', 'enqueued' ) );
		wp_dequeue_script( 'easyq-settings' );
		wp_dequeue_script( 'easyq-tools' );

		$base  = plugins_url( '', \EasyQ\PLUGIN_FILE );
		$found = array();
		$open  = array();
		foreach ( wp_scripts()->registered as $handle => $script ) {
			if ( ! is_string( $script->src ) || ! str_starts_with( $script->src, $base . '/' ) ) {
				continue;
			}
			$name             = basename( $script->src, '.js' );
			$found[ $handle ] = $name;
			$asset            = self::ROOT . 'build/' . $name . '.asset.php';
			$this->assertFileExists( $asset, $handle );
			$built = require $asset;
			if ( $script->src !== $base . '/build/' . $name . '.js' ) {
				$open[] = "$handle is not loaded from the build folder";
			}
			if ( $script->ver !== $built['version'] || '' === $built['version'] ) {
				$open[] = "$handle does not carry the version of its build";
			}
			if ( $script->deps !== $built['dependencies'] ) {
				$open[] = "$handle does not depend on what its build names";
			}
			foreach ( $script->deps as $dependency ) {
				if ( ! wp_script_is( $dependency, 'registered' ) || str_starts_with( $dependency, 'easyq' ) ) {
					$open[] = "$handle depends on $dependency, which core does not bundle";
				}
			}
			if ( 1 !== ( $script->extra['group'] ?? 0 ) ) {
				$open[] = "$handle is not printed in the footer";
			}
		}
		ksort( $found );
		$this->assertSame(
			array(
				'easyq-editor'   => 'editor',
				'easyq-settings' => 'settings',
				'easyq-tools'    => 'tools',
			),
			$found
		);
		$this->assertSame( array(), $open );
		// A script that registers blocks runs before the editor starts; the two of the screens wait for the document.
		$this->assertSame( 'defer', wp_scripts()->get_data( 'easyq-settings', 'strategy' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'easyq-tools', 'strategy' ) );

		$registered = new ReflectionProperty( wp_script_modules(), 'registered' );
		$registered->setAccessible( true );
		$modules = array_filter(
			(array) $registered->getValue( wp_script_modules() ),
			static fn ( $module ): bool => is_array( $module ) && str_starts_with( (string) ( $module['src'] ?? '' ), $base . '/' )
		);
		$this->assertSame( array( 'easyq-view' ), array_keys( $modules ) );
		$view = Assets::get( 'view' );
		$this->assertSame( $base . '/build/view.js', $modules['easyq-view']['src'] );
		$this->assertSame( $view['version'], $modules['easyq-view']['version'] );
		$this->assertNotSame( \EasyQ\VERSION, $view['version'], 'The build is missing: the version is the fallback.' );
		$ids = array_column( $modules['easyq-view']['dependencies'], 'id' );
		$this->assertNotSame( array(), $ids );
		foreach ( $ids as $id ) {
			$this->assertStringStartsWith( '@wordpress/', $id );
		}
	}

	public function test_the_scripts_take_from_core_what_core_bundles(): void {
		$sources = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT . 'src', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'js' === $file->getExtension() ) {
				$sources[ substr( $file->getPathname(), strlen( self::ROOT ) ) ] = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}
		}
		// Measured on 2026-12-07: 8 scripts.
		$this->assertGreaterThan( 5, count( $sources ) );

		$open = array();
		foreach ( $sources as $path => $source ) {
			foreach ( self::script_problems( $source, str_contains( $path, 'src/editor/' ) ) as $problem ) {
				$open[] = "$path: $problem";
			}
		}
		$this->assertSame( array(), $open );

		$this->assertSame( array(), self::script_problems( "import { __ } from '@wordpress/i18n';\nimport x from './x';\n// document.title\n/* window.wp */\nconst a = props.document.title;\n", true ) );
		$this->assertSame( array( 'imports lodash, which is no package of WordPress' ), self::script_problems( "import { get } from 'lodash';\n", false ) );
		$this->assertSame( array( 'reads the global document, which is not the document of the editor canvas' ), self::script_problems( "const area = document.createElement( 'textarea' );\n", true ) );
		$this->assertSame( array( 'reads the global window, which is not the document of the editor canvas' ), self::script_problems( "if ( window.innerWidth > 1 ) {}\n", true ) );
		$this->assertSame( array(), self::script_problems( "const area = document.createElement( 'textarea' );\n", false ) );
	}

	public function test_no_block_reads_the_global_post(): void {
		// Core's blocks take the post from the block context (`usesContext`), so that a block in a query loop renders its own post.
		$count = 0;
		$open  = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT . 'includes/blocks', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			++$count;
			$source = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( self::reads_the_global_post( $source ) ) {
				$open[] = substr( $file->getPathname(), strlen( self::ROOT ) );
			}
		}
		// Measured on 2026-12-07: 14 files.
		$this->assertGreaterThan( 10, $count );
		$this->assertSame( array(), $open );

		$this->assertTrue( self::reads_the_global_post( '<?php global $wpdb, $post;' ) );
		$this->assertTrue( self::reads_the_global_post( '<?php $id = get_the_ID();' ) );
		$this->assertTrue( self::reads_the_global_post( '<?php $post = get_post();' ) );
		$this->assertTrue( self::reads_the_global_post( "<?php \$post = \$GLOBALS['post'];" ) );
		$this->assertFalse( self::reads_the_global_post( '<?php $post = get_post( $id ); $ids = $this->get_the_IDs(); // get_the_ID()' ) );
	}

	/**
	 * Whether a source reads the post of the main query.
	 *
	 * @param string $source Source of a PHP file.
	 * @return bool
	 */
	private static function reads_the_global_post( string $source ): bool {
		$code = '';
		foreach ( token_get_all( $source ) as $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$code .= is_array( $token ) ? $token[1] : $token;
			}
		}
		return 1 === preg_match( '/\bglobal\s[^;]*\$post\b|(?<![\w>:])get_the_ID\s*\(|(?<![\w>:])get_post\s*\(\s*\)|\$GLOBALS\[\s*[\'"]post[\'"]/', $code );
	}

	/**
	 * What is wrong with a script next to the scripts of core.
	 *
	 * Since WordPress 7.1 the editor canvas is always an iframe: a script of the editor
	 * that reads the global `document` or `window` reads the frame around the canvas.
	 *
	 * @param string $source Source of the script.
	 * @param bool   $editor Whether it runs in the editor.
	 * @return string[]
	 */
	private static function script_problems( string $source, bool $editor ): array {
		$problems = array();
		$code     = (string) preg_replace( array( '#/\*.*?\*/#s', '#^\s*//.*$#m' ), '', $source );
		preg_match_all( '/^import\s[^;]*?from\s+\'([^\']+)\'/m', $code, $imports );
		foreach ( array_unique( $imports[1] ) as $import ) {
			if ( ! str_starts_with( $import, '.' ) && ! str_starts_with( $import, '@wordpress/' ) ) {
				$problems[] = "imports $import, which is no package of WordPress";
			}
		}
		if ( $editor && 1 === preg_match( '/(?<![\w.$])(document|window)\./', $code, $match ) ) {
			$problems[] = "reads the global {$match[1]}, which is not the document of the editor canvas";
		}
		return $problems;
	}
}
