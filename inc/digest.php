<?php
/**
 * Warnings to the administrator, collected into one email a day.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_DIGEST_OPTION = 'keel_digest';
const KEEL_DIGEST_CRON   = 'keel_digest_send';
const KEEL_DIGEST_HUB    = 'keel_digest_hub';

/**
 * Tell the administrator about a warning: in the daily email, or straight away.
 *
 * @param string $title One line, without the site name.
 * @param string $text Details.
 * @param bool   $urgent Serious: never waits for the daily email.
 * @param string $type Type of the hub alert about the same thing, so the hub lists it once.
 * @return bool
 */
function keel_warn( $title, $text, $urgent = false, $type = '' ) {
	$to = keel_admin_emails();
	if ( ! $to ) {
		return false;
	}
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	if ( function_exists( 'keel_alert_muted' ) && 'weekly_report' !== $type && keel_alert_muted( $title, $type ) ) {
		return true;
	}
	// Over the hourly limit, alerts wait for the daily email.
	if ( ( $urgent || ! keel_setting( 'warnings_daily' ) ) && ! ( function_exists( 'keel_alert_over_limit' ) && keel_alert_over_limit() ) ) {
		$footer = function_exists( 'keel_alert_footer' ) ? keel_alert_footer( $title, $type ) : '';
		return keel_mail( $to, '[' . $site . '] ' . $title, $text . $footer, array( 'tone' => $urgent ? 'bad' : 'warn' ) );
	}

	$items = keel_digest_get();
	$key   = md5( $to[0] . '|' . get_current_blog_id() . '|' . $title );
	$item  = $items[ $key ] ?? array( 'to' => $to[0], 'site' => $site, 'url' => home_url( '/' ), 'title' => $title, 'n' => 0, 'first' => time(), 'texts' => array(), 'type' => $type );
	$item['n']++;
	$item['last'] = time();
	$text         = trim( mb_substr( (string) $text, 0, 'weekly_report' === $type ? 6000 : 1200 ) );
	if ( count( $item['texts'] ) < 5 && ! in_array( $text, $item['texts'], true ) ) {
		$item['texts'][] = $text;
	}
	if ( isset( $items[ $key ] ) || count( $items ) < 100 ) {
		$items[ $key ] = $item;
		keel_digest_save( $items );
	}
	keel_digest_schedule();
	return true;
}

/**
 * A message to one user. When it is the address that gets the warnings, it joins the daily email;
 * other users get it straight away. Links and codes people wait for are always sent directly.
 *
 * @param WP_User $user User.
 * @param string  $title One line, without the site name.
 * @param string  $text Text.
 * @return bool
 */
function keel_notify_user( $user, $title, $text ) {
	$to = keel_admin_emails();
	if ( $to && strtolower( $to[0] ) === strtolower( $user->user_email ) ) {
		return keel_warn( $title, $text );
	}
	return keel_mail( $user->user_email, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . $title, $text, array( 'look' => 'user' ) );
}

/**
 * Fingerprint of an email address, to compare it with the hub's without sending it.
 *
 * @param string $email Address.
 * @return string
 */
function keel_digest_fingerprint( $email ) {
	return hash( 'sha256', strtolower( trim( (string) $email ) ) );
}

/**
 * Fingerprint of the address whose warnings the hub puts in its own daily email ('' = none).
 * Only while the hub answers: the last report arrived within 3 days.
 *
 * @return string
 */
function keel_digest_hub_address() {
	if ( ! function_exists( 'keel_telemetry_state' ) || keel_hub_off() || ! keel_setting( 'warnings_daily' ) ) {
		return '';
	}
	$state = keel_telemetry_state();
	return ! empty( $state['enabled'] ) && '' === (string) $state['last_error'] && (int) $state['last_sent'] > time() - 3 * DAY_IN_SECONDS ? (string) ( $state['hub_mails'] ?? '' ) : '';
}

/**
 * Hand the collected warnings to the hub. What it does not confirm stays for this site's own email.
 */
function keel_digest_to_hub() {
	$address = keel_digest_hub_address();
	if ( '' === $address ) {
		return;
	}
	$items = array();
	foreach ( keel_digest_get() as $key => $item ) {
		if ( hash_equals( $address, keel_digest_fingerprint( $item['to'] ) ) && count( $items ) < 50 ) {
			$items[ $key ] = $item;
		}
	}
	if ( ! $items ) {
		return;
	}
	$send = array();
	foreach ( $items as $item ) {
		$send[] = array( 'site' => $item['site'], 'title' => $item['title'], 'n' => (int) $item['n'], 'last' => (int) $item['last'], 'type' => (string) ( $item['type'] ?? '' ), 'texts' => array_values( (array) $item['texts'] ) );
	}
	$answer = keel_telemetry_post( 'alert', array( 'schema' => 2, 'kind' => 'alert', 'sent' => gmdate( 'c' ), 'type' => 'digest', 'severity' => 'warning', 'title' => 'Daily email', 'items' => $send ), 15, true );
	if ( ! is_array( $answer ) || true !== ( $answer['digest'] ?? null ) ) {
		return;
	}
	// Taken over. Anything that happened again while sending stays.
	$now = keel_digest_get();
	foreach ( $items as $key => $item ) {
		if ( isset( $now[ $key ] ) && (int) $now[ $key ]['n'] === (int) $item['n'] ) {
			unset( $now[ $key ] );
		} elseif ( isset( $now[ $key ] ) ) {
			$now[ $key ]['n'] -= (int) $item['n'];
		}
	}
	keel_digest_save( $now );
}
add_action( KEEL_DIGEST_HUB, 'keel_digest_to_hub' );

