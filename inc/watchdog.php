<?php
/**
 * Watchdog: PHP fatal errors and failing emails.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// PHP fatal errors.

if ( keel_setting( 'fatal_alerts' ) ) {
	register_shutdown_function( 'keel_watchdog_shutdown' );
}

/**
 * After every request: was it killed by a fatal error?
 */
function keel_watchdog_shutdown() {
	$error = error_get_last();
	if ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
		return;
	}
	try {
		$file = str_replace( wp_normalize_path( keel_wp_dir() ), '', wp_normalize_path( (string) $error['file'] ) );
		$key  = 'keel_fatal_' . md5( $file . ':' . $error['line'] );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );

		$message = substr( wp_strip_all_tags( (string) $error['message'] ), 0, 1500 );
		$where   = $file . ':' . (int) $error['line'];
		$url     = isset( $_SERVER['REQUEST_URI'] ) ? home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : home_url( '/' );
		$part    = preg_match( '#wp-content/(plugins|themes)/([^/]+)/#', $file, $m ) ? $m[1] . '/' . $m[2] : '';

		/* translators: %s: file and line */
		keel_security_log( 'php_fatal', sprintf( __( 'PHP error in %s', 'keel-speed-security' ), $where ), '', array( 'message' => $message, 'url' => $url ) );

		if ( function_exists( 'keel_telemetry_alert' ) ) {
			/* translators: %s: plugin or theme folder */
			keel_telemetry_alert( 'php_fatal', 'warning', $part ? sprintf( __( 'PHP error in %s', 'keel-speed-security' ), $part ) : __( 'PHP error', 'keel-speed-security' ), array( 'file' => $where, 'message' => $message, 'url' => $url ) );
		}

		$to = function_exists( 'keel_admin_emails' ) ? keel_admin_emails() : array( get_option( 'admin_email' ) );
		wp_mail(
			$to,
			/* translators: %s: site name */
			sprintf( __( '[%s] A page crashed with a PHP error', 'keel-speed-security' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			sprintf(
				"%s\n\n%s\n%s: %s\n%s: %s\n\n%s",
				__( 'A visitor or a background task hit a fatal PHP error. The page did not load for them.', 'keel-speed-security' ),
				$message,
				__( 'File', 'keel-speed-security' ),
				$where,
				__( 'Address', 'keel-speed-security' ),
				$url,
				$part ? sprintf( /* translators: %s: plugin or theme */ __( 'It comes from %s. Updating it, or switching it off, usually fixes this. The same error is reported at most once an hour.', 'keel-speed-security' ), $part ) : __( 'The same error is reported at most once an hour.', 'keel-speed-security' )
			)
		);
	} catch ( \Throwable $e ) {
		return; // Never make a crash worse.
	}
}

// Failing emails.

