<?php
/**
 * Weekly or monthly security email.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_REPORT_CRON     = 'keel_weekly_report';
const KEEL_REPORT_COUNTERS = 'keel_report_counters';

/**
 * Increment the weekly counter for an event type.
 *
 * @param string $type Event type.
 */
function keel_report_count( $type ) {
	$counters = get_option( KEEL_REPORT_COUNTERS, array() );
	$counters = is_array( $counters ) ? $counters : array();

	if ( empty( $counters['_since'] ) ) {
		$counters['_since'] = time();
	}
	$counters[ $type ] = (int) ( $counters[ $type ] ?? 0 ) + 1;

	update_option( KEEL_REPORT_COUNTERS, $counters, false );
}

/**
 * Report recipients.
 *
 * @return string[]
 */
function keel_report_recipients() {
	preg_match_all( '/[^\s,;]+@[^\s,;]+/', (string) keel_setting( 'report_recipients' ), $m );
	$emails = array_filter( $m[0], 'is_email' );
	return $emails ? array_values( $emails ) : keel_admin_emails();
}

/**
 * Plain-text report body.
 *
 * @return string
 */
function keel_report_body() {
	$c     = (array) get_option( KEEL_REPORT_COUNTERS, array() );
	$since = ! empty( $c['_since'] ) ? $c['_since'] : time() - WEEK_IN_SECONDS;
	$n     = function ( $key ) use ( $c ) {
		return number_format_i18n( (int) ( $c[ $key ] ?? 0 ) );
	};

	$lines   = array();
	$lines[] = sprintf( /* translators: 1: site, 2: from, 3: to */ __( 'Security summary for %1$s, %2$s to %3$s', 'keel-speed-security' ), home_url( '/' ), wp_date( 'j M', $since ), wp_date( 'j M Y' ) );
	$lines[] = '';
	$lines[] = __( 'ATTACKS', 'keel-speed-security' );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Failed logins: %s', 'keel-speed-security' ), $n( 'login_failed' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- IPs blocked (lockouts, fake usernames, file probing): %s', 'keel-speed-security' ), $n( 'lockout' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Attack patterns logged (not blocked): %s', 'keel-speed-security' ), $n( 'waf_log' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Bots stopped on login forms: %s', 'keel-speed-security' ), $n( 'botcheck' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Visits to the hidden login page: %s', 'keel-speed-security' ), $n( 'login_hidden' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Suspicious files asked for (probes): %s', 'keel-speed-security' ), $n( 'probe' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Blocked addresses turned away (counted once per hour): %s', 'keel-speed-security' ), $n( 'blocked' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Wrong two-factor codes: %s', 'keel-speed-security' ), $n( '2fa_failed' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- IPs blocked right now: %s', 'keel-speed-security' ), number_format_i18n( count( keel_firewall_bans() ) ) );
	$lines[] = '';
	$lines[] = __( 'ACCOUNTS', 'keel-speed-security' );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Successful logins: %s', 'keel-speed-security' ), $n( 'login_ok' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- Logins from new devices: %s', 'keel-speed-security' ), $n( 'new_device' ) );
	$lines[] = sprintf( /* translators: %s: value */ __( '- New administrators: %s', 'keel-speed-security' ), $n( 'new_admin' ) );

	$risky = keel_risky_admin_users();
	if ( $risky ) {
		$lines[] = sprintf( /* translators: %s: value */ __( '- WARNING: user(s) called %s exist. Replace them.', 'keel-speed-security' ), implode( ', ', wp_list_pluck( $risky, 'user_login' ) ) );
	}

	$lines[] = '';
	$lines[] = __( 'FILES AND SOFTWARE', 'keel-speed-security' );

	// Failed or missing backups, every week until they work again.
	$backup_errors = function_exists( 'keel_backup_last_text' ) ? (array) get_option( 'keel_backup_error', array() ) : array();
	foreach ( $backup_errors as $kind => $one ) {
		/* translators: 1: kind, 2: date, 3: error, 4: last good backup */
		$lines[] = sprintf( __( '- WARNING: %1$s backup failed (%2$s): %3$s %4$s', 'keel-speed-security' ), keel_backup_kind_label( $kind ), wp_date( 'j M Y', (int) ( $one['time'] ?? 0 ) ), $one['error'] ?? '', keel_backup_last_text( $kind ) );
	}

	if ( keel_setting( 'updates_check_enabled' ) ) {
		$software = keel_software_summary();
		$lines[]  = sprintf( /* translators: %s: value */ __( '- Outdated plugins/themes/WordPress: %d', 'keel-speed-security' ), $software['outdated'] );
		if ( keel_setting( 'wpscan_token' ) ) {
			$lines[] = sprintf( /* translators: %s: value */ __( '- With known vulnerabilities: %d', 'keel-speed-security' ), $software['vulnerable'] );
		}
	}

	$failed = array_filter(
		keel_security_checks(),
		function ( $check ) {
			return ! $check['ok'] && empty( $check['warn'] );
		}
	);
	if ( $failed ) {
		$lines[] = '';
		$lines[] = __( 'TO FIX', 'keel-speed-security' );
		foreach ( $failed as $check ) {
			$lines[] = '- ' . $check['label'] . ( ! empty( $check['help'] ) ? ': ' . $check['help'] : '' );
		}
	}

	if ( keel_setting( 'report_top' ) && function_exists( 'keel_report_top_lines' ) ) {
		$lines = array_merge( $lines, keel_report_top_lines( (int) $since ) );
	}

	$lines[] = '';
	$lines[] = sprintf( /* translators: %s: value */ __( 'Activity in wp-admin since then: %d event(s).', 'keel-speed-security' ), keel_log_count( 'activity', '', $since ) );
	$lines[] = '';
	$lines[] = sprintf( /* translators: %s: value */ __( 'Full details: %s', 'keel-speed-security' ), admin_url( 'admin.php?page=' . KEEL_ADMIN_SLUG ) );
	if ( 'free' === keel_edition() ) {
		$lines[] = '';
		$lines[] = (int) ( $c['waf_log'] ?? 0 )
			? sprintf( /* translators: %s: address */ __( 'Keel Pro, the separate paid plugin, can block the attack patterns above instead of only logging them: %s', 'keel-speed-security' ), keel_upgrade_url( 'report' ) )
			: sprintf( /* translators: %s: address */ __( 'Nightly backups, SMTP sending and one-click malware cleaning come with Keel Pro, a separate plugin: %s', 'keel-speed-security' ), keel_upgrade_url( 'report' ) );
	}

	return implode( "\n", $lines );
}

