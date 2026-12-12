<?php
/**
 * Passkeys (WebAuthn): log in with a fingerprint, face or screen lock.
 * Registration asks for no attestation, so only the public key is kept; logins are
 * checked with openssl against it (ES256 and RS256).
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_PASSKEYS        = 'keel_passkeys'; // User meta: list of credentials.
const KEEL_PASSKEY_HANDLE  = 'keel_passkey_handle'; // User meta: random user handle.

/**
 * Passkeys can be used here.
 *
 * @return bool
 */
function keel_passkeys_on() {
	return (bool) keel_setting( 'passkeys_enabled' ) && ( is_ssl() || 'localhost' === keel_passkey_rp_id() );
}

/**
 * Whether this user may add passkeys.
 *
 * @param WP_User $user User.
 * @return bool
 */
function keel_passkeys_allowed( $user ) {
	if ( ! keel_passkeys_on() || ! $user instanceof WP_User || ! $user->exists() ) {
		return false;
	}
	$roles = (array) keel_setting( 'passkeys_roles' );
	return ! $roles || (bool) array_intersect( (array) $user->roles, $roles );
}

/**
 * The relying party ID: the site's host name.
 *
 * @return string
 */
function keel_passkey_rp_id() {
	return (string) wp_parse_url( home_url(), PHP_URL_HOST );
}

/**
 * Origins a browser may report (home and admin can differ in scheme or port).
 *
 * @return string[]
 */
function keel_passkey_origins() {
	$out = array();
	foreach ( array( home_url(), site_url(), admin_url() ) as $url ) {
		$p = wp_parse_url( $url );
		if ( ! empty( $p['host'] ) ) {
			$out[] = ( $p['scheme'] ?? 'https' ) . '://' . $p['host'] . ( ! empty( $p['port'] ) ? ':' . $p['port'] : '' );
		}
	}
	return array_values( array_unique( $out ) );
}

function keel_b64u_encode( $bin ) {
	return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary WebAuthn data.
}

