<?php
/**
 * Multisite.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the plugin is network-activated on a multisite install.
 *
 * @return bool
 */
function keel_network_managed() {
	static $managed = null;
	if ( null === $managed ) {
		$managed = is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ plugin_basename( KEEL_FILE ) ] );
	}
	return $managed;
}

/**
 * Sections set once for the whole network ("category/section").
 *
 * @return string[]
 */
function keel_network_sections() {
	static $sections = null;
	if ( null === $sections ) {
		$sections = (array) apply_filters(
			'keel_network_sections',
			array(
				'caching/page_cache',
				'caching/browser_cache',
				'caching/object_cache',
				'login/twofa',
				'login/passwords',
				'login/botcheck',
				'firewall/blocked',
				'firewall/visitor_ip',
				'firewall/lockouts',
				'firewall/probing',
				'firewall/requests',
				'firewall/countries',
				'firewall/lists',
				'firewall/blocklists',
				'hardening/wordpress',
				'hardening/headers',
				'hardening/server',
				'monitoring/integrity',
				'monitoring/software',
			)
		);
	}
	return $sections;
}

/**
 * Whether a section is set network-wide (only when network-activated).
 *
 * @param string $section "category/section".
 * @return bool
 */
function keel_is_network_section( $section ) {
	return keel_network_managed() && in_array( $section, keel_network_sections(), true );
}

/**
 * Whether a setting is set network-wide.
 *
 * @param string $key Setting name.
 * @return bool
 */
function keel_is_network_key( $key ) {
	if ( ! keel_network_managed() ) {
		return false;
	}
	$sections = keel_settings_defaults()['_sections'] ?? array();
	return isset( $sections[ $key ] ) && keel_is_network_section( $sections[ $key ] );
}

/**
 * Whether this request edits the network settings.
 *
 * @return bool
 */
function keel_network_mode() {
	if ( ! keel_network_managed() ) {
		return false;
	}
	if ( ! empty( $GLOBALS['keel_network_mode'] ) ) {
		return true;
	}
	return function_exists( 'is_network_admin' ) && is_network_admin();
}

/**
 * Whether a section is shown read-only here.
 *
 * @param string $section "category/section".
 * @return bool
 */
function keel_network_locked( $section ) {
	return keel_is_network_section( $section ) && ! keel_network_mode();
}

/**
 * Save one network section.
 *
 * @param array $input Submitted values with "_section".
 */
