<?php
/**
 * SPF, DKIM and DMARC check for the domain email is sent from.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The domain in the "From" address.
 *
 * @return string
 */
function keel_mail_dns_domain() {
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$from = (string) apply_filters( 'wp_mail_from', 'wordpress@' . preg_replace( '/^www\./', '', $host ) );
	$at   = strrpos( $from, '@' );
	return false === $at ? '' : strtolower( trim( substr( $from, $at + 1 ) ) );
}

/**
 * What the service in use needs in SPF, and its usual DKIM names.
 *
 * @return array { name, spf, dkim[] }
 */
function keel_mail_dns_service() {
	$services = array(
		'google'   => array( 'Google', '_spf.google.com', array( 'google' ) ),
		'gmail'    => array( 'Google', '_spf.google.com', array( 'google' ) ),
		'outlook'  => array( 'Microsoft 365', 'spf.protection.outlook.com', array( 'selector1', 'selector2' ) ),
		'brevo'    => array( 'Brevo', 'spf.brevo.com', array( 'brevo1', 'brevo2', 'mail' ) ),
		'mailgun'  => array( 'Mailgun', 'mailgun.org', array( 'pic', 'mx', 'k1', 'krs', 'smtp', 'mailo' ) ),
		'sendgrid' => array( 'SendGrid', 'sendgrid.net', array( 's1', 's2' ) ),
		'postmark' => array( 'Postmark', 'spf.mtasv.net', array() ),
		'ses'      => array( 'Amazon SES', 'amazonses.com', array() ),
	);
	$mode     = keel_mail_mode();
	$provider = 'php' === $mode ? '' : ( 'google' === $mode ? 'google' : (string) keel_setting( 'smtp_provider' ) );
	if ( ! isset( $services[ $provider ] ) ) {
		return array( 'name' => '', 'spf' => '', 'dkim' => array() );
	}
	list( $name, $spf, $dkim ) = $services[ $provider ];
	return array( 'name' => $name, 'spf' => $spf, 'dkim' => $dkim );
}

/**
 * TXT records of a name.
 *
 * @param string $name DNS name.
 * @return string[]|false False when DNS can't be read.
 */
