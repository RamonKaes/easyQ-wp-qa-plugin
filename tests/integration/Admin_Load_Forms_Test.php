<?php
/**
 * Tests for the forms of the admin screens on the request that sends them.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Categories_Screen;
use EasyQ\Admin\Email_Templates_Screen;
use EasyQ\Admin\Posts_Screen;
use EasyQ\Admin\Tools_Screen;
use EasyQ\Admin\User_Fields_Screen;
use EasyQ\Admin\User_Levels_Screen;
use EasyQ\Mail\Templates;
use EasyQ\Services;
use EasyQ\Users\Levels;

/**
 * Sends each form as the browser does, to `load()` of its screen: the fields in `$_POST`, the
 * nonce of the form beside them, and reads where the screen redirects to and what it stored.
 *
 * @covers \EasyQ\Admin\Categories_Screen
 * @covers \EasyQ\Admin\Email_Templates_Screen
 * @covers \EasyQ\Admin\Posts_Screen
 * @covers \EasyQ\Admin\Tools_Screen
 * @covers \EasyQ\Admin\User_Fields_Screen
 * @covers \EasyQ\Admin\User_Levels_Screen
 */
final class Admin_Load_Forms_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/template.php';
		wp_set_current_user( $this->administrator() );

		global $wp_rest_server;
		$wp_rest_server = new \Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server, $title, $_wp_real_parent_file;
		$wp_rest_server = null;
		$title          = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		if ( is_array( $_wp_real_parent_file ) ) {
			unset( $_wp_real_parent_file[''] );
		}
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();

		parent::tear_down();
	}

	/**
	 * Sends a request to a screen and returns the address it redirects to, or null if it
	 * went on to show the page.
	 *
	 * @param callable             $load Runs `load()` of the screen.
	 * @param array<string, mixed> $post Form fields, with the nonce.
	 * @param array<string, mixed> $get  Query arguments.
	 * @return string|null
	 */
	private function send( callable $load, array $post, array $get = array() ): ?string {
		$_GET     = $get;
		$_POST    = $post;
		$_REQUEST = $post + $get;

		$redirect = static function ( string $location ): never {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Carries the address back to the test, not to output.
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			$load();

			return null;
		} catch ( \RuntimeException $redirected ) {
			return $redirected->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}
	}

	/**
	 * Renders a screen after its request.
	 *
	 * @param callable $render Renders the screen.
	 * @param string   $name   Title of the screen, set by the admin header.
	 * @return string
	 */
	private function render( callable $render, string $name ): string {
		global $title;
		$title = $name; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin screen context.
		$_GET  = array();

		ob_start();
		$render();

		return (string) ob_get_clean();
	}

	public function test_the_categories_form_adds_and_redirects_or_stays_with_its_errors(): void {
		set_current_screen( 'easyq_page_' . Categories_Screen::PAGE );
		$screen = new Categories_Screen();
		$form   = array(
			'easyq_action'       => 'add',
			'title'              => 'Block Themes',
			'slug'               => '',
			'description'        => '',
			'parent'             => '',
			'_wpnonce_easyq-add' => wp_create_nonce( 'easyq-categories' ),
		);

		$this->assertSame(
			Categories_Screen::url(
				array(
					'message' => 'added',
					'parent'  => 0,
				)
			),
			$this->send( array( $screen, 'load' ), $form )
		);
		$this->assertSame( array( 'Block Themes' ), array_map( static fn ( $category ): string => $category->title, Services::categories()->children( null ) ) );

		// The same name again: no redirect, the page comes with the form and what is wrong.
		$screen = new Categories_Screen();
		$this->assertNull( $this->send( array( $screen, 'load' ), $form ) );
		$html = $this->render( array( $screen, 'render' ), 'Categories' );
		$this->assertStringContainsString( 'Another category with this name already exists here.', $html );
		$this->assertStringContainsString( 'value="Block Themes"', $html );
		$this->assertCount( 1, Services::categories()->children( null ) );
	}

	public function test_the_user_fields_form_adds_and_redirects_or_stays_with_its_errors(): void {
		set_current_screen( 'easyq_page_' . User_Fields_Screen::PAGE );
		$before = count( Services::user_fields()->all() );
		$screen = new User_Fields_Screen();
		$form   = array(
			'easyq_action'       => 'add',
			'label'              => 'Favourite Book',
			'type'               => 'text',
			'_wpnonce_easyq-add' => wp_create_nonce( 'easyq-user-fields' ),
		);

		$this->assertSame( User_Fields_Screen::url( array( 'message' => 'added' ) ), $this->send( array( $screen, 'load' ), $form ) );
		$fields = Services::user_fields()->all();
		$this->assertCount( $before + 1, $fields );
		$this->assertSame( 'favourite-book', end( $fields )->name );

		// A name that is taken: no redirect, the page comes with the form and what is wrong.
		$screen = new User_Fields_Screen();
		$this->assertNull( $this->send( array( $screen, 'load' ), array( 'name' => 'favourite-book' ) + $form ) );
		$html = $this->render( array( $screen, 'render' ), 'User Fields' );
		$this->assertStringContainsString( 'Another field with this name already exists.', $html );
		$this->assertCount( $before + 1, Services::user_fields()->all() );
	}

	public function test_the_forms_mark_what_they_require_and_keep_the_search(): void {
		// F-492: required marks as core's `edit-tags.php`, the search kept as core's term list does.
		$category = Services::categories()->create( null, 'Hardware' );
		$this->assertIsInt( $category );
		$field = Services::user_fields()->all()[0];

		set_current_screen( 'easyq_page_' . Categories_Screen::PAGE );
		$screen = new Categories_Screen();
		$html   = $this->render(
			static function () use ( $screen, $category ): void {
				$_GET = array(
					'action'   => 'edit',
					'category' => (string) $category,
				);
				$screen->render();
			},
			'Edit Category'
		);
		$this->assertMatchesRegularExpression( '~<tr class="form-field form-required[^"]*"><th scope="row"><label for="easyq-category-title"~', $html );
		$this->assertMatchesRegularExpression( '~<tr class="form-field"><th scope="row"><label for="easyq-category-slug"~', $html );
		$this->assertDoesNotMatchRegularExpression( '~<input [^>]*id="easyq-category-slug"[^>]*aria-required~', $html );

		set_current_screen( 'easyq_page_' . User_Fields_Screen::PAGE );
		$screen = new User_Fields_Screen();
		$html   = $this->render(
			static function () use ( $screen, $field ): void {
				$_GET = array(
					'action' => 'edit',
					'field'  => (string) $field->id,
				);
				$screen->render();
			},
			'Edit User Field'
		);
		$this->assertMatchesRegularExpression( '~<input [^>]*id="easyq-user-field-label"[^>]*aria-required="true"~', $html );
		$html = $this->render(
			static function () use ( $screen ): void {
				$_GET     = array( 's' => 'loc' );
				$_REQUEST = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builds the request of the test.
				$screen->render();
				$_REQUEST = array();
			},
			'User Fields'
		);
		$this->assertStringContainsString( '<form id="posts-filter" method="post" action="' . esc_url( User_Fields_Screen::url( array( 's' => 'loc' ) ) ) . '">', $html );
		$html = $this->render( array( $screen, 'render' ), 'User Fields' );
		$this->assertStringContainsString( '<form id="posts-filter" method="post" action="' . esc_url( User_Fields_Screen::url( array() ) ) . '">', $html );

		// A tool is marked invalid only after it was sent without its confirmation.
		$this->assertStringNotContainsString( 'form-invalid', $this->render( array( new Tools_Screen(), 'render' ), 'Q&A Tools' ) );
	}

	public function test_the_email_templates_form_resets_and_redirects_to_the_template(): void {
		set_current_screen( 'easyq_page_' . Email_Templates_Screen::PAGE );
		Templates::save( 'flagged', 'A subject', 'A post by ###AUTHOR###' );
		$this->assertTrue( Templates::is_edited( 'flagged' ) );

		$redirect = $this->send(
			array( new Email_Templates_Screen(), 'load' ),
			array(
				'easyq_action'         => 'reset',
				'template'             => 'flagged',
				'_wpnonce_easyq-reset' => wp_create_nonce( 'easyq-email-templates' ),
			)
		);

		$this->assertSame( add_query_arg( 'message', 'reset', Email_Templates_Screen::edit_url( 'flagged' ) ), $redirect );
		$this->assertFalse( Templates::is_edited( 'flagged' ) );
	}

	public function test_the_tools_form_shows_how_far_a_tool_is_and_redirects_when_it_is_done(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->ask( $this->user(), 'Question number ' . $i . ' to index' );
		}
		$nonce  = wp_create_nonce( 'easyq-tools' );
		$screen = new Tools_Screen();

		// The first batch: no redirect, the page says how far the tool is.
		$this->assertNull(
			$this->send(
				array( $screen, 'load' ),
				array(
					'easyq_tool'             => 'reindex',
					'step'                   => '',
					'after'                  => '0',
					'_wpnonce_easyq-reindex' => $nonce,
				)
			)
		);
		$html = $this->render( array( $screen, 'render' ), 'Q&A Tools' );
		$this->assertStringContainsString( 'Step 1 of 1: 3 of 3 done.', $html );
		$this->assertSame( 1, preg_match( '/data-easyq-tool="reindex".*?name="after" value="(\d+)".*?name="total" value="(\d+)".*?name="done" value="(\d+)".*?name="run" value="([a-z0-9-]*)"/s', $html, $matches ) );

		// The click on Continue ends the tool: back to the screen, which names it.
		$this->assertSame(
			add_query_arg(
				array(
					'page'       => Tools_Screen::PAGE,
					'easyq_done' => 'reindex',
				),
				admin_url( 'admin.php' )
			),
			$this->send(
				array( new Tools_Screen(), 'load' ),
				array(
					'easyq_tool'             => 'reindex',
					'step'                   => 'questions',
					'after'                  => $matches[1],
					'total'                  => $matches[2],
					'done'                   => $matches[3],
					'run'                    => $matches[4],
					'_wpnonce_easyq-reindex' => $nonce,
				)
			)
		);
	}

	public function test_the_posts_list_carries_out_its_action_and_redirects_to_the_list(): void {
		$question = $this->ask( $this->user(), 'A question hidden from the list' );
		set_current_screen( 'easyq_page_' . Posts_Screen::PAGE );

		// The bulk action first leads to the page that asks for the reason (F-496): no redirect,
		// not even the one that cleans the address of the list, as the page needs its nonce.
		$asked = $this->send(
			array( new Posts_Screen(), 'load' ),
			array(),
			array(
				'page'             => Posts_Screen::PAGE,
				'action'           => 'hide',
				'action2'          => '-1',
				'post'             => array( (string) $question->id ),
				'_wpnonce'         => wp_create_nonce( 'bulk-easyq-posts' ),
				'_wp_http_referer' => '/wp-admin/admin.php?page=easyq-posts',
			)
		);
		$this->assertNull( $asked );
		$this->assertTrue( $this->post( $question->id )->is_visible() );

		$redirect = $this->send(
			array( new Posts_Screen(), 'load' ),
			array(
				'action'       => 'hide',
				'post'         => array( (string) $question->id ),
				'easyq_reason' => '',
				'_wpnonce'     => wp_create_nonce( 'bulk-easyq-posts' ),
			),
			array( 'page' => Posts_Screen::PAGE )
		);

		$this->assertSame(
			add_query_arg(
				array(
					'easyq_did'    => 'hide',
					'easyq_done'   => 1,
					'easyq_failed' => 0,
				),
				Posts_Screen::url( array() )
			),
			$redirect
		);
		$this->assertTrue( $this->post( $question->id )->is_hidden() );
	}

	public function test_the_level_form_saves_the_rank_and_redirects_to_the_screen_of_the_user(): void {
		$user = self::factory()->user->create();

		$redirect = $this->send(
			array( new User_Levels_Screen(), 'load' ),
			array(
				'submit'      => 'Update User',
				'easyq_level' => (string) Levels::EXPERT,
				'_wpnonce'    => wp_create_nonce( 'easyq-user-level_' . $user ),
			),
			array( 'user_id' => (string) $user )
		);

		$this->assertSame( add_query_arg( 'updated', '1', User_Levels_Screen::url( $user ) ), $redirect );
		$this->assertSame( Levels::EXPERT, Services::user_levels()->assigned_level( $user ) );
	}
}
