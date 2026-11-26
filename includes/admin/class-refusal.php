<?php
/**
 * Refusal of a screen or a change in the admin.
 *
 * @package easyQ
 */

namespace EasyQ\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Refuses a screen or a change to a user without the right, with the page core shows for it.
 *
 * @since 0.1.0
 */
final class Refusal {

	/**
	 * Stops with core's page for a missing permission: a heading, the sentence and status 403
	 * (`wp-admin/options.php`, `wp-admin/edit-tags.php`, `wp-admin/users.php`).
	 *
	 * @since 0.1.0
	 *
	 * @param string $message What the user may not do, as core words it: "Sorry, you are not allowed to …".
	 */
	public static function stop( string $message ): never {
		wp_die(
			'<h1>' . esc_html__( 'You need a higher level of permission.', 'easyq' ) . '</h1>'
			. '<p>' . esc_html( $message ) . '</p>',
			403
		);
	}
}
