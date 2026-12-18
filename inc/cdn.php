<?php
/**
 * CDN: static files from wp-content and wp-includes are served from the CDN address.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The CDN origin (scheme + host, no slash), or '' when off or invalid.
 *
 * @param string|null $url Address to read instead of the saved one.
 * @return string
 */
function keel_cdn_origin( $url = null ) {
	if ( null === $url ) {
		if ( ! keel_setting( 'cdn_enabled' ) ) {
			return '';
		}
		$url = (string) keel_setting( 'cdn_url' );
	}
	$url  = trim( (string) $url );
	$url  = preg_match( '#^https?://#i', $url ) ? $url : ( '' !== $url ? 'https://' . $url : '' );
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( '' === $host || strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
		return '';
	}
	$port = wp_parse_url( $url, PHP_URL_PORT );
	return strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) . '://' . strtolower( $host ) . ( $port ? ':' . (int) $port : '' );
}

/**
 * Point static file addresses in a page at the CDN.
 *
 * @param string $html Page.
 * @return string
 */
function keel_cdn_rewrite( $html ) {
	$cdn = keel_cdn_origin();
	if ( '' === $cdn || false === stripos( $html, '</html>' ) ) {
		return $html;
	}
	$types = array_filter(
		array_map(
			function ( $type ) {
				return preg_quote( $type, '~' );
			},
			preg_split( '/[\s,]+/', strtolower( (string) keel_setting( 'cdn_types' ) ) )
		)
	);
	if ( ! $types ) {
		return $html;
	}
	$skip = array_filter( preg_split( '/\s+/', (string) keel_setting( 'cdn_exclude' ) ) );
	$home = wp_parse_url( home_url( '/' ) );
	$host = preg_quote( (string) $home['host'], '~' );
	$base = preg_quote( untrailingslashit( (string) ( $home['path'] ?? '' ) ), '~' );
	// Absolute (http, https, //) or root-relative addresses of this site, inside quotes, srcset lists or url().
	$pattern = '~(?<=["\'\s,(=])((?:https?:)?//(?:www\.)?' . $host . ')?(' . $base . '/(?:wp-content|wp-includes)/[^"\'\s)?#,]+\.(?:' . implode( '|', $types ) . '))(?=[?"\'\s),#])~i';
	try {
		$out = preg_replace_callback(
			$pattern,
			function ( $m ) use ( $cdn, $skip ) {
				foreach ( $skip as $part ) {
					if ( false !== stripos( $m[2], $part ) ) {
						return $m[0];
					}
				}
				return $cdn . $m[2];
			},
			$html
		);
	} catch ( \Throwable $e ) {
		return $html;
	}
	return is_string( $out ) ? $out : $html;
}

