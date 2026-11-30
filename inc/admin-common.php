<?php
/**
 * The few admin helpers that are also needed outside wp-admin.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_ADMIN_SLUG = 'keel';

/**
 * URL of a category or section.
 *
 * @param string $category Category key.
 * @param string $section Section key (optional).
 * @param array  $args Extra query args.
 * @return string
 */
function keel_admin_url( $category = 'overview', $section = '', $args = array() ) {
	$query = array( 'page' => KEEL_ADMIN_SLUG );
	if ( 'overview' !== $category ) {
		$query['cat'] = $category;
	}
	if ( $section ) {
		$query['section'] = $section;
	}
	return add_query_arg( array_merge( $query, $args ), keel_network_mode() ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' ) );
}

/**
 * Link that clears every cache and returns to the current screen.
 *
 * @param string $return Where to come back to.
 * @return string
 */
function keel_clear_all_url( $return = '' ) {
	if ( ! $return ) {
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated on use.
		$return = set_url_scheme( 'http://' . $host . $uri );
	}
	return wp_nonce_url(
		add_query_arg(
			array(
				'action'     => 'keel_clear_all_caches',
				'_st_return' => rawurlencode( $return ),
			),
			admin_url( 'admin-post.php' )
		),
		'keel_clear_all_caches'
	);
}

// "Clear cache" in the toolbar for administrators.
add_action(
	'admin_bar_menu',
	function ( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'keel-clear-cache',
				'title' => '<span class="ab-icon dashicons dashicons-update" style="margin-top:2px;"></span><span class="ab-label">' . esc_html__( 'Clear cache', 'keel-speed-security' ) . '</span>',
				'href'  => keel_clear_all_url(),
				'meta'  => array( 'title' => __( 'Clear all caches: pages, REST API, minified files, object cache and host cache', 'keel-speed-security' ) ),
			)
		);
	},
	100
);

// Confirmation on any wp-admin screen after using the toolbar button.
add_action(
	'admin_notices',
	function () {
		if ( isset( $_GET['keel_notice'] ) && 'all_cleared' === $_GET['keel_notice'] && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'All caches cleared.', 'keel-speed-security' ) . '</p></div>';
		}
	}
);

// Deactivation.

/**
 * Undo everything outside the database.
 */
function keel_deactivate() {
	// Modules hook in here (page cache, object cache, blocklists).
	do_action( 'keel_deactivate' );

	// Htaccess rules.
	if ( in_array( keel_server_type(), array( 'apache', 'litespeed' ), true ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$root = get_home_path() . '.htaccess';
		if ( file_exists( $root ) ) {
			insert_with_markers( $root, KEEL_RULES_MARKER, array() );
			insert_with_markers( $root, KEEL_BROWSER_CACHE_MARKER, array() );
			insert_with_markers( $root, 'Keel Bans', array() ); // KEEL_BANS_MARKER.
		}
		$uploads = trailingslashit( wp_get_upload_dir()['basedir'] ) . '.htaccess';
		if ( file_exists( $uploads ) ) {
			insert_with_markers( $uploads, KEEL_RULES_MARKER, array() );
		}
	}

	// Scheduled tasks.
	foreach ( array( 'keel_blocklists_update', 'keel_blocklists_update_now', 'keel_geo_update', 'keel_integrity_scan', KEEL_WPSCAN_CRON, KEEL_REPORT_CRON, KEEL_DB_CRON, 'keel_assets_gc', 'keel_hub_bans_sync', 'keel_hub_bans_sync_hourly', 'keel_malware_bg', 'keel_malware_cron', 'keel_admin_watch' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	// Caches.
	foreach ( array( 'page', 'rest', 'assets' ) as $type ) {
		keel_cache_rmdir( keel_cache_dir( $type ) );
	}

	flush_rewrite_rules( false );
}
