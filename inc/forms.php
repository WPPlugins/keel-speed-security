<?php
/**
 * Form protection: bots and spam on every form of the site.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugins and form types that can be protected: key => [ label, active?
 *
 * @return array
 */
function keel_forms_targets() {
	return array(
		'comments'    => array( __( 'Comments and product reviews', 'keel-speed-security' ), true ),
		'other'       => array( __( 'Any other form with a message, email or password field', 'keel-speed-security' ), true ),
	);
}

/**
 * Whether a form type is protected.
 *
 * @param string $target Key of keel_forms_targets().
 * @return bool
 */
function keel_forms_target_on( $target ) {
	return keel_setting( 'forms_enabled' ) && in_array( $target, (array) keel_setting( 'forms_targets' ), true );
}

/**
 * Signature of a page time (or of "time + js" for the interaction token).
 *
 * @param string $value Value.
 * @return string
 */
function keel_forms_sign( $value ) {
	return substr( hash_hmac( 'sha256', 'keel-forms|' . $value, wp_salt( 'nonce' ) ), 0, 24 );
}

/**
 * The captcha chosen, if its keys are set.
 *
 * @return string
 */
function keel_forms_captcha() {
	return '';
}


// Front end.

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! keel_setting( 'forms_enabled' ) || ! keel_setting( 'forms_targets' ) || ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) ) {
			return;
		}
		$time     = (string) time();
		$provider = keel_forms_captcha();
		wp_enqueue_script( 'keel-forms', KEEL_URI . '/assets/forms.js', array(), keel_asset_version( 'assets/forms.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'keel-forms',
			'keelForms',
			array(
				't'       => $time,
				's'       => keel_forms_sign( $time ),
				'j'       => keel_forms_sign( $time . '|js' ),
				'captcha' => $provider,
				'other'   => keel_forms_target_on( 'other' ) ? 1 : 0,
				'trap'    => __( 'Leave this field empty', 'keel-speed-security' ),
			)
		);
	}
);

// Never park the form script behind "Delay scripts".
add_filter(
	'script_loader_tag',
	function ( $tag, $handle ) {
		return 'keel-forms' === $handle ? str_replace( '<script ', '<script data-no-delay ', $tag ) : $tag;
	},
	10,
	2
);

// Checks.

/**
 * Words people paste that are never part of the message.
 *
 * @param string $key Field name.
 * @return bool
 */
function keel_forms_skip_field( $key ) {
	return (bool) preg_match( '/^(keel_fp_|_wp|_wpcf7|_wpnonce|g-recaptcha|h-captcha|cf-turnstile|pass|pwd|password|woocommerce-|wpforms\[id|gform_|is_submit|state_|action$|security$|nonce)/i', (string) $key );
}

/**
 * Text and email addresses in a submission.
 *
 * @param array $data Submitted fields (nested arrays allowed).
 * @return array { text, emails[] }.
 */
function keel_forms_content( $data ) {
	$text   = array();
	$emails = array();
	$walk   = function ( $value, $key ) use ( &$walk, &$text, &$emails ) {
		if ( keel_forms_skip_field( $key ) ) {
			return;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$walk( $v, $k );
			}
			return;
		}
		$value = trim( (string) $value );
		if ( '' === $value || strlen( $value ) > 20000 ) {
			return;
		}
		if ( is_email( $value ) ) {
			$emails[] = strtolower( $value );
			return;
		}
		$text[] = $value;
	};
	foreach ( (array) $data as $key => $value ) {
		$walk( $value, $key );
	}
	return array( 'text' => implode( "\n", $text ), 'emails' => array_values( array_unique( $emails ) ) );
}

/**
 * Fingerprint of a text (lower case, letters and digits only), or '' when too short.
 *
 * @param string $text Text.
 * @return string
 */
function keel_forms_fingerprint( $text ) {
	$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	$plain = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $lower );
	return preg_match_all( '/./us', $plain ) < 20 ? '' : sha1( $plain ); // Letters, not bytes (no mbstring needed).
}




