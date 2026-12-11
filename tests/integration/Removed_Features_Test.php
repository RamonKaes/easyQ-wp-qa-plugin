<?php
/**
 * Tests that the features removed in 1.1.0 stay removed.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

/**
 * The plugin takes over no job that WordPress controls itself or for which the admin uses a
 * plugin (owner's rule and decision of 2026-12-11, decision 92 of `docs/feature-mapping.md`).
 * Each test holds one removed feature: no callback of easyQ on the hooks of core it used.
 *
 * @coversNothing
 */
final class Removed_Features_Test extends Test_Case {

	public function test_easyq_leaves_the_login_and_the_registration_of_wordpress_unlimited(): void {
		foreach ( array( 'authenticate', 'wp_login_failed', 'after_signup_user', 'after_signup_site' ) as $hook ) {
			$this->assertSame( array(), self::callbacks_of_easyq( $hook ), $hook );
		}
		// The registration form keeps the fields and checks of easyQ, none of them a limit.
		$this->assertSame( array( 'EasyQ\\Users\\Blocked_Names::check_registration', 'EasyQ\\Users\\Registration::validate' ), self::callbacks_of_easyq( 'registration_errors' ) );
		$this->assertSame( array( 'EasyQ\\Users\\Blocked_Names::check_signup', 'EasyQ\\Users\\Registration::validate_signup' ), self::callbacks_of_easyq( 'wpmu_validate_user_signup' ) );
		$this->assertFalse( class_exists( 'EasyQ\\Limits\\Account_Limits' ) );
		$this->assertFalse( defined( 'EasyQ\\Limits\\Limits::LOGINS' ) );
		$this->assertFalse( defined( 'EasyQ\\Limits\\Limits::REGISTRATIONS' ) );
	}

	public function test_wordpress_writes_and_sends_its_own_emails_about_new_users(): void {
		foreach ( array( 'wp_send_new_user_notification_to_admin', 'wp_new_user_notification_email_admin', 'wp_new_user_notification_email' ) as $hook ) {
			$this->assertSame( array(), self::callbacks_of_easyq( $hook ), $hook );
		}
		$this->assertSame( array(), array_intersect( array( 'welcome', 'u_registered', 'u_to_approve' ), array_keys( \EasyQ\Mail\Templates::defaults() ) ) );

		$user = self::factory()->user->create( array( 'user_email' => 'newcomer@example.com' ) );
		// The test site runs on localhost, and PHPMailer refuses core's default sender wordpress@localhost.
		add_filter( 'wp_mail_from', static fn ( string $from ): string => str_ends_with( $from, '@localhost' ) ? 'wordpress@example.com' : $from );
		reset_phpmailer_instance();
		wp_new_user_notification( $user, null, 'both' );
		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertCount( 2, $mailer->mock_sent );
		$this->assertSame( get_option( 'admin_email' ), $mailer->get_recipient( 'to', 0 )->address, 'Core emails the site owner.' );
		$this->assertSame( 'newcomer@example.com', $mailer->get_recipient( 'to', 1 )->address );
		foreach ( array( 0, 1 ) as $index ) {
			$sent = $mailer->get_sent( $index );
			$this->assertStringNotContainsString( 'has a new registered user', (string) $sent->subject );
			$this->assertStringNotContainsString( 'Welcome to', (string) $sent->subject );
			$this->assertStringNotContainsString( 'Thank you for registering', (string) $sent->body );
		}
	}

