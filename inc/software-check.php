<?php
/**
 * Outdated software and known vulnerabilities.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_WPSCAN_CACHE = 'keel_wpscan_cache';
const KEEL_WPSCAN_CRON  = 'keel_wpscan_check';

/**
 * Installed software with versions, available updates and cached vulnerabilities.
 *
 * @return array[] { type, slug, name, installed, latest, outdated, active, vulns }.
 */
function keel_software_status() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';

	$cache   = (array) get_option( KEEL_WPSCAN_CACHE, array() );
	$items   = array();
	$version = get_bloginfo( 'version' );

	// WordPress core.
	$core   = get_site_transient( 'update_core' );
	$latest = $version;
	if ( ! empty( $core->updates ) ) {
		foreach ( $core->updates as $offer ) {
			if ( 'upgrade' === ( $offer->response ?? '' ) ) {
				$latest = $offer->current;
				break;
			}
		}
	}
	$items[] = array(
		'type'      => 'core',
		'slug'      => 'wordpress',
		'name'      => 'WordPress',
		'installed' => $version,
		'latest'    => $latest,
		'active'    => true,
	);

	// Plugins.
	$updates = get_site_transient( 'update_plugins' );
	foreach ( get_plugins() as $file => $data ) {
		$slug    = false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
		$items[] = array(
			'type'      => 'plugin',
			'file'      => $file,
			'slug'      => $slug,
			'name'      => $data['Name'],
			'installed' => $data['Version'],
			'latest'    => $updates->response[ $file ]->new_version ?? $data['Version'],
			'active'    => is_plugin_active( $file ),
		);
	}

	// Themes.
	$updates = get_site_transient( 'update_themes' );
	foreach ( wp_get_themes() as $slug => $theme ) {
		$items[] = array(
			'type'      => 'theme',
			'slug'      => $slug,
			'name'      => $theme->get( 'Name' ),
			'installed' => $theme->get( 'Version' ),
			'latest'    => $updates->response[ $slug ]['new_version'] ?? $theme->get( 'Version' ),
			'active'    => get_stylesheet() === $slug,
		);
	}

	foreach ( $items as &$item ) {
		$item['outdated'] = version_compare( $item['installed'], $item['latest'], '<' );
		$item['vulns']    = array();
		$cached           = $cache[ $item['type'] . ':' . $item['slug'] ] ?? null;

		// Core results are per version.
		$usable = $cached && ( 'core' !== $item['type'] || ( $cached['version'] ?? '' ) === $item['installed'] );

		if ( $usable ) {
			foreach ( (array) ( $cached['vulns'] ?? array() ) as $vuln ) {
				$fixed = $vuln['fixed_in'] ?? '';
				if ( ! $fixed || version_compare( $item['installed'], $fixed, '<' ) ) {
					$item['vulns'][] = $vuln;
				}
			}
		}
		$item['checked'] = $cached['checked'] ?? 0;
	}
	unset( $item );

	return $items;
}


/**
 * Counts for the dashboard and the weekly email.
 *
 * @return array { outdated, vulnerable }.
 */
function keel_software_summary() {
	$outdated   = 0;
	$vulnerable = 0;
	foreach ( keel_software_status() as $item ) {
		$outdated   += $item['outdated'] ? 1 : 0;
		$vulnerable += $item['vulns'] ? 1 : 0;
	}
	return array( 'outdated' => $outdated, 'vulnerable' => $vulnerable );
}

// Update and delete from the list.

/**
 * Update / Delete buttons for one row.
 *
 * @param array $item Software item.
 */
function keel_software_buttons( $item ) {
	$here = keel_admin_url( 'monitoring', 'software' );
	if ( 'core' === $item['type'] ) {
		if ( $item['outdated'] && current_user_can( 'update_core' ) ) {
			echo wp_kses( '<a class="st-btn st-btn--small st-btn--primary" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . keel_icon( 'refresh', 14 ) . '<span>' . esc_html__( 'Update', 'keel-speed-security' ) . '</span></a>', keel_allowed_html() );
		}
		return;
	}
	$target = 'plugin' === $item['type'] ? (string) ( $item['file'] ?? '' ) : (string) $item['slug'];
	if ( '' === $target ) {
		return;
	}
	if ( $item['outdated'] && current_user_can( 'plugin' === $item['type'] ? 'update_plugins' : 'update_themes' ) ) {
		// WordPress's own update screen.
		$url = 'plugin' === $item['type']
			? wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $target ) ), 'upgrade-plugin_' . $target )
			: wp_nonce_url( self_admin_url( 'update.php?action=upgrade-theme&theme=' . rawurlencode( $target ) ), 'upgrade-theme_' . $target );
		if ( $url ) {
			echo wp_kses( '<a class="st-btn st-btn--small st-btn--primary" href="' . esc_url( $url ) . '">' . keel_icon( 'refresh', 14 ) . '<span>' . esc_html__( 'Update', 'keel-speed-security' ) . '</span></a>', keel_allowed_html() );
		}
	}
	if ( ! $item['active'] && current_user_can( 'plugin' === $item['type'] ? 'delete_plugins' : 'delete_themes' ) && ! ( 'plugin' === $item['type'] && 0 === strpos( $target, dirname( plugin_basename( KEEL_FILE ) ) . '/' ) ) ) {
		$screen = 'plugin' === $item['type'] ? self_admin_url( 'plugins.php?plugin_status=inactive' ) : self_admin_url( 'themes.php' );
		if ( $screen ) {
			echo '<a class="st-btn st-btn--small" href="' . esc_url( $screen ) . '">' . esc_html__( 'Delete on the WordPress screen', 'keel-speed-security' ) . '</a>';
		}
	}
}


