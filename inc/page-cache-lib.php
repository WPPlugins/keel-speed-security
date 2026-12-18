<?php
/**
 * Page cache: request matching shared by the plugin and the drop-in.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Also true inside advanced-cache.php.
}

// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Runs before WordPress loads; values are only compared.
if ( ! function_exists( 'keel_pc_cache_file' ) ) {

	/**
	 * Cache file for the current request, or false when it must not be cached.
	 *
	 * @param array $c Config from keel_page_cache_config().
	 * @return string|false
	 */
	function keel_pc_cache_file( $c ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return false;
		}
		if ( ! empty( $c['maintenance'] ) ) {
			return false;
		}

		// Logged-in users, password-protected posts, carts, comment authors.
		foreach ( array_keys( $_COOKIE ) as $name ) {
			foreach ( $c['cookies'] as $prefix ) {
				if ( 0 === strpos( (string) $name, $prefix ) ) {
					return false;
				}
			}
		}

		// Only the site's own host names (stops cache poisoning via Host headers).
		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) $_SERVER['HTTP_HOST'] ) : '';
		$host = preg_replace( '/:\d+$/', '', $host );
		if ( ! in_array( $host, $c['hosts'], true ) ) {
			return false;
		}

		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		$parts = explode( '?', $uri, 2 );
		$path  = rawurldecode( $parts[0] );

		// Query strings: only tracking parameters are allowed (and ignored).
		if ( isset( $parts[1] ) && '' !== $parts[1] ) {
			parse_str( $parts[1], $args );
			foreach ( array_keys( $args ) as $key ) {
				if ( in_array( $key, $c['ignore_params'], true ) || 0 === strpos( (string) $key, 'utm_' ) ) {
					unset( $args[ $key ] );
				}
			}
			if ( $args ) {
				return false;
			}
		}

		if ( strlen( $path ) > 255 || ! preg_match( '#^/[A-Za-z0-9/_\-.~]*$#', $path ) || false !== strpos( $path, '..' ) ) {
			return false;
		}
		if ( preg_match( '#\.[a-z0-9]{2,5}$#i', $path ) || preg_match( '#/(feed|embed|trackback)/?$#', $path ) ) {
			return false; // Files, sitemaps, robots.txt, feeds.
		}
		foreach ( $c['exclude'] as $prefix ) {
			if ( '' !== $prefix && 0 === strpos( $path, $prefix ) ) {
				return false;
			}
		}

		// Only the canonical form of each address (WordPress redirects the other).
		$ends_slash = '/' === substr( $path, -1 );
		if ( '/' !== $path && $ends_slash !== (bool) $c['trailing_slash'] ) {
			return false;
		}

		$https = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) $_SERVER['HTTPS'] ) )
			|| ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) )
			|| ( isset( $_SERVER['SERVER_PORT'] ) && 443 === (int) $_SERVER['SERVER_PORT'] );

		// Phones get their own copy when the theme sends them different HTML (same test as wp_is_mobile()).
		$mobile = ! empty( $c['mobile'] ) && isset( $_SERVER['HTTP_USER_AGENT'] ) && preg_match( '/Mobile|Android|Silk\/|Kindle|BlackBerry|Opera Mini|Opera Mobi/', (string) $_SERVER['HTTP_USER_AGENT'] );

		return rtrim( $c['dir'], '/' ) . '/' . $host . rtrim( $path, '/' ) . '/index' . ( $https ? '-https' : '' ) . ( $mobile ? '-mobile' : '' ) . '.html';
	}
}
// phpcs:enable
