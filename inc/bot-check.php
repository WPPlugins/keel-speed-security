<?php
/**
 * Bot check on the WordPress login, lost password and registration forms.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function keel_turnstile_active() {
	return false;
}

if ( ! keel_setting( 'honeypot_enabled' ) && ! keel_turnstile_active() ) {
	return;
}

/**
 * Whether this is a form submission on the WordPress login screen.
 *
 * @return bool
 */
function keel_botcheck_applies() {
	return 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' )
		&& isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

// Form fields.

function keel_botcheck_fields() {
	if ( keel_setting( 'honeypot_enabled' ) ) {
		$time = time();
		printf(
			'<p class="keel-hp" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"><label for="keel_website">%1$s</label><input type="text" name="keel_website" id="keel_website" value="" tabindex="-1" autocomplete="off"></p><input type="hidden" name="keel_ts" value="%2$s">',
			esc_html__( 'Leave this field empty', 'keel-speed-security' ),
			esc_attr( $time . '.' . hash_hmac( 'sha256', (string) $time, wp_salt( 'nonce' ) ) )
		);
	}

}
add_action( 'login_form', 'keel_botcheck_fields' );
add_action( 'lostpassword_form', 'keel_botcheck_fields' );
add_action( 'register_form', 'keel_botcheck_fields' );


// Verification.

/**
 * Check the submitted form.
 *
 * @return string Error message, or '' when it passed.
 */
function keel_botcheck_error() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- login forms have no nonce; this is the check.
	if ( keel_setting( 'honeypot_enabled' ) ) {
		if ( ! empty( $_POST['keel_website'] ) ) {
			return __( 'Your submission looked automated. Please try again.', 'keel-speed-security' );
		}

		$stamp = isset( $_POST['keel_ts'] ) ? sanitize_text_field( wp_unslash( $_POST['keel_ts'] ) ) : '';
		$parts = explode( '.', $stamp, 2 );
		$time  = (int) $parts[0];
		$valid = 2 === count( $parts ) && hash_equals( hash_hmac( 'sha256', (string) $time, wp_salt( 'nonce' ) ), $parts[1] );

		if ( ! $valid || time() - $time < 2 ) {
			return __( 'Please wait a moment and submit the form again.', 'keel-speed-security' );
		}
	}

	// phpcs:enable

	return '';
}

// Login.
add_filter(
	'authenticate',
	function ( $user ) {
		if ( ! keel_botcheck_applies() || empty( $_POST['log'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $user;
		}
		$error = keel_botcheck_error();
		if ( $error ) {
			keel_security_log( 'botcheck', __( 'Login form bot check failed', 'keel-speed-security' ) );
			remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
			remove_filter( 'authenticate', 'wp_authenticate_email_password', 20 );
			return new WP_Error( 'keel_botcheck', $error );
		}
		return $user;
	},
	5
);

// Lost password.
add_action(
	'lostpassword_post',
	function ( $errors ) {
		if ( keel_botcheck_applies() ) {
			$error = keel_botcheck_error();
			if ( $error ) {
				$errors->add( 'keel_botcheck', $error );
			}
		}
	}
);

// Registration.
add_filter(
	'registration_errors',
	function ( $errors ) {
		if ( keel_botcheck_applies() ) {
			$error = keel_botcheck_error();
			if ( $error ) {
				$errors->add( 'keel_botcheck', $error );
			}
		}
		return $errors;
	}
);
