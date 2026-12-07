<?php
/**
 * Tests for what services answer to callers the plugin itself never is.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Installer;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Router;
use EasyQ\Limits\IP_Blocks;
use EasyQ\Mail\Mailer;
use EasyQ\Mail\Templates;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Notices\Notices;
use EasyQ\Privacy\Post_Data;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Uninstaller;
use EasyQ\Users\Site_Meta;
use EasyQ\Util\IP;

require_once __DIR__ . '/seams/missing-functions.php';

/**
 * Each test calls a public method the way another plugin, a filter or a second request can,
 * past the checks the callers inside easyQ make first, and holds what the method answers and
 * that it changes nothing.
 *
 * @covers \EasyQ\Uninstaller
 * @covers \EasyQ\Database\Installer
 * @covers \EasyQ\Mail\Mailer
 * @covers \EasyQ\Mail\Templates
 * @covers \EasyQ\Newsletter\Newsletter
 * @covers \EasyQ\Notices\Notices
 * @covers \EasyQ\Limits\IP_Blocks
 * @covers \EasyQ\Categories\Categories
 * @covers \EasyQ\Privacy\Post_Data
 * @covers \EasyQ\Util\IP
 */
final class Guarded_Calls_Test extends Test_Case {

	public function tear_down(): void {
		unset( $GLOBALS['easyq_test_missing_functions'], $GLOBALS['wp_settings_errors'] );
		parent::tear_down();
	}

	/**
	 * Runs a step and returns the statements it sent to the database.
	 *
	 * @param callable $step Step.
	 * @return string[]
	 */
	private static function queries_of( callable $step ): array {
		$queries = array();
		$record  = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $record );
		try {
			$step();
		} finally {
			remove_filter( 'query', $record );
		}

