<?php
/**
 * Two-factor authentication: email codes by default, authenticator app optional.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


function keel_2fa_hash_code( $code ) {
	return hash_hmac( 'sha256', (string) $code, wp_salt( 'auth' ) );
}

// User state.

/**
 * Two-factor switched on site-wide (and not disabled by the rescue constant).
 *
 * @return bool
 */
function keel_2fa_active() {
	if ( defined( 'KEEL_DISABLE_2FA' ) && KEEL_DISABLE_2FA ) {
		return false;
	}
	return (bool) keel_setting( 'twofa_enabled' );
}

/**
 * Whether two-factor applies to this user's role.
 *
 * @param WP_User $user User.
 * @return bool
 */
function keel_2fa_applies( $user ) {
	if ( ! keel_2fa_active() || ! $user instanceof WP_User ) {
		return false;
	}
	return true;
}

/**
 * The user has set up an authenticator app.
 *
 * @param int|WP_User $user User.
 * @return bool
 */
function keel_2fa_user_enabled( $user ) {
	return false;
}

/**
 * 'app' or 'email'.
 *
 * @param WP_User $user User.
 * @return string
 */
function keel_2fa_method( $user ) {
	return keel_2fa_user_enabled( $user ) ? 'app' : 'email';
}







/**
 * "j***@example.com".
 *
 * @param string $email Address.
 * @return string
 */
function keel_2fa_mask_email( $email ) {
	list( $name, $domain ) = array_pad( explode( '@', $email, 2 ), 2, '' );
	return mb_substr( $name, 0, 1 ) . str_repeat( '*', max( 3, mb_strlen( $name ) - 1 ) ) . '@' . $domain;
}

/**
 * Email a login code.
 *
 * @param WP_User $user User.
 * @param string  $code 6-digit code.
 * @return bool
 */
function keel_2fa_send_email( $user, $code ) {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	/* translators: 1: code, 2: site name */
	$subject = sprintf( __( '%1$s is your %2$s login code', 'keel-speed-security' ), $code, $site );
	$message = sprintf(
		/* translators: 1: name, 2: site, 3: code, 4: IP */
		__( "Hi %1\$s,\n\nYour login code for %2\$s is:\n\n    %3\$s\n\nIt expires in 10 minutes.\n\nIf you did not try to log in, change your password now. The attempt came from IP %4\$s.", 'keel-speed-security' ),
		$user->display_name,
		$site,
		$code,
		keel_client_ip()
	);

	return keel_mail( $user->user_email, $subject, $message, array( 'look' => 'user' ) );
}

// Pending login state (transient keyed by a random token).

function keel_2fa_state_key( $token ) {
	return 'keel_2fa_' . hash( 'sha256', $token );
}

function keel_2fa_get_state( $token ) {
	return $token ? get_transient( keel_2fa_state_key( $token ) ) : false;
}

function keel_2fa_save_state( $token, $state ) {
	set_transient( keel_2fa_state_key( $token ), $state, 15 * MINUTE_IN_SECONDS );
}

/**
 * Generate and email a fresh code for a pending email login.
 *
 * @param array   $state Login state (by reference).
 * @param WP_User $user User.
 * @return bool Email sent.
 */
function keel_2fa_issue_email_code( &$state, $user ) {
	$code = (string) random_int( 100000, 999999 );

	$state['email_hash']    = keel_2fa_hash_code( $code );
	// The last few codes, to recognise one from an earlier email. They never log anyone in.
	$sent = array_slice( array_merge( array( $state['email_hash'] ), (array) get_transient( 'keel_2fa_sent_' . $user->ID ) ), 0, 6 );
	set_transient( 'keel_2fa_sent_' . $user->ID, array_filter( $sent ), HOUR_IN_SECONDS );
	$state['email_expires'] = time() + 10 * MINUTE_IN_SECONDS;
	$state['sent_at']       = time();

	return keel_2fa_send_email( $user, $code );
}

