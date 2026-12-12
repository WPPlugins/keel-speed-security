<?php
/**
 * Alert emails: a per-hour limit, "stop these emails" links, and the top lists of the summary email.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key of an alert kind: the type, or the title without numbers and addresses.
 *
 * @param string $title Title.
 * @param string $type Type.
 * @return string
 */
function keel_alert_key( $title, $type = '' ) {
	if ( '' !== $type ) {
		return 't_' . sanitize_key( $type );
	}
	$plain = preg_replace( array( '/\([^)]*\)/', '/[0-9a-f]*[:.][0-9a-f:.]+/i', '/\d+/' ), '', strtolower( (string) $title ) );
	return 'h_' . substr( md5( trim( preg_replace( '/\s+/', ' ', $plain ) ) ), 0, 12 );
}

/**
 * Whether the owner muted this kind of alert.
 *
 * @param string $title Title.
 * @param string $type Type.
 * @return bool
 */
function keel_alert_muted( $title, $type = '' ) {
	$muted = (array) get_option( 'keel_muted_alerts', array() );
	return isset( $muted[ keel_alert_key( $title, $type ) ] );
}

/**
 * Count one direct alert email; true when this hour's limit is reached.
 *
 * @return bool
 */
function keel_alert_over_limit() {
	$max = (int) keel_setting( 'alerts_per_hour' );
	if ( $max < 1 ) {
		return false;
	}
	$sent = array_filter( (array) get_option( 'keel_alert_sent', array() ), function ( $t ) { return $t > time() - HOUR_IN_SECONDS; } );
	if ( count( $sent ) >= $max ) {
		if ( ! get_transient( 'keel_alert_limit_note' ) ) {
			set_transient( 'keel_alert_limit_note', 1, HOUR_IN_SECONDS );
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			keel_mail(
				keel_admin_emails(),
				'[' . $site . '] ' . __( 'Too many alerts: the rest wait for the daily email', 'keel-speed-security' ),
				sprintf(
					/* translators: 1: count, 2: address */
					__( "Keel sent %1\$d alert emails within an hour. To keep your inbox usable, further alerts this hour are collected in tomorrow morning's email.\n\nWhat is happening right now: %2\$s", 'keel-speed-security' ),
					$max,
					keel_admin_url( 'firewall', 'traffic' )
				),
				array( 'tone' => 'warn' )
			);
		}
		return true;
	}
	$sent[] = time();
	update_option( 'keel_alert_sent', array_values( $sent ), false );
	return false;
}

/**
 * Footer lines for a direct alert: stop this kind, change all.
 *
 * @param string $title Title.
 * @param string $type Type.
 * @return string
 */
function keel_alert_footer( $title, $type = '' ) {
	$key = keel_alert_key( $title, $type );
	$url = add_query_arg(
		array(
			'action' => 'keel_mute_alert',
			'k'      => $key,
			't'      => rawurlencode( mb_substr( (string) $title, 0, 120 ) ),
			's'      => substr( hash_hmac( 'sha256', $key, wp_salt( 'auth' ) ), 0, 20 ),
		),
		admin_url( 'admin-post.php' )
	);
	return "\n\n---\n"
		/* translators: %s: address */
		. sprintf( __( 'Stop emails like this one: %s', 'keel-speed-security' ), $url ) . "\n"
		/* translators: %s: address */
		. sprintf( __( 'Choose which alerts you get: %s', 'keel-speed-security' ), keel_admin_url( 'setup', 'notifications' ) );
}