function keel_settings_network_save( $input ) {
	$previous                   = $GLOBALS['keel_network_mode'] ?? null;
	$GLOBALS['keel_network_mode'] = true;

	$before = keel_settings_effective();
	update_site_option( KEEL_SETTINGS_OPTION, keel_settings_sanitize( $input ) );
	$after = keel_settings_effective();

	$GLOBALS['keel_network_mode'] = $previous;

	if ( $before !== $after ) {
		do_action( 'update_option_' . KEEL_SETTINGS_OPTION, $before, $after, KEEL_SETTINGS_OPTION ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core option hook.
	}
}

/**
 * Change one saved setting (in the network option when it is network-wide).
 *
 * @param string $key Setting name.
 * @param mixed  $value New value.
 */
function keel_setting_update( $key, $value ) {
	if ( keel_is_network_key( $key ) ) {
		$before          = keel_settings_effective();
		$settings        = (array) get_site_option( KEEL_SETTINGS_OPTION, array() );
		$settings[ $key ] = $value;
		update_site_option( KEEL_SETTINGS_OPTION, $settings );
		do_action( 'update_option_' . KEEL_SETTINGS_OPTION, $before, keel_settings_effective(), KEEL_SETTINGS_OPTION ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core option hook.
		return;
	}
	$settings         = (array) get_option( KEEL_SETTINGS_OPTION, array() );
	$settings[ $key ] = $value;
	update_option( KEEL_SETTINGS_OPTION, $settings );
}

// Shared data: results of network-wide jobs.

/**
 * Options that hold results of network-wide jobs.
 *
 * @return string[]
 */
function keel_network_shared_options() {
	return array(
		'keel_integrity_result',
		'keel_integrity_versions',
		'keel_recent_updates',
		'keel_wpscan_cache',
		'keel_wpscan_error',
		'keel_blocklists_meta',
		'keel_geo_meta',
		'keel_active_bans',
	);
}

if ( keel_network_managed() ) {
	foreach ( keel_network_shared_options() as $keel_shared ) {
		add_filter(
			'pre_option_' . $keel_shared,
			function ( $pre, $option, $default_value ) {
				return get_site_option( $option, $default_value );
			},
			10,
			3
		);
		add_filter(
			'pre_update_option_' . $keel_shared,
			function ( $value, $old_value, $option ) {
				update_site_option( $option, $value );
				return $old_value; // Nothing stored per site.
			},
			10,
			3
		);
		add_action(
			'delete_option',
			function ( $option ) use ( $keel_shared ) {
				if ( $option === $keel_shared ) {
					delete_site_option( $option );
				}
			}
		);
	}
	unset( $keel_shared );

	// Network-wide jobs run on the main site only.
	add_filter(
		'pre_schedule_event',
		function ( $pre, $event ) {
			if ( null === $pre && ! is_main_site() && in_array( $event->hook, keel_network_jobs(), true ) ) {
				return false;
			}
			return $pre;
		},
		10,
		2
	);
	add_action(
		'init',
		function () {
			if ( is_main_site() ) {
				return;
			}
			foreach ( keel_network_jobs() as $hook ) {
				if ( wp_next_scheduled( $hook ) ) {
					wp_clear_scheduled_hook( $hook );
				}
			}
		},
		50
	);

	// First load after network activation.
	add_action(
		'init',
		function () {
			if ( false !== get_site_option( KEEL_SETTINGS_OPTION ) ) {
				return;
			}
			$main     = (array) get_blog_option( get_main_site_id(), KEEL_SETTINGS_OPTION, array() );
			$sections = keel_settings_defaults()['_sections'] ?? array();
			$network  = array();
			foreach ( $main as $key => $value ) {
				if ( isset( $sections[ $key ] ) && in_array( $sections[ $key ], keel_network_sections(), true ) ) {
					$network[ $key ] = $value;
				}
			}
			update_site_option( KEEL_SETTINGS_OPTION, $network );
			if ( false === get_site_option( KEEL_DISABLED_OPTION ) ) {
				$off = (array) get_blog_option( get_main_site_id(), KEEL_DISABLED_OPTION, array() );
				update_site_option( KEEL_DISABLED_OPTION, array_values( array_intersect( $off, keel_network_sections() ) ) );
			}
		},
		2
	);

	// Each site is set up the first time it loads.
	add_action(
		'init',
		function () {
			if ( get_option( 'keel_site_ready' ) ) {
				return;
			}
			update_option( 'keel_site_ready', 1, true );
			update_option( 'keel_flush_rewrites', 1, false );
			do_action( 'keel_activate' );
		},
		1
	);
}

/**
 * Scheduled tasks that only run on the main site of a network.
 *
 * @return string[]
 */
function keel_network_jobs() {
	return array( 'keel_integrity_scan', 'keel_wpscan_check', 'keel_blocklists_update', 'keel_blocklists_update_now', 'keel_geo_update' );
}

// Network details for the hub.

/**
 * The network this site belongs to (for the hub report).
 *
 * @return array|null
 */
function keel_network_info() {
	if ( ! is_multisite() ) {
		return null;
	}
	$main = get_home_url( get_main_site_id(), '/' );
	$host = strtolower( untrailingslashit( preg_replace( '#^https?://#i', '', $main ) ) );
	$net  = get_network();
	return array(
		'id'        => substr( hash_hmac( 'sha256', 'mp-hub-network|' . $host, wp_salt( 'auth' ) ), 0, 32 ),
		'name'      => $net ? (string) $net->site_name : '',
		'main_url'  => $main,
		'blog_id'   => get_current_blog_id(),
		'is_main'   => is_main_site(),
		'sites'     => (int) get_sites( array( 'count' => true, 'deleted' => 0 ) ),
		'managed'   => keel_network_managed(),
		'subdomain' => is_subdomain_install(),
	);
}

/**
 * Uploads folder of the whole install.
 *
 * @return string No trailing slash.
 */
function keel_uploads_base() {
	$base = untrailingslashit( wp_get_upload_dir()['basedir'] );
	if ( keel_network_managed() && ! is_main_site() ) {
		$base = preg_replace( '#[/\\\\]sites[/\\\\]\d+$#', '', $base );
	}
	return $base;
}
