<?php
/**
 * Tests for the help of the screens.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Help;
use EasyQ\Admin\Q2A_Guide;
use EasyQ\Settings\Fields;

/**
 * @covers \EasyQ\Admin\Help
 */
final class Help_Test extends Test_Case {

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Adds the help of a screen to a fresh screen and returns its tabs.
	 *
	 * @param string $screen Key of Help::screens().
	 * @return array<string, array<string, mixed>> Tabs by id, in the order core shows them.
	 */
	private static function help( string $screen ): array {
		set_current_screen( 'easyq-help-' . $screen );
		Help::add( $screen );

		return (array) get_current_screen()?->get_help_tabs();
	}

	public function test_every_screen_has_the_tabs_of_its_counterpart_in_core(): void {
		// Core's comparable screens: lists explain their content and actions (wp-admin/users.php
		// "Screen Content" and "Available Actions"), forms how to add (wp-admin/edit-tags.php
		// "Adding Categories"), every overview says what the screen does and how to use it.
		$expected = array(
			// What to do after activating the plugin, as core's "Getting Started" of the themes screen (wp-admin/themes.php).
			'dashboard'       => array( 'overview', 'getting-started' ),
			'posts'           => array( 'overview', 'screen-content', 'available-actions' ),
			'ip'              => array( 'overview', 'screen-content', 'available-actions', 'ip-address' ),
			'categories'      => array( 'overview', 'screen-content', 'available-actions', 'adding' ),
			'user-fields'     => array( 'overview', 'screen-content', 'available-actions', 'adding' ),
			'email-templates' => array( 'overview', 'screen-content', 'editing' ),
		);
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$expected[ 'settings-' . $tab ] = array( 'overview', 'settings-' . $tab );
		}

		$this->assertGreaterThanOrEqual( 20, count( Help::screens() ) );
		foreach ( Help::screens() as $screen ) {
			$tabs = self::help( $screen );
			$ids  = array_keys( $tabs );
			$own  = array_map( static fn ( string $id ): string => 'easyq-' . $id, $expected[ $screen ] ?? array( 'overview' ) );
			// The overview first, as on every screen of core, the guide last.
			$this->assertSame( $own, array_slice( $ids, 0, count( $own ) ), $screen );
			$this->assertSame( isset( Q2A_Guide::screens()[ $screen ] ) ? array( Q2A_Guide::TAB ) : array(), array_slice( $ids, count( $own ) ), $screen );
			$this->assertSame( 'Overview', $tabs['easyq-overview']['title'], $screen );

			foreach ( Help::tabs( $screen ) as $id => [ $title, $paragraphs ] ) {
				$this->assertNotSame( '', $title, $screen . ' ' . $id );
				// An overview of several paragraphs, as core's; no empty paragraph.
				$this->assertGreaterThanOrEqual( 'overview' === $id ? 2 : 1, count( $paragraphs ), $screen . ' ' . $id );
				foreach ( $paragraphs as $paragraph ) {
					$this->assertGreaterThan( 20, strlen( trim( $paragraph ) ), $screen . ' ' . $id );
				}
				$this->assertSame( count( $paragraphs ), substr_count( (string) $tabs[ 'easyq-' . $id ]['content'], '<p>' ), $screen . ' ' . $id );
			}
		}

