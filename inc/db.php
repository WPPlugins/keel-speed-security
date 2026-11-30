<?php
/**
 * Database tables, the log API and privacy retention.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_DB_VERSION     = '4';
const KEEL_PRIVACY_CRON   = 'keel_privacy_cleanup';

/**
 * Full table name.
 *
 * @param string $name Log | bans | 404.
 * @return string
 */
function keel_table( $name ) {
	global $wpdb;
	// Multisite (network-activated): one bans table for the whole network.
	if ( 'bans' === $name && function_exists( 'keel_network_managed' ) && keel_network_managed() ) {
		return $wpdb->base_prefix . 'keel_bans';
	}
	return $wpdb->prefix . 'keel_' . $name;
}

/**
 * Create or update the tables.
 */
function keel_db_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset = $wpdb->get_charset_collate();

	dbDelta(
		'CREATE TABLE ' . keel_table( 'log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  channel varchar(20) NOT NULL,
  type varchar(40) NOT NULL DEFAULT '',
  created bigint(20) unsigned NOT NULL,
  ip varchar(45) NOT NULL DEFAULT '',
  anonymized tinyint(1) NOT NULL DEFAULT 0,
  username varchar(60) NOT NULL DEFAULT '',
  message text NOT NULL,
  extra longtext NULL,
  PRIMARY KEY  (id),
  KEY channel_created (channel,created),
  KEY created (created),
  KEY ip_created (ip,created)
) $charset;"
	);

	dbDelta(
		'CREATE TABLE ' . keel_table( 'bans' ) . " (
  ip varchar(45) NOT NULL,
  until bigint(20) unsigned NOT NULL,
  reason varchar(20) NOT NULL DEFAULT '',
  hits int(10) unsigned NOT NULL DEFAULT 0,
  created bigint(20) unsigned NOT NULL,
  permanent tinyint(1) NOT NULL DEFAULT 0,
  strikes text NULL,
  detail text NULL,
  reset_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (ip),
  KEY until (until)
) $charset;"
	);

	dbDelta(
		'CREATE TABLE ' . keel_table( '404' ) . " (
  path varchar(191) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  last_seen bigint(20) unsigned NOT NULL,
  referer varchar(255) NOT NULL DEFAULT '',
  sources text NULL,
  last_url varchar(500) NOT NULL DEFAULT '',
  last_agent varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (path),
  KEY last_seen (last_seen)
) $charset;"
	);

	// Email contents, one row per email log entry.
	dbDelta(
		'CREATE TABLE ' . keel_table( 'mail' ) . " (
  log_id bigint(20) unsigned NOT NULL,
  headers longtext NULL,
  body longtext NULL,
  is_html tinyint(1) NOT NULL DEFAULT 0,
  attachments text NULL,
  PRIMARY KEY  (log_id)
) $charset;"
	);

	update_option( 'keel_db_version', KEEL_DB_VERSION, true );
}

// Create the tables on activation, and whenever the plugin is updated.
add_action( 'keel_activate', 'keel_db_install' );
add_action(
	'init',
	function () {
		if ( get_option( 'keel_db_version' ) !== KEEL_DB_VERSION ) {
			keel_db_install();
		}
	},
	0
);

// Log API.

/**
 * Add a log entry.
 *
 * @param string $channel Security | activity | email.
 * @param string $type Event type within the channel.
 * @param string $message Human readable text.
 * @param string $username User login, if known.
 * @param array  $extra Extra data (stored as JSON).
 * @return int Entry ID (0 on failure).
 */
