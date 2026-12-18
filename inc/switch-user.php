<?php
/**
 * Switch to another user: see the site exactly as they do (to test a role or help someone),
 * then switch back with one click. Only for people who may edit that user.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_SWITCH_COOKIE = 'keel_switch_back';

/**
 * Signed switch-back data: original user, the user switched to, expiry.
 *
 * @param int $from Original user.
 * @param int $to User switched to.
 * @param int $until Expiry.
 * @return string
 */
function keel_switch_sign( $from, $to, $until ) {
	return hash_hmac( 'sha256', $from . '|' . $to . '|' . $until, wp_salt( 'auth' ) . 'keel-switch' );
}

/**
 * Who to switch back to, from a valid cookie for the current user.
 *
 * @return WP_User|null
 */
function keel_switch_back_user() {
	$raw = isset( $_COOKIE[ KEEL_SWITCH_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ KEEL_SWITCH_COOKIE ] ) ) : '';
	$bits = explode( '|', $raw );
	if ( 4 !== count( $bits ) ) {
		return null;
	}
	list( $from, $to, $until, $sig ) = $bits;
	if ( (int) $to !== get_current_user_id() || (int) $until < time() || ! hash_equals( keel_switch_sign( (int) $from, (int) $to, (int) $until ), $sig ) ) {
		return null;
	}
	$user = get_userdata( (int) $from );
	return $user ?: null;
}

/**
 * Whether the current user may switch to a user.
 *
 * @param int $id User ID.
 * @return bool
 */
function keel_switch_can( $id ) {
	$id = (int) $id;
	if ( ! $id || get_current_user_id() === $id || ! current_user_can( 'edit_users' ) || ! current_user_can( 'edit_user', $id ) || ! get_userdata( $id ) ) {
		return false;
	}
	// Never to a super admin from a site admin.
	return ! ( is_multisite() && is_super_admin( $id ) && ! is_super_admin() );
}

/**
 * Log in as another user.
 *
 * @param int $id User ID.
 */
function keel_switch_to( $id ) {
	$from  = get_current_user_id();
	$until = time() + 12 * HOUR_IN_SECONDS;
	$to    = get_userdata( $id );
	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( __( 'Switched to another user', 'keel-speed-security' ), $to->user_login, 'user' );
	}
	wp_clear_auth_cookie();
	wp_set_auth_cookie( $id, false, is_ssl() );
	wp_set_current_user( $id );
	setcookie( KEEL_SWITCH_COOKIE, $from . '|' . $id . '|' . $until . '|' . keel_switch_sign( $from, $id, $until ), 0, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );
	if ( COOKIEPATH !== SITECOOKIEPATH ) {
		setcookie( KEEL_SWITCH_COOKIE, $from . '|' . $id . '|' . $until . '|' . keel_switch_sign( $from, $id, $until ), 0, SITECOOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );
	}
}

/**
 * Forget the switch-back cookie.
 */
function keel_switch_forget() {
	setcookie( KEEL_SWITCH_COOKIE, '', time() - YEAR_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );
	setcookie( KEEL_SWITCH_COOKIE, '', time() - YEAR_IN_SECONDS, SITECOOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );
}

add_action(
	'admin_post_keel_switch_to',
	function () {
		$id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		check_admin_referer( 'keel_switch_to_' . $id );
		if ( ! keel_switch_can( $id ) ) {
			wp_die( esc_html__( 'You cannot switch to that user.', 'keel-speed-security' ), '', array( 'response' => 403 ) );
		}
		keel_switch_to( $id );
		$user = get_userdata( $id );
		wp_safe_redirect( user_can( $user, 'read' ) && user_can( $user, 'edit_posts' ) ? admin_url() : home_url( '/' ) );
		exit;
	}
);

add_action(
	'admin_post_keel_switch_back',
	'keel_switch_back_handler'
);
add_action(
	'admin_post_nopriv_keel_switch_back',
	'keel_switch_back_handler'
);

/**
 * Switch back to the original user.
 */
function keel_switch_back_handler() {
	check_admin_referer( 'keel_switch_back' );
	$back = keel_switch_back_user();
	if ( ! $back ) {
		keel_switch_forget();
		wp_die( esc_html__( 'The switch has expired. Log in again.', 'keel-speed-security' ), '', array( 'response' => 403, 'back_link' => true ) );
	}
	$was = wp_get_current_user()->user_login;
	wp_clear_auth_cookie();
	wp_set_auth_cookie( $back->ID, false, is_ssl() );
	wp_set_current_user( $back->ID );
	keel_switch_forget();
	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( __( 'Switched back', 'keel-speed-security' ), $was, 'user' );
	}
	wp_safe_redirect( admin_url( 'users.php' ) );
	exit;
}

// Users list: "Switch to".
add_filter(
	'user_row_actions',
	function ( $actions, $user ) {
		if ( keel_switch_can( $user->ID ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=keel_switch_to&user=' . $user->ID ), 'keel_switch_to_' . $user->ID );
			$actions['keel_switch'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Switch to', 'keel-speed-security' ) . '</a>';
		}
		return $actions;
	},
	10,
	2
);

// Toolbar: "Switch back to ..." while switched.
add_action(
	'admin_bar_menu',
	function ( $bar ) {
		$back = keel_switch_back_user();
		if ( ! $back ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'keel-switch-back',
				/* translators: %s: name */
				'title' => esc_html( sprintf( __( 'Switch back to %s', 'keel-speed-security' ), $back->display_name ) ),
				'href'  => wp_nonce_url( admin_url( 'admin-post.php?action=keel_switch_back' ), 'keel_switch_back' ),
			)
		);
	},
	1
);

// Also on the front end for roles that have no toolbar.
add_action(
	'wp_footer',
	function () {
		$back = keel_switch_back_user();
		if ( ! $back || is_admin_bar_showing() ) {
			return;
		}
		/* translators: %s: name */
		echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=keel_switch_back' ), 'keel_switch_back' ) ) . '" style="position:fixed;bottom:16px;left:16px;z-index:99999;padding:10px 14px;border-radius:8px;background:#111;color:#fff;font:600 14px/1.2 system-ui,sans-serif;text-decoration:none;box-shadow:0 4px 14px rgba(0,0,0,.3)">' . esc_html( sprintf( __( 'Switch back to %s', 'keel-speed-security' ), $back->display_name ) ) . '</a>';
	}
);

// Logging out while switched also forgets the way back.
add_action( 'wp_logout', 'keel_switch_forget' );
