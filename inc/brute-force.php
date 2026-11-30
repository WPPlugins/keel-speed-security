<?php
/**
 * Local brute force protection, on top of the per-address limits in firewall.php.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_USER_LOCK_META    = '_keel_user_locked_until';
const KEEL_ACCOUNT_LOCK_META = '_keel_account_locked';

/**
 * Whether an account cannot log in with its password right now (brute force lock).
 *
 * @param int $user_id User.
 * @return int Lock end time, or 0.
 */
function keel_user_locked_until( $user_id ) {
	$until = (int) get_user_meta( $user_id, KEEL_USER_LOCK_META, true );
	return $until > time() ? $until : 0;
}

/**
 * Lift a brute force lock (Unlock button, login link, password reset).
 *
 * @param int $user_id User.
 */
function keel_user_unlock( $user_id ) {
	delete_user_meta( $user_id, KEEL_USER_LOCK_META );
	update_user_meta( $user_id, '_keel_user_lock_reset', time() ); // Older failures no longer count.
}

/**
 * How well an address is known for an account: 'device' (a trusted device of this account),
 * 'network' (an address or /24 network the owner logged in from), 'country' (a country they
 * logged in from) or '' (new).
 *
 * @param WP_User $user User.
 * @param string  $ip Address.
 * @return string
 */
function keel_account_known( $user, $ip ) {
	$name = defined( 'KEEL_DEVICE_COOKIE' ) ? KEEL_DEVICE_COOKIE : 'keel_device';
	if ( function_exists( 'keel_trusted_devices' ) && ! empty( $_COOKIE[ $name ] ) && function_exists( 'keel_device_listed' ) ) {
		if ( '' !== keel_device_listed( $user->ID, sanitize_key( wp_unslash( $_COOKIE[ $name ] ) ) ) ) {
			return 'device';
		}
	}
	$mine      = keel_ip_network( $ip );
	$countries = array();
	foreach ( (array) get_user_meta( $user->ID, '_keel_login_history', true ) as $login ) {
		$seen = (string) ( $login['ip'] ?? '' );
		if ( '' === $seen ) {
			continue;
		}
		if ( $seen === $ip || ( '' !== $mine && keel_ip_network( $seen ) === $mine ) ) {
			return 'network';
		}
		if ( function_exists( 'keel_country_for_ip' ) ) {
			$countries[ (string) keel_country_for_ip( $seen ) ] = 1;
		}
	}
	unset( $countries[''] );
	if ( $countries && function_exists( 'keel_country_for_ip' ) && isset( $countries[ (string) keel_country_for_ip( $ip ) ] ) ) {
		return 'country';
	}
	return '';
}

/**
 * First part of an address: /24 for IPv4, /48 for IPv6.
 *
 * @param string $ip Address.
 * @return string Hex, or ''.
 */
function keel_ip_network( $ip ) {
	$bin = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	return false === $bin ? '' : bin2hex( 4 === strlen( $bin ) ? substr( $bin, 0, 3 ) : substr( $bin, 0, 6 ) );
}

/**
 * The account a login form was filled in for.
 *
 * @param string $username Username or email.
 * @return WP_User|false
 */
function keel_login_account( $username ) {
	$user = '' === (string) $username ? false : get_user_by( 'login', $username );
	return ! $user && is_email( $username ) ? get_user_by( 'email', $username ) : $user;
}

/**
 * Whether this address is known for a login: the owner's trusted device or network, or an address
 * your own people log in from. Wrong passwords from here never block anyone.
 *
 * @param string $username Username or email typed.
 * @return bool
 */
function keel_login_known_here( $username ) {
	$ip   = keel_client_ip();
	$user = keel_login_account( $username );
	return ( $user && in_array( keel_account_known( $user, $ip ), array( 'device', 'network' ), true ) ) || keel_firewall_staff_address( $ip );
}

/**
 * Known devices and networks are never blocked, so guessing from them is slowed down: after 10
 * failures in 15 minutes, the next try waits until the oldest of them is 15 minutes old.
 * Failures from this address count, and those on the same account from the same network
 * (but not with the owner's own trusted device).
 *
 * @param string $username Username or email typed.
 * @return int Seconds to wait, or 0.
 */