function keel_log_add( $channel, $type, $message, $username = '', $extra = array() ) {
	global $wpdb;

	$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		keel_table( 'log' ),
		array(
			'channel'  => sanitize_key( $channel ),
			'type'     => substr( sanitize_key( $type ), 0, 40 ),
			'created'  => time(),
			'ip'       => function_exists( 'keel_client_ip' ) ? keel_client_ip() : '',
			'username' => substr( sanitize_user( (string) $username ), 0, 60 ),
			'message'  => wp_strip_all_tags( (string) $message ),
			'extra'    => $extra ? wp_json_encode( $extra ) : null,
		),
		array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
	);

	return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Change an entry (e.g.
 *
 * @param int   $id Entry ID.
 * @param array $data Columns: type, message, extra (array).
 */
function keel_log_update( $id, $data ) {
	global $wpdb;

	if ( isset( $data['extra'] ) && is_array( $data['extra'] ) ) {
		$data['extra'] = wp_json_encode( $data['extra'] );
	}

	$wpdb->update( keel_table( 'log' ), array_intersect_key( $data, array_flip( array( 'type', 'message', 'extra' ) ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * One log entry.
 *
 * @param int $id Entry ID.
 * @return object|null
 */
function keel_log_get( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', keel_table( 'log' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $row ) {
		$row->extra = $row->extra ? (array) json_decode( $row->extra, true ) : array();
	}
	return $row;
}

/**
 * Search a log channel.
 *
 * @param string $channel Channel.
 * @param array  $args { search, type, since, page, per_page }.
 * @return array { rows: object[], total: int }.
 */
function keel_log_query( $channel, $args = array() ) {
	global $wpdb;

	$args = wp_parse_args( $args, array( 'search' => '', 'type' => '', 'types' => array(), 'not_types' => array(), 'since' => 0, 'page' => 1, 'per_page' => 50 ) );

	$where  = array( 'channel = %s' );
	$params = array( $channel );

	if ( $args['types'] ) {
		$where[] = 'type IN (' . implode( ',', array_fill( 0, count( $args['types'] ), '%s' ) ) . ')';
		$params  = array_merge( $params, array_values( $args['types'] ) );
	}
	if ( $args['not_types'] ) {
		$where[] = 'type NOT IN (' . implode( ',', array_fill( 0, count( $args['not_types'] ), '%s' ) ) . ')';
		$params  = array_merge( $params, array_values( $args['not_types'] ) );
	}
	if ( $args['type'] ) {
		$where[]  = 'type = %s';
		$params[] = $args['type'];
	}
	if ( $args['since'] ) {
		$where[]  = 'created >= %d';
		$params[] = (int) $args['since'];
	}
	if ( '' !== $args['search'] ) {
		$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		$where[]  = '(message LIKE %s OR username LIKE %s OR ip LIKE %s OR extra LIKE %s)';
		$params   = array_merge( $params, array( $like, $like, $like, $like ) );
	}

	$table = keel_table( 'log' );
	$sql   = implode( ' AND ', $where );
	$limit = max( 1, (int) $args['per_page'] );
	$skip  = ( max( 1, (int) $args['page'] ) - 1 ) * $limit;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is built above from fixed conditions with one placeholder per value in $params.
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", array_merge( array( $table ), $params ) ) );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( array( $table ), array_merge( $params, array( $limit, $skip ) ) ) ) );
	// phpcs:enable

	foreach ( $rows as $row ) {
		$row->extra = $row->extra ? (array) json_decode( $row->extra, true ) : array();
	}

	return array( 'rows' => $rows, 'total' => $total );
}

/**
 * Count entries, optionally by type and since a time.
 *
 * @param string $channel Channel.
 * @param string $type Type ('' = all).
 * @param int    $since Unix time.
 * @return int
 */
function keel_log_count( $channel, $type = '', $since = 0 ) {
	return keel_log_query( $channel, array( 'type' => $type, 'since' => $since, 'per_page' => 1 ) )['total'];
}

/**
 * Entries per type in a channel, optionally since a time.
 *
 * @param string $channel Channel.
 * @param int    $since Unix time (0 = all).
 * @return int[] Type => count.
 */
function keel_log_type_counts( $channel, $since = 0 ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT type, COUNT(*) AS n FROM %i WHERE channel = %s AND created >= %d GROUP BY type', keel_table( 'log' ), $channel, (int) $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[ $row->type ] = (int) $row->n;
	}
	return $out;
}

/**
 * Event types present in a channel (for the filter dropdown).
 *
 * @param string $channel Channel.
 * @return string[]
 */
function keel_log_types( $channel ) {
	global $wpdb;
	return $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT type FROM %i WHERE channel = %s ORDER BY type', keel_table( 'log' ), $channel ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Delete a whole channel.
 *
 * @param string $channel Channel.
 */
function keel_log_clear( $channel ) {
	global $wpdb;
	$wpdb->delete( keel_table( 'log' ), array( 'channel' => $channel ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( 'email' === $channel ) {
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', keel_table( 'mail' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}


// Privacy: retention + IP anonymising.

/**
 * Anonymise an IP address (keeps the network part, drops the device part).
 *
 * @param string $ip IP.
 * @return string
 */
function keel_anonymize_ip( $ip ) {
	if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		return preg_replace( '/\.\d+$/', '.0', $ip );
	}
	$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( false !== $packed && 16 === strlen( $packed ) ) {
		return inet_ntop( substr( $packed, 0, 6 ) . str_repeat( "\0", 10 ) );
	}
	return '';
}

/**
 * Where visitors to a missing address came from.
 *
 * @param object $row 404 row.
 * @return array
 */
function keel_404_sources( $row ) {
	$sources = isset( $row->sources ) && $row->sources ? json_decode( (string) $row->sources, true ) : array();
	$sources = is_array( $sources ) ? $sources : array();
	// Rows from before the list was kept: only the last address.
	if ( ! $sources && ! empty( $row->referer ) ) {
		$sources[ (string) $row->referer ] = array( 0, (int) $row->last_seen );
	}
	uasort(
		$sources,
		function ( $a, $b ) {
			return ( (int) $b[0] <=> (int) $a[0] ) ?: ( (int) $b[1] <=> (int) $a[1] );
		}
	);
	return $sources;
}

/**
 * Keep the 2,000 most recent missing addresses.
 */
function keel_404_trim() {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	$cutoff = $wpdb->get_var( $wpdb->prepare( 'SELECT last_seen FROM %i ORDER BY last_seen DESC LIMIT 1 OFFSET 2000', keel_table( '404' ) ) );
	if ( $cutoff ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen <= %d', keel_table( '404' ), $cutoff ) );
	}
	// phpcs:enable
}

/**
 * Daily: delete old entries, anonymise IPs, drop expired bans, trim the 404 list.
 */
function keel_privacy_cleanup() {
	global $wpdb;

	$log       = keel_table( 'log' );
	$retention = (int) keel_setting( 'log_retention_days' );
	$anon_days = (int) keel_setting( 'ip_anonymize_days' );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table names; values are prepared.
	if ( $retention > 0 ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %d', $log, time() - $retention * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( 'DELETE m FROM %i m LEFT JOIN %i l ON l.id = m.log_id WHERE l.id IS NULL', keel_table( 'mail' ), $log ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %d', keel_table( '404' ), time() - $retention * DAY_IN_SECONDS ) );
	}

	if ( $anon_days > 0 ) {
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, ip FROM %i WHERE anonymized = 0 AND ip <> '' AND created < %d LIMIT 1000", $log, time() - $anon_days * DAY_IN_SECONDS ) );
			foreach ( $rows as $row ) {
				$wpdb->update( $log, array( 'ip' => keel_anonymize_ip( $row->ip ), 'anonymized' => 1 ), array( 'id' => $row->id ) );
			}
		} while ( count( $rows ) === 1000 );
	}

	keel_404_trim();
	// phpcs:enable

	if ( function_exists( 'keel_firewall_cleanup' ) ) {
		keel_firewall_cleanup();
	}
}
add_action( KEEL_PRIVACY_CRON, 'keel_privacy_cleanup' );

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( KEEL_PRIVACY_CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', KEEL_PRIVACY_CRON );
		}
	}
);

add_action(
	'keel_deactivate',
	function () {
		wp_clear_scheduled_hook( KEEL_PRIVACY_CRON );
	}
);

/**
 * Label + colour for log event types.
 *
 * @param string $channel Channel.
 * @param string $type Type.
 * @return array { 0: state, 1: label }.
 */
function keel_admin_log_label( $channel, $type ) {
	$labels = array(
		'security' => array(
			'login_ok'     => array( 'ok', __( 'Login', 'keel-speed-security' ) ),
			'login_failed' => array( 'warn', __( 'Failed login', 'keel-speed-security' ) ),
			'login_hidden' => array( 'warn', __( 'Hidden login', 'keel-speed-security' ) ),
			'lockout'      => array( 'error', __( 'Blocked', 'keel-speed-security' ) ),
			'probe'        => array( 'warn', __( 'File probe', 'keel-speed-security' ) ),
			'blocked'      => array( 'error', __( 'Turned away', 'keel-speed-security' ) ),
			'2fa_failed'   => array( 'warn', __( '2FA failed', 'keel-speed-security' ) ),
			'2fa_enabled'  => array( 'ok', __( '2FA app on', 'keel-speed-security' ) ),
			'2fa_disabled' => array( 'warn', __( '2FA app off', 'keel-speed-security' ) ),
			'new_device'   => array( 'info', __( 'New device', 'keel-speed-security' ) ),
			'new_admin'    => array( 'error', __( 'New admin', 'keel-speed-security' ) ),
			'botcheck'     => array( 'warn', __( 'Bot stopped', 'keel-speed-security' ) ),
			'waf_block'    => array( 'error', __( 'Attack blocked', 'keel-speed-security' ) ),
			'waf_log'      => array( 'warn', __( 'Attack pattern', 'keel-speed-security' ) ),
			'integrity'    => array( 'error', __( 'File change', 'keel-speed-security' ) ),
			'hub_refused'  => array( 'error', __( 'Fake hub request', 'keel-speed-security' ) ),
			'hub_bans'     => array( 'info', __( 'Shared bans', 'keel-speed-security' ) ),
			'form_spam'    => array( 'warn', __( 'Form spam', 'keel-speed-security' ) ),
			'user_locked'  => array( 'error', __( 'Account locked', 'keel-speed-security' ) ),
			'account_attacked' => array( 'error', __( 'Account attacked', 'keel-speed-security' ) ),
			'magic_sent'   => array( 'info', __( 'Login link sent', 'keel-speed-security' ) ),
			'magic_login'  => array( 'ok', __( 'Login with a link', 'keel-speed-security' ) ),
			'untrusted_login' => array( 'warn', __( 'New device', 'keel-speed-security' ) ),
			'device_trusted' => array( 'ok', __( 'Device trusted', 'keel-speed-security' ) ),
			'session_hijack' => array( 'error', __( 'Stolen session', 'keel-speed-security' ) ),
			'password_expired' => array( 'info', __( 'Password too old', 'keel-speed-security' ) ),
			'scan_alert'   => array( 'error', __( 'Threat scan', 'keel-speed-security' ) ),
			'malware_found' => array( 'error', __( 'Malware found', 'keel-speed-security' ) ),
			'malware_cleaned' => array( 'ok', __( 'Malware cleaned', 'keel-speed-security' ) ),
			'admin_outside' => array( 'error', __( 'Administrator added outside WordPress', 'keel-speed-security' ) ),
			'tool'         => array( 'info', __( 'Security tool', 'keel-speed-security' ) ),
			'rate_limit'   => array( 'error', __( 'Too many requests', 'keel-speed-security' ) ),
			'php_fatal'    => array( 'error', __( 'PHP error', 'keel-speed-security' ) ),
			'password_forced' => array( 'info', __( 'New password required', 'keel-speed-security' ) ),
			'idle_logout'  => array( 'info', __( 'Logged out (idle)', 'keel-speed-security' ) ),
			'backup'       => array( 'ok', __( 'Backup', 'keel-speed-security' ) ),
			'backup_failed' => array( 'error', __( 'Backup failed', 'keel-speed-security' ) ),
		),
		'email'    => array(
			'sent'    => array( 'ok', __( 'Sent', 'keel-speed-security' ) ),
			'failed'  => array( 'error', __( 'Failed', 'keel-speed-security' ) ),
			'sending' => array( 'info', __( 'Unknown', 'keel-speed-security' ) ),
		),
	);
	return $labels[ $channel ][ $type ] ?? array( 'info', ucfirst( str_replace( '_', ' ', $type ) ) );
}
