<?php
/**
 * Tests for the installer on the current site.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Database\Installer;
use EasyQ\Database\Schema;
use EasyQ\Settings\Options;
use EasyQ\Users\Site_Meta;

/**
 * @covers \EasyQ\Database\Installer
 * @covers \EasyQ\Database\Schema
 */
final class Installer_Test extends Test_Case {

	public function test_all_tables_exist(): void {
		global $wpdb;

		foreach ( Schema::table_names( $wpdb->prefix ) as $table ) {
			$this->assertTrue( $this->table_exists( $table ), "Table $table is missing." );
		}
	}

	public function test_installed_schema_matches_the_definitions(): void {
		$this->assertSame( array(), Schema::pending_changes() );
	}

	public function test_stores_the_schema_version(): void {
		$this->assertSame( Installer::DB_VERSION, (int) get_option( Installer::DB_VERSION_OPTION ) );
	}

	public function test_upgrades_when_the_stored_version_is_outdated(): void {
		update_option( Installer::DB_VERSION_OPTION, 0 );

		Installer::maybe_upgrade();

		$this->assertSame( Installer::DB_VERSION, (int) get_option( Installer::DB_VERSION_OPTION ) );
	}

	/**
	 * A site stored at the version before a step reaches the step through `Installer::maybe_upgrade()`, as
	 * on the first request after an update: a step whose number is above `Installer::DB_VERSION` would
	 * never run on a site that is already at that version (F-484).
	 */
	public function test_every_upgrade_step_is_reached_from_the_version_before_it(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/database/class-installer.php' );
		preg_match_all( '/\$stored < (\d+) \)/', $source, $matches );
		$steps = array_map( 'intval', $matches[1] );
		$this->assertGreaterThanOrEqual( 3, count( $steps ), 'The steps of the upgrade are read from the installer.' );

		foreach ( $steps as $step ) {
			update_option( Installer::DB_VERSION_OPTION, $step - 1 );
			Installer::maybe_upgrade();
			$this->assertGreaterThanOrEqual( $step, (int) get_option( Installer::DB_VERSION_OPTION ), "The step to schema $step runs on a site at schema " . ( $step - 1 ) . '.' );
		}
	}

