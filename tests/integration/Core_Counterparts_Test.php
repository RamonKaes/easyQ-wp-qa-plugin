<?php
/**
 * Tests that every screen, controller and block names its counterpart in core.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use ReflectionClassConstant;
use WP_Block_Type_Registry;

/**
 * `docs/core-counterparts.md` says for every admin screen, REST controller and block what
 * of core it is built after. The three sets are read from the plugin (the classes of the
 * admin that hook themselves in, the classes that serve the routes of the server, the
 * block registry): a part without a row fails, a row without its part fails, and what a
 * row names of core has to be in the WordPress of this run. "none" needs its reason.
 *
 * Does not see whether the counterpart is the nearest one, nor whether the part follows
 * it: the first is the reading of a review, the second the tests of the part
 * (`Admin_Design_Test`, `REST_Roles_Test`, `Block_Supports_Test`, `Core_Structure_Test`).
 *
 * @coversNothing
 */
final class Core_Counterparts_Test extends Test_Case {

	/**
	 * The rows of a section of the document: first cell without its backticks to the other two.
	 *
	 * @param string $heading Heading of the section.
	 * @return array<string, array{string, string}>
	 */
	private static function rows( string $heading ): array {
		$document = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/core-counterparts.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$start    = strpos( $document, "\n## $heading\n" );
		self::assertNotFalse( $start, $heading );
		$section = substr( $document, $start + 1 );
		$end     = strpos( $section, "\n## ", 1 );
		$rows    = array();
		foreach ( explode( "\n", false === $end ? $section : substr( $section, 0, $end ) ) as $line ) {
			if ( 1 === preg_match( '/^\| `([^`]+)` \|([^|]*)\|([^|]*)\|$/', $line, $match ) ) {
				self::assertArrayNotHasKey( $match[1], $rows, 'Twice in the document.' );
				$rows[ $match[1] ] = array( trim( $match[2] ), trim( $match[3] ) );
			}
		}
		return $rows;
	}

	/**
	 * What is wrong with the rows of a section next to the parts the plugin has.
	 *
	 * @param array<string, array{string, string}> $rows   Rows of the document.
	 * @param string[]                             $parts  Names of the parts of the plugin.
	 * @param callable(string): bool               $exists Whether core has what a row names.
	 * @return string[]
	 */
	private static function problems( array $rows, array $parts, callable $exists ): array {
		$problems = array();
		foreach ( array_diff( $parts, array_keys( $rows ) ) as $name ) {
			$problems[] = "$name has no row";
		}
		foreach ( array_diff( array_keys( $rows ), $parts ) as $name ) {
			$problems[] = "$name has a row, and the plugin has no such part";
		}
		foreach ( $rows as $name => [ $core, $note ] ) {
			if ( 'none' === $core ) {
				if ( strlen( $note ) < 20 ) {
					$problems[] = "$name has no counterpart and no reason";
				}
				continue;
			}
			preg_match_all( '/`([^`]+)`/', $core, $named );
			if ( array() === $named[1] || '' !== trim( (string) preg_replace( '/`[^`]+`|,/', '', $core ) ) ) {
				$problems[] = "$name names neither a counterpart nor none";
			}
			foreach ( $named[1] as $counterpart ) {
				if ( ! $exists( $counterpart ) ) {
					$problems[] = "$name names $counterpart, which core does not have";
				}
			}
		}
		return $problems;
	}

	/**
	 * Short name of a class.
	 *
	 * @param string $class_name Class with its namespace.
	 * @return string
	 */
	private static function short( string $class_name ): string {
		return substr( (string) strrchr( '\\' . $class_name, '\\' ), 1 );
	}

	public function test_every_admin_screen_names_the_screen_of_core_it_follows(): void {
		$rows = self::rows( 'Admin screens' );
		$this->assertSame(
			array(),
			self::problems( $rows, array_map( array( self::class, 'short' ), self::admin_classes() ), static fn ( string $path ): bool => str_starts_with( $path, 'wp-admin/' ) && is_file( ABSPATH . $path ) )
		);
		foreach ( $rows as $name => $row ) {
			$this->assertNotSame( 'none', $row[0], "$name: every screen of the admin has a screen of core beside it." );
			$this->assertGreaterThan( 20, strlen( $row[1] ), "$name does not say what to compare." );
		}
	}

