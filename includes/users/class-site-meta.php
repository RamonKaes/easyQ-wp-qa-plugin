<?php
/**
 * Site-specific user meta.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Users;

use EasyQ\Database\DB;

defined( 'ABSPATH' ) || exit;

/**
 * Stores user data that belongs to one site, such as Q&A levels and blocks.
 *
 * Users are shared by all sites of a network, but each site has its own Q&A
 * community. Like user roles, these values are stored under a meta key with the
 * table prefix of the site, e.g. `wp_2_easyq_level`.
 *
 * @since 1.0.0
 */
final class Site_Meta {

	/**
	 * Returns the meta key of a value on the current site.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Key without the site prefix, e.g. `easyq_level`.
	 * @return string
	 */
	public static function key( string $key ): string {
		return DB::wpdb()->get_blog_prefix() . $key;
	}

	/**
	 * Returns a value.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Key without the site prefix.
	 * @return mixed The value, or an empty string if there is none.
	 */
	public static function get( int $user_id, string $key ): mixed {
		return get_user_meta( $user_id, self::key( $key ), true );
	}

	/**
	 * Sets a value, as it is: WordPress unslashes what it stores as meta (`update_metadata()`),
	 * so the value goes there slashed.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Key without the site prefix.
	 * @param mixed  $value   Value.
	 */
	public static function update( int $user_id, string $key, mixed $value ): void {
		update_user_meta( $user_id, self::key( $key ), wp_slash( $value ) );
	}

	/**
	 * Removes a value.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Key without the site prefix.
	 */
	public static function delete( int $user_id, string $key ): void {
		delete_user_meta( $user_id, self::key( $key ) );
	}
}