/**
 * Send the report and reset the counters.
 *
 * @param bool $reset Reset counters after sending.
 * @return bool
 */
function keel_report_send( $reset = true ) {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$sent = keel_mail(
		keel_report_recipients(),
		'[' . $site . '] ' . keel_report_title(),
		keel_report_body()
	);

	if ( $sent && $reset ) {
		update_option( KEEL_REPORT_COUNTERS, array( '_since' => time() ), false );
	}

	return $sent;
}

/**
 * Title of the summary email.
 *
 * @return string
 */
function keel_report_title() {
	return 'monthly' === keel_setting( 'report_every' ) ? __( 'Monthly security summary', 'keel-speed-security' ) : __( 'Weekly security summary', 'keel-speed-security' );
}

add_action(
	KEEL_REPORT_CRON,
	function () {
		// Monthly: only the first Monday of the month.
		if ( 'monthly' === keel_setting( 'report_every' ) && (int) wp_date( 'j' ) > 7 ) {
			return;
		}
		if ( ! keel_setting( 'warnings_daily' ) || keel_report_recipients() !== keel_admin_emails() ) {
			keel_report_send();
			return;
		}
		if ( keel_warn( keel_report_title(), keel_report_body(), false, 'weekly_report' ) ) {
			update_option( KEEL_REPORT_COUNTERS, array( '_since' => time() ), false );
		}
	}
);

add_action(
	'init',
	function () {
		$next = wp_next_scheduled( KEEL_REPORT_CRON );
		if ( keel_setting( 'report_enabled' ) && ! $next ) {
			// Monday 08:00 site time.
			$first = ( new DateTime( 'next monday 08:00', wp_timezone() ) )->getTimestamp();
			wp_schedule_event( $first, 'weekly', KEEL_REPORT_CRON );
		} elseif ( ! keel_setting( 'report_enabled' ) && $next ) {
			wp_clear_scheduled_hook( KEEL_REPORT_CRON );
		}
	}
);
