<?php
/**
 * The Keel Hub: joining, the daily report, and the basic report.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_TELEMETRY_OPTION = 'keel_telemetry';
const KEEL_TELEMETRY_CRON   = 'keel_telemetry_send';
const KEEL_NOTICE_VERSION   = 1; // Raise when the notice text changes: everyone accepts again.

/**
 * Whether everything to the hub is switched off in wp-config.php.
 *
 * @return bool
 */
function keel_hub_off() {
	return defined( 'KEEL_HUB_OFF' ) && KEEL_HUB_OFF;
}

/**
 * The hub's report address: the agency hub from Setup > Hub connection, or KEEL_HUB_URL.
 *
 * @return string
 */
function keel_hub_url() {
	if ( function_exists( 'keel_setting' ) && keel_setting( 'hub_agency' ) ) {
		$endpoint = keel_hub_address_endpoint( (string) keel_setting( 'hub_address' ) );
		if ( '' !== $endpoint ) {
			return $endpoint;
		}
	}
	return KEEL_HUB_URL;
}

/**
 * Report address for an agency hub typed as a website address.
 *
 * @param string $address Address.
 * @return string '' when it is not a web address.
 */
function keel_hub_address_endpoint( $address ) {
	$address = untrailingslashit( esc_url_raw( trim( (string) $address ), array( 'http', 'https' ) ) );
	if ( '' === $address || ! wp_parse_url( $address, PHP_URL_HOST ) ) {
		return '';
	}
	if ( preg_match( '#/report$#', $address ) ) {
		return $address;
	}
	if ( preg_match( '#^(.*?/wp-json/[a-z0-9-]+/v\d+)#i', $address, $m ) ) {
		return $m[1] . '/report';
	}
	return $address . '/wp-json/mp-agency/v1/report';
}

/**
 * Whether the site talks to its agency's hub rather than the Keel hub.
 *
 * @return bool
 */
function keel_hub_is_agency() {
	return KEEL_HUB_URL !== keel_hub_url();
}

/**
 * Start a clean connection when the hub changed.
 */
function keel_hub_switch_check() {
	if ( keel_hub_off() ) {
		return;
	}
	$state = keel_telemetry_state();
	$hub   = keel_hub_url();
	if ( $state['hub'] === $hub ) {
		return;
	}
	if ( '' === $state['hub'] ) {
		// First run of this version: the site has been talking to this hub all along.
		$state['hub'] = $hub;
		update_option( KEEL_TELEMETRY_OPTION, $state, false );
		return;
	}
	keel_hub_reset_connection( $hub );
	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( keel_hub_is_agency() ? __( 'Hub changed: now reporting to the agency hub', 'keel-speed-security' ) : __( 'Hub changed: now reporting to the Keel hub', 'keel-speed-security' ), '', 'settings' );
	}
}
add_action( 'init', 'keel_hub_switch_check', 1 );

/**
 * Forget everything about the current connection and start again with $hub.
 *
 * @param string $hub Hub report address.
 * @param bool   $new_id Make a new ID and key for the same hub ("Start a new connection").
 */
function keel_hub_reset_connection( $hub, $new_id = false ) {
	$state               = keel_telemetry_state();
	$state['hub']        = $hub;
	$state['generation'] = (int) $state['generation'] + ( $new_id ? 1 : 0 );
	$state['site_id']    = '';
	$state['secret']     = '';
	$state['last_error'] = '';
	$state['last_sent']  = 0;
	$state['hub_mails']  = '';
	update_option( KEEL_TELEMETRY_OPTION, $state, false );
	keel_telemetry_ensure_identity();
	delete_option( 'keel_hub_bans_state' ); // Shared bans: sync from the start with the new hub.
	keel_telemetry_queue_report();
}

/**
 * Whether this site joined the hub (full report, alerts, shared bans).
 *
 * @return bool
 */
function keel_hub_joined() {
	return (bool) keel_telemetry_state()['enabled'];
}

/**
 * Whether a site that has not joined still sends the daily basic report.
 *
 * @return bool
 */
function keel_telemetry_basic_on() {
	return false;
}

/**
 * Whether the safety notice must be accepted before Keel is used.
 *
 * @return bool
 */
function keel_notice_required() {
	return false;
}

/**
 * Make sure the site has its hub ID and key (also needed for the basic report).
 *
 * @return array State.
 */
function keel_telemetry_ensure_identity() {
	$state = keel_telemetry_state();
	if ( ! $state['site_id'] ) {
		list( $state['site_id'], $state['secret'] ) = keel_telemetry_identity();
		update_option( KEEL_TELEMETRY_OPTION, $state, false );
	}
	return $state;
}

// Safety notice ("this is a helper plugin").

/**
 * The notice the site owner must accept, as paragraphs.
 *
 * @return string[]
 */
function keel_notice_text() {
	$text = array(
		__( 'Keel is a helper plugin. It makes attacks harder: it blocks addresses and requests that behave like attackers, closes doors WordPress leaves open and tells you when something changes. It cannot guarantee that this site will never be hacked.', 'keel-speed-security' ),
		__( 'It does not replace a security service, a firewall at your host or server, regular backups, or keeping WordPress, themes and plugins up to date. Keeping the site safe and backed up stays your responsibility.', 'keel-speed-security' ),
	);
	if ( keel_telemetry_basic_on() ) {
		$text[] = __( 'Even without joining the Keel Hub, this site sends basic details to the Hub once a day: the site address and name, the admin email, the versions of WordPress, PHP, the theme and plugins, and this acceptance (who accepted, when, and from which IP address).', 'keel-speed-security' );
	} else {
		$text[] = __( 'Nothing is sent to the Keel Hub unless you join it (Setup > Hub connection). You can leave at any time.', 'keel-speed-security' );
	}
	return $text;
}

/**
 * Who accepted the notice, if anyone.
 *
 * @return array { accepted, version, time, user, name, email, ip }.
 */
