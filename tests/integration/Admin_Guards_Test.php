<?php
/**
 * Tests for the lines of the admin screens that keep data from going.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Categories_Screen;
use EasyQ\Admin\Email_Templates_Screen;
use EasyQ\Admin\Posts_Screen;
use EasyQ\Admin\Tools_Screen;
use EasyQ\Admin\User_Fields_Screen;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Permits;
use WPDieException;

/**
 * @covers \EasyQ\Admin\Categories_Screen
 * @covers \EasyQ\Admin\Email_Templates_Screen
 * @covers \EasyQ\Admin\Tools_Screen
 * @covers \EasyQ\Admin\User_Fields_Screen
 * @covers \EasyQ\Admin\Posts_Screen
 * @covers \EasyQ\Admin\Network_Removal_Screen
 * @covers \EasyQ\Admin\User_Levels_Screen
 * @covers \EasyQ\Admin\Users_Screen
 * @covers \EasyQ\Admin\Settings_Screen
 * @covers \EasyQ\Health\Site_Health
 */
final class Admin_Guards_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		wp_set_current_user( $this->administrator() );
	}

	public function tear_down(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Provides each screen with a form, and the field that marks a submission.
	 *
	 * @return array<string, array{class-string, string, array<string, string>}>
	 */
	public static function provide_forms(): array {
		return array(
			'categories'      => array( Categories_Screen::class, 'easyq_action', array( 'title' => 'Added without a nonce' ) ),
			'email templates' => array( Email_Templates_Screen::class, 'easyq_action', array() ),
			'tools'           => array( Tools_Screen::class, 'easyq_tool', array() ),
			'user fields'     => array( User_Fields_Screen::class, 'easyq_action', array( 'label' => 'Added without a nonce' ) ),
		);
	}

	/**
	 * Provides a request without its nonce for each `check_admin_referer()` of the plugin, keyed
	 * by the file and the nonce action as the source writes them, so that
	 * test_every_referer_check_of_the_plugin_has_a_request_without_its_nonce() finds a new
	 * check without one.
	 *
	 * @return array<string, array{\Closure(): void}>
	 */
	public static function provide_referer_checks(): array {
		// phpcs:disable WordPress.Security.NonceVerification -- The requests are sent without their nonces.
		$form = static function ( string $screen, string $field, array $values ): \Closure {
			return static function () use ( $screen, $field, $values ): void {
				$_POST    = array( $field => 'add' ) + $values;
				$_REQUEST = $_POST;
				( new $screen() )->load();
			};
		};

		return array(
			'class-categories-screen.php: self::NONCE, self::nonce_name( $form )' => array( $form( Categories_Screen::class, 'easyq_action', array( 'title' => 'Added without a nonce' ) ) ),
			'class-email-templates-screen.php: self::NONCE, self::nonce_name( $form )' => array( $form( Email_Templates_Screen::class, 'easyq_action', array() ) ),
			'class-tools-screen.php: self::NONCE, self::nonce_name( $form )' => array( $form( Tools_Screen::class, 'easyq_tool', array() ) ),
			'class-user-fields-screen.php: self::NONCE, self::nonce_name( $form )' => array( $form( User_Fields_Screen::class, 'easyq_action', array( 'label' => 'Added without a nonce' ) ) ),
			'class-categories-screen.php: \'bulk-easyq-categories\'' => array(
				static function (): void {
					$_POST    = array(
						'action'     => 'delete',
						'categories' => array( '1' ),
					);
					$_REQUEST = $_POST;
					( new Categories_Screen() )->load();
				},
			),
			'class-user-fields-screen.php: \'bulk-easyq-user-fields\'' => array(
				static function (): void {
					$_POST    = array(
						'action' => 'delete',
						'fields' => array( '1' ),
					);
					$_REQUEST = $_POST;
					( new User_Fields_Screen() )->load();
				},
			),
			'class-network-removal-screen.php: self::NONCE' => array(
				static function (): void {
					$_REQUEST = array( 'action' => 'stop' );
					( new \EasyQ\Admin\Network_Removal_Screen() )->load();
				},
			),
			'class-user-levels-screen.php: self::NONCE . $user_id' => array(
				static function (): void {
					$user     = self::factory()->user->create();
					$_POST    = array(
						'submit'  => 'Save',
						'user_id' => (string) $user,
					);
					$_REQUEST = $_POST;
					( new \EasyQ\Admin\User_Levels_Screen() )->load();
				},
			),
			'class-users-screen.php: \'bulk-users\''       => array(
				static function (): void {
					$_REQUEST = array(
						'action' => 'easyq_block',
						'users'  => array( (string) self::factory()->user->create() ),
					);
					( new \EasyQ\Admin\Users_Screen() )->handle_bulk_request();
				},
			),
			'class-settings-screen.php: \'easyq_newsletter\', \'_wpnonce_easyq-newsletter\'' => array(
				static function (): void {
					$_POST    = array( 'do' => 'cancel' );
					$_REQUEST = $_POST;
					( new \EasyQ\Admin\Settings_Screen() )->newsletter_action();
				},
			),
			'class-site-health.php: self::REPAIR_ACTION'   => array(
				static function (): void {
					( new \EasyQ\Health\Site_Health() )->repair_tables();
				},
			),
			// Block, unblock and hide all posts of an address: the only guard, as the action goes
			// through rest_do_request() with the rights of the user.
			'class-posts-screen.php: \'easyq-ip_\' . $filters[\'ip\']' => array(
				static function (): void {
					$_GET     = array( 'ip' => '192.0.2.44' );
					$_POST    = array( 'easyq_ip_action' => 'block' );
					$_REQUEST = $_POST + $_GET;
					( new Posts_Screen() )->handle();
				},
			),
			'class-posts-screen.php: \'easyq-post-\' . $action . \'_\' . $ids[0]' => array(
				static function (): void {
					$_GET     = array(
						'action'   => 'hide',
						'post'     => '1',
						'_wpnonce' => 'invalid',
					);
					$_REQUEST = $_GET;
					( new Posts_Screen() )->handle();
				},
			),
			'class-posts-screen.php: \'bulk-easyq-posts\'' => array(
				static function (): void {
					$_REQUEST = array(
						'action'           => 'hide',
						'post'             => array( '1', '2' ),
						'_wp_http_referer' => '/wp-admin/admin.php?page=easyq-posts',
					);
					( new Posts_Screen() )->handle();
				},
			),
		);
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * Each check stops the request with core's answer to a missing nonce (wp_nonce_ays()), before
	 * anything changes; a redirect means the action went through.
	 *
	 * @dataProvider provide_referer_checks
	 *
	 * @param \Closure $send Sends the request without its nonce.
	 */
	public function test_a_request_without_its_nonce_is_refused( \Closure $send ): void {
		$categories = count( Services::categories()->all() );
		$fields     = count( Services::user_fields()->all() );
		$blocked    = Options::get_string( 'spam', 'block_ips_write' );
		add_filter(
			'wp_redirect',
			static function ( $location ): never {
				throw new \RuntimeException( 'The action went through to ' . esc_url_raw( (string) $location ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test only.
			}
		);

		try {
			$send();
			$this->fail( 'The request went through.' );
		} catch ( WPDieException $e ) {
			$this->assertStringContainsString( __( 'The link you followed has expired.' ), $e->getMessage() ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own sentence.
		}

		$this->assertSame( $categories, count( Services::categories()->all() ) );
		$this->assertSame( $fields, count( Services::user_fields()->all() ) );
		$this->assertSame( $blocked, Options::get_string( 'spam', 'block_ips_write' ) );
	}

	public function test_every_referer_check_of_the_plugin_has_a_request_without_its_nonce(): void {
		$found = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/includes' ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$source = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the source of the plugin.
			// Calls only, not the mentions in docblocks.
			preg_match_all( '~^\s*check_admin_referer\(\s*(.+?)\s*\);~m', $source, $calls );
			foreach ( $calls[1] as $action ) {
				$found[] = $file->getFilename() . ': ' . $action;
			}
		}
		sort( $found );
		$listed = array_keys( self::provide_referer_checks() );
		sort( $listed );

		$this->assertSame( $listed, $found );
	}

	/**
	 * Returns the error codes a screen keeps for its form.
	 *
	 * @param object $screen Screen.
	 * @return string[]
	 */
	private static function errors( object $screen ): array {
		$errors = ( new \ReflectionProperty( $screen, 'errors' ) )->getValue( $screen );

		return $errors instanceof \WP_Error ? array_map( 'strval', $errors->get_error_codes() ) : array();
	}

	/**
	 * @dataProvider provide_forms
	 *
	 * @param class-string $screen Screen.
	 */
	public function test_a_refusal_has_the_page_of_core( string $screen ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		try {
			( new $screen() )->handle( array() );
			$this->fail( 'The change went through.' );
		} catch ( WPDieException $e ) {
			// As wp-admin/options.php and edit-tags.php: a heading, core's sentence and 403.
			$this->assertMatchesRegularExpression( '~^<h1>You need a higher level of permission\.</h1><p>Sorry, you are not allowed to [^<.]+\.</p>$~', $e->getMessage() );
			$this->assertSame( 403, $e->getCode() );
		}
	}

	public function test_every_refusal_of_the_admin_and_every_general_refusal_is_worded_as_in_core(): void {
		// Every refusal of a screen or a change stops through Refusal::stop(); wp_die() itself
		// is left to answers that are no refusal (the form whose page is gone, Form_Handler).
		$root  = dirname( __DIR__, 2 ) . '/includes';
		$found = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() || in_array( $file->getFilename(), array( 'class-refusal.php', 'class-form-handler.php' ), true ) ) {
				continue;
			}
			$source = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the source of the plugin.
			if ( str_contains( $source, 'wp_die(' ) ) {
				$found[] = $file->getFilename() . ': wp_die()';
			}
			// One general sentence, core's: "Sorry, you are not allowed to do that." (REST server, script-loader.php).
			if ( 1 === preg_match( '~not allowed to do this|[\'"]You are not allowed~', $source ) ) {
				$found[] = $file->getFilename() . ': wording';
			}
		}
		$this->assertSame( array(), $found );

		$this->assertSame( __( 'Sorry, you are not allowed to do that.' ), \EasyQ\REST\REST_Errors::permission( 'unknown reason' )->get_error_message() ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own sentence.
		$this->assertStringContainsString( __( 'Sorry, you are not allowed to do that.' ), \EasyQ\Blocks\Render\Forms::permission_message( 'unknown reason' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own sentence.
	}

	public function test_a_failed_save_of_a_category_does_not_go_on_to_delete_it(): void {
		$id = Services::categories()->create( null, 'Kept' );
		$this->assertIsInt( $id );
		$screen = new Categories_Screen();

		// The form of the deletion would send `confirm`; the save form does not, but the switch must stop anyway.
		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'save',
					'category'     => (string) $id,
					'title'        => '',
					'confirm'      => '1',
				)
			)
		);

		$this->assertNotNull( Services::categories()->find( $id ) );
		$this->assertContains( 'title', self::errors( $screen ) );
	}

	public function test_a_failed_save_of_a_user_field_does_not_go_on_to_delete_it(): void {
		$id = Services::user_fields()->create( 'kept', 'Kept', 0, null );
		$this->assertIsInt( $id );
		$screen = new User_Fields_Screen();

		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'save',
					'field'        => (string) $id,
					'label'        => str_repeat( 'x', 300 ),
					'confirm'      => '1',
				)
			)
		);

		$this->assertNotNull( Services::user_fields()->find( $id ) );
		$this->assertNotContains( 'confirm', self::errors( $screen ) );
		$this->assertNotSame( array(), self::errors( $screen ) );
	}

	public function test_the_ip_panel_shows_only_to_those_who_may_see_addresses(): void {
		// The sanitizer of the setting holds the choices of the screen; the test sets the value as stored.
		remove_all_filters( 'sanitize_option_' . Options::option_name( 'permissions' ) );
		Options::update( 'permissions', array( 'permit_anon_view_ips' => Permits::ADMINS ) );
		$_GET   = array( 'ip' => '192.0.2.44' );
		$render = static function (): string {
			set_current_screen( 'easyq_page_' . Posts_Screen::PAGE );
			ob_start();
			( new Posts_Screen() )->render();

			return (string) ob_get_clean();
		};

		$this->assertStringContainsString( '<h2>IP address 192.0.2.44</h2>', $render() );

		// A moderator who may not see addresses gets the list, not the panel with its block rules.
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertTrue( current_user_can( 'easyq_moderate' ) );
		$this->assertFalse( current_user_can( 'easyq_view_ips' ) );
		$html = $render();
		$this->assertStringNotContainsString( 'IP address 192.0.2.44', $html );
		$this->assertStringNotContainsString( 'Block this IP address', $html );
	}
}