function keel_b64u_decode( $text ) {
	$text = strtr( (string) $text, '-_', '+/' );
	$bin  = base64_decode( $text . str_repeat( '=', ( 4 - strlen( $text ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary WebAuthn data.
	return false === $bin ? '' : $bin;
}

// CBOR (only what authenticators send).

/**
 * Decode one CBOR item.
 *
 * @param string $data Bytes.
 * @param int    $pos Position (moved past the item).
 * @return mixed
 * @throws Exception On bad data.
 */
function keel_cbor_decode( $data, &$pos = 0 ) {
	if ( $pos >= strlen( $data ) ) {
		throw new Exception( 'cbor: end of data' );
	}
	$byte  = ord( $data[ $pos++ ] );
	$major = $byte >> 5;
	$info  = $byte & 0x1f;
	if ( $info < 24 ) {
		$len = $info;
	} elseif ( $info <= 27 ) {
		$size = array( 24 => 1, 25 => 2, 26 => 4, 27 => 8 )[ $info ];
		if ( 7 === $major && $size >= 2 ) {
			$pos += $size; // Floats are not used by WebAuthn.
			return null;
		}
		$len = 0;
		for ( $i = 0; $i < $size; $i++ ) {
			$len = ( $len << 8 ) | ord( $data[ $pos++ ] );
		}
	} else {
		throw new Exception( 'cbor: indefinite length not supported' );
	}
	switch ( $major ) {
		case 0:
			return $len;
		case 1:
			return -1 - $len;
		case 2:
		case 3:
			$out  = substr( $data, $pos, $len );
			$pos += $len;
			return $out;
		case 4:
			$out = array();
			for ( $i = 0; $i < $len; $i++ ) {
				$out[] = keel_cbor_decode( $data, $pos );
			}
			return $out;
		case 5:
			$out = array();
			for ( $i = 0; $i < $len; $i++ ) {
				$key         = keel_cbor_decode( $data, $pos );
				$out[ $key ] = keel_cbor_decode( $data, $pos );
			}
			return $out;
		case 6:
			return keel_cbor_decode( $data, $pos ); // Tag: keep the value.
		default:
			return 21 === $info ? true : ( 20 === $info ? false : null );
	}
}

/**
 * DER length bytes.
 *
 * @param int $len Length.
 * @return string
 */
function keel_der_len( $len ) {
	if ( $len < 128 ) {
		return chr( $len );
	}
	$bytes = ltrim( pack( 'N', $len ), "\0" );
	return chr( 0x80 | strlen( $bytes ) ) . $bytes;
}

/**
 * A COSE public key as PEM.
 *
 * @param array $cose COSE map.
 * @return array { pem, alg } or empty.
 */
function keel_cose_to_pem( $cose ) {
	$kty = $cose[1] ?? 0;
	$alg = $cose[3] ?? 0;
	if ( 2 === $kty && -7 === $alg && 1 === ( $cose[-1] ?? 0 ) && 32 === strlen( (string) ( $cose[-2] ?? '' ) ) && 32 === strlen( (string) ( $cose[-3] ?? '' ) ) ) {
		$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . "\x04" . $cose[-2] . $cose[-3];
	} elseif ( 3 === $kty && -257 === $alg && ! empty( $cose[-1] ) && ! empty( $cose[-2] ) ) {
		$int  = function ( $bin ) {
			$bin = ltrim( $bin, "\0" );
			if ( ord( $bin[0] ) > 0x7f ) {
				$bin = "\0" . $bin;
			}
			return "\x02" . keel_der_len( strlen( $bin ) ) . $bin;
		};
		$seq  = $int( $cose[-1] ) . $int( $cose[-2] );
		$rsa  = "\x30" . keel_der_len( strlen( $seq ) ) . $seq;
		$bits = "\x03" . keel_der_len( strlen( $rsa ) + 1 ) . "\0" . $rsa;
		$algo = hex2bin( '300d06092a864886f70d0101010500' );
		$body = $algo . $bits;
		$der  = "\x30" . keel_der_len( strlen( $body ) ) . $body;
	} else {
		return array();
	}
	return array(
		'pem' => "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n", // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PEM.
		'alg' => $alg,
	);
}

/**
 * Parse authenticator data.
 *
 * @param string $auth Bytes.
 * @return array|WP_Error
 */
function keel_passkey_auth_data( $auth ) {
	if ( strlen( $auth ) < 37 ) {
		return new WP_Error( 'keel_passkey', 'short authenticator data' );
	}
	$out = array(
		'rp_hash' => substr( $auth, 0, 32 ),
		'flags'   => ord( $auth[32] ),
		'count'   => unpack( 'N', substr( $auth, 33, 4 ) )[1],
	);
	if ( $out['flags'] & 0x40 ) {
		$len         = unpack( 'n', substr( $auth, 53, 2 ) )[1];
		$out['id']   = substr( $auth, 55, $len );
		$pos         = 55 + $len;
		try {
			$out['cose'] = keel_cbor_decode( $auth, $pos );
		} catch ( Exception $e ) {
			return new WP_Error( 'keel_passkey', $e->getMessage() );
		}
	}
	return $out;
}

/**
 * Check clientDataJSON.
 *
 * @param string $json Raw JSON.
 * @param string $type webauthn.create | webauthn.get.
 * @param string $challenge Expected challenge (raw bytes).
 * @return true|WP_Error
 */
function keel_passkey_client_ok( $json, $type, $challenge ) {
	$data = json_decode( $json, true );
	if ( ! is_array( $data ) || ( $data['type'] ?? '' ) !== $type ) {
		return new WP_Error( 'keel_passkey', __( 'The browser sent an unexpected answer.', 'keel-speed-security' ) );
	}
	if ( ! hash_equals( keel_b64u_encode( $challenge ), (string) ( $data['challenge'] ?? '' ) ) ) {
		return new WP_Error( 'keel_passkey', __( 'This request expired. Try again.', 'keel-speed-security' ) );
	}
	if ( ! in_array( (string) ( $data['origin'] ?? '' ), keel_passkey_origins(), true ) ) {
		return new WP_Error( 'keel_passkey', __( 'The passkey was used on another address.', 'keel-speed-security' ) );
	}
	return true;
}

/**
 * The user's passkeys.
 *
 * @param int $user_id User ID.
 * @return array
 */
function keel_passkeys_of( $user_id ) {
	$list = get_user_meta( $user_id, KEEL_PASSKEYS, true );
	return is_array( $list ) ? $list : array();
}

/**
 * The user's random handle (sent to authenticators instead of the user ID).
 *
 * @param int $user_id User ID.
 * @return string Raw bytes.
 */
function keel_passkey_handle( $user_id ) {
	$handle = (string) get_user_meta( $user_id, KEEL_PASSKEY_HANDLE, true );
	if ( '' === $handle ) {
		$handle = keel_b64u_encode( random_bytes( 32 ) );
		update_user_meta( $user_id, KEEL_PASSKEY_HANDLE, $handle );
	}
	return keel_b64u_decode( $handle );
}

// Adding a passkey (logged in).

add_action(
	'wp_ajax_keel_passkey_new',
	function () {
		check_ajax_referer( 'keel_passkey', 'nonce' );
		$user = wp_get_current_user();
		if ( ! keel_passkeys_allowed( $user ) ) {
			wp_send_json_error( array( 'message' => __( 'Passkeys are not available for your account.', 'keel-speed-security' ) ), 403 );
		}
		$challenge = random_bytes( 32 );
		set_transient( 'keel_pk_new_' . $user->ID, keel_b64u_encode( $challenge ), 5 * MINUTE_IN_SECONDS );
		wp_send_json_success(
			array(
				'challenge'              => keel_b64u_encode( $challenge ),
				'rp'                     => array( 'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 'id' => keel_passkey_rp_id() ),
				'user'                   => array( 'id' => keel_b64u_encode( keel_passkey_handle( $user->ID ) ), 'name' => $user->user_login, 'displayName' => $user->display_name ),
				'pubKeyCredParams'       => array( array( 'type' => 'public-key', 'alg' => -7 ), array( 'type' => 'public-key', 'alg' => -257 ) ),
				'authenticatorSelection' => array( 'residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'preferred' ),
				'attestation'            => 'none',
				'timeout'                => 120000,
				'excludeCredentials'     => array_values( array_map( function ( $c ) { return array( 'type' => 'public-key', 'id' => $c['id'] ); }, keel_passkeys_of( $user->ID ) ) ),
			)
		);
	}
);

add_action(
	'wp_ajax_keel_passkey_save',
	function () {
		check_ajax_referer( 'keel_passkey', 'nonce' );
		$user = wp_get_current_user();
		if ( ! keel_passkeys_allowed( $user ) ) {
			wp_send_json_error( array( 'message' => __( 'Passkeys are not available for your account.', 'keel-speed-security' ) ), 403 );
		}
		$challenge = keel_b64u_decode( (string) get_transient( 'keel_pk_new_' . $user->ID ) );
		delete_transient( 'keel_pk_new_' . $user->ID );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- base64url, decoded and checked.
		$client = keel_b64u_decode( isset( $_POST['client'] ) ? wp_unslash( $_POST['client'] ) : '' );
		$attest = keel_b64u_decode( isset( $_POST['attestation'] ) ? wp_unslash( $_POST['attestation'] ) : '' );
		// phpcs:enable
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$result = keel_passkey_register( $user, $challenge, $client, $attest, $name );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'message' => __( 'Passkey added. Next time, log in with it.', 'keel-speed-security' ) ) );
	}
);

/**
 * Check and keep a new passkey.
 *
 * @param WP_User $user User.
 * @param string  $challenge Expected challenge.
 * @param string  $client clientDataJSON.
 * @param string  $attest attestationObject.
 * @param string  $name Label.
 * @return true|WP_Error
 */
function keel_passkey_register( $user, $challenge, $client, $attest, $name ) {
	if ( '' === $challenge ) {
		return new WP_Error( 'keel_passkey', __( 'This request expired. Try again.', 'keel-speed-security' ) );
	}
	$ok = keel_passkey_client_ok( $client, 'webauthn.create', $challenge );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	try {
		$obj = keel_cbor_decode( $attest );
	} catch ( Exception $e ) {
		return new WP_Error( 'keel_passkey', __( 'The browser sent an unreadable passkey.', 'keel-speed-security' ) );
	}
	$auth = keel_passkey_auth_data( (string) ( $obj['authData'] ?? '' ) );
	if ( is_wp_error( $auth ) || empty( $auth['id'] ) || empty( $auth['cose'] ) ) {
		return new WP_Error( 'keel_passkey', __( 'The browser sent an unreadable passkey.', 'keel-speed-security' ) );
	}
	if ( ! hash_equals( hash( 'sha256', keel_passkey_rp_id(), true ), $auth['rp_hash'] ) || ! ( $auth['flags'] & 0x01 ) ) {
		return new WP_Error( 'keel_passkey', __( 'The passkey was made for another site.', 'keel-speed-security' ) );
	}
	$key = keel_cose_to_pem( (array) $auth['cose'] );
	if ( ! $key || ! openssl_pkey_get_public( $key['pem'] ) ) {
		return new WP_Error( 'keel_passkey', __( 'This kind of passkey is not supported. Try another device.', 'keel-speed-security' ) );
	}
	$list = keel_passkeys_of( $user->ID );
	$id   = keel_b64u_encode( $auth['id'] );
	if ( isset( $list[ $id ] ) ) {
		return new WP_Error( 'keel_passkey', __( 'This passkey is already added.', 'keel-speed-security' ) );
	}
	if ( count( $list ) >= 10 ) {
		return new WP_Error( 'keel_passkey', __( 'You already have 10 passkeys. Remove one first.', 'keel-speed-security' ) );
	}
	$list[ $id ] = array(
		'id'      => $id,
		'pem'     => $key['pem'],
		'alg'     => $key['alg'],
		'count'   => (int) $auth['count'],
		'name'    => '' !== $name ? mb_substr( $name, 0, 60 ) : keel_describe_user_agent( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' ),
		'created' => time(),
		'used'    => 0,
	);
	update_user_meta( $user->ID, KEEL_PASSKEYS, $list );
	keel_security_log( 'passkey_added', __( 'Passkey added', 'keel-speed-security' ), $user->user_login );
	return true;
}

// Logging in with a passkey.

add_action( 'wp_ajax_nopriv_keel_passkey_challenge', 'keel_passkey_challenge' );
add_action( 'wp_ajax_keel_passkey_challenge', 'keel_passkey_challenge' );

/**
 * A login challenge for an anonymous visitor.
 */
function keel_passkey_challenge() {
	if ( ! keel_passkeys_on() ) {
		wp_send_json_error( array(), 403 );
	}
	$token     = wp_generate_password( 32, false, false );
	$challenge = random_bytes( 32 );
	set_transient( 'keel_pk_login_' . $token, keel_b64u_encode( $challenge ), 3 * MINUTE_IN_SECONDS );
	wp_send_json_success(
		array(
			'token'     => $token,
			'challenge' => keel_b64u_encode( $challenge ),
			'rpId'      => keel_passkey_rp_id(),
		)
	);
}

add_action( 'wp_ajax_nopriv_keel_passkey_login', 'keel_passkey_login' );
add_action( 'wp_ajax_keel_passkey_login', 'keel_passkey_login' );

/**
 * Check a passkey login and sign the user in.
 */
function keel_passkey_login() {
	if ( ! keel_passkeys_on() ) {
		wp_send_json_error( array(), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- one-time challenge token instead of a nonce; values are base64url, decoded and checked.
	$token     = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
	$challenge = keel_b64u_decode( (string) get_transient( 'keel_pk_login_' . $token ) );
	delete_transient( 'keel_pk_login_' . $token );
	$id        = isset( $_POST['id'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', wp_unslash( $_POST['id'] ) ) : '';
	$client    = keel_b64u_decode( isset( $_POST['client'] ) ? wp_unslash( $_POST['client'] ) : '' );
	$auth_raw  = keel_b64u_decode( isset( $_POST['auth'] ) ? wp_unslash( $_POST['auth'] ) : '' );
	$signature = keel_b64u_decode( isset( $_POST['signature'] ) ? wp_unslash( $_POST['signature'] ) : '' );
	$handle    = isset( $_POST['handle'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', wp_unslash( $_POST['handle'] ) ) : '';
	$redirect  = isset( $_POST['redirect'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect'] ) ), admin_url() ) : admin_url();
	// phpcs:enable

	$fail = function ( $why, $login = '' ) {
		keel_security_log( 'login_failed', sprintf( /* translators: %s: reason */ __( 'Passkey login refused: %s', 'keel-speed-security' ), $why ), $login );
		wp_send_json_error( array( 'message' => __( 'This passkey could not log you in. Use your password instead.', 'keel-speed-security' ) ), 403 );
	};

	if ( '' === $challenge ) {
		wp_send_json_error( array( 'message' => __( 'This request expired. Try again.', 'keel-speed-security' ) ), 400 );
	}
	$users = '' !== $handle ? get_users( array( 'meta_key' => KEEL_PASSKEY_HANDLE, 'meta_value' => $handle, 'number' => 1 ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
	$user  = $users ? $users[0] : null;
	$list  = $user ? keel_passkeys_of( $user->ID ) : array();
	if ( ! $user || ! isset( $list[ $id ] ) ) {
		$fail( __( 'unknown passkey', 'keel-speed-security' ) );
	}
	if ( ! keel_passkeys_allowed( $user ) ) {
		$fail( __( 'passkeys are not allowed for this account', 'keel-speed-security' ), $user->user_login );
	}
	$ok = keel_passkey_client_ok( $client, 'webauthn.get', $challenge );
	if ( is_wp_error( $ok ) ) {
		$fail( $ok->get_error_message(), $user->user_login );
	}
	$auth = keel_passkey_auth_data( $auth_raw );
	if ( is_wp_error( $auth ) || ! hash_equals( hash( 'sha256', keel_passkey_rp_id(), true ), $auth['rp_hash'] ) || ! ( $auth['flags'] & 0x01 ) ) {
		$fail( __( 'made for another site', 'keel-speed-security' ), $user->user_login );
	}
	$cred = $list[ $id ];
	if ( 1 !== openssl_verify( $auth_raw . hash( 'sha256', $client, true ), $signature, $cred['pem'], OPENSSL_ALGO_SHA256 ) ) {
		$fail( __( 'wrong signature', 'keel-speed-security' ), $user->user_login );
	}
	// A counter that goes back means a copied passkey.
	if ( $auth['count'] > 0 && $auth['count'] <= (int) $cred['count'] ) {
		$fail( __( 'the passkey counter went back (possible copy)', 'keel-speed-security' ), $user->user_login );
	}
	if ( function_exists( 'keel_user_locked_until' ) && keel_user_locked_until( $user->ID ) > time() ) {
		$fail( __( 'account locked', 'keel-speed-security' ), $user->user_login );
	}

	$list[ $id ]['count'] = (int) $auth['count'];
	$list[ $id ]['used']  = time();
	update_user_meta( $user->ID, KEEL_PASSKEYS, $list );

	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true, is_ssl() );
	do_action( 'wp_login', $user->user_login, $user ); // Alerts, login history and known devices.
	wp_send_json_success( array( 'redirect' => $redirect ) );
}

// Removing.

add_action(
	'admin_post_keel_passkey_remove',
	function () {
		check_admin_referer( 'keel_passkey_remove' );
		$user_id = isset( $_POST['user'] ) ? absint( $_POST['user'] ) : 0;
		$id      = isset( $_POST['id'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $_POST['id'] ) ) ) : '';
		if ( ! $user_id || ( get_current_user_id() !== $user_id && ! current_user_can( 'edit_user', $user_id ) ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		$list = keel_passkeys_of( $user_id );
		unset( $list[ $id ] );
		update_user_meta( $user_id, KEEL_PASSKEYS, $list );
		$user = get_userdata( $user_id );
		keel_security_log( 'passkey_removed', __( 'Passkey removed', 'keel-speed-security' ), $user ? $user->user_login : '' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'profile.php' ) );
		exit;
	}
);

// Screens.

/**
 * Scripts for adding and using passkeys.
 */
function keel_passkey_script() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$data = array(
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => is_user_logged_in() ? wp_create_nonce( 'keel_passkey' ) : '',
		'texts'   => array(
			'name'    => __( 'A name for this passkey (for example "Work laptop"):', 'keel-speed-security' ),
			'nosupp'  => __( 'This browser cannot use passkeys.', 'keel-speed-security' ),
			'cancel'  => __( 'Cancelled.', 'keel-speed-security' ),
			'working' => __( 'Waiting for your device…', 'keel-speed-security' ),
		),
	);
	?>
	<script>
	window.keelPasskey = <?php echo wp_json_encode( $data ); ?>;
	(function (cfg) {
		function b2a(s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) { s += '='; } var b = atob(s), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) { a[i] = b.charCodeAt(i); } return a.buffer; }
		function a2b(buf) { var a = new Uint8Array(buf), s = ''; for (var i = 0; i < a.length; i++) { s += String.fromCharCode(a[i]); } return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
		function post(data) { var f = new FormData(); Object.keys(data).forEach(function (k) { f.append(k, data[k]); }); return fetch(cfg.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
		function say(el, text, bad) { if (el) { el.textContent = text; el.style.color = bad ? '#b91c1c' : ''; } }
		cfg.supported = !!(window.PublicKeyCredential && navigator.credentials);
		document.addEventListener('click', function (e) {
			var add = e.target.closest('[data-keel-passkey-add]');
			var use = e.target.closest('[data-keel-passkey-login]');
			if (!add && !use) { return; }
			e.preventDefault();
			var out = document.querySelector((add || use).getAttribute('data-out') || '#keel-passkey-msg');
			if (!cfg.supported) { say(out, cfg.texts.nosupp, true); return; }
			say(out, cfg.texts.working);
			if (add) {
				var name = window.prompt(cfg.texts.name, '') || '';
				post({ action: 'keel_passkey_new', nonce: cfg.nonce }).then(function (r) {
					if (!r.success) { throw new Error(r.data && r.data.message); }
					var o = r.data;
					o.challenge = b2a(o.challenge); o.user.id = b2a(o.user.id);
					o.excludeCredentials = (o.excludeCredentials || []).map(function (c) { return { type: c.type, id: b2a(c.id) }; });
					return navigator.credentials.create({ publicKey: o });
				}).then(function (cred) {
					return post({ action: 'keel_passkey_save', nonce: cfg.nonce, name: name, client: a2b(cred.response.clientDataJSON), attestation: a2b(cred.response.attestationObject) });
				}).then(function (r) {
					say(out, r.data && r.data.message ? r.data.message : '', !r.success);
					if (r.success) { setTimeout(function () { location.reload(); }, 900); }
				}).catch(function (err) { say(out, err && err.name === 'NotAllowedError' ? cfg.texts.cancel : (err && err.message) || cfg.texts.cancel, true); });
				return;
			}
			var token;
			post({ action: 'keel_passkey_challenge' }).then(function (r) {
				if (!r.success) { throw new Error(''); }
				token = r.data.token;
				return navigator.credentials.get({ publicKey: { challenge: b2a(r.data.challenge), rpId: r.data.rpId, userVerification: 'preferred', timeout: 120000 } });
			}).then(function (cred) {
				var redirect = (document.querySelector('input[name="redirect_to"], input[name="redirect"]') || {}).value || use.getAttribute('data-redirect') || '';
				return post({ action: 'keel_passkey_login', token: token, id: a2b(cred.rawId), client: a2b(cred.response.clientDataJSON), auth: a2b(cred.response.authenticatorData), signature: a2b(cred.response.signature), handle: cred.response.userHandle ? a2b(cred.response.userHandle) : '', redirect: redirect });
			}).then(function (r) {
				if (r.success) { location.href = r.data.redirect; return; }
				say(out, r.data && r.data.message ? r.data.message : cfg.texts.cancel, true);
			}).catch(function (err) { say(out, err && err.name === 'NotAllowedError' ? cfg.texts.cancel : (err && err.message) || cfg.texts.cancel, true); });
		});
	})(window.keelPasskey);
	</script>
	<?php
}

/**
 * The "Log in with a passkey" button.
 *
 * @param string $redirect Where to go after login ('' = the form's redirect_to).
 */
function keel_passkey_login_button( $redirect = '' ) {
	if ( ! keel_passkeys_on() ) {
		return;
	}
	?>
	<div class="keel-passkey-login" style="margin:0 0 16px;">
		<button type="button" class="button button-secondary keel-passkey-btn" data-keel-passkey-login data-out="#keel-passkey-msg" data-redirect="<?php echo esc_url( $redirect ); ?>" style="width:100%;display:flex;align-items:center;justify-content:center;gap:8px;min-height:36px;">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21v-1a7 7 0 0 1 11-5.7"/><circle cx="18" cy="15" r="2.5"/><path d="M18 17.5V22l1.5-1"/></svg>
			<?php esc_html_e( 'Log in with a passkey', 'keel-speed-security' ); ?>
		</button>
		<p id="keel-passkey-msg" role="status" style="margin:6px 0 0;font-size:13px;"></p>
	</div>
	<?php
	keel_passkey_script();
}

add_action(
	'login_form',
	function () {
		keel_passkey_login_button();
	}
);

/**
 * The passkey list and "Add a passkey" button for one user.
 *
 * @param WP_User $user User.
 * @param bool    $front On a front-end page (no admin table markup).
 */
function keel_passkeys_manage( $user, $front = false ) {
	if ( ! keel_passkeys_allowed( $user ) ) {
		return;
	}
	$list = keel_passkeys_of( $user->ID );
	$own  = get_current_user_id() === $user->ID;
	?>
	<div class="keel-passkeys" id="keel-passkeys">
		<?php if ( $list ) : ?>
			<table class="<?php echo $front ? 'shop_table' : 'widefat striped'; ?>" style="max-width:640px;margin:0 0 12px;">
				<thead><tr><th><?php esc_html_e( 'Passkey', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Added', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Last used', 'keel-speed-security' ); ?></th><th></th></tr></thead>
				<tbody>
					<?php foreach ( $list as $cred ) : ?>
						<tr>
							<td><?php echo esc_html( $cred['name'] ); ?></td>
							<td><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $cred['created'] ) ); ?></td>
							<td><?php echo esc_html( $cred['used'] ? human_time_diff( (int) $cred['used'] ) . ' ' . __( 'ago', 'keel-speed-security' ) : __( 'never', 'keel-speed-security' ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Remove this passkey?', 'keel-speed-security' ) ) ); ?>)">
									<input type="hidden" name="action" value="keel_passkey_remove">
									<input type="hidden" name="user" value="<?php echo (int) $user->ID; ?>">
									<input type="hidden" name="id" value="<?php echo esc_attr( $cred['id'] ); ?>">
									<?php wp_nonce_field( 'keel_passkey_remove' ); ?>
									<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Remove', 'keel-speed-security' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p><?php esc_html_e( 'No passkeys yet. Add one to log in with your fingerprint, face or screen lock, without a password or code.', 'keel-speed-security' ); ?></p>
		<?php endif; ?>
		<?php if ( $own ) : ?>
			<p><button type="button" class="button<?php echo $front ? '' : ' button-secondary'; ?>" data-keel-passkey-add data-out="#keel-passkey-msg"><?php esc_html_e( 'Add a passkey', 'keel-speed-security' ); ?></button></p>
			<p id="keel-passkey-msg" role="status"></p>
			<?php keel_passkey_script(); ?>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Only the user can add a passkey, on their own device.', 'keel-speed-security' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Profile page section.
 *
 * @param WP_User $user User.
 */
function keel_passkeys_profile( $user ) {
	if ( ! keel_passkeys_allowed( $user ) ) {
		return;
	}
	?>
	<h2 id="keel-passkeys-title"><?php esc_html_e( 'Passkeys', 'keel-speed-security' ); ?></h2>
	<table class="form-table" role="presentation"><tr><th><?php esc_html_e( 'Log in without a password', 'keel-speed-security' ); ?></th><td><?php keel_passkeys_manage( $user ); ?></td></tr></table>
	<?php
}
add_action( 'show_user_profile', 'keel_passkeys_profile', 5 );
add_action( 'edit_user_profile', 'keel_passkeys_profile', 5 );

// Login security on the front end: [keel_login_security] and WooCommerce.

/**
 * Passkeys and two-factor status for the current user, for any page.
 *
 * @return string
 */
function keel_login_security_html() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$user = wp_get_current_user();
	ob_start();
	echo '<div class="keel-login-security">';
	if ( keel_passkeys_allowed( $user ) ) {
		echo '<h3>' . esc_html__( 'Passkeys', 'keel-speed-security' ) . '</h3>';
		keel_passkeys_manage( $user, true );
	}
	if ( function_exists( 'keel_2fa_applies' ) && keel_2fa_applies( $user ) ) {
		echo '<h3>' . esc_html__( 'Two-factor login', 'keel-speed-security' ) . '</h3><p>';
		if ( keel_2fa_user_enabled( $user ) ) {
			esc_html_e( 'On: you enter a code from your authenticator app after your password.', 'keel-speed-security' );
		} else {
			esc_html_e( 'On: a code is emailed to you after your password.', 'keel-speed-security' );
		}
		echo '</p>';
		// WooCommerce keeps customers out of wp-admin, so the link is only for staff there.
		if ( ! class_exists( 'WooCommerce' ) || current_user_can( 'edit_posts' ) ) {
			echo '<p><a href="' . esc_url( admin_url( 'profile.php#keel-2fa' ) ) . '">' . esc_html__( 'Set up an authenticator app or backup codes', 'keel-speed-security' ) . '</a></p>';
		}
	}
	echo '</div>';
	return (string) ob_get_clean();
}
add_shortcode( 'keel_login_security', 'keel_login_security_html' );

add_action(
	'init',
	function () {
		if ( ! keel_setting( 'passkeys_woo' ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_rewrite_endpoint( 'login-security', EP_ROOT | EP_PAGES );
		if ( ! get_option( 'keel_woo_endpoint_flushed' ) ) {
			flush_rewrite_rules( false );
			update_option( 'keel_woo_endpoint_flushed', 1, false );
		}
		add_filter(
			'woocommerce_account_menu_items',
			function ( $items ) {
				$logout = $items['customer-logout'] ?? null;
				unset( $items['customer-logout'] );
				$items['login-security'] = __( 'Login security', 'keel-speed-security' );
				if ( $logout ) {
					$items['customer-logout'] = $logout;
				}
				return $items;
			}
		);
		add_action(
			'woocommerce_account_login-security_endpoint',
			function () {
				echo keel_login_security_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
			}
		);
		add_action(
			'woocommerce_login_form_end',
			function () {
				keel_passkey_login_button( wc_get_page_permalink( 'myaccount' ) );
			}
		);
	}
);

// Admin: who uses passkeys.

/**
 * Login & accounts > Passkeys.
 */
function keel_panel_passkeys() {
	if ( ! is_ssl() && 'localhost' !== keel_passkey_rp_id() ) {
		keel_admin_notice( 'warn', __( 'Passkeys only work on sites served over https. Switch the site to https first.', 'keel-speed-security' ) );
	}
	$users = get_users( array( 'meta_key' => KEEL_PASSKEYS, 'meta_compare' => 'EXISTS', 'number' => 200, 'fields' => array( 'ID', 'user_login', 'display_name' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	keel_admin_card_open( __( 'Who uses passkeys', 'keel-speed-security' ), 'key', __( 'Each person adds passkeys in their own profile, on the device they use. Add yours now:', 'keel-speed-security' ), '<a class="st-btn st-btn--small st-btn--primary" href="' . esc_url( admin_url( 'profile.php#keel-passkeys-title' ) ) . '">' . esc_html__( 'Add a passkey to my account', 'keel-speed-security' ) . '</a>' );
	$rows = array();
	foreach ( $users as $u ) {
		$list = keel_passkeys_of( (int) $u->ID );
		if ( $list ) {
			$rows[] = array( $u, $list );
		}
	}
	if ( ! $rows ) {
		echo '<p class="st-muted">' . esc_html__( 'Nobody has added a passkey yet.', 'keel-speed-security' ) . '</p>';
	} else {
		echo '<table class="st-table"><thead><tr><th>' . esc_html__( 'User', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Passkeys', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Last used', 'keel-speed-security' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$used = max( array_map( function ( $c ) { return (int) $c['used']; }, $row[1] ) );
			echo '<tr><td><a href="' . esc_url( get_edit_user_link( (int) $row[0]->ID ) . '#keel-passkeys-title' ) . '">' . esc_html( $row[0]->display_name . ' (' . $row[0]->user_login . ')' ) . '</a></td><td>' . esc_html( implode( ', ', wp_list_pluck( $row[1], 'name' ) ) ) . '</td><td>' . esc_html( $used ? human_time_diff( $used ) . ' ' . __( 'ago', 'keel-speed-security' ) : __( 'never', 'keel-speed-security' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	keel_admin_card_close();
}
