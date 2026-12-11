<?php
/**
 * Avatars of users.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Users;

defined( 'ABSPATH' ) || exit;

/**
 * Gives the address of the avatar of a user, as core's `get_avatar_url()` finds it.
 *
 * No avatar is stored by easyQ: Gravatar, the default avatar and avatar plugins remain governed by
 * the discussion settings of WordPress.
 *
 * @since 1.0.0
 */
final class Avatars {

	/**
	 * Returns the address of the avatar of a user, or false while the site shows no avatars,
	 * as core leaves `avatar_urls` out of its REST answers then: the address of a Gravatar is
	 * a hash of the email address.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID, 0 for an author without an account.
	 * @param int $size    Size in pixels.
	 * @return string|false
	 */
	public static function url( int $user_id, int $size ): string|false {
		return get_option( 'show_avatars' ) ? get_avatar_url( $user_id, array( 'size' => $size ) ) : false;
	}
}
