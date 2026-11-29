<?php
/**
 * Data removal on uninstall.
 *
 * @package easyQ
 * @since 0.1.0
 */

namespace EasyQ;

use EasyQ\Database\DB;
use EasyQ\Database\Installer;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Router;
use EasyQ\Mail\Templates;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Privacy\IP_Retention;
use EasyQ\Settings\Options;
use EasyQ\Stats\Counts;
use EasyQ\Users\Avatars;
use EasyQ\Users\Site_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Removes the plugin data when the plugin is deleted.
 *
 * Data is only removed from sites whose owner enabled "Delete data on uninstall".
 *
 * @since 0.1.0
 */
final class Uninstaller {

	/**
	 * Prefix of all user meta keys written by the plugin.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	public const USER_META_PREFIX = 'easyq_';

	/**
	 * Prefix of the names of all transients.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	private const TRANSIENT_PREFIX = 'easyq_';

	/**
	 * Option of the main network with the state of a removal from the network admin:
	 * the last site done (`after`) and whether a site done kept its data (`kept`).
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	public const REMOVAL_OPTION = 'easyq_removal';

	/**
	 * Sites done in one request of a removal, as core upgrades a network
	 * (`wp-admin/network/upgrade.php`).
	 *
	 * @since 0.1.0
	 *
	 * @var int
	 */
	public const SITES_PER_STEP = 5;

	/**
	 * Network option: when the daily run last removed the data of deleted sites.
	 *
	 * @since 0.1.0
	 *
	 * @var string
	 */
	public const SWEEP_OPTION = 'easyq_deleted_sites_swept';

	/**
	 * Removes the data of every site that opted in.
	 *
	 * On a network only the sites easyQ installed itself are visited (Installer::installed_sites()),
	 * and of those only the ones a removal from the network admin has not done yet
	 * (`Admin\Network_Removal_Screen`): core deletes a plugin in one request
	 * (`uninstall_plugin()`), and a network of thousands of sites does not fit into one.
	 *
	 * @since 0.1.0
	 */
	public static function run(): void {
		if ( ! is_multisite() ) {
			self::clear_scheduled_events();
			if ( self::site_opted_in() ) {
				self::uninstall_site();
				self::delete_user_meta();
			}
			return;
		}

		$state        = self::removal() ?? array(
			'after' => 0,
			'kept'  => false,
		);
		$all_opted_in = ! $state['kept'];
		foreach ( self::remaining_sites( $state['after'] ) as $site_id ) {
			if ( ! self::remove_site( $site_id ) ) {
				$all_opted_in = false;
			}
		}

		// Sites deleted before keep no data of their own: their tables and meta go in any case.
		self::remove_data_of_deleted_sites();

		// User meta is shared by all sites of a network; keep it while any site keeps its data.
		if ( $all_opted_in ) {
			self::delete_user_meta();
		}

		delete_network_option( get_main_network_id(), self::REMOVAL_OPTION );
		delete_network_option( get_main_network_id(), self::SWEEP_OPTION );
	}

	/**
	 * Returns the state of a removal from the network admin, or null when none has started.
	 *
	 * @since 0.1.0
	 *
	 * @return array{after: int, kept: bool}|null
	 */
	public static function removal(): ?array {
		if ( ! is_multisite() ) {
			return null;
		}

		$state = get_network_option( get_main_network_id(), self::REMOVAL_OPTION, false );
		if ( ! is_array( $state ) ) {
			return null;
		}

		return array(
			'after' => isset( $state['after'] ) && is_numeric( $state['after'] ) ? (int) $state['after'] : 0,
			'kept'  => ! empty( $state['kept'] ),
		);
	}

	/**
	 * Tells whether a removal from the network admin has started. Until the plugin is deleted
	 * or the removal is stopped, easyQ stays off on every site of the network, as if it were
	 * deactivated, so that no site installs its tables again.
	 *
	 * @since 0.1.0
	 *
	 * @return bool
	 */
	public static function removing(): bool {
		return null !== self::removal();
	}

	/**
	 * Starts a removal from the network admin.
	 *
	 * @since 0.1.0
	 */
	public static function start_removal(): void {
		if ( is_multisite() && ! self::removing() ) {
			self::save_removal( 0, false );
		}
	}

	/**
	 * Stops a removal: easyQ runs again, and the sites whose data is gone install it anew.
	 *
	 * @since 0.1.0
	 */
	public static function stop_removal(): void {
		delete_network_option( get_main_network_id(), self::REMOVAL_OPTION );
	}