function keel_notice_state() {
	$saved = get_option( 'keel_notice', array() );
	$saved = is_array( $saved ) ? $saved : array();
	return array(
		'accepted' => (int) ( $saved['version'] ?? 0 ) >= KEEL_NOTICE_VERSION,
		'version'  => (int) ( $saved['version'] ?? 0 ),
		'time'     => (int) ( $saved['time'] ?? 0 ),
		'user'     => (string) ( $saved['user'] ?? '' ),
		'name'     => (string) ( $saved['name'] ?? '' ),
		'email'    => (string) ( $saved['email'] ?? '' ),
		'ip'       => (string) ( $saved['ip'] ?? '' ),
	);
}

/**
 * Record that the current user accepted the notice, and tell the hub.
 */
function keel_notice_accept() {
	if ( keel_notice_state()['accepted'] ) {
		return;
	}
	$user = wp_get_current_user();
	update_option(
		'keel_notice',
		array(
			'version' => KEEL_NOTICE_VERSION,
			'time'    => time(),
			'user'    => $user->user_login,
			'name'    => $user->display_name,
			'email'   => $user->user_email,
			'ip'      => function_exists( 'keel_client_ip' ) ? keel_client_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' ),
		),
		false
	);
	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( __( 'Safety notice accepted', 'keel-speed-security' ), '', 'settings' );
	}
	keel_telemetry_queue_report(); // The hub logs it with the next report.
}

/**
 * Leave the hub: tell it first.
 */
function keel_hub_leave() {
	$user = wp_get_current_user()->user_login;
	keel_telemetry_post(
		'alert',
		array(
			'schema'   => 2,
			'kind'     => 'alert',
			'sent'     => gmdate( 'c' ),
			'type'     => 'sharing_off',
			'severity' => 'warning',
			/* translators: %s: username */
			'title'    => sprintf( __( 'The site left the Hub (switched off by %s)', 'keel-speed-security' ), $user ),
			'details'  => array(),
			'by'       => $user,
			'owner'    => keel_telemetry_owner(),
			'site'     => array( 'url' => home_url( '/' ), 'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
		),
		8
	);
	keel_telemetry_set( false );
	keel_telemetry_queue_report(); // The basic report replaces the full one.
	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( __( 'Left the Keel Hub', 'keel-speed-security' ), '', 'settings' );
	}
}

/**
 * Join the hub and send a full report right away.
 */
function keel_hub_join() {
	keel_telemetry_set( true );
	keel_telemetry_queue_report();
	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( __( 'Joined the Keel Hub', 'keel-speed-security' ), '', 'settings' );
	}
}

/**
 * Sharing state: { enabled, site_id, secret, last_sent, last_error, vulns, hub, generation }.
 *
 * @return array
 */
function keel_telemetry_state() {
	$state = get_option( KEEL_TELEMETRY_OPTION, array() );
	return wp_parse_args( is_array( $state ) ? $state : array(), array( 'enabled' => 0, 'site_id' => '', 'secret' => '', 'last_sent' => 0, 'last_error' => '', 'vulns' => 0, 'hub' => '', 'generation' => 0 ) );
}

/**
 * Turn sharing on or off.
 *
 * @param bool $on On.
 */