	public function test_every_rest_controller_names_the_controller_of_core_it_follows(): void {
		$classes = array();
		foreach ( rest_get_server()->get_routes( 'easyq/v1' ) as $endpoints ) {
			foreach ( $endpoints as $endpoint ) {
				$object = is_array( $endpoint['callback'] ?? null ) ? $endpoint['callback'][0] : null;
				if ( is_object( $object ) && str_starts_with( get_class( $object ), 'EasyQ\\' ) ) {
					$classes[ self::short( get_class( $object ) ) ] = true;
				}
			}
		}
		$this->assertGreaterThan( 15, count( $classes ) );

		$folder = ABSPATH . WPINC . '/rest-api/endpoints/';
		$this->assertSame(
			array(),
			self::problems(
				self::rows( 'REST controllers' ),
				array_keys( $classes ),
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				static fn ( string $file ): bool => 1 === preg_match( '/^class-wp-rest-[a-z-]+-controller\.php$/', $file ) && is_file( $folder . $file ) && str_contains( (string) file_get_contents( $folder . $file ), ' extends WP_REST_' )
			)
		);
	}

	public function test_every_block_names_the_block_of_core_it_follows(): void {
		$rows     = self::rows( 'Blocks' );
		$registry = WP_Block_Type_Registry::get_instance();
		$blocks   = array_values( array_filter( array_keys( $registry->get_all_registered() ), static fn ( string $name ): bool => str_starts_with( $name, 'easyq/' ) ) );
		$this->assertGreaterThan( 50, count( $blocks ) );
		// A counterpart younger than the minimum version is known by its folder in a later core only.
		$this->assertSame( array(), self::problems( $rows, $blocks, static fn ( string $name ): bool => str_starts_with( $name, 'core/' ) && ( $registry->is_registered( $name ) || version_compare( get_bloginfo( 'version' ), '7.1', '<' ) ) ) );

		$named = array();
		foreach ( $rows as $name => $row ) {
			if ( 'none' !== $row[0] ) {
				$named[ $name ] = trim( $row[0], '`' );
			}
		}
		$held = ( new ReflectionClassConstant( Block_Supports_Test::class, 'COUNTERPARTS' ) )->getValue();
		ksort( $named );
		ksort( $held );
		$this->assertSame( $held, $named, 'The document and Block_Supports_Test name the same counterparts.' );
	}

	public function test_the_check_finds_a_part_without_a_row_and_a_row_without_its_part(): void {
		$rows   = array(
			'One'   => array( '`wp-admin/users.php`, `wp-admin/edit.php`', 'The list of the users' ),
			'Two'   => array( 'none', 'Core has nothing like it at all.' ),
			'Three' => array( 'none', 'No.' ),
			'Four'  => array( 'as `wp-admin/users.php`', '' ),
			'Five'  => array( '', '' ),
			'Six'   => array( '`wp-admin/gone.php`', '' ),
		);
		$exists = static fn ( string $path ): bool => 'wp-admin/gone.php' !== $path;
		$this->assertSame(
			array(
				'Seven has no row',
				'Six has a row, and the plugin has no such part',
				'Three has no counterpart and no reason',
				'Four names neither a counterpart nor none',
				'Five names neither a counterpart nor none',
				'Six names wp-admin/gone.php, which core does not have',
			),
			self::problems( $rows, array( 'One', 'Two', 'Three', 'Four', 'Five', 'Seven' ), $exists )
		);
		$this->assertSame( array(), self::problems( array_slice( $rows, 0, 2 ), array( 'One', 'Two' ), $exists ) );
		$this->assertSame( 'Posts_Screen', self::short( 'EasyQ\Admin\Posts_Screen' ) );
	}
}
