<?php
/**
 * Category list table.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Capabilities;
use EasyQ\Categories\Categories;
use EasyQ\Categories\Category;
use EasyQ\Frontend\URLs;
use WP_List_Table;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( WP_List_Table::class ) ) {
	// Not covered: wp-admin always loads WP_List_Table (wp-admin/includes/admin.php:68); the guard is the handbook pattern for a load outside it.
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists all categories as a tree, like the core category screen, with its search and the
 * bulk action Delete (`WP_Terms_List_Table`).
 *
 * @since 1.0.0
 */
final class Categories_List_Table extends WP_List_Table {

	/**
	 * Categories depth first, each with its depth.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, array{0: Category, 1: int}>
	 */
	private array $tree = array();

	/**
	 * IDs of the categories that have subcategories, which cannot be deleted.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, true>
	 */
	private array $parents = array();

	/**
	 * Search terms, empty when the list is not searched.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private string $search = '';

	/**
	 * Column the list is ordered by, empty for the tree.
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	private string $orderby = '';

	/**
	 * Sets up the table.
	 *
	 * @since 1.0.0
	 *
	 * @param Categories $categories Category service.
	 */
	public function __construct( private readonly Categories $categories ) {
		parent::__construct(
			array(
				'plural'   => 'easyq-categories',
				'singular' => 'easyq-category',
				// The screen of the page, whose columns Screen Options lists, as core's tables take it.
				'screen'   => (string) get_current_screen()?->id,
			)
		);
	}