		// Each tab of the settings explains it under its own name.
		$this->assertSame( 'Spam', self::help( 'settings-spam' )['easyq-settings-spam']['title'] );
	}

	public function test_an_unknown_screen_or_no_screen_gets_no_tabs(): void {
		$this->assertSame( array(), Help::tabs( 'no-such-screen' ) );
		$this->assertSame( array(), Help::tabs( 'settings-no-such-tab' ) );

		// Outside a screen of the admin, as core's functions that add help do nothing there.
		$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- No screen, as before set_current_screen().
		Help::add( 'posts' );
		$this->assertNull( get_current_screen() );
	}

	public function test_the_ids_of_the_tabs_are_unique_and_kept_apart_from_core(): void {
		// A tab of the same id replaces the other (WP_Screen::add_help_tab()); core's own ids are
		// unprefixed, such as `overview`.
		$titles = array();
		foreach ( Help::screens() as $screen ) {
			$ids = array_keys( Help::tabs( $screen ) );
			$this->assertSame( array_unique( $ids ), $ids, $screen );
			foreach ( array_keys( self::help( $screen ) ) as $id ) {
				$this->assertStringStartsWith( 'easyq-', (string) $id, $screen );
			}
			foreach ( Help::tabs( $screen ) as $id => [ $title ] ) {
				$titles[ $screen ][ $title ] = $id;
			}
			// No two tabs of a screen with the same title.
			$this->assertCount( count( Help::tabs( $screen ) ), $titles[ $screen ], $screen );
		}
	}

	public function test_the_sidebar_links_only_the_repository_of_easyq(): void {
		// The sidebar of core's screens: "For more information:" and links to the documentation.
		// easyQ makes no requests elsewhere and links only its repository.
		foreach ( Help::screens() as $screen ) {
			self::help( $screen );
			$sidebar = (string) get_current_screen()?->get_help_sidebar();
			$this->assertStringContainsString( '<strong>For more information:</strong>', $sidebar, $screen );
			preg_match_all( '/href="([^"]+)"/', $sidebar, $links );
			$this->assertGreaterThanOrEqual( 3, count( $links[1] ), $screen );
			foreach ( $links[1] as $link ) {
				$this->assertMatchesRegularExpression( '#^' . preg_quote( Help::PLUGIN_URI, '#' ) . '[/\#]#', html_entity_decode( $link ), $screen );
			}
		}
		// Documents of the repository that exist.
		foreach ( array( 'tools', 'settings-general', 'dashboard' ) as $screen ) {
			foreach ( array_keys( Help::links( $screen ) ) as $path ) {
				if ( str_starts_with( $path, '/blob/main/' ) ) {
					$this->assertFileExists( dirname( __DIR__, 2 ) . '/' . substr( $path, strlen( '/blob/main/' ) ), $screen );
				}
			}
		}
		$this->assertArrayHasKey( '/blob/main/docs/cli.md', Help::links( 'tools' ) );
		$this->assertArrayHasKey( '/blob/main/docs/data.md', Help::links( 'network-removal' ) );
	}

	public function test_the_dashboard_says_how_to_start(): void {
		// What the tab names exists: the pattern, the screen, the tab of the settings, the row actions.
		$text = implode( ' ', Help::tabs( 'dashboard' )['getting-started'][1] );
		$this->assertSame( 'Getting Started', Help::tabs( 'dashboard' )['getting-started'][0] );
		$this->assertTrue( \WP_Block_Patterns_Registry::get_instance()->is_registered( 'easyq/navigation' ) );
		$this->assertSame( 'Q&A navigation', \WP_Block_Patterns_Registry::get_instance()->get_registered( 'easyq/navigation' )['title'] );
		$this->assertStringContainsString( '“Q&A navigation”', $text );
		$this->assertArrayHasKey( 'permissions', Fields::tabs() );
		$this->assertStringContainsString( 'tab ' . Fields::tabs()['permissions'], $text );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( (array) ( new \EasyQ\Admin\Users_Screen() )->bulk_actions( array() ) as $label ) {
			$this->assertStringContainsString( $label, $text );
		}
	}

	public function test_the_names_the_help_quotes_are_those_of_the_screens(): void {
		// A label in quotation marks must be one the plugin shows, so that the help names what
		// the screens say.
		$source = '';
		$files  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/includes', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() && 'class-help.php' !== $file->getFilename() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
				$source .= (string) file_get_contents( $file->getPathname() );
			}
		}

		$quoted = array();
		foreach ( Help::screens() as $screen ) {
			foreach ( Help::tabs( $screen ) as [ , $paragraphs ] ) {
				preg_match_all( '/“([^”]+)”/u', implode( ' ', $paragraphs ), $matches );
				$quoted = array_merge( $quoted, $matches[1] );
			}
		}
		$this->assertGreaterThanOrEqual( 6, count( array_unique( $quoted ) ) );
		foreach ( array_unique( $quoted ) as $label ) {
			$this->assertStringContainsString( "'" . $label . "'", $source, $label );
		}
	}

	public function test_the_screens_of_the_settings_and_the_users_list_add_their_help(): void {
		wp_set_current_user( $this->administrator() );
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$_GET = array( 'tab' => $tab );
			set_current_screen( 'easyq_page_easyq-settings' );
			( new \EasyQ\Admin\Settings_Screen() )->load();
			$this->assertNotNull( get_current_screen()?->get_help_tab( 'easyq-settings-' . $tab ), $tab );
		}

		// The posts screen, opened from an IP address, explains that view.
		foreach ( array(
			''          => false,
			'192.0.2.1' => true,
		) as $ip => $shown ) {
			$_GET = '' === $ip ? array() : array( 'ip' => $ip );
			set_current_screen( 'easyq_page_easyq-posts' );
			( new \EasyQ\Admin\Posts_Screen() )->load();
			$this->assertSame( $shown, is_array( get_current_screen()?->get_help_tab( 'easyq-ip-address' ) ), $ip );
		}
		$_GET = array();

		// Core's users list, after core's own tabs.
		set_current_screen( 'users' );
		( new \EasyQ\Admin\Users_Screen() )->register();
		do_action( 'load-users.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The hook of core's users list (wp-admin/admin.php).
		get_current_screen()?->add_help_tab(
			array(
				'id'      => 'overview',
				'title'   => 'Overview',
				'content' => '',
			)
		);
		$tabs = (array) get_current_screen()?->get_help_tabs();
		$this->assertSame( array( 'overview', 'easyq-users' ), array_keys( $tabs ) );
		$this->assertStringContainsString( 'Q&amp;A level', (string) $tabs['easyq-users']['content'] );
	}

	public function test_the_titles_screen_says_what_a_title_shows(): void {
		// Question2Answer and easyQ show the title earned with points, also for experts
		// (qa-include/pages/user-profile.php, `qa_get_points_title_html()`); the level is not shown in its place.
		\EasyQ\Settings\Options::update( 'points', array( 'user_titles' => array( 0 => 'Newcomer' ) ) );
		$expert = self::factory()->user->create();
		\EasyQ\Services::user_levels()->set_level( \EasyQ\Actor::system(), $expert, \EasyQ\Users\Levels::EXPERT );
		$this->assertSame( 'Newcomer', \EasyQ\Services::user_titles()->title( $expert ) );

		$texts = implode( ' ', Help::tabs( 'titles' )['overview'][1] );
		wp_set_current_user( $this->administrator() );
		$GLOBALS['title'] = 'User Titles'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it for a plugin page.
		ob_start();
		( new \EasyQ\Admin\Points_Screen() )->render_titles();
		$texts .= (string) ob_get_clean();
		unset( $GLOBALS['title'] );
		$this->assertStringNotContainsString( 'level', $texts );
	}

	public function test_the_placeholders_and_limits_the_help_names_are_those_of_the_plugin(): void {
		// F-436: the help of the email templates named ###TITLE###; F-435: the help of the feeds
		// said at most 100 items where the setting stores at most 50.
		$placeholders = array_keys( \EasyQ\Mail\Templates::placeholder_descriptions() );
		$named        = 0;
		foreach ( Help::screens() as $screen ) {
			foreach ( Help::tabs( $screen ) as $tab ) {
				preg_match_all( '/###[A-Z_]+###/', implode( ' ', $tab[1] ), $found );
				foreach ( $found[0] as $placeholder ) {
					++$named;
					$this->assertContains( $placeholder, $placeholders, "$screen: $placeholder" );
				}
			}
		}
		$this->assertGreaterThan( 0, $named );

		$max  = Fields::section( 'feeds' )['feed_number_items']['max'];
		$help = implode( ' ', array_merge( ...array_column( Help::tabs( 'settings-feeds' ), 1 ) ) );
		preg_match_all( '/at most (\d+)/', $help, $limits );
		$this->assertSame( array( (string) $max ), $limits[1] );
	}
}
