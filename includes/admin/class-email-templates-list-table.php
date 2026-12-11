<?php
/**
 * Email template list table.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Mail\Templates;
use WP_List_Table;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( WP_List_Table::class ) ) {
	// Not covered: wp-admin always loads WP_List_Table (wp-admin/includes/admin.php:68); the guard is the handbook pattern for a load outside it.
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists the emails with who gets them and whether their text was edited.
 *
 * @since 1.0.0
 */
final class Email_Templates_List_Table extends WP_List_Table {

	/**
	 * Sets up the table.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct(
			array(
				'plural'   => 'easyq-email-templates',
				'singular' => 'easyq-email-template',
				// The screen of the page, whose columns Screen Options lists, as core's tables take it.
				'screen'   => (string) get_current_screen()?->id,
			)
		);
	}

	/**
	 * Loads the templates.
	 *
	 * @since 1.0.0
	 */
	public function prepare_items(): void {
		$items = array();
		foreach ( Templates::info() as $name => $info ) {
			$items[] = array( 'name' => $name ) + $info;
		}

		// Without `orderby` in the order of Templates::info(), the order in which they are sent.
		[ $orderby, $order ] = List_Order::current( array_keys( $this->get_sortable_columns() ) );
		$this->items         = '' === $orderby ? $items : List_Order::sort( $items, static fn ( array $item ): string => 'audience' === $orderby ? $item['audience'] : $item['label'], $order );
	}

	/**
	 * Returns the sortable columns: the title, as `WP_Posts_List_Table::get_sortable_columns()`,
	 * and who gets the email.
	 *
	 * @since 1.0.2
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string, 3: string}>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'label'    => array( 'label', false, _x( 'Email', 'email message', 'easyq' ), __( 'Table ordered by Email.', 'easyq' ) ),
			'audience' => array( 'audience', false, __( 'Goes to', 'easyq' ), __( 'Table ordered by Recipient.', 'easyq' ) ),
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
			'label'    => _x( 'Email', 'email message', 'easyq' ),
			'audience' => __( 'Goes to', 'easyq' ),
			'subject'  => __( 'Subject', 'easyq' ),
			'status'   => __( 'Text', 'easyq' ),
		);
	}

	/**
	 * Renders the table navigation. The list has no bulk actions and no pages.
	 *
	 * @since 1.0.0
	 *
	 * @param string $which Above or below the table.
	 */
	protected function display_tablenav( $which ): void {
	}

	/**
	 * Returns a short name for the row header: the name of the email.
	 *
	 * @since 1.0.0
	 *
	 * @param array{name: string, label: string, audience: string} $item Template.
	 * @return string
	 */
	protected function get_primary_column_aria_label( $item ): string {
		return $item['label'];
	}

	/**
	 * Renders the name with the row action.
	 *
	 * @since 1.0.0
	 *
	 * @param array{name: string, label: string, audience: string} $item Template.
	 * @return string
	 */
	public function column_label( array $item ): string {
		$url = Email_Templates_Screen::edit_url( $item['name'] );

		return sprintf( '<strong><a class="row-title" href="%1$s">%2$s</a></strong>', esc_url( $url ), esc_html( $item['label'] ) )
			. $this->row_actions(
				array(
					'edit' => sprintf(
						'<a href="%1$s" aria-label="%2$s">%3$s</a>',
						esc_url( $url ),
						/* translators: %s: name of the item, e.g. a category, an email or a field. */
						esc_attr( sprintf( __( 'Edit “%s”', 'easyq' ), $item['label'] ) ),
						esc_html__( 'Edit', 'easyq' )
					),
				)
			);
	}

	/**
	 * Renders who gets the email.
	 *
	 * @since 1.0.0
	 *
	 * @param array{name: string, label: string, audience: string} $item Template.
	 * @return string
	 */
	public function column_audience( array $item ): string {
		return esc_html( $item['audience'] );
	}

	/**
	 * Renders the subject.
	 *
	 * @since 1.0.0
	 *
	 * @param array{name: string, label: string, audience: string} $item Template.
	 * @return string
	 */
	public function column_subject( array $item ): string {
		return '<code>' . esc_html( Templates::get( $item['name'] )['subject'] ?? '' ) . '</code>';
	}

	/**
	 * Renders whether the text was edited.
	 *
	 * @since 1.0.0
	 *
	 * @param array{name: string, label: string, audience: string} $item Template.
	 * @return string
	 */
	public function column_status( array $item ): string {
		return esc_html( Templates::is_edited( $item['name'] ) ? __( 'Edited', 'easyq' ) : __( 'Default', 'easyq' ) );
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