add_action(
	'template_redirect',
	function () {
		if ( '' === keel_cdn_origin() || is_admin() || is_feed() || is_robots() || is_customize_preview() || wp_doing_ajax() || wp_is_json_request() || isset( $_GET['keel_nooptimize'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		// After lazy loading, boost and minify (they read local paths), before the page is cached.
		add_filter( 'wp_template_enhancement_output_buffer', 'keel_cdn_rewrite', 40 );
	},
	1000
);

// Connect to the CDN early.
add_filter(
	'wp_resource_hints',
	function ( $urls, $type ) {
		$cdn = keel_cdn_origin();
		if ( 'preconnect' === $type && '' !== $cdn && ! is_admin() ) {
			$urls[] = array( 'href' => $cdn, 'crossorigin' );
		}
		return $urls;
	},
	10,
	2
);

/**
 * Check that the CDN serves this site's files: fetch one known file from both.
 *
 * @param string $cdn CDN origin.
 * @return true|WP_Error
 */
function keel_cdn_test( $cdn ) {
	if ( '' === $cdn ) {
		return new WP_Error( 'keel_cdn_off', __( 'Enter the CDN address first.', 'keel-speed-security' ) );
	}
	$path  = (string) wp_parse_url( includes_url( 'js/wp-embed.min.js' ), PHP_URL_PATH );
	$local = wp_remote_get( home_url( $path ), array( 'timeout' => 10, 'sslverify' => false ) );
	$far   = wp_remote_get( $cdn . $path, array( 'timeout' => 15 ) );
	if ( is_wp_error( $far ) ) {
		/* translators: %s: error */
		return new WP_Error( 'keel_cdn_down', sprintf( __( 'The CDN address did not answer: %s', 'keel-speed-security' ), $far->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $far );
	if ( 200 !== $code ) {
		/* translators: %d: HTTP status */
		return new WP_Error( 'keel_cdn_status', sprintf( __( 'The CDN answered with status %d for a file this site has. Check that the pull zone points at this site.', 'keel-speed-security' ), $code ) );
	}
	if ( ! is_wp_error( $local ) && 200 === (int) wp_remote_retrieve_response_code( $local ) && ! keel_cdn_same_file( (string) wp_remote_retrieve_body( $local ), (string) wp_remote_retrieve_body( $far ) ) ) {
		return new WP_Error( 'keel_cdn_other', __( 'The CDN sent a different file than this site has. It may point at another site.', 'keel-speed-security' ) );
	}
	return true;
}

/**
 * Whether the CDN's copy is the site's file. CDNs that minify or optimize change the bytes,
 * so the same code with other spacing, or a size close to the original, counts.
 *
 * @param string $local The site's file.
 * @param string $far The CDN's copy.
 * @return bool
 */
function keel_cdn_same_file( $local, $far ) {
	if ( $local === $far ) {
		return true;
	}
	$squash = function ( $code ) {
		return (string) preg_replace( '/\s+|;(?=\s*[}\)])/', '', (string) preg_replace( '#/\*.*?\*/#s', '', $code ) );
	};
	if ( $squash( $local ) === $squash( $far ) ) {
		return true;
	}
	$a = strlen( $local );
	$b = strlen( $far );
	return $a > 0 && $b >= 0.5 * $a && $b <= 1.2 * $a && false === stripos( substr( $far, 0, 300 ), '<html' );
}

// Never leave the CDN on with an address that doesn't serve this site's files.
add_action(
	'update_option_' . KEEL_SETTINGS_OPTION,
	function ( $old, $new ) {
		$old = is_array( $old ) ? $old : array();
		$new = is_array( $new ) ? $new : array();
		if ( empty( $new['cdn_enabled'] ) || ( ! empty( $old['cdn_enabled'] ) && ( $old['cdn_url'] ?? '' ) === ( $new['cdn_url'] ?? '' ) ) ) {
			return;
		}
		$test = keel_cdn_test( keel_cdn_origin( (string) ( $new['cdn_url'] ?? '' ) ) );
		if ( true === $test ) {
			update_option( 'keel_cdn_status', array( 'ok' => 1, 'time' => time() ), false );
			return;
		}
		update_option( 'keel_cdn_status', array( 'ok' => 0, 'time' => time(), 'error' => $test->get_error_message() ), false );
		$new['cdn_enabled'] = 0;
		update_option( KEEL_SETTINGS_OPTION, $new );
	},
	20,
	2
);

/**
 * Settings panel: the result of the last check.
 */
function keel_panel_cdn() {
	$status = (array) get_option( 'keel_cdn_status', array() );
	if ( ! $status ) {
		return;
	}
	if ( ! empty( $status['ok'] ) ) {
		/* translators: %s: date */
		keel_admin_notice( 'ok', sprintf( __( 'The CDN served this site\'s files when checked on %s.', 'keel-speed-security' ), wp_date( 'j M Y, H:i', (int) $status['time'] ) ) );
	} else {
		/* translators: %s: reason */
		keel_admin_notice( 'bad', sprintf( __( 'The CDN was not switched on: %s', 'keel-speed-security' ), (string) ( $status['error'] ?? '' ) ) );
	}
}