function keel_login_pause( $username ) {
	$ip = keel_client_ip();
	if ( ! keel_setting( 'limit_login_enabled' ) || keel_ip_is_trusted( $ip ) || ! keel_login_known_here( $username ) ) {
		return 0;
	}
	global $wpdb;
	$net    = keel_ip_network( $ip );
	$user   = keel_login_account( $username );
	$names  = $user ? array( strtolower( $user->user_login ), strtolower( $user->user_email ) ) : array( strtolower( (string) $username ) );
	$device = $user && 'device' === keel_account_known( $user, $ip );
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT ip, username, created FROM %i WHERE channel = 'security' AND type IN ('login_failed','2fa_failed') AND created > %d ORDER BY id DESC LIMIT 2000", keel_table( 'log' ), time() - 15 * MINUTE_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$times  = array();
	foreach ( (array) $rows as $row ) {
		if ( $row->ip === $ip || ( ! $device && '' !== $net && in_array( strtolower( $row->username ), $names, true ) && keel_ip_network( $row->ip ) === $net ) ) {
			$times[] = (int) $row->created;
		}
	}
	return count( $times ) < 10 ? 0 : max( 1, $times[9] + 15 * MINUTE_IN_SECONDS - time() );
}

/**
 * Whether an account is under attack right now (many failed logins from many addresses).
 *
 * @param int $user_id User.
 * @return int End of the attack window, or 0.
 */
function keel_account_attacked_until( $user_id ) {
	$until = (int) get_user_meta( $user_id, '_keel_attacked_until', true );
	return $until > time() ? $until : 0;
}

/**
 * After a failed login on an existing account. The account itself is never paused: when it is
 * attacked from many addresses, every new address that gets its password wrong is blocked, while
 * the owner's trusted devices and usual networks keep the normal limits.
 *
 * @param string $username Username or email tried.
 * @return bool True when this address was blocked here.
 */
