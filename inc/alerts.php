<?php
/**
 * Login alerts.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_DEVICES_META = '_keel_known_devices';
const KEEL_DEVICE_COOKIE = 'keel_device';

/**
 * Short description of the browser, e.g.
 *
 * @param string $ua User agent.
 * @return string
 */
function keel_describe_user_agent( $ua ) {
	$browser = __( 'Unknown browser', 'keel-speed-security' );
	foreach ( array( 'Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari' ) as $needle => $name ) {
		if ( false !== strpos( $ua, $needle ) ) {
			$browser = $name;
			break;
		}
	}

	$os = __( 'unknown system', 'keel-speed-security' );
	foreach ( array( 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X' => 'macOS', 'Linux' => 'Linux' ) as $needle => $name ) {
		if ( false !== strpos( $ua, $needle ) ) {
			$os = $name;
			break;
		}
	}

	/* translators: 1: browser, 2: operating system */
	return sprintf( __( '%1$s on %2$s', 'keel-speed-security' ), $browser, $os );
}

/**
 * Admin email addresses.
 *
 * @return string[]
 */
function keel_admin_emails() {
	$email = (string) keel_setting_raw( 'notify_email' );
	if ( ! is_email( $email ) ) {
		$email = (string) get_option( 'admin_email' );
	}
	return is_email( $email ) ? array( $email ) : array();
}

// New device.

if ( keel_setting( 'alert_new_device' ) ) {
	add_action(
		'wp_login',
		function ( $user_login, $user ) {
			if ( ! $user instanceof WP_User ) {
				return;
			}

			$devices = get_user_meta( $user->ID, KEEL_DEVICES_META, true );
			$first   = ! is_array( $devices );
			$devices = is_array( $devices ) ? $devices : array( 'tokens' => array(), 'ips' => array() );

			$cookie = isset( $_COOKIE[ KEEL_DEVICE_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ KEEL_DEVICE_COOKIE ] ) ) : '';
			$token  = $cookie ? hash_hmac( 'sha256', $cookie, wp_salt( 'auth' ) ) : '';
			$ip     = keel_client_ip();

			$known_device = $token && in_array( $token, $devices['tokens'], true );
			$known_ip     = in_array( $ip, $devices['ips'], true );

			if ( ! $cookie ) {
				$cookie = strtolower( wp_generate_password( 32, false, false ) );
				$token  = hash_hmac( 'sha256', $cookie, wp_salt( 'auth' ) );
			}
			setcookie( KEEL_DEVICE_COOKIE, $cookie, time() + YEAR_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );

			if ( ! $first && ! $known_device && ! $known_ip ) {
				$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
				$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

				wp_mail(
					$user->user_email,
					/* translators: %s: site name */
					sprintf( __( '[%s] New login to your account', 'keel-speed-security' ), $site ),
					sprintf(
						/* translators: 1: name, 2: site, 3: device, 4: IP, 5: time, 6: profile URL */
						__( "Hi %1\$s,\n\nYour account on %2\$s was just used to log in from a new device.\n\nDevice: %3\$s\nIP address: %4\$s\nTime: %5\$s\n\nIf this was you, there is nothing to do.\nIf it was not, change your password right away: %6\$s", 'keel-speed-security' ),
						$user->display_name,
						$site,
						keel_describe_user_agent( $ua ),
						$ip,
						wp_date( 'Y-m-d H:i T' ),
						admin_url( 'profile.php' )
					)
				);
				keel_security_log( 'new_device', sprintf( /* translators: %s: device */ __( 'Login from a new device (%s), user emailed', 'keel-speed-security' ), keel_describe_user_agent( $ua ) ), $user_login );
			}

			// Remember the last 10 devices and IPs.
			$devices['tokens'] = array_slice( array_values( array_unique( array_merge( array( $token ), $devices['tokens'] ) ) ), 0, 10 );
			$devices['ips']    = array_slice( array_values( array_unique( array_merge( array( $ip ), $devices['ips'] ) ) ), 0, 10 );
			update_user_meta( $user->ID, KEEL_DEVICES_META, $devices );
		},
		20,
		2
	);
}

// New administrator.

/**
 * Email every administrator about a new administrator.
 *
 * @param int    $user_id User who became an administrator.
 * @param string $how What happened.
 */
function keel_alert_new_admin( $user_id, $how ) {
	$user   = get_userdata( $user_id );
	$actor  = wp_get_current_user();
	$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$by     = $actor->exists() ? $actor->user_login : __( 'an automated process or plugin', 'keel-speed-security' );

	if ( ! $user ) {
		return;
	}

	wp_mail(
		keel_admin_emails(),
		/* translators: 1: site, 2: username */
		sprintf( __( '[%1$s] %2$s is now an administrator', 'keel-speed-security' ), $site, $user->user_login ),
		sprintf(
			/* translators: 1: username, 2: email, 3: how, 4: by, 5: IP, 6: time, 7: users URL */
			__( "A user now has full administrator access.\n\nUser: %1\$s (%2\$s)\nWhat happened: %3\$s\nDone by: %4\$s\nIP address: %5\$s\nTime: %6\$s\n\nIf you did not expect this, remove the user immediately and change all administrator passwords:\n%7\$s", 'keel-speed-security' ),
			$user->user_login,
			$user->user_email,
			$how,
			$by,
			keel_client_ip(),
			wp_date( 'Y-m-d H:i T' ),
			admin_url( 'users.php' )
		)
	);

	keel_security_log( 'new_admin', $how, $user->user_login );
}

if ( keel_setting( 'alert_new_admin' ) ) {
	add_action(
		'user_register',
		function ( $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user && in_array( 'administrator', (array) $user->roles, true ) ) {
				keel_alert_new_admin( $user_id, __( 'New user created with the Administrator role', 'keel-speed-security' ) );
			}
		},
		20
	);

	add_action(
		'set_user_role',
		function ( $user_id, $role, $old_roles ) {
			// New users have no old roles; they are covered by user_register above.
			if ( 'administrator' === $role && $old_roles && ! in_array( 'administrator', (array) $old_roles, true ) ) {
				keel_alert_new_admin( $user_id, __( 'Role changed to Administrator', 'keel-speed-security' ) );
			}
		},
		10,
		3
	);

	add_action(
		'add_user_role',
		function ( $user_id, $role ) {
			if ( 'administrator' === $role ) {
				keel_alert_new_admin( $user_id, __( 'Administrator role added to the user', 'keel-speed-security' ) );
			}
		},
		10,
		2
	);
}
