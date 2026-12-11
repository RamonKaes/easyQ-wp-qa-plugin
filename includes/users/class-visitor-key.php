<?php
/**
 * Form key of visitors.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Users;

use EasyQ\Frontend\Form_Handler;
use EasyQ\Util\Cookies;

defined( 'ABSPATH' ) || exit;

/**
 * Binds the nonces of easyQ for visitors without an account to their browser.
 *
 * Core makes the nonces of every visitor with the user ID 0, the same for all of them, so
 * a nonce fetched by one browser holds in any other, and a page of another site could send
 * a form in a visitor's name and from their address. Question2Answer binds the codes of its
 * forms for visitors to the cookie `qa_key` (`qa_calc_form_security_hash()`,
 * `qa_check_form_security_code()` in `qa-include/app/users.php`). easyQ does the same through
 * the filter core offers for it, `nonce_user_logged_out` (`wp_create_nonce()`,
 * `wp_verify_nonce()`): the nonces of its actions take a random key from the cookie
 * `easyq_key` in place of the user ID.
 *
 * The cookie lasts for the browser session and holds only the random key. It is set when a
 * page shows a visitor a form they can send, never for visitors who only read, and it is
 * sent with requests of the site itself only (`SameSite=Lax`), so a form sent from another
 * site arrives without it and is refused.
 *
 * @since 1.0.0
 */
final class Visitor_Key {

	/**
	 * Cookie name.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COOKIE = 'easyq_key';

	/**
	 * Nonce action of requests of visitors to the REST API, sent as the header
	 * `X-EasyQ-Nonce` or the parameter `_easyq_nonce`.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const REST_ACTION = 'easyq_rest';

	/**
	 * Length of the key, as `QA_FORM_KEY_LENGTH` of Question2Answer.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private const LENGTH = 32;

	/**
	 * Hooks the binding into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_filter( 'nonce_user_logged_out', array( $this, 'bind' ), 10, 2 );
	}

	/**
	 * Gives the nonces of easyQ for visitors the key of the browser in place of the user ID 0.
	 *
	 * Without a key the nonce gets a value no browser has; `verify()` refuses such a request
	 * before it compares the nonce. Other actions keep what they had: nonces of other plugins
	 * stay as core makes them.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $uid    User ID of the nonce, 0 for visitors, or what another filter made of it.
	 * @param mixed $action Nonce action.
	 * @return mixed
	 */
	public function bind( mixed $uid, mixed $action ): mixed {
		// Core's registration form and the forms sent without the key keep core's binding: a key
		// given in another tab between showing and sending must not expire them (F-441).
		if ( ! is_string( $action ) || ! str_starts_with( $action, 'easyq_' ) || Registration::NONCE === $action || Form_Handler::is_unbound_action( $action ) ) {
			return $uid;
		}

		$key = self::key();

		return 'easyq_key:' . ( '' === $key ? 'none' : $key );
	}

	/**
	 * Returns the key of the browser, or an empty string without a valid one.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function key(): string {
		$key = Cookies::get( self::COOKIE );

		return self::LENGTH === strlen( $key ) && ctype_alnum( $key ) ? $key : '';
	}

	/**
	 * Gives the browser of a visitor a key, before a form they can send is shown to them.
	 *
	 * Does nothing for logged-in users, whose nonces core binds to the user and the session,
	 * and nothing when the browser has a key.
	 *
	 * @since 1.0.0
	 */
	public static function ensure(): void {
		if ( is_user_logged_in() || '' !== self::key() ) {
			return;
		}

		Cookies::set( self::COOKIE, wp_generate_password( self::LENGTH, false ), 0 );
	}

	/**
	 * Checks a nonce of easyQ: for a visitor only together with the key of the browser.
	 *
	 * A visitor without a key gets one, so that the form shown again after the refusal works.
	 *
	 * @since 1.0.0
	 *
	 * @param string $nonce  Nonce.
	 * @param string $action Nonce action.
	 * @return bool
	 */
	public static function verify( string $nonce, string $action ): bool {
		if ( ! is_user_logged_in() && '' === self::key() ) {
			self::ensure();
			return false;
		}

		return false !== wp_verify_nonce( $nonce, $action );
	}
}
