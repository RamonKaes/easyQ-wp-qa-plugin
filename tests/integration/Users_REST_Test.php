<?php
/**
 * Tests for the user list and the account endpoints.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Services;

/**
 * @covers \EasyQ\REST\Users_Controller
 */
final class Users_REST_Test extends REST_Test_Case {


	public function test_profiles_are_shown_as_core_shows_users(): void {
		$quiet  = get_userdata( (int) $this->user()->user_id );
		$router = \EasyQ\Blocks\Block_Context::router();

		foreach ( array(
			'visitor'          => 0,
			'other subscriber' => (int) $this->user()->user_id,
		) as $who => $viewer ) {
			wp_set_current_user( $viewer );
			$this->assertSame( 404, $this->request( 'GET', '/users/' . $quiet->ID )->get_status(), $who );
			$this->assertSame( 404, $this->request( 'GET', '/users/' . $quiet->ID . '/wall' )->get_status(), $who );
			$this->assertTrue( 'not_found' === $router->resolve( 'user', $quiet->user_nicename, null )->name, $who );
		}

		foreach ( array(
			'the user'      => $quiet->ID,
			'administrator' => $this->administrator(),
		) as $who => $viewer ) {
			wp_set_current_user( $viewer );
			$this->assertSame( 200, $this->request( 'GET', '/users/' . $quiet->ID )->get_status(), $who );
			$this->assertFalse( 'not_found' === $router->resolve( 'user', $quiet->user_nicename, null )->name, $who );
		}

		$this->take_part( $quiet->ID );
		wp_set_current_user( 0 );
		$this->assertSame( 200, $this->request( 'GET', '/users/' . $quiet->ID )->get_status() );
		$this->assertFalse( 'not_found' === $router->resolve( 'user', $quiet->user_nicename, null )->name );
	}

	public function test_the_registration_date_is_in_the_edit_context_as_in_core(): void {
		$user = $this->take_part( (int) $this->user()->user_id );

		wp_set_current_user( (int) $this->user()->user_id );
		$this->assertArrayNotHasKey( 'registered', $this->data( $this->request( 'GET', '/users/' . $user ) ) );
		$response = $this->request( 'GET', '/users/' . $user, array( 'context' => 'edit' ) );
		$this->assertSame( 'rest_forbidden_context', $response->as_error()?->get_error_code() );

		foreach ( array( $user, $this->administrator() ) as $viewer ) {
			wp_set_current_user( $viewer );
			$this->assertArrayHasKey( 'registered', $this->data( $this->request( 'GET', '/users/' . $user, array( 'context' => 'edit' ) ) ) );
		}
	}

