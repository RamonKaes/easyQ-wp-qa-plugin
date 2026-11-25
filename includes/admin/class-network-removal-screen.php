<?php
/**
 * Removal of the data of a network before the plugin is deleted.
 *
 * @package easyQ
 * @since 0.1.0
 */

namespace EasyQ\Admin;

use EasyQ\Uninstaller;

defined( 'ABSPATH' ) || exit;

/**
 * Removes the data of the sites of a network, five sites a request, before the plugin is
 * deleted.
 *
 * Core deletes a plugin in one request and then its files (`delete_plugins()`,
 * `uninstall_plugin()`), so the uninstall of easyQ cannot go on in a next request; on a
 * network of thousands of sites it would not end in one. Core upgrades a network five sites
 * a request, with a link to the next ones that the page follows on its own
 * (`wp-admin/network/upgrade.php`). This screen removes the data the same way, before the
 * plugin is deleted; the uninstall then does only the sites left (Uninstaller::run()).
 *
 * The screen exists while easyQ is loaded in the network admin: network-activated, or
 * active on the main site. Core loads no other plugins there (`wp-settings.php`:
 * `wp_get_active_network_plugins()`, `wp_get_active_and_valid_plugins()` of the current,
 * main site) and deletes only plugins that are not active (`wp-admin/plugins.php`, case
 * `delete-selected`, `is_plugin_inactive`). So the removal comes first, and deactivating and
 * deleting after it. Once it starts, easyQ is off on every site, as if deactivated, so that no
 * site installs its tables again before the plugin is deleted.
 *
 * Asks for `delete_plugins`, which core gives on a network to super admins only, and to no
 * one where files may not be changed (`map_meta_cap()`), as deleting the plugin itself.
 *
 * @since 0.1.0
 */
final class Network_Removal_Screen {

	/**
	 * Page slug.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	public const PAGE = 'easyq-remove-data';

	/**
	 * Nonce action.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	private const NONCE = 'easyq-remove-data';

	/**
	 * Capability, the one core asks to delete plugins.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	public const CAPABILITY = 'delete_plugins';

	/**
	 * Sites done in this request.
	 *
	 * @since 0.1.0
	 *
	 * @var int[]
	 */
	private array $done = array();

	/**
	 * Hooks the screen into the network admin.
	 *
	 * @since 0.1.0
	 */
	public function register(): void {
		if ( is_multisite() ) {
			add_action( 'network_admin_menu', array( $this, 'add_menu' ) );
		}
	}

