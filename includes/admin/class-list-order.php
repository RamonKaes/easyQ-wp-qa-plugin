<?php
/**
 * Order of a list table, as the sortable columns of core's lists ask for it.
 *
 * @package easyQ
 * @since 1.0.2
 */

namespace EasyQ\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Reads `orderby` and `order` from the address, as `WP_List_Table::print_column_headers()`
 * writes them into the links of the sortable columns, and sorts rows by them.
 *
 * @since 1.0.2
 */
final class List_Order {

	/**
	 * Returns the column the list is ordered by and the direction.
	 *
	 * @since 1.0.2
	 *
	 * @param string[] $columns Keys of the sortable columns.
	 * @return array{0: string, 1: string} The column, empty when the list keeps its own order, and `asc` or `desc`.
	 */
	public static function current( array $columns ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only orders the list, as core's lists read the arguments of their column headers.
		$orderby = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : '';
		$order   = isset( $_GET['order'] ) && is_string( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( $_GET['order'] ) ) ? 'desc' : 'asc';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return array( in_array( $orderby, $columns, true ) ? $orderby : '', $order );
	}

	/**
	 * Sorts rows by a value of each, text without regard to case as the collation of the
	 * database sorts the names of core's terms, numbers as numbers.
	 *
	 * @since 1.0.2
	 *
	 * @template T
	 * @param T[]                       $rows  Rows.
	 * @param callable(T): (string|int) $value The value of a row to sort by.
	 * @param string                    $order `asc` or `desc`.
	 * @return list<T>
	 */
	public static function sort( array $rows, callable $value, string $order ): array {
		$rows = array_values( $rows );
		usort(
			$rows,
			static function ( $a, $b ) use ( $value, $order ): int {
				$x      = $value( $a );
				$y      = $value( $b );
				$result = is_int( $x ) && is_int( $y ) ? $x <=> $y : strcmp( mb_strtolower( (string) $x ), mb_strtolower( (string) $y ) );

				return 'desc' === $order ? -$result : $result;
			}
		);

		return $rows;
	}
}
