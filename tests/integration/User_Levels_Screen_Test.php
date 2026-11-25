<?php
/**
 * Tests for the Q&A level screen of the users list.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\User_Levels_Screen;
use EasyQ\Services;
use EasyQ\Users\Levels;

/**
 * @covers \EasyQ\Admin\User_Levels_Screen
 */
final class User_Levels_Screen_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		// The plugin registers its admin screens in the admin only.
		( new User_Levels_Screen() )->register();
	}

	/**
	 * Reads the stored bonus of a user.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	private function bonus_of( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT bonus FROM %i WHERE user_id = %d', \EasyQ\Database\Schema::table( 'userpoints' ), $user_id ) );
	}

	/**
	 * Returns the row actions of the users list for a user.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, string>
	 */
	private function row_actions( int $user_id ): array {
		$actions = apply_filters( 'user_row_actions', array(), get_userdata( $user_id ) );
		$this->assertIsArray( $actions );

		return $actions;
	}

	public function test_the_administrator_of_a_site_sets_the_rank_as_core_changes_roles(): void {
		// An administrator of the site, not of the network: core gives them promote_user, not edit_user.
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user  = self::factory()->user->create();
		wp_set_current_user( $admin );
		$this->assertTrue( current_user_can( 'promote_user', $user ) );
		if ( is_multisite() ) {
			$this->assertFalse( current_user_can( 'edit_user', $user ), 'The profile is closed to them on a network.' );
		}
		$category = Services::categories()->create( null, 'Gardening' );
		$this->assertIsInt( $category );

		$this->assertArrayHasKey( 'easyq-level', $this->row_actions( $user ) );
		$this->assertStringContainsString( 'user_id=' . $user, $this->row_actions( $user )['easyq-level'] );

		$this->assertTrue(
			( new User_Levels_Screen() )->save(
				$user,
				array(
					'easyq_level'           => (string) Levels::EXPERT,
					'easyq_category_levels' => array( (string) $category => (string) Levels::MODERATOR ),
					'easyq_bonus'           => '25',
				)
			)
		);
		$this->assertSame( Levels::EXPERT, Services::user_levels()->assigned_level( $user ) );
		$this->assertSame( array( $category => Levels::MODERATOR ), Services::user_levels()->category_levels( $user ) );
		$this->assertSame( 25, $this->bonus_of( $user ) );

		// The screen shows what it saves.
		$_REQUEST['user_id'] = (string) $user;
		ob_start();
		( new User_Levels_Screen() )->render();
		$html = (string) ob_get_clean();
		unset( $_REQUEST['user_id'] );
		$this->assertStringContainsString( 'name="easyq_level"', $html );
		$this->assertStringContainsString( 'name="easyq_category_levels[' . $category . ']"', $html );
		$this->assertStringContainsString( 'name="easyq_bonus" value="25"', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
	}

	public function test_only_who_may_promote_a_member_reaches_the_screen(): void {
		$user = self::factory()->user->create();
		$data = array( 'easyq_level' => (string) Levels::EXPERT );

		// Editors may not change roles, so neither the rank.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertArrayNotHasKey( 'easyq-level', $this->row_actions( $user ) );
		$this->assertFalse( ( new User_Levels_Screen() )->save( $user, $data ) );

		// Managing the Q&A area is not enough: the rank is changed as roles are.
		$manager = self::factory()->user->create( array( 'role' => 'editor' ) );
		Services::user_levels()->set_level( \EasyQ\Actor::system(), $manager, Levels::ADMIN );
		wp_set_current_user( $manager );
		$this->assertTrue( current_user_can( \EasyQ\Capabilities::MANAGE ) );
		$this->assertFalse( current_user_can( 'promote_user', $user ) );
		$this->assertArrayNotHasKey( 'easyq-level', $this->row_actions( $user ) );
		$this->assertFalse( ( new User_Levels_Screen() )->save( $user, $data ) );

		// Nobody changes their own rank, as on the profile.
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertArrayNotHasKey( 'easyq-level', $this->row_actions( $admin ) );
		$this->assertFalse( ( new User_Levels_Screen() )->save( $admin, $data ) );

		$this->assertNull( Services::user_levels()->assigned_level( $user ) );
		$this->assertNull( Services::user_levels()->assigned_level( $admin ) );

		if ( ! is_multisite() ) {
			return;
		}

		// On a network, as core changes roles: only of members of the site.
		$stranger = self::factory()->user->create();
		remove_user_from_blog( $stranger, get_current_blog_id() );
		$this->assertTrue( current_user_can( 'promote_user', $stranger ) );
		$this->assertArrayNotHasKey( 'easyq-level', $this->row_actions( $stranger ) );
		$this->assertFalse( ( new User_Levels_Screen() )->save( $stranger, $data ) );
		$this->assertNull( Services::user_levels()->assigned_level( $stranger ) );
	}

	public function test_the_screen_checks_the_user_and_the_nonce_before_it_starts(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user  = self::factory()->user->create();
		wp_set_current_user( $admin );

		// Opened for a user one may not promote, here oneself: refused before anything is shown.
		$_REQUEST['user_id'] = (string) $admin;
		try {
			( new User_Levels_Screen() )->load();
			$this->fail( 'The screen opened.' );
		} catch ( \WPDieException $e ) {
			unset( $e );
		}

		// Sent without its nonce.
		$_REQUEST['user_id'] = (string) $user;
		$_POST               = array( // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The test sends a form without its nonce.
			'submit'      => 'Update User',
			'easyq_level' => (string) Levels::EXPERT,
		);
		try {
			( new User_Levels_Screen() )->load();
			$this->fail( 'The submission went through.' );
		} catch ( \WPDieException $e ) {
			unset( $e );
		} finally {
			unset( $_REQUEST['user_id'] );
			$_POST = array();
		}
		$this->assertNull( Services::user_levels()->assigned_level( $user ) );
	}
}
