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
function keel_deactivate( $network = false ) {
	$network = $network && is_multisite();

	// Modules hook in here (page cache, object cache, blocklists).
	do_action( 'keel_deactivate' );

	// The root .htaccess belongs to the whole network.
	if ( ! is_multisite() || $network || is_main_site() ) {
		foreach ( array_unique( array( keel_home_dir(), keel_wp_dir() ) ) as $dir ) {
			keel_htaccess_remove( trailingslashit( $dir ) . '.htaccess', array( KEEL_RULES_MARKER, KEEL_BROWSER_CACHE_MARKER, 'Keel Bans' ) ); // KEEL_BANS_MARKER.
		}
	}

	if ( ! $network ) {
		keel_deactivate_site();
		flush_rewrite_rules( false );
		return;
	}
	$offset = 0;
	do {
		$sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset, 'network_id' => get_current_network_id(), 'orderby' => 'id' ) );
		foreach ( $sites as $site ) {
			switch_to_blog( (int) $site );
			keel_deactivate_site();
			delete_option( 'rewrite_rules' ); // Built again on the site's next visit.
			restore_current_blog();
		}
		$offset += 100;
	} while ( count( $sites ) === 100 );
}

/**
 * Deactivation, for the current site: uploads rules, all of Keel's scheduled tasks, caches.
 */
function keel_deactivate_site() {
	keel_htaccess_remove( trailingslashit( wp_get_upload_dir()['basedir'] ) . '.htaccess', array( KEEL_RULES_MARKER ) );

	$hooks = array();
	foreach ( (array) _get_cron_array() as $events ) {
		foreach ( array_keys( (array) $events ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'keel_' ) ) {
				$hooks[ $hook ] = 1;
			}
		}
	}
	foreach ( array_keys( $hooks ) as $hook ) {
		wp_unschedule_hook( $hook );
	}

	foreach ( array( 'page', 'rest', 'assets' ) as $type ) {
		keel_cache_rmdir( keel_cache_dir( $type ) );
	}
}