	/**
	 * Removes the data of the next sites of a removal from the network admin.
	 *
	 * @since 0.1.0
	 *
	 * @return int[] IDs of the sites done; none when the removal is done or has not started.
	 */
	public static function remove_next_sites(): array {
		$state = self::removal();
		if ( null === $state ) {
			return array();
		}

		$done = array_slice( self::remaining_sites( $state['after'] ), 0, self::SITES_PER_STEP );
		foreach ( $done as $site_id ) {
			if ( ! self::remove_site( $site_id ) ) {
				$state['kept'] = true;
			}
			$state['after'] = $site_id;
			// Saved after every site, so that a request that dies goes on where it stopped.
			self::save_removal( $state['after'], $state['kept'] );
		}

		return $done;
	}

	/**
	 * Returns the sites of the network with tables of easyQ that a removal has not done yet.
	 *
	 * @since 0.1.0
	 *
	 * @param int $after Last site done.
	 * @return int[] Site IDs in ascending order; sites deleted from the network are left to
	 *               remove_data_of_deleted_sites().
	 */
	public static function remaining_sites( int $after = 0 ): array {
		$sites = array_filter(
			Installer::installed_sites(),
			static fn ( int $site_id ): bool => $site_id > $after && null !== get_site( $site_id )
		);
		sort( $sites );

		return $sites;
	}

	/**
	 * Saves the state of a removal.
	 *
	 * @since 0.1.0
	 *
	 * @param int  $after Last site done.
	 * @param bool $kept  Whether a site done kept its data.
	 */
	private static function save_removal( int $after, bool $kept ): void {
		update_network_option(
			get_main_network_id(),
			self::REMOVAL_OPTION,
			array(
				'after' => $after,
				'kept'  => $kept,
			)
		);
	}

	/**
	 * Removes the scheduled events of a site of the network, and its data if it opted in.
	 *
	 * @since 0.1.0
	 *
	 * @param int $site_id Site ID.
	 * @return bool False when the site keeps data of easyQ.
	 */
	private static function remove_site( int $site_id ): bool {
		switch_to_blog( $site_id );
		// What deactivation removes, which skips the sites of a large network: rewrite rules,
		// a sending of the newsletter and the scheduled events.
		Installer::deactivate_site();
		$removed = true;
		if ( self::site_opted_in() ) {
			self::uninstall_site();
		} elseif ( Installer::installed_version() > 0 ) {
			// A site that never finished its install keeps nothing, so it does not keep the meta of the network.
			$removed = false;
		}
		restore_current_blog();

		return $removed;
	}

	/**
	 * Removes the scheduled events of the current site, whether or not it keeps its data.
	 *
	 * Deactivation removes them too, but skips the sites of a large network.
	 *
	 * @since 0.1.0
	 */
	private static function clear_scheduled_events(): void {
		wp_clear_scheduled_hook( Newsletter::CRON_HOOK );
		wp_clear_scheduled_hook( IP_Retention::CRON_HOOK );
	}

	/**
	 * Checks whether the current site asked for its data to be removed.
	 *
	 * @since 0.1.0
	 *
	 * @return bool
	 */
	public static function site_opted_in(): bool {
		return (bool) Options::get( 'general', 'delete_data_on_uninstall' );
	}

	/**
	 * Removes tables and options of the current site.
	 *
	 * @since 0.1.0
	 */
	public static function uninstall_site(): void {
		Schema::drop();
		Schema::flush_caches();
		Options::delete_all();
		delete_option( Templates::OPTION );
		delete_option( Installer::DB_VERSION_OPTION );
		delete_option( Counts::OPTION );
		delete_option( Router::RULES_OPTION );
		Newsletter::cancel();
		self::delete_options();
		self::delete_transients();
		self::delete_site_user_meta();
		// The mark of uploaded avatars; the images stay in the Media Library, like other uploads.
		delete_post_meta_by_key( Avatars::ATTACHMENT_META );
		Installer::forget_site( get_current_blog_id() );
	}

