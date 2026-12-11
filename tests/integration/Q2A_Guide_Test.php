<?php
/**
 * Tests for the guide "Coming from Question2Answer".
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Dashboard_Screen;
use EasyQ\Admin\Q2A_Guide;
use EasyQ\Search\Indexed_Post;
use EasyQ\Search\Search_Provider;
use EasyQ\Services;
use EasyQ\Settings\Fields;

/**
 * @covers \EasyQ\Admin\Q2A_Guide
 */
final class Q2A_Guide_Test extends Test_Case {

	/**
	 * Returns the snapshot of the options of Question2Answer 1.8.8.
	 *
	 * @return array<string, array{0: string, 1: string}> Name => [ admin page, label ].
	 */
	private static function snapshot(): array {
		return require dirname( __DIR__ ) . '/fixtures/q2a-options.php';
	}

	public function test_every_option_of_question2answer_has_its_place_with_its_label(): void {
		$snapshot = self::snapshot();
		$this->assertGreaterThanOrEqual( 300, count( $snapshot ) );

		$pages  = Q2A_Guide::option_pages();
		$labels = Q2A_Guide::labels();
		foreach ( $snapshot as $option => [ $page, $label ] ) {
			if ( '' === $page ) {
				// No admin page shows it: the map says why nobody needs it.
				$this->assertSame( 'internal', Q2A_Guide::MAP[ $option ][0] ?? null, $option );
				$this->assertArrayNotHasKey( $option, $pages, $option );
				continue;
			}
			$this->assertSame( $page, $pages[ $option ] ?? null, $option );
			$this->assertSame( $label, html_entity_decode( $labels[ $option ] ?? '', ENT_QUOTES ), $option );
			$this->assertNotNull( Q2A_Guide::target( $option, $page ), $option );
			$this->assertNotSame( 'internal', Q2A_Guide::target( $option, $page )[0] ?? null, $option );
			$this->assertArrayHasKey( $page, Q2A_Guide::PAGES, $option );
		}

		// Nothing in the map that Question2Answer does not have.
		$this->assertSame( array(), array_diff( array_keys( $pages ), array_keys( $snapshot ) ) );
		$this->assertSame( array(), array_diff( array_keys( $labels ), array_keys( $pages ) ) );
		$this->assertSame( array(), array_diff( array_keys( Q2A_Guide::MAP ), array_keys( $snapshot ) ) );
	}

	/**
	 * The mapping names every option of Question2Answer, and marks none as ported that the
	 * guide of the admin lists as dropped (F-396).
	 */
	public function test_the_mapping_names_every_option_and_agrees_with_the_guide(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		$mapping = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/feature-mapping.md' );
		preg_match_all( '/`([a-z0-9_\/*]+)`/', $mapping, $found );
		$named = array();
		foreach ( $found[1] as $token ) {
			// `points_per_q_voted_up/down` names two options.
			if ( 1 === preg_match( '/^(.*_)([a-z]+)\/([a-z]+)$/', $token, $parts ) ) {
				$named[ $parts[1] . $parts[2] ] = true;
				$named[ $parts[1] . $parts[3] ] = true;
			}
			$named[ $token ] = true;
		}
		$this->assertGreaterThan( 200, count( $named ) );

		$missing = array();
		foreach ( array_keys( self::snapshot() ) as $option ) {
			$covered = isset( $named[ $option ] )
				// The minimum points of a permission: "`*_points`" beside the permission itself.
				|| ( isset( $named['*_points'] ) && str_ends_with( $option, '_points' ) && isset( $named[ substr( $option, 0, -7 ) ] ) )
				// The cached counts: "`cache_*`".
				|| ( isset( $named['cache_*'] ) && str_starts_with( $option, 'cache_' ) );
			if ( ! $covered ) {
				$missing[] = $option;
			}
		}
		$this->assertSame( array(), $missing, 'Options the mapping does not name.' );

		$wrong = array();
		foreach ( Q2A_Guide::MAP as $option => $target ) {
			if ( 'dropped' !== $target[0] ) {
				continue;
			}
			foreach ( explode( "\n", $mapping ) as $line ) {
				if ( str_contains( $line, '`' . $option . '`' ) && str_contains( $line, '**P**' ) && ! str_contains( $line, '**–**' ) && ! str_contains( $line, '**X**' ) ) {
					$wrong[] = $option;
				}
			}
		}
		$this->assertSame( array(), $wrong, 'Dropped in the guide, ported in the mapping.' );
	}

