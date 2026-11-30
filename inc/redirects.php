<?php
/**
 * Redirects and the "page not found" log.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_REDIRECTS = 'keel_redirects';

/**
 * Normalise a path for matching: leading slash, no trailing slash, no host.
 *
 * @param string $path Path or URL.
 * @return string
 */
function keel_redirect_path( $path ) {
	$path = trim( (string) $path );
	if ( preg_match( '#^https?://#i', $path ) ) {
		$path = (string) wp_parse_url( $path, PHP_URL_PATH ) . ( wp_parse_url( $path, PHP_URL_QUERY ) ? '?' . wp_parse_url( $path, PHP_URL_QUERY ) : '' );
	}
	$path = '/' . ltrim( $path, '/' );
	return '/' === $path ? '/' : untrailingslashit( $path );
}

/**
 * All redirects.
 *
 * @return array[] Id => { from, to, code, hits, last }.
 */
function keel_redirects() {
	$redirects = get_option( KEEL_REDIRECTS, array() );
	return is_array( $redirects ) ? $redirects : array();
}

/**
 * Add or update a redirect.
 *
 * @param string $from Source path.
 * @param string $to Target path or URL.
 * @param int    $code 301 or 302.
 * @return true|WP_Error
 */
function keel_redirect_save( $from, $to, $code = 301 ) {
	$from = keel_redirect_path( $from );
	$to   = trim( (string) $to );

	if ( '/' === $from || '' === $to ) {
		return new WP_Error( 'invalid', __( 'Enter both an old address and a new one. The homepage itself cannot be redirected.', 'keel-speed-security' ) );
	}
	if ( ! preg_match( '#^https?://#i', $to ) ) {
		$to = keel_redirect_path( $to );
	}
	if ( keel_redirect_path( $to ) === $from ) {
		return new WP_Error( 'loop', __( 'A page cannot redirect to itself.', 'keel-speed-security' ) );
	}

	$redirects          = keel_redirects();
	$redirects[ $from ] = array(
		'from' => $from,
		'to'   => esc_url_raw( $to ) ?: $to,
		'code' => 302 === (int) $code ? 302 : 301,
		'hits' => (int) ( $redirects[ $from ]['hits'] ?? 0 ),
		'last' => (int) ( $redirects[ $from ]['last'] ?? 0 ),
	);
	update_option( KEEL_REDIRECTS, $redirects, true );

	// The missing page is handled now.
	global $wpdb;
	$wpdb->delete( keel_table( '404' ), array( 'path' => $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	do_action( 'keel_redirects_changed' );
	return true;
}

function keel_redirect_delete( $from ) {
	$redirects = keel_redirects();
	unset( $redirects[ keel_redirect_path( $from ) ] );
	update_option( KEEL_REDIRECTS, $redirects, true );
	do_action( 'keel_redirects_changed' );
}

/**
 * Find the redirect for a path (exact first, then "/prefix/*" wildcards).
 *
 * @param string $path Request path.
 * @return array|null
 */
function keel_redirect_match( $path ) {
	$redirects = keel_redirects();

	if ( isset( $redirects[ $path ] ) ) {
		return $redirects[ $path ];
	}

	foreach ( $redirects as $from => $redirect ) {
		if ( '*' !== substr( $from, -1 ) ) {
			continue;
		}
		// "/blog/*" matches "/blog" and "/blog/anything", but not "/blogger".
		$base = rtrim( substr( $from, 0, -1 ), '/' );
		if ( $path !== $base && 0 !== strpos( $path, $base . '/' ) ) {
			continue;
		}
		// Carry the rest of the path over when the target also ends in *.
		if ( '*' === substr( $redirect['to'], -1 ) ) {
			$rest           = substr( $path, strlen( $base ) );
			$redirect['to'] = rtrim( substr( $redirect['to'], 0, -1 ), '/' ) . $rest;
		}
		return $redirect;
	}

	return null;
}

if ( keel_setting( 'redirects_enabled' ) ) {
	add_action(
		'template_redirect',
		function () {
			if ( is_admin() || ! keel_redirects() ) {
				return;
			}

			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
			$path = keel_redirect_path( '' !== $base && 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path );

			$redirect = keel_redirect_match( rawurldecode( $path ) );
			if ( ! $redirect ) {
				return;
			}

			// Count the hit (cheap: only on redirects).
			$redirects = keel_redirects();
			if ( isset( $redirects[ $redirect['from'] ] ) ) {
				$redirects[ $redirect['from'] ]['hits']++;
				$redirects[ $redirect['from'] ]['last'] = time();
				update_option( KEEL_REDIRECTS, $redirects, true );
			}

			$to = preg_match( '#^https?://#i', $redirect['to'] ) ? $redirect['to'] : home_url( $redirect['to'] );
			wp_redirect( $to, (int) $redirect['code'], 'Keel' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admins may redirect to other sites.
			exit;
		},
		-10
	);
}

// 404 log.

if ( keel_setting( 'log_404' ) ) {
	add_action(
		'template_redirect',
		function () {
			if ( ! is_404() ) {
				return;
			}

			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$path = keel_redirect_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) );

			if ( strlen( $path ) > 200 || ( function_exists( 'keel_firewall_is_suspicious' ) && keel_firewall_is_suspicious( $path ) ) ) {
				return;
			}

			$referer = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 500 ) : '';
			$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
			$full    = substr( esc_url_raw( home_url( $uri ) ), 0, 500 );

			// Bots can request thousands of made-up addresses: trim now and then, not only daily.
			if ( 1 === wp_rand( 1, 200 ) && function_exists( 'keel_404_trim' ) ) {
				keel_404_trim();
			}

			// One row per address; repeated visits bump the counter and the list of pages they came from.
			global $wpdb;
			$table = keel_table( '404' );
			$now   = time();
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT referer, sources, last_seen FROM %i WHERE path = %s', $table, $path ) );
			$sources = $row && function_exists( 'keel_404_sources' ) ? keel_404_sources( $row ) : array();
			$known   = $sources[ $referer ] ?? array( 0, 0 );
			$sources[ $referer ] = array( (int) $known[0] + 1, $now );
			if ( count( $sources ) > 20 ) {
				// Drop the least visited, oldest first, but keep the one just seen.
				uasort( $sources, function ( $a, $b ) { return ( (int) $b[0] <=> (int) $a[0] ) ?: ( (int) $b[1] <=> (int) $a[1] ); } );
				$keep = array_slice( $sources, 0, 20, true );
				if ( ! isset( $keep[ $referer ] ) ) {
					array_pop( $keep );
					$keep[ $referer ] = $sources[ $referer ];
				}
				$sources = $keep;
			}
			$wpdb->query(
				$wpdb->prepare( "INSERT INTO %i (path, hits, last_seen, referer, sources, last_url, last_agent) VALUES (%s, 1, %d, %s, %s, %s, %s)
					ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referer = IF(VALUES(referer) = '', referer, VALUES(referer)), sources = VALUES(sources), last_url = VALUES(last_url), last_agent = VALUES(last_agent)", $table, $path, $now, substr( $referer, 0, 255 ), (string) wp_json_encode( $sources, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $full, $agent )
			);
			// phpcs:enable
		},
		5
	);
}

// Admin actions.

add_action(
	'admin_post_keel_redirect_add',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_redirect_add' );

		$result = keel_redirect_save(
			isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '',
			isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '',
			isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301
		);

		$args = is_wp_error( $result ) ? array( 'notice' => 'redirect_error', 'msg' => rawurlencode( $result->get_error_message() ) ) : array( 'notice' => 'redirect_saved' );
		wp_safe_redirect( keel_admin_url( 'tools', 'redirects', $args ) );
		exit;
	}
);

add_action(
	'admin_post_keel_redirect_delete',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_redirect_delete' );
		keel_redirect_delete( isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '' );
		wp_safe_redirect( keel_admin_url( 'tools', 'redirects', array( 'notice' => 'redirect_deleted' ) ) );
		exit;
	}
);

add_action(
	'admin_post_keel_404_clear',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_404_clear' );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', keel_table( '404' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_safe_redirect( keel_admin_url( 'tools', 'redirects', array( 'notice' => '404_cleared' ) ) );
		exit;
	}
);