	/**
	 * Removes every other option of the current site whose name starts with the prefix of the
	 * plugin, such as the locks a stopped run of the tools or of the newsletter leaves behind.
	 *
	 * @since 0.1.0
	 */
	private static function delete_options(): void {
		$wpdb = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall; no API lists options by prefix.
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( self::TRANSIENT_PREFIX ) . '%' ) );
		foreach ( $names as $name ) {
			delete_option( (string) $name );
		}
	}

	/**
	 * Removes the transients of the current site: messages after redirects and counted views.
	 *
	 * Their names hold tokens, so `delete_transient()` cannot find them; see `delete_expired_transients()`.
	 *
	 * @since 0.1.0
	 */
	private static function delete_transients(): void {
		$wpdb = DB::wpdb();

		$sql = $wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX ) . '%',
			$wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX ) . '%'
		);
		if ( null !== $sql ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One-off cleanup on uninstall; no API deletes transients by prefix. Prepared above.
			$wpdb->query( $sql );
		}
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Removes the user meta of the current site, such as levels and blocks.
	 *
	 * @since 0.1.0
	 */
	public static function delete_site_user_meta(): void {
		self::delete_meta_with_prefix( Site_Meta::key( self::USER_META_PREFIX ) );
	}

	/**
	 * Removes all user meta written by the plugin.
	 *
	 * @since 0.1.0
	 */
	public static function delete_user_meta(): void {
		self::delete_meta_with_prefix( self::USER_META_PREFIX );

		// What core keeps per user for the screens of easyQ, named after the screens
		// (`get_plugin_page_hookname()`): hidden columns (`wp_ajax_hidden_columns()`), closed,
		// hidden and ordered boxes, and the layout.
		foreach ( array( 'manage', 'closedpostboxes_', 'metaboxhidden_', 'meta-box-order_', 'screen_layout_' ) as $setting ) {
			self::delete_meta_with_prefix( $setting . 'easyq_page_' );
			delete_metadata( 'user', 0, $setting . 'toplevel_page_easyq' . ( 'manage' === $setting ? 'columnshidden' : '' ), '', true );
		}
	}

	/**
	 * Deletes the user meta of all users whose key starts with a prefix.
	 *
	 * @since 0.1.0
	 *
	 * @param string $prefix Meta key prefix.
	 */
	public static function delete_meta_with_prefix( string $prefix ): void {
		$wpdb = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall; no API deletes meta by key prefix.
		$keys = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s',
				$wpdb->usermeta,
				$wpdb->esc_like( $prefix ) . '%'
			)
		);

		foreach ( array_filter( $keys, 'is_string' ) as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
	}

	/**
	 * Removes the tables and the user meta of easyQ that sites deleted from the network left
	 * behind.
	 *
	 * Core drops only the tables it knows and those a loaded plugin names
	 * (`wp_uninitialize_site()`, `wpmu_drop_tables`). When easyQ is active on some sites only,
	 * the network admin that deletes one does not load it, so its tables, with posts, email
	 * and IP addresses, would stay for good. The daily run of any site with easyQ removes them
	 * once a day for the whole network, as core runs a job of the network once a network
	 * (`wp_schedule_update_network_counts()`) and not on every site; the uninstall removes them
	 * at once (remove_data_of_deleted_sites()). Only the tables of sites easyQ installed itself
	 * (Installer::installed_sites()), as core drops by the list of a site's tables and never
	 * by a pattern of names, which would also match another install in the same database.
	 * Not on the main site only, as core: easyQ may not run there.
	 *
	 * @since 0.1.0
	 */
	public static function sweep_deleted_sites(): void {
		if ( ! is_multisite() ) {
			return;
		}

		$network = get_main_network_id();
		$swept   = get_network_option( $network, self::SWEEP_OPTION, 0 );
		if ( is_numeric( $swept ) && (int) $swept > time() - DAY_IN_SECONDS ) {
			return;
		}

		update_network_option( $network, self::SWEEP_OPTION, time() );
		self::remove_data_of_deleted_sites();
	}

	/**
	 * Removes the tables and the user meta of easyQ that sites deleted from the network left
	 * behind, now; see sweep_deleted_sites() for the daily run.
	 *
	 * @since 0.1.0
	 */
	public static function remove_data_of_deleted_sites(): void {
		if ( ! is_multisite() ) {
			return;
		}

		$wpdb    = DB::wpdb();
		$deleted = array();
		foreach ( Installer::installed_sites() as $site_id ) {
			if ( null === get_site( $site_id ) ) {
				$deleted[] = $site_id;
			}
		}

		foreach ( $deleted as $site_id ) {
			foreach ( Schema::table_names( $wpdb->get_blog_prefix( $site_id ) ) as $table ) {
				$sql = $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table );
				if ( null !== $sql ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the tables of easyQ of a site that no longer exists.
					$wpdb->query( $sql );
				}
			}
			self::delete_meta_with_prefix( $wpdb->get_blog_prefix( $site_id ) . self::USER_META_PREFIX );
			Installer::forget_site( $site_id );
		}
	}
}