/**
 * Check one submission (once per request).
 *
 * @param string $form Form type (key of keel_forms_targets(), or a plugin name).
 * @param array  $data Submitted fields; $_POST when null.
 * @param bool   $needs_marker Fail when the hidden fields are missing.
 * @return string Why it was refused ('' = fine).
 */
function keel_forms_check( $form, $data = null, $needs_marker = true ) {
	static $done = null;
	if ( null !== $done ) {
		return $done;
	}
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
		return $done = ''; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
	}
	if ( keel_ip_is_trusted( keel_client_ip() ) ) {
		return $done = ''; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
	}
	$data   = null === $data ? wp_unslash( $_POST ) : $data; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only spam checks.
	$reason = keel_forms_reason( $data, $needs_marker );
	$done   = $reason;
	if ( '' !== $reason ) {
		keel_forms_blocked( $form, $reason, $data );
	}
	return $reason;
}

/**
 * The checks themselves.
 *
 * @param array $data Submitted fields.
 * @param bool  $needs_marker Fail when the hidden fields are missing.
 * @return string
 */
function keel_forms_reason( $data, $needs_marker ) {
	$time = (string) ( $data['keel_fp_t'] ?? '' );
	if ( '' === $time ) {
		return $needs_marker && keel_setting( 'forms_js_required' ) ? __( 'sent without opening the page (no form check fields)', 'keel-speed-security' ) : '';
	}
	if ( '' !== trim( (string) ( $data['keel_fp_website'] ?? '' ) ) ) {
		return __( 'filled in the hidden trap field', 'keel-speed-security' );
	}
	if ( ! ctype_digit( $time ) || ! hash_equals( keel_forms_sign( $time ), (string) ( $data['keel_fp_s'] ?? '' ) ) ) {
		return __( 'forged form check fields', 'keel-speed-security' );
	}
	$seconds = time() - (int) $time;
	$minimum = max( 0, (int) keel_setting( 'forms_min_seconds' ) );
	if ( $seconds < $minimum ) {
		/* translators: %d: seconds */
		return sprintf( __( 'sent %d seconds after the page opened', 'keel-speed-security' ), max( 0, $seconds ) );
	}
	if ( keel_setting( 'forms_js_required' ) && ! hash_equals( keel_forms_sign( $time . '|js' ), (string) ( $data['keel_fp_j'] ?? '' ) ) ) {
		return __( 'no typing, tapping or clicking on the page', 'keel-speed-security' );
	}

	$content = keel_forms_content( $data );
	$text    = $content['text'];

	$print = keel_forms_fingerprint( $text );
	if ( $print ) {
		$known = (array) get_option( 'keel_spam_hashes', array() );
		if ( isset( $known[ $print ] ) ) {
			return __( 'the same message was blocked as spam on another of your sites', 'keel-speed-security' );
		}
	}

	return '';
}

/**
 * Log a blocked submission, remember its fingerprint, and block the sender after too many.
 *
 * @param string $form Form type.
 * @param string $reason Why.
 * @param array  $data Submitted fields.
 */
