<?php
/**
 * Tests for the settings fields, their registration and the settings screen.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Dashboard_Screen;
use EasyQ\Admin\Settings_Layout;
use EasyQ\Admin\Settings_Screen;
use EasyQ\Capabilities;
use EasyQ\Search\Indexed_Post;
use EasyQ\Search\Search_Provider;
use EasyQ\Services;
use EasyQ\Settings\Fields;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;
use EasyQ\Users\Permits;
use EasyQ\Util\IP;
use EasyQ\Util\Text;
use WP_REST_Request;
use WP_REST_Response;

/**
 * @covers \EasyQ\Settings\Fields
 * @covers \EasyQ\Settings\Registry
 * @covers \EasyQ\Admin\Settings_Screen
 */
final class Settings_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';

		global $wp_rest_server;
		$wp_rest_server = new \Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server, $title;
		$wp_rest_server = null;
		$title          = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		unset( $_GET['tab'] );

		parent::tear_down();
	}

	/**
	 * Sends a request to the core settings endpoint.
	 *
	 * @param string               $method HTTP method.
	 * @param array<string, mixed> $params Parameters.
	 * @return WP_REST_Response
	 */
	private function settings_request( string $method, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/wp/v2/settings' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Renders a tab of the settings screen.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private function render( string $tab ): string {
		global $title;
		// Set by the admin header from the menu entry.
		$title = 'Q&A Settings'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		// The same administrator across renders, as what the screen keeps per user stays theirs.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_set_current_user( $this->administrator() );
		}
		$_GET['tab'] = $tab;

		$screen = new Settings_Screen();
		$screen->add_fields();
		ob_start();
		$screen->render();

		return (string) ob_get_clean();
	}

	public function test_the_row_of_the_plugin_links_to_the_settings_for_those_who_manage_easyq(): void {
		( new Settings_Screen() )->register();
		$hook = 'plugin_action_links_' . plugin_basename( \EasyQ\PLUGIN_FILE );
		$core = array( 'deactivate' => '<a href="#">Deactivate</a>' );
		$this->assertSame( 'plugin_action_links_easyq/easyq.php', $hook );

		wp_set_current_user( $this->administrator() );
		$links = (array) apply_filters( $hook, $core ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The filter of core.
		$this->assertSame( array( 'easyq-settings', 'deactivate' ), array_keys( $links ), 'Before the links of core.' );
		$this->assertSame( '<a href="' . esc_url( admin_url( 'admin.php?page=' . Settings_Screen::PAGE ) ) . '">Settings</a>', $links['easyq-settings'] );
		$this->assertSame( 'other', apply_filters( $hook, 'other' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The filter of core.

		wp_set_current_user( (int) $this->user( 'editor' )->user_id );
		$this->assertSame( $core, apply_filters( $hook, $core ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The filter of core.
	}

	public function test_a_section_that_is_no_array_keeps_the_stored_values(): void {
		$sections = array_keys( Options::defaults() );
		$this->assertGreaterThan( 5, count( $sections ) );

		foreach ( $sections as $section ) {
			foreach ( array( 'not a section', 7, null, true ) as $input ) {
				$this->assertSame( Options::get_section( $section ), Fields::sanitize( $section, $input ), $section );
			}
		}
	}




	public function test_an_address_or_role_levels_of_another_type_keep_the_stored_value(): void {
		Options::update( 'emails', array( 'feedback_email' => 'owner@example.org' ) );
		$levels = Options::get( 'general', 'role_levels' );

		$this->assertSame( 'owner@example.org', Fields::sanitize( 'emails', array( 'feedback_email' => array( 'x@example.org' ) ) + Options::get_section( 'emails' ) )['feedback_email'] );
		$this->assertSame( $levels, Fields::sanitize( 'general', array( 'role_levels' => 'administrator' ) + Options::get_section( 'general' ) )['role_levels'] );

		// The messages of the settings form are a global of core; they leave with this test.
		global $wp_settings_errors;
		$this->assertNotSame( array(), get_settings_errors( Options::option_name( 'emails' ) ) );
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resets what the test added.
	}

	public function test_a_list_with_an_entry_too_long_for_pcre_keeps_the_stored_list_and_says_so(): void {
		$longest_range = 'ffff:ffff:ffff:ffff:ffff:ffff:255.255.255.255-ffff:ffff:ffff:ffff:ffff:ffff:255.255.255.255';
		$this->assertSame( IP::MAX_RULE_LENGTH, strlen( $longest_range ) );
		$lists = array(
			array( 'posting', 'block_bad_words', str_repeat( 'ä', Text::MAX_BLOCK_WORD_LENGTH ), Text::MAX_BLOCK_WORD_LENGTH ),
			array( 'users', 'block_bad_usernames', str_repeat( 'x*', Text::MAX_BLOCK_WORD_LENGTH / 2 ), Text::MAX_BLOCK_WORD_LENGTH ),
			array( 'spam', 'block_ips_write', $longest_range, IP::MAX_RULE_LENGTH ),
		);

		global $wp_settings_errors;
		foreach ( $lists as list( $section, $key, $longest, $bound ) ) {
			Options::update( $section, array( $key => 'stored' ) );
			$option = Options::option_name( $section );

			// The longest entry is taken, one character more keeps the stored list.
			$this->assertSame( "a, {$longest}", Fields::sanitize( $section, array( $key => "a, {$longest}" ) )[ $key ], $key );
			$this->assertSame( array(), get_settings_errors( $option ), $key );
			$this->assertSame( 'stored', Fields::sanitize( $section, array( $key => "a, {$longest}1" ) )[ $key ], $key );
			$errors = get_settings_errors( $option );
			$this->assertSame( array( 'easyq_' . $key ), array_column( $errors, 'code' ), $key );
			$this->assertStringContainsString( 'at most ' . number_format_i18n( $bound ) . ' characters', $errors[0]['message'], $key );
			$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resets what the test added.
		}
	}

	public function test_every_field_belongs_to_a_setting_and_accepts_its_default(): void {
		foreach ( array_keys( Fields::tabs() ) as $section ) {
			$defaults = Options::defaults()[ $section ];

			foreach ( Fields::section( $section ) as $key => $field ) {
				$this->assertArrayHasKey( $key, $defaults, "$section.$key" );
			}

			// The defaults are valid values, so saving them changes nothing, and they are the
			// registered default of the setting, which a missing option reads as, as in core.
			delete_option( Options::option_name( $section ) );
			$this->assertSame( $defaults, get_option( Options::option_name( $section ) ), $section );
			$this->assertArrayNotHasKey( Options::option_name( $section ), wp_load_alloptions(), $section );
			$this->assertSame( $defaults, Fields::sanitize( $section, $defaults ), $section );
			$this->assertSame( array(), get_settings_errors( Options::option_name( $section ) ), $section );
		}
	}

	public function test_every_value_the_settings_cannot_take_is_reported_and_the_rest_saved(): void {
		$checked = array();
		foreach ( array_keys( Fields::sections() ) as $section ) {
			$option = Options::option_name( $section );
			foreach ( Fields::section( $section ) as $key => $field ) {
				// A stored address, so that keeping it differs from storing an empty one.
				if ( 'email' === $field['type'] ) {
					Options::update( $section, array( $key => 'owner@example.org' ) );
				}
				$stored = Options::get( $section, $key );
				$wrong  = match ( $field['type'] ) {
					'int'    => isset( $field['max'] ) ? $field['max'] + 1 : 'many',
					'choice' => 'no such choice',
					'email'  => 'not an address',
					'slug'   => '%%%',
					default  => null,
				};
				if ( null === $wrong ) {
					continue;
				}

				$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Each value on its own.
				$saved                         = Fields::sanitize( $section, array( $key => $wrong ) );
				$codes                         = array_column( get_settings_errors( $option ), 'code' );

				$this->assertContains( 'easyq_' . $key, $codes, "$section.$key" );
				if ( 'int' !== $field['type'] || ! isset( $field['max'] ) ) {
					$this->assertSame( $stored, $saved[ $key ], "$section.$key keeps its value." );
				} else {
					$this->assertSame( $field['max'], $saved[ $key ], "$section.$key takes the nearest value." );
				}
				$checked[] = $field['type'];
			}
		}

		// Every kind of field that can refuse a value was tried.
		$this->assertSame( array( 'choice', 'email', 'int', 'slug' ), array_values( array_intersect( array( 'choice', 'email', 'int', 'slug' ), array_unique( $checked ) ) ) );
		$this->assertGreaterThan( 30, count( $checked ) );
	}

	public function test_whole_numbers_only_as_everywhere_else(): void {
		$checked = 0;
		foreach ( array_keys( Fields::sections() ) as $section ) {
			foreach ( Fields::section( $section ) as $key => $field ) {
				if ( 'int' !== $field['type'] || isset( $field['max'] ) ) {
					continue;
				}
				$stored = Options::get( $section, $key );
				// A fraction, an exponent and digits beyond the integer range are no whole numbers
				// (`Util\Number`); before, `12.7` became 12 and `2e19` the largest integer.
				foreach ( array( '12.7', '2e19', '99999999999999999999', 12.5, array( 12 ) ) as $wrong ) {
					$this->assertSame( $stored, Fields::sanitize( $section, array( $key => $wrong ) )[ $key ], "$section.$key: " . wp_json_encode( $wrong ) );
				}
				$this->assertSame( max( $field['min'] ?? 0, 12 ), Fields::sanitize( $section, array( $key => ' 012 ' ) )[ $key ], "$section.$key" );
				$this->assertSame( max( $field['min'] ?? 0, 13 ), Fields::sanitize( $section, array( $key => 13.0 ) )[ $key ], "$section.$key" );
				++$checked;
			}
		}

		$this->assertGreaterThan( 10, $checked, 'The fields without a largest value.' );
	}

	public function test_email_settings_accept_addresses_only(): void {
		$sanitized = Fields::sanitize(
			'emails',
			array(
				'feedback_email'        => '<b>not an address',
				'flagging_notify_every' => '0',
			)
		);

		$this->assertSame( '', $sanitized['feedback_email'], 'Empty means the default address.' );
		$this->assertSame( 'owner@example.com', Fields::sanitize( 'emails', array( 'feedback_email' => 'owner@example.com' ) )['feedback_email'] );
		$this->assertSame( 1, $sanitized['flagging_notify_every'], 'At least one, as the count is divided by it.' );

		$html = $this->render( 'emails' );
		$this->assertStringContainsString( 'type="email" class="regular-text ltr"', $html );
	}

	public function test_sanitizes_numbers_switches_and_choices(): void {
		Options::update(
			'posting',
			array(
				'comment_on_qs'      => '1',
				'allow_self_answer'  => '0',
				'max_len_q_title'    => '5000',
				'min_len_a_content'  => '-3',
				'page_size_ask_tags' => 'many',
				'match_ask_check_qs' => '2',
				'block_bad_words'    => "<b>bad*</b>\nworse",
			)
		);
		Options::update(
			'general',
			array(
				'tags_or_categories' => 'x',
				'base_slug'          => 'Fragen und Antworten',
			)
		);

		$posting = Options::get_section( 'posting' );
		$this->assertTrue( $posting['comment_on_qs'] );
		$this->assertFalse( $posting['allow_self_answer'] );
		$this->assertSame( 800, $posting['max_len_q_title'] );
		$this->assertSame( 1, $posting['min_len_a_content'] );
		$this->assertSame( 5, $posting['page_size_ask_tags'] );
		$this->assertSame( 2, $posting['match_ask_check_qs'] );
		$this->assertSame( "bad*\nworse", $posting['block_bad_words'] );
		$this->assertSame( 'tc', Options::get_string( 'general', 'tags_or_categories' ) );
		$this->assertSame( 'fragen-und-antworten', Options::get_string( 'general', 'base_slug' ) );

		Options::update( 'general', array( 'base_slug' => '' ) );
		$this->assertSame( 'fragen-und-antworten', Options::get_string( 'general', 'base_slug' ) );
	}

	public function test_permissions_accept_only_the_thresholds_question2answer_offers(): void {
		Options::update(
			'permissions',
			array(
				'permit_post_q'        => Permits::POINTS,
				'permit_post_q_points' => '-10',
				'permit_close_q'       => Permits::ALL,
				'permit_view_q_page'   => Permits::POINTS,
				'permit_edit_silent'   => Permits::ADMINS,
			)
		);

		$this->assertSame( Permits::POINTS, Options::get_int( 'permissions', 'permit_post_q' ) );
		$this->assertSame( 0, Options::get_int( 'permissions', 'permit_post_q_points' ) );
		$this->assertSame( Permits::EDITORS, Options::get_int( 'permissions', 'permit_close_q' ) );
		$this->assertSame( Permits::ALL, Options::get_int( 'permissions', 'permit_view_q_page' ) );
		$this->assertSame( Permits::ADMINS, Options::get_int( 'permissions', 'permit_edit_silent' ) );
		$this->assertArrayNotHasKey( 'permit_view_q_page_points', Fields::section( 'permissions' ) );
	}

	public function test_role_levels_keep_only_known_roles_and_grantable_levels(): void {
		Options::update(
			'general',
			array(
				'role_levels' => array(
					'editor'      => (string) Levels::EXPERT,
					'author'      => Levels::BASIC,
					'contributor' => Levels::SUPER,
					'no_such'     => Levels::ADMIN,
				),
			)
		);

		$this->assertSame( array( 'editor' => Levels::EXPERT ), Options::get( 'general', 'role_levels' ) );
	}

	public function test_keeps_settings_that_are_not_passed_or_have_no_field(): void {
		Options::update( 'permissions', array( 'permit_view_new_users_page_points' => 7 ) );
		update_option( Options::option_name( 'permissions' ), array( 'permit_post_q_points' => 5 ) );

		$this->assertSame( 7, Options::get_int( 'permissions', 'permit_view_new_users_page_points' ) );
		$this->assertSame( 5, Options::get_int( 'permissions', 'permit_post_q_points' ) );
		$this->assertSame( Permits::ALL, Options::get_int( 'permissions', 'permit_view_q_page' ) );
	}

	public function test_drops_submitted_values_without_a_field(): void {
		update_option(
			Options::option_name( 'permissions' ),
			array(
				'permit_view_new_users_page_points' => 1,
				'no_such_setting'                   => 'x',
				'permit_post_q_points'              => 5,
			)
		);
		$stored = get_option( Options::option_name( 'permissions' ) );

		$this->assertIsArray( $stored );
		$this->assertSame( 0, $stored['permit_view_new_users_page_points'] );
		$this->assertArrayNotHasKey( 'no_such_setting', $stored );
		$this->assertSame( 5, $stored['permit_post_q_points'] );

		// The plugin itself still sets them, with the type of their default.
		Options::update( 'permissions', array( 'permit_view_new_users_page_points' => 7 ) );
		Options::update( 'permissions', array( 'permit_view_new_users_page_points' => 'seven' ) );
		$this->assertSame( 7, Options::get( 'permissions', 'permit_view_new_users_page_points' ) );

		// A value of another type that reached the database does not lock the setting.
		update_option( Options::option_name( 'permissions' ), array( 'permit_view_new_users_page_points' => '30' ) + Options::get_section( 'permissions' ) );
		Options::update( 'permissions', array( 'permit_view_new_users_page_points' => 14 ) );
		$this->assertSame( 14, Options::get( 'permissions', 'permit_view_new_users_page_points' ) );
	}

	public function test_removed_settings_disappear_with_the_next_save(): void {
		update_option( Options::option_name( 'viewing' ), array( 'show_view_counts' => true ) + Options::get_section( 'viewing' ) );
		$this->assertNull( Options::get( 'viewing', 'show_view_counts' ) );

		Options::update( 'viewing', array( 'page_size_q_as' => 12 ) );
		$stored = get_option( Options::option_name( 'viewing' ) );
		$this->assertIsArray( $stored );
		$this->assertArrayNotHasKey( 'show_view_counts', $stored );

		foreach ( array( 'allow_view_q_bots', 'voting_on_q_page_only', 'show_when_created', 'show_view_counts', 'show_view_count_q_page' ) as $removed ) {
			foreach ( Options::defaults() as $section => $values ) {
				$this->assertArrayNotHasKey( $removed, $values, $section );
			}
		}
	}

	public function test_the_rights_and_limits_a_new_site_starts_with_are_the_ones_shipped(): void {
		// The values a site runs with until its owner changes one: who may do what, and how
		// often in an hour. The tests set what they need themselves, so only this table sees a
		// default that moved. A change here is a change of what every new site allows.
		$permits  = array(
			'permit_view_q_page'             => Permits::ALL,
			'permit_post_q'                  => Permits::USERS,
			'permit_post_a'                  => Permits::USERS,
			'permit_post_c'                  => Permits::USERS,
			'permit_vote_q'                  => Permits::USERS,
			'permit_vote_a'                  => Permits::USERS,
			'permit_vote_c'                  => Permits::USERS,
			'permit_vote_down'               => Permits::USERS,
			'permit_retag_cat'               => Permits::EDITORS,
			'permit_edit_q'                  => Permits::EDITORS,
			'permit_edit_a'                  => Permits::EXPERTS,
			'permit_edit_c'                  => Permits::EDITORS,
			'permit_edit_silent'             => Permits::MODERATORS,
			'permit_close_q'                 => Permits::EDITORS,
			'permit_select_a'                => Permits::EXPERTS,
			'permit_anon_view_ips'           => Permits::EDITORS,
			'permit_view_voters_flaggers'    => Permits::ADMINS,
			'permit_flag'                    => Permits::CONFIRMED,
			'permit_moderate'                => Permits::EXPERTS,
			'permit_hide_show'               => Permits::EDITORS,
			'permit_delete_hidden'           => Permits::MODERATORS,
			'permit_view_new_users_page'     => Permits::EDITORS,
			'permit_view_special_users_page' => Permits::MODERATORS,
			'permit_post_wall'               => Permits::CONFIRMED,
		);
		$defaults = Options::defaults();
		$this->assertSame( $permits + array_fill_keys( array_map( static fn ( string $key ): string => $key . '_points', array_keys( array_slice( $permits, 1 ) ) ), 0 ), $defaults['permissions'] );

		$this->assertSame(
			array(
				'confirm_user_emails'    => true,
				'confirm_user_required'  => false,
				'moderate_users'         => false,
				'flagging_of_posts'      => true,
				'flagging_hide_after'    => 5,
				'moderate_anon_post'     => false,
				'moderate_unapproved'    => false,
				'moderate_unconfirmed'   => false,
				'moderate_by_points'     => false,
				'moderate_points_limit'  => 150,
				'moderate_edited_again'  => false,
				'moderate_update_time'   => true,
				'block_ips_write'        => '',
				'max_rate_ip_qs'         => 20,
				'max_rate_user_qs'       => 10,
				'max_rate_ip_as'         => 50,
				'max_rate_user_as'       => 25,
				'max_rate_ip_cs'         => 40,
				'max_rate_user_cs'       => 20,
				'max_rate_ip_votes'      => 600,
				'max_rate_user_votes'    => 300,
				'max_rate_ip_flags'      => 10,
				'max_rate_user_flags'    => 5,
				'max_rate_ip_messages'   => 10,
				'max_rate_user_messages' => 5,
				'ip_retention_days'      => 30,
				'ip_anonymize'           => false,
			),
			$defaults['spam']
		);
	}

	public function test_new_question2answer_settings_have_their_defaults_and_fields(): void {
		$expected = array(
			'lists'   => array(
				'page_size_hot_qs' => 20,
				'page_size_una_qs' => 20,
				'page_size_tag_qs' => 20,
				'page_size_search' => 10,
			),
			'viewing' => array(
				'show_a_form_immediate' => 'if_no_as',
				'show_user_titles'      => true,
				'match_related_qs'      => 3,
			),
			'posting' => array(
				'show_custom_ask'     => false,
				'custom_ask'          => '',
				'show_custom_answer'  => false,
				'custom_answer'       => '',
				'show_custom_comment' => false,
				'custom_comment'      => '',
			),
		);

		foreach ( $expected as $section => $values ) {
			foreach ( $values as $key => $value ) {
				$this->assertSame( $value, Options::defaults()[ $section ][ $key ], $key );
				$this->assertArrayHasKey( $key, Fields::section( $section ), $key );
				$this->assertArrayHasKey( $key, Fields::schema( $section )['properties'], $key );
			}
		}

		$this->assertSame( array( 'always', 'if_no_as', 'never' ), Fields::schema( 'viewing' )['properties']['show_a_form_immediate']['enum'] );
		$this->assertSame( 50, Fields::schema( 'lists' )['properties']['page_size_search']['maximum'] );
		Options::update( 'posting', array( 'custom_answer' => '<p>Hi</p><script>x</script>' ) );
		$this->assertSame( '<p>Hi</p>' . self::kept_script_text( 'x' ), Options::get( 'posting', 'custom_answer' ) );
	}

	public function test_search_provider_choice_appears_with_a_second_provider(): void {
		$this->assertArrayNotHasKey( 'search_provider', Fields::section( 'lists' ) );

		add_filter(
			'easyq_search_providers',
			static fn ( array $providers ): array => array_merge(
				$providers,
				array(
					new class() implements Search_Provider {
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
					},
				)
			)
		);
		Services::reset();

		$this->assertSame( array( 'basic', 'other' ), array_keys( Fields::section( 'lists' )['search_provider']['choices'] ?? array() ) );
	}

	public function test_rest_endpoint_reads_and_updates_sections(): void {
		wp_set_current_user( $this->administrator() );

		$data = $this->settings_request( 'GET' )->get_data();
		$this->assertIsArray( $data );
		$keys = array_keys( $data['easyq_settings_viewing'] );
		sort( $keys );
		$expected = array_keys( Fields::section( 'viewing' ) );
		sort( $expected );
		$this->assertSame( $expected, $keys );
		$this->assertArrayNotHasKey( 'permit_view_new_users_page_points', $data['easyq_settings_permissions'] );

		$response = $this->settings_request( 'POST', array( 'easyq_settings_viewing' => array( 'page_size_q_as' => 25 ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 25, Options::get_int( 'viewing', 'page_size_q_as' ) );
		$this->assertTrue( Options::get_bool( 'viewing', 'voting_on_qs' ) );

		$this->assertSame( 400, $this->settings_request( 'POST', array( 'easyq_settings_viewing' => array( 'page_size_q_as' => 500 ) ) )->get_status() );
		$this->assertSame( 400, $this->settings_request( 'POST', array( 'easyq_settings_permissions' => array( 'permit_view_new_users_page_points' => 1 ) ) )->get_status() );
		$this->assertSame( 25, Options::get_int( 'viewing', 'page_size_q_as' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->settings_request( 'GET' )->get_status() );
	}

	public function test_rest_endpoint_checks_email_addresses(): void {
		wp_set_current_user( $this->administrator() );

		$this->assertSame( 400, $this->settings_request( 'POST', array( 'easyq_settings_emails' => array( 'feedback_email' => 'not an address' ) ) )->get_status() );
		$this->assertSame( 200, $this->settings_request( 'POST', array( 'easyq_settings_emails' => array( 'feedback_email' => 'qa@example.org' ) ) )->get_status() );
		$this->assertSame( 'qa@example.org', Options::get( 'emails', 'feedback_email' ) );
		// Empty means the administration email address.
		$this->assertSame( 200, $this->settings_request( 'POST', array( 'easyq_settings_emails' => array( 'feedback_email' => '' ) ) )->get_status() );
		$this->assertSame( 'email', Fields::schema( 'emails' )['properties']['feedback_email']['oneOf'][0]['format'] ?? null );
	}

	public function test_users_who_manage_easyq_may_save_its_settings(): void {
		$this->assertSame( Capabilities::MANAGE, apply_filters( 'option_page_capability_easyq_posting', 'manage_options' ) );
		$this->assertSame( 'manage_options', apply_filters( 'option_page_capability_general', 'manage_options' ) );
	}

	public function test_screen_shows_tabs_and_the_fields_of_the_current_tab(): void {
		$html = $this->render( 'permissions' );

		$this->assertStringContainsString( '<h1>Q&amp;A Settings</h1>', $html );
		$this->assertStringContainsString( 'nav-tab nav-tab-active" aria-current="page">Permissions</a>', $html );
		$this->assertStringContainsString( "name='option_page' value='easyq_permissions'", $html );
		$this->assertStringContainsString( 'name="easyq_settings_permissions[permit_post_q]"', $html );
		$this->assertStringContainsString( 'name="easyq_settings_permissions[permit_post_q_points]"', $html );
		$this->assertStringNotContainsString( 'name="easyq_settings_permissions[permit_view_q_page_points]"', $html );
		$this->assertStringNotContainsString( 'easyq_settings_posting[', $html );
		// Only the thresholds offered for closing questions.
		$close = (string) strstr( explode( 'name="easyq_settings_permissions[permit_close_q]"', $html )[1] ?? '', '</select>', true );
		$this->assertStringContainsString( '<option value="' . Permits::EDITORS . '"', $close );
		$this->assertStringNotContainsString( '<option value="' . Permits::USERS . '"', $close );
	}

	public function test_screen_submits_unchecked_switches_and_falls_back_to_the_first_tab(): void {
		$html = $this->render( 'no-such-tab' );

		$this->assertStringContainsString( 'aria-current="page">General</a>', $html );
		$this->assertStringContainsString( '<input type="hidden" name="easyq_settings_general[read_only]" value="0" /><input type="checkbox" id="easyq-general-read-only" name="easyq_settings_general[read_only]" value="1" aria-describedby="easyq-general-read-only-description" />', $html );
		$this->assertStringContainsString( '<label for="easyq-general-role-levels-editor">Editor</label>', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . Levels::MODERATOR . '"\s+selected=\'selected\'>Moderator<\/option>/', $html );
	}

	public function test_only_the_site_owner_changes_role_levels_and_data_deletion(): void {
		Options::update( 'general', array( 'role_levels' => array( 'editor' => Levels::ADMIN ) ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertTrue( current_user_can( Capabilities::MANAGE ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );

		update_option(
			Options::option_name( 'general' ),
			array(
				'role_levels'              => array(
					'editor'     => Levels::ADMIN,
					'subscriber' => Levels::ADMIN,
				),
				'delete_data_on_uninstall' => true,
				'read_only'                => true,
			)
		);
		$this->assertSame( array( 'editor' => Levels::ADMIN ), Options::get( 'general', 'role_levels' ) );
		$this->assertFalse( Options::get_bool( 'general', 'delete_data_on_uninstall' ) );
		$this->assertTrue( Options::get_bool( 'general', 'read_only' ) );

		global $title, $wp_settings_fields;
		$title = 'Q&A Settings'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		// Earlier tests registered the fields for an administrator; a request registers them once for its user.
		unset( $wp_settings_fields[ Settings_Screen::page( 'general' ) ] );
		$screen = new Settings_Screen();
		$screen->add_fields();
		ob_start();
		$screen->render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'easyq_settings_general[read_only]', $html );
		$this->assertStringNotContainsString( 'easyq_settings_general[role_levels]', $html );
		$this->assertStringNotContainsString( 'easyq_settings_general[delete_data_on_uninstall]', $html );

		wp_set_current_user( $this->administrator() );
		Options::update( 'general', array( 'delete_data_on_uninstall' => true ) );
		$this->assertTrue( Options::get_bool( 'general', 'delete_data_on_uninstall' ) );
	}

	public function test_menu_is_shown_to_users_who_manage_easyq(): void {
		global $submenu;

		wp_set_current_user( $this->administrator() );
		( new Settings_Screen() )->add_menu();

		// Capability of each entry, keyed by page; other screens may have added entries before.
		$entries = array_column( $submenu[ Dashboard_Screen::PAGE ] ?? array(), 1, 2 );
		$this->assertSame( Capabilities::MANAGE, $entries[ Settings_Screen::PAGE ] ?? null );
	}

	public function test_points_and_user_titles_are_a_settings_section(): void {
		wp_set_current_user( $this->administrator() );

		$data = $this->settings_request( 'GET' )->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( 100, $data['easyq_settings_points']['points_base'] );
		$this->assertSame( array(), $data['easyq_settings_points']['user_titles'] );

		$response = $this->settings_request(
			'POST',
			array(
				'easyq_settings_points' => array(
					'user_titles' => array(
						'100'  => 'Newcomer',
						'1000' => 'Regular',
					),
				),
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				1000 => 'Regular',
				100  => 'Newcomer',
			),
			Options::get( 'points', 'user_titles' )
		);
		$this->assertSame( 'Regular', \EasyQ\Users\User_Titles::thresholds()[1000] ?? null );

		$this->assertSame( 400, $this->settings_request( 'POST', array( 'easyq_settings_points' => array( 'user_titles' => array( 'many' => 'Invalid' ) ) ) )->get_status() );
		$this->assertSame( 400, $this->settings_request( 'POST', array( 'easyq_settings_points' => array( 'points_multiple' => 0 ) ) )->get_status() );
		$this->assertSame( Capabilities::MANAGE, apply_filters( 'option_page_capability_easyq_points', 'manage_options' ) );
	}

	public function test_user_titles_from_the_form_keep_one_title_per_points(): void {
		Options::update(
			'points',
			array(
				'user_titles' => array(
					array(
						'points' => '50',
						'title'  => '<b>Helper</b>',
					),
					array(
						'points' => '500',
						'title'  => 'Expert helper',
					),
					array(
						'points' => '50',
						'title'  => 'Second for 50',
					),
					array(
						'points' => '700',
						'title'  => '',
					),
					array(
						'points' => '-5',
						'title'  => 'Negative',
					),
					array(
						'points' => '',
						'title'  => '',
					),
				),
			)
		);

		$this->assertSame(
			array(
				500 => 'Expert helper',
				50  => 'Helper',
			),
			Options::get( 'points', 'user_titles' )
		);
		$this->assertContains( 'easyq-title-points', array_column( get_settings_errors( 'easyq_points' ), 'code' ) );
	}

	public function test_layout_shows_every_field_once(): void {
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$shown = array();
			foreach ( Settings_Layout::sections( $tab ) as $section ) {
				foreach ( $section['rows'] as $row ) {
					$shown = array_merge( $shown, is_string( $row ) ? array( $row ) : $row['keys'] );
				}
			}

			// Switches share a row with a short title, so that their text stands beside them.
			foreach ( Settings_Layout::sections( $tab ) as $section ) {
				foreach ( $section['rows'] as $row ) {
					if ( is_string( $row ) ) {
						$this->assertNotSame( 'bool', Fields::section( $tab )[ $row ]['type'] ?? null, "$tab.$row" );
					}
				}
			}

			// Points minimums are shown with their permission.
			$expected = array_keys( array_filter( Fields::section( $tab ), static fn ( array $field ): bool => ! isset( $field['parent'] ) ) );
			sort( $expected );
			$this->assertSame( count( $shown ), count( array_unique( $shown ) ), $tab );
			sort( $shown );
			$this->assertSame( $expected, $shown, $tab );
		}
	}

	public function test_tabs_have_sections_and_rows_like_core_screens(): void {
		$html = $this->render( 'posting' );
		$this->assertMatchesRegularExpression( '/<h2[^>]*>Questions, answers and comments<\/h2>/', $html );
		$this->assertStringContainsString( '<th scope="row">Closing questions</th><td><fieldset><legend class="screen-reader-text"><span>Closing questions</span></legend>', $html );
		$this->assertStringContainsString( '<label for="easyq-posting-allow-close-questions"><input type="hidden" name="easyq_settings_posting[allow_close_questions]" value="0" /><input type="checkbox" id="easyq-posting-allow-close-questions"', $html );
		$this->assertStringContainsString( '> Allow questions to be closed</label>', $html );
		$this->assertStringContainsString( 'name="easyq_settings_posting[min_len_q_title]" value="12" min="1" /> <label for="easyq-posting-min-len-q-title">Minimum length of question titles, in characters</label>', $html );

		// A description shared by the settings of a row is shown once, after the controls.
		$html = $this->render( 'lists' );
		$row  = (string) strstr( (string) strstr( $html, '<span>Weights</span>' ), '</fieldset>', true );
		$this->assertSame( 1, substr_count( $row, '<p class="description"' ) );
		$this->assertSame( 5, substr_count( $row, 'aria-describedby="easyq-lists-hot-weight-q-age-description"' ) );
		$this->assertStringContainsString( '> <label for="easyq-lists-hot-weight-views">Many views</label><p class="description"', $row );

		// What all rows of a section share is said once below its heading.
		$html = $this->render( 'spam' );
		$this->assertMatchesRegularExpression( '/>Rate limits<\/h2>\s*<p>How often each IP address or user may do something, per hour; 0 blocks it.<\/p>/', $html );
		$row = (string) strstr( (string) strstr( $html, '<span>Questions</span>' ), '</fieldset>', true );
		$this->assertStringNotContainsString( '<p class="description"', $row );
		$this->assertStringContainsString( '> <label for="easyq-spam-max-rate-user-qs">per user</label>', $row );

		// Each role has a row of its own.
		$html = $this->render( 'general' );
		$this->assertStringContainsString( '<th scope="row"><label for="easyq-general-role-levels-author">Author</label></th><td><select id="easyq-general-role-levels-author" name="easyq_settings_general[role_levels][author]" class="regular-text">', $html );
		$this->assertStringContainsString( '<th scope="row">Maintenance</th>', $html );

		// F-492: the stored choice is the selected option, in its place.
		Options::update( 'general', array( 'tags_or_categories' => 'c' ) );
		$html = $this->render( 'general' );
		$this->assertStringContainsString( "<option value=\"t\">Tags</option><option value=\"c\" selected='selected'>Categories</option>", $html );
		$this->assertStringContainsString( '<option value="tc">Tags and categories</option>', $html );
	}

	public function test_permissions_line_up_and_keep_their_points_in_place(): void {
		$html = $this->render( 'permissions' );

		$this->assertStringContainsString( '<select id="easyq-permissions-permit-post-q" name="easyq_settings_permissions[permit_post_q]" class="regular-text" data-easyq-points="easyq-permissions-permit-post-q-points">', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . Permits::POINTS . '" data-points>/', $html );
		$this->assertStringNotContainsString( '<option value="' . Permits::USERS . '" data-points', $html );
		// The minimum is always there and enabled; only the script disables it, as core does under Settings → Reading.
		$this->assertStringContainsString( '</select> <label for="easyq-permissions-permit-post-q-points">Points needed</label> <input type="number" class="small-text" id="easyq-permissions-permit-post-q-points" name="easyq_settings_permissions[permit_post_q_points]" value="0" min="0" />', $html );
		$this->assertStringNotContainsString( 'hidden', (string) strstr( (string) strstr( $html, 'id="easyq-permissions-permit-post-q"' ), '</td>', true ) );
		// A permission without points has no minimum to show.
		$this->assertStringContainsString( '<select id="easyq-permissions-permit-view-q-page" name="easyq_settings_permissions[permit_view_q_page]" class="regular-text">', $html );
	}

	public function test_the_warning_about_titles_with_the_same_points_has_a_plural(): void {
		global $wp_settings_errors;
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the messages of this call.
		$titles             = new \ReflectionMethod( \EasyQ\Settings\Fields::class, 'titles' );

		$titles->invoke(
			null,
			array(
				array(
					'points' => '1',
					'title'  => 'First',
				),
				array(
					'points' => '1',
					'title'  => 'Second',
				),
			)
		);

		// One point in the singular (F-230), as _n() gives it.
		$this->assertStringContainsString( 'need 1 point;', implode( ' ', array_column( get_settings_errors( 'easyq_points' ), 'message' ) ) );
	}

	public function test_a_tab_saved_as_loaded_keeps_what_another_screen_changed_meanwhile(): void {
		wp_set_current_user( $this->administrator() );
		Options::update( 'spam', array( 'block_ips_write' => '192.0.2.1' ) );
		$option = \EasyQ\Settings\Options::option_name( 'spam' );

		// The Spam tab as loaded, with its fingerprint of each value.
		$loaded = array( 'block_ips_write' => \EasyQ\Settings\Fields::fingerprint( Options::get( 'spam', 'block_ips_write' ) ) );
		$this->assertStringContainsString( 'name="' . $option . '[_loaded][block_ips_write]" value="' . $loaded['block_ips_write'] . '"', $this->render( 'spam' ) );

		// A moderator blocks an address on the posts screen meanwhile.
		Options::update( 'spam', array( 'block_ips_write' => '192.0.2.1, 203.0.113.7' ) );

		// The tab sent unchanged keeps the block.
		$saved = \EasyQ\Settings\Registry::sanitize(
			array(
				'block_ips_write'              => '192.0.2.1',
				\EasyQ\Settings\Fields::LOADED => $loaded,
			),
			$option
		);
		$this->assertSame( '192.0.2.1, 203.0.113.7', $saved['block_ips_write'] );

		// A tab that changes it too wins, and says that it replaced the other change.
		$saved = \EasyQ\Settings\Registry::sanitize(
			array(
				'block_ips_write'              => '198.51.100.9',
				\EasyQ\Settings\Fields::LOADED => $loaded,
			),
			$option
		);
		$this->assertSame( '198.51.100.9', $saved['block_ips_write'] );
		$this->assertContains( 'easyq_changed_block_ips_write', array_column( get_settings_errors( $option ), 'code' ) );
	}

	public function test_a_value_of_the_wrong_type_keeps_the_stored_one_and_says_so(): void {
		global $wp_settings_errors;
		wp_set_current_user( $this->administrator() );
		Options::update( 'posting', array( 'allow_close_questions' => true ) );
		Options::update( 'spam', array( 'block_ips_write' => '192.0.2.1' ) );
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the messages of this test.

		// A list sent for a switch turned it off without a word; for a text it kept the value without a word.
		$posting = \EasyQ\Settings\Registry::sanitize( array( 'allow_close_questions' => array( '1' ) ), Options::option_name( 'posting' ) );
		$spam    = \EasyQ\Settings\Registry::sanitize( array( 'block_ips_write' => array( '203.0.113.7' ) ), Options::option_name( 'spam' ) );

		$this->assertTrue( $posting['allow_close_questions'] );
		$this->assertSame( '192.0.2.1', $spam['block_ips_write'] );
		$codes = array_column( get_settings_errors(), 'code' );
		$this->assertContains( 'easyq_allow_close_questions', $codes );
		$this->assertContains( 'easyq_block_ips_write', $codes );
	}

	public function test_the_sections_are_loaded_as_core_loads_its_options(): void {
		global $wpdb;
		$autoload = static fn ( string $section ): string => (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Options::option_name( $section ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The column core writes.
		// A site without its sections yet.
		foreach ( Options::sections() as $section ) {
			delete_option( Options::option_name( $section ) );
		}

		Options::install();

		foreach ( Options::sections() as $section ) {
			$this->assertSame( 'auto', $autoload( $section ), "$section: as core adds its options, large values are not loaded on every request." );
		}
	}

	public function test_a_user_title_is_saved_at_most_as_long_as_it_may_be(): void {
		wp_set_current_user( $this->administrator() );

		$saved = \EasyQ\Settings\Registry::sanitize( array( 'user_titles' => array( 100 => str_repeat( 'x', Fields::MAX_TITLE_LENGTH + 20 ) ) ), Options::option_name( 'points' ) );

		$this->assertSame( Fields::MAX_TITLE_LENGTH, mb_strlen( (string) ( $saved['user_titles'][100] ?? '' ) ) );
	}
}
