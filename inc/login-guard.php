<?php
/**
 * Stronger logins for chosen roles (passkey or authenticator app, with a grace period),
 * and new accounts that cannot hand themselves a powerful role.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_GRACE_META = 'keel_strong_login_since'; // When the grace period started.

// Required passkey or app.

/**
 * Whether this user must use a passkey or an authenticator app.
 *
 * @param WP_User $user User.
 * @return bool
 */
function keel_strong_login_required( $user ) {
	$roles = (array) keel_setting( 'twofa_require_roles' );
	if ( ! $roles || ! $user instanceof WP_User || ! $user->exists() || ! array_intersect( (array) $user->roles, $roles ) ) {
		return false;
	}
	// Never demand something the user cannot set up (no https for passkeys, and no app in the free plugin).
	$passkey = function_exists( 'keel_passkeys_allowed' ) && keel_passkeys_allowed( $user );
	$app     = function_exists( 'keel_is_pro' ) && keel_is_pro() && function_exists( 'keel_2fa_user_enabled' );
	return $passkey || $app;
}

/**
 * Whether the user has a passkey or an authenticator app.
 *
 * @param WP_User $user User.
 * @return bool
 */
function keel_strong_login_done( $user ) {
	$passkeys = function_exists( 'keel_passkeys_of' ) && keel_passkeys_of( $user->ID );
	$app      = function_exists( 'keel_2fa_user_enabled' ) && keel_2fa_user_enabled( $user );
	return $passkeys || $app;
}

/**
 * Deadline for this user (starts on first use).
 *
 * @param WP_User $user User.
 * @return int Timestamp.
 */
function keel_strong_login_deadline( $user ) {
	$since = (int) get_user_meta( $user->ID, KEEL_GRACE_META, true );
	if ( ! $since ) {
		$since = time();
		update_user_meta( $user->ID, KEEL_GRACE_META, $since );
		keel_strong_login_remind( $user, $since + max( 1, (int) keel_setting( 'twofa_grace_days' ) ) * DAY_IN_SECONDS );
	}
	return $since + max( 1, (int) keel_setting( 'twofa_grace_days' ) ) * DAY_IN_SECONDS;
}

/**
 * Where to set it up.
 *
 * @return string
 */
function keel_strong_login_url() {
	return admin_url( 'profile.php#keel-passkeys-title' );
}

/**
 * Email the user about the deadline.
 *
 * @param WP_User $user User.
 * @param int     $deadline Timestamp.
 */
function keel_strong_login_remind( $user, $deadline ) {
	$text = sprintf(
		/* translators: 1: site, 2: date, 3: address */
		__( "To protect %1\$s, your account needs a passkey (fingerprint, face or screen lock) or an authenticator app by %2\$s.\n\nIt takes a minute: %3\$s\n\nAfter that date, wp-admin only opens your profile until it is done.", 'keel-speed-security' ),
		home_url( '/' ),
		wp_date( get_option( 'date_format' ), $deadline ),
		keel_strong_login_url()
	);
	keel_mail( $user->user_email, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . __( 'Please add a passkey to your account', 'keel-speed-security' ), $text, array( 'look' => 'user' ) );
}

// Reminder on every admin page; after the deadline only the profile opens.
add_action(
	'admin_init',
	function () {
		if ( wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}
		$user = wp_get_current_user();
		if ( ! keel_strong_login_required( $user ) || keel_strong_login_done( $user ) ) {
			return;
		}
		$deadline = keel_strong_login_deadline( $user );
		$page     = $GLOBALS['pagenow'] ?? '';
		if ( time() > $deadline && ! in_array( $page, array( 'profile.php', 'admin-post.php', 'admin-ajax.php' ), true ) ) {
			wp_safe_redirect( add_query_arg( 'keel_strong', 1, keel_strong_login_url() ) );
			exit;
		}
		add_action(
			'admin_notices',
			function () use ( $deadline ) {
				$late = time() > $deadline;
				echo '<div class="notice notice-' . ( $late ? 'error' : 'warning' ) . '"><p><strong>' . esc_html__( 'Your account needs a passkey or authenticator app.', 'keel-speed-security' ) . '</strong> ';
				echo esc_html(
					$late
						? __( 'The time to set it up is over, so only your profile opens until it is done.', 'keel-speed-security' )
						/* translators: %s: time left */
						: sprintf( __( 'Please add one within %s.', 'keel-speed-security' ), human_time_diff( $deadline ) )
				);
				echo ' <a href="' . esc_url( keel_strong_login_url() ) . '">' . esc_html__( 'Add it now', 'keel-speed-security' ) . '</a></p></div>';
			}
		);
	}
);

