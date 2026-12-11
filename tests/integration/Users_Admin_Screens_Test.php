<?php
/**
 * Tests for the points, user titles and user fields screens.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Dashboard_Screen;
use EasyQ\Admin\Points_Screen;
use EasyQ\Admin\User_Fields_Screen;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Permits;
use EasyQ\Users\User_Field;

/**
 * @covers \EasyQ\Admin\Points_Screen
 * @covers \EasyQ\Admin\User_Fields_Screen
 * @covers \EasyQ\Admin\User_Fields_List_Table
 */
final class Users_Admin_Screens_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/template.php';
		wp_set_current_user( $this->administrator() );
	}

	public function tear_down(): void {
		global $title;
		$title    = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();

		parent::tear_down();
	}

	/**
	 * Renders a screen.
	 *
	 * @param callable             $render Renders the screen.
	 * @param array<string, mixed> $query  Query arguments.
	 * @param string               $name   Title of the screen, set by the admin header.
	 * @return string
	 */
	private function render( callable $render, array $query = array(), string $name = 'Points' ): string {
		global $title;
		$title = $name; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		$_GET  = $query;

		ob_start();
		$render();

		return (string) ob_get_clean();
	}

	public function test_points_screen_groups_the_settings_and_shows_defaults(): void {
		Options::update( 'points', array( 'points_post_q' => 7 ) );
		$screen = new Points_Screen();

		$_GET = array();
		$screen->add_fields();
		$html = $this->render( array( $screen, 'render' ) );
		$this->assertStringContainsString( "name='option_page' value='easyq_points'", $html );
		$this->assertStringContainsString( '>Questions</h2>', $html );
		$this->assertStringContainsString( '>All users</h2>', $html );
		$this->assertStringContainsString( 'id="easyq-points-points-post-q" name="easyq_settings_points[points_post_q]" value="7"', $html );
		$this->assertStringContainsString( '>Show Default Values</a>', $html );
		$this->assertStringNotContainsString( 'user_titles', $html );

		$query = array(
			'page'     => Points_Screen::PAGE,
			'defaults' => '1',
		);
		$_GET  = $query;
		$screen->add_fields();
		$html = $this->render( array( $screen, 'render' ), $query );
		$this->assertStringContainsString( 'The default values are shown.', $html );
		$this->assertStringContainsString( 'name="easyq_settings_points[points_post_q]" value="2"', $html );
		$this->assertSame( 7, Options::get_int( 'points', 'points_post_q' ) );
	}

	public function test_saving_points_reports_the_recalculation(): void {
		$screen = new Points_Screen();

		// Other tests may have left messages of their own.
		$codes = static fn (): array => array_column( get_settings_errors( 'easyq_points' ), 'code' );

		$screen->report_recalculation( array( 'points_post_q' => 2 ), array( 'points_post_q' => 2 ) );
		$this->assertNotContains( 'easyq-recalculated', $codes() );

		$screen->report_recalculation( array( 'points_post_q' => 2 ), array( 'points_post_q' => 3 ) );
		$this->assertContains( 'easyq-recalculated', $codes() );
	}

	public function test_saving_points_reports_the_recalculation_also_when_the_option_is_added(): void {
		( new Points_Screen() )->register();
		$name = Options::option_name( 'points' );
		// Settings that were never stored, or stored as the defaults: core adds the option on saving.
		delete_option( $name );
		$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the messages of this save.

		update_option( $name, array( 'points_post_q' => 3 ) + Options::defaults()['points'] );

		$this->assertSame( 3, Options::get_int( 'points', 'points_post_q' ) );
		$this->assertContains( 'easyq-recalculated', array_column( get_settings_errors( 'easyq_points' ), 'code' ) );
	}

	public function test_user_titles_screen_lists_titles_with_rows_for_new_ones(): void {
		Options::update(
			'points',
			array(
				'user_titles' => array(
					100  => 'Newcomer',
					1000 => 'Regular',
				),
			)
		);

		$html = $this->render( array( new Points_Screen(), 'render_titles' ), array(), 'User Titles' );

		$this->assertStringContainsString( '<label class="screen-reader-text" for="easyq-title-points-1">Points needed for title 1</label>', $html );
		$this->assertStringContainsString( 'name="easyq_settings_points[user_titles][1][points]" value="1000"', $html );
		$this->assertStringContainsString( 'name="easyq_settings_points[user_titles][2][title]" value="Newcomer"', $html );
		$this->assertStringContainsString( 'name="easyq_settings_points[user_titles][5][title]" value=""', $html );
		$this->assertStringNotContainsString( '[user_titles][6]', $html );
	}

	public function test_a_stale_points_or_titles_screen_keeps_what_another_tab_saved_meanwhile(): void {
		// As the tabs of the settings screen (F-169): each form sends the fingerprint of what it
		// loaded, so a tab opened earlier does not drop a title added in another (F-448).
		$option = Options::option_name( 'points' );
		Options::update(
			'points',
			array(
				'points_post_q' => 7,
				'user_titles'   => array( 100 => 'Newcomer' ),
			)
		);
		$screen = new Points_Screen();
		$screen->add_fields();
		$points = $this->render( array( $screen, 'render' ) );
		$titles = $this->render( array( $screen, 'render_titles' ), array(), 'User Titles' );
		$loaded = array(
			'points_post_q' => \EasyQ\Settings\Fields::fingerprint( 7 ),
			'user_titles'   => \EasyQ\Settings\Fields::fingerprint( Options::get( 'points', 'user_titles' ) ),
		);
		$this->assertStringContainsString( 'name="' . $option . '[_loaded][points_post_q]" value="' . $loaded['points_post_q'] . '"', $points );
		$this->assertStringContainsString( 'name="' . $option . '[_loaded][points_base]"', $points );
		$this->assertStringNotContainsString( '[_loaded][user_titles]', $points );
		$this->assertStringContainsString( 'name="' . $option . '[_loaded][user_titles]" value="' . $loaded['user_titles'] . '"', $titles );
		$this->assertStringNotContainsString( '[_loaded][points_post_q]', $titles );

		// Another tab adds a title and changes the points meanwhile.
		Options::update(
			'points',
			array(
				'points_post_q' => 9,
				'user_titles'   => array(
					100  => 'Newcomer',
					1000 => 'Regular',
				),
			)
		);

		// The stale screens, sent as they were loaded, keep both.
		$saved = \EasyQ\Settings\Registry::sanitize(
			array(
				'user_titles'                  => array(
					1 => array(
						'points' => '100',
						'title'  => 'Newcomer',
					),
				),
				\EasyQ\Settings\Fields::LOADED => array( 'user_titles' => $loaded['user_titles'] ),
			),
			$option
		);
		$this->assertSame(
			array(
				1000 => 'Regular',
				100  => 'Newcomer',
			),
			$saved['user_titles']
		);
		$saved = \EasyQ\Settings\Registry::sanitize(
			array(
				'points_post_q'                => '7',
				\EasyQ\Settings\Fields::LOADED => array( 'points_post_q' => $loaded['points_post_q'] ),
			),
			$option
		);
		$this->assertSame( 9, $saved['points_post_q'] );

		// A stale screen that changes the titles too wins, and says that it replaced the other change.
		$saved = \EasyQ\Settings\Registry::sanitize(
			array(
				'user_titles'                  => array(
					1 => array(
						'points' => '50',
						'title'  => 'Beginner',
					),
				),
				\EasyQ\Settings\Fields::LOADED => array( 'user_titles' => $loaded['user_titles'] ),
			),
			$option
		);
		$this->assertSame( array( 50 => 'Beginner' ), $saved['user_titles'] );
		$this->assertContains( 'easyq_changed_user_titles', array_column( get_settings_errors( $option ), 'code' ) );
	}

	public function test_menu_has_the_three_screens(): void {
		global $submenu;

		( new Points_Screen() )->add_menu();
		( new User_Fields_Screen() )->add_menu();
		$entries = array_column( $submenu[ Dashboard_Screen::PAGE ] ?? array(), 1, 2 );

		foreach ( array( Points_Screen::PAGE, Points_Screen::TITLES_PAGE, User_Fields_Screen::PAGE ) as $page ) {
			$this->assertSame( 'easyq_manage', $entries[ $page ] ?? null, $page );
		}
	}

	public function test_adds_edits_and_deletes_user_fields(): void {
		$screen = new User_Fields_Screen();

		$this->assertSame(
			User_Fields_Screen::url( array( 'message' => 'added' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'add',
					'label'        => 'Favourite Book',
					'type'         => 'link',
					'permit'       => (string) Permits::USERS,
					'on_register'  => '1',
				)
			)
		);
		$fields = Services::user_fields()->all();
		$field  = end( $fields );
		$this->assertInstanceOf( User_Field::class, $field );
		$this->assertSame( 'favourite-book', $field->name );
		$this->assertTrue( $field->is_link() );
		$this->assertTrue( $field->on_register() );
		$this->assertSame( Permits::USERS, $field->permit );

		$html = $this->render( array( $screen, 'render' ), array(), 'User Fields' );
		$this->assertStringContainsString( 'href="' . esc_url( User_Fields_Screen::edit_url( $field->id ) ) . '">Favourite Book</a>', $html );
		$this->assertStringContainsString( '<code>favourite-book</code>', $html );

		$this->assertSame(
			add_query_arg( 'message', 'saved', User_Fields_Screen::edit_url( $field->id ) ),
			$screen->handle(
				array(
					'easyq_action' => 'save',
					'field'        => (string) $field->id,
					'label'        => 'Book',
					'type'         => 'multi_line',
					'permit'       => (string) Permits::ALL,
					'position'     => '1',
				)
			)
		);
		$saved = Services::user_fields()->find( $field->id );
		$this->assertSame( 'Book', $saved?->label );
		$this->assertTrue( $saved->is_multi_line() );
		$this->assertFalse( $saved->on_register() );
		$this->assertNull( $saved->permit );
		$this->assertSame( 1, $saved->position );

		$html = $this->render(
			array( $screen, 'render' ),
			array(
				'action' => 'edit',
				'field'  => (string) $field->id,
			),
			'User Fields'
		);
		$this->assertStringContainsString( '<h1>Edit User Field</h1>', $html );
		$this->assertMatchesRegularExpression( '/<option value="2">After “location”<\/option>/', $html );

		// The values of every user go with the field: only with the check box (F-171), which the form requires.
		$this->assertStringContainsString( 'name="confirm" value="1" required', $html );
		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'delete',
					'field'        => (string) $field->id,
				)
			)
		);
		$this->assertNotNull( Services::user_fields()->find( $field->id ) );
		// The form comes back with the box marked and the reason next to it.
		$html = $this->render(
			array( $screen, 'render' ),
			array(
				'action' => 'edit',
				'field'  => (string) $field->id,
			),
			'User Fields'
		);
		$this->assertStringContainsString( 'required aria-invalid="true" aria-describedby="easyq-user-field-confirm-error" />', $html );
		$this->assertMatchesRegularExpression( '/<p class="description" id="easyq-user-field-confirm-error"><strong>[^<]+<\/strong><\/p>/', $html );

		$this->assertSame(
			User_Fields_Screen::url( array( 'message' => 'deleted' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'delete',
					'field'        => (string) $field->id,
					'confirm'      => '1',
				)
			)
		);
		$this->assertNull( Services::user_fields()->find( $field->id ) );
	}

	public function test_shows_field_errors_with_the_input(): void {
		$screen = new User_Fields_Screen();

		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'add',
					'label'        => 'Where I live',
					'name'         => 'location',
				)
			)
		);

		$html = $this->render( array( $screen, 'render' ), array(), 'User Fields' );
		$this->assertStringContainsString( 'value="Where I live"', $html );
		$this->assertStringContainsString( 'aria-invalid="true" aria-describedby="easyq-user-field-name-error easyq-user-field-name-description"', $html );
		$this->assertStringContainsString( 'Another field with this name already exists.', $html );
		$this->assertCount( 1, Services::user_fields()->all() );
	}

	public function test_refused_field_requests_say_why(): void {
		$screen = new User_Fields_Screen();

		// A choice that is not offered is marked at its list.
		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'add',
					'label'        => 'Shoe size',
					'permit'       => '7',
				)
			)
		);
		$this->assertStringContainsString( 'id="easyq-user-field-permit-error"><strong>Please choose who may see the field.</strong>', $this->render( array( $screen, 'render' ), array(), 'User Fields' ) );

		// A field deleted in the meantime.
		$this->assertSame(
			User_Fields_Screen::url( array( 'message' => 'missing' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'save',
					'field'        => '99999',
					'label'        => 'Gone',
				)
			)
		);
		$this->assertStringContainsString( 'The field does not exist.', $this->render( array( new User_Fields_Screen(), 'render' ), array( 'message' => 'missing' ), 'User Fields' ) );
		$this->assertSame(
			User_Fields_Screen::url( array( 'message' => 'missing' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'delete',
					'field'        => '99999',
					'confirm'      => '1',
				)
			),
			'Nor can it be deleted.'
		);

		// An action the screen does not know is refused, not passed over.
		$this->assertNull( $screen->handle( array( 'easyq_action' => 'rename' ) ) );
		$this->assertStringContainsString( 'The field could not be saved.', $this->render( array( $screen, 'render' ), array(), 'User Fields' ) );
	}

	public function test_the_list_of_fields_says_when_there_is_none(): void {
		foreach ( Services::user_fields()->all() as $field ) {
			Services::user_fields()->delete( $field->id );
		}

		$this->assertStringContainsString( 'No user fields found.', $this->render( array( new User_Fields_Screen(), 'render' ), array(), 'User Fields' ) );
	}

	public function test_only_users_who_manage_easyq_may_change_fields(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->expectException( \WPDieException::class );
		( new User_Fields_Screen() )->handle(
			array(
				'easyq_action' => 'add',
				'label'        => 'Sneaky',
			)
		);
	}

	public function test_the_list_of_fields_has_the_search_and_the_bulk_action_delete_of_core(): void {
		$fields = Services::user_fields();
		$shoe   = $fields->find( (int) $fields->create( 'shoe-size', 'Shoe Size', 0, Permits::ALL ) );
		$pet    = $fields->find( (int) $fields->create( 'pet', 'Pet', 0, Permits::ALL ) );
		$this->assertNotNull( $shoe );
		$this->assertNotNull( $pet );
		$screen = new User_Fields_Screen();

		// As wp-admin/edit-tags.php: the search form and the list in a form with the bulk action Delete.
		$html = $this->render( array( $screen, 'render' ), array(), 'User Fields' );
		$this->assertMatchesRegularExpression( '/<form class="search-form wp-clearfix" method="get">\s*<input type="hidden" name="page" value="easyq-user-fields" \/>/', $html );
		$this->assertStringContainsString( 'Search User Fields', $html );
		$this->assertStringContainsString( '<form id="posts-filter" method="post"', $html );
		$this->assertStringContainsString( '<option value="delete">Delete</option>', $html );
		$this->assertMatchesRegularExpression( '/name="_wpnonce" value="' . wp_create_nonce( 'bulk-easyq-user-fields' ) . '"/', $html );
		$this->assertStringContainsString( 'name="fields[]" value="' . $shoe->id . '"', $html );
		$this->assertStringContainsString( '<span class="screen-reader-text">Select Shoe Size</span>', $html );

		// The label or the name contains the terms.
		$_REQUEST['s'] = 'SHOE';
		$html          = $this->render( array( $screen, 'render' ), array( 's' => 'SHOE' ), 'User Fields' );
		$this->assertStringContainsString( '<span class="subtitle">Search results for: <strong>SHOE</strong></span>', $html );
		$this->assertStringContainsString( '>Shoe Size</a>', $html );
		$this->assertStringNotContainsString( '>Pet</a>', $html );
	}

	public function test_the_bulk_action_delete_asks_to_confirm_and_deletes_the_values_too(): void {
		$fields = Services::user_fields();
		$shoe   = $fields->find( (int) $fields->create( 'shoe-size', 'Shoe Size', 0, Permits::ALL ) );
		$pet    = $fields->find( (int) $fields->create( 'pet', 'Pet', 0, Permits::ALL ) );
		$kept   = $fields->find( (int) $fields->create( 'kept', 'Kept', 0, Permits::ALL ) );
		$this->assertNotNull( $shoe );
		$this->assertNotNull( $pet );
		$this->assertNotNull( $kept );
		$user = self::factory()->user->create();
		$this->assertIsInt( update_user_meta( $user, $shoe->meta_key(), '44' ) );
		$screen = new User_Fields_Screen();

		$screen->choose( array( (string) $shoe->id, (string) $pet->id, 'x' ) );
		$html = $this->render( array( $screen, 'render' ), array(), 'User Fields' );
		$this->assertStringContainsString( '<h1>Delete User Fields</h1>', $html );
		$this->assertStringContainsString( 'You have chosen these fields for deletion:', $html );
		$this->assertStringContainsString( '<input type="hidden" name="fields[]" value="' . $shoe->id . '" />Shoe Size', $html );
		$this->assertStringContainsString( '<input type="hidden" name="fields[]" value="' . $pet->id . '" />Pet', $html );
		$this->assertStringNotContainsString( 'value="' . $kept->id . '" />Kept', $html );
		$this->assertStringContainsString( 'Deleting the fields also deletes what users entered in them.', $html );
		$this->assertStringContainsString( 'name="confirm" value="1" required', $html );
		$this->assertStringContainsString( 'value="Confirm Deletion"', $html );

		$post = array(
			'easyq_action' => 'bulk_delete',
			'fields'       => array( (string) $shoe->id, (string) $pet->id ),
		);
		// Only with the check box, as deleting one field.
		$this->assertNull( $screen->handle( $post ) );
		$this->assertNotNull( $fields->find( $shoe->id ) );
		$this->assertStringContainsString( 'id="easyq-user-field-confirm-error"', $this->render( array( $screen, 'render' ), array(), 'User Fields' ) );

		$this->assertSame( User_Fields_Screen::url( array( 'message' => 'bulk_deleted' ) ), $screen->handle( array( 'confirm' => '1' ) + $post ) );
		$this->assertNull( $fields->find( $shoe->id ) );
		$this->assertNull( $fields->find( $pet->id ) );
		$this->assertNotNull( $fields->find( $kept->id ) );
		$this->assertSame( '', get_user_meta( $user, $shoe->meta_key(), true ) );
		$this->assertStringContainsString( '<div class="notice notice-success is-dismissible"><p>User fields deleted.</p>', $this->render( array( new User_Fields_Screen(), 'render' ), array( 'message' => 'bulk_deleted' ), 'User Fields' ) );
	}

	public function test_the_bulk_action_delete_does_not_ask_for_fields_deleted_meanwhile(): void {
		// As the categories screen, which lists only what still exists and asks nothing without it,
		// and as deleting one field that is gone (`missing`), F-452.
		$fields = Services::user_fields();
		$shoe   = $fields->find( (int) $fields->create( 'shoe-size', 'Shoe Size', 0, Permits::ALL ) );
		$pet    = $fields->find( (int) $fields->create( 'pet', 'Pet', 0, Permits::ALL ) );
		$this->assertNotNull( $shoe );
		$this->assertNotNull( $pet );
		$screen = new User_Fields_Screen();
		$post   = array(
			'easyq_action' => 'bulk_delete',
			'fields'       => array( (string) $shoe->id, (string) $pet->id ),
		);

		// One of the chosen fields is deleted in another tab: the page asks for the other only.
		$fields->delete( $pet->id );
		$this->assertNull( $screen->handle( $post ) );
		$html = $this->render( array( $screen, 'render' ), array(), 'User Fields' );
		$this->assertStringContainsString( 'You have chosen this field for deletion:', $html );
		$this->assertStringContainsString( 'name="fields[]" value="' . $shoe->id . '"', $html );
		$this->assertStringNotContainsString( 'name="fields[]" value="' . $pet->id . '"', $html );

		// All of them are gone: nothing to confirm, as a single field that is gone.
		$fields->delete( $shoe->id );
		$this->assertSame( User_Fields_Screen::url( array( 'message' => 'missing' ) ), ( new User_Fields_Screen() )->handle( $post ) );
		$this->assertSame( User_Fields_Screen::url( array( 'message' => 'missing' ) ), ( new User_Fields_Screen() )->handle( array( 'confirm' => '1' ) + $post ), 'Nor are they counted as deleted.' );

		// Chosen in the list after they were deleted elsewhere: no check box and no button to confirm.
		$screen = new User_Fields_Screen();
		$screen->choose( array( (string) $shoe->id, (string) $pet->id ) );
		$html = $this->render( array( $screen, 'render' ), array(), 'User Fields' );
		$this->assertStringContainsString( '<h1>Delete User Fields</h1>', $html );
		$this->assertStringContainsString( 'The field does not exist.', $html );
		$this->assertStringNotContainsString( 'name="confirm"', $html );
		$this->assertStringNotContainsString( 'Confirm Deletion', $html );
		$this->assertStringContainsString( '>Cancel</a>', $html );
	}

	public function test_the_bulk_action_of_the_fields_list_needs_its_nonce_and_the_right_to_manage(): void {
		$fields = Services::user_fields();
		$field  = $fields->find( (int) $fields->create( 'chosen', 'Chosen', 0, Permits::ALL ) );
		$this->assertNotNull( $field );
		set_current_screen( 'easyq_page_' . User_Fields_Screen::PAGE );
		$nonce                = wp_create_nonce( 'bulk-easyq-user-fields' );
		$_POST['action']      = 'delete';
		$_REQUEST['action']   = 'delete';
		$_POST['fields']      = array( (string) $field->id );
		$_POST['_wpnonce']    = $nonce;
		$_REQUEST['_wpnonce'] = $nonce;
		$screen               = new User_Fields_Screen();
		$screen->load();
		$this->assertStringContainsString( '<h1>Delete User Fields</h1>', $this->render( array( $screen, 'render' ), array(), 'User Fields' ) );

		$_REQUEST['_wpnonce'] = wp_create_nonce( 'easyq-user-fields' );
		try {
			( new User_Fields_Screen() )->load();
			$this->fail( 'The bulk action ran without the nonce of the list.' );
		} catch ( \WPDieException $e ) {
			$this->assertNotNull( $fields->find( $field->id ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( \WPDieException::class );
		( new User_Fields_Screen() )->choose( array( (string) $field->id ) );
	}
}
