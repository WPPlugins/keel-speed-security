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
 * Replace a file's contents. The permissions stay as they are and, where possible, the new
 * file is put in place in one step, so it is never half-written.
 *
 * @param string $path Existing file.
 * @param string $data New contents.
 * @return bool
 */
function keel_replace_file( $path, $data ) {
	$path = (string) realpath( $path ); // A link stays a link: its target is replaced.
	if ( '' === $path || ! is_file( $path ) ) {
		return false;
	}
	clearstatcache( true, $path );
	$perms = fileperms( $path ) & 0777;
	$dir   = dirname( $path );
	$uid   = function_exists( 'posix_geteuid' ) ? posix_geteuid() : null;
	$gid   = function_exists( 'posix_getegid' ) ? posix_getegid() : null;
	$done  = false;

	// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- atomic replacement; WP_Filesystem writes in place and resets permissions.
	// A new file belongs to PHP's own user, so only when the old one does too.
	if ( is_writable( $dir ) && ( null === $uid || ( fileowner( $path ) === $uid && filegroup( $path ) === $gid ) ) ) {
		// Ends in .php, so it can never be downloaded as text; private before anything is written.
		$temp  = $dir . '/.keel-' . strtolower( wp_generate_password( 20, false, false ) ) . '.php';
		$umask = umask( 0177 );
		$file  = @fopen( $temp, 'xb' );
		umask( $umask );
		if ( $file ) {
			$done = strlen( $data ) === fwrite( $file, $data ) && fflush( $file );
			$done = fclose( $file ) && $done;
			$done = $done && @chmod( $temp, $perms ) && @rename( $temp, $path );
			if ( ! $done ) {
				@unlink( $temp );
			}
		}
	}
	if ( ! $done && is_writable( $path ) ) {
		$done = strlen( $data ) === @file_put_contents( $path, $data, LOCK_EX ); // Keeps owner and permissions.
	}
	if ( $done && function_exists( 'opcache_invalidate' ) ) {
		@opcache_invalidate( $path, true );
	}
	// phpcs:enable
	clearstatcache( true, $path );
	return $done;
}

/**
 * Take Keel's own sections out of an .htaccess file, whatever the server is called
 * (WP-CLI cannot tell).
 *
 * @param string   $file File.
 * @param string[] $markers Section names.
 */
function keel_htaccess_remove( $file, $markers ) {
	$text = is_file( $file ) ? keel_read_file( $file ) : false;
	if ( ! is_string( $text ) || '' === $text ) {
		return;
	}
	$new = $text;
	foreach ( $markers as $marker ) {
		$name = preg_quote( $marker, '/' );
		$out  = preg_replace( '/^# BEGIN ' . $name . '[ \t]*\r?\n(?:(?!# (?:BEGIN|END) ).*\r?\n)*# END ' . $name . '[ \t]*(?:\r?\n|\z)/m', '', $new );
		$new  = null === $out ? $new : $out;
	}
	if ( $new !== $text ) {
		keel_replace_file( $file, $new );
	}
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