	/**
	 * Adds the screen under Plugins, where the plugin is deleted.
	 *
	 * @since 0.1.0
	 */
	public function add_menu(): void {
		$hook = add_submenu_page( 'plugins.php', __( 'Remove Q&A Data', 'easyq' ), __( 'Remove Q&A Data', 'easyq' ), self::CAPABILITY, self::PAGE, array( $this, 'render' ) );
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Returns the address of the screen.
	 *
	 * @since 0.1.0
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, network_admin_url( 'plugins.php' ) );
	}

	/**
	 * Returns the address of the next step of the removal.
	 *
	 * @since 0.1.0
	 *
	 * @return string
	 */
	private static function step_url(): string {
		return self::url(
			array(
				'action'   => 'step',
				'_wpnonce' => wp_create_nonce( self::NONCE ),
			)
		);
	}

	/**
	 * Returns the action of the request.
	 *
	 * @since 0.1.0
	 *
	 * @return string
	 */
	private static function action(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects the action; each one is verified in load().
		return isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';
	}

	/**
	 * Adds help and runs an action before the page starts.
	 *
	 * @since 0.1.0
	 */
	public function load(): void {
		get_current_screen()?->add_help_tab(
			array(
				'id'      => 'easyq-overview',
				'title'   => __( 'Overview', 'easyq' ),
				'content' => '<p>' . esc_html__( 'Before you delete easyQ from a network, this screen removes its data, five sites at a time, as the network is upgraded. Only the sites whose administrators chose to delete the data on uninstall lose it; the other sites keep it. Once the removal starts, the Q&A area is off on every site of the network until you delete the plugin. If the removal stops, open this screen again to go on.', 'easyq' ) . '</p>',
			)
		);
		Help::sidebar();

		$action = self::action();
		if ( '' === $action ) {
			return;
		}

		check_admin_referer( self::NONCE );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to delete plugins for this site.', 'easyq' ), 403 );
		}

		switch ( $action ) {
			case 'start':
				Uninstaller::start_removal();
				wp_safe_redirect( self::step_url() );
				exit;

			case 'stop':
				Uninstaller::stop_removal();
				wp_safe_redirect( self::url( array( 'stopped' => '1' ) ) );
				exit;

			case 'step':
				$this->done = Uninstaller::remove_next_sites();
				break;
		}
	}

	/**
	 * Outputs the screen.
	 *
	 * @since 0.1.0
	 */
	public function render(): void {
		echo '<div class="wrap">';
		printf( '<h1>%s</h1>', esc_html__( 'Remove Q&A Data', 'easyq' ) );

		$state = Uninstaller::removal();
		if ( null === $state ) {
			$this->render_start();
		} elseif ( array() !== $this->done ) {
			$this->render_step();
		} elseif ( array() === Uninstaller::remaining_sites( $state['after'] ) ) {
			printf( '<p>%s</p>', esc_html__( 'All done! Now deactivate easyQ and delete it.', 'easyq' ) );
			printf( '<p><a class="button button-primary" href="%s">%s</a></p>', esc_url( network_admin_url( 'plugins.php' ) ), esc_html__( 'Go to Plugins', 'easyq' ) );
		} else {
			printf( '<p>%s</p>', esc_html__( 'The removal has stopped before the last site. It goes on where it stopped.', 'easyq' ) );
			printf( '<p><a class="button button-primary" href="%s">%s</a></p>', esc_url( self::step_url() ), esc_html__( 'Go On', 'easyq' ) );
		}

		// A step that goes on to the next sites offers no stop until it pauses.
		if ( null !== $state && array() === $this->done ) {
			$this->render_stop();
		}
		echo '</div>';
	}

	/**
	 * Outputs the start of the removal.
	 *
	 * @since 0.1.0
	 */
	private function render_start(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows the result of a verified action.
		if ( isset( $_GET['stopped'] ) ) {
			wp_admin_notice(
				esc_html__( 'The removal has stopped. The Q&A area is on again.', 'easyq' ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}

		printf( '<p>%s</p>', esc_html__( 'Before you delete easyQ, remove its data here: the uninstall runs in one request, which a large network does not fit into. The removal goes through the sites five at a time, as the network is upgraded.', 'easyq' ) );
		printf( '<p>%s</p>', esc_html__( 'Only the sites whose administrators chose "Delete data on uninstall" lose their data; the other sites keep it. Once the removal starts, the Q&A area is off on every site of the network until you delete the plugin.', 'easyq' ) );
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: number of sites. */
					_n( 'Sites with tables of easyQ: %s.', 'Sites with tables of easyQ: %s.', count( Uninstaller::remaining_sites() ), 'easyq' ),
					number_format_i18n( count( Uninstaller::remaining_sites() ) )
				)
			)
		);

		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		echo '<input type="hidden" name="action" value="start" />';
		wp_nonce_field( self::NONCE );
		submit_button( __( 'Remove Q&A Data', 'easyq' ), 'primary', 'submit', true );
		echo '</form>';
	}

	/**
	 * Outputs the sites of this step and goes on to the next ones, as core's upgrade does.
	 *
	 * @since 0.1.0
	 */
	private function render_step(): void {
		echo '<ul>';
		foreach ( $this->done as $site_id ) {
			printf( '<li>%s</li>', esc_html( get_home_url( $site_id ) ) );
		}
		echo '</ul>';

		$next = self::step_url();
		printf(
			'<p>%s <a class="button" href="%s">%s</a></p>',
			esc_html__( 'If your browser does not start loading the next page automatically, click this link:', 'easyq' ),
			esc_url( $next ),
			esc_html__( 'Next Sites', 'easyq' )
		);
		wp_print_inline_script_tag( 'setTimeout( function () { location.href = ' . (string) wp_json_encode( esc_url_raw( $next ) ) . '; }, 250 );' );
	}

	/**
	 * Outputs the button that stops the removal.
	 *
	 * @since 0.1.0
	 */
	private function render_stop(): void {
		printf( '<h2>%s</h2>', esc_html__( 'Keep easyQ', 'easyq' ) );
		printf( '<p>%s</p>', esc_html__( 'Stopping turns the Q&A area on again. The sites whose data is removed start with an empty one.', 'easyq' ) );
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		echo '<input type="hidden" name="action" value="stop" />';
		wp_nonce_field( self::NONCE );
		submit_button( __( 'Stop the Removal', 'easyq' ), 'secondary', 'submit', false );
		echo '</form>';
	}
}
