<?php
/**
 * Tests that the screens of easyQ follow the design of core's admin screens.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Admin\Categories_List_Table;
use EasyQ\Admin\Email_Templates_List_Table;
use EasyQ\Admin\Posts_List_Table;
use EasyQ\Admin\User_Fields_List_Table;
use EasyQ\Database\Schema;
use EasyQ\Services;
use EasyQ\Settings\Fields;

/**
 * @coversNothing
 */
final class Admin_Design_Test extends Test_Case {

	/**
	 * The list of core each list table of easyQ is built after, with the screen core shows it
	 * on, and the column of easyQ for each sortable column of core; null with the reason where
	 * easyQ has no such column (F-434).
	 */
	private const SORTABLE_LISTS = array(
		Categories_List_Table::class      => array(
			'core'    => 'WP_Terms_List_Table',
			'screen'  => 'edit-category',
			'columns' => array(
				'name'        => 'name',
				'description' => 'description',
				'slug'        => 'slug',
				'posts'       => 'questions',
				'links'       => null, // The links of core's link categories; categories hold questions.
			),
		),
		User_Fields_List_Table::class     => array(
			'core'    => 'WP_Terms_List_Table',
			'screen'  => 'edit-category',
			'columns' => array(
				'name'        => 'label',
				'slug'        => 'name',
				'description' => null, // A field has a label and a name, no description.
				'posts'       => null, // A field counts no posts.
				'links'       => null, // A field counts no links.
			),
		),
		Email_Templates_List_Table::class => array(
			'core'    => 'WP_Posts_List_Table',
			'screen'  => 'edit-page',
			'columns' => array(
				'title'    => 'label',
				'parent'   => null, // Emails have no parent.
				'comments' => null, // Emails have no comments.
				'date'     => null, // An email is a text of the plugin, edited or not, without a date.
			),
		),
		Posts_List_Table::class           => array(
			'core'    => 'WP_Comments_List_Table',
			'screen'  => 'edit-comments',
			'columns' => array(
				'author'   => 'author',
				'response' => 'response',
				'date'     => 'date',
			),
		),
	);

	/**
	 * Renders every screen of the easyQ menu and every tab of the settings, as wp-admin/admin.php does.
	 *
	 * @return array<string, string> HTML by page and query.
	 */
	private function screens(): array {
		global $submenu, $menu, $_registered_pages;

		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		$question = $this->ask( $this->user(), 'A question listed on the screens' );
		$this->answer( $this->user(), $question );
		$category = Services::categories()->create( null, 'A category of the screens' );
		$this->assertIsInt( $category );

		wp_set_current_user( $this->administrator() );
		set_current_screen( 'dashboard' );
		$saved = array( $submenu, $menu, $_registered_pages );
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh admin menu for the test.
		$submenu           = array();
		$menu              = array();
		$_registered_pages = array();
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		// The screens are read from the plugin, not listed here.
		$pages = array();
		foreach ( self::admin_classes() as $class ) {
			if ( defined( $class . '::PAGE' ) ) {
				// A class may bring a second page, as the points screen brings the user titles.
				$pages = array_merge( $pages, array_values( array_filter( ( new \ReflectionClass( $class ) )->getConstants(), 'is_string' ) ) );
				( new $class() )->register();
			}
		}
		do_action( 'admin_menu' );
		$listed = array_map( static fn ( array $entry ): string => (string) $entry[2], (array) ( $submenu['easyq'] ?? array() ) );
		$this->assertSame( array(), array_values( array_diff( $listed, $pages ) ), 'Every entry of the menu is a page of a screen class.' );
		$this->assertGreaterThanOrEqual( 8, count( $listed ) );

		$requests = array();
		foreach ( (array) ( $submenu['easyq'] ?? array() ) as $entry ) {
			$requests[] = array( (string) $entry[2], array() );
		}
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$requests[] = array( 'easyq-settings', array( 'tab' => $tab ) );
		}
		// The edit forms of the lists (F-437).
		$field      = Services::user_fields()->create( 'screens', 'A field of the screens', 0, null );
		$requests[] = array(
			'easyq-categories',
			array(
				'action'   => 'edit',
				'category' => (string) $category,
			),
		);
		$requests[] = array(
			'easyq-user-fields',
			array(
				'action' => 'edit',
				'field'  => (string) $field,
			),
		);
		$requests[] = array( 'easyq-email-templates', array( 'template' => 'flagged' ) );

