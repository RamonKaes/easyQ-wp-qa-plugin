<?php
/**
 * Plugin bootstrap.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin components into WordPress.
 *
 * @since 1.0.0
 */
final class Plugin {

	/**
	 * Registers all components. Runs on `plugins_loaded`.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		Database\Schema::register_meta_tables();
		add_action( 'switch_blog', array( Database\Schema::class, 'register_meta_tables' ) );

		( new Database\Installer() )->register();

		// While the data is removed from the network admin, easyQ is off as if it were
		// deactivated; only the screen of the removal remains (Uninstaller::removing()).
		if ( Uninstaller::removing() ) {
			if ( is_admin() ) {
				( new Admin\Network_Removal_Screen() )->register();
			}
			return;
		}

		( new Capabilities() )->register();
		( new Settings\Registry() )->register();
		( new Events\Activity_Tracker() )->register();
		Services::limits()->register();
		( new Limits\Account_Limits() )->register();
		Services::points()->register();
		( new Users\User_Status() )->register();
		( new Users\User_Events( Services::posts(), Services::points() ) )->register();
		( new Users\Avatars() )->register();
		( new Users\Registration() )->register();
		( new Users\Blocked_Names() )->register();
		( new Users\Visitor_Key() )->register();
		( new Mail\Notifications() )->register();
		Services::favorites()->register();
		Services::updates()->register();
		Services::notices()->register();
		Services::messages()->register();
		Services::newsletter()->register();
		( new Privacy\Privacy() )->register();
		( new Privacy\IP_Retention() )->register();
		( new Privacy\Policy_Text() )->register();
		( new Health\Site_Health() )->register();
		( new REST\REST_API() )->register();

		$router = new Frontend\Router();
		Blocks\Block_Context::set_router( $router );
		$router->register();
		( new Frontend\Templates( $router ) )->register();
		( new Frontend\Page_Meta( $router ) )->register();
		( new Feeds\Feeds( $router ) )->register();
		Frontend\Sitemap_Provider::register();
		( new Frontend\Navigation( $router ) )->register();
		( new Frontend\Form_Handler() )->register();
		( new Blocks\Blocks() )->register();
		( new Blocks\Patterns() )->register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			// Not covered: needs the constant WP_CLI; Plugin_Start_Test runs it in a process of its own.
			CLI\Command::register();
		}

		if ( is_admin() ) {
			( new Admin\Profile_Screen() )->register();
			( new Admin\Users_Screen() )->register();
			( new Admin\User_Levels_Screen() )->register();
			( new Admin\Dashboard_Screen() )->register();
			( new Admin\Settings_Screen() )->register();
			( new Admin\Categories_Screen() )->register();
			( new Admin\Posts_Screen() )->register();
			( new Admin\Points_Screen() )->register();
			( new Admin\User_Fields_Screen() )->register();
			( new Admin\Email_Templates_Screen() )->register();
			( new Admin\Tools_Screen() )->register();
			( new Admin\Network_Removal_Screen() )->register();
		}
	}
}