	public function test_easyq_sends_no_newsletter(): void {
		$this->assertFalse( class_exists( 'EasyQ\\Newsletter\\Newsletter' ) );
		$this->assertSame( array(), self::callbacks_of_easyq( 'easyq_newsletter_batch' ) );
		$this->assertSame( array(), self::callbacks_of_easyq( 'admin_post_easyq_newsletter' ) );
		$this->assertSame( array(), preg_grep( '#^/easyq/v1/newsletter#', array_keys( rest_get_server()->get_routes( 'easyq/v1' ) ) ) );
		$this->assertArrayNotHasKey( 'newsletter', \EasyQ\Settings\Fields::tabs() );
		$this->assertNotContains( 'newsletter', \EasyQ\Settings\Options::sections() );
		$this->assertArrayNotHasKey( 'easyq-newsletter', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayNotHasKey( 'easyq-newsletter', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );

		// Core's registration form asks for no subscription.
		\EasyQ\Settings\Options::update( 'users', array( 'show_register_terms' => true ) );
		ob_start();
		do_action( 'register_form' );
		$form = (string) ob_get_clean();
		$this->assertStringContainsString( 'name="easyq_terms"', $form );
		$this->assertStringNotContainsString( 'newsletter', $form );

		// A batch an older version left scheduled goes with the deactivation.
		$this->assertContains( 'easyq_newsletter_batch', \EasyQ\Database\Installer::REMOVED_CRON_HOOKS );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'easyq_newsletter_batch' );
		\EasyQ\Database\Installer::deactivate();
		$this->assertFalse( wp_next_scheduled( 'easyq_newsletter_batch' ) );
	}

	public function test_easyq_offers_no_feedback_form(): void {
		$this->assertFalse( class_exists( 'EasyQ\\Feedback\\Feedback' ) );
		$this->assertFalse( class_exists( 'EasyQ\\REST\\Feedback_Controller' ) );
		$this->assertFalse( \WP_Block_Type_Registry::get_instance()->is_registered( 'easyq/feedback-form' ) );
		$this->assertSame( array(), preg_grep( '#^/easyq/v1/feedback#', array_keys( rest_get_server()->get_routes( 'easyq/v1' ) ) ) );
		$this->assertArrayNotHasKey( 'feedback', \EasyQ\Frontend\Routes::SIMPLE );
		$this->assertSame( 'not_found', \EasyQ\Blocks\Block_Context::router()->resolve( 'feedback', null, null )->name );
		$this->assertArrayNotHasKey( 'easyq-feedback', ( new \EasyQ\Frontend\Templates( \EasyQ\Blocks\Block_Context::router() ) )->definitions() );
		$this->assertArrayNotHasKey( 'feedback', \EasyQ\Mail\Templates::defaults() );
		$this->assertArrayNotHasKey( 'feedback', \EasyQ\Events\Events::HOOKS );
		$this->assertNotContains( 'K', ( new \ReflectionClass( \EasyQ\Limits\Limits::class ) )->getConstants() );
		$settings = array_merge( ...array_values( \EasyQ\Settings\Options::defaults() ) );
		foreach ( array( 'feedback_enabled', 'email_privacy', 'max_rate_ip_feedback', 'max_rate_user_feedback' ) as $key ) {
			$this->assertArrayNotHasKey( $key, $settings, $key );
		}

		// The address of the site owner stays: it gets the emails about posts.
		$this->assertArrayHasKey( 'feedback_email', $settings );
		// The forms that stay keep the hooks a captcha plugin uses.
		$this->assertStringContainsString( 'easyq_{$type}_form', (string) file_get_contents( \EasyQ\PLUGIN_DIR . '/includes/blocks/render/class-forms.php' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin.
	}

	public function test_easyq_takes_no_avatar_uploads_and_shows_the_avatar_of_core(): void {
		$this->assertFalse( class_exists( 'EasyQ\\Users\\Avatar_Editor_Imagick' ) );
		$this->assertSame( array( 'url' ), get_class_methods( \EasyQ\Users\Avatars::class ) );
		$this->assertSame( array(), self::callbacks_of_easyq( 'pre_get_avatar_data' ) );
		$this->assertSame( array(), self::callbacks_of_easyq( 'wp_image_editors' ) );
		$this->assertNotContains( 'U', ( new \ReflectionClass( \EasyQ\Limits\Limits::class ) )->getConstants() );
		$settings = array_merge( ...array_values( \EasyQ\Settings\Options::defaults() ) );
		foreach ( array( 'avatar_allow_upload', 'avatar_store_size', 'max_rate_ip_uploads', 'max_rate_user_uploads' ) as $key ) {
			$this->assertArrayNotHasKey( $key, $settings, $key );
		}

		// A file sent with the own profile stores nothing; the account form asks for none.
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$tmp = wp_tempnam( 'avatar' );
		copy( DIR_TESTDATA . '/images/canola.jpg', $tmp );
		$before  = count(
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
					'fields'      => 'ids',
					'numberposts' => -1,
				)
			)
		);
		$request = new \WP_REST_Request( 'POST', '/easyq/v1/users/me' );
		$request->set_file_params(
			array(
				'avatar' => array(
					'name'     => 'canola.jpg',
					'type'     => 'image/jpeg',
					'tmp_name' => $tmp,
					'size'     => (int) filesize( $tmp ),
					'error'    => UPLOAD_ERR_OK,
				),
			)
		);
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
		wp_delete_file( $tmp );
		$this->assertSame(
			$before,
			count(
				get_posts(
					array(
						'post_type'   => 'attachment',
						'post_status' => 'any',
						'fields'      => 'ids',
						'numberposts' => -1,
					)
				)
			)
		);
		$form = do_blocks( '<!-- wp:easyq/account /-->' );
		$this->assertStringContainsString( 'name="notifications"', $form );
		$this->assertStringNotContainsString( 'type="file"', $form );
		$this->assertStringNotContainsString( 'multipart/form-data', $form );

		// The picture is the one core gives, also from an avatar plugin.
		update_option( 'show_avatars', '1' );
		$plugin = static fn ( array $args ): array => array( 'url' => 'https://example.org/own-picture.png' ) + $args;
		add_filter( 'pre_get_avatar_data', $plugin );
		$url    = \EasyQ\Users\Avatars::url( $user, 96 );
		remove_filter( 'pre_get_avatar_data', $plugin );
		$this->assertSame( 'https://example.org/own-picture.png', $url );
		$this->assertStringContainsString( 'gravatar.com', (string) \EasyQ\Users\Avatars::url( $user, 96 ) );
	}