	public function test_every_target_of_the_guide_exists_in_easyq(): void {
		// The choice of search provider appears once a plugin adds another one.
		add_filter( 'easyq_search_providers', static fn ( array $providers ): array => array_merge( $providers, array( self::provider() ) ) );
		Services::reset();

		$screens = Q2A_Guide::screens();
		$checked = array();
		foreach ( Q2A_Guide::option_pages() as $option => $page ) {
			[ $kind, $target ] = (array) Q2A_Guide::target( $option, $page );
			$checked[ $kind ]  = true;
			switch ( $kind ) {
				case 'field':
					[ $section, $key ] = explode( '.', $target, 2 );
					$this->assertArrayHasKey( $key, Fields::section( $section ), $option );
					$this->assertArrayHasKey( Q2A_Guide::field_screen( $target ), $screens, $option );
					break;
				case 'block':
					[ $block, $setting, $name ] = explode( '.', $target );
					$type                       = \WP_Block_Type_Registry::get_instance()->get_registered( $block );
					$this->assertNotNull( $type, $option );
					if ( '' !== $setting ) {
						$this->assertTrue( isset( $type->attributes[ $setting ] ) || isset( $type->supports[ $setting ] ), $option );
					}
					$this->assertArrayHasKey( $name, Q2A_Guide::block_settings(), $option );
					break;
				case 'wp':
					$this->assertArrayHasKey( $target, Q2A_Guide::places(), $option );
					break;
				default:
					$this->assertSame( 'dropped', $kind, $option );
					$this->assertArrayHasKey( $target, Q2A_Guide::reasons(), $option );
			}
		}
		$this->assertCount( 4, $checked );

		foreach ( Q2A_Guide::PAGES as $page => [ $screen, $place ] ) {
			$this->assertArrayHasKey( $page, Q2A_Guide::page_names(), $page );
			$this->assertTrue( '' === $screen ? isset( Q2A_Guide::places()[ $place ] ) : isset( $screens[ $screen ] ), $page );
		}
	}

	public function test_every_screen_of_easyq_shows_the_guide_in_its_help(): void {
		global $submenu, $menu, $_registered_pages;

		wp_set_current_user( $this->administrator() );
		set_current_screen( 'dashboard' );
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh admin menu for the test.
		$submenu           = array();
		$menu              = array();
		$_registered_pages = array();
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		foreach ( self::admin_classes() as $class ) {
			if ( defined( $class . '::PAGE' ) ) {
				( new $class() )->register();
			}
		}
		do_action( 'admin_menu' );

		$_REQUEST['user_id'] = (string) self::factory()->user->create();
		$requests            = array();
		foreach ( (array) $submenu as $parent => $entries ) {
			foreach ( (array) $entries as $entry ) {
				$requests[] = array( (string) $entry[2], (string) $parent, array() );
			}
		}
		// Each tab of the settings, and the posts of an IP address.
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$requests[] = array( 'easyq-settings', 'easyq', array( 'tab' => $tab ) );
		}
		$requests[] = array( 'easyq-posts', 'easyq', array( 'ip' => '192.0.2.1' ) );
		$this->assertGreaterThanOrEqual( 20, count( $requests ) );

		$contents = array();
		foreach ( $requests as [ $page, $parent, $get ] ) {
			$_GET = $get;
			$hook = (string) get_plugin_page_hookname( $page, $parent );
			set_current_screen( $hook );
			do_action( 'load-' . $hook ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The hook of core's admin screens (wp-admin/admin.php).
			$tab = get_current_screen()?->get_help_tab( Q2A_Guide::TAB );
			$this->assertIsArray( $tab, $page . wp_json_encode( $get ) );
			$this->assertSame( 'Coming from Question2Answer', $tab['title'] );
			// After the overview and the other tabs of the screen, as core lists its help tabs (Help_Test).
			$ids = array_keys( (array) get_current_screen()?->get_help_tabs() );
			$this->assertSame( 'easyq-overview', $ids[0] ?? null, $page );
			$this->assertSame( Q2A_Guide::TAB, end( $ids ), $page );
			$contents[ $page . wp_json_encode( $get ) ] = (string) $tab['content'];
		}
		$_GET = array();
		unset( $_REQUEST['user_id'] );

		// Every Question2Answer option is listed on the screen its page opens on or the dashboard.
		$labels = Q2A_Guide::labels();
		foreach ( Q2A_Guide::option_pages() as $option => $page ) {
			$screen = Q2A_Guide::PAGES[ $page ][0];
			$key    = str_starts_with( $screen, 'settings-' ) ? 'easyq-settings' . wp_json_encode( array( 'tab' => substr( $screen, 9 ) ) ) : ( '' === $screen ? Dashboard_Screen::PAGE : ( 'titles' === $screen ? 'easyq-user-titles' : 'easyq-' . $screen ) ) . '[]';
			$this->assertArrayHasKey( $key, $contents, $option );
			$this->assertStringContainsString( '<strong>' . esc_html( $labels[ $option ] ) . '</strong>', $contents[ $key ], $option );
		}
		// The dashboard names every admin page of Question2Answer.
		foreach ( Q2A_Guide::page_names() as $name ) {
			$this->assertStringContainsString( esc_html( $name ), $contents[ Dashboard_Screen::PAGE . '[]' ] );
		}
		// Options that moved to another screen of easyQ are listed where they are now, too.
		$this->assertStringContainsString( 'Email the site owner about posts that wait for approval', $contents[ 'easyq-settings' . wp_json_encode( array( 'tab' => 'emails' ) ) ] );
	}

