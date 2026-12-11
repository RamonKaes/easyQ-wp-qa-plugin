<?php
/**
 * Installation and upgrades.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Database;

use EasyQ\Settings\Options;
use EasyQ\Users\User_Fields;
use WP_Site;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and upgrades the plugin data on single sites and multisite networks.
 *
 * @since 1.0.0
 */
final class Installer {

	/**
	 * Current database schema version. Increase it with every schema change.
	 *
	 * Version 3 keeps the count of the answers under shown questions (F-364), version 4 adds the
	 * index of the unselected questions (F-371); dbDelta() adds it on the next request. Version 5
	 * removes what sites stored for the features removed in 1.1.0 (decision 92 of the feature
	 * mapping), see remove_data_of_removed_features(), and stores the edited email templates as
	 * typed, see store_templates_as_typed(). Version 6 adds the sort keys of the posts screen,
	 * `question_id` and `author_key`, and fills them for every post (F-471).
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const DB_VERSION = 6;

	/**
	 * Option that stores the installed schema version of a site.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const DB_VERSION_OPTION = 'easyq_db_version';

	/**
	 * Option with the time of the last upgrade dbDelta() could not finish.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const FAILED_OPTION = 'easyq_db_upgrade_failed';

	/**
	 * Seconds before a request tries a failed upgrade again; activating the plugin tries at once.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private const RETRY_AFTER = HOUR_IN_SECONDS;

	/**
	 * Option of the main network with the sites of a network on which easyQ created its tables.
	 *
	 * Core drops the tables of a deleted site that it knows or a loaded plugin names
	 * (`wp_uninitialize_site()`, `wpmu_drop_tables`), never by the pattern of their names; a
	 * database may hold another install whose prefix starts with the same letters. When easyQ
	 * was not loaded as a site was deleted, this list tells which tables were its own.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const SITES_OPTION = 'easyq_sites';

	/**
	 * Scheduled events of the features removed in 1.1.0 (decision 92 of the feature mapping),
	 * which a site may still have: the batches of the newsletter.
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	public const REMOVED_CRON_HOOKS = array( 'easyq_newsletter_batch' );

	/**
	 * Post meta with which easyQ 1.0 marked the images users uploaded as their avatar, with the
	 * user ID; the images stay in the Media Library, like other uploads.
	 *
	 * @since 1.1.0
	 *
	 * @var string
	 */
	public const REMOVED_ATTACHMENT_META = '_easyq_avatar_user';

	/**
	 * Options of the features removed in 1.1.0: the settings of the newsletter and its run.
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	public const REMOVED_OPTIONS = array( 'easyq_settings_newsletter', 'easyq_newsletter_run', 'easyq_newsletter_run_lock' );

	/**
	 * Start of the names of the transients of the features removed in 1.1.0: the errors of a
	 * newsletter run, kept for the settings screen.
	 *
	 * @since 1.1.0
	 *
	 * @var string
	 */
	public const REMOVED_TRANSIENT_PREFIX = 'easyq_newsletter_error_';