function keel_telemetry_set( $on ) {
	$state            = keel_telemetry_state();
	$state['enabled'] = $on ? 1 : 0;
	if ( $on && ! $state['site_id'] ) {
		list( $state['site_id'], $state['secret'] ) = keel_telemetry_identity();
	}
	update_option( KEEL_TELEMETRY_OPTION, $state, false );

	// The daily event runs either way.
	if ( ! wp_next_scheduled( KEEL_TELEMETRY_CRON ) && ! keel_hub_off() && ( $on || keel_telemetry_basic_on() ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', KEEL_TELEMETRY_CRON );
	}
}

/**
 * This site's ID and key for the hub.
 *
 * @return string[] [ 32-char ID, 64-char key ].
 */
function keel_telemetry_identity() {
	$home  = strtolower( untrailingslashit( preg_replace( '#^https?://#i', '', home_url() ) ) );
	$hub   = keel_hub_url();
	$extra = KEEL_HUB_URL === $hub ? '' : '|' . strtolower( (string) wp_parse_url( $hub, PHP_URL_HOST ) . (string) wp_parse_url( $hub, PHP_URL_PATH ) );
	$gen   = (int) keel_telemetry_state()['generation'];
	$extra .= $gen ? '|' . $gen : '';
	return array(
		substr( hash_hmac( 'sha256', 'mp-hub-site|' . $home . $extra, wp_salt( 'auth' ) ), 0, 32 ),
		hash_hmac( 'sha256', 'mp-hub-key|' . $home . $extra, wp_salt( 'secure_auth' ) ),
	);
}

// On by default: new installs, and sites that never touched the switch.
add_action(
	'keel_activate',
	function () {
		if ( false === get_option( KEEL_TELEMETRY_OPTION ) && keel_telemetry_basic_on() ) {
			keel_telemetry_set( true );
		}
		keel_telemetry_queue_report(); // First report (or first after re-activation) right away.
	}
);

/**
 * Ask for a report as soon as possible.
 */
function keel_telemetry_queue_report() {
	if ( ! keel_hub_off() ) {
		update_option( 'keel_telemetry_pending', 1, false );
		delete_transient( 'keel_telemetry_lock' );
	}
}

/**
 * Fingerprint of the installed plugin files.
 *
 * @return string
 */
function keel_telemetry_build() {
	$files = array( KEEL_FILE, __FILE__, KEEL_DIR . '/inc/dashboard.php' );
	return KEEL_VERSION . '-' . implode( '-', array_map( function ( $f ) { return (int) @filemtime( $f ) . '.' . (int) @filesize( $f ); }, $files ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
}

// Report.

/**
 * The site owner: admin email and the name of that account.
 *
 * @return array { email, name, login }.
 */
function keel_telemetry_owner() {
	$email = (string) get_option( 'admin_email' );
	$user  = $email ? get_user_by( 'email', $email ) : false;
	if ( ! $user ) {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID' ) );
		$user   = $admins ? $admins[0] : false;
	}
	$name = $user ? trim( $user->first_name . ' ' . $user->last_name ) : '';
	return array(
		'email' => $email,
		'name'  => $name ? $name : ( $user ? $user->display_name : '' ),
		'login' => $user ? $user->user_login : '',
	);
}

/**
 * Log entries since a time, as plain rows.
 *
 * @param string $channel Security | activity.
 * @param int    $since Timestamp.
 * @return array[]
 */
function keel_telemetry_log( $channel, $since, $limit = 300 ) {
	$rows = keel_log_query( $channel, array( 'since' => $since, 'per_page' => $limit ) )['rows'];
	$out  = array();
	foreach ( $rows as $row ) {
		$extra = is_array( $row->extra ) ? $row->extra : json_decode( (string) $row->extra, true );
		$extra = is_array( $extra ) ? $extra : array();
		$label = keel_admin_log_label( $channel, (string) $row->type );
		$out[] = array_filter(
			array(
				'time'    => (int) $row->created,
				'type'    => (string) $row->type,
				'label'   => $label[1],
				'tone'    => $label[0],
				'user'    => (string) $row->username,
				'ip'      => (string) $row->ip,
				'message' => (string) $row->message,
				'object'  => (string) ( $extra['object'] ?? '' ),
				'to'      => (string) ( $extra['to'] ?? '' ),
				'via'     => (string) ( $extra['via'] ?? '' ),
				'error'   => (string) ( $extra['error'] ?? '' ),
			),
			function ( $v ) { return '' !== $v; }
		);
	}
	return $out;
}

/**
 * Settings as the Keel page shows them.
 *
 * @return array[]
 */
function keel_telemetry_layout() {
	$layout = array();
	foreach ( keel_settings_schema() as $category => $group ) {
		if ( in_array( $category, keel_sections_always_on(), true ) ) {
			continue;
		}
		$sections = array();
		foreach ( $group['sections'] as $key => $section ) {
			$settings = array();
			foreach ( (array) ( $section['fields'] ?? array() ) as $field_key => $field ) {
				$value = keel_setting_raw( $field_key );
				switch ( $field['type'] ) {
					case 'toggle':
						$shown = $value ? 'On' : 'Off';
						break;
					case 'select':
						$shown = wp_strip_all_tags( (string) ( $field['options'][ $value ] ?? $value ) );
						break;
					case 'choices':
						$shown = implode( ', ', array_map( function ( $v ) use ( $field ) { return wp_strip_all_tags( (string) ( $field['options'][ $v ] ?? $v ) ); }, (array) $value ) );
						break;
					case 'roles':
					case 'countries':
						$shown = implode( ', ', (array) $value );
						break;
					case 'number':
						$shown = (string) $value;
						break;
					case 'secret':
						$shown = $value ? 'set' : 'not set';
						break;
					case 'image':
						$shown = $value ? 'set' : 'empty';
						break;
					default:
						continue 2; // Typed text: not sent.
				}
				$settings[] = array(
					'key'    => $field_key,
					'label'  => wp_strip_all_tags( (string) $field['label'] ),
					'type'   => $field['type'],
					'value'  => '' === $shown ? '-' : $shown,
					'on'     => 'toggle' === $field['type'] ? (bool) $value : null,
				);
			}
			$sections[] = array(
				'key'         => $key,
				'title'       => $section['title'],
				'icon'        => $section['icon'],
				'description' => $section['description'] ?? '',
				'on'          => ! keel_section_disabled( $category, $key ),
				'settings'    => $settings,
			);
		}
		$layout[] = array(
			'key'      => $category,
			'title'    => $group['title'],
			'icon'     => $group['icon'],
			'sections' => $sections,
		);
	}
	return $layout;
}

/**
 * Run one part of the report.
 *
 * @param string   $part Part name.
 * @param callable $fn Builder.
 * @param mixed    $fallback Value when it breaks.
 * @return mixed
 */
function keel_telemetry_try( $part, $fn, $fallback = array() ) {
	try {
		return $fn();
	} catch ( \Throwable $e ) {
		$GLOBALS['keel_telemetry_errors'][] = $part . ': ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
		return $fallback;
	}
}

/**
 * "Page not found" log: the 200 most visited missing addresses.
 *
 * @return array[]
 */
function keel_telemetry_not_found() {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY hits DESC LIMIT 200', keel_table( '404' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return array_map(
		function ( $r ) {
			$sources = function_exists( 'keel_404_sources' ) ? keel_404_sources( $r ) : array();
			$top     = array();
			foreach ( array_slice( $sources, 0, 5, true ) as $url => $source ) {
				$top[] = array( 'url' => (string) $url, 'hits' => (int) $source[0] );
			}
			return array( 'path' => $r->path, 'hits' => (int) $r->hits, 'last' => (int) $r->last_seen, 'from' => (string) $r->referer, 'sources' => $top, 'url' => (string) ( $r->last_url ?? '' ) );
		},
		(array) $rows
	);
}

/**
 * Every plugin, theme and WordPress: installed, latest, known vulnerabilities.
 *
 * @return array [ software[], vulnerable[] ].
 */
function keel_telemetry_software() {
	$vulnerable = array();
	$software   = array();
	if ( function_exists( 'keel_software_status' ) ) {
		foreach ( keel_software_status() as $item ) {
			$software[] = array(
				'slug'      => (string) ( $item['slug'] ?? '' ),
				'type'      => $item['type'],
				'name'      => $item['name'],
				'installed' => $item['installed'],
				'latest'    => $item['latest'] ?? '',
				'active'    => (bool) ( $item['active'] ?? true ),
				'outdated'  => (bool) ( $item['outdated'] ?? false ),
				'vulns'     => array_map( function ( $v ) { return array( 'title' => $v['title'] ?? '', 'fixed_in' => $v['fixed_in'] ?? '' ); }, (array) ( $item['vulns'] ?? array() ) ),
			);
			if ( ! empty( $item['vulns'] ) ) {
				$vulnerable[] = array(
					'type'    => $item['type'],
					'name'    => $item['name'],
					'version' => $item['installed'],
					'issues'  => array_map( function ( $v ) { return trim( ( $v['title'] ?? '' ) . ( ! empty( $v['fixed_in'] ) ? ' (fixed in ' . $v['fixed_in'] . ')' : '' ) ); }, $item['vulns'] ),
				);
			}
		}
	}
	return array( $software, $vulnerable );
}

/**
 * Blocked addresses (newest 200).
 *
 * @return array[]
 */
function keel_telemetry_bans() {
	$bans = array();
	foreach ( array_slice( keel_firewall_bans(), 0, 200, true ) as $ip => $ban ) {
		$bans[] = array(
			'ip'        => $ip,
			'reason'    => (string) $ban['reason'],
			'label'     => keel_firewall_reason_label( $ban['reason'] ) . ( $ban['permanent'] ? ' (' . __( 'banned for good', 'keel-speed-security' ) . ')' : '' ),
			'until'     => $ban['permanent'] ? 0 : (int) $ban['until'],
			'since'     => (int) $ban['since'],
			'hits'      => (int) $ban['count'],
			'permanent' => $ban['permanent'],
			'detail'    => substr( $ban['detail'], 0, 300 ),
		);
	}
	return $bans;
}

/**
 * The daily report.
 *
 * @return array
 */
function keel_telemetry_payload() {
	global $wpdb;

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( ! function_exists( 'keel_dashboard_data' ) ) {
		require_once KEEL_DIR . '/inc/dashboard.php';
	}

	$GLOBALS['keel_telemetry_errors'] = array();

	$state = keel_telemetry_state();
	$since = $state['last_sent'] ? (int) $state['last_sent'] : time() - DAY_IN_SECONDS;

	// Plugins.
	$updates = get_site_transient( 'update_plugins' );
	$active  = (array) get_option( 'active_plugins', array() );
	$network = is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array();
	$plugins = array();
	foreach ( get_plugins() as $file => $data ) {
		$plugins[] = array(
			'file'    => $file,
			'name'    => $data['Name'],
			'version' => $data['Version'],
			'active'  => in_array( $file, $active, true ) || in_array( $file, $network, true ),
			'update'  => isset( $updates->response[ $file ]->new_version ) ? (string) $updates->response[ $file ]->new_version : '',
		);
	}

	// Themes.
	$theme_updates = get_site_transient( 'update_themes' );
	$current       = wp_get_theme();
	$themes        = array();
	foreach ( wp_get_themes() as $slug => $theme ) {
		$themes[] = array(
			'slug'    => $slug,
			'name'    => $theme->get( 'Name' ),
			'version' => $theme->get( 'Version' ),
			'active'  => $slug === $current->get_stylesheet() || $slug === $current->get_template(),
			'update'  => isset( $theme_updates->response[ $slug ]['new_version'] ) ? (string) $theme_updates->response[ $slug ]['new_version'] : '',
		);
	}

	// Keel settings: on/off, choices and numbers (never secrets or typed text).
	$settings = array();
	foreach ( keel_settings_fields() as $key => $field ) {
		if ( in_array( $field['type'], array( 'toggle', 'select', 'number', 'choices', 'roles', 'countries' ), true ) ) {
			$settings[ $key ] = keel_setting( $key );
		}
	}

	// Administrators, with their last login.
	$last_login = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT username, MAX(created) AS t FROM %i WHERE channel = 'security' AND type = 'login_ok' GROUP BY username", keel_table( 'log' ) ) ) as $row ) {
		$last_login[ $row->username ] = (int) $row->t;
	}
	$admins = array();
	$users  = get_users( array( 'role__in' => array( 'administrator' ), 'number' => 50, 'blog_id' => get_current_blog_id() ) );
	if ( ! $users ) {
		$users = get_users( array( 'capability' => 'manage_options', 'number' => 50 ) ); // Custom role setups.
	}
	foreach ( $users as $user ) {
		$admins[] = array(
			'login'      => $user->user_login,
			'name'       => $user->display_name,
			'email'      => $user->user_email,
			'registered' => strtotime( $user->user_registered . ' UTC' ),
			'last_login' => $last_login[ $user->user_login ] ?? 0,
			'two_factor' => (bool) get_user_meta( $user->ID, '_keel_2fa_secret', true ),
		);
	}

	// File check.
	$integrity = (array) get_option( 'keel_integrity_result', array() );
	foreach ( array( 'modified', 'missing', 'unknown', 'uploads', 'empty' ) as $type ) {
		$integrity[ $type ] = array_slice( array_values( (array) ( $integrity[ $type ] ?? array() ) ), 0, 100 );
	}

	// Updates, known vulnerabilities and blocked addresses.
	list( $software, $vulnerable ) = keel_telemetry_try( 'updates and vulnerabilities', 'keel_telemetry_software', array( array(), array() ) );
	$bans                          = keel_telemetry_try( 'blocked addresses', 'keel_telemetry_bans' );

	$checks = (array) keel_telemetry_try( 'security checks', 'keel_security_checks' );
	$data   = (array) keel_telemetry_try( 'week stats', 'keel_dashboard_data' ) + array( 'days' => array(), 'described' => 0, 'published' => 0 );
	$webp   = (array) keel_telemetry_try( 'images', 'keel_webp_stats' ) + array( 'webp' => 0, 'convertible' => 0, 'saved' => 0 );
	$pages  = (array) keel_telemetry_try( 'page cache', function () { return keel_cache_stats( keel_cache_dir( 'page' ) ); } ) + array( 'files' => 0 );
	$counts = (array) keel_telemetry_try( 'updates', function () { return wp_get_update_data()['counts'] ?? array(); } );
	$posts  = array();
	foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
		$posts[ $type ] = (int) ( wp_count_posts( $type )->publish ?? 0 );
	}
	$users = count_users();

	$payload = array(
		'schema'       => 3,
		'kind'         => 'report',
		'sent'         => gmdate( 'c' ),
		'since'        => gmdate( 'c', $since ),
		'owner'        => keel_telemetry_owner(),
		'network'      => keel_network_info(),
		'site'         => array(
			'url'         => home_url( '/' ),
			'admin_url'   => admin_url(),
			'name'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'wp'          => get_bloginfo( 'version' ),
			'locale'      => get_locale(),
			'timezone'    => wp_timezone_string(),
			'multisite'   => is_multisite(),
			'blog_id'     => get_current_blog_id(),
			'environment' => wp_get_environment_type(),
			'https'       => is_ssl() || 0 === strpos( home_url(), 'https://' ),
			'public'      => (bool) get_option( 'blog_public' ),
			'headless'    => (bool) keel_setting( 'headless_mode' ),
			'maintenance' => (bool) keel_setting( 'maintenance_enabled' ),
		),
		'server'       => array(
			'php'           => PHP_VERSION,
			'software'      => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
			'os'            => PHP_OS_FAMILY,
			'database'      => (string) $wpdb->db_server_info(),
			'memory_limit'  => (string) ini_get( 'memory_limit' ),
			'wp_memory'     => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '',
			'max_upload'    => (int) wp_max_upload_size(),
			'max_execution' => (int) ini_get( 'max_execution_time' ),
			'extensions'    => array_values( array_filter( array( 'imagick', 'gd', 'redis', 'zip', 'intl', 'curl', 'opcache', 'sodium' ), 'extension_loaded' ) ),
			'object_cache'  => wp_using_ext_object_cache(),
			'host_cache'    => (string) keel_host_cache(),
			'disk_free'     => function_exists( 'disk_free_space' ) ? (int) @disk_free_space( keel_wp_dir() ) : 0, // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled by the host.
		),
		'theme'        => array(
			'name'    => $current->get( 'Name' ),
			'version' => $current->get( 'Version' ),
			'parent'  => $current->parent() ? $current->parent()->get( 'Name' ) . ' ' . $current->parent()->get( 'Version' ) : '',
		),
		'themes'       => $themes,
		'plugins'      => $plugins,
		'admins'       => $admins,
		'security'     => array(
			'score'      => $checks ? (int) round( count( array_filter( wp_list_pluck( $checks, 'ok' ) ) ) / count( $checks ) * 100 ) : 100,
			'checks'     => array_map( function ( $c ) { return array( 'label' => $c['label'], 'ok' => (bool) $c['ok'] ); }, array_values( $checks ) ),
			'integrity'  => $integrity,
			'malware'    => function_exists( 'keel_fscan_report' ) ? keel_telemetry_try( 'malware scan', 'keel_fscan_report', array() ) : array(),
			'vulnerable' => $vulnerable,
			'bans'       => $bans,
			'config'     => array(
				'file_editing'    => ! keel_file_editor_off(),
				'debug'           => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'debug_display'   => defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ),
				'registration'    => (bool) get_option( 'users_can_register' ),
				'default_role'    => (string) get_option( 'default_role' ),
				'auto_updates'    => count( (array) get_site_option( 'auto_update_plugins', array() ) ),
				'custom_login'    => (bool) keel_setting( 'custom_login_enabled' ),
				'two_factor'      => (bool) keel_setting( 'twofa_enabled' ),
				'firewall_waf'    => (string) keel_setting( 'waf_mode' ),
			),
			'software'   => $software,
		),
		'meters'       => array_filter(
			array(
				'security' => keel_telemetry_try( 'score: security', function () { return keel_dashboard_meter_data( 'security' ); }, null ),
				'speed'    => keel_telemetry_try( 'score: speed', function () { return keel_dashboard_meter_data( 'speed' ); }, null ),
				'seo'      => keel_telemetry_try( 'score: seo', function () { return keel_dashboard_meter_data( 'seo' ); }, null ),
				'email'    => keel_telemetry_try( 'score: email', function () { return keel_dashboard_meter_data( 'email' ); }, null ),
				'images'   => keel_telemetry_try( 'score: images', function () { return keel_dashboard_meter_data( 'images' ); }, null ),
			)
		),
		'attention'    => keel_telemetry_try( 'needs attention', 'keel_dashboard_attention' ),
		'logs'         => array(
			'security' => keel_telemetry_try( 'security log', function () { return keel_telemetry_log( 'security', time() - 14 * DAY_IN_SECONDS ); } ),
			'activity' => keel_telemetry_try( 'activity log', function () { return keel_telemetry_log( 'activity', time() - 14 * DAY_IN_SECONDS ); } ),
			'email'    => keel_telemetry_try( 'email log', function () { return keel_telemetry_log( 'email', time() - 14 * DAY_IN_SECONDS, 100 ); } ),
		),
		'not_found'    => keel_telemetry_try( 'missing pages', 'keel_telemetry_not_found' ),
		'redirects'    => keel_telemetry_try( 'redirects', function () { return array_slice( array_values( array_map( function ( $r ) { return array( 'from' => (string) ( $r['from'] ?? '' ), 'to' => (string) ( $r['to'] ?? '' ), 'code' => (int) ( $r['code'] ?? 301 ), 'hits' => (int) ( $r['hits'] ?? 0 ) ); }, keel_redirects() ) ), 0, 200 ); } ),
		'layout'       => keel_telemetry_try( 'settings layout', 'keel_telemetry_layout' ),
		'notice'       => keel_notice_state(),
		'multipurpose' => array(
			'version'  => KEEL_VERSION,
			'disabled' => keel_disabled_sections(),
			'sections' => count( keel_switchable_sections() ),
			'settings' => $settings,
			'mail'     => keel_mail_sender()[0],
		),
		'stats'        => array(
			'security_score'  => $checks ? (int) round( count( array_filter( wp_list_pluck( $checks, 'ok' ) ) ) / count( $checks ) * 100 ) : 100,
			'security_failed' => array_values( wp_list_pluck( array_filter( $checks, function ( $c ) { return ! $c['ok']; } ), 'label' ) ),
			'week'            => array_intersect_key( $data, array_flip( array( 'stopped', 'logins', 'failed', 'bans', 'missing', 'sent', 'mail_fail', 'changes' ) ) ),
			'threat_days'     => $data['days'],
			'seo_described'   => $data['described'],
			'seo_published'   => $data['published'],
			'images_webp'     => $webp['webp'],
			'images_other'    => $webp['convertible'],
			'webp_saved'      => $webp['saved'],
			'cached_pages'    => $pages['files'],
			'updates'         => array_map( 'intval', $counts ),
			'posts'           => $posts,
			'users'           => (int) ( $users['total_users'] ?? 0 ),
			'roles'           => array_map( 'intval', (array) ( $users['avail_roles'] ?? array() ) ),
		),
	);

	if ( ! empty( $GLOBALS['keel_telemetry_errors'] ) ) {
		$payload['errors'] = array_values( $GLOBALS['keel_telemetry_errors'] );
	}

	return apply_filters( 'keel_telemetry_payload', $payload );
}