// Stop link: needs a logged-in administrator and one more click.
add_action(
	'admin_post_keel_mute_alert',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Log in as an administrator first, then open the link again.', 'keel-speed-security' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- signed link, then a nonce on the confirm form.
		$key   = isset( $_REQUEST['k'] ) ? sanitize_key( wp_unslash( $_REQUEST['k'] ) ) : '';
		$sig   = isset( $_REQUEST['s'] ) ? sanitize_key( wp_unslash( $_REQUEST['s'] ) ) : '';
		$title = isset( $_REQUEST['t'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_REQUEST['t'] ) ) ) : '';
		if ( '' === $key || ! hash_equals( substr( hash_hmac( 'sha256', $key, wp_salt( 'auth' ) ), 0, 20 ), $sig ) ) {
			wp_die( esc_html__( 'This link is not valid.', 'keel-speed-security' ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$form = '<form method="post"><input type="hidden" name="action" value="keel_mute_alert"><input type="hidden" name="k" value="' . esc_attr( $key ) . '"><input type="hidden" name="s" value="' . esc_attr( $sig ) . '"><input type="hidden" name="t" value="' . esc_attr( rawurlencode( $title ) ) . '">' . wp_nonce_field( 'keel_mute_alert', '_wpnonce', true, false )
				/* translators: %s: alert title */
				. '<p>' . esc_html( sprintf( __( 'Stop emails like "%s"? They stay in the Keel log, and you can turn them back on in Setup > Notifications.', 'keel-speed-security' ), $title ) ) . '</p><p><button class="button button-primary">' . esc_html__( 'Stop these emails', 'keel-speed-security' ) . '</button></p></form>';
			wp_die( $form, esc_html__( 'Stop these emails', 'keel-speed-security' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
		}
		check_admin_referer( 'keel_mute_alert' );
		// phpcs:enable
		$muted         = (array) get_option( 'keel_muted_alerts', array() );
		$muted[ $key ] = array( 'title' => $title, 'time' => time(), 'user' => wp_get_current_user()->user_login );
		update_option( 'keel_muted_alerts', $muted, false );
		wp_safe_redirect( keel_admin_url( 'setup', 'notifications', array( 'notice' => 'alert_muted' ) ) );
		exit;
	}
);

add_action(
	'keel_panel_extra_setup_notifications',
	function () {
		$muted = (array) get_option( 'keel_muted_alerts', array() );
		if ( ! $muted ) {
			return;
		}
		keel_admin_card_open( __( 'Stopped alerts', 'keel-speed-security' ), 'bell', __( 'Alerts you stopped from an email link. They are still written to the log.', 'keel-speed-security' ) );
		echo '<div class="st-table-wrap"><table class="st-table"><tbody>';
		foreach ( $muted as $key => $item ) {
			echo '<tr><td>' . esc_html( $item['title'] ) . '</td><td class="st-muted">' . esc_html( wp_date( get_option( 'date_format' ), (int) $item['time'] ) . ' · ' . $item['user'] ) . '</td><td class="num">';
			keel_admin_tool_button( 'keel_unmute_alert', __( 'Send again', 'keel-speed-security' ), 'small', '', array( 'key' => $key ) );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		keel_admin_card_close();
	}
);

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_unmute_alert'] = array( 'setup', 'notifications', function ( $post ) {
			$muted = (array) get_option( 'keel_muted_alerts', array() );
			unset( $muted[ sanitize_key( $post['key'] ?? '' ) ] );
			update_option( 'keel_muted_alerts', $muted, false );
			return 'alert_unmuted';
		} );
		return $tools;
	}
);
add_filter(
	'keel_admin_notices',
	function ( $notices ) {
		return $notices + array(
			'alert_muted'   => array( 'ok', __( 'Those emails are stopped. Turn them back on below.', 'keel-speed-security' ) ),
			'alert_unmuted' => array( 'ok', __( 'Those emails are sent again.', 'keel-speed-security' ) ),
		);
	}
);

// Summary email: top lists.

/**
 * Most blocked addresses and most tried usernames since a time.
 *
 * @param int $since Timestamp.
 * @return string[] Lines.
 */
function keel_report_top_lines( $since ) {
	global $wpdb;
	$types = keel_threat_types();
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$table = keel_table( 'log' );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in holds one placeholder per type.
	$ips   = $wpdb->get_results( $wpdb->prepare( "SELECT ip, COUNT(*) AS n FROM %i WHERE channel = 'security' AND created >= %d AND ip <> '' AND anonymized = 0 AND type IN ($in) GROUP BY ip ORDER BY n DESC LIMIT 10", array_merge( array( $table, $since ), $types ) ) );
	$names = $wpdb->get_results( $wpdb->prepare( "SELECT username, COUNT(*) AS n FROM %i WHERE channel = 'security' AND created >= %d AND type = 'login_failed' AND username <> '' GROUP BY username ORDER BY n DESC LIMIT 10", $table, $since ) );
	$paths = $wpdb->get_results( $wpdb->prepare( "SELECT message, COUNT(*) AS n FROM %i WHERE channel = 'security' AND created >= %d AND type = 'probe' GROUP BY message ORDER BY n DESC LIMIT 5", $table, $since ) );
	// phpcs:enable
	$lines = array();
	if ( $ips ) {
		$lines[] = '';
		$lines[] = __( 'TOP ATTACKERS', 'keel-speed-security' );
		foreach ( $ips as $row ) {
			$owner = get_transient( 'keel_rdap_' . md5( $row->ip ) );
			$host  = is_array( $owner ) ? trim( ( $owner['org'] ? $owner['org'] : $owner['name'] ) . ( $owner['country'] ? ', ' . $owner['country'] : '' ) ) : '';
			/* translators: 1: IP, 2: count */
			$lines[] = '- ' . sprintf( _n( '%1$s: %2$s event', '%1$s: %2$s events', (int) $row->n, 'keel-speed-security' ), $row->ip, number_format_i18n( (int) $row->n ) ) . ( $host ? ' (' . $host . ')' : '' );
		}
	}
	if ( $names ) {
		$lines[] = '';
		$lines[] = __( 'USERNAMES BOTS TRIED', 'keel-speed-security' );
		foreach ( $names as $row ) {
			$exists  = username_exists( $row->username );
			$lines[] = '- ' . $row->username . ': ' . number_format_i18n( (int) $row->n ) . ( $exists ? ' ' . __( '(a real account: make sure its password is strong)', 'keel-speed-security' ) : '' );
		}
	}
	if ( $paths ) {
		$lines[] = '';
		$lines[] = __( 'FILES BOTS LOOKED FOR', 'keel-speed-security' );
		foreach ( $paths as $row ) {
			$lines[] = '- ' . wp_strip_all_tags( $row->message ) . ' (' . number_format_i18n( (int) $row->n ) . ')';
		}
	}
	return $lines;
}
