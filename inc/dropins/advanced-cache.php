<?php
/**
 * MP-PAGE-CACHE Page cache drop-in of the Keel plugin.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.ValidatedSanitizedInput -- Runs before WordPress loads.
$keel_pc_json   = __DIR__ . '/cache/keel-page-config.json';
$keel_pc_config = is_readable( $keel_pc_json ) ? json_decode( (string) file_get_contents( $keel_pc_json ), true ) : null;
$keel_pc_lib    = '';
if ( is_array( $keel_pc_config ) && ! empty( $keel_pc_config['lib'] ) ) {
	// Only a Keel copy: the library sits next to the bundled drop-in.
	$keel_pc_lib = (string) $keel_pc_config['lib'];
	if ( ! preg_match( '#/inc/page-cache-lib\.php$#', $keel_pc_lib ) || ! is_file( dirname( $keel_pc_lib ) . '/dropins/advanced-cache.php' ) ) {
		$keel_pc_lib = '';
	}
} elseif ( is_array( $keel_pc_config ) && ! empty( $keel_pc_config['plugin'] ) && preg_match( '/^[a-z0-9_-]+$/', (string) $keel_pc_config['plugin'] ) ) {
	$keel_pc_lib = __DIR__ . '/plugins/' . $keel_pc_config['plugin'] . '/inc/page-cache-lib.php';
}

if ( $keel_pc_lib && is_file( $keel_pc_lib ) ) {
	require_once $keel_pc_lib;
	$keel_pc_config['dir'] = __DIR__ . '/' . ltrim( (string) $keel_pc_config['dir'], '/' );
	$keel_pc_file          = keel_pc_cache_file( $keel_pc_config );

	if ( $keel_pc_file && is_file( $keel_pc_file ) ) {
		$keel_pc_mtime = filemtime( $keel_pc_file );
		$keel_pc_age   = time() - $keel_pc_mtime;

		if ( $keel_pc_age >= 0 && $keel_pc_age < $keel_pc_config['lifetime'] ) {
			header( 'Content-Type: text/html; charset=' . $keel_pc_config['charset'] );
			header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $keel_pc_mtime ) . ' GMT' );
			header( 'Cache-Control: no-cache' );
			header( 'X-Keel-Cache: HIT' );
			foreach ( (array) $keel_pc_config['headers'] as $keel_pc_header ) {
				header( (string) $keel_pc_header );
			}

			$keel_pc_since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? strtotime( (string) $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) : 0;
			if ( $keel_pc_since && $keel_pc_since >= $keel_pc_mtime ) {
				http_response_code( 304 );
				exit;
			}

			if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
				readfile( $keel_pc_file );
			}
			exit;
		}
	}
}
unset( $keel_pc_json, $keel_pc_config, $keel_pc_lib, $keel_pc_file, $keel_pc_mtime, $keel_pc_age, $keel_pc_header, $keel_pc_since );