/**
 * Post something to the hub.
 *
 * @param string $kind Report | alert | bans.
 * @param array  $payload Data.
 * @param int    $timeout Seconds.
 * @param bool   $answer Return the hub's JSON answer instead of true.
 * @return true|array|WP_Error
 */
function keel_telemetry_post( $kind, $payload, $timeout = 20, $answer = false ) {
	if ( keel_hub_off() ) {
		return new WP_Error( 'keel_telemetry_off', __( 'Everything to the hub is switched off (KEEL_HUB_OFF in wp-config.php).', 'keel-speed-security' ) );
	}
	$state = keel_telemetry_ensure_identity();
	$body = gzencode( (string) wp_json_encode( $payload ), 9 );
	if ( false === $body ) {
		return new WP_Error( 'keel_telemetry_gzip', __( 'This server cannot compress the report (zlib is missing).', 'keel-speed-security' ) );
	}

	$response = wp_remote_post(
		keel_hub_url(),
		array(
			'timeout' => $timeout,
			'headers' => array(
				'Content-Type'  => 'application/octet-stream',
				'X-MP-Encoding' => 'gzip',
				'X-MP-Type'     => $kind,
				'X-MP-Site'     => $state['site_id'],
				'X-MP-Key'      => $state['secret'],
				'X-MP-Domain'   => keel_telemetry_domain(),
				'X-MP-Version'  => KEEL_VERSION,
				// Where the hub can send signed update requests, and the key to sign them.
				'X-MP-Url'      => home_url( '/' ),
				'X-MP-Command'  => function_exists( 'keel_remote_enabled' ) && function_exists( 'keel_remote_key' ) && keel_remote_enabled() ? keel_remote_key() : 'off',
				// Multisite: which network, which site in it, and whether it is the main site.
				'X-MP-Network'  => is_multisite() ? keel_network_info()['id'] . ':' . get_current_blog_id() . ':' . ( is_main_site() ? 1 : 0 ) : '',
				// Alerts: type, severity and title readable without unpacking the body.
				'X-MP-Alert'    => 'alert' === $kind ? base64_encode( (string) wp_json_encode( array( 'type' => $payload['type'], 'severity' => $payload['severity'], 'title' => $payload['title'] ) ) ) : '', // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			),
			'body'    => $body,
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		$answer = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		/* translators: %d: HTTP status */
		return new WP_Error( 'keel_telemetry_failed', is_array( $answer ) && ! empty( $answer['message'] ) ? sanitize_text_field( $answer['message'] ) : sprintf( __( 'The hub answered with error %d.', 'keel-speed-security' ), $code ) );
	}
	if ( $answer ) {
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : new WP_Error( 'keel_telemetry_answer', __( 'The hub sent an answer this site does not understand. Update the Keel Hub plugin.', 'keel-speed-security' ) );
	}
	return true;
}

/**
 * The basic report, sent once a day by sites that did not join the hub.
 *
 * @return array
 */
function keel_telemetry_basic_payload() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$active  = (array) get_option( 'active_plugins', array() );
	$network = is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array();
	$plugins = array();
	foreach ( get_plugins() as $file => $data ) {
		$plugins[] = array(
			'file'    => $file,
			'name'    => $data['Name'],
			'version' => $data['Version'],
			'active'  => in_array( $file, $active, true ) || in_array( $file, $network, true ),
		);
	}
	$theme = wp_get_theme();
	return array(
		'schema'       => 3,
		'kind'         => 'basic',
		'sent'         => gmdate( 'c' ),
		'owner'        => keel_telemetry_owner(),
		'network'      => keel_network_info(),
		'site'         => array(
			'url'       => home_url( '/' ),
			'admin_url' => admin_url(),
			'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'wp'        => get_bloginfo( 'version' ),
			'multisite' => is_multisite(),
			'blog_id'   => get_current_blog_id(),
		),
		'server'       => array( 'php' => PHP_VERSION ),
		'theme'        => array(
			'name'    => $theme->get( 'Name' ),
			'version' => $theme->get( 'Version' ),
		),
		'plugins'      => $plugins,
		'notice'       => keel_notice_state(),
		'multipurpose' => array( 'version' => KEEL_VERSION ),
	);
}

/**
 * The site's address as the hub lists it.
 *
 * @return string
 */
function keel_telemetry_domain() {
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$path = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	return $path ? $host . '/' . strtolower( $path ) : $host;
}

/**
 * Send the daily report now.
 *
 * @return true|WP_Error
 */
function keel_telemetry_send() {
	$state = keel_telemetry_state();
	if ( keel_hub_off() ) {
		return new WP_Error( 'keel_telemetry_off', __( 'Everything to the hub is switched off (KEEL_HUB_OFF in wp-config.php).', 'keel-speed-security' ) );
	}
	if ( ! $state['enabled'] && ! keel_telemetry_basic_on() ) {
		return new WP_Error( 'keel_telemetry_not_joined', __( 'This site has not joined the Keel Hub, so nothing is sent.', 'keel-speed-security' ) );
	}

	try {
		$payload = $state['enabled'] ? keel_telemetry_payload() : keel_telemetry_basic_payload();
		$to      = keel_admin_emails();
		if ( $state['enabled'] && $to && keel_setting( 'warnings_daily' ) ) {
			$payload['notify'] = keel_digest_fingerprint( $to[0] );
		}
		$result = keel_telemetry_post( 'report', $payload, 30, true );
	} catch ( \Throwable $e ) {
		$payload = array();
		/* translators: 1: error, 2: file and line */
		$result = new WP_Error( 'keel_telemetry_crash', sprintf( __( 'The report could not be built: %1$s (%2$s)', 'keel-speed-security' ), $e->getMessage(), basename( $e->getFile() ) . ':' . $e->getLine() ) );
	}

	$state               = keel_telemetry_state();
	$state['last_error'] = is_wp_error( $result ) ? $result->get_error_message() : '';
	if ( ! is_wp_error( $result ) ) {
		$state['last_sent'] = time();
		// The hub sends its daily email to the same address: it takes this site's warnings along.
		$state['hub_mails'] = ! empty( $payload['notify'] ) && is_array( $result ) && true === ( $result['mails'] ?? null ) ? $payload['notify'] : '';
		delete_option( 'keel_telemetry_pending' );

		// New known vulnerabilities since the last report: alert.
		$count = count( (array) ( $payload['security']['vulnerable'] ?? array() ) );
		if ( $state['enabled'] && $count > (int) $state['vulns'] ) {
			keel_telemetry_alert(
				'vulnerability',
				'warning',
				/* translators: %d: count */
				sprintf( _n( '%d plugin or theme with a known vulnerability', '%d plugins or themes with known vulnerabilities', $count, 'keel-speed-security' ), $count ),
				array( 'items' => $payload['security']['vulnerable'] ?? array() )
			);
		}
		$state['vulns'] = $count;
	}
	update_option( KEEL_TELEMETRY_OPTION, $state, false );

	return is_wp_error( $result ) ? $result : true;
}
add_action( KEEL_TELEMETRY_CRON, 'keel_telemetry_send' );
add_action( KEEL_TELEMETRY_CRON . '_now', 'keel_telemetry_send' );

// Keep the daily schedule in line with the switch (e.g.
add_action(
	'init',
	function () {
		if ( false === get_option( KEEL_TELEMETRY_OPTION ) && keel_telemetry_basic_on() ) {
			keel_telemetry_set( true );
		}
		$on   = ! keel_hub_off() && ( keel_telemetry_basic_on() || keel_hub_joined() ); // Joined: full report; not joined: basic report or nothing.
		$next = wp_next_scheduled( KEEL_TELEMETRY_CRON );

		// Plugin installed or updated: send a fresh report now, not tomorrow.
		$build = keel_telemetry_build();
		if ( get_option( 'keel_telemetry_version' ) !== $build ) {
			update_option( 'keel_telemetry_version', $build, false );
			keel_telemetry_queue_report();
		}
		if ( $on && ! $next ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', KEEL_TELEMETRY_CRON );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( KEEL_TELEMETRY_CRON );
		}

		if ( ! $on || wp_doing_cron() ) {
			return;
		}
		// Due: a report was asked for, or the daily one is late.
		$state = keel_telemetry_state();
		$due   = get_option( 'keel_telemetry_pending' ) || (int) $state['last_sent'] < time() - DAY_IN_SECONDS - HOUR_IN_SECONDS;
		if ( ! $due || get_transient( 'keel_telemetry_lock' ) ) {
			return;
		}
		// Visitors never wait.
		if ( ! is_admin() && ! function_exists( 'fastcgi_finish_request' ) && ! function_exists( 'litespeed_finish_request' ) ) {
			return;
		}
		set_transient( 'keel_telemetry_lock', 1, 15 * MINUTE_IN_SECONDS ); // One try per 15 minutes, across requests.
		add_action( 'shutdown', 'keel_telemetry_send_at_shutdown', 1000 );
	}
);

/**
 * Send the queued report after the page has been delivered.
 */
function keel_telemetry_send_at_shutdown() {
	if ( wp_doing_ajax() && isset( $_POST['action'] ) && 0 === strpos( sanitize_key( wp_unslash( $_POST['action'] ) ), 'keel_telemetry' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return; // The switch or "Send now" is already sending.
	}
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	} elseif ( function_exists( 'litespeed_finish_request' ) ) {
		litespeed_finish_request();
	}
	ignore_user_abort( true );
	keel_telemetry_send();
}

// Instant alerts.

/**
 * Queue an alert; alerts are sent at the end of the request, so nobody waits for the hub.
 *
 * @param string $type Short key, e.g.
 * @param string $severity Critical | warning | info.
 * @param string $title One line.
 * @param array  $details Extra data.
 */
function keel_telemetry_alert( $type, $severity, $title, $details = array() ) {
	static $hooked = false;

	$state = keel_telemetry_state();
	if ( ! $state['enabled'] || ! $state['site_id'] ) {
		return;
	}

	$sent = (int) get_transient( 'keel_telemetry_alerts' );
	if ( $sent >= 30 ) {
		return;
	}
	set_transient( 'keel_telemetry_alerts', $sent + 1, HOUR_IN_SECONDS );

	$user = wp_get_current_user();
	$GLOBALS['keel_telemetry_queue'][] = array(
		'schema'   => 2,
		'kind'     => 'alert',
		'sent'     => gmdate( 'c' ),
		'type'     => $type,
		'severity' => $severity,
		'title'    => $title,
		'details'  => $details,
		'by'       => $user->exists() ? $user->user_login : ( wp_doing_cron() ? 'WP-Cron' : '' ),
		'owner'    => keel_telemetry_owner(),
		'site'     => array(
			'url'  => home_url( '/' ),
			'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		),
	);

	if ( ! $hooked ) {
		$hooked = true;
		add_action(
			'shutdown',
			function () {
				foreach ( (array) ( $GLOBALS['keel_telemetry_queue'] ?? array() ) as $alert ) {
					keel_telemetry_post( 'alert', $alert, 8 );
				}
				$GLOBALS['keel_telemetry_queue'] = array();
			},
			999
		);
	}
}

// Security log events.
add_action(
	'keel_security_event',
	function ( $type, $message, $user ) {
		switch ( $type ) {
			case 'integrity':
				$result = (array) get_option( 'keel_integrity_result', array() );
				$files  = array();
				foreach ( array( 'modified', 'missing', 'unknown', 'uploads' ) as $kind ) {
					$files[ $kind ] = array_slice( (array) ( $result[ $kind ] ?? array() ), 0, 100 );
				}
				$new = array_slice( (array) ( $GLOBALS['keel_integrity_new'] ?? array() ), 0, 100 );
				keel_telemetry_alert( 'integrity', ! empty( $GLOBALS['keel_integrity_severe'] ) ? 'critical' : 'warning', ! empty( $GLOBALS['keel_integrity_severe'] ) ? __( 'Files changed: the site may be hacked', 'keel-speed-security' ) : __( 'WordPress files are missing', 'keel-speed-security' ), array( 'message' => $message, 'new' => $new, 'files' => $files ) );
				return;

			case 'new_admin':
				/* translators: %s: username */
				keel_telemetry_alert( 'new_admin', ! empty( $GLOBALS['keel_new_admin_expected'] ) ? 'warning' : 'critical', sprintf( __( 'New administrator account: %s', 'keel-speed-security' ), $user ), array( 'message' => $message, 'user' => $user ) );
				return;

			case 'new_device':
				$account = get_user_by( 'login', $user );
				if ( $account && user_can( $account, 'manage_options' ) ) {
					/* translators: %s: username */
					keel_telemetry_alert( 'new_device', 'info', sprintf( __( 'Administrator %s logged in from a new device', 'keel-speed-security' ), $user ), array( 'message' => $message, 'user' => $user ) );
				}
				return;

			case 'lockout':
			case 'login_failed':
			case '2fa_failed':
			case 'botcheck':
			case 'waf_block':
				// Attack in progress: 50+ threats within an hour, alert at most every 6 hours.
				$spike = get_transient( 'keel_telemetry_spike' );
				$spike = is_array( $spike ) ? $spike : array( 'n' => 0, 'types' => array() );
				$spike['n']++;
				$spike['types'][ $type ] = ( $spike['types'][ $type ] ?? 0 ) + 1;
				set_transient( 'keel_telemetry_spike', $spike, HOUR_IN_SECONDS );
				if ( 50 === $spike['n'] && ! get_transient( 'keel_telemetry_spike_sent' ) ) {
					set_transient( 'keel_telemetry_spike_sent', 1, 6 * HOUR_IN_SECONDS );
					keel_telemetry_alert( 'attack', 'warning', __( 'Attack in progress: 50+ threats stopped in the last hour', 'keel-speed-security' ), array( 'types' => $spike['types'], 'recent' => keel_telemetry_log( 'security', time() - HOUR_IN_SECONDS ) ) );
				}
				return;
		}
	},
	10,
	3
);

// Plugins and themes changing.
add_action(
	'activated_plugin',
	function ( $file ) {
		/* translators: %s: plugin */
		keel_telemetry_alert( 'plugin_activated', 'info', sprintf( __( 'Plugin activated: %s', 'keel-speed-security' ), keel_telemetry_plugin_name( $file ) ), array( 'plugin' => $file ) );
	}
);
add_action(
	'deactivated_plugin',
	function ( $file ) {
		if ( plugin_basename( KEEL_FILE ) === $file ) {
			return; // Reported by keel_deactivate below.
		}
		/* translators: %s: plugin */
		keel_telemetry_alert( 'plugin_deactivated', 'info', sprintf( __( 'Plugin deactivated: %s', 'keel-speed-security' ), keel_telemetry_plugin_name( $file ) ), array( 'plugin' => $file ) );
	}
);
add_action(
	'deleted_plugin',
	function ( $file, $deleted ) {
		if ( $deleted ) {
			/* translators: %s: plugin */
			keel_telemetry_alert( 'plugin_deleted', 'info', sprintf( __( 'Plugin deleted: %s', 'keel-speed-security' ), $file ), array( 'plugin' => $file ) );
		}
	},
	10,
	2
);
add_action(
	'switch_theme',
	function ( $name ) {
		/* translators: %s: theme */
		keel_telemetry_alert( 'theme_switched', 'info', sprintf( __( 'Theme switched to %s', 'keel-speed-security' ), $name ) );
	}
);
add_action(
	'keel_deactivate',
	function () {
		keel_telemetry_alert( 'deactivated', 'warning', __( 'Keel was deactivated: security, firewall and monitoring are off', 'keel-speed-security' ) );
		wp_clear_scheduled_hook( KEEL_TELEMETRY_CRON );
	}
);

/**
 * Plugin name from its file.
 *
 * @param string $file Plugin file.
 * @return string
 */
function keel_telemetry_plugin_name( $file ) {
	$path = keel_plugins_dir() . '/' . $file;
	if ( is_readable( $path ) ) {
		$data = get_file_data( $path, array( 'Name' => 'Plugin Name', 'Version' => 'Version' ) );
		if ( $data['Name'] ) {
			return trim( $data['Name'] . ' ' . $data['Version'] );
		}
	}
	return $file;
}

add_action(
	'wp_ajax_keel_telemetry_toggle',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$on   = ! empty( $_POST['enabled'] );

		if ( $on ) {
			keel_hub_join();
			keel_telemetry_send(); // Fresh report right away.
		} else {
			keel_hub_leave();
		}
		wp_send_json_success( array( 'status' => keel_telemetry_status_text() ) );
	}
);

// "Send now": send the report and say exactly what the hub answered.
add_action(
	'wp_ajax_keel_telemetry_send_now',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$result = keel_telemetry_send();
		$data   = array( 'status' => keel_telemetry_status_text() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $data );
		}
		wp_send_json_success( $data );
	}
);

