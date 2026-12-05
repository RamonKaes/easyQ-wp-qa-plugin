<?php
/**
 * Tests that a word with two meanings is translated with the context of each.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Email_Templates_List_Table;
use EasyQ\Admin\Points_Screen;
use EasyQ\Admin\Users_Screen;
use EasyQ\Settings\Fields;
use EasyQ\Settings\Options;
use EasyQ\Users\Site_Meta;
use EasyQ\Users\User_Status;

/**
 * Core disambiguates a word that means two things with a context, `_x( 'General',
 * 'settings screen' )` or `_x( 'Pending', 'post status' )`; a translator then sees each meaning
 * apart (F-340). Each string here returns its context in front of it, so the test reads which
 * context the plugin asked for.
 *
 * @coversNothing
 */
final class Translation_Contexts_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		add_filter(
			'gettext_with_context_easyq',
			static fn ( string $translation, string $text, string $context ): string => "$context|$text",
			10,
			3
		);
	}

	public function test_the_email_tab_and_the_column_of_the_email_templates_are_not_the_email_address(): void {
		$this->assertSame( 'settings screen|Email', Fields::tabs()['emails'] );

		set_current_screen( 'easyq_page_easyq-email-templates' );
		$this->assertSame( 'email message|Email', ( new Email_Templates_List_Table() )->get_columns()['label'] );
	}

	public function test_the_views_of_the_users_list_name_users_not_one_user(): void {
		wp_set_current_user( $this->administrator() );
		User_Status::block( \EasyQ\Actor::system(), self::factory()->user->create() );
		Options::update( 'spam', array( 'moderate_users' => true ) );
		Site_Meta::update( self::factory()->user->create(), User_Status::UNAPPROVED_META, 1 );

		$views = ( new Users_Screen() )->views( array() );

		$this->assertStringContainsString( '>users view|Blocked <span', $views['easyq_blocked'] );
		$this->assertStringContainsString( '>users view|Awaiting approval <span', $views['easyq_unapproved'] );
	}

	public function test_the_titles_screen_names_the_title_of_a_user_not_of_a_post(): void {
		wp_set_current_user( $this->administrator() );
		$GLOBALS['title'] = 'User Titles'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it for a plugin page.
		ob_start();
		( new Points_Screen() )->render_titles();
		$html = (string) ob_get_clean();
		unset( $GLOBALS['title'] );

		$this->assertStringContainsString( '<th scope="col">user title|Title</th>', $html );
	}
}
