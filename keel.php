<?php
/**
 * Plugin Name:       Keel Speed & Security
 * Plugin URI:        https://keelwp.com/download/
 * Description:       Speed, caching, SEO, security, firewall, monitoring, backups and everyday site tools in one place, with a visual settings page where every option is explained. Made by WP to Headless.
 * Version:           1.2.13
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            WpToHeadless
 * Author URI:        https://www.wptoheadless.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keel-speed-security
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$keel_edition = 'free';
$keel_rank    = 'pro' === $keel_edition ? 2 : 1;

$keel_active = array_merge(
	(array) get_option( 'active_plugins', array() ),
	is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array()
);
if ( 1 === $keel_rank && in_array( 'keel-pro/keel-pro.php', $keel_active, true ) && file_exists( dirname( plugin_dir_path( __FILE__ ) ) . '/keel-pro/keel-pro.php' ) ) {
	// Keel Pro does everything Keel does: Keel switches itself off (its settings are shared).
	if ( ! function_exists( 'deactivate_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	deactivate_plugins( plugin_basename( __FILE__ ), true, is_multisite() && is_network_admin() );
	unset( $keel_active );
	return;
}
if ( defined( 'KEEL_FILE' ) || function_exists( 'mp_setting' ) ) {
	// Another copy of Keel is already running in this request.
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Keel: another copy or edition of Keel is active. Only one can run at a time; please deactivate one of them on the Plugins screen (your settings are shared).', 'keel-speed-security' ) . '</p></div>';
			}
		}
	);
	unset( $keel_active );
	return;
}
unset( $keel_active );

define( 'KEEL_VERSION', '1.2.13' );
define( 'KEEL_EDITION', $keel_edition );
define( 'KEEL_EDITION_RANK', $keel_rank );
define( 'KEEL_FILE', __FILE__ );
define( 'KEEL_DIR', untrailingslashit( plugin_dir_path( __FILE__ ) ) );
define( 'KEEL_URI', untrailingslashit( plugins_url( '', __FILE__ ) ) );
unset( $keel_edition, $keel_rank );

foreach ( array( 'DEVICE_COOKIE', 'DISABLE_2FA', 'DISABLE_CUSTOM_LOGIN', 'DISABLE_DEVICES', 'FRONTEND_URL', 'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'HUB_OFF', 'HUB_URL', 'LICENSE_CRON', 'SEO_ENABLED', 'SITEMAP_ENABLED', 'SMTP_PASSWORD', 'REDIS' ) as $keel_const ) {
	if ( defined( 'MP_' . $keel_const ) && ! defined( 'KEEL_' . $keel_const ) ) {
		define( 'KEEL_' . $keel_const, constant( 'MP_' . $keel_const ) );
	}
}
unset( $keel_const );

// Option names used by every module.
define( 'KEEL_SETTINGS_OPTION', 'keel_settings' );
define( 'KEEL_DISABLED_OPTION', 'keel_disabled_sections' );

// Who makes Keel (shown in wp-admin: sidebar, Plugins screen, upgrade boxes).
define( 'KEEL_AUTHOR', 'WP to Headless' );
define( 'KEEL_AUTHOR_URL', 'https://www.wptoheadless.com/' );
define( 'KEEL_CONTACT_EMAIL', 'contact@wptoheadless.com' );
define( 'KEEL_MEETING_URL', 'https://app.eu.cal.com/wptoheadless/30min' );
define( 'KEEL_BOOK_URL', 'https://wptoheadless.com/#book' );

if ( ! defined( 'KEEL_HUB_URL' ) ) {
	define( 'KEEL_HUB_URL', 'https://keelwp.com/wp-json/mp-hub/v1/report' );
}

// Optional overrides for wp-config.php.

$keel_modules = array(
	'helpers', // Site identity + SEO field readers.
	'editions', // Keel / Keel Pro.
	'pro-tips',
	'settings', // Settings structure + keel_setting().
	'network', // Multisite: network-wide settings.
	'db', // Log, bans and 404 tables; log API; privacy retention.
	'mail', // Design of Keel's own emails.
	'cleanup', // Head cleanup, block CSS, emojis, admin bar, classic editor, admin menus.
	'lazy-load', // Lazy loading for every image and iframe.
	'page-cache', // Page cache + clear-all caches.
	'boost', // Main image first + delayed third-party scripts.
	'db-cleanup', // Database cleanup.
	'speed-tweaks', // Heartbeat, revisions, autosave, cart fragments, upload resizing, hover prefetch.
	'cdn', // Static files from a CDN address.
	'media-tools', // Replace file, regenerate thumbnails, missing alt text.
	'security', // Hardening, security log, "admin" username warning.
	'alerts', // New-device and new-administrator emails.
	'digest', // Warnings collected into one email a day.
	'firewall', // Lockouts, file probing, whitelist, scanner bots, attack patterns, REST limits.
	'login', // Custom login URL + branded login page.
	'two-factor', // Email codes / authenticator app.
	'passwords', // Password policy, leaked passwords, password age (Pro).
	'brute-force', // Account lockout across addresses.
	'bot-check', // Honeypot + Turnstile on login forms.
	'forms', // Bot and spam checks on every form.
	'server-rules', // Htaccess hardening, browser cache rules, install lock.
	'threat-scan', // Known vulnerabilities.
	'file-scan', // Malware scan (files.
	'watchdog', // PHP fatal error and failing email alerts.
	'backups', // Database and file backups, before updates, S3 copy.
	'backup-health', // Backup health checks and automatic rollback.
	'software-check', // Outdated software + WPScan vulnerabilities.
	'activity-log', // Who changed what in wp-admin.
	'security-tools', // User ID 1, database prefix, salts, file permissions.
	'report', // Weekly security email.
	'smtp', // SMTP, sender address, email log.
	'duplicate', // Duplicate pages and posts.
	'redirects', // Redirects + "page not found" log.
	'badge', // Optional "Protected by Keel" badge.
	'maintenance', // Maintenance mode.
	'comments', // Turn comments off completely.
	'seo', // <title>, description, canonical, robots, Open Graph, schema, audit.
	'seo-fields', // SEO box on every post type + REST fields (no ACF needed).
	'seo-terms', // SEO fields on categories, tags and other taxonomies.
	'breadcrumbs', // Breadcrumb trail.
	'ai', // AI crawler rules + /llms.txt.
	'telemetry', // Opt-in daily site stats report to the Keel Hub.
	'passkeys', // Log in with a passkey (WebAuthn).
	'login-guard', // Required passkey or app for chosen roles, safe roles for new accounts.
	'firewall-plus', // Fake crawlers, referrer and hostname rules, block page forms, surge alerts, learning mode, CDN presets, .htaccess test.
	'traffic', // Live traffic and owner lookup.
	'scan-plus', // Closed plugins, spam blocklists, upload checks, daily quick check.
	'alert-plus', // Hourly alert limit, stop links, summary top lists.
	'diagnostics', // Diagnostics page and dashboard news.
	'cron-manager', // Scheduled tasks: run, pause, delete.
	'switch-user', // Switch to another user and back.
	'update-rules', // Update rules per plugin, update window and log.
	'robots-editor', // robots.txt editor with checks.
	'mixed-content', // http:// files on HTTPS pages.
	'htaccess-editor', // .htaccess editor that tests the site after saving.
	'seo-import', // Import from Yoast, Rank Math, AIOSEO, SEOPress, Redirection.
	'mail-dns', // SPF, DKIM and DMARC check.
	'ai-off', // Turn off WordPress AI.
	'admin-common', // Settings URLs + "Clear cache" toolbar button.
);

// Only needed in wp-admin: the settings page (about 2,000 lines) and its icons.
if ( is_admin() ) {
	$keel_modules[] = 'icons';
	$keel_modules[] = 'setup';
	$keel_modules[] = 'tour';
	$keel_modules[] = 'dashboard';
	$keel_modules[] = 'simple';
	$keel_modules[] = 'join';
	$keel_modules[] = 'promo';
	$keel_modules[] = 'admin';
}

// During an update the files are replaced one by one. Keel starts only when all of them are
// there: a request that arrives in between runs without Keel instead of crashing.
$keel_missing = array();
foreach ( array_merge( array( 'paths', 'kses', 'migrate', 'page-cache-lib' ), $keel_modules ) as $keel_module ) {
	if ( ! is_file( KEEL_DIR . '/inc/' . $keel_module . '.php' ) ) {
		$keel_missing[] = $keel_module . '.php';
	}
}
if ( $keel_missing ) {
	add_action(
		'admin_notices',
		function () use ( $keel_missing ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				/* translators: %s: file names */
				echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'Keel is not running: some of its files are missing (%s). If it is being updated, reload this page in a minute. Otherwise install Keel again; your settings are kept.', 'keel-speed-security' ), implode( ', ', array_slice( $keel_missing, 0, 5 ) ) ) ) . '</p></div>';
			}
		}
	);
	unset( $keel_modules, $keel_module, $keel_missing );
	return;
}

