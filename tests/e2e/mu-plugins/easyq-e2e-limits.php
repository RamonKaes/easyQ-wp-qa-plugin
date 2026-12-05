<?php
/**
 * Plugin Name: easyQ end-to-end test limits
 * Description: Raises the easyQ rate limits on the end-to-end test site, where one administrator creates all test content, and turns a request right to left on demand. Loaded by wp-env for the tests environment only.
 *
 * @package easyQ
 */

// The PHP integration tests run on the same site and test the limits themselves.
if ( function_exists( 'tests_add_filter' ) ) {
	return;
}

add_filter( 'option_easyq_settings_spam', 'easyq_e2e_raise_limits' );
add_filter( 'easyq_default_settings', 'easyq_e2e_raise_default_limits' );

/**
 * Raises the limits while the spam settings were never saved: core does not filter a missing option.
 *
 * @param array<string, array<string, mixed>> $defaults Default values of all settings.
 * @return array<string, array<string, mixed>>
 */
function easyq_e2e_raise_default_limits( $defaults ) {
	$defaults['spam'] = easyq_e2e_raise_limits( $defaults['spam'] );

	return $defaults;
}

/**
 * Raises every rate limit of the spam settings.
 *
 * @param mixed $settings Spam settings.
 * @return mixed
 */
function easyq_e2e_raise_limits( $settings ) {
	if ( ! is_array( $settings ) ) {
		return $settings;
	}

	foreach ( array_keys( $settings ) as $key ) {
		if ( is_string( $key ) && str_starts_with( $key, 'max_rate_' ) ) {
			$settings[ $key ] = 1000;
		}
	}

	return $settings;
}

// Before init, where core registers the styles of its blocks and picks their files for the direction.
add_action( 'after_setup_theme', 'easyq_e2e_right_to_left', 0 );

/**
 * Turns the site right to left for a request with `easyq_e2e_rtl`, as a language pack of a
 * right-to-left language does (`WP_Locale::$text_direction`), without installing one.
 */
function easyq_e2e_right_to_left() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A switch of the test site, no action.
	if ( isset( $_GET['easyq_e2e_rtl'] ) ) {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
		// The styles took the direction when they were set up (`wp_default_styles()`).
		wp_styles()->text_direction = 'rtl';
	}
}