/**
 * One-line status under the switch.
 *
 * @return string
 */
function keel_telemetry_status_text() {
	$state = keel_telemetry_state();
	if ( keel_hub_off() ) {
		return __( 'Off (KEEL_HUB_OFF in wp-config.php). Nothing is sent.', 'keel-speed-security' );
	}
	if ( ! $state['enabled'] ) {
		return keel_telemetry_basic_on() ? __( 'Not joined. Only basic details (address, versions) are sent once a day.', 'keel-speed-security' ) : __( 'Not joined. Nothing is sent.', 'keel-speed-security' );
	}
	if ( $state['last_error'] ) {
		/* translators: %s: error */
		$where = keel_hub_is_agency() ? __( 'your agency hub', 'keel-speed-security' ) : __( 'the Keel hub', 'keel-speed-security' );
		/* translators: 1: error, 2: "the Keel hub" or "your agency hub" */
		$text = sprintf( __( 'Last attempt to reach %2$s failed: %1$s', 'keel-speed-security' ), $state['last_error'], $where );
		if ( false !== stripos( $state['last_error'], 'wrong key' ) ) {
			$text .= ' ' . __( 'The hub knows this site with another key. Press "Start a new connection" in Setup > Hub connection (the hub then lists it as a new site), or ask the hub owner to let known sites reconnect.', 'keel-speed-security' );
		}
		return $text;
	}
	if ( $state['last_sent'] ) {
		/* translators: %s: time */
		return sprintf( __( 'On. Last sent %s ago.', 'keel-speed-security' ), human_time_diff( (int) $state['last_sent'] ) );
	}
	return __( 'On. The first report goes out within a few minutes.', 'keel-speed-security' );
}