	/**
	 * User meta of the features removed in 1.1.0, without the site prefix (`Site_Meta::key()`):
	 * the subscription of the newsletter and the uploaded avatar.
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	public const REMOVED_USER_META = array( 'easyq_newsletter', 'easyq_newsletter_key', 'easyq_newsletter_consent', 'easyq_newsletter_sent', 'easyq_avatar_id' );

	/**
	 * Email templates of the features removed in 1.1.0, whose edited texts a site may have stored.
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	public const REMOVED_TEMPLATES = array( 'welcome', 'u_registered', 'u_to_approve', 'feedback' );

	/**
	 * Actions of the rate limits removed in 1.1.0: registrations, logins, feedback and uploads.
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	public const REMOVED_LIMITS = array( 'R', 'L', 'K', 'U' );

	/**
	 * Hooks the installer into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'wp_initialize_site', array( self::class, 'initialize_site' ), 200 );
		add_filter( 'wpmu_drop_tables', array( self::class, 'filter_drop_tables' ), 10, 2 );
		add_action( 'wp_uninitialize_site', array( self::class, 'uninitialize_site' ) );

		// The defaults of the settings are translated: not before `init`, where core loads
		// translations (`_load_textdomain_just_in_time()` warns before `after_setup_theme`).
		if ( did_action( 'init' ) ) {
			self::maybe_upgrade();
		} else {
			add_action( 'init', array( self::class, 'maybe_upgrade' ), 0 );
		}
	}

	/**
	 * Runs on plugin activation.
	 *
	 * On network activation only the current site is installed in the request; each other
	 * site installs itself on its next request (maybe_upgrade()), as core upgrades the sites
	 * of a network one by one instead of in one request (`network/upgrade.php`), and spam,
	 * deleted and archived sites, which serve no requests, are left alone.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $network_wide Whether the plugin is being activated for the whole network.
	 */
	public static function activate( bool $network_wide = false ): void {
		// The same on a network: the other sites install themselves, see above.
		unset( $network_wide );
		self::install_site();
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * Data is kept; it is only removed on uninstall when the site owner asked for it.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated for the whole network.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( ! is_multisite() || ! $network_wide ) {
			self::deactivate_site();
			return;
		}

		// Core skips large networks in network-wide actions; the current site is cleaned at least.
		if ( wp_is_large_network() ) {
			self::deactivate_network_site();
			return;
		}

		// The sites of this network: a network activation holds for its own sites only
		// (`active_sitewide_plugins` is an option of the network).
		$site_ids = get_sites(
			array(
				'fields'     => 'ids',
				'number'     => 0,
				'network_id' => get_current_network_id(),
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::deactivate_network_site();
			restore_current_blog();
		}
	}

	/**
	 * Cleans the current site after a network deactivation, unless easyQ stays active on it:
	 * a site may have activated it in its own `active_plugins` as well, as core lists it
	 * (`wp_get_active_and_valid_plugins()`), and its sending and scheduled events go on there.
	 *
	 * @since 1.0.0
	 */
	private static function deactivate_network_site(): void {
		if ( in_array( plugin_basename( \EasyQ\PLUGIN_FILE ), (array) get_option( 'active_plugins', array() ), true ) ) {
			return;
		}

		self::deactivate_site();
	}

	/**
	 * Removes the temporary data of the current site: rewrite rules and scheduled events.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate_site(): void {
		// WordPress rebuilds the rewrite rules without the Q&A routes on the next request.
		delete_option( 'rewrite_rules' );
		delete_option( \EasyQ\Frontend\Router::RULES_OPTION );
		wp_clear_scheduled_hook( \EasyQ\Privacy\IP_Retention::CRON_HOOK );
		foreach ( self::REMOVED_CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Creates or upgrades tables and default options of the current site.
	 *
	 * One request at a time: the first visits after an update arrive together, and two installs
	 * at once collide ("already exists", a duplicate default field). A request that finds the
	 * install running goes on with the schema as it is, and the next one checks again.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $only_if_outdated Whether to stop if another request has finished the upgrade meanwhile.
	 */
	public static function install_site( bool $only_if_outdated = false ): void {
		$wpdb = DB::wpdb();
		$lock = $wpdb->prefix . 'easyq_install';
		// A lock of MySQL, released when the connection ends, so a request that dies leaves none behind.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return;
		}

		try {
			if ( $only_if_outdated && self::stored_version() >= self::DB_VERSION ) {
				return;
			}

			$stored = self::stored_version();
			$first  = 0 === $stored;
			// Noted before the tables are created, so that tables of a failed install are known as well.
			self::remember_site( get_current_blog_id() );
			if ( $first ) {
				// Also where tables were dropped without the uninstall, or the cache of WP-CLI was
				// another one when it ran: as wp_install() flushes before it creates its tables.
				Schema::flush_caches();
			}
			Schema::install();
			Schema::register_meta_tables();

			// The version is saved only when every table is in place and dbDelta() has nothing left
			// to change, so that Site Health and a later request see the upgrade as not done.
			if ( array() !== Schema::missing_tables() || array() !== Schema::pending_changes() ) {
				update_option( self::FAILED_OPTION, time(), false );
				return;
			}

			Options::install();
			if ( ! $first && $stored < 3 ) {
				// Version 3 added the count of the answers under shown questions (F-364).
				\EasyQ\Services::points()->recount_answers_shown();
			}
			if ( ! $first && $stored < 5 ) {
				self::remove_data_of_removed_features();
				self::store_templates_as_typed();
			}
			if ( ! $first && $stored < 6 ) {
				// Version 6 added the sort keys of the posts screen (F-471), filled for every post at once.
				\EasyQ\Services::posts()->calc_sort_keys( 1, PHP_INT_MAX );
			}
			// The default field comes with the first install only; an upgrade keeps the owner's choice.
			if ( $first ) {
				( new User_Fields() )->install_defaults();
			}

			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
			delete_option( self::FAILED_OPTION );

			// Adds the Q&A routes to the rewrite rules on the next request.
			delete_option( \EasyQ\Frontend\Router::RULES_OPTION );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Removes what the current site stored for the features removed in 1.1.0 (decision 92 of the
	 * feature mapping): settings without a field, the options, transients and user meta of the
	 * newsletter and of uploaded avatars, the edited templates of the removed emails, the counts
	 * of the removed rate limits and the scheduled batches of the newsletter. Images uploaded as
	 * avatars stay in the Media Library and lose only their mark.
	 *
	 * @since 1.1.0
	 */
	private static function remove_data_of_removed_features(): void {
		$wpdb = DB::wpdb();

		foreach ( Options::defaults() as $section => $defaults ) {
			$stored = get_option( Options::option_name( $section ) );
			if ( is_array( $stored ) && array() !== array_diff_key( $stored, $defaults ) ) {
				// Keeps the settings of the section, which are the only ones update() writes.
				Options::update( $section, array() );
			}
		}
		foreach ( self::REMOVED_OPTIONS as $option ) {
			delete_option( $option );
		}

		$templates = get_option( \EasyQ\Mail\Templates::OPTION );
		if ( is_array( $templates ) && array() !== array_intersect_key( $templates, array_flip( self::REMOVED_TEMPLATES ) ) ) {
			// Added again, so that the sanitizing of the setting does not keep what it reads stored.
			delete_option( \EasyQ\Mail\Templates::OPTION );
			add_option( \EasyQ\Mail\Templates::OPTION, array_diff_key( $templates, array_flip( self::REMOVED_TEMPLATES ) ), '', false );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on upgrade; no API deletes transients by prefix.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( '_transient_' . self::REMOVED_TRANSIENT_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::REMOVED_TRANSIENT_PREFIX ) . '%'
			)
		);
		wp_cache_delete( 'alloptions', 'options' );

		foreach ( self::REMOVED_USER_META as $key ) {
			delete_metadata( 'user', 0, \EasyQ\Users\Site_Meta::key( $key ), '', true );
		}
		delete_post_meta_by_key( self::REMOVED_ATTACHMENT_META );

		foreach ( array( 'iplimits', 'userlimits' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on upgrade; the counts have no cache.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE action IN (%s, %s, %s, %s)', Schema::table( $table ), self::REMOVED_LIMITS[0], self::REMOVED_LIMITS[1], self::REMOVED_LIMITS[2], self::REMOVED_LIMITS[3] ) );
		}

		foreach ( self::REMOVED_CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Decodes once the entities that easyQ 1.0 stored in the edited email templates, which are
	 * stored as typed since 1.1.0 (F-469).
	 *
	 * Version 1.0 saved them through `sanitize_text_field()` and `sanitize_textarea_field()`, which
	 * escape a lone `<` and the text after it up to the next `<` with `esc_html()`
	 * (`wp_pre_kses_less_than()`, `_sanitize_text_fields()`) and leave the text before it as
	 * typed. So only the part from the first `&lt;` on is decoded, as core decodes what it
	 * stores with entities (`wp_specialchars_decode( …, ENT_QUOTES )`); a text without `&lt;`
	 * stays as it is. An entity typed after a `<` cannot be told from one of the escaping and
	 * is decoded as well.
	 *
	 * @since 1.1.0
	 */
	private static function store_templates_as_typed(): void {
		$templates = get_option( \EasyQ\Mail\Templates::OPTION );
		if ( ! is_array( $templates ) ) {
			// Not covered: a site without edited templates stores no option; nothing to decode.
			return;
		}

		$decoded = $templates;
		foreach ( $templates as $name => $template ) {
			if ( ! is_array( $template ) ) {
				// Not covered: the setting stores a subject and a text per template; this skips a value written past it.
				continue;
			}

			foreach ( array( 'subject', 'body' ) as $part ) {
				$text = is_string( $template[ $part ] ?? null ) ? $template[ $part ] : '';
				$at   = strpos( $text, '&lt;' );
				if ( false === $at ) {
					continue;
				}

				$template[ $part ] = substr( $text, 0, $at ) . wp_specialchars_decode( substr( $text, $at ), ENT_QUOTES );
			}
			$decoded[ $name ] = $template;
		}

		if ( $decoded !== $templates ) {
			// Added again, so that the sanitizing of the setting does not merge it into what it reads
			// stored; it registers each text with a translation plugin, which learns the new originals.
			delete_option( \EasyQ\Mail\Templates::OPTION );
			add_option( \EasyQ\Mail\Templates::OPTION, $decoded, '', false );
		}
	}

	/**
	 * Installs or upgrades the current site if its schema version is outdated.
	 *
	 * After an upgrade dbDelta() could not finish, requests wait an hour before they try again,
	 * so that not every request runs it; Site Health shows what is left meanwhile.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_upgrade(): void {
		// A removal from the network admin keeps easyQ off, see Uninstaller::removing().
		if ( self::installed_version() >= self::DB_VERSION || \EasyQ\Uninstaller::removing() ) {
			return;
		}

		$failed = get_option( self::FAILED_OPTION );
		if ( is_numeric( $failed ) && (int) $failed > time() - self::RETRY_AFTER ) {
			return;
		}

		self::install_site( true );
	}

	/**
	 * Returns the schema version as stored, past the object cache, which another request
	 * may have changed meanwhile.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private static function stored_version(): int {
		$wpdb = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read as stored, under the install lock.
		$version = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::DB_VERSION_OPTION ) );
		wp_cache_delete( self::DB_VERSION_OPTION, 'options' );

		return is_numeric( $version ) ? (int) $version : 0;
	}

	/**
	 * Returns the schema version installed on the current site.
	 *
	 * @since 1.0.0
	 *
	 * @return int The version, or 0 if the plugin has not been installed.
	 */
	public static function installed_version(): int {
		$version = get_option( self::DB_VERSION_OPTION, 0 );

		return is_numeric( $version ) ? (int) $version : 0;
	}

	/**
	 * Returns the sites of the network on which easyQ created its tables.
	 *
	 * @since 1.0.0
	 *
	 * @return int[] Site IDs, deleted sites whose tables are left included.
	 */
	public static function installed_sites(): array {
		if ( ! is_multisite() ) {
			return array();
		}

		$sites = get_network_option( get_main_network_id(), self::SITES_OPTION, array() );

		return is_array( $sites ) ? array_values( array_unique( array_map( 'intval', array_filter( $sites, 'is_numeric' ) ) ) ) : array();
	}

	/**
	 * Notes a site of the network on which easyQ creates or keeps its tables.
	 *
	 * @since 1.0.0
	 *
	 * @param int $site_id Site ID.
	 */
	public static function remember_site( int $site_id ): void {
		$sites = self::installed_sites();
		if ( is_multisite() && ! in_array( $site_id, $sites, true ) ) {
			$sites[] = $site_id;
			update_network_option( get_main_network_id(), self::SITES_OPTION, $sites );
		}
	}

	/**
	 * Forgets a site of the network whose tables of easyQ are gone.
	 *
	 * @since 1.0.0
	 *
	 * @param int $site_id Site ID.
	 */
	public static function forget_site( int $site_id ): void {
		$sites = self::installed_sites();
		if ( ! in_array( $site_id, $sites, true ) ) {
			return;
		}

		$sites = array_values( array_diff( $sites, array( $site_id ) ) );
		if ( array() === $sites ) {
			delete_network_option( get_main_network_id(), self::SITES_OPTION );
			return;
		}
		update_network_option( get_main_network_id(), self::SITES_OPTION, $sites );
	}

	/**
	 * Installs a new site of the network if the plugin is network-activated.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Site $site The new site.
	 */
	public static function initialize_site( WP_Site $site ): void {
		if ( ! self::is_network_active() || \EasyQ\Uninstaller::removing() ) {
			return;
		}

		switch_to_blog( (int) $site->blog_id );
		self::install_site();
		restore_current_blog();
	}

	/**
	 * Adds the tables of a site that is being deleted to the list of tables to drop.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $tables  Tables WordPress drops.
	 * @param int   $site_id ID of the deleted site.
	 * @return mixed
	 */
	public static function filter_drop_tables( mixed $tables, int $site_id ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $tables ) ) {
			return $tables;
		}

		$wpdb = DB::wpdb();

		return array_merge( $tables, Schema::table_names( $wpdb->get_blog_prefix( $site_id ) ) );
	}

	/**
	 * Removes the user meta of a site that is deleted, with its tables.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Site $site The deleted site.
	 */
	public static function uninitialize_site( WP_Site $site ): void {
		\EasyQ\Uninstaller::delete_meta_with_prefix( DB::wpdb()->get_blog_prefix( (int) $site->blog_id ) . \EasyQ\Uninstaller::USER_META_PREFIX );
		self::forget_site( (int) $site->blog_id );
	}

	/**
	 * Checks whether the plugin is activated for the whole network.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private static function is_network_active(): bool {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			// Not covered: the test runner has loaded wp-admin/includes/plugin.php already, and a PHP function cannot be unloaded.
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active_for_network( plugin_basename( \EasyQ\PLUGIN_FILE ) );
	}
}