require_once KEEL_DIR . '/inc/paths.php';
require_once KEEL_DIR . '/inc/kses.php';
require_once KEEL_DIR . '/inc/migrate.php';
keel_migrate_prefix();

foreach ( $keel_modules as $keel_module ) {
	$keel_file = KEEL_DIR . '/inc/' . $keel_module . '.php';
	// The update can also start right after the check above: give the file a second to come back.
	for ( $keel_try = 0; $keel_try < 20 && ! is_file( $keel_file ); $keel_try++ ) {
		usleep( 50000 );
		clearstatcache( true, $keel_file );
	}
	if ( ! is_file( $keel_file ) || false === include_once $keel_file ) {
		// Half of Keel is loaded and would fail later: answer like WordPress does during updates.
		status_header( 503 );
		nocache_headers();
		header( 'Retry-After: 10' );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Maintenance</title><p style="font:16px sans-serif;margin:40px">Briefly unavailable for scheduled maintenance. Check back in a minute.</p>';
		exit;
	}
}
unset( $keel_modules, $keel_module, $keel_missing, $keel_file, $keel_try );

// Activation / deactivation.

register_activation_hook(
	__FILE__,
	function () {
		update_option( 'keel_flush_rewrites', 1, false );
		update_option( 'keel_site_ready', 1, true ); // Multisite: the other sites set themselves up on their first load.
		do_action( 'keel_activate' );
	}
);

