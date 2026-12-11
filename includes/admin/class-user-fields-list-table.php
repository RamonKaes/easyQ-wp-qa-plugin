<?php
/**
 * User field list table.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Capabilities;
use EasyQ\REST\User_Fields_Controller;
use EasyQ\Services;
use EasyQ\Users\Permits;
use EasyQ\Users\User_Field;
use WP_List_Table;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( WP_List_Table::class ) ) {
	// Not covered: wp-admin always loads WP_List_Table (wp-admin/includes/admin.php:68); the guard is the handbook pattern for a load outside it.
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists the profile fields in their order, with a search and the bulk action Delete, as
 * core's terms screen (`WP_Terms_List_Table`).
 *
 * @since 1.0.0
 */
final class User_Fields_List_Table extends WP_List_Table {

	/**
	 * Sets up the table.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct(
			array(
				'plural'   => 'easyq-user-fields',
				'singular' => 'easyq-user-field',
				// The screen of the page, whose columns Screen Options lists, as core's tables take it.
				'screen'   => (string) get_current_screen()?->id,
			)
		);
	}

	/**
	 * Returns the names of the field types.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function type_labels(): array {
		return array(
			'text'       => __( 'One line of text', 'easyq' ),
			'multi_line' => __( 'Several lines of text', 'easyq' ),
			'link'       => __( 'Web address', 'easyq' ),
		);
	}

	/**
	 * Loads the fields.
	 *
	 * @since 1.0.0
	 */
	public function prepare_items(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only filters the list, as core's search of terms.
		$search      = isset( $_REQUEST['s'] ) && is_string( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : '';
		$this->items = array_values(
			array_filter(
				Services::user_fields()->all(),
				// The label or the name contains the terms, as core matches the name or slug of a term (`WP_Term_Query`, `search`).
				static fn ( User_Field $field ): bool => '' === $search || false !== mb_stripos( $field->display_label(), $search ) || false !== mb_stripos( $field->name, $search )
			)
		);

		// Without `orderby` in the order of the profile, which the moves set.
		[ $orderby, $order ] = List_Order::current( array_keys( $this->get_sortable_columns() ) );
		if ( '' !== $orderby ) {
			$this->items = List_Order::sort( $this->items, static fn ( User_Field $field ): string => 'name' === $orderby ? $field->name : $field->display_label(), $order );
		}
	}

	/**
	 * Returns the sortable columns, the name and the slug as in `WP_Terms_List_Table::get_sortable_columns()`.
	 *
	 * @since 1.0.2
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string, 3: string}>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'label' => array( 'label', false, __( 'Label', 'easyq' ), __( 'Table ordered by Label.', 'easyq' ) ),
			'name'  => array( 'name', false, __( 'Name', 'easyq' ), __( 'Table ordered by Name.', 'easyq' ) ),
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
			'cb'       => '<input type="checkbox" />',
			'label'    => __( 'Label', 'easyq' ),
			'name'     => __( 'Name', 'easyq' ),
			'type'     => __( 'Type', 'easyq' ),
			'permit'   => __( 'Visible to', 'easyq' ),
			'register' => __( 'Registration form', 'easyq' ),
		);
	}

	/**
	 * Returns the text shown when there are no fields.
	 *
	 * @since 1.0.0
	 */
	public function no_items(): void {
		esc_html_e( 'No user fields found.', 'easyq' );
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
	 * Renders the check box of a row, as `WP_Terms_List_Table::column_cb()`.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $item Field.
	 * @return string
	 */
	public function column_cb( $item ): string {
		return sprintf(
			'<input type="checkbox" name="fields[]" value="%1$d" id="cb-select-%1$d" /><label for="cb-select-%1$d"><span class="screen-reader-text">%2$s</span></label>',
			(int) $item->id,
			/* translators: Hidden accessibility text. %s: name of the item, e.g. a category or a field. */
			esc_html( sprintf( __( 'Select %s', 'easyq' ), $item->display_label() ) )
		);
	}

	/**
	 * Returns a short name for the row header: the label of the field.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $item Field.
	 * @return string
	 */
	protected function get_primary_column_aria_label( $item ): string {
		return $item->display_label();
	}

	/**
	 * Renders the label with the row action.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $item Field.
	 * @return string
	 */
	public function column_label( User_Field $item ): string {
		$url = User_Fields_Screen::edit_url( $item->id );

		return sprintf( '<strong><a class="row-title" href="%1$s">%2$s</a></strong>', esc_url( $url ), esc_html( $item->display_label() ) )
			. $this->row_actions(
				array(
					'edit' => sprintf(
						'<a href="%1$s" aria-label="%2$s">%3$s</a>',
						esc_url( $url ),
						/* translators: %s: name of the item, e.g. a category, an email or a field. */
						esc_attr( sprintf( __( 'Edit “%s”', 'easyq' ), $item->display_label() ) ),
						esc_html__( 'Edit', 'easyq' )
					),
				)
			);
	}

	/**
	 * Renders the internal name.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $item Field.
	 * @return string
	 */
	public function column_name( User_Field $item ): string {
		return '<code>' . esc_html( $item->name ) . '</code>';
	}

	/**
	 * Renders the type.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $item Field.
	 * @return string
	 */
	public function column_type( User_Field $item ): string {
		return esc_html( self::type_labels()[ User_Fields_Controller::type( $item ) ] ?? '' );
	}

	/**
	 * Renders who may see the field.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $item Field.
	 * @return string
	 */
	public function column_permit( User_Field $item ): string {
		return esc_html( Permits::labels()[ $item->permit ?? Permits::ALL ] ?? '' );
	}

	/**
	 * Renders whether the field is on the registration form.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $item Field.
	 * @return string
	 */
	public function column_register( User_Field $item ): string {
		return esc_html( $item->on_register() ? __( 'Yes', 'easyq' ) : __( 'No', 'easyq' ) );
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
		return 'label';
	}
}
