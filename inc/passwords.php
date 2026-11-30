<?php
/**
 * Password rules: minimum length and leaked-password check.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many times a password appears in known breaches (0 = not found or unknown).
 *
 * @param string $password Plain password.
 * @return int
 */
function keel_password_pwned_count( $password ) {
	$hash   = strtoupper( sha1( $password ) );
	$prefix = substr( $hash, 0, 5 );
	$suffix = substr( $hash, 5 );

	$response = wp_remote_get(
		'https://api.pwnedpasswords.com/range/' . $prefix,
		array(
			'timeout' => 5,
			'headers' => array( 'Add-Padding' => 'true' ),
		)
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return 0;
	}

	foreach ( preg_split( '/\r\n|\r|\n/', wp_remote_retrieve_body( $response ) ) as $line ) {
		$parts = explode( ':', trim( $line ) );
		if ( 2 === count( $parts ) && hash_equals( $suffix, strtoupper( $parts[0] ) ) ) {
			return (int) $parts[1]; // Padding entries have a count of 0.
		}
	}

	return 0;
}

/**
 * Whether the password policy covers a user (empty role list = everyone).
 *
 * @param WP_User|object|null $user User.
 * @return bool
 */
function keel_password_policy_applies( $user ) {
	$roles = (array) keel_setting( 'password_policy_roles' );
	if ( ! $roles || ! $user || empty( $user->ID ) ) {
		return true; // New users and "everyone".
	}
	$account = get_userdata( (int) $user->ID );
	return ! $account || (bool) array_intersect( $roles, (array) $account->roles );
}

/**
 * Problems with a new password, as error messages.
 *
 * @param string              $password Plain password.
 * @param WP_User|object|null $user Whose password it is (for the personal-info and history checks).
 * @return string[]
 */
function keel_password_problems( $password, $user = null ) {
	$problems = array();
	if ( ! keel_password_policy_applies( $user ) ) {
		return $problems;
	}
	$min = (int) keel_setting( 'password_min_length' );

	if ( $min && mb_strlen( $password ) < $min ) {
		/* translators: %d: characters */
		$problems[] = sprintf( __( 'Passwords must be at least %d characters long.', 'keel-speed-security' ), $min );
	}

	// Character kinds.
	$kinds   = array(
		'upper'  => array( '/[A-Z]/', __( 'a capital letter', 'keel-speed-security' ) ),
		'lower'  => array( '/[a-z]/', __( 'a small letter', 'keel-speed-security' ) ),
		'number' => array( '/[0-9]/', __( 'a number', 'keel-speed-security' ) ),
		'symbol' => array( '/[^A-Za-z0-9]/', __( 'a symbol such as ! ? # or a space', 'keel-speed-security' ) ),
	);
	$missing = array();
	foreach ( (array) keel_setting( 'password_require' ) as $kind ) {
		if ( isset( $kinds[ $kind ] ) && ! preg_match( $kinds[ $kind ][0], $password ) ) {
			$missing[] = $kinds[ $kind ][1];
		}
	}
	if ( $missing ) {
		/* translators: %s: list */
		$problems[] = sprintf( __( 'The password needs %s.', 'keel-speed-security' ), implode( ', ', $missing ) );
	}

	// Personal details.
	if ( keel_setting( 'password_no_personal' ) && $user ) {
		$lower = strtolower( $password );
		$email = (string) ( $user->user_email ?? '' );
		foreach ( array( $user->user_login ?? '', strstr( $email, '@', true ), $user->first_name ?? '', $user->last_name ?? '', $user->display_name ?? '' ) as $word ) {
			$word = strtolower( trim( (string) $word ) );
			if ( strlen( $word ) >= 4 && false !== strpos( $lower, $word ) ) {
				$problems[] = __( 'The password must not contain your name, username or email.', 'keel-speed-security' );
				break;
			}
		}
	}


	if ( ! $problems && keel_setting( 'password_block_pwned' ) ) {
		$count = keel_password_pwned_count( $password );
		if ( $count ) {
			$problems[] = sprintf(
				/* translators: %s: number */
				__( 'This password has appeared in %s data breaches and is used by attackers. Choose a different one.', 'keel-speed-security' ),
				number_format_i18n( $count )
			);
		}
	}

	return $problems;
}

// Profile, edit user, add new user.
add_action(
	'user_profile_update_errors',
	function ( $errors, $update, $user ) {
		// edit_user() puts the new plain password here.
		$pass = isset( $user->user_pass ) ? (string) $user->user_pass : '';
		if ( '' === $pass || $errors->has_errors() ) {
			return;
		}
		foreach ( keel_password_problems( $pass, $user ) as $problem ) {
			$errors->add( 'keel_password', '<strong>' . esc_html__( 'Password:', 'keel-speed-security' ) . '</strong> ' . esc_html( $problem ) );
		}
	},
	5,
	3
);

// Reset password screen: core's form has no nonce, so Keel adds one.
add_action(
	'resetpass_form',
	function () {
		wp_nonce_field( 'keel_resetpass', 'keel_resetpass_nonce' );
	}
);

add_action(
	'validate_password_reset',
	function ( $errors, $user ) {
		if ( ! isset( $_POST['keel_resetpass_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['keel_resetpass_nonce'] ) ), 'keel_resetpass' ) ) {
			return;
		}
		// Passwords are checked exactly as typed.
		$pass = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $pass || ! $user instanceof WP_User ) {
			return;
		}
		foreach ( keel_password_problems( $pass, $user ) as $problem ) {
			$errors->add( 'keel_password', esc_html( $problem ) );
		}
	},
	10,
	2
);