function keel_user_lockout_check( $username ) {
	$limit = (int) keel_setting( 'user_lockout_attempts' );
	if ( $limit < 1 || ! keel_setting( 'limit_login_enabled' ) || '' === (string) $username ) {
		return false;
	}
	$user = get_user_by( 'login', $username );
	if ( ! $user && is_email( $username ) ) {
		$user = get_user_by( 'email', $username );
	}
	if ( ! $user ) {
		return false;
	}
	$ip      = keel_client_ip();
	$hours   = max( 1, (int) keel_setting( 'limit_login_hours' ) );
	$minutes = $hours * 60;
	global $wpdb;

	// Start of an attack: enough failures on this account, from more than one address.
	if ( ! keel_account_attacked_until( $user->ID ) ) {
		$since = max( time() - max( 1, (int) keel_setting( 'limit_login_days' ) ) * DAY_IN_SECONDS, (int) get_user_meta( $user->ID, '_keel_user_lock_reset', true ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$last_ok = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(created) FROM %i WHERE channel = 'security' AND type = 'login_ok' AND username = %s", keel_table( 'log' ), $user->user_login ) );
		$rows    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COUNT(DISTINCT ip) AS ips FROM %i WHERE channel = 'security' AND type IN ('login_failed','2fa_failed') AND username IN (%s, %s) AND created > %d", keel_table( 'log' ), $user->user_login, $user->user_email, max( $since, $last_ok ) ) );
		if ( ! $rows || (int) $rows->n < $limit || (int) $rows->ips < 2 ) {
			// phpcs:enable
			return false;
		}
		update_user_meta( $user->ID, '_keel_attacked_until', time() + $hours * HOUR_IN_SECONDS );
		/* translators: 1: user, 2: failures, 3: addresses */
		$message = sprintf( __( 'Account %1$s attacked: %2$d failed logins from %3$d addresses. New addresses are now blocked on their first wrong password; the owner\'s devices and usual networks are not affected.', 'keel-speed-security' ), $user->user_login, (int) $rows->n, (int) $rows->ips );
		keel_security_log( 'account_attacked', $message, $user->user_login );
		keel_lockout_notify( 'user-' . $user->ID, $message );

		// Block the addresses that already took part, unless the owner uses them.
		$ips = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT ip FROM %i WHERE channel = 'security' AND type IN ('login_failed','2fa_failed') AND username IN (%s, %s) AND created > %d LIMIT 300", keel_table( 'log' ), $user->user_login, $user->user_email, max( $since, $last_ok ) ) );
		// phpcs:enable
		/* translators: %s: username */
		$why = sprintf( __( 'for guessing the password of %s during an attack', 'keel-speed-security' ), $user->user_login );
		foreach ( (array) $ips as $attacker ) {
			if ( $attacker && '' === keel_account_known( $user, $attacker ) ) {
				keel_firewall_ban( $attacker, $minutes, 'account', 1, $why );
			}
		}

		// Tell the owner: nothing to do, their usual way in still works.
		keel_notify_user(
			$user,
			__( 'Someone is trying to guess your password', 'keel-speed-security' ),
			sprintf(
				"%s\n\n%s\n\n%s",
				/* translators: 1: failures, 2: addresses */
				sprintf( __( 'Someone tried to log in to your account %1$d times from %2$d different addresses. Your password was not changed, and nobody got in.', 'keel-speed-security' ), (int) $rows->n, (int) $rows->ips ),
				__( 'Those addresses are blocked, and for the next hours any new address that gets your password wrong is blocked straight away. You can keep logging in as usual from your own devices and networks.', 'keel-speed-security' ),
				__( 'If your password is short or used on other sites, change it now. Two-factor login stops this kind of attack completely.', 'keel-speed-security' )
			)
		);
	}

	// During an attack: new addresses are blocked on the first wrong password, a new network in
	// the owner's country on the second; the owner's devices and networks keep the normal limit.
	$known = keel_account_known( $user, $ip );
	if ( in_array( $known, array( 'device', 'network' ), true ) ) {
		return false;
	}
	if ( 'country' === $known ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$tries = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE channel = 'security' AND type IN ('login_failed','2fa_failed') AND ip = %s AND username IN (%s, %s) AND created > %d", keel_table( 'log' ), $ip, $user->user_login, $user->user_email, time() - $hours * HOUR_IN_SECONDS ) );
		if ( $tries < 2 ) {
			return false;
		}
	}
	/* translators: %s: username */
	$why  = sprintf( __( 'for guessing the password of %s during an attack', 'keel-speed-security' ), $user->user_login );
	$kind = keel_firewall_ban( $ip, $minutes, 'account', 1, $why );
	if ( $kind ) {
		keel_security_log( 'lockout', keel_firewall_ban_message( $kind, $minutes, $why ), $user->user_login );
		return true;
	}
	return false;
}

// Too many mistakes in a row from a known device or network: a short wait, never a block.
add_filter(
	'authenticate',
	function ( $user, $username ) {
		$wait = '' === (string) $username ? 0 : (int) ceil( keel_login_pause( $username ) / MINUTE_IN_SECONDS );
		if ( ! $wait ) {
			return $user;
		}
		/* translators: %d: minutes */
		return new WP_Error( 'keel_locked', sprintf( _n( 'Too many tries in a row. Wait %d minute, then try again. Your account is not locked.', 'Too many tries in a row. Wait %d minutes, then try again. Your account is not locked.', $wait, 'keel-speed-security' ), $wait ) );
	},
	92,
	2
);

// Locked accounts (and accounts locked by an administrator) cannot log in with a password.
add_filter(
	'authenticate',
	function ( $user, $username ) {
		if ( '' === (string) $username ) {
			return $user;
		}
		$account = get_user_by( 'login', $username );
		if ( ! $account && is_email( $username ) ) {
			$account = get_user_by( 'email', $username );
		}
		if ( ! $account ) {
			return $user;
		}
		if ( get_user_meta( $account->ID, KEEL_ACCOUNT_LOCK_META, true ) ) {
			return new WP_Error( 'keel_locked', __( 'This account is locked. Contact the site administrator.', 'keel-speed-security' ) );
		}
		$until = keel_user_locked_until( $account->ID );
		if ( $until ) {
			$magic = function_exists( 'keel_magic_links_on' ) && keel_magic_links_on( $account );
			/* translators: %d: minutes */
			$text = sprintf( __( 'This account is paused for %d minutes after too many failed logins.', 'keel-speed-security' ), (int) ceil( ( $until - time() ) / MINUTE_IN_SECONDS ) );
			return new WP_Error( 'keel_locked', $text . ( $magic ? ' ' . __( 'Use "Email me a login link" to get in now.', 'keel-speed-security' ) : '' ) );
		}
		return $user;
	},
	95,
	2
);

// A reset password lifts the brute force lock.
add_action(
	'after_password_reset',
	function ( $user ) {
		keel_user_unlock( $user->ID );
	}
);

/**
 * Email the reports address about a block (once per key per hour).
 *
 * @param string $key What was blocked (address or account).
 * @param string $message Text.
 */
function keel_lockout_notify( $key, $message ) {
	if ( ! keel_setting( 'lockout_notify' ) || get_transient( 'keel_lock_mail_' . md5( $key ) ) ) {
		return;
	}
	set_transient( 'keel_lock_mail_' . md5( $key ), 1, HOUR_IN_SECONDS );
	keel_warn( __( 'Login attack blocked', 'keel-speed-security' ), $message . "\n" . sprintf( /* translators: %s: address */ __( 'See every block: %s', 'keel-speed-security' ), keel_admin_url( 'firewall', 'blocked' ) ) );
}

// Address blocks from the firewall are emailed too.
add_action(
	'keel_security_event',
	function ( $type, $message ) {
		if ( 'lockout' === $type ) {
			keel_lockout_notify( 'ip-' . keel_client_ip(), $message );
		}
	},
	10,
	2
);

/**
 * Accounts locked right now (brute force or by an administrator).
 *
 * @return array[] { user, until (0 = locked by an administrator) }.
 */
function keel_locked_accounts() {
	$out = array();
	foreach ( get_users( array( 'meta_key' => KEEL_USER_LOCK_META, 'meta_compare' => 'EXISTS', 'number' => 200 ) ) as $user ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		$until = keel_user_locked_until( $user->ID );
		if ( $until ) {
			$out[ $user->ID ] = array( 'user' => $user, 'until' => $until );
		}
	}
	foreach ( get_users( array( 'meta_key' => KEEL_ACCOUNT_LOCK_META, 'meta_compare' => 'EXISTS', 'number' => 200 ) ) as $user ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		$out[ $user->ID ] = array( 'user' => $user, 'until' => 0 );
	}
	return $out;
}

/**
 * "Locked accounts" card.
 */
function keel_render_locked_accounts() {
	$locked = keel_locked_accounts();
	keel_admin_card_open( __( 'Locked accounts', 'keel-speed-security' ), 'lock', __( 'Accounts paused after too many failed logins from many addresses, or locked by an administrator.', 'keel-speed-security' ) );
	if ( ! $locked ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'No account is locked.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
	} else {
		echo '<ul class="st-list">';
		foreach ( $locked as $row ) {
			echo '<li><strong>' . esc_html( $row['user']->user_login ) . '</strong> ';
			/* translators: %s: time */
			echo esc_html( $row['until'] ? sprintf( __( 'paused for %s more', 'keel-speed-security' ), human_time_diff( $row['until'] ) ) : __( 'locked by an administrator', 'keel-speed-security' ) ) . ' ';
			keel_admin_tool_button( 'keel_user_unlock', __( 'Unlock', 'keel-speed-security' ), 'small', '', array( 'user' => $row['user']->ID ) );
			echo '</li>';
		}
		echo '</ul>';
	}
	keel_admin_card_close();
}

// Every login is also kept on the account.
add_action(
	'wp_login',
	function ( $login, $user ) {
		$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 250 ) : '';
		$history = (array) get_user_meta( $user->ID, '_keel_login_history', true );
		array_unshift( $history, array( 'time' => time(), 'ip' => keel_client_ip(), 'agent' => $agent ) );
		update_user_meta( $user->ID, '_keel_login_history', array_slice( array_filter( $history ), 0, 20 ) );
		update_user_meta( $user->ID, '_keel_last_login', time() );
	},
	15,
	2
);