	public function test_wordpress_sets_the_sender_of_the_emails(): void {
		// A sender address that version 1.0 stored is not used: core sets the sender.
		update_option( \EasyQ\Settings\Options::option_name( 'emails' ), array( 'from_email' => 'old-sender@example.org' ) + \EasyQ\Settings\Options::get_section( 'emails' ) );
		add_filter( 'wp_mail_from', static fn (): string => 'core-sender@example.com' );
		reset_phpmailer_instance();
		( new \EasyQ\Mail\Mailer() )->send( 'u_approved', array( new \EasyQ\Mail\Recipient( 'someone@example.com' ) ), static fn (): array => array( '###URL###' => 'https://example.com' ) );
		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );
		$this->assertNotFalse( $sent );
		$this->assertStringNotContainsString( 'old-sender@example.org', (string) $sent->header );
		$this->assertStringContainsString( 'From: WordPress <core-sender@example.com>', (string) $sent->header );

		$this->assertArrayNotHasKey( 'from_email', \EasyQ\Settings\Fields::section( 'emails' ) );
		$this->assertArrayNotHasKey( 'from_email', \EasyQ\Settings\Options::get_section( 'emails' ) );
		foreach ( array( 'wp_mail_from', 'wp_mail_from_name' ) as $hook ) {
			$this->assertSame( array(), self::callbacks_of_easyq( $hook ), $hook );
		}
	}

	/**
	 * Returns the callbacks of easyQ on a hook as class and method, sorted.
	 *
	 * @param string $hook Name of the hook.
	 * @return string[]
	 */
	private static function callbacks_of_easyq( string $hook ): array {
		global $wp_filter;

		$found = array();
		if ( ! isset( $wp_filter[ $hook ] ) ) {
			return $found;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if ( is_array( $function ) ) {
					$class = is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0];
					$name  = $class . '::' . (string) $function[1];
				} elseif ( $function instanceof \Closure ) {
					$reflection = new \ReflectionFunction( $function );
					$class      = (string) $reflection->getFileName();
					$name       = 'closure in ' . $class;
					$class      = str_starts_with( $class, \EasyQ\PLUGIN_DIR . '/includes/' ) ? 'EasyQ\\' : '';
				} else {
					$class = is_string( $function ) ? $function : '';
					$name  = $class;
				}
				if ( str_starts_with( ltrim( $class, '\\' ), 'EasyQ\\' ) ) {
					$found[] = $name;
				}
			}
		}
		sort( $found );

		return $found;
	}
}