function keel_mail_dns_txt( $name ) {
	if ( ! function_exists( 'dns_get_record' ) ) {
		return false;
	}
	$records = @dns_get_record( $name, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing name is a normal answer.
	if ( false === $records ) {
		return array();
	}
	$out = array();
	foreach ( (array) $records as $r ) {
		$out[] = isset( $r['entries'] ) ? implode( '', (array) $r['entries'] ) : (string) ( $r['txt'] ?? '' );
	}
	return $out;
}

/**
 * Whether an SPF record allows a service, looking one level into its includes.
 *
 * @param string $spf SPF record.
 * @param string $need Include the service needs.
 * @return bool
 */
function keel_mail_dns_spf_allows( $spf, $need ) {
	if ( preg_match( '/\binclude:' . preg_quote( $need, '/' ) . '\b/i', $spf ) ) {
		return true;
	}
	preg_match_all( '/\binclude:([^\s]+)/i', $spf, $m );
	foreach ( array_slice( $m[1], 0, 8 ) as $inner ) {
		foreach ( (array) keel_mail_dns_txt( $inner ) as $txt ) {
			if ( 0 === stripos( $txt, 'v=spf1' ) && preg_match( '/\binclude:' . preg_quote( $need, '/' ) . '\b/i', $txt ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Check SPF, DKIM and DMARC (cached for an hour).
 *
 * @param bool $fresh Look up again.
 * @return array { domain, service, error, checks: [ key => { state, title, text, fix } ] }
 */
function keel_mail_dns_check( $fresh = false ) {
	$domain  = keel_mail_dns_domain();
	$service = keel_mail_dns_service();
	$key     = 'keel_mail_dns_' . md5( $domain . '|' . $service['spf'] );
	$cached  = $fresh ? false : get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$out = array(
		'domain'  => $domain,
		'service' => $service['name'],
		'error'   => '',
		'checks'  => array(),
		'time'    => time(),
	);
	if ( '' === $domain || ! preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain ) ) {
		$out['error'] = __( 'The "Send from" address has no real domain to check.', 'keel-speed-security' );
		return $out;
	}
	if ( false === keel_mail_dns_txt( $domain ) ) {
		$out['error'] = __( 'This server can\'t look up DNS records (PHP\'s dns_get_record is turned off).', 'keel-speed-security' );
		return $out;
	}

	// SPF: which servers may send for the domain.
	$spf = array_values(
		array_filter(
			keel_mail_dns_txt( $domain ),
			function ( $txt ) {
				return 0 === stripos( trim( $txt ), 'v=spf1' );
			}
		)
	);
	$want = $service['spf'] ? 'include:' . $service['spf'] : ( 'php' === keel_mail_mode() ? 'a mx' : '' );
	if ( ! $spf ) {
		$out['checks']['spf'] = array(
			'bad',
			__( 'SPF: missing', 'keel-speed-security' ),
			__( 'Nothing says which servers may send email for this domain, so inboxes are more likely to mark it as spam.', 'keel-speed-security' ),
			/* translators: %s: TXT record */
			sprintf( __( 'Add a TXT record on %1$s: %2$s', 'keel-speed-security' ), $domain, 'v=spf1 ' . ( $want ? $want . ' ' : '' ) . '~all' ),
		);
	} elseif ( count( $spf ) > 1 ) {
		$out['checks']['spf'] = array(
			'bad',
			__( 'SPF: more than one record', 'keel-speed-security' ),
			__( 'A domain may only have one SPF record. With two, inboxes ignore both.', 'keel-speed-security' ),
			__( 'Merge them into one TXT record that starts with v=spf1 and lists every service once.', 'keel-speed-security' ),
		);
	} elseif ( preg_match( '/[+]all\b/i', $spf[0] ) ) {
		$out['checks']['spf'] = array(
			'bad',
			__( 'SPF: allows everyone', 'keel-speed-security' ),
			__( 'The record ends with +all, so any server in the world may send as this domain.', 'keel-speed-security' ),
			__( 'Change +all to ~all.', 'keel-speed-security' ),
		);
	} elseif ( $service['spf'] && ! keel_mail_dns_spf_allows( $spf[0], $service['spf'] ) ) {
		$out['checks']['spf'] = array(
			'warn',
			/* translators: %s: service */
			sprintf( __( 'SPF: %s not listed', 'keel-speed-security' ), $service['name'] ),
			$spf[0],
			/* translators: 1: include, 2: service */
			sprintf( __( 'Add %1$s to the record, before ~all or -all, so %2$s may send for you.', 'keel-speed-security' ), $want, $service['name'] ),
		);
	} else {
		$out['checks']['spf'] = array( 'ok', __( 'SPF: set', 'keel-speed-security' ), $spf[0], '' );
	}

	// DKIM: a signature key under <name>._domainkey.
	$names = array_values( array_unique( array_merge( $service['dkim'], array( 'default', 'dkim', 'mail', 'k1', 's1', 's2', 'selector1', 'selector2', 'google', 'smtp', 'mx', 'brevo1', 'mandrill', 'zoho', 'protonmail', 'fm1' ) ) ) );
	$found = array();
	$start = microtime( true );
	foreach ( $names as $name ) {
		// A CNAME (SendGrid, Microsoft) answers with the key it points to.
		foreach ( (array) keel_mail_dns_txt( $name . '._domainkey.' . $domain ) as $txt ) {
			if ( preg_match( '/(?:^|;)\s*p=[A-Za-z0-9+\/]{40,}/', $txt ) ) { // A real public key, not a wildcard answer.
				$found[] = $name;
				break;
			}
		}
		if ( microtime( true ) - $start > 5 ) {
			break;
		}
	}
	if ( $found ) {
		/* translators: %s: names */
		$out['checks']['dkim'] = array( 'ok', __( 'DKIM: set', 'keel-speed-security' ), sprintf( __( 'Found under: %s', 'keel-speed-security' ), implode( ', ', $found ) ), '' );
	} else {
		$out['checks']['dkim'] = array(
			'php' === keel_mail_mode() ? 'info' : 'warn',
			__( 'DKIM: not found under the usual names', 'keel-speed-security' ),
			__( 'DKIM signs each email so inboxes can see it really came from you. Amazon SES and Postmark use their own names, which Keel can\'t guess.', 'keel-speed-security' ),
			$service['name']
				/* translators: %s: service */
				? sprintf( __( 'Open the domain settings in %s: it shows the DKIM records to add at your domain host.', 'keel-speed-security' ), $service['name'] )
				: __( 'Your mail service or host shows the DKIM record to add. Sending through a mail service (above) makes this easy.', 'keel-speed-security' ),
		);
	}

	// DMARC: what inboxes should do with mail that fails the checks.
	$dmarc = array_values(
		array_filter(
			keel_mail_dns_txt( '_dmarc.' . $domain ),
			function ( $txt ) {
				return 0 === stripos( trim( $txt ), 'v=DMARC1' );
			}
		)
	);
	if ( ! $dmarc ) {
		$out['checks']['dmarc'] = array(
			'warn',
			__( 'DMARC: missing', 'keel-speed-security' ),
			__( 'Gmail and Yahoo expect a DMARC record from domains that send a lot, and it stops others sending as you.', 'keel-speed-security' ),
			/* translators: 1: name, 2: value */
			sprintf( __( 'Add a TXT record on %1$s: %2$s', 'keel-speed-security' ), '_dmarc.' . $domain, 'v=DMARC1; p=none; rua=mailto:dmarc@' . $domain ),
		);
	} elseif ( preg_match( '/\bp\s*=\s*none\b/i', $dmarc[0] ) ) {
		$out['checks']['dmarc'] = array(
			'ok',
			__( 'DMARC: set (watching only)', 'keel-speed-security' ),
			$dmarc[0],
			__( 'Once SPF and DKIM pass, change p=none to p=quarantine so fake emails in your name go to spam.', 'keel-speed-security' ),
		);
	} else {
		$out['checks']['dmarc'] = array( 'ok', __( 'DMARC: set', 'keel-speed-security' ), $dmarc[0], '' );
	}

	set_transient( $key, $out, HOUR_IN_SECONDS );
	return $out;
}

/**
 * The domain check card on Email delivery.
 */
function keel_mail_dns_card() {
	$check = keel_mail_dns_check();
	$sub   = $check['domain']
		/* translators: %s: domain */
		? sprintf( __( 'Whether %s tells inboxes your emails are genuine. Missing records are the most common reason site email lands in spam.', 'keel-speed-security' ), $check['domain'] )
		: '';
	keel_admin_card_open( __( 'Domain check: SPF, DKIM and DMARC', 'keel-speed-security' ), 'shield', $sub, keel_admin_tool_button_html( 'keel_mail_dns_recheck', __( 'Check again', 'keel-speed-security' ), 'small', 'refresh' ) );
	if ( $check['error'] ) {
		keel_admin_notice( 'warn', $check['error'] );
	}
	if ( $check['checks'] ) {
		echo '<ul class="st-checks st-mail-dns">';
		foreach ( $check['checks'] as $c ) {
			list( $state, $title, $text, $fix ) = $c;
			echo '<li class="st-mail-dns__row">' . keel_admin_pill( $state, $title ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- escaped by the helper.
			echo preg_match( '/^v=/i', $text ) ? '<code class="st-mail-dns__value">' . esc_html( $text ) . '</code>' : '<span class="st-mail-dns__value">' . esc_html( $text ) . '</span>';
			if ( $fix ) {
				echo '<span class="st-muted st-mail-dns__fix">' . esc_html( $fix ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';
		/* translators: %s: time ago */
		echo '<p class="st-muted">' . esc_html( sprintf( __( 'Checked %s ago. DNS changes can take an hour to show.', 'keel-speed-security' ), human_time_diff( (int) $check['time'] ) ) ) . '</p>';
	}
	keel_admin_card_close();
}

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_mail_dns_recheck'] = array(
			'tools',
			'email',
			function () {
				keel_mail_dns_check( true );
				return 'mail_dns_checked';
			},
		);
		return $tools;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $texts ) {
		return $texts + array(
			'mail_dns_checked' => array( 'ok', __( 'Domain records checked again.', 'keel-speed-security' ) ),
		);
	}
);