	/**
	 * Loads the categories; a search keeps those whose name or slug contains the terms, as
	 * core searches terms (`WP_Term_Query`, `search`).
	 *
	 * @since 1.0.0
	 */
	public function prepare_items(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only filters the list, as core's search of terms.
		$this->search = isset( $_REQUEST['s'] ) && is_string( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : '';
		$this->tree   = $this->categories->tree();

		$this->parents = array();
		foreach ( $this->tree as [ $category ] ) {
			if ( null !== $category->parent_id ) {
				$this->parents[ $category->parent_id ] = true;
			}
		}

		$search      = $this->search;
		$this->items = '' === $search ? $this->tree : array_values(
			array_filter(
				$this->tree,
				static fn ( array $item ): bool => false !== mb_stripos( $item[0]->title, $search ) || false !== mb_stripos( $item[0]->slug, $search )
			)
		);

		// Ordered by a column the list is flat, as core lists a hierarchical taxonomy only
		// without `orderby` as a tree (`WP_Terms_List_Table::display_rows_or_placeholder()`).
		[ $this->orderby, $order ] = List_Order::current( array_keys( $this->get_sortable_columns() ) );
		if ( '' !== $this->orderby ) {
			$orderby     = $this->orderby;
			$this->items = List_Order::sort(
				$this->items,
				static fn ( array $item ): string|int => match ( $orderby ) {
					'description' => $item[0]->description,
					'slug'        => $item[0]->slug,
					'questions'   => $item[0]->question_count,
					default       => $item[0]->title,
				},
				$order
			);
		}
	}

	/**
	 * Returns the sortable columns, those of `WP_Terms_List_Table::get_sortable_columns()`.
	 *
	 * @since 1.0.2
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string, 3: string, 4?: string}>
	 */
	protected function get_sortable_columns(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only names the order of the list, as core does.
		$name_order = isset( $_GET['orderby'] ) ? __( 'Table ordered by Name.', 'easyq' ) : __( 'Table ordered hierarchically.', 'easyq' );

		return array(
			'name'        => array( 'name', false, __( 'Name', 'easyq' ), $name_order, 'asc' ),
			'description' => array( 'description', false, __( 'Description', 'easyq' ), __( 'Table ordered by Description.', 'easyq' ) ),
			'slug'        => array( 'slug', false, __( 'Slug', 'easyq' ), __( 'Table ordered by Slug.', 'easyq' ) ),
			'questions'   => array( 'questions', false, __( 'Questions', 'easyq' ), __( 'Table ordered by Questions Count.', 'easyq' ) ),
		);
	}

	/**
	 * Returns the columns.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'          => '<input type="checkbox" />',
			'name'        => __( 'Name', 'easyq' ),
			'description' => __( 'Description', 'easyq' ),
			'slug'        => __( 'Slug', 'easyq' ),
			'questions'   => __( 'Questions', 'easyq' ),
		);
	}

	/**
	 * Returns the text shown when there are no categories.
	 *
	 * @since 1.0.0
	 */
	public function no_items(): void {
		esc_html_e( 'No categories found.', 'easyq' );
	}

	/**
	 * Returns the bulk actions: Delete, as `WP_Terms_List_Table::get_bulk_actions()`.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		return current_user_can( Capabilities::MANAGE ) ? array( 'delete' => __( 'Delete', 'easyq' ) ) : array();
	}

	/**
	 * Renders the check box of a row. A category with subcategories gets none, as core gives
	 * none to a term that cannot be deleted (`WP_Terms_List_Table::column_cb()`).
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: Category, 1: int} $item Category and depth.
	 * @return string
	 */
	public function column_cb( $item ): string {
		$category = $item[0];
		if ( isset( $this->parents[ $category->id ] ) ) {
			// Says why there is no checkbox. Core leaves the cell empty (WP_Terms_List_Table::column_cb()),
			// which WordPress 6.7 renders as an empty row header (`<th scope="row" class="check-column">`
			// in WP_List_Table::single_row_columns()) that has no text for screen readers.
			return '<span class="screen-reader-text">' . esc_html__( 'This category cannot be deleted because it has subcategories.', 'easyq' ) . '</span>';
		}

		return sprintf(
			'<input type="checkbox" name="categories[]" value="%1$d" id="cb-select-%1$d" /><label for="cb-select-%1$d"><span class="screen-reader-text">%2$s</span></label>',
			(int) $category->id,
			/* translators: Hidden accessibility text. %s: name of the item, e.g. a category or a field. */
			esc_html( sprintf( __( 'Select %s', 'easyq' ), $category->title ) )
		);
	}

	/**
	 * Renders a row.
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: Category, 1: int} $item Category and depth.
	 */
	public function single_row( $item ): void {
		echo '<tr id="easyq-category-' . esc_attr( (string) $item[0]->id ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Returns a short name for the row header: the name of the category.
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: Category, 1: int} $item Category and depth.
	 * @return string
	 */
	protected function get_primary_column_aria_label( $item ): string {
		return $item[0]->title;
	}

	/**
	 * Renders the name column with the row actions.
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: Category, 1: int} $item Category and depth.
	 * @return string
	 */
	public function column_name( array $item ): string {
		[ $category, $depth ] = $item;

		// A search lists the matches without their tree, as core does (`WP_Terms_List_Table::_rows()`).
		$name = sprintf(
			'<strong>%1$s<a class="row-title" href="%2$s">%3$s</a></strong>',
			esc_html( str_repeat( '— ', '' === $this->search && '' === $this->orderby ? $depth : 0 ) ),
			esc_url( Categories_Screen::edit_url( $category->id ) ),
			esc_html( $category->title )
		);

		return $name . $this->category_actions( $category, $depth );
	}

	/**
	 * Renders the description column.
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: Category, 1: int} $item Category and depth.
	 * @return string
	 */
	public function column_description( array $item ): string {
		return esc_html( $item[0]->description );
	}

	/**
	 * Renders the slug column.
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: Category, 1: int} $item Category and depth.
	 * @return string
	 */
	public function column_slug( array $item ): string {
		return esc_html( $item[0]->slug );
	}

	/**
	 * Renders the question count, including subcategories, with a link to the category page.
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: Category, 1: int} $item Category and depth.
	 * @return string
	 */
	public function column_questions( array $item ): string {
		return sprintf( '<a href="%s">%s</a>', esc_url( URLs::category( $item[0] ) ), esc_html( number_format_i18n( $item[0]->question_count ) ) );
	}

	/**
	 * Returns the row actions of a category.
	 *
	 * @since 1.0.0
	 *
	 * @param Category $category Category.
	 * @param int      $depth    Depth, 0 for the top level.
	 * @return string
	 */
	private function category_actions( Category $category, int $depth ): string {
		$actions = array(
			'edit' => sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( Categories_Screen::edit_url( $category->id ) ),
				/* translators: %s: name of the item, e.g. a category, an email or a field. */
				esc_attr( sprintf( __( 'Edit “%s”', 'easyq' ), $category->title ) ),
				esc_html__( 'Edit', 'easyq' )
			),
		);

		if ( $depth + 1 < Categories::MAX_DEPTH ) {
			$actions['add_sub'] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( Categories_Screen::url( array( 'parent' => $category->id ) ) . '#easyq-category-add' ),
				/* translators: %s: category name. */
				esc_attr( sprintf( __( 'Add a subcategory to “%s”', 'easyq' ), $category->title ) ),
				esc_html__( 'Add subcategory', 'easyq' )
			);
		}

		$actions['view'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url( URLs::category( $category ) ),
			/* translators: %s: category name. */
			esc_attr( sprintf( __( 'View “%s”', 'easyq' ), $category->title ) ),
			esc_html__( 'View', 'easyq' )
		);

		return $this->row_actions( $actions );
	}

	/**
	 * Returns the column with the row actions, which core's column info takes when the screen
	 * computes the headers, so Screen Options can hide the other columns.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name(): string {
		return 'name';
	}
}