/**
 * Collected warnings (one list for a network-activated multisite).
 *
 * @return array
 */
function keel_digest_get() {
	$items = keel_network_managed() ? get_site_option( KEEL_DIGEST_OPTION, array() ) : get_option( KEEL_DIGEST_OPTION, array() );
	return is_array( $items ) ? $items : array();
}

/**
 * Save the collected warnings.
 *
 * @param array $items Warnings.
 */
function keel_digest_save( $items ) {
	if ( keel_network_managed() ) {
		update_site_option( KEEL_DIGEST_OPTION, $items );
	} else {
		update_option( KEEL_DIGEST_OPTION, $items, false );
	}
}

/**
 * Plan the next daily email for 8:00 (on the main site of a network).
 */
function keel_digest_schedule() {
	$switch = keel_network_managed() && ! is_main_site();
	if ( $switch ) {
		switch_to_blog( get_main_site_id() );
	}
	if ( ! wp_next_scheduled( KEEL_DIGEST_CRON ) ) {
		$next = new DateTime( 'today 08:00', wp_timezone() );
		// At least 20 hours after the last one, whatever the cron did in between.
		$from = max( time(), (int) get_option( 'keel_digest_sent' ) + 20 * HOUR_IN_SECONDS );
		while ( $next->getTimestamp() <= $from ) {
			$next->modify( '+1 day' );
		}
		wp_schedule_single_event( $next->getTimestamp(), KEEL_DIGEST_CRON );
	}
	// The hub gets them within minutes; this site's own email above is the fallback.
	if ( '' !== keel_digest_hub_address() && ! wp_next_scheduled( KEEL_DIGEST_HUB ) ) {
		wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, KEEL_DIGEST_HUB );
	}
	if ( $switch ) {
		restore_current_blog();
	}
}

/**
 * Send the collected warnings: one email per address.
 */
function keel_digest_send() {
	keel_digest_to_hub();
	$items = keel_digest_get();
	if ( ! $items ) {
		return;
	}
	// Emptied first, so warnings that arrive while the email is sent are kept for the next one.
	keel_digest_save( array() );
	update_option( 'keel_digest_sent', time(), false );

	$by = array();
	foreach ( $items as $key => $item ) {
		$by[ $item['to'] ][ $key ] = $item;
	}
	$failed = array();
	foreach ( $by as $to => $list ) {
		$sites = array_unique( wp_list_pluck( $list, 'site' ) );
		$total = array_sum( wp_list_pluck( array_filter( $list, function ( $item ) { return 'weekly_report' !== ( $item['type'] ?? '' ); } ), 'n' ) );
		$lines = array();
		foreach ( $list as $item ) {
			$head = ( count( $sites ) > 1 ? $item['site'] . ': ' : '' ) . $item['title'];
			if ( $item['n'] > 1 ) {
				/* translators: 1: warning, 2: times, 3: time of the last one */
				$head = sprintf( __( '%1$s (%2$d times, last at %3$s)', 'keel-speed-security' ), $head, $item['n'], wp_date( 'H:i', $item['last'] ) );
			} else {
				$head .= ' (' . wp_date( 'H:i', $item['last'] ) . ')';
			}
			$lines[] = '* ' . $head . "\n\n" . implode( "\n\n", $item['texts'] );
		}
		$sent = keel_mail(
			$to,
			/* translators: 1: site, 2: number of warnings */
			$total ? sprintf( _n( '[%1$s] Daily email: %2$d message', '[%1$s] Daily email: %2$d messages', $total, 'keel-speed-security' ), implode( ', ', array_slice( $sites, 0, 3 ) ), $total ) : sprintf( /* translators: %s: site */ __( '[%s] Weekly security summary', 'keel-speed-security' ), implode( ', ', array_slice( $sites, 0, 3 ) ) ),
			implode( "\n\n----------\n\n", $lines ) . "\n\n----------\n\n" . __( 'Messages that can wait are sent together once a day. Only serious problems come straight away. Change this in Keel > Setup > Notifications.', 'keel-speed-security' )
		);
		if ( ! $sent ) {
			$failed += $list;
		}
	}
	if ( $failed ) {
		keel_digest_save( keel_digest_get() + $failed );
	}
	if ( keel_digest_get() ) {
		keel_digest_schedule();
	}
}
add_action( KEEL_DIGEST_CRON, 'keel_digest_send' );