	public function test_lists_users_by_points(): void {
		$author = $this->user();
		$this->ask( $author );

		$response = $this->request( 'GET', '/users' );
		$data     = $this->data( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $author->user_id ), array_column( $data, 'id' ) );
		$this->assertSame( 120, $data[0]['points'] );
		$this->assertArrayHasKey( 'link', $data[0] );
		$this->assertArrayNotHasKey( 'fields', $data[0] );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );
	}

	public function test_lists_the_favorite_users_of_the_current_user(): void {
		$followed = $this->user();
		$this->take_part( (int) $followed->user_id );
		$this->user();
		$fan = $this->user();
		$this->assertTrue( Services::favorites()->set( $fan, 'user', (int) $followed->user_id, true ) );

		wp_set_current_user( (int) $fan->user_id );
		$response = $this->request( 'GET', '/users', array( 'sort' => 'favorites' ) );
		$this->assertSame( array( $followed->user_id ), array_column( $this->data( $response ), 'id' ) );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );

		wp_set_current_user( 0 );
		$this->assertSame( array(), $this->data( $this->request( 'GET', '/users', array( 'sort' => 'favorites' ) ) ), 'Visitors have no favorites.' );
	}

	public function test_newest_users_need_permission(): void {
		$this->assertSame( 401, $this->request( 'GET', '/users', array( 'sort' => 'newest' ) )->get_status() );

		$this->login( 'author' );
		$this->assertSame( 403, $this->request( 'GET', '/users', array( 'sort' => 'newest' ) )->get_status() );

		$this->login( 'editor' );
		$this->assertSame( 200, $this->request( 'GET', '/users', array( 'sort' => 'newest' ) )->get_status() );
		$this->assertSame( 200, $this->request( 'GET', '/users', array( 'sort' => 'special' ) )->get_status() );
	}

	public function test_returns_the_own_profile_with_all_fields(): void {
		$this->assertSame( 401, $this->request( 'GET', '/users/me' )->get_status() );

		$user = $this->login();
		$data = $this->data( $this->request( 'GET', '/users/me' ) );

		$this->assertSame( $user, $data['id'] );
		$this->assertSame( array( 'location' ), array_column( $data['fields'], 'name' ) );
	}

	public function test_updates_profile_fields(): void {
		$user = $this->login();

		$response = $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => ' <b>Rome</b> ' ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '<b>Rome</b>', $this->data( $response )['fields'][0]['value'] );
		$this->assertContains( 'u_save', $this->event_names() );
		$this->assertSame( $user, $this->event_params( 'u_save' )['user_id'] );
	}

	/**
	 * Other plugins change and refuse the profile fields a user saves, as a `filter` module of
	 * Question2Answer does (`qa-include/plugins/qa-filter-basic.php`, F-392).
	 */
	public function test_other_plugins_filter_and_refuse_the_profile_fields(): void {
		$member = $this->user();
		wp_set_current_user( (int) $member->user_id );
		$seen   = array();
		$change = static function ( $fields, $user, $request ) use ( &$seen ) {
			$seen[] = array( $fields, $user->ID, $request instanceof \WP_REST_Request );

			return array(
				'location' => strtoupper( $fields['location'] ?? '' ),
				'unsent'   => 'x',
			);
		};
		add_filter( 'easyq_profile_fields', $change, 10, 3 );
		$response = $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => 'Rome' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'ROME', $this->data( $response )['fields'][0]['value'] );
		$this->assertSame( array( array( array( 'location' => 'Rome' ), (int) $member->user_id, true ) ), $seen );

		// A value that is no text leaves the field as it was sent.
		remove_filter( 'easyq_profile_fields', $change, 10 );
		add_filter( 'easyq_profile_fields', static fn (): array => array( 'location' => array( 'x' ) ) );
		$this->assertSame( 'Paris', $this->data( $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => 'Paris' ) ) ) )['fields'][0]['value'] );
		remove_all_filters( 'easyq_profile_fields' );

		// A refusal names the field and nothing is saved, the rest of the profile included.
		$refuse = static function ( \WP_Error $errors, array $fields ): \WP_Error {
			if ( 'Atlantis' === ( $fields['location'] ?? '' ) ) {
				$errors->add( 'location', 'No such place.' );
			}

			return $errors;
		};
		add_filter( 'easyq_profile_errors', $refuse, 10, 2 );
		$refused = $this->request(
			'POST',
			'/users/me',
			array(
				'fields'        => array( 'location' => 'Atlantis' ),
				'notifications' => false,
			)
		);
		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'rest_invalid_param', $refused->get_data()['code'] );
		$this->assertSame( 'No such place.', $refused->get_data()['data']['params']['location'] );
		$this->assertSame( 'Paris', $this->data( $this->request( 'GET', '/users/me' ) )['fields'][0]['value'] );
		$this->assertTrue( \EasyQ\Mail\Notifications::enabled( (int) $member->user_id ) );
		$this->assertSame( 200, $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => 'Oslo' ) ) )->get_status() );
		remove_filter( 'easyq_profile_errors', $refuse, 10 );
	}

	public function test_the_profile_hooks_run_on_the_profile_screen_and_the_registration(): void {
		// Not only the REST API: the profile screen of WordPress and the registration give the fields
		// to the same hooks, so a check of another plugin is not passed there (F-439).
		$shout  = static fn ( array $fields ): array => array_map( 'strtoupper', $fields );
		$refuse = static function ( \WP_Error $errors, array $fields ): \WP_Error {
			foreach ( $fields as $name => $value ) {
				if ( 'ATLANTIS' === $value ) {
					$errors->add( $name, 'No such place.' );
				}
			}
			return $errors;
		};
		add_filter( 'easyq_profile_fields', $shout );
		add_filter( 'easyq_profile_errors', $refuse, 10, 2 );

		$user     = (int) self::factory()->user->create();
		$location = Services::user_fields()->all()[0];
		$screen   = new \EasyQ\Admin\Profile_Screen();
		$screen->save( $user, array( 'easyq_fields' => array( $location->id => 'Paris' ) ), new Actor( $user ) );
		$this->assertSame( 'PARIS', Services::user_fields()->value( $user, $location ) );
		$clean = new \WP_Error();
		( new \EasyQ\Admin\Profile_Screen() )->add_errors( $clean );
		$this->assertSame( array(), $clean->get_error_codes(), 'A profile saved without a refusal adds nothing to the errors of core.' );
		$screen->save( $user, array( 'easyq_fields' => array( $location->id => 'Atlantis' ) ), new Actor( $user ) );
		$this->assertSame( 'PARIS', Services::user_fields()->value( $user, $location ) );
		$core = new \WP_Error();
		$screen->add_errors( $core );
		$this->assertSame( array( 'easyq_' . $location->name ), $core->get_error_codes() );

		$company      = (int) Services::user_fields()->create( 'company', 'Company', \EasyQ\Users\User_Field::FLAG_ON_REGISTER, null );
		$_POST        = array(
			'easyq_register' => wp_create_nonce( 'easyq_register' ),
			'easyq_fields'   => array( $company => 'Atlantis' ),
		);
		$registration = new \EasyQ\Users\Registration();
		$this->assertContains( 'easyq_company', $registration->validate( new \WP_Error() )->get_error_codes() );
		$_POST['easyq_fields'] = array( $company => 'Lovelace Ltd' );
		$this->assertSame( array(), $registration->validate( new \WP_Error() )->get_error_codes() );
		$new = (int) self::factory()->user->create();
		$registration->save( $new );
		$_POST = array();
		$this->assertSame( 'LOVELACE LTD', Services::user_fields()->value( $new, Services::user_fields()->find( $company ) ) );

		remove_filter( 'easyq_profile_fields', $shout );
		remove_filter( 'easyq_profile_errors', $refuse, 10 );
	}

	public function test_a_profile_field_is_stored_as_typed_and_escaped_where_it_is_shown(): void {
		// As titles and names since F-262 (F-420): `sanitize_text_field()` turned `<3 &` into
		// `&lt;3 &amp;` and dropped `<word>` and `%ab`.
		$user     = $this->login();
		$location = Services::user_fields()->all()[0];
		$typed    = '<3 & <word> %ab';
		$this->assertSame( 200, $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => $typed ) ) )->get_status() );
		$this->assertSame( $typed, Services::user_fields()->value( $user, $location ) );

		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'user', get_userdata( $user ) ) );
		$shown = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-fields {"rows":["location"]} /--><!-- /wp:easyq/user -->' );
		$this->assertStringContainsString( '&lt;3 &amp; &lt;word&gt; %ab', $shown );
		$this->assertStringNotContainsString( '<word>', $shown );
		$email    = (string) get_userdata( $user )?->user_email;
		$exported = array_column( \EasyQ\Privacy\Profile_Data::export( $email )['data'][0]['data'], 'value', 'name' );
		$this->assertSame( esc_html( $typed ), $exported[ $location->display_label() ] );

		// The profile screen of WordPress keeps it as typed too.
		$_POST['easyq_profile_nonce'] = wp_create_nonce( 'easyq_profile_' . $user );
		$_POST['easyq_fields']        = array( $location->id => wp_slash( '<i>Köln</i> %41' ) );
		( new \EasyQ\Admin\Profile_Screen() )->handle_save( $user );
		$this->assertSame( '<i>Köln</i> %41', Services::user_fields()->value( $user, $location ) );

		// A value a plugin makes longer than the field holds is refused with its field, not cut.
		$grow     = static fn ( array $fields ): array => array_map( static fn ( string $value ): string => str_repeat( $value, 3000 ), $fields );
		add_filter( 'easyq_profile_fields', $grow );
		$response = $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => 'Oslo' ) ) );
		remove_filter( 'easyq_profile_fields', $grow );
		$this->assertSame( 400, $response->get_status() );
		$this->assertArrayHasKey( 'location', (array) ( $response->as_error()?->get_error_data()['params'] ?? array() ) );
		$this->assertSame( '<i>Köln</i> %41', Services::user_fields()->value( $user, $location ) );
	}

	public function test_a_value_longer_than_its_field_is_refused_not_cut(): void {
		$this->login();
		$long = str_repeat( 'x', \EasyQ\Users\User_Fields::MAX_VALUE_LENGTH + 1 );

		// As Question2Answer reports the length (F-225): refused, and nothing saved.
		$response = $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => $long ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->as_error()->get_error_code() );
		$this->assertSame( 200, $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => substr( $long, 1 ) ) ) )->get_status() );
	}

	public function test_visitors_and_blocked_users_cannot_update_profiles(): void {
		$this->assertSame( 401, $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => 'Rome' ) ) )->get_status() );

		$user = $this->login();
		\EasyQ\Users\User_Status::block( Actor::system(), $user );

		$this->assertSame( 403, $this->request( 'POST', '/users/me', array( 'fields' => array( 'location' => 'Rome' ) ) )->get_status() );
	}













	public function test_the_search_pages_and_counts_every_match_the_viewer_may_see(): void {
		global $wpdb;
		$ids = self::factory()->user->create_many( 205, array( 'display_name' => 'Searchable member' ) );
		// All took part, but one: its profile shows to itself and to those who may list users.
		$silent = array_pop( $ids );
		$rows   = implode( ',', array_map( static fn ( int $id ): string => '(' . $id . ')', $ids ) );
		$wpdb->query( 'INSERT INTO ' . \EasyQ\Database\Schema::table( 'userpoints' ) . " (user_id) VALUES $rows" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- IDs of the test.
		$search = function ( int $page ): \WP_REST_Response {
			return $this->request(
				'GET',
				'/users',
				array(
					'search'   => 'Searchable',
					'per_page' => 100,
					'page'     => $page,
				)
			);
		};

		wp_set_current_user( 0 );
		$third = $search( 3 );
		$this->assertSame( 204, (int) $third->get_headers()['X-WP-Total'] );
		$this->assertCount( 4, $this->data( $third ) );
		$this->assertNotContains( $silent, array_column( $this->data( $search( 1 ) ), 'id' ) );

		wp_set_current_user( $ids[0] );
		$this->assertSame( 204, (int) $search( 1 )->get_headers()['X-WP-Total'], 'Another user.' );

		wp_set_current_user( $silent );
		$this->assertSame( 205, (int) $search( 1 )->get_headers()['X-WP-Total'], 'Themselves.' );

		wp_set_current_user( $this->administrator() );
		$this->assertSame( 205, (int) $search( 1 )->get_headers()['X-WP-Total'] );
	}
}