// Daily: second reminder two days before the end.
add_action(
	'keel_strong_login_daily',
	function () {
		$roles = (array) keel_setting( 'twofa_require_roles' );
		if ( ! $roles ) {
			return;
		}
		foreach ( get_users( array( 'role__in' => $roles, 'number' => 500, 'meta_key' => KEEL_GRACE_META, 'meta_compare' => 'EXISTS' ) ) as $user ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( keel_strong_login_done( $user ) || get_user_meta( $user->ID, 'keel_strong_login_reminded', true ) ) {
				continue;
			}
			$deadline = keel_strong_login_deadline( $user );
			if ( $deadline > time() && $deadline - time() < 2 * DAY_IN_SECONDS + HOUR_IN_SECONDS ) {
				keel_strong_login_remind( $user, $deadline );
				update_user_meta( $user->ID, 'keel_strong_login_reminded', 1 );
			}
		}
	}
);
add_action(
	'init',
	function () {
		$want = (bool) keel_setting( 'twofa_require_roles' );
		$next = wp_next_scheduled( 'keel_strong_login_daily' );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'keel_strong_login_daily' );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( 'keel_strong_login_daily' );
		}
	}
);

// New accounts.

/**
 * Whether a role can manage the site, its users or other people's content.
 *
 * @param string $role Role name.
 * @return bool
 */
function keel_role_is_powerful( $role ) {
	$obj = get_role( $role );
	if ( ! $obj ) {
		return false;
	}
	foreach ( array( 'manage_options', 'edit_users', 'promote_users', 'create_users', 'edit_others_posts', 'activate_plugins', 'edit_theme_options', 'unfiltered_html' ) as $cap ) {
		if ( ! empty( $obj->capabilities[ $cap ] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether an account is being created by someone allowed to hand out roles.
 *
 * @return bool
 */
function keel_signup_trusted_creator() {
	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return true;
	}
	return current_user_can( 'promote_users' ) || current_user_can( 'create_users' );
}

add_action(
	'user_register',
	function ( $user_id ) {
		if ( ! keel_setting( 'signup_role_guard' ) || keel_signup_trusted_creator() || apply_filters( 'keel_allow_powerful_signup', false, $user_id ) ) {
			return;
		}
		$user     = get_userdata( $user_id );
		$powerful = $user ? array_values( array_filter( (array) $user->roles, 'keel_role_is_powerful' ) ) : array();
		if ( ! $powerful ) {
			return;
		}
		$user->set_role( 'subscriber' );
		$ip = function_exists( 'keel_client_ip' ) ? keel_client_ip() : '';
		/* translators: 1: user, 2: roles */
		keel_security_log( 'signup_role', sprintf( __( 'New account %1$s asked for %2$s; got Subscriber', 'keel-speed-security' ), $user->user_login, implode( ', ', $powerful ) ), $user->user_login );
		keel_warn(
			/* translators: %s: login */
			sprintf( __( 'A new account tried to become %s', 'keel-speed-security' ), implode( ', ', $powerful ) ),
			implode(
				"\n",
				array(
					/* translators: %s: login */
					sprintf( __( 'Account: %s', 'keel-speed-security' ), $user->user_login . ' <' . $user->user_email . '>' ),
					/* translators: %s: roles */
					sprintf( __( 'Asked for: %s. It got the Subscriber role instead.', 'keel-speed-security' ), implode( ', ', $powerful ) ),
					/* translators: %s: IP */
					sprintf( __( 'From address: %s', 'keel-speed-security' ), $ip ),
					/* translators: %s: address */
					sprintf( __( 'Page: %s', 'keel-speed-security' ), isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' ),
					'',
					__( 'This is usually a sign-up form or plugin with a security hole. If you made this account yourself, give it its role in Users.', 'keel-speed-security' ),
					admin_url( 'user-edit.php?user_id=' . $user_id ),
				)
			),
			true
		);
	},
	1
);

// The default role and open registration.
add_filter(
	'pre_update_option_default_role',
	function ( $value, $old ) {
		if ( keel_setting( 'signup_default_guard' ) && keel_role_is_powerful( (string) $value ) ) {
			keel_security_log( 'signup_role', sprintf( /* translators: %s: role */ __( 'Refused to make "%s" the default role for new users', 'keel-speed-security' ), $value ) );
			if ( is_admin() && current_user_can( 'manage_options' ) ) {
				add_settings_error( 'default_role', 'keel_default_role', __( 'Keel kept the default role: new users must not become administrators or editors by themselves. Switch off Login & accounts > New accounts to allow it.', 'keel-speed-security' ) );
			}
			return $old;
		}
		return $value;
	},
	10,
	2
);

add_action(
	'update_option_users_can_register',
	function ( $old, $value ) {
		if ( keel_setting( 'signup_default_guard' ) && $value && ! $old ) {
			$who = wp_get_current_user();
			keel_warn(
				__( 'Anyone can now register an account', 'keel-speed-security' ),
				sprintf(
					/* translators: 1: user, 2: address */
					__( "Settings > General > \"Anyone can register\" was switched on by %1\$s.\nIf that was not you, switch it off again: %2\$s", 'keel-speed-security' ),
					$who->exists() ? $who->user_login : __( 'code without a logged-in user (a plugin or an attack)', 'keel-speed-security' ),
					admin_url( 'options-general.php' )
				),
				! $who->exists()
			);
		}
	},
	10,
	2
);