if ( ! keel_2fa_active() ) {
	return;
}

// Step 1: after the password, ask for the code.

/**
 * @param WP_User|WP_Error|null $user Result of the password check.
 * @return WP_User|WP_Error|null
 */
function keel_2fa_authenticate( $user ) {
	if ( ! $user instanceof WP_User || ! keel_2fa_applies( $user ) ) {
		return $user;
	}

	// API logins with an application password are not interactive.
	if ( did_action( 'application_password_did_authenticate' ) ) {
		return $user;
	}

	if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
		return new WP_Error( 'keel_2fa', __( 'Two-factor authentication is required. Log in through the login page.', 'keel-speed-security' ) );
	}

	$token = wp_generate_password( 40, false, false );
	$state = array(
		'user'     => $user->ID,
		'method'   => keel_2fa_method( $user ),
		'remember' => ! empty( $_POST['rememberme'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
		'redirect' => isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : admin_url(), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		'interim'  => ! empty( $_REQUEST['interim-login'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		'tries'    => 0,
		'resends'  => 0,
	);

	if ( 'email' === $state['method'] && ! keel_2fa_issue_email_code( $state, $user ) ) {
		keel_security_log( '2fa_failed', __( 'Could not send the login code email', 'keel-speed-security' ), $user->user_login );
		return new WP_Error( 'keel_2fa', __( 'We could not send your login code email. Contact the site administrator.', 'keel-speed-security' ) );
	}

	keel_2fa_save_state( $token, $state );
	keel_2fa_code_screen( $token, $state );
	exit;
}
add_filter( 'authenticate', 'keel_2fa_authenticate', 100 );

/**
 * The code screen.
 *
 * @param string $token Pending login token.
 * @param array  $state Login state.
 * @param string $error Error message.
 * @param string $notice Info message.
 */
function keel_2fa_code_screen( $token, $state, $error = '', $notice = '' ) {
	$user   = get_userdata( $state['user'] );
	$errors = new WP_Error();
	if ( $error ) {
		$errors->add( 'keel_2fa', $error );
	}
	if ( $notice ) {
		$errors->add( 'keel_2fa_notice', $notice, 'message' );
	}

	$is_email = 'email' === $state['method'];

	// Let the "generic login errors" filter see these are two-factor messages.
	$GLOBALS['errors'] = $errors; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

	login_header( __( 'Two-factor authentication', 'keel-speed-security' ), '', $errors );
	?>
	<form name="keel_2fa_form" id="loginform" action="<?php echo esc_url( site_url( 'wp-login.php?action=keel_2fa', 'login_post' ) ); ?>" method="post" autocomplete="off">
		<p>
			<?php
			if ( $is_email ) {
				/* translators: %s: masked email */
				echo esc_html( sprintf( __( 'We emailed a 6-digit code to %s. Enter it below. It expires in 10 minutes.', 'keel-speed-security' ), keel_2fa_mask_email( $user->user_email ) ) );
			}
			?>
		</p>
		<p>
			<label for="keel_2fa_code"><?php esc_html_e( 'Login code', 'keel-speed-security' ); ?></label>
			<input type="text" name="keel_2fa_code" id="keel_2fa_code" class="input" inputmode="numeric" autocomplete="one-time-code">
		</p>
		<input type="hidden" name="keel_2fa_token" value="<?php echo esc_attr( $token ); ?>">
		<?php wp_nonce_field( 'keel_2fa_login', 'keel_2fa_nonce' ); ?>
		<p class="submit">
			<input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify', 'keel-speed-security' ); ?>">
		</p>
		<?php if ( $is_email ) : ?>
			<p style="clear:both;padding-top:16px;">
				<button type="submit" name="keel_2fa_resend" value="1" class="button-link"><?php esc_html_e( "Didn't get it? Send a new code", 'keel-speed-security' ); ?></button>
			</p>
		<?php endif; ?>
	</form>
	<?php
	// One click, one check. A page brought back with the Back button works again.
	wp_print_inline_script_tag( 'document.forms.loginform.addEventListener("submit",function(e){if(this.dataset.sent){e.preventDefault();return;}this.dataset.sent="1";});window.addEventListener("pageshow",function(){delete document.forms.loginform.dataset.sent;});' );
	login_footer( 'keel_2fa_code' );
}

/**
 * Why a wrong code is an innocent mistake, or '' for a wrong guess. Innocent mistakes are logged,
 * but never count towards a block.
 *
 * @param array   $state Login state.
 * @param string  $code Code typed.
 * @param WP_User $user User.
 * @return string Empty | expired | older | repeated | ''.
 */
function keel_2fa_mistake( $state, $code, $user ) {
	if ( '' === preg_replace( '/[^A-Za-z0-9]/', '', $code ) ) {
		return 'empty';
	}
	$hash = keel_2fa_hash_code( preg_replace( '/\D/', '', $code ) );
	if ( 'email' === $state['method'] ) {
		if ( hash_equals( (string) $state['email_hash'], $hash ) ) {
			return 'expired';
		}
		foreach ( (array) get_transient( 'keel_2fa_sent_' . $user->ID ) as $sent ) {
			if ( is_string( $sent ) && hash_equals( $sent, $hash ) ) {
				return 'older';
			}
		}
	}
	return isset( $state['wrong'] ) && hash_equals( (string) $state['wrong'], keel_2fa_hash_code( $code ) ) ? 'repeated' : '';
}

// Step 2: check the code.

add_action(
	'login_form_keel_2fa',
	function () {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below.
		$token = isset( $_POST['keel_2fa_token'] ) ? sanitize_text_field( wp_unslash( $_POST['keel_2fa_token'] ) ) : '';
		$state = keel_2fa_get_state( $token );
		$nonce = isset( $_POST['keel_2fa_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['keel_2fa_nonce'] ) ) : '';

		if ( ! $state || ! wp_verify_nonce( $nonce, 'keel_2fa_login' ) ) {
			wp_safe_redirect( add_query_arg( 'keel_2fa_expired', 1, wp_login_url() ) );
			exit;
		}

		$user = get_userdata( $state['user'] );
		if ( ! $user ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		// Resend an email code.
		if ( ! empty( $_POST['keel_2fa_resend'] ) && 'email' === $state['method'] ) {
			$wait = 60 - ( time() - (int) $state['sent_at'] );

			if ( $state['resends'] >= 3 ) {
				keel_2fa_code_screen( $token, $state, __( 'Too many new codes requested. Log in again to start over.', 'keel-speed-security' ) );
			} elseif ( $wait > 0 ) {
				/* translators: %d: seconds */
				keel_2fa_code_screen( $token, $state, sprintf( __( 'Please wait %d seconds before asking for a new code.', 'keel-speed-security' ), $wait ) );
			} else {
				$state['resends']++;
				$sent = keel_2fa_issue_email_code( $state, $user );
				keel_2fa_save_state( $token, $state );
				keel_2fa_code_screen( $token, $state, $sent ? '' : __( 'The email could not be sent.', 'keel-speed-security' ), $sent ? __( 'A new code is on its way.', 'keel-speed-security' ) : '' );
			}
			exit;
		}

		$code = isset( $_POST['keel_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['keel_2fa_code'] ) ) : '';
		// phpcs:enable

		if ( 'email' === $state['method'] ) {
			$valid = time() <= (int) $state['email_expires']
				&& hash_equals( (string) $state['email_hash'], keel_2fa_hash_code( preg_replace( '/\D/', '', $code ) ) );
		}

		$mistake = $valid ? '' : keel_2fa_mistake( $state, $code, $user );
		if ( $mistake ) {
			$why = array(
				'empty'    => array( __( 'Enter the code first.', 'keel-speed-security' ), __( 'no code was entered', 'keel-speed-security' ) ),
				'expired'  => array( __( 'That code has expired. Send a new code.', 'keel-speed-security' ), __( 'the right code, but it had expired', 'keel-speed-security' ) ),
				'older'    => array( __( 'That code is from an earlier email. Use the one in the newest email.', 'keel-speed-security' ), __( 'a code from an earlier email', 'keel-speed-security' ) ),
				'repeated' => array( __( 'That code is not valid. Try again.', 'keel-speed-security' ), __( 'the same code again', 'keel-speed-security' ) ),
			)[ $mistake ];
			/* translators: %s: reason */
			keel_security_log( '2fa_mistake', sprintf( __( 'Two-factor code not accepted: %s (does not count towards a block)', 'keel-speed-security' ), $why[1] ), $user->user_login, array( 'method' => $state['method'], 'reason' => $mistake ) );
			keel_2fa_code_screen( $token, $state, $why[0] );
			exit;
		}

		if ( ! $valid ) {
			$state['tries']++;
			$state['wrong'] = keel_2fa_hash_code( $code );
			/* translators: %s: email or app */
			keel_security_log( '2fa_failed', sprintf( __( 'Wrong two-factor code (%s)', 'keel-speed-security' ), 'email' === $state['method'] ? __( 'email', 'keel-speed-security' ) : __( 'authenticator app', 'keel-speed-security' ) ), $user->user_login, array( 'method' => $state['method'], 'reason' => 'wrong' ) );
			do_action( 'wp_login_failed', $user->user_login, new WP_Error( 'keel_2fa', 'invalid code' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

			if ( $state['tries'] >= 5 ) {
				delete_transient( keel_2fa_state_key( $token ) );
				wp_safe_redirect( add_query_arg( 'keel_2fa_expired', 1, wp_login_url() ) );
				exit;
			}

			keel_2fa_save_state( $token, $state );
			keel_2fa_code_screen( $token, $state, __( 'That code is not valid. Try again.', 'keel-speed-security' ) );
			exit;
		}

		// Success: log the user in.
		delete_transient( keel_2fa_state_key( $token ) );
		wp_set_auth_cookie( $user->ID, $state['remember'] );
		wp_set_current_user( $user->ID );
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		if ( $state['interim'] ) {
			global $interim_login;
			$interim_login = 'success'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			login_header( '', '<p class="message">' . esc_html__( 'You have logged in successfully.', 'keel-speed-security' ) . '</p>' );
			login_footer();
			exit;
		}

		$redirect = apply_filters( 'login_redirect', $state['redirect'] ?: admin_url(), $state['redirect'], $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
		$redirect = wp_validate_redirect( $redirect, admin_url() );


		wp_safe_redirect( $redirect );
		exit;
	}
);

add_filter(
	'wp_login_errors',
	function ( $errors ) {
		if ( isset( $_GET['keel_2fa_expired'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$errors->add( 'keel_2fa', __( 'Your login code expired or had too many tries. Log in again.', 'keel-speed-security' ) );
		}
		return $errors;
	}
);

// Profile ("My account").


/**
 * @param WP_User $user User being edited.
 */
function keel_2fa_profile_section( $user ) {
	if ( ! keel_2fa_applies( $user ) ) {
		return;
	}

	$own    = get_current_user_id() === $user->ID;
	?>
	<h2 id="keel-2fa"><?php esc_html_e( 'Two-factor authentication', 'keel-speed-security' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Login codes', 'keel-speed-security' ); ?></th>
			<td>
					<p><span style="font-weight:600;">&#9993; <?php esc_html_e( 'Email', 'keel-speed-security' ); ?></span>
						&mdash; <?php echo esc_html( sprintf( /* translators: %s: email */ __( 'codes are sent to %s', 'keel-speed-security' ), $user->user_email ) ); ?></p>
			</td>
		</tr>

	</table>
	<?php
}
add_action( 'show_user_profile', 'keel_2fa_profile_section' );
add_action( 'edit_user_profile', 'keel_2fa_profile_section' );