	public function test_the_upgrade_to_1_1_leaves_a_site_without_edited_templates_and_a_value_that_is_no_template(): void {
		// A site that never edited a template stores no option, and gets none.
		delete_option( \EasyQ\Mail\Templates::OPTION );
		update_option( Installer::DB_VERSION_OPTION, 4 );
		Installer::install_site();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The row itself: get_option() answers with the default of the setting.
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE option_name = %s', $wpdb->options, \EasyQ\Mail\Templates::OPTION ) ) );

		// A value written past the setting, which stores a subject and a text for each template:
		// the upgrade does not stumble over it, and the template next to it is decoded.
		$stored = array(
			'q_answered' => 'a &lt; b',
			'a_selected' => array(
				'subject' => 'a &lt; b',
				'body'    => 'Text',
			),
		);
		update_option( \EasyQ\Mail\Templates::OPTION, array( 'a_selected' => $stored['a_selected'] ), false );
		// Past the setting, which would drop the value: the row itself.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above.
		$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $stored ) ), array( 'option_name' => \EasyQ\Mail\Templates::OPTION ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As core stores an option.
		wp_cache_delete( \EasyQ\Mail\Templates::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		update_option( Installer::DB_VERSION_OPTION, 4 );
		Installer::install_site();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The row itself, as above.
		$after = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, \EasyQ\Mail\Templates::OPTION ) ) );
		$this->assertIsArray( $after );
		// The upgrade passes the odd value by; saving through the setting then drops it.
		$this->assertArrayNotHasKey( 'q_answered', $after );
		$this->assertSame( 'a < b', $after['a_selected']['subject'] ?? null );
	}

	public function test_the_upgrade_to_1_1_stores_the_edited_templates_as_typed(): void {
		// As easyQ 1.0 stored "Q&amp;A < x & y, it's" and "Fish &amp; chips" through
		// sanitize_text_field(): esc_html() from the lone `<` on, the text before it as typed.
		$stored = array(
			'q_answered' => array(
				'subject' => 'Q&amp;A &lt; x &amp; y, it&#039;s',
				'body'    => "Tom &amp; Jerry\nIf a &lt; b &amp; c, &quot;so&quot;\n&lt;\nend",
			),
			'a_selected' => array(
				'subject' => 'Fish &amp; chips',
				'body'    => 'No &lt',
			),
		);
		update_option( \EasyQ\Mail\Templates::OPTION, $stored, false );
		$registered = array();
		add_action(
			'wpml_register_single_string',
			static function ( string $context, string $key, string $text ) use ( &$registered ): void {
				$registered[ $key ] = $text;
			},
			10,
			3
		);
		update_option( Installer::DB_VERSION_OPTION, 4 );

		Installer::install_site();

		$typed = array(
			'q_answered' => array(
				'subject' => "Q&amp;A < x & y, it's",
				'body'    => "Tom &amp; Jerry\nIf a < b & c, \"so\"\n<\nend",
			),
			'a_selected' => $stored['a_selected'],
		);
		$this->assertSame( $typed, get_option( \EasyQ\Mail\Templates::OPTION ), 'Decoded from the first `&lt;` on; a text without one stays.' );
		$this->assertSame(
			array(
				'email_q_answered_subject' => $typed['q_answered']['subject'],
				'email_q_answered_body'    => $typed['q_answered']['body'],
				'email_a_selected_subject' => $typed['a_selected']['subject'],
				'email_a_selected_body'    => $typed['a_selected']['body'],
			),
			$registered,
			'A translation plugin learns the new originals.'
		);

		// Once: a site already on version 5 keeps what it stores.
		update_option( \EasyQ\Mail\Templates::OPTION, $stored, false );
		Installer::install_site();
		$this->assertSame( $stored, get_option( \EasyQ\Mail\Templates::OPTION ) );
	}

	public function test_the_upgrade_to_1_1_removes_what_the_removed_features_stored(): void {
		global $wpdb;
		$user       = (int) self::factory()->user->create();
		$attachment = (int) self::factory()->attachment->create();
		$users      = (array) get_option( Options::option_name( 'users' ) );
		// Stored as easyQ 1.0 stored them: the sanitizing of 1.1 would drop the removed keys and
		// templates before the upgrade sees them, and the upgrade would have nothing to do (F-476).
		remove_all_filters( 'sanitize_option_' . Options::option_name( 'users' ) );
		remove_all_filters( 'sanitize_option_' . \EasyQ\Mail\Templates::OPTION );
		update_option(
			Options::option_name( 'users' ),
			array(
				'allow_user_walls'    => false,
				'avatar_allow_upload' => true,
			) + $users
		);
		update_option( 'easyq_settings_newsletter', array( 'newsletter_enabled' => true ) );
		update_option( 'easyq_newsletter_run', array( 'after' => 3 ) );
		update_option( 'easyq_newsletter_run_lock', time() );
		set_transient( Installer::REMOVED_TRANSIENT_PREFIX . '7', 'Could not send.' );
		$edited = array(
			'subject' => 'Kept subject',
			'body'    => 'Kept body',
		);
		update_option(
			\EasyQ\Mail\Templates::OPTION,
			array(
				'welcome'    => $edited,
				'feedback'   => $edited,
				'q_answered' => $edited,
			),
			false
		);
		foreach ( Installer::REMOVED_USER_META as $key ) {
			Site_Meta::update( $user, $key, 'old' );
		}
		Site_Meta::update( $user, 'easyq_level', 'kept' );
		update_post_meta( $attachment, Installer::REMOVED_ATTACHMENT_META, $user );
		foreach ( array_merge( Installer::REMOVED_LIMITS, array( 'Q' ) ) as $action ) {
			$wpdb->insert(
				Schema::table( 'iplimits' ),
				array(
					'ip'     => inet_pton( '192.0.2.1' ),
					'action' => $action,
					'period' => 1,
					'count'  => 1,
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Rows of easyQ 1.0.
			$wpdb->insert(
				Schema::table( 'userlimits' ),
				array(
					'user_id' => $user,
					'action'  => $action,
					'period'  => 1,
					'count'   => 1,
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Rows of easyQ 1.0.
		}
		wp_schedule_single_event( time() + 60, 'easyq_newsletter_batch' );
		update_option( Installer::DB_VERSION_OPTION, 4 );
		$this->assertArrayHasKey( 'avatar_allow_upload', (array) get_option( Options::option_name( 'users' ) ), 'The removed setting is stored before the upgrade.' );
		$this->assertArrayHasKey( 'welcome', (array) get_option( \EasyQ\Mail\Templates::OPTION ), 'The removed template is stored before the upgrade.' );

		Installer::install_site();

		$this->assertSame( Installer::DB_VERSION, (int) get_option( Installer::DB_VERSION_OPTION ) );
		$stored = (array) get_option( Options::option_name( 'users' ) );
		$this->assertArrayNotHasKey( 'avatar_allow_upload', $stored );
		$this->assertFalse( $stored['allow_user_walls'], 'The settings that stay keep their value.' );
		foreach ( Installer::REMOVED_OPTIONS as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertFalse( get_transient( Installer::REMOVED_TRANSIENT_PREFIX . '7' ) );
		$this->assertSame( array( 'q_answered' => $edited ), get_option( \EasyQ\Mail\Templates::OPTION ) );
		foreach ( Installer::REMOVED_USER_META as $key ) {
			$this->assertSame( '', Site_Meta::get( $user, $key ), $key );
		}
		$this->assertSame( 'kept', Site_Meta::get( $user, 'easyq_level' ) );
		$this->assertSame( '', get_post_meta( $attachment, Installer::REMOVED_ATTACHMENT_META, true ) );
		$this->assertNotNull( get_post( $attachment ), 'The image stays in the Media Library.' );
		foreach ( array( 'iplimits', 'userlimits' ) as $table ) {
			$this->assertSame( array( 'Q' ), $wpdb->get_col( $wpdb->prepare( 'SELECT action FROM %i', Schema::table( $table ) ) ), $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the rows.
		}
		$this->assertFalse( wp_next_scheduled( 'easyq_newsletter_batch' ) );
	}


	public function test_an_upgrade_waits_for_init_where_translations_load(): void {
		global $wp_actions;
		update_option( Installer::DB_VERSION_OPTION, 0 );
		$init = $wp_actions['init'];
		unset( $wp_actions['init'] );
		try {
			( new Installer() )->register();
			$this->assertSame( '0', (string) get_option( Installer::DB_VERSION_OPTION ), 'Not before init.' );
			$this->assertSame( 0, has_action( 'init', array( Installer::class, 'maybe_upgrade' ) ) );
		} finally {
			$wp_actions['init'] = $init; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores what the test removed.
			remove_action( 'init', array( Installer::class, 'maybe_upgrade' ), 0 );
		}

		// Once init ran, at once.
		( new Installer() )->register();
		$this->assertSame( Installer::DB_VERSION, (int) get_option( Installer::DB_VERSION_OPTION ) );
	}

	public function test_installs_default_settings(): void {
		$this->assertSame( Options::defaults()['general'], get_option( Options::option_name( 'general' ) ) );
	}

	public function test_reinstalling_keeps_existing_settings(): void {
		update_option( Options::option_name( 'general' ), array( 'base_slug' => 'fragen' ) );

		Installer::install_site();

		$this->assertSame( 'fragen', Options::get( 'general', 'base_slug' ) );
	}

	public function test_metadata_api_uses_the_custom_meta_tables(): void {
		global $wpdb;

		foreach ( Schema::META_TYPES as $meta_type ) {
			$this->assertNotFalse( add_metadata( $meta_type, 42, 'easyq_test', 'value' ) );
			$this->assertSame( 'value', get_metadata( $meta_type, 42, 'easyq_test', true ) );

			$stored = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT meta_value FROM %i WHERE %i = 42 AND meta_key = %s',
					$wpdb->prefix . $meta_type . 'meta',
					$meta_type . '_id',
					'easyq_test'
				)
			);
			$this->assertSame( 'value', $stored );
		}
	}

	public function test_adds_site_tables_to_the_drop_list(): void {
		global $wpdb;

		$tables = Installer::filter_drop_tables( array( 'core_table' ), get_current_blog_id() );

		$this->assertSame( 'core_table', $tables[0] );
		$this->assertContains( $wpdb->get_blog_prefix() . 'easyq_posts', $tables );
	}
}
