<?php
/**
 * Server rules (.htaccess) and the plugin/theme install lock.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_RULES_MARKER = 'Keel Security';

// Lock installs/updates from wp-admin.
if ( keel_setting( 'lock_installs' ) && ! defined( 'DISALLOW_FILE_MODS' ) ) {
	define( 'DISALLOW_FILE_MODS', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant.
}

/**
 * 'apache', 'litespeed', 'nginx' or 'other'.
 *
 * @return string
 */
function keel_server_type() {
	$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
	foreach ( array( 'litespeed', 'apache', 'nginx' ) as $type ) {
		if ( false !== strpos( $software, $type ) ) {
			return $type;
		}
	}
	return 'other';
}




/**
 * Write (or remove) the rules in both .htaccess files.
 *
 * @return array { root: bool|null.
 */
function keel_apply_server_rules() {
	$result = array( 'root' => null, 'uploads' => null );

	return $result;
}


// Browser cache + compression.

const KEEL_BROWSER_CACHE_MARKER = 'Keel Browser Cache';

/**
 * Htaccess rules for browser caching and compression.
 *
 * @return string[]
 */
function keel_browser_cache_rules() {
	if ( ! keel_setting( 'browser_cache_enabled' ) ) {
		return array();
	}

	return array(
		'# Compression: Brotli where available, gzip otherwise.',
		'<IfModule mod_brotli.c>',
		'  AddOutputFilterByType BROTLI_COMPRESS text/html text/plain text/css text/xml text/javascript application/javascript application/json application/xml application/rss+xml image/svg+xml font/ttf font/otf',
		'</IfModule>',
		'<IfModule mod_deflate.c>',
		'  AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml text/javascript application/javascript application/json application/xml application/rss+xml image/svg+xml font/ttf font/otf',
		'</IfModule>',
		'# Browser cache: long for versioned assets, none for HTML.',
		'<IfModule mod_expires.c>',
		'  ExpiresActive On',
		'  ExpiresDefault "access plus 1 month"',
		'  ExpiresByType text/html "access plus 0 seconds"',
		'  ExpiresByType application/json "access plus 0 seconds"',
		'  ExpiresByType application/xml "access plus 0 seconds"',
		'  ExpiresByType text/xml "access plus 0 seconds"',
		'  ExpiresByType text/css "access plus 1 year"',
		'  ExpiresByType application/javascript "access plus 1 year"',
		'  ExpiresByType text/javascript "access plus 1 year"',
		'  ExpiresByType image/webp "access plus 1 year"',
		'  ExpiresByType image/avif "access plus 1 year"',
		'  ExpiresByType image/jpeg "access plus 1 year"',
		'  ExpiresByType image/png "access plus 1 year"',
		'  ExpiresByType image/gif "access plus 1 year"',
		'  ExpiresByType image/svg+xml "access plus 1 year"',
		'  ExpiresByType image/x-icon "access plus 1 year"',
		'  ExpiresByType font/woff2 "access plus 1 year"',
		'  ExpiresByType font/woff "access plus 1 year"',
		'  ExpiresByType video/mp4 "access plus 1 year"',
		'  ExpiresByType application/pdf "access plus 1 month"',
		'</IfModule>',
		'<IfModule mod_headers.c>',
		'  <FilesMatch "\.(css|js|webp|avif|jpe?g|png|gif|svg|ico|woff2?|mp4)$">',
		'    Header set Cache-Control "public, max-age=31536000, immutable"',
		'  </FilesMatch>',
		'  Header unset ETag',
		'</IfModule>',
		'FileETag None',
	);
}

/**
 * Nginx equivalent.
 *
 * @return string
 */
function keel_browser_cache_nginx() {
	return implode(
		"\n",
		array(
			'gzip on;',
			'gzip_vary on;',
			'gzip_types text/plain text/css text/xml text/javascript application/javascript application/json application/xml image/svg+xml;',
			'location ~* \.(css|js|webp|avif|jpe?g|png|gif|svg|ico|woff2?|mp4)$ {',
			'    expires 1y;',
			'    add_header Cache-Control "public, max-age=31536000, immutable";',
			'    access_log off;',
			'}',
		)
	);
}

/**
 * Write or remove the browser cache rules.
 *
 * @return bool|null True written, false failed, null not Apache/LiteSpeed.
 */
function keel_apply_browser_cache_rules() {
	if ( ! in_array( keel_server_type(), array( 'apache', 'litespeed' ), true ) ) {
		return null;
	}

	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';

	$file  = get_home_path() . '.htaccess';
	$rules = keel_browser_cache_rules();
	$has   = file_exists( $file ) && false !== strpos( (string) keel_read_file( $file ), '# BEGIN ' . KEEL_BROWSER_CACHE_MARKER );

	if ( ! $rules && ! $has ) {
		return null;
	}

	$ok = insert_with_markers( $file, KEEL_BROWSER_CACHE_MARKER, $rules );
	update_option( 'keel_browser_cache_result', array( 'ok' => $ok, 'time' => time() ), false );
	return $ok;
}

add_action(
	'update_option_' . KEEL_SETTINGS_OPTION,
	function ( $old, $new ) {
		if ( ( $old['browser_cache_enabled'] ?? null ) !== ( $new['browser_cache_enabled'] ?? null ) ) {
			keel_apply_browser_cache_rules();
		}
	},
	20,
	2
);

// Once a day: put the rules back if something rewrote .htaccess without them.
add_action(
	'admin_init',
	function () {
		if ( ! keel_setting( 'browser_cache_enabled' ) || get_transient( 'keel_browser_cache_heal' ) || ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		set_transient( 'keel_browser_cache_heal', 1, DAY_IN_SECONDS );
		$file = ( function_exists( 'get_home_path' ) ? get_home_path() : ABSPATH ) . '.htaccess';
		if ( ! file_exists( $file ) || false === strpos( (string) keel_read_file( $file ), '# BEGIN ' . KEEL_BROWSER_CACHE_MARKER ) ) {
			keel_apply_browser_cache_rules();
		}
	}
);

/**
 * Check a static file's response headers (for the admin panel).
 *
 * @return array { cache_control, encoding, status }.
 */
function keel_test_browser_cache() {
	$response = wp_remote_get(
		KEEL_URI . '/assets/admin/admin.css',
		array(
			'timeout'   => 8,
			'sslverify' => false,
			'headers'   => array( 'Accept-Encoding' => 'br, gzip' ),
			'decompress' => false,
		)
	);

	if ( is_wp_error( $response ) ) {
		return array( 'status' => 0, 'cache_control' => '', 'encoding' => '' );
	}

	return array(
		'status'        => (int) wp_remote_retrieve_response_code( $response ),
		'cache_control' => (string) wp_remote_retrieve_header( $response, 'cache-control' ),
		'encoding'      => (string) wp_remote_retrieve_header( $response, 'content-encoding' ),
	);
}

// The very first save creates the option instead of updating it.
add_action( 'add_option_' . KEEL_SETTINGS_OPTION, 'keel_apply_browser_cache_rules' );

