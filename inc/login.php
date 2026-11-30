<?php
/**
 * Login page: custom login URL and branding.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return bool
 */
function keel_custom_login_active() {
	if ( defined( 'KEEL_DISABLE_CUSTOM_LOGIN' ) && KEEL_DISABLE_CUSTOM_LOGIN ) {
		return false;
	}
	if ( is_multisite() ) {
		return false; // Network sign-up flows are not covered.
	}
	return keel_setting( 'custom_login_enabled' ) && keel_setting( 'custom_login_slug' );
}

/**
 * Public login URL (custom or default).
 *
 * @return string
 */
function keel_login_url() {
	return keel_custom_login_active()
		? home_url( '/' . keel_setting( 'custom_login_slug' ) . '/' )
		: site_url( 'wp-login.php' );
}

/**
 * Request path without query string or trailing slash.
 *
 * @return string
 */
function keel_request_path() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
}

/**
 * Rewrite any wp-login.php URL to the custom login URL.
 *
 * @param string $url URL.
 * @return string
 */
function keel_login_filter_url( $url ) {
	if ( ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) ) {
		return $url;
	}

	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	$new   = keel_login_url();

	return $query ? $new . '?' . $query : $new;
}

/**
 * Send visitors to the 404 page.
 */
function keel_login_not_found() {
	// Logged, and counted towards the wrong-password lockout.
	if ( function_exists( 'keel_firewall_hidden_login' ) ) {
		keel_firewall_hidden_login();
	}

	nocache_headers();
	wp_safe_redirect( home_url( '/404/' ), 302 );
	exit;
}

/**
 * Serve the login screen on the custom URL, block the default ones.
 */
function keel_login_route() {
	global $pagenow;

	$path       = keel_request_path();
	$login_path = untrailingslashit( (string) wp_parse_url( keel_login_url(), PHP_URL_PATH ) );

	// 1.
	if ( $path === $login_path ) {
		global $error, $errors, $interim_login, $action, $user_login, $user, $redirect_to;

		define( 'KEEL_LOGIN_SERVING', true );
		$pagenow = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_SERVER['PHP_SELF'] = '/wp-login.php';

		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	// 2.
	if ( 'wp-login.php' === $pagenow && ! defined( 'KEEL_LOGIN_SERVING' ) ) {
		keel_login_not_found();
	}

	// 3.
	if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && ! in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php' ), true ) ) {
		keel_login_not_found();
	}
}

if ( keel_custom_login_active() ) {
	add_action( 'wp_loaded', 'keel_login_route', 1 );

	add_filter( 'site_url', 'keel_login_filter_url', 10, 1 );
	add_filter( 'network_site_url', 'keel_login_filter_url', 10, 1 );
	add_filter( 'wp_redirect', 'keel_login_filter_url', 10, 1 );
	add_filter( 'login_url', 'keel_login_filter_url', 10, 1 );
	add_filter( 'logout_url', 'keel_login_filter_url', 10, 1 );
	add_filter( 'lostpassword_url', 'keel_login_filter_url', 10, 1 );
	add_filter( 'register_url', 'keel_login_filter_url', 10, 1 );

	// /login, /admin and /dashboard would otherwise redirect to the login page.
	remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

	// Password reset e-mails.
	add_filter(
		'retrieve_password_notification_email',
		function ( $email ) {
			$email['message'] = str_replace( network_site_url( 'wp-login.php' ), keel_login_url(), $email['message'] );
			return $email;
		}
	);
}

// Branding.

if ( keel_setting( 'login_branding' ) ) {
	add_filter(
		'login_headerurl',
		function () {
			return home_url( '/' );
		}
	);

	add_filter(
		'login_headertext',
		function () {
			return get_bloginfo( 'name' );
		}
	);

	add_action(
		'login_enqueue_scripts',
		function () {
			$logo = keel_option( 'logo' );
			$url  = $logo ? keel_image_url( $logo, 'medium' ) : '';
			wp_enqueue_style( 'keel-login', KEEL_URI . '/assets/css/login.css', array( 'login' ), KEEL_VERSION );
			wp_add_inline_style(
				'keel-login',
				$url
					? '.login h1 a{background-image:url("' . esc_url( $url ) . '");background-size:contain;background-position:center;width:100%;max-width:260px;height:90px}'
					: '.login h1 a{background:none;text-indent:0;width:auto;height:auto;font-size:24px;font-weight:600;color:#111827}'
			);
		}
	);
}
