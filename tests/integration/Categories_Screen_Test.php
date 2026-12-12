<?php
/**
 * Tests for the categories screen.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Categories_Screen;
use EasyQ\Categories\Categories;
use EasyQ\Admin\Dashboard_Screen;
use EasyQ\Capabilities;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * @covers \EasyQ\Admin\Categories_Screen
 * @covers \EasyQ\Admin\Categories_List_Table
 */
final class Categories_Screen_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( $this->administrator() );
	}

	public function tear_down(): void {
		unset( $_GET['action'], $_GET['category'], $_GET['parent'], $_GET['message'], $_GET['s'], $_REQUEST['s'], $_REQUEST['action'], $_REQUEST['_wpnonce'], $_POST['action'], $_POST['categories'], $_POST['_wpnonce'] );

		parent::tear_down();
	}

	/**
	 * Renders the screen.
	 *
	 * @param Categories_Screen    $screen Screen.
	 * @param array<string, mixed> $query  Query arguments.
	 * @return string
	 */
	private function render( Categories_Screen $screen, array $query = array() ): string {
		foreach ( $query as $key => $value ) {
			$_GET[ $key ] = (string) $value;
		}

		// The screen of the page, as `wp-admin/admin.php` sets it; core keeps the columns per screen.
		set_current_screen( 'easyq_page_' . Categories_Screen::PAGE );
		ob_start();
		$screen->render();

		return (string) ob_get_clean();
	}

	/**
	 * Creates a category and fails the test if that does not work.
	 *
	 * @param int|null $parent_id Parent ID.
	 * @param string   $title     Name.
	 * @return int
	 */
	private function create( ?int $parent_id, string $title ): int {
		$id = Services::categories()->create( $parent_id, $title );
		$this->assertIsInt( $id );

		return $id;
	}

	public function test_menu_entry_needs_categories_in_use(): void {
		global $submenu;

		Options::update( 'general', array( 'tags_or_categories' => 't' ) );
		( new Categories_Screen() )->add_menu();
		$this->assertArrayNotHasKey( Categories_Screen::PAGE, array_column( $submenu[ Dashboard_Screen::PAGE ] ?? array(), 1, 2 ) );

		Options::update( 'general', array( 'tags_or_categories' => 'tc' ) );
		( new Categories_Screen() )->add_menu();
		$this->assertSame( Capabilities::MANAGE, array_column( $submenu[ Dashboard_Screen::PAGE ] ?? array(), 1, 2 )[ Categories_Screen::PAGE ] ?? null );
	}

	public function test_adds_categories_and_shows_errors_with_the_input(): void {
		$parent = $this->create( null, 'Software' );
		$screen = new Categories_Screen();

		$redirect = $screen->handle(
			array(
				'easyq_action' => 'add',
				'title'        => 'Block Themes',
				'slug'         => '',
				'description'  => 'Themes made of blocks',
				'parent'       => (string) $parent,
			)
		);
		$this->assertSame(
			Categories_Screen::url(
				array(
					'message' => 'added',
					'parent'  => $parent,
				)
			),
			$redirect
		);
		$child = Services::categories()->children( $parent )[0] ?? null;
		$this->assertSame( 'Block Themes', $child?->title );
		$this->assertSame( 'Themes made of blocks', $child->description );

		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'add',
					'title'        => 'block themes',
					'parent'       => (string) $parent,
				)
			)
		);
		$html = $this->render( $screen );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'value="block themes" aria-required="true" aria-invalid="true" aria-describedby="easyq-category-title-error"', $html );
		$this->assertStringContainsString( 'id="easyq-category-title-error"><strong>Another category with this name already exists here.', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . $parent . '"\s+selected=\'selected\'>Software<\/option>/', $html );
		$this->assertCount( 1, Services::categories()->children( $parent ) );
	}

	public function test_lists_categories_as_a_tree_with_their_actions(): void {
		$parent = $this->create( null, 'Software' );
		$child  = $this->create( $parent, 'Block Themes' );
		$this->create( $this->create( $child, 'Level 3' ), 'Level 4' );

		$html = $this->render( new Categories_Screen(), array( 'parent' => $parent ) );

		$this->assertStringContainsString( '<h1 class="wp-heading-inline">Categories</h1><hr class="wp-header-end" />', $html );
		$this->assertStringContainsString( '<strong>— <a class="row-title" href="' . esc_url( Categories_Screen::edit_url( $child ) ) . '">Block Themes</a></strong>', $html );
		$this->assertSame( 3, substr_count( $html, '>Add subcategory</a>' ) );
		// The fourth level is not offered as a parent.
		$this->assertStringNotContainsString( '>— — — Level 4</option>', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . $parent . '"\s+selected=\'selected\'>Software<\/option>/', $html );
	}

	public function test_edits_orders_and_moves_categories(): void {
		$software = $this->create( null, 'Software' );
		$hardware = $this->create( null, 'Hardware' );
		$tools    = $this->create( null, 'Tools' );
		$screen   = new Categories_Screen();

		$html = $this->render(
			$screen,
			array(
				'action'   => 'edit',
				'category' => $tools,
			)
		);
		$this->assertStringContainsString( '<h1>Edit Category</h1>', $html );
		$this->assertStringContainsString( 'value="Tools"', $html );
		$this->assertMatchesRegularExpression( '/<option value="3"\s+selected=\'selected\'>After “Hardware”<\/option>/', $html );

		$base = array(
			'easyq_action' => 'save',
			'category'     => (string) $tools,
			'title'        => 'Tools',
			'slug'         => 'tools',
			'description'  => '',
			'parent'       => '0',
		);
		$this->assertSame(
			Categories_Screen::url(
				array(
					'action'   => 'edit',
					'category' => $tools,
					'message'  => 'saved',
				)
			),
			$screen->handle( array( 'position' => '1' ) + $base )
		);
		$this->assertSame( array( $tools, $software, $hardware ), array_map( static fn ( $category ) => $category->id, Services::categories()->children( null ) ) );

		// A new parent puts the category at the end of its new siblings, whatever the position says.
		$this->create( $software, 'Editors' );
		$this->assertNotNull(
			$screen->handle(
				array(
					'parent'   => (string) $software,
					'position' => '1',
				) + $base
			)
		);
		$this->assertSame( 2, Services::categories()->find( $tools )?->position );
		$this->assertSame( $software, Services::categories()->find( $tools )?->parent_id );

		$this->assertNull( $screen->handle( array( 'title' => '' ) + $base ) );
		$this->assertStringContainsString(
			'Please enter a name.',
			$this->render(
				$screen,
				array(
					'action'   => 'edit',
					'category' => $tools,
				)
			)
		);
	}

	public function test_deletes_categories_and_moves_their_questions(): void {
		$parent   = $this->create( null, 'Parent' );
		$child    = $this->create( $parent, 'Child' );
		$question = $this->ask( $this->user(), 'Question in the child', 'x', array(), $child );
		$screen   = new Categories_Screen();

		$html = $this->render(
			$screen,
			array(
				'action'   => 'edit',
				'category' => $parent,
			)
		);
		$this->assertStringContainsString( 'This category cannot be deleted because it has subcategories.', $html );
		$this->assertStringNotContainsString( 'value="delete"', $html );

		$html = $this->render(
			$screen,
			array(
				'action'   => 'edit',
				'category' => $child,
			)
		);
		$this->assertStringContainsString( 'value="delete"', $html );
		// The parent is preselected to receive the questions, as in Question2Answer.
		$this->assertMatchesRegularExpression( '/name="reassign">.*<option value="' . $parent . '"\s+selected=\'selected\'>Parent<\/option>/s', $html );

		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'delete',
					'category'     => (string) $parent,
					'confirm'      => '1',
				)
			)
		);
		$this->assertNotNull( Services::categories()->find( $parent ) );

		// As Question2Answer: only with the check box (F-171), which the form requires.
		$this->assertStringContainsString( 'name="confirm" value="1" required', $html );
		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'delete',
					'category'     => (string) $child,
					'reassign'     => (string) $parent,
				)
			)
		);
		$this->assertNotNull( Services::categories()->find( $child ) );

		$this->assertSame(
			Categories_Screen::url( array( 'message' => 'deleted' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'delete',
					'category'     => (string) $child,
					'reassign'     => (string) $parent,
					'confirm'      => '1',
				)
			)
		);
		$this->assertNull( Services::categories()->find( $child ) );
		$this->assertSame( $parent, $this->post( $question->id )->category_id );
		$this->assertSame(
			Categories_Screen::url( array( 'message' => 'missing' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'delete',
					'category'     => (string) $child,
				)
			)
		);
	}

	public function test_warns_about_questions_without_a_category_or_subcategory_and_moves_them(): void {
		$parent = $this->create( null, 'Parent' );
		$child  = $this->create( $parent, 'Child' );
		$loose  = $this->ask( $this->user(), 'Question without a category', 'x' );
		$direct = $this->ask( $this->user(), 'Question only in the parent', 'x', array(), $parent );
		$screen = new Categories_Screen();

		// `wp_admin_notice()` writes `&` as `&#038;` up to WordPress 6.7, as `&amp;` later and as
		// `&#38;` from 7.2 on (F-375): the link is compared as the browser reads it.
		$url  = Categories_Screen::url(
			array(
				'action'   => 'reassign',
				'category' => 0,
			)
		);
		$html = $this->render( $screen );
		$this->assertStringContainsString( '1 question has no category. <a href="', $html );
		$link = new \WP_HTML_Tag_Processor( substr( $html, (int) strpos( $html, '1 question has no category. ' ) ) );
		$this->assertTrue( $link->next_tag( 'a' ) );
		$this->assertSame( $url, $link->get_attribute( 'href' ) );
		$this->assertStringContainsString(
			'1 question in this category has no subcategory.',
			$this->render(
				$screen,
				array(
					'action'   => 'edit',
					'category' => $parent,
				)
			)
		);

		// Moving to a subcategory offers only the subcategories.
		$html = $this->render(
			$screen,
			array(
				'action'   => 'reassign',
				'category' => $parent,
			)
		);
		$this->assertStringContainsString( '<label for="easyq-category-reassign">Move questions in “Parent” without a subcategory to</label>', $html );
		$this->assertStringContainsString( '>— Child</option>', $html );
		$this->assertStringNotContainsString( '>Parent</option>', $html );

		$this->assertSame(
			Categories_Screen::url(
				array(
					'action'   => 'edit',
					'category' => $parent,
					'message'  => 'moved',
				)
			),
			$screen->handle(
				array(
					'easyq_action' => 'reassign',
					'category'     => (string) $parent,
					'reassign'     => (string) $child,
				)
			)
		);
		$this->assertSame( $child, $this->post( $direct->id )->category_id );
		$this->assertSame(
			Categories_Screen::url( array( 'message' => 'moved' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'reassign',
					'category'     => '0',
					'reassign'     => (string) $child,
				)
			)
		);
		$this->assertSame( $child, $this->post( $loose->id )->category_id );

		// The list, as the next request shows it (F-492): no warning about 0 questions.
		$_GET = array();
		$html = $this->render( new Categories_Screen() );
		$this->assertStringContainsString( '<h1 class="wp-heading-inline">Categories</h1>', $html );
		$this->assertStringNotContainsString( 'have no category', $html );
		$this->assertStringNotContainsString( 'has no category', $html );

		// No warnings once questions may go without a category or subcategory.
		$this->ask( $this->user(), 'Another question without one', 'x' );
		Options::update(
			'posting',
			array(
				'allow_no_category'     => true,
				'allow_no_sub_category' => true,
			)
		);
		$this->assertStringNotContainsString( 'notice-warning', $this->render( new Categories_Screen() ) );
	}

	public function test_refused_requests_say_why(): void {
		$screen = new Categories_Screen();
		$id     = $this->create( null, 'Only' );

		// A category deleted in the meantime.
		$this->assertSame(
			Categories_Screen::url( array( 'message' => 'missing' ) ),
			$screen->handle(
				array(
					'easyq_action' => 'save',
					'category'     => (string) ( $id + 1000 ),
					'title'        => 'Gone',
				)
			)
		);
		$this->assertStringContainsString( 'The category does not exist.', $this->render( $screen, array( 'message' => 'missing' ) ) );

		// Questions cannot be moved into the category they are in.
		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'reassign',
					'category'     => (string) $id,
					'reassign'     => (string) $id,
				)
			)
		);
		unset( $_GET['message'] );
		$this->assertStringContainsString(
			'The posts cannot be moved to this category.',
			$this->render(
				$screen,
				array(
					'action'   => 'edit',
					'category' => $id,
				)
			)
		);

		$this->assertNull( $screen->handle( array( 'easyq_action' => 'rename' ) ) );
		unset( $_GET['action'], $_GET['category'] );
		$this->assertStringContainsString( 'Unknown action.', $this->render( $screen ) );
	}

	public function test_reports_moved_questions_and_the_deepest_level(): void {
		$screen = new Categories_Screen();
		$this->assertStringContainsString( 'Questions moved.', $this->render( $screen, array( 'message' => 'moved' ) ) );

		$parent = null;
		for ( $depth = 1; $depth <= Categories::MAX_DEPTH; $depth++ ) {
			$parent = $this->create( $parent, 'Level ' . $depth );
		}
		$html = $this->render(
			new Categories_Screen(),
			array(
				'action'   => 'edit',
				'category' => (int) $parent,
			)
		);
		$this->assertStringContainsString( 'This category cannot have subcategories because it is already ' . Categories::MAX_DEPTH . ' levels down.', $html );
	}

	public function test_the_service_refuses_categories_that_do_not_exist_and_overlong_text(): void {
		$categories = Services::categories();
		$missing    = $this->create( null, 'Missing soon' );
		$categories->delete( $missing );

		foreach ( array(
			'update' => $categories->update( $missing, 'Title' ),
			'move'   => $categories->move( $missing, null ),
			'delete' => $categories->delete( $missing ),
		) as $call => $result ) {
			$this->assertInstanceOf( \WP_Error::class, $result, $call );
			$this->assertSame( 'not_found', $result->get_error_code(), $call );
		}
		$categories->set_position( $missing, 1 );
		$this->assertNull( $categories->find( $missing ), 'Moving a missing category creates nothing.' );

		$long_description = $categories->create( null, 'Long description', '', str_repeat( 'd', Categories::MAX_DESCRIPTION_LENGTH + 1 ) );
		$this->assertInstanceOf( \WP_Error::class, $long_description );
		$this->assertSame( array( 'The description can have at most ' . Categories::MAX_DESCRIPTION_LENGTH . ' characters.' ), $long_description->get_error_messages( 'description' ) );

		$long_slug = $categories->create( null, 'Long slug', str_repeat( 's', Categories::MAX_SLUG_LENGTH + 1 ) );
		$this->assertInstanceOf( \WP_Error::class, $long_slug );
		$this->assertContains( 'The slug can have at most ' . Categories::MAX_SLUG_LENGTH . ' characters.', $long_slug->get_error_messages() );
	}

	public function test_the_list_says_when_there_is_no_category_and_the_move_page_names_questions_without_one(): void {
		$screen = new Categories_Screen();
		$this->assertStringContainsString( 'No categories found.', $this->render( $screen ) );

		$this->create( null, 'Only' );
		$this->ask( $this->user(), 'Question without a category', 'x' );
		$html = $this->render(
			$screen,
			array(
				'action'   => 'reassign',
				'category' => 0,
			)
		);
		$this->assertMatchesRegularExpression( '/<p>1 question has no category\.[^<]*<\/p>/', $html );
		$this->assertStringContainsString( 'Move questions without a category to', $html );
	}

	public function test_only_users_who_manage_easyq_may_submit(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->expectException( \WPDieException::class );
		( new Categories_Screen() )->handle(
			array(
				'easyq_action' => 'add',
				'title'        => 'Sneaky',
			)
		);
	}

	public function test_a_refused_field_is_marked_as_core_marks_it(): void {
		$screen = new Categories_Screen();
		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'add',
					'title'        => '',
				)
			)
		);

		// `form-invalid` on the field, as core marks a field it refused (F-230); the message describes it.
		// The helper sets the screen, as wp-admin/admin.php does; core keeps the columns of a list per screen.
		$html = $this->render( $screen );
		$this->assertMatchesRegularExpression( '/<div class="form-field form-required form-invalid">\s*<label for="easyq-category-title"/', $html );
		$this->assertStringContainsString( '<p class="description" id="easyq-category-title-error">', $html );
		$this->assertStringNotContainsString( '<p class="notice-error"', $html );
	}

	public function test_the_list_has_the_search_and_the_bulk_action_delete_of_core(): void {
		$parent = $this->create( null, 'Parent' );
		$child  = $this->create( $parent, 'Child' );
		$other  = $this->create( null, 'Other' );
		$screen = new Categories_Screen();

		// As wp-admin/edit-tags.php: the search form and the list in a form with the bulk action Delete.
		$html = $this->render( $screen );
		$this->assertMatchesRegularExpression( '/<form class="search-form wp-clearfix" method="get">\s*<input type="hidden" name="page" value="easyq-categories" \/>/', $html );
		$this->assertStringContainsString( 'Search Categories', $html );
		$this->assertStringContainsString( '<form id="posts-filter" method="post"', $html );
		$this->assertStringContainsString( '<option value="delete">Delete</option>', $html );
		$this->assertMatchesRegularExpression( '/name="_wpnonce" value="' . wp_create_nonce( 'bulk-easyq-categories' ) . '"/', $html );
		// A check box for each category that can be deleted; none for one with subcategories, as core gives none to a term it cannot delete.
		$this->assertStringContainsString( 'name="categories[]" value="' . $child . '"', $html );
		$this->assertStringContainsString( 'name="categories[]" value="' . $other . '"', $html );
		$this->assertStringNotContainsString( 'name="categories[]" value="' . $parent . '"', $html );
		$this->assertStringContainsString( '<span class="screen-reader-text">Select Child</span>', $html );
		// The cell without a check box says why, so that it is not an empty row header where
		// WordPress 6.7 renders it as one (`<th scope="row" class="check-column">`; axe: empty-table-header).
		$this->assertMatchesRegularExpression( '/<(th scope="row"|td) class="check-column"><span class="screen-reader-text">This category cannot be deleted because it has subcategories\.<\/span><\/(th|td)>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/class="check-column">(&nbsp;)?<\/(th|td)>/', $html );

		// A search keeps the names or slugs that contain the terms, without their tree, as core's search of terms.
		$_GET['s']     = 'CHI';
		$_REQUEST['s'] = 'CHI';
		$html          = $this->render( $screen );
		$this->assertStringContainsString( '<span class="subtitle">Search results for: <strong>CHI</strong></span>', $html );
		$this->assertMatchesRegularExpression( '/<strong><a class="row-title" href="[^"]*">Child<\/a><\/strong>/', $html );
		$this->assertStringNotContainsString( '>Other</a>', $html );
		$this->assertStringNotContainsString( '>Parent</a>', $html );
		$_GET['s']     = 'zzz';
		$_REQUEST['s'] = 'zzz';
		$this->assertStringContainsString( 'No categories found.', $this->render( $screen ) );
	}

	public function test_the_bulk_action_delete_asks_once_where_the_questions_go(): void {
		$parent = $this->create( null, 'Parent' );
		$first  = $this->create( $parent, 'First' );
		$second = $this->create( $parent, 'Second' );
		$target = $this->create( null, 'Target' );
		$one    = $this->ask( $this->user(), 'Question in the first', 'x', array(), $first );
		$two    = $this->ask( $this->user(), 'Question in the second', 'x', array(), $second );
		$screen = new Categories_Screen();

		$screen->choose( array( (string) $first, (string) $second, (string) $parent, 'x', (string) $first ) );
		$html = $this->render( $screen );
		$this->assertStringContainsString( '<h1>Delete Categories</h1>', $html );
		$this->assertStringContainsString( 'You have chosen these categories for deletion:', $html );
		$this->assertStringContainsString( '<input type="hidden" name="categories[]" value="' . $first . '" />First', $html );
		$this->assertStringContainsString( '<input type="hidden" name="categories[]" value="' . $second . '" />Second', $html );
		$this->assertStringContainsString( '<strong>Parent</strong>: This category cannot be deleted because it has subcategories.', $html );
		$this->assertStringNotContainsString( 'name="categories[]" value="' . $parent . '"', $html );
		// One question for all of them, without the categories that go; their shared parent is preselected.
		$this->assertSame( 1, substr_count( $html, 'name="reassign"' ) );
		$this->assertMatchesRegularExpression( '/<option value="' . $parent . '"\s+selected=\'selected\'>Parent<\/option>/', $html );
		$this->assertStringContainsString( '<option value="' . $target . '">Target</option>', $html );
		$this->assertStringNotContainsString( '<option value="' . $first . '"', $html );
		$this->assertStringContainsString( 'Move their questions to', $html );
		$this->assertStringContainsString( 'name="confirm" value="1" required', $html );
		$this->assertStringContainsString( 'value="Confirm Deletion"', $html );

		$post = array(
			'easyq_action' => 'bulk_delete',
			'categories'   => array( (string) $first, (string) $second ),
			'reassign'     => (string) $target,
		);
		// Only with the check box, as deleting one category.
		$this->assertNull( $screen->handle( $post ) );
		$this->assertNotNull( Services::categories()->find( $first ) );
		$html = $this->render( $screen );
		$this->assertStringContainsString( '<h1>Delete Categories</h1>', $html );
		$this->assertStringContainsString( 'id="easyq-category-confirm-error"', $html );

		// Not into a category that goes too.
		$this->assertNull(
			$screen->handle(
				array(
					'reassign' => (string) $second,
					'confirm'  => '1',
				) + $post
			)
		);
		$this->assertNotNull( Services::categories()->find( $second ) );

		$this->assertSame( Categories_Screen::url( array( 'message' => 'bulk_deleted' ) ), $screen->handle( array( 'confirm' => '1' ) + $post ) );
		$this->assertNull( Services::categories()->find( $first ) );
		$this->assertNull( Services::categories()->find( $second ) );
		$this->assertSame( $target, $this->post( $one->id )->category_id );
		$this->assertSame( $target, $this->post( $two->id )->category_id );
		$this->assertStringContainsString( '<div class="notice notice-success is-dismissible"><p>Categories deleted.</p>', $this->render( new Categories_Screen(), array( 'message' => 'bulk_deleted' ) ) );
	}

	public function test_the_bulk_action_delete_stops_at_a_category_that_cannot_go(): void {
		// A subcategory added after the page was opened: the category is sent, but cannot be deleted.
		$first  = $this->create( null, 'First' );
		$parent = $this->create( null, 'Parent' );
		$last   = $this->create( null, 'Last' );
		$screen = new Categories_Screen();
		$screen->choose( array( (string) $first, (string) $parent, (string) $last ) );
		$this->create( $parent, 'Added later' );

		$this->assertNull(
			$screen->handle(
				array(
					'easyq_action' => 'bulk_delete',
					'categories'   => array( (string) $first, (string) $parent, (string) $last ),
					'reassign'     => '0',
					'confirm'      => '1',
				)
			)
		);
		// The categories before it are gone, it and the ones after it stay, and the screen says why.
		$this->assertNull( Services::categories()->find( $first ) );
		$this->assertNotNull( Services::categories()->find( $parent ) );
		$this->assertNotNull( Services::categories()->find( $last ) );
		$this->assertStringContainsString( 'Delete or move the subcategories first.', $this->render( $screen ) );
	}

	public function test_the_bulk_action_of_the_list_needs_its_nonce_and_the_right_to_manage(): void {
		$category = $this->create( null, 'Chosen' );
		set_current_screen( 'easyq_page_' . Categories_Screen::PAGE );
		$nonce                = wp_create_nonce( 'bulk-easyq-categories' );
		$_POST['action']      = 'delete';
		$_REQUEST['action']   = 'delete';
		$_POST['categories']  = array( (string) $category );
		$_POST['_wpnonce']    = $nonce;
		$_REQUEST['_wpnonce'] = $nonce;
		$screen               = new Categories_Screen();
		$screen->load();
		$this->assertStringContainsString( '<h1>Delete Categories</h1>', $this->render( $screen ) );

		$_REQUEST['_wpnonce'] = wp_create_nonce( 'easyq-categories' );
		try {
			( new Categories_Screen() )->load();
			$this->fail( 'The bulk action ran without the nonce of the list.' );
		} catch ( \WPDieException $e ) {
			$this->assertNotNull( Services::categories()->find( $category ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( \WPDieException::class );
		( new Categories_Screen() )->choose( array( (string) $category ) );
	}
}