register_deactivation_hook( __FILE__, 'keel_deactivate' );

// keel_deactivate() lives in inc/admin-common.php.

add_action(
	'init',
	function () {
		if ( get_option( 'keel_flush_rewrites' ) ) {
			delete_option( 'keel_flush_rewrites' );
			flush_rewrite_rules( false );
		}
	},
	100
);

// wp-admin niceties.

// "Settings" link on the Plugins screen.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . KEEL_ADMIN_SLUG ) ) . '">' . esc_html__( 'Settings', 'keel-speed-security' ) . '</a>' );
		return $links;
	}
);
add_filter(
	'plugin_row_meta',
	function ( $links, $file ) {
		if ( plugin_basename( KEEL_FILE ) === $file ) {
			$rows = array(
				array( 'https://keelwp.com/docs/', 'book', __( 'Docs', 'keel-speed-security' ) ),
				array( 'https://keelwp.com/contact/', 'sos', __( 'Support', 'keel-speed-security' ) ),
				array( KEEL_BOOK_URL, 'calendar-alt', __( 'Book a call', 'keel-speed-security' ) ),
			);
			foreach ( $rows as $row ) {
				$links[] = '<a href="' . esc_url( $row[0] ) . '" target="_blank" rel="noopener"><span class="dashicons dashicons-' . esc_attr( $row[1] ) . '" aria-hidden="true" style="width:16px;height:16px;margin-right:3px;font-size:16px;line-height:1;vertical-align:text-bottom;"></span>' . esc_html( $row[2] ) . '</a>';
			}
		}
		return $links;
	},
	10,
	2
);
add_filter(
	'network_admin_plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( network_admin_url( 'admin.php?page=' . KEEL_ADMIN_SLUG ) ) . '">' . esc_html__( 'Network settings', 'keel-speed-security' ) . '</a>' );
		return $links;
	}
);

// Warn when the Starter theme's own copies of these features are also running.
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'starter_settings_schema' ) ) {
			return;
		}
		echo '<div class="notice notice-warning' . ( 'free' === keel_edition() ? ' is-dismissible' : '' ) . '"><p><strong>' . esc_html__( 'Keel:', 'keel-speed-security' ) . '</strong> '
			. esc_html__( 'the active theme already includes its own copy of these features (Theme Settings). Running both doubles the firewall, caching and SEO tags. Remove the speed, security and SEO modules from the theme\'s functions.php, or deactivate this plugin.', 'keel-speed-security' )
			. '</p></div>';
	}
);

