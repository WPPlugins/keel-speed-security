<?php
/**
 * Folder locations.
 *
 * WordPress has no function for these folders, so the constants are read here once.
 * The page cache and object cache drop-ins must live in the content folder, and the
 * integrity check and malware scan read the WordPress files themselves.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress folder (where wp-load.php is), with a trailing slash.
 *
 * @return string
 */
function keel_wp_dir() {
	return ABSPATH;
}

/**
 * Content folder (wp-content), no trailing slash.
 *
 * @return string
 */
function keel_content_dir() {
	return WP_CONTENT_DIR;
}

/**
 * Plugins folder, no trailing slash.
 *
 * @return string
 */
function keel_plugins_dir() {
	return WP_PLUGIN_DIR;
}

/**
 * Must-use plugins folder, no trailing slash.
 *
 * @return string
 */
function keel_mu_plugins_dir() {
	return WPMU_PLUGIN_DIR;
}

/**
 * Site root as the web server sees it (where .htaccess and robots.txt go).
 *
 * @return string With a trailing slash.
 */
function keel_home_dir() {
	if ( ! function_exists( 'get_home_path' ) ) {
		require_once keel_wp_dir() . 'wp-admin/includes/file.php';
	}
	return get_home_path();
}

/**
 * Direct file access (WP_Filesystem_Direct).
 *
 * @return WP_Filesystem_Direct
 */
function keel_filesystem() {
	static $fs = null;
	if ( null === $fs ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		// WP_Filesystem() normally defines these; writing a file without them is a fatal error.
		if ( ! defined( 'FS_CHMOD_DIR' ) ) {
			define( 'FS_CHMOD_DIR', ( fileperms( keel_wp_dir() ) & 0777 | 0755 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant, only if undefined.
		}
		if ( ! defined( 'FS_CHMOD_FILE' ) ) {
			define( 'FS_CHMOD_FILE', ( fileperms( keel_wp_dir() . 'index.php' ) & 0777 | 0644 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant, only if undefined.
		}
		$fs = new WP_Filesystem_Direct( null );
	}
	return $fs;
}

/**
 * Read a local file (never a URL).
 *
 * @param string $path File path.
 * @param int    $max  Read at most this many bytes from the start (0 = all).
 * @return string|false False when the file can't be read.
 */
function keel_read_file( $path, $max = 0 ) {
	$path = (string) $path;
	if ( '' === $path || wp_is_stream( $path ) || ! @is_file( $path ) || ! @is_readable( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
		return false;
	}
	$max = (int) $max;
	if ( $max > 0 && (int) @filesize( $path ) > $max ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Partial read of a large local file.
		if ( ! $handle ) {
			return false;
		}
		$data = fread( $handle, $max ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $data;
	}
	return keel_filesystem()->get_contents( $path );
}
