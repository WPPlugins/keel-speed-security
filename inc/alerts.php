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
 * Send the device cookie for the same paths as WordPress' own login cookie.
 *
 * @param string $cookie Value.
 */
function keel_device_send_cookie( $cookie ) {
	if ( headers_sent() ) {
		return;
	}
	foreach ( array_unique( array( COOKIEPATH ? COOKIEPATH : '/', SITECOOKIEPATH ? SITECOOKIEPATH : '/' ) ) as $path ) {
		setcookie( KEEL_DEVICE_COOKIE, $cookie, time() + YEAR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
	}
}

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
			keel_device_send_cookie( $cookie );

			if ( ! $first && ! $known_device && ! $known_ip ) {
				$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
				$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

				keel_notify_user(
					$user,
					__( 'New login to your account', 'keel-speed-security' ),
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

// Accounts of the hosting company.

/**
 * Whether an account is one the hosting company adds by itself: listed by the administrator, or
 * WP Engine's own account, on WP Engine only. Names can be copied, so this only makes the message
 * less urgent: a password login to such an account is always reported at once.
 *
 * @param string $login Username.
 * @param string $email Email.
 * @return bool
 */
function keel_host_admin( $login, $email ) {
	$login = strtolower( trim( (string) $login ) );
	$list  = array_filter( array_map( 'trim', preg_split( '/[,\s]+/', strtolower( (string) keel_setting( 'host_admins' ) ) ) ) );
	if ( '' !== $login && in_array( $login, $list, true ) ) {
		return true;
	}
	return ( defined( 'WPE_APIKEY' ) || function_exists( 'is_wpe' ) ) && 'wpengine' === $login && preg_match( '/@wpengine\.com$/i', (string) $email );
}

/**
 * Whether the host's own must-use plugin is adding the account: the code that called WordPress
 * must be in its folder. Code in normal plugins, themes and uploads never counts.
 *
 * @return bool
 */
function keel_host_code() {
	$mu   = trailingslashit( wp_normalize_path( (string) realpath( keel_mu_plugins_dir() ) ) );
	$core = array( wp_normalize_path( keel_wp_dir() . 'wp-includes/' ), wp_normalize_path( keel_wp_dir() . 'wp-admin/' ), trailingslashit( wp_normalize_path( KEEL_DIR ) ) );
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $step ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- finds who adds the administrator.
		if ( empty( $step['file'] ) ) {
			continue;
		}
		$file = wp_normalize_path( $step['file'] );
		foreach ( $core as $dir ) {
			if ( 0 === strpos( $file, $dir ) ) {
				continue 2;
			}
		}
		// The first file outside WordPress and Keel is the one that did it.
		return '/' !== $mu && 0 === strpos( $file, $mu ) && 1 === preg_match( '#^(?:wpengine-common|wpe-wp-sign-on-plugin|kinsta-mu-plugins|gd-system-plugin)(?:/|\.php$)#', substr( $file, strlen( $mu ) ) );
	}
	return false;
}

/**
 * A host account used with a password: hosts log in without one, so it may be a copied name.
 *
 * @param WP_User $user User.
 * @param string  $how What happened.
 */
function keel_host_admin_password( $user, $how ) {
	if ( ! $user instanceof WP_User || ! user_can( $user, 'manage_options' ) || ! keel_host_admin( $user->user_login, $user->user_email ) || get_transient( 'keel_host_admin_' . $user->ID ) ) {
		return;
	}
	set_transient( 'keel_host_admin_' . $user->ID, 1, HOUR_IN_SECONDS );
	/* translators: 1: username, 2: email, 3: what happened, 4: IP address */
	$text = sprintf( __( 'The hosting account "%1$s" (%2$s): %3$s, from %4$s. Hosting companies log in without a password, so somebody may have copied the name of their account.', 'keel-speed-security' ), $user->user_login, $user->user_email, $how, keel_client_ip() );
	keel_security_log( 'host_admin_login', $text, $user->user_login );
	keel_warn(
		__( 'URGENT: a password was used for a hosting account', 'keel-speed-security' ),
		$text . "\n\n" . __( 'If your host did not do this, remove the account\'s administrator rights now, change all administrator passwords and run a malware scan:', 'keel-speed-security' ) . "\n" . admin_url( 'users.php?role=administrator' ) . "\n" . keel_admin_url( 'monitoring', 'malware' ),
		true,
		'host_admin_login'
	);
	if ( function_exists( 'keel_telemetry_alert' ) ) {
		keel_telemetry_alert( 'host_admin_login', 'critical', __( 'Password used for a hosting account', 'keel-speed-security' ), array( 'message' => $text ) );
	}
}

add_filter(
	'authenticate',
	function ( $user, $username, $password ) {
		if ( $user instanceof WP_User && '' !== (string) $password ) {
			keel_host_admin_password( $user, __( 'logged in with a password', 'keel-speed-security' ) );
		}
		return $user;
	},
	9999,
	3
);
add_action(
	'application_password_did_authenticate',
	function ( $user ) {
		keel_host_admin_password( $user, __( 'used an application password', 'keel-speed-security' ) );
	}
);
add_action(
	'after_password_reset',
	function ( $user ) {
		keel_host_admin_password( $user, __( 'had its password reset', 'keel-speed-security' ) );
	}
);

// New administrator.

/**
 * Email every administrator about a new administrator.
 *
 * @param int    $user_id User who became an administrator.
 * @param string $how What happened.
 */
function keel_alert_new_admin( $user_id, $how ) {
	// WordPress announces the same new administrator more than once (role added, role set, registered).
	static $told = array();
	$blog = get_current_blog_id();
	if ( isset( $told[ $blog . ':' . $user_id ] ) ) {
		return;
	}
	$told[ $blog . ':' . $user_id ] = 1;

	$user   = get_userdata( $user_id );
	$actor  = wp_get_current_user();
	$by     = $actor->exists() ? $actor->user_login : __( 'an automated process or plugin', 'keel-speed-security' );

	if ( ! $user ) {
		return;
	}

	// Expected when an administrator, WP-CLI or the host does it; serious when it just happens.
	// ("wp cron event run" also runs plugin code, so scheduled tasks do not count as WP-CLI.)
	$expected = ( $actor->exists() && user_can( $actor, 'promote_users' ) && (int) $actor->ID !== (int) $user_id )
		|| ( defined( 'WP_CLI' ) && WP_CLI && ! wp_doing_cron() )
		|| keel_host_admin( $user->user_login, $user->user_email )
		|| keel_host_code();

	$GLOBALS['keel_new_admin_expected'] = $expected;
	keel_warn(
		/* translators: %s: username */
		sprintf( __( '%s is now an administrator', 'keel-speed-security' ), $user->user_login ),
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
		),
		! $expected,
		'new_admin'
	);

	keel_security_log( 'new_admin', $how, $user->user_login );
}

// Every new account (administrators have their own alert above).
if ( keel_setting( 'alert_new_user' ) ) {
	add_action(
		'user_register',
		function ( $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user || ( keel_setting( 'alert_new_admin' ) && in_array( 'administrator', (array) $user->roles, true ) ) ) {
				return;
			}
			$actor = wp_get_current_user();
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
			$page = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
			if ( $actor->exists() && (int) $actor->ID !== (int) $user_id ) {
				/* translators: %s: username */
				$how = sprintf( __( 'Added by %s', 'keel-speed-security' ), $actor->user_login );
			} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
				$how = __( 'Made with WP-CLI', 'keel-speed-security' );
			} elseif ( wp_doing_cron() ) {
				$how = __( 'Made by a scheduled task (for example after a payment)', 'keel-speed-security' );
			} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				$how = __( 'Made through the REST API (an app, a checkout or a script)', 'keel-speed-security' );
			} elseif ( isset( $_SERVER['SCRIPT_NAME'] ) && false !== strpos( (string) $_SERVER['SCRIPT_NAME'], 'wp-login.php' ) ) {
				$how = __( 'Signed up on the WordPress registration page', 'keel-speed-security' );
			} else {
				$how = __( 'Signed up on the site (a sign-up, account or checkout form)', 'keel-speed-security' );
			}
			// phpcs:enable
			$roles = implode( ', ', array_map( 'translate_user_role', array_map( function ( $role ) { return wp_roles()->roles[ $role ]['name'] ?? $role; }, (array) $user->roles ) ) );
			keel_warn(
				/* translators: 1: username, 2: role */
				sprintf( __( 'New account: %1$s (%2$s)', 'keel-speed-security' ), $user->user_login, $roles ? $roles : '-' ),
				sprintf(
					/* translators: 1: name, 2: username, 3: email, 4: role, 5: how, 6: page, 7: IP, 8: time, 9: users URL */
					__( "A new user account was created.\n\nName: %1\$s\nUsername: %2\$s\nEmail: %3\$s\nRole: %4\$s\nHow: %5\$s\nFrom page: %6\$s\nIP address: %7\$s\nTime: %8\$s\n\nAll users:\n%9\$s", 'keel-speed-security' ),
					$user->display_name,
					$user->user_login,
					$user->user_email,
					$roles ? $roles : '-',
					$how,
					$page ? $page : '-',
					keel_client_ip(),
					wp_date( 'Y-m-d H:i T' ),
					admin_url( 'users.php' )
				),
				false,
				'new_user'
			);
		},
		30
	);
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