function keel_forms_blocked( $form, $reason, $data ) {
	$labels = keel_forms_targets();
	$name   = isset( $labels[ $form ] ) ? $labels[ $form ][0] : $form;
	$path   = substr( sanitize_text_field( function_exists( 'keel_request_path' ) ? keel_request_path() : '' ), 0, 120 );
	$email  = keel_forms_content( $data )['emails'][0] ?? '';
	/* translators: 1: form, 2: reason */
	keel_security_log( 'form_spam', sprintf( __( 'Spam stopped on %1$s: %2$s', 'keel-speed-security' ), $name, $reason ), '', array_filter( array( 'form' => $form, 'path' => $path, 'reason' => $reason, 'email' => $email ) ) );

	// Share the fingerprint of real text (not empty bot posts) with the hub.
	$print = keel_forms_fingerprint( keel_forms_content( $data )['text'] );
	if ( $print && keel_setting( 'hub_share_spam' ) ) {
		$queue = (array) get_option( 'keel_spam_hashes_new', array() );
		if ( ! in_array( $print, $queue, true ) && count( $queue ) < 500 ) {
			$queue[] = $print;
			update_option( 'keel_spam_hashes_new', $queue, false );
		}
	}

	$limit = (int) keel_setting( 'forms_ban_limit' );
	$ip    = keel_client_ip();
	if ( $limit < 1 || keel_ip_is_trusted( $ip ) ) {
		return;
	}
	$counted = keel_firewall_count( $ip, array( 'form_spam' ), DAY_IN_SECONDS / MINUTE_IN_SECONDS );
	if ( $counted['count'] >= $limit ) {
		$minutes = max( 1, (int) keel_setting( 'forms_ban_hours' ) ) * 60;
		/* translators: %d: count */
		$why  = sprintf( _n( 'after %d spam message', 'after %d spam messages', $counted['count'], 'keel-speed-security' ), $counted['count'] );
		$kind = keel_firewall_ban( $ip, $minutes, 'spam', $counted['count'], $why );
		if ( $kind ) {
			keel_security_log( 'lockout', keel_firewall_ban_message( $kind, $minutes, $why ) );
		}
	}
}

/**
 * The message shown to a refused visitor.
 *
 * @return string
 */
function keel_forms_message() {
	return __( 'Your message could not be sent because it looked automated. Please wait a moment, check the form and try again. If this keeps happening, contact us another way.', 'keel-speed-security' );
}

// Where the checks run.

add_filter(
	'preprocess_comment',
	function ( $comment ) {
		if ( ! keel_forms_target_on( 'comments' ) || in_array( $comment['comment_type'] ?? '', array( 'pingback', 'trackback' ), true ) || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $comment;
		}
		if ( '' !== keel_forms_check( 'comments' ) ) {
			wp_die( esc_html( keel_forms_message() ), esc_html__( 'Comment not sent', 'keel-speed-security' ), array( 'response' => 403, 'back_link' => true ) );
		}
		return $comment;
	},
	1
);


/**
 * Requests that a known plugin checks itself (so it shows its own error).
 *
 * @return bool
 */
function keel_forms_known_request() {
	// phpcs:disable WordPress.Security.NonceVerification
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
	if ( in_array( $action, array( 'wpforms_submit', 'elementor_pro_forms_send_form', 'fluentform_submit', 'frm_entries_create', 'frm_forms_preview' ), true ) ) {
		return true;
	}
	if ( isset( $_GET['wc-ajax'] ) || isset( $_POST['woocommerce-login-nonce'] ) || isset( $_POST['woocommerce-register-nonce'] ) || isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
		return true;
	}
	if ( isset( $_POST['gform_submit'] ) || isset( $_POST['_wpcf7'] ) || isset( $_POST['frm_action'] ) || isset( $_POST['wpforms'] ) ) {
		return true;
	}
	// phpcs:enable
	$path = function_exists( 'keel_request_path' ) ? keel_request_path() : '';
	return false !== strpos( $path, 'wp-comments-post.php' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || false !== strpos( $path, '/wp-json/' );
}

// Every other form that carries the hidden fields.
add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['keel_fp_t'] ) || ! keel_forms_target_on( 'other' ) || is_admin() && ! wp_doing_ajax() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- only compared, never stored.
			return;
		}
		if ( keel_forms_known_request() || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return;
		}
		if ( '' === keel_forms_check( 'other', null, false ) ) {
			return;
		}
		if ( wp_doing_ajax() || wp_is_json_request() ) {
			wp_send_json_error( array( 'message' => keel_forms_message() ), 403 );
		}
		wp_die( esc_html( keel_forms_message() ), esc_html__( 'Message not sent', 'keel-speed-security' ), array( 'response' => 403, 'back_link' => true ) );
	},
	20
);