		return $queries;
	}

	public function test_a_step_of_a_removal_that_never_started_removes_nothing(): void {
		$this->assertFalse( Uninstaller::removing() );

		$done    = null;
		$queries = self::queries_of(
			static function () use ( &$done ): void {
				$done = Uninstaller::remove_next_sites();
			}
		);

		$this->assertSame( array(), $done );
		$this->assertSame( array(), preg_grep( '/^\s*(DROP|DELETE)\b/i', $queries ) );
		$this->assertFalse( Uninstaller::removing(), 'The step has not started a removal either.' );
		foreach ( Schema::table_names( $GLOBALS['wpdb']->prefix ) as $table ) {
			$this->assertTrue( $this->table_exists( $table ), $table );
		}
	}

	public function test_the_sweep_of_deleted_sites_leaves_the_sites_there_are(): void {
		$queries = self::queries_of( array( Uninstaller::class, 'remove_data_of_deleted_sites' ) );

		$this->assertSame( array(), preg_grep( '/^\s*(DROP|DELETE)\b/i', $queries ) );
		foreach ( Schema::table_names( $GLOBALS['wpdb']->prefix ) as $table ) {
			$this->assertTrue( $this->table_exists( $table ), $table );
		}
		if ( is_multisite() ) {
			$this->assertContains( get_current_blog_id(), Installer::installed_sites() );
		}
	}

	public function test_an_install_asked_for_an_outdated_site_only_leaves_a_current_site_alone(): void {
		global $wpdb;
		$lock = $wpdb->prefix . 'easyq_install';
		$this->assertSame( Installer::DB_VERSION, (int) get_option( Installer::DB_VERSION_OPTION ) );
		// The install ends with the rewrite rules thrown away, so that the routes are added again.
		update_option( Router::RULES_OPTION, 'kept' );

		// Another request has finished the upgrade between the check of this one and its lock.
		$queries = self::queries_of(
			static function (): void {
				Installer::install_site( true );
			}
		);

		$this->assertSame( 'kept', get_option( Router::RULES_OPTION ) );
		$this->assertSame( array(), preg_grep( '/^\s*(CREATE|ALTER|DESCRIBE|INSERT|UPDATE|DELETE)\b/i', $queries ), 'Nothing is installed twice.' );
		$this->assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock ) ), 'The lock of the install is given back.' );

		// The same call on a site that is outdated installs.
		update_option( Installer::DB_VERSION_OPTION, Installer::DB_VERSION - 1 );
		Installer::install_site( true );
		$this->assertSame( Installer::DB_VERSION, (int) get_option( Installer::DB_VERSION_OPTION ) );
		$this->assertFalse( get_option( Router::RULES_OPTION ) );
		$this->assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock ) ) );
	}

	public function test_an_email_without_a_template_has_neither_subject_nor_text(): void {
		$this->assertNull( Templates::get( 'no_such_email' ) );

		$this->assertSame(
			array(
				'subject' => '',
				'message' => '',
			),
			Mailer::content( 'no_such_email', array( '###TITLE###' => 'A title' ), new \EasyQ\Mail\Recipient( 'someone@example.org' ) )
		);
	}

	public function test_a_refused_template_saved_outside_the_admin_area_is_dropped_without_a_message(): void {
		require_once ABSPATH . 'wp-admin/includes/template.php';
		$refused = array(
			'q_answered' => array(
				'subject' => '',
				'body'    => 'A text without a subject.',
			),
		);

		// In the admin area the form says why.
		$this->assertSame( Templates::sanitize( array() ), Templates::sanitize( $refused ) );
		$this->assertSame( array( 'empty' ), array_column( get_settings_errors( Templates::OPTION ), 'code' ) );

		// Elsewhere (REST API, front end, cron) core has not loaded the messages of the settings: the template is refused all the same.
		$GLOBALS['wp_settings_errors']           = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh list for the test.
		$GLOBALS['easyq_test_missing_functions'] = array( 'add_settings_error' );
		$this->assertSame( Templates::sanitize( array() ), Templates::sanitize( $refused ) );
		$this->assertArrayNotHasKey( 'q_answered', Templates::sanitize( $refused ) );
		unset( $GLOBALS['easyq_test_missing_functions'] );
		$this->assertSame( array(), get_settings_errors( Templates::OPTION ) );
	}

	public function test_a_confirmed_subscriber_may_subscribe_whenever_asked(): void {
		Options::update( 'newsletter', array( 'mailing_enabled' => true ) );
		$newsletter = Services::newsletter();
		$confirmed  = get_userdata( self::factory()->user->create() );
		$pending    = get_userdata( self::factory()->user->create() );
		$this->assertInstanceOf( \WP_User::class, $confirmed );
		$this->assertInstanceOf( \WP_User::class, $pending );
		foreach ( array( array( $confirmed, 'confirmed' ), array( $pending, 'pending' ) ) as [ $user, $state ] ) {
			Site_Meta::update( $user->ID, Newsletter::STATE_META, $state );
			// A confirmation went out a moment ago.
			Site_Meta::update( $user->ID, Newsletter::SENT_META, time() );
		}

		// Nothing is sent to someone who has confirmed, so there is nothing to wait for.
		$this->assertTrue( $newsletter->can_subscribe( $confirmed ) );

		$waiting = $newsletter->can_subscribe( $pending );
		$this->assertWPError( $waiting );
		$this->assertSame( 'easyq_limit', $waiting->get_error_code() );
	}

	public function test_a_visitor_dismisses_no_notice_of_a_user(): void {
		Options::update( 'users', array( 'show_notice_welcome' => true ) );
		$owner   = $this->user();
		$notices = Services::notices();
		$id      = $notices->add( (int) $owner->user_id, 'A notice for one user.' );
		Site_Meta::update( (int) $owner->user_id, Notices::WELCOME_META, '1' );
		$before = $notices->for_actor( $owner );
		$this->assertContains( (string) $id, array_column( $before, 'id' ) );
		$this->assertContains( Notices::WELCOME, array_column( $before, 'id' ) );

		$visitor = new Actor( null, null, '192.0.2.7' );
		$this->assertFalse( $notices->dismiss( $visitor, Notices::WELCOME ) );
		$this->assertFalse( $notices->dismiss( $visitor, (string) $id ) );

		$this->assertSame( $before, $notices->for_actor( $owner ) );
	}

	public function test_no_post_is_listed_for_what_is_no_ip_address(): void {
		global $wpdb;
		$question = $this->ask( $this->user() );
		// A row as no service writes it: an empty address instead of none.
		$wpdb->update( Schema::table( 'posts' ), array( 'created_ip' => '' ), array( 'id' => $question->id ) );
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE id = %d AND created_ip = ''", Schema::table( 'posts' ), $question->id ) ) );
		$listed = $this->ask( $this->user() );

		$blocks = new IP_Blocks();
		$this->assertSame( array(), $blocks->visible_post_ids( 'not an address' ) );
		$this->assertSame( array(), $blocks->visible_post_ids( '' ) );
		$this->assertSame( array(), $blocks->visible_post_ids( '192.0.2' ) );
		$this->assertSame( array( $listed->id ), $blocks->visible_post_ids( '192.0.2.1' ), 'The address of the author lists the post.' );
	}

	public function test_a_category_the_database_refuses_is_reported_and_not_listed(): void {
		global $wpdb;
		$categories = Services::categories();
		$table      = Schema::table( 'categories' );
		$count      = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$parent     = $categories->create( null, 'Hardware' );
		$this->assertIsInt( $parent );
		$before = $count();

		$refuse = static fn ( string $query ): string => str_starts_with( ltrim( $query ), "INSERT INTO `$table`" ) ? 'INSERT INTO `' . $table . '_refused` (id) VALUES (1)' : $query;
		add_filter( 'query', $refuse );
		$errors = $wpdb->suppress_errors( true );
		try {
			$top   = $categories->create( null, 'Software' );
			$below = $categories->create( $parent, 'Printers' );
		} finally {
			$wpdb->suppress_errors( $errors );
			remove_filter( 'query', $refuse );
		}

		foreach ( array( $top, $below ) as $result ) {
			$this->assertWPError( $result );
			$this->assertSame( 'db_insert_error', $result->get_error_code() );
			$this->assertSame( 'Could not insert the category into the database.', $result->get_error_message() );
			$this->assertSame( array( 'status' => 500 ), $result->get_error_data() );
		}
		$this->assertSame( $before, $count() );

		// The same category is created once the database takes it.
		$this->assertIsInt( $categories->create( null, 'Software' ) );
		$this->assertSame( $before + 1, $count() );
	}

	public function test_the_export_says_that_a_post_is_awaiting_approval(): void {
		$author   = $this->user();
		$question = $this->ask( $author, 'A question in the queue', 'Text.', array(), null, true );
		$shown    = $this->ask( $author, 'A question everybody sees' );
		$this->answer( $author, $shown, 'An answer in the queue.', true );

		$items = array_column( Post_Data::export_posts( (string) get_userdata( (int) $author->user_id )->user_email )['data'], 'data', 'item_id' );
		$kinds = array();
		foreach ( $items as $fields ) {
			$kinds[] = array_column( $fields, 'value', 'name' )['Kind'];
		}
		sort( $kinds );

		$this->assertTrue( $this->post( $question->id )->is_queued() );
		$this->assertSame( array( 'Answer (awaiting approval)', 'Question', 'Question (awaiting approval)' ), $kinds );
	}

	public function test_an_address_from_a_filter_that_is_no_text_is_no_address(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		$this->assertSame( '203.0.113.9', IP::current() );

		foreach ( array( array( '203.0.113.9' ), null, false, 2130706433 ) as $value ) {
			$filter = static fn () => $value;
			add_filter( 'easyq_client_ip', $filter );
			$this->assertNull( IP::current(), gettype( $value ) );
			$this->assertNull( Actor::current()->ip, gettype( $value ) );
			remove_filter( 'easyq_client_ip', $filter );
		}

		$this->assertSame( '203.0.113.9', IP::current() );
	}
}