	public function test_a_screen_without_anything_from_question2answer_says_so(): void {
		// A screen of easyQ that no admin page or option of Question2Answer leads to.
		set_current_screen( 'easyq-guide-empty' );
		Q2A_Guide::add_help_tab( 'a-screen-without-options' );
		$tab = get_current_screen()?->get_help_tab( Q2A_Guide::TAB );
		$this->assertIsArray( $tab );
		$this->assertSame( '<p>Question2Answer had no admin page for this.</p>', $tab['content'] );
	}

	public function test_the_dashboard_tells_those_who_switch_where_things_are(): void {
		wp_set_current_user( $this->administrator() );
		// The title of the screen, which the test took from whatever ran before it (F-409).
		$GLOBALS['title'] = 'Q&A Dashboard'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it.
		ob_start();
		( new Dashboard_Screen() )->render();
		$html = (string) ob_get_clean();
		unset( $GLOBALS['title'] );

		$this->assertStringContainsString( '<h2>Coming from Question2Answer</h2>', $html );
		$this->assertStringContainsString( 'separate add-on plugin', $html );
		$this->assertStringNotContainsString( '202', substr( $html, (int) strpos( $html, 'Coming from Question2Answer' ) ) );
	}

	public function test_the_guide_and_the_feature_mapping_say_the_same_of_what_easyq_leaves_out(): void {
		// The rows of docs/feature-mapping.md that name an option of Question2Answer in their first cell.
		$rows = array();
		foreach ( explode( "\n", (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/feature-mapping.md' ) ) as $line ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a document of the plugin.
			$cells = explode( ' | ', trim( $line, '| ' ) );
			if ( str_starts_with( $line, '| ' ) && count( $cells ) > 1 && preg_match_all( '/`([a-z0-9_]+)`/', $cells[0], $names ) ) {
				foreach ( $names[1] as $name ) {
					$rows[ $name ][] = $cells[1];
				}
			}
		}

		$checked = 0;
		foreach ( self::snapshot() as $option => [ $page ] ) {
			$target = '' === $page ? null : Q2A_Guide::target( $option, $page );
			$mapped = implode( ' ', $rows[ $option ] ?? array() );
			// Deferred in the mapping is left out in the guide, and the reverse for the editor.
			if ( str_contains( $mapped, '**X**' ) ) {
				$this->assertSame( 'dropped', $target[0] ?? null, $option );
				++$checked;
			}
			if ( 'editor' === ( $target[1] ?? null ) ) {
				$this->assertStringContainsString( '**X**', $mapped, $option );
			}
			// The captcha is left to plugins through the hooks of the forms, or core's forms.
			if ( 'captcha' === ( $target[1] ?? null ) ) {
				$this->assertStringContainsString( '**WP**', $mapped, $option );
				$this->assertMatchesRegularExpression( '/`easyq_\{type\}_errors`|`registration_errors`/', $mapped, $option );
				++$checked;
			}
		}
		$this->assertGreaterThanOrEqual( 9, $checked );

		$reasons = Q2A_Guide::reasons();
		$this->assertStringContainsString( 'add-on plugin', $reasons['editor'] );
		$this->assertStringContainsString( 'captcha plugin', $reasons['captcha'] );
		$this->assertStringContainsString( 'ask, answer and comment', $reasons['captcha'] );
		$this->assertSame( array( 'dropped', 'feedback_form' ), Q2A_Guide::target( 'captcha_on_feedback', 'spam' ) );
	}

	/**
	 * Returns a second search provider.
	 *
	 * @return Search_Provider
	 */
	private static function provider(): Search_Provider {
		return new class() implements Search_Provider {
			public function id(): string {
				return 'other';
			}

			public function label(): string {
				return 'Other';
			}

			public function index_post( Indexed_Post $post ): void {}

			public function unindex_post( int $post_id ): void {}

			public function move_post( int $post_id, ?int $category_id ): void {}

			public function search( string $query, int $start, int $count, ?int $user_id ): array {
				return array();
			}
		};
	}
}