		$pagenow = $GLOBALS['pagenow'] ?? null;
		$html    = array();
		foreach ( $requests as [ $page, $get ] ) {
			$_GET = $get;
			$hook = (string) get_plugin_page_hookname( $page, 'easyq' );
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets them for a plugin page.
			$GLOBALS['plugin_page'] = $page;
			$GLOBALS['pagenow']     = 'admin.php';
			$GLOBALS['title']       = null;
			// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
			set_current_screen( $hook );
			do_action( 'load-' . $hook ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The hook of core's admin screens (wp-admin/admin.php).
			ob_start();
			do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The page hook of core (wp-admin/admin.php).
			$html[ $page . ( array() === $get ? '' : '?' . http_build_query( $get ) ) ] = (string) ob_get_clean();
		}
		$_GET = array();
		unset( $GLOBALS['plugin_page'], $GLOBALS['title'] );
		$GLOBALS['pagenow']                     = $pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored as it was.
		[ $submenu, $menu, $_registered_pages ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored as it was, for the tests after this one.

		$this->assertGreaterThanOrEqual( 17, count( $html ) );

		return $html;
	}

	/**
	 * Returns a list table of easyQ as its screen builds it.
	 *
	 * @param string $table_class Class of the list table.
	 * @return \WP_List_Table
	 */
	private static function list_table( string $table_class ): \WP_List_Table {
		return match ( $table_class ) {
			Categories_List_Table::class => new Categories_List_Table( Services::categories() ),
			Posts_List_Table::class      => new Posts_List_Table( array() ),
			default                      => new $table_class(),
		};
	}

	/**
	 * Returns the sortable columns of a list table.
	 *
	 * @param \WP_List_Table $table List table.
	 * @return array<string, mixed>
	 */
	private static function sortable( \WP_List_Table $table ): array {
		return (array) ( new \ReflectionMethod( $table, 'get_sortable_columns' ) )->invoke( $table );
	}

	/**
	 * No column stands before the primary one but the checkboxes (F-547): below 782 pixels core
	 * hides the columns after the primary column and leaves one before it beside it, squeezed.
	 */
	public function test_the_primary_column_of_each_list_comes_first(): void {
		foreach ( array_keys( self::SORTABLE_LISTS ) as $class ) {
			$table   = self::list_table( $class );
			$columns = array_values( array_diff( array_keys( $table->get_columns() ), array( 'cb' ) ) );
			// The name the table itself gives: without its screen core falls back to the first column.
			$primary = ( new \ReflectionMethod( $table, 'get_default_primary_column_name' ) )->invoke( $table );

			$this->assertContains( $primary, $columns, $class );
			$this->assertSame( $primary, $columns[0], $class );
		}
	}

	public function test_each_list_offers_the_sortable_columns_of_its_core_list(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		wp_set_current_user( $this->administrator() );
		set_current_screen( 'dashboard' );

		// The list tables are read from the plugin, not listed here.
		$tables = array_map(
			static fn ( string $file ): string => 'EasyQ\\Admin\\' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', substr( basename( $file, '.php' ), strlen( 'class-' ) ) ) ) ),
			(array) glob( dirname( __DIR__, 2 ) . '/includes/admin/class-*-list-table.php' )
		);
		sort( $tables );
		$listed = array_keys( self::SORTABLE_LISTS );
		sort( $listed );
		$this->assertSame( $listed, $tables );

		$missing = array();
		foreach ( self::SORTABLE_LISTS as $class => $list ) {
			$own  = self::sortable( self::list_table( $class ) );
			$core = self::sortable( _get_list_table( $list['core'], array( 'screen' => $list['screen'] ) ) );
			$this->assertNotEmpty( $core, $list['core'] );
			// Each sortable column of core is named in the map, each one easyQ has is sortable.
			$this->assertSame( array(), array_values( array_diff( array_keys( $core ), array_keys( $list['columns'] ) ) ), $class );
			foreach ( $list['columns'] as $core_column => $column ) {
				if ( null !== $column && ! isset( $own[ $column ] ) ) {
					$missing[] = "$class: $column";
				}
				// The first click sorts as core's column does (F-493): `$desc_first` of WP_List_Table::get_sortable_columns().
				if ( null !== $column && isset( $own[ $column ], $core[ $core_column ] ) ) {
					$this->assertSame( is_array( $core[ $core_column ] ) && ! empty( $core[ $core_column ][1] ), ! empty( $own[ $column ][1] ), "$class: $column" );
				}
			}
			// A sortable column is a column of the table.
			$this->assertSame( array(), array_values( array_diff( array_keys( $own ), array_keys( self::list_table( $class )->get_columns() ) ) ), $class );
		}

		$this->assertSame( array(), $missing );
	}

	/**
	 * Returns the rows of a list table, prepared for the address with `orderby` and `order`.
	 *
	 * @param string $table_class Class of the list table.
	 * @param string $orderby     Column.
	 * @param string $order       `asc` or `desc`.
	 * @return array<mixed>
	 */
	private static function ordered( string $table_class, string $orderby = '', string $order = '' ): array {
		$_GET  = array_filter(
			array(
				'orderby' => $orderby,
				'order'   => $order,
			)
		);
		$table = self::list_table( $table_class );
		$table->prepare_items();
		$_GET = array();

		return $table->items;
	}

	public function test_the_lists_are_ordered_by_their_sortable_columns(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		wp_set_current_user( $this->administrator() );
		set_current_screen( 'dashboard' );

		// Categories: a tree without `orderby`, as core lists a hierarchical taxonomy, a flat list by a column.
		// Name, slug and description in different orders, so that each column is seen to sort (F-477).
		$beta = Services::categories()->create( null, 'Beta', 'zz-beta', 'Apple' );
		$this->assertIsInt( $beta );
		$this->assertIsInt( Services::categories()->create( $beta, 'Gamma', 'aa-gamma', 'Melon' ) );
		$this->assertIsInt( Services::categories()->create( null, 'alpha', 'mm-alpha', 'Zebra' ) );
		$this->ask( $this->user(), 'A question in a subcategory of Beta', 'Text.', array(), $beta );
		$names = static fn ( array $items ): array => array_map( static fn ( array $item ): string => $item[0]->title, $items );
		$this->assertSame( array( 'Beta', 'Gamma', 'alpha' ), $names( self::ordered( Categories_List_Table::class ) ) );
		$this->assertSame( array( 'alpha', 'Beta', 'Gamma' ), $names( self::ordered( Categories_List_Table::class, 'name', 'asc' ) ) );
		$this->assertSame( array( 'Gamma', 'Beta', 'alpha' ), $names( self::ordered( Categories_List_Table::class, 'name', 'desc' ) ) );
		$this->assertSame( 'Beta', $names( self::ordered( Categories_List_Table::class, 'questions', 'desc' ) )[0] );
		$this->assertSame( array( 'Gamma', 'alpha', 'Beta' ), $names( self::ordered( Categories_List_Table::class, 'slug', 'asc' ) ) );
		$this->assertSame( array( 'Beta', 'alpha', 'Gamma' ), $names( self::ordered( Categories_List_Table::class, 'slug', 'desc' ) ) );
		$this->assertSame( array( 'Beta', 'Gamma', 'alpha' ), $names( self::ordered( Categories_List_Table::class, 'description', 'asc' ) ) );
		$this->assertSame( array( 'alpha', 'Gamma', 'Beta' ), $names( self::ordered( Categories_List_Table::class, 'description', 'desc' ) ) );
		$_GET  = array( 'orderby' => 'name' );
		$table = new Categories_List_Table( Services::categories() );
		$table->prepare_items();
		$gamma = array_values( array_filter( $table->items, static fn ( array $item ): bool => 'Gamma' === $item[0]->title ) )[0];
		$this->assertStringNotContainsString( '— ', $table->column_name( $gamma ), 'A flat list shows no depth.' );
		$_GET = array();

		// User fields: in the order of the profile without `orderby`.
		// Label and name in different orders, so that each column is seen to sort.
		$this->assertIsInt( Services::user_fields()->create( 'zz-age', 'Age', 0, null ) );
		$labels = static fn ( array $items ): array => array_map( static fn ( \EasyQ\Users\User_Field $field ): string => $field->display_label(), $items );
		$this->assertSame( 'Age', $labels( self::ordered( User_Fields_List_Table::class ) )[1] );
		$this->assertSame( 'Age', $labels( self::ordered( User_Fields_List_Table::class, 'label', 'asc' ) )[0] );
		$this->assertSame( 'Age', $labels( self::ordered( User_Fields_List_Table::class, 'label', 'desc' ) )[1] );
		$this->assertSame( 'Age', $labels( self::ordered( User_Fields_List_Table::class, 'name', 'desc' ) )[0] );

		// Emails: in the order of Templates::info() without `orderby`.
		$emails = array_map( static fn ( array $item ): string => $item['label'], self::ordered( Email_Templates_List_Table::class, 'label', 'asc' ) );
		$sorted = $emails;
		usort( $sorted, static fn ( string $a, string $b ): int => strcmp( mb_strtolower( $a ), mb_strtolower( $b ) ) );
		$this->assertSame( $sorted, $emails );
		$this->assertNotSame( $emails, array_map( static fn ( array $item ): string => $item['label'], self::ordered( Email_Templates_List_Table::class ) ) );
		$this->assertSame( array_reverse( $emails ), array_map( static fn ( array $item ): string => $item['label'], self::ordered( Email_Templates_List_Table::class, 'label', 'desc' ) ) );
		$audiences = array_map( static fn ( array $item ): string => $item['audience'], self::ordered( Email_Templates_List_Table::class, 'audience', 'asc' ) );
		$sorted    = $audiences;
		usort( $sorted, static fn ( string $a, string $b ): int => strcmp( mb_strtolower( $a ), mb_strtolower( $b ) ) );
		$this->assertSame( $sorted, $audiences );
		$this->assertSame( array_reverse( $audiences ), array_map( static fn ( array $item ): string => $item['audience'], self::ordered( Email_Templates_List_Table::class, 'audience', 'desc' ) ) );

		// Posts: by author, by the question replied to, by date, as core's comments list.
		$zed = $this->user();
		$amy = $this->user();
		wp_update_user(
			array(
				'ID'           => (int) $zed->user_id,
				'display_name' => 'Zed',
			)
		);
		wp_update_user(
			array(
				'ID'           => (int) $amy->user_id,
				'display_name' => 'Amy',
			)
		);
		$first   = $this->ask( $zed, 'The first question of the order' );
		$second  = $this->ask( $amy, 'The second question of the order' );
		$answer  = $this->answer( $amy, $first );
		$comment = $this->comment( $zed, $first, $answer );
		$times   = array(
			$first->id   => '2026-01-01 10:00:00',
			$second->id  => '2026-01-02 10:00:00',
			$answer->id  => '2026-01-03 10:00:00',
			$comment->id => '2026-01-04 10:00:00',
		);
		foreach ( $times as $id => $time ) {
			\EasyQ\Database\DB::wpdb()->update( Schema::table( 'posts' ), array( 'created' => $time ), array( 'id' => $id ) );
		}
		Services::reset();
		wp_cache_flush();
		// The question of the categories above stays out of the comparison.
		$ids = static fn ( array $items ): array => array_values( array_filter( array_map( static fn ( \EasyQ\Posts\Post $post ): int => $post->id, $items ), static fn ( int $id ): bool => isset( $times[ $id ] ) ) );
		$this->assertSame( array( $comment->id, $answer->id, $second->id, $first->id ), $ids( self::ordered( Posts_List_Table::class ) ) );
		$this->assertSame( array( $first->id, $second->id, $answer->id, $comment->id ), $ids( self::ordered( Posts_List_Table::class, 'date', 'asc' ) ) );
		// Among equals by date in the direction of the order, as WP_Comment_Query adds `comment_ID` (F-471).
		$this->assertSame( array( $second->id, $answer->id, $first->id, $comment->id ), $ids( self::ordered( Posts_List_Table::class, 'author', 'asc' ) ) );
		$this->assertSame( array( $comment->id, $first->id, $answer->id, $second->id ), $ids( self::ordered( Posts_List_Table::class, 'author', 'desc' ) ) );
		// The answer and the comment on it belong to the first question.
		$this->assertSame( array( $first->id, $answer->id, $comment->id, $second->id ), $ids( self::ordered( Posts_List_Table::class, 'response', 'asc' ) ) );
		$this->assertSame( array( $second->id, $comment->id, $answer->id, $first->id ), $ids( self::ordered( Posts_List_Table::class, 'response', 'desc' ) ) );
	}

	public function test_no_id_is_printed_twice_on_a_screen(): void {
		// Core names a second nonce field of a screen after its form (`_wpnonce_add-tag`,
		// wp-admin/edit-tags.php), so every ID of the page is one element's (F-437).
		$twice = array();
		foreach ( $this->screens() as $screen => $html ) {
			preg_match_all( '/\sid=["\']([^"\']+)["\']/', $html, $ids );
			foreach ( array_count_values( $ids[1] ) as $id => $count ) {
				if ( $count > 1 ) {
					$twice[] = "$screen: $id ×$count";
				}
			}
		}

		$this->assertSame( array(), $twice );
	}

	public function test_each_screen_has_at_most_one_primary_button(): void {
		// "Each layout should contain a single prominently-placed primary button" (the Button of
		// @wordpress/components); core's screens have one, the button that saves (e.g. options.php).
		$crowded = array();
		foreach ( $this->screens() as $screen => $html ) {
			if ( substr_count( $html, 'button-primary' ) > 1 ) {
				$crowded[] = $screen;
			}
		}

		$this->assertSame( array(), $crowded );
	}

	public function test_every_button_of_the_screens_is_labeled_in_title_case_as_core_labels_its_buttons(): void {
		// Core's buttons: "Save Changes" (submit_button()), "Update User" (wp-admin/user-edit.php),
		// "Download Export File" (export.php), "Send Request" (erase-personal-data.php).
		$small  = array( 'a', 'an', 'and', 'by', 'for', 'in', 'of', 'on', 'or', 'the', 'to' );
		$labels = array();
		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/includes/admin/*.php' ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
			$source = (string) file_get_contents( (string) $file );
			preg_match_all( "/(?:submit_button\\(\\s*|\\\$button\\(\\s*'[a-z]+',\\s*|render_action\\(\\s*\\\$name,\\s*'[a-z]+',\\s*)__\\(\\s*'([^']+)'/", $source, $matches );
			preg_match_all( "/class=\"button[^\"]*\"[^>]*>%\\d\\\$s<\\/a>',[^;]*?esc_html__\\(\\s*'([^']+)'/", $source, $links );
			foreach ( array_merge( $matches[1], $links[1] ) as $label ) {
				$labels[ $label ] = basename( (string) $file );
			}
		}
		$this->assertGreaterThanOrEqual( 17, count( $labels ) );

		$lower = array();
		foreach ( $labels as $label => $file ) {
			foreach ( explode( ' ', $label ) as $position => $word ) {
				if ( ( 0 === $position || ! in_array( $word, $small, true ) ) && 1 === preg_match( '/^[a-z]/', $word ) ) {
					$lower[] = $file . ': ' . $label;
					break;
				}
			}
		}

		$this->assertSame( array(), $lower );
	}

	public function test_the_result_of_an_action_is_a_dismissible_notice_of_its_kind(): void {
		// Results of an action are success or error and can be dismissed, as wp-admin/edit-comments.php
		// and edit-tags.php show them (`'dismissible' => true`).
		require_once ABSPATH . 'wp-admin/includes/template.php';
		wp_set_current_user( $this->administrator() );
		$render = static function ( string $result ): string {
			$_GET             = array(
				'page'     => \EasyQ\Admin\Email_Templates_Screen::PAGE,
				'template' => 'flagged',
				'message'  => $result,
			);
			$GLOBALS['title'] = 'Email Templates'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it for a plugin page.
			ob_start();
			( new \EasyQ\Admin\Email_Templates_Screen() )->render();
			$_GET = array();
			unset( $GLOBALS['title'] );

			return (string) ob_get_clean();
		};

		$this->assertStringContainsString( 'class="notice notice-success is-dismissible"', $render( 'sent' ) );
		$html = $render( 'failed' );
		$this->assertStringContainsString( 'class="notice notice-error is-dismissible"', $html );
		$this->assertStringContainsString( 'The test email could not be sent.', $html );
	}
}
