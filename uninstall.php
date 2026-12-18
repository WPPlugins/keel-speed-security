<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * @package Keel
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Keel and Keel Pro share their settings.
foreach ( array( 'keel/keel.php', 'keel-speed-security/keel.php', 'keel-pro/keel-pro.php' ) as $keel_edition_file ) {
	if ( WP_UNINSTALL_PLUGIN !== $keel_edition_file && file_exists( dirname( plugin_dir_path( __FILE__ ) ) . '/' . $keel_edition_file ) ) {
		return;
	}
}

global $wpdb;

/**
 * Remove the plugin's data from the current site.
 */
function keel_uninstall_site() {
	global $wpdb;

	$keel_options = array(
		'multipurpose_settings',
		'keel_security_log',
		'keel_activity_log',
		'keel_email_log',
		'keel_404_log',
		'keel_redirects',
		'keel_firewall_bans',
		'keel_firewall_hits',
		'keel_blocklists_meta',
		'keel_geo_meta',
		'keel_integrity_result',
		'keel_wpscan_cache',
		'keel_wpscan_error',
		'keel_report_counters',
		'keel_page_cache_status',
		'keel_object_cache_status',
		'keel_object_cache_error',
		'keel_server_rules_result',
		'keel_browser_cache_result',
		'keel_minify_stats',
		'keel_webp_saved_bytes',
		'keel_db_cleanup_last',
		'keel_caches_cleared',
		'keel_sitemap_generated',
		'keel_sitemap_rewrite_version',
		'keel_sitemap_cache_version',
		'keel_admin_username_warned',
		'keel_flush_rewrites',
	);

	foreach ( $keel_options as $keel_option ) {
		delete_option( $keel_option );
	}

	// Tables.
	foreach ( array( 'log', 'bans', '404', 'mail', 'traffic', 'vitals' ) as $keel_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'keel_' . $keel_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
	foreach ( array( 'keel_db_version', 'keel_active_bans', 'keel_settings_defaults', 'keel_firewall_hits', 'keel_preload_queue', 'keel_preload_status', 'keel_google_oauth', 'keel_indexnow_key', 'keel_indexnow_log', 'keel_wizard_done', 'keel_tour_done', 'keel_disabled_sections', 'keel_telemetry', 'keel_telemetry_version', 'keel_telemetry_pending', 'keel_recent_updates', 'keel_site_ready', 'keel_integrity_versions', 'keel_ui_mode' ) as $keel_option ) {
		delete_option( $keel_option );
	}

	// Everything else Keel stored under its keel_ names.
	require_once __DIR__ . '/inc/migrate.php';
	$keel_known = keel_migrate_names();
	$keel_is_ours = function ( $name ) use ( $keel_known ) {
		$name = preg_replace( '/^_(?:site_)?transient_(?:timeout_)?/', '', (string) $name );
		if ( in_array( $name, $keel_known[0], true ) ) {
			return true;
		}
		foreach ( $keel_known[1] as $start ) {
			if ( 0 === strpos( $name, $start ) ) {
				return true;
			}
		}
		return false;
	};
	foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%keel\_%'" ) as $keel_option ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $keel_is_ours( $keel_option ) ) {
			delete_option( $keel_option );
		}
	}

	// Per-user data: known devices, two-factor secrets and settings.
	foreach ( (array) $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE '\_keel\_%' OR meta_key LIKE 'keel\_%'" ) as $keel_meta ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $keel_is_ours( ltrim( $keel_meta, '_' ) ) || $keel_is_ours( $keel_meta ) ) {
			delete_metadata( 'user', 0, $keel_meta, '', true );
		}
	}
}

if ( is_multisite() ) {
	// Every site of the network, then the network-wide settings and the shared bans table.
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $keel_blog ) {
		switch_to_blog( (int) $keel_blog );
		keel_uninstall_site();
		restore_current_blog();
	}
	foreach ( array( 'multipurpose_settings', 'keel_disabled_sections', 'keel_integrity_result', 'keel_integrity_versions', 'keel_recent_updates', 'keel_wpscan_cache', 'keel_wpscan_error', 'keel_blocklists_meta', 'keel_geo_meta', 'keel_active_bans', 'keel_device_old_keys', 'keel_digest' ) as $keel_option ) {
		delete_site_option( $keel_option );
	}
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->base_prefix . 'keel_bans' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
} else {
	keel_uninstall_site();
}

// The page cache settings file of the drop-in (removed on deactivation too).
require_once plugin_dir_path( __FILE__ ) . 'inc/paths.php';
if ( file_exists( keel_content_dir() . '/cache/keel-page-config.json' ) ) {
	wp_delete_file( keel_content_dir() . '/cache/keel-page-config.json' );
}
