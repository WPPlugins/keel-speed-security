<?php
/**
 * More firewall: fake crawlers, empty form posts, referrer and hostname rules, the
 * "Access denied" page (message, mistake report, unlock email), attack surge alerts,
 * learning mode for attack patterns, CDN presets for the visitor IP and the .htaccess self-test.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The visitor's browser name, as sent.
 *
 * @return string
 */
function keel_request_agent() {
	return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
}

/**
 * Wildcard patterns (one per line, * = anything) as one regex, or ''.
 *
 * @param string $text Patterns.
 * @return string
 */
function keel_wildcard_regex( $text ) {
	$parts = array();
	foreach ( preg_split( '/[\r\n]+/', (string) $text ) as $line ) {
		$line = strtolower( trim( $line ) );
		if ( '' !== $line ) {
			$parts[] = str_replace( '\*', '.*', preg_quote( $line, '#' ) );
		}
	}
	return $parts ? '#(' . implode( '|', $parts ) . ')#i' : '';
}

/**
 * Reverse DNS name of an address, cached a day.
 *
 * @param string $ip IP.
 * @return string
 */
function keel_ip_hostname( $ip ) {
	$key  = 'keel_rdns_' . md5( $ip );
	$host = get_transient( $key );
	if ( false === $host ) {
		$host = function_exists( 'gethostbyaddr' ) ? (string) @gethostbyaddr( $ip ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$host = $host === $ip ? '' : strtolower( $host );
		set_transient( $key, $host, DAY_IN_SECONDS );
	}
	return (string) $host;
}

// Extra reasons to refuse a request (called from the firewall gate).

/**
 * Why the request is refused, or ''.
 *
 * @param string $ip IP.
 * @return string
 */
function keel_firewall_extra_reason( $ip ) {
	$agent = keel_request_agent();

	if ( keel_setting( 'fake_crawlers' ) && preg_match( '/googlebot|bingbot|applebot|duckduckbot|yandexbot/i', $agent ) && ! keel_is_search_crawler( $ip ) ) {
		$path = substr( sanitize_text_field( keel_request_path() ), 0, 120 );
		/* translators: 1: bot name, 2: path */
		keel_security_log( 'fake_crawler', sprintf( __( 'Pretended to be %1$s on %2$s', 'keel-speed-security' ), preg_match( '/(googlebot|bingbot|applebot|duckduckbot|yandexbot)/i', $agent, $m ) ? $m[1] : 'a crawler', '' === $path ? '/' : $path ) );
		return __( 'Fake search engine crawler', 'keel-speed-security' );
	}

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	if ( keel_setting( 'block_empty_post' ) && 'POST' === $method && '' === $agent && empty( $_SERVER['HTTP_REFERER'] ) && empty( $_SERVER['HTTP_AUTHORIZATION'] ) && ! ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return __( 'Form post without browser name and referrer', 'keel-speed-security' );
	}

	$referrers = keel_wildcard_regex( (string) keel_setting( 'block_referrers' ) );
	if ( $referrers && ! empty( $_SERVER['HTTP_REFERER'] ) && preg_match( $referrers, preg_replace( '#^https?://#i', '', esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) ) ) ) {
		return __( 'Referrer on the block list', 'keel-speed-security' );
	}

	$hostnames = keel_wildcard_regex( (string) keel_setting( 'block_hostnames' ) );
	if ( $hostnames ) {
		$host = keel_ip_hostname( $ip );
		if ( '' !== $host && preg_match( $hostnames, $host ) ) {
			/* translators: %s: hostname */
			return sprintf( __( 'Hostname on the block list (%s)', 'keel-speed-security' ), $host );
		}
	}
	return '';
}

// The "Access denied" page.

add_filter(
	'keel_block_page_extra',
	function ( $html, $ip, $reason ) {
		$box  = 'margin:16px 0 0;padding:16px 0 0;border-top:1px solid #e5e7eb;';
		$in   = 'width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font:inherit;margin:4px 0 8px;';
		$btn  = 'padding:8px 14px;border:0;border-radius:6px;background:#111827;color:#fff;font:inherit;cursor:pointer;';
		$out  = '';
		$note = (string) ( $GLOBALS['keel_block_note'] ?? '' );

		$message = trim( (string) keel_setting( 'block_message' ) );
		if ( '' !== $message ) {
			$out .= '<p style="margin:12px 0 0;color:#374151;">' . nl2br( esc_html( $message ) ) . '</p>';
		}
		if ( '' !== $note ) {
			$out .= '<p role="status" style="margin:12px 0 0;padding:10px 12px;background:#ecfdf5;color:#065f46;border-radius:6px;">' . esc_html( $note ) . '</p>';
		}
		$nonce = wp_create_nonce( 'keel_block_form' );
		if ( keel_setting( 'block_report' ) ) {
			$out .= '<details style="' . $box . '"><summary style="cursor:pointer;font-weight:600;">' . esc_html__( 'I am a real person, this is a mistake', 'keel-speed-security' ) . '</summary><form method="post" style="margin:8px 0 0;">'
				. '<input type="hidden" name="keel_block_form" value="report"><input type="hidden" name="_keel_nonce" value="' . esc_attr( $nonce ) . '">'
				. '<label style="font-size:14px;">' . esc_html__( 'Your email (optional, for a reply)', 'keel-speed-security' ) . '<input type="email" name="email" style="' . $in . '"></label>'
				. '<label style="font-size:14px;">' . esc_html__( 'What were you trying to do?', 'keel-speed-security' ) . '<textarea name="message" rows="3" maxlength="1000" required style="' . $in . '"></textarea></label>'
				. '<button type="submit" style="' . $btn . '">' . esc_html__( 'Send to the site owner', 'keel-speed-security' ) . '</button></form></details>';
		}
		if ( keel_setting( 'unlock_email' ) ) {
			$out .= '<details style="' . $box . '"><summary style="cursor:pointer;font-weight:600;">' . esc_html__( 'I am the administrator', 'keel-speed-security' ) . '</summary><form method="post" style="margin:8px 0 0;">'
				. '<input type="hidden" name="keel_block_form" value="unlock"><input type="hidden" name="_keel_nonce" value="' . esc_attr( $nonce ) . '">'
				. '<label style="font-size:14px;">' . esc_html__( 'Email address of your administrator account', 'keel-speed-security' ) . '<input type="email" name="email" required style="' . $in . '"></label>'
				. '<button type="submit" style="' . $btn . '">' . esc_html__( 'Email me an unlock link', 'keel-speed-security' ) . '</button></form></details>';
		}
		return $html . $out;
	},
	10,
	3
);

/**
 * Count one use of a form for an address; false when over the limit.
 *
 * @param string $what Form.
 * @param string $ip IP.
 * @param int    $max Per hour.
 * @return bool
 */
function keel_block_form_allowed( $what, $ip, $max ) {
	$key = 'keel_bf_' . $what . '_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return true;
}

// Forms on the page and the unlock link (before the gate turns the visitor away).
add_action(
	'init',
	function () {
		$ip = keel_client_ip();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the proof.
		if ( isset( $_GET['keel_unlock'] ) && keel_setting( 'unlock_email' ) ) {
			$token = sanitize_key( wp_unslash( $_GET['keel_unlock'] ) );
			$data  = get_transient( 'keel_unlock_' . $token );
			// phpcs:enable
			if ( is_array( $data ) && ! empty( $data['ip'] ) ) {
				delete_transient( 'keel_unlock_' . $token );
				keel_unlock_ip( $data['ip'] );
				if ( $data['ip'] !== $ip ) {
					keel_unlock_ip( $ip );
				}
				/* translators: %s: IP */
				keel_security_log( 'unlocked', sprintf( __( 'Unblocked %s with an emailed link', 'keel-speed-security' ), $data['ip'] ), (string) ( $data['user'] ?? '' ) );
				wp_safe_redirect( add_query_arg( 'keel_unlocked', 1, wp_login_url() ) );
				exit;
			}
			$GLOBALS['keel_block_note'] = __( 'This unlock link has expired or was already used. Ask for a new one below.', 'keel-speed-security' );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked just below.
		if ( empty( $_POST['keel_block_form'] ) || ! isset( $_POST['_keel_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_keel_nonce'] ) ), 'keel_block_form' ) ) {
			return;
		}
		$form  = sanitize_key( wp_unslash( $_POST['keel_block_form'] ) );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$block = keel_firewall_block_reason( $ip );
		if ( '' === $block && function_exists( 'keel_country_reason' ) ) {
			$block = keel_country_reason( $ip );
		}
		if ( '' === $block ) {
			$block = keel_firewall_extra_reason( $ip );
		}

		if ( 'unlock' === $form && keel_setting( 'unlock_email' ) ) {
			// Same answer whether or not the address belongs to an administrator.
			$GLOBALS['keel_block_note'] = __( 'If this is the email address of an administrator, a link is on its way. It works for 30 minutes.', 'keel-speed-security' );
			if ( ! keel_block_form_allowed( 'unlock', $ip, 3 ) ) {
				return;
			}
			$user = $email ? get_user_by( 'email', $email ) : false;
			if ( $user && user_can( $user, 'manage_options' ) ) {
				$token = strtolower( wp_generate_password( 32, false, false ) );
				set_transient( 'keel_unlock_' . $token, array( 'ip' => $ip, 'user' => $user->user_login ), 30 * MINUTE_IN_SECONDS );
				keel_mail(
					$user->user_email,
					'[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . __( 'Unlock link for your address', 'keel-speed-security' ),
					sprintf(
						/* translators: 1: IP, 2: link, 3: reason */
						__( "Someone at address %1\$s asked to be unblocked with your email address.\nWhy it was blocked: %3\$s\n\nIf that was you, open this link within 30 minutes:\n%2\$s\n\nIf it was not you, ignore this email: nothing changes.", 'keel-speed-security' ),
						$ip,
						add_query_arg( 'keel_unlock', $token, home_url( '/' ) ),
						'' !== $block ? $block : __( 'unknown', 'keel-speed-security' )
					)
				);
				/* translators: %s: IP */
				keel_security_log( 'unlock_sent', sprintf( __( 'Unlock link emailed for %s', 'keel-speed-security' ), $ip ), $user->user_login );
			}
			return;
		}

		if ( 'report' === $form && keel_setting( 'block_report' ) ) {
			$text = isset( $_POST['message'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ), 0, 1000 ) : '';
			// phpcs:enable
			$GLOBALS['keel_block_note'] = __( 'Thank you. The site owner got your message.', 'keel-speed-security' );
			if ( '' === trim( $text ) || '' === $block || ! keel_block_form_allowed( 'report', $ip, 2 ) ) {
				return;
			}
			/* translators: %s: IP */
			keel_security_log( 'block_report', sprintf( __( 'Blocked visitor %s says it is a mistake', 'keel-speed-security' ), $ip ) );
			keel_warn(
				/* translators: %s: IP */
				sprintf( __( 'A blocked visitor says it is a mistake (%s)', 'keel-speed-security' ), $ip ),
				implode(
					"\n",
					array(
						/* translators: %s: reason */
						sprintf( __( 'Why Keel blocked them: %s', 'keel-speed-security' ), $block ),
						/* translators: %s: email */
						sprintf( __( 'Their email: %s', 'keel-speed-security' ), $email ? $email : __( 'not given', 'keel-speed-security' ) ),
						/* translators: %s: browser */
						sprintf( __( 'Browser: %s', 'keel-speed-security' ), keel_request_agent() ),
						'',
						__( 'Their message (written by the visitor, not checked):', 'keel-speed-security' ),
						$text,
						'',
						/* translators: %s: address */
						sprintf( __( 'Unblock or keep them: %s', 'keel-speed-security' ), keel_admin_url( 'firewall', 'blocked', array( 's' => $ip ) ) ),
					)
				)
			);
		}
	},
	0
);

// A note on the login page after unlocking.
add_filter(
	'login_message',
	function ( $message ) {
		if ( isset( $_GET['keel_unlocked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$message .= '<p class="message">' . esc_html__( 'Your address is unblocked. You can log in now.', 'keel-speed-security' ) . '</p>';
		}
		return $message;
	}
);

// Attack surges.

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['keel_five_minutes'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Every 5 minutes (Keel)' );
		return $schedules;
	}
);

add_action(
	'keel_surge_check',
	function () {
		if ( ! keel_setting( 'surge_alert' ) || get_transient( 'keel_surge_sent' ) ) {
			return;
		}
		global $wpdb;
		$minutes = max( 1, (int) keel_setting( 'surge_minutes' ) );
		$types   = keel_threat_types();
		$since   = time() - $minutes * MINUTE_IN_SECONDS;
		$in      = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// Refused requests of an address are one row per hour with a counter.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in holds one placeholder per type.
		$rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE channel = 'security' AND created >= %d AND type IN ($in)", array_merge( array( keel_table( 'log' ), $since ), $types ) ) );
		$top  = $wpdb->get_results( $wpdb->prepare( "SELECT ip, COUNT(*) AS n FROM %i WHERE channel = 'security' AND created >= %d AND type IN ($in) AND ip <> '' GROUP BY ip ORDER BY n DESC LIMIT 5", array_merge( array( keel_table( 'log' ), $since ), $types ) ) );
		// phpcs:enable
		$refused = (int) get_option( 'keel_surge_refused', 0 );
		$total   = $rows + $refused;
		update_option( 'keel_surge_refused', 0, false );
		if ( $total < max( 10, (int) keel_setting( 'surge_threshold' ) ) ) {
			return;
		}
		set_transient( 'keel_surge_sent', 1, $minutes * MINUTE_IN_SECONDS );
		$lines = array(
			/* translators: 1: count, 2: minutes */
			sprintf( __( '%1$d attack requests were stopped in the last %2$d minutes. Keel keeps blocking them; nothing needs to be done unless the site is slow.', 'keel-speed-security' ), $total, $minutes ),
			'',
			__( 'Busiest addresses:', 'keel-speed-security' ),
		);
		foreach ( (array) $top as $row ) {
			$lines[] = '- ' . $row->ip . ' (' . (int) $row->n . ')';
		}
		$lines[] = '';
		/* translators: %s: address */
		$lines[] = sprintf( __( 'Watch it live: %s', 'keel-speed-security' ), keel_admin_url( 'firewall', 'traffic' ) );
		keel_security_log( 'surge', sprintf( /* translators: 1: count, 2: minutes */ __( '%1$d attack requests in %2$d minutes', 'keel-speed-security' ), $total, $minutes ) );
		keel_warn( __( 'Attacks suddenly increased', 'keel-speed-security' ), implode( "\n", $lines ), true );
	}
);

add_action(
	'init',
	function () {
		$want = (bool) keel_setting( 'surge_alert' );
		$next = wp_next_scheduled( 'keel_surge_check' );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'keel_five_minutes', 'keel_surge_check' );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( 'keel_surge_check' );
		}
	}
);

// Learning mode for attack patterns.

/**
 * Learning is running.
 *
 * @return bool
 */
function keel_waf_learning() {
	static $on = null;
	if ( null === $on ) {
		$on = (bool) keel_setting( 'waf_learning' );
	}
	return $on;
}

/**
 * Remember a pattern that would have been blocked.
 *
 * @param string $rule Rule.
 * @param string $path Path.
 * @param string $sample Matched text.
 */
function keel_waf_learn( $rule, $path, $sample ) {
	$path    = substr( (string) $path, 0, 200 );
	$learned = (array) get_option( 'keel_waf_learned', array() );
	$key     = md5( $rule . '|' . $path );
	if ( ! isset( $learned[ $key ] ) && count( $learned ) >= 300 ) {
		return;
	}
	$item         = $learned[ $key ] ?? array( 'rule' => $rule, 'path' => $path, 'hits' => 0, 'ips' => array(), 'sample' => $sample, 'first' => time() );
	$item['hits'] = (int) $item['hits'] + 1;
	$item['last'] = time();
	$ip           = substr( md5( keel_client_ip() ), 0, 8 );
	if ( count( $item['ips'] ) < 20 && ! in_array( $ip, $item['ips'], true ) ) {
		$item['ips'][] = $ip;
	}
	$learned[ $key ] = $item;
	update_option( 'keel_waf_learned', $learned, false );
	/* translators: 1: rule, 2: matched text, 3: path */
	keel_security_log( 'waf_learn', sprintf( __( 'Learning: %1$s pattern "%2$s" on %3$s', 'keel-speed-security' ), $rule, $sample, $path ) );
}

/**
 * Whether a pattern on a path is allowed (marked as a false alarm).
 *
 * @param string $rule Rule.
 * @param string $path Path.
 * @return bool
 */
function keel_waf_allowed( $rule, $path ) {
	$allowed = (array) get_option( 'keel_waf_allowed', array() );
	return isset( $allowed[ md5( $rule . '|' . substr( (string) $path, 0, 200 ) ) ] );
}

// Start and end of learning.
add_action(
	'init',
	function () {
		$start = (int) get_option( 'keel_waf_learning_start', 0 );
		if ( ! keel_setting( 'waf_learning' ) ) {
			if ( $start ) {
				delete_option( 'keel_waf_learning_start' );
			}
			return;
		}
		if ( ! $start ) {
			update_option( 'keel_waf_learning_start', time(), false );
			return;
		}
		if ( time() < $start + max( 1, (int) keel_setting( 'waf_learning_days' ) ) * DAY_IN_SECONDS ) {
			return;
		}
		delete_option( 'keel_waf_learning_start' );
		keel_settings_apply( array( 'waf_learning' => 0 ) );
		$learned = (array) get_option( 'keel_waf_learned', array() );
		keel_warn(
			__( 'Learning mode for attack patterns has ended', 'keel-speed-security' ),
			sprintf(
				/* translators: 1: count, 2: address */
				__( "%1\$d different pattern(s) would have been blocked. Check the list and allow the false alarms (for example a page builder or a shop filter):\n%2\$s", 'keel-speed-security' ),
				count( $learned ),
				keel_admin_url( 'firewall', 'requests' )
			)
		);
	},
	20
);

add_action(
	'keel_panel_extra_firewall_requests',
	function () {
		$learned = (array) get_option( 'keel_waf_learned', array() );
		$allowed = (array) get_option( 'keel_waf_allowed', array() );
		$start   = (int) get_option( 'keel_waf_learning_start', 0 );
		$desc    = $start
			/* translators: %s: date */
			? sprintf( __( 'Learning until %s. Nothing matching an attack pattern is blocked until then.', 'keel-speed-security' ), wp_date( get_option( 'date_format' ), $start + max( 1, (int) keel_setting( 'waf_learning_days' ) ) * DAY_IN_SECONDS ) )
			: __( 'What learning mode saw. Allow a pattern on an address when it is a normal part of your site; it is then never blocked or logged there.', 'keel-speed-security' );
		$actions = $learned ? keel_admin_tool_button_html( 'keel_waf_learned_clear', __( 'Clear the list', 'keel-speed-security' ), 'small' ) : '';
		keel_admin_card_open( __( 'Attack patterns: learned and allowed', 'keel-speed-security' ), 'shield', $desc, $actions );
		if ( ! $learned && ! $allowed ) {
			echo '<p class="st-muted">' . esc_html__( 'Nothing learned yet. Switch on learning mode below to collect what would be blocked.', 'keel-speed-security' ) . '</p>';
		}
		if ( $learned ) {
			uasort( $learned, function ( $a, $b ) { return count( $b['ips'] ) <=> count( $a['ips'] ); } );
			echo '<table class="st-table"><thead><tr><th>' . esc_html__( 'Pattern', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Address', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Times', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Visitors', 'keel-speed-security' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( array_slice( $learned, 0, 100, true ) as $key => $item ) {
				$many = count( $item['ips'] ) >= 5;
				echo '<tr><td><strong>' . esc_html( $item['rule'] ) . '</strong><br><code>' . esc_html( $item['sample'] ) . '</code></td><td><code>' . esc_html( $item['path'] ) . '</code></td><td class="num">' . (int) $item['hits'] . '</td><td class="num">' . count( $item['ips'] ) . ( $many ? ' <span class="st-pill st-pill--info">' . esc_html__( 'likely normal', 'keel-speed-security' ) . '</span>' : '' ) . '</td><td class="num">';
				if ( isset( $allowed[ $key ] ) ) {
					echo '<span class="st-pill st-pill--ok">' . esc_html__( 'Allowed', 'keel-speed-security' ) . '</span>';
				} else {
					keel_admin_tool_button( 'keel_waf_allow', __( 'Allow', 'keel-speed-security' ), 'small', '', array( 'key' => $key ) );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $allowed ) {
			echo '<h4>' . esc_html__( 'Allowed', 'keel-speed-security' ) . '</h4><table class="st-table"><tbody>';
			foreach ( $allowed as $key => $item ) {
				echo '<tr><td><strong>' . esc_html( $item['rule'] ) . '</strong></td><td><code>' . esc_html( $item['path'] ) . '</code></td><td class="num">';
				keel_admin_tool_button( 'keel_waf_disallow', __( 'Remove', 'keel-speed-security' ), 'small', '', array( 'key' => $key ) );
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		keel_admin_card_close();
	}
);

// Visitor IP behind CDNs.

/**
 * Proxy presets: header, address list source.
 *
 * @return array
 */
function keel_proxy_presets() {
	return array(
		'cloudfront' => array( 'header' => 'HTTP_CLOUDFRONT_VIEWER_ADDRESS', 'fallback' => 'HTTP_X_FORWARDED_FOR', 'url' => 'https://ip-ranges.amazonaws.com/ip-ranges.json' ),
		'quiccloud'  => array( 'header' => 'HTTP_X_FORWARDED_FOR', 'url' => 'https://quic.cloud/ips?json' ),
		'fastly'     => array( 'header' => 'HTTP_FASTLY_CLIENT_IP', 'url' => 'https://api.fastly.com/public-ip-list' ),
		'sucuri'     => array( 'header' => 'HTTP_X_SUCURI_CLIENTIP', 'ranges' => array( '192.88.134.0/23', '185.93.228.0/22', '66.248.200.0/22', '208.109.0.0/22', '2a02:fe80::/29' ) ),
	);
}

/**
 * Address ranges of a proxy (downloaded once a week).
 *
 * @param string $source Preset.
 * @param bool   $refresh Download now.
 * @return string[]
 */
function keel_proxy_ranges( $source, $refresh = false ) {
	$preset = keel_proxy_presets()[ $source ] ?? null;
	if ( ! $preset ) {
		return array();
	}
	if ( ! empty( $preset['ranges'] ) ) {
		return $preset['ranges'];
	}
	$saved = (array) get_option( 'keel_proxy_ranges', array() );
	if ( ! $refresh && ! empty( $saved[ $source ]['ranges'] ) ) {
		return $saved[ $source ]['ranges'];
	}
	if ( ! $refresh ) {
		return array(); // Never download during a visit; the weekly task and the settings page do.
	}
	$response = wp_remote_get( $preset['url'], array( 'timeout' => 15 ) );
	$data     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$ranges   = array();
	if ( 'cloudfront' === $source && is_array( $data ) ) {
		foreach ( (array) ( $data['prefixes'] ?? array() ) as $p ) {
			if ( 'CLOUDFRONT' === ( $p['service'] ?? '' ) ) {
				$ranges[] = $p['ip_prefix'];
			}
		}
		foreach ( (array) ( $data['ipv6_prefixes'] ?? array() ) as $p ) {
			if ( 'CLOUDFRONT' === ( $p['service'] ?? '' ) ) {
				$ranges[] = $p['ipv6_prefix'];
			}
		}
	} elseif ( 'fastly' === $source && is_array( $data ) ) {
		$ranges = array_merge( (array) ( $data['addresses'] ?? array() ), (array) ( $data['ipv6_addresses'] ?? array() ) );
	} elseif ( 'quiccloud' === $source && is_array( $data ) ) {
		$ranges = $data;
	}
	$ranges = array_values( array_filter( array_map( 'strval', $ranges ), function ( $r ) { return (bool) preg_match( '#^[0-9a-f:.]+(/\d{1,3})?$#i', $r ); } ) );
	if ( $ranges ) {
		$saved[ $source ] = array( 'ranges' => $ranges, 'time' => time() );
		update_option( 'keel_proxy_ranges', $saved, false );
		return $ranges;
	}
	return (array) ( $saved[ $source ]['ranges'] ?? array() );
}

add_filter(
	'keel_client_ip',
	function ( $ip ) {
		$source = (string) keel_setting( 'ip_source' );
		$preset = keel_proxy_presets()[ $source ] ?? null;
		if ( ! $preset ) {
			return $ip;
		}
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$listed = false;
		foreach ( keel_proxy_ranges( $source ) as $range ) {
			if ( keel_ip_in_range( $remote, $range ) ) {
				$listed = true;
				break;
			}
		}
		if ( ! $listed ) {
			return $ip; // Not from the proxy: the header could be faked.
		}
		foreach ( array( $preset['header'], $preset['fallback'] ?? '' ) as $header ) {
			if ( '' === $header || empty( $_SERVER[ $header ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
			$parts = array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
			$last  = (string) end( $parts ); // The proxy adds the visitor last.
			if ( 'HTTP_CLOUDFRONT_VIEWER_ADDRESS' === $header ) {
				$last = preg_replace( '/:\d+$/', '', trim( $last, '[]' ) ); // "ip:port".
				$last = trim( (string) $last, '[]' );
			}
			if ( filter_var( $last, FILTER_VALIDATE_IP ) ) {
				return $last;
			}
		}
		return $ip;
	}
);

add_action(
	'keel_proxy_ranges_refresh',
	function () {
		$source = (string) keel_setting( 'ip_source' );
		if ( isset( keel_proxy_presets()[ $source ] ) ) {
			keel_proxy_ranges( $source, true );
		}
	}
);
add_action(
	'init',
	function () {
		$want = isset( keel_proxy_presets()[ (string) keel_setting( 'ip_source' ) ] );
		$next = wp_next_scheduled( 'keel_proxy_ranges_refresh' );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + 60, 'weekly', 'keel_proxy_ranges_refresh' );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( 'keel_proxy_ranges_refresh' );
		}
	}
);

add_action(
	'keel_panel_extra_firewall_visitor_ip',
	function () {
		$source = (string) keel_setting( 'ip_source' );
		if ( ! isset( keel_proxy_presets()[ $source ] ) ) {
			return;
		}
		$ranges = keel_proxy_ranges( $source );
		if ( ! $ranges && is_admin() && current_user_can( 'manage_options' ) ) {
			$ranges = keel_proxy_ranges( $source, true );
		}
		$saved = (array) get_option( 'keel_proxy_ranges', array() );
		keel_admin_card_open( __( 'Proxy addresses', 'keel-speed-security' ), 'cloud', __( 'Keel only trusts the visitor address sent by the proxy when the request really comes from one of its servers.', 'keel-speed-security' ), keel_admin_tool_button_html( 'keel_proxy_refresh', __( 'Download again', 'keel-speed-security' ), 'small' ) );
		if ( $ranges ) {
			/* translators: 1: count, 2: date */
			echo '<p>' . esc_html( sprintf( __( '%1$d address ranges known (updated %2$s). They are downloaded again every week.', 'keel-speed-security' ), count( $ranges ), ! empty( $saved[ $source ]['time'] ) ? wp_date( get_option( 'date_format' ), (int) $saved[ $source ]['time'] ) : __( 'built in', 'keel-speed-security' ) ) ) . '</p>';
		} else {
			keel_admin_notice( 'bad', __( 'The list of proxy addresses could not be downloaded, so the address of the proxy is used for every visitor. Try "Download again".', 'keel-speed-security' ) );
		}
		/* translators: %s: IP */
		echo '<p class="st-muted">' . esc_html( sprintf( __( 'Your address as Keel sees it now: %s', 'keel-speed-security' ), keel_client_ip() ) ) . '</p>';
		keel_admin_card_close();
	}
);

// .htaccess self-test.

/**
 * Check that the web server applies rules in the root .htaccess, and that it sees visitors' real addresses.
 *
 * @return array Result.
 */
function keel_htaccess_selftest() {
	$result = array( 'time' => time(), 'ok' => false, 'lines' => array() );
	$server = function_exists( 'keel_server_type' ) ? keel_server_type() : 'other';
	if ( ! in_array( $server, array( 'apache', 'litespeed' ), true ) ) {
		$result['lines'][] = array( 'bad', __( 'This server does not read .htaccess files (it is not Apache or LiteSpeed), so .htaccess rules have no effect. Bans are still enforced by Keel inside WordPress.', 'keel-speed-security' ) );
		update_option( 'keel_htaccess_selftest', $result, false );
		return $result;
	}
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$file = get_home_path() . '.htaccess';
	if ( ( file_exists( $file ) && ! wp_is_writable( $file ) ) || ( ! file_exists( $file ) && ! wp_is_writable( dirname( $file ) ) ) ) {
		$result['lines'][] = array( 'bad', __( 'Keel cannot write to .htaccess (file permissions), so it cannot add or test rules.', 'keel-speed-security' ) );
		update_option( 'keel_htaccess_selftest', $result, false );
		return $result;
	}

	// The test rule goes first, so no other rule can end processing before it; the file is put back as it was.
	$token    = wp_generate_password( 20, false, false );
	$original = file_exists( $file ) ? (string) keel_read_file( $file ) : null;
	$rule     = "# BEGIN Keel self-test\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteCond %{HTTP:X-Keel-Test} ^" . $token . "$\nRewriteRule ^ - [F]\n</IfModule>\n# END Keel self-test\n";
	file_put_contents( $file, $rule . (string) $original ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	$args  = array( 'timeout' => 10, 'redirection' => 0, 'sslverify' => false );
	$with  = wp_remote_get( home_url( '/' ), $args + array( 'headers' => array( 'X-Keel-Test' => $token ) ) );
	$plain = wp_remote_get( home_url( '/' ), $args );
	if ( null === $original ) {
		wp_delete_file( $file );
	} else {
		file_put_contents( $file, $original ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	$code_with  = is_wp_error( $with ) ? 0 : (int) wp_remote_retrieve_response_code( $with );
	$code_plain = is_wp_error( $plain ) ? 0 : (int) wp_remote_retrieve_response_code( $plain );
	if ( ! $code_with || ! $code_plain ) {
		$result['lines'][] = array( 'warn', __( 'The site could not reach itself to test (loopback request failed). Ask your host whether the server may connect to its own address.', 'keel-speed-security' ) );
	} elseif ( 403 === $code_with && 403 !== $code_plain ) {
		$result['ok']      = true;
		$result['lines'][] = array( 'ok', __( 'The server applies rules in .htaccess: a test rule refused the test request and let the normal one through.', 'keel-speed-security' ) );
	} else {
		/* translators: %d: status */
		$result['lines'][] = array( 'bad', sprintf( __( 'The server ignores rules in .htaccess (the test request got status %d instead of 403). The host has switched .htaccess off (AllowOverride None) or the site runs behind Nginx. Bans still work inside WordPress, but not for cached pages.', 'keel-speed-security' ), $code_with ) );
	}

	// Addresses: .htaccess sees the direct connection only.
	$remote  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$proxied = ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || ! empty( $_SERVER['HTTP_X_REAL_IP'] );
	if ( 'remote_addr' !== keel_setting( 'ip_source' ) ) {
		$result['lines'][] = array( 'warn', __( 'Visitors reach the site through a proxy (Firewall > Visitor IP), so the web server only sees the proxy. Bans cannot be written to .htaccess there; Keel enforces them inside WordPress instead. Block them at the proxy (for example Cloudflare WAF) to stop them before they reach the server.', 'keel-speed-security' ) );
	} elseif ( $proxied ) {
		/* translators: %s: IP */
		$result['lines'][] = array( 'bad', sprintf( __( 'Your own request arrived with a proxy header, but Keel reads the direct connection (%s). If the site is behind Cloudflare or another proxy, choose it in Firewall > Visitor IP, otherwise every ban hits the proxy instead of the attacker.', 'keel-speed-security' ), $remote ) );
	}

	// Apache treats separate Require blocks as alternatives: one "Require all granted" elsewhere lets banned addresses in.
	if ( null !== $original && false !== strpos( $original, '# BEGIN ' . KEEL_BANS_MARKER ) ) {
		$outside = preg_replace( '/# BEGIN ' . preg_quote( KEEL_BANS_MARKER, '/' ) . '.*?# END ' . preg_quote( KEEL_BANS_MARKER, '/' ) . '/s', '', $original );
		if ( preg_match( '/^\s*Require\s+all\s+granted/mi', $outside ) ) {
			$result['lines'][] = array( 'bad', __( 'Another part of .htaccess has "Require all granted" outside a Files or Directory section. Apache then lets banned addresses in. Remove that line or move it inside its section.', 'keel-speed-security' ) );
		}
	}

	// The bans block itself.
	if ( keel_setting( 'htaccess_bans' ) ) {
		$content = file_exists( $file ) ? (string) keel_read_file( $file ) : '';
		$has     = false !== strpos( $content, '# BEGIN ' . ( defined( 'KEEL_BANS_MARKER' ) ? KEEL_BANS_MARKER : 'Keel bans' ) );
		$count   = function_exists( 'keel_firewall_permanent_ips' ) ? count( keel_firewall_permanent_ips() ) : 0;
		if ( $count && ! $has ) {
			$result['lines'][] = array( 'bad', __( 'There are permanent bans, but they are not in .htaccess yet. Use "Write the bans now" below.', 'keel-speed-security' ) );
		} elseif ( $has ) {
			$result['lines'][] = array( $result['ok'] ? 'ok' : 'warn', $result['ok'] ? __( 'The bans are in .htaccess and the server applies them.', 'keel-speed-security' ) : __( 'The bans are in .htaccess, but the server does not apply them.', 'keel-speed-security' ) );
		}
	}
	update_option( 'keel_htaccess_selftest', $result, false );
	return $result;
}

add_action(
	'keel_panel_extra_firewall_blocked',
	function () {
		$test    = (array) get_option( 'keel_htaccess_selftest', array() );
		$actions = keel_admin_tool_button_html( 'keel_htaccess_test', __( 'Test now', 'keel-speed-security' ), 'small primary' );
		if ( function_exists( 'keel_firewall_htaccess_sync' ) && keel_setting( 'htaccess_bans' ) ) {
			$actions .= ' ' . keel_admin_tool_button_html( 'keel_htaccess_write', __( 'Write the bans now', 'keel-speed-security' ), 'small' );
		}
		keel_admin_card_open( __( 'Does the server really stop banned addresses?', 'keel-speed-security' ), 'shield', __( 'Adds a harmless test rule to .htaccess for a second, checks that the server applies it, and checks that the server sees real visitor addresses.', 'keel-speed-security' ), $actions );
		if ( ! $test ) {
			echo '<p class="st-muted">' . esc_html__( 'Not tested yet.', 'keel-speed-security' ) . '</p>';
		} else {
			echo '<ul class="st-list">';
			foreach ( (array) $test['lines'] as $line ) {
				echo '<li><span class="st-pill st-pill--' . esc_attr( $line[0] ) . '">' . esc_html( 'ok' === $line[0] ? __( 'OK', 'keel-speed-security' ) : ( 'bad' === $line[0] ? __( 'Problem', 'keel-speed-security' ) : __( 'Note', 'keel-speed-security' ) ) ) . '</span> ' . esc_html( $line[1] ) . '</li>';
			}
			echo '</ul>';
			/* translators: %s: time */
			echo '<p class="st-muted">' . esc_html( sprintf( __( 'Tested %s ago.', 'keel-speed-security' ), human_time_diff( (int) $test['time'] ) ) ) . '</p>';
		}
		keel_admin_card_close();
	}
);

// Admin buttons.

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_htaccess_test']     = array( 'firewall', 'blocked', function () {
			keel_htaccess_selftest();
			return 'htaccess_tested';
		} );
		$tools['keel_htaccess_write']    = array( 'firewall', 'blocked', function () {
			return false === keel_firewall_htaccess_sync( true ) ? 'htaccess_failed' : 'htaccess_written';
		} );
		$tools['keel_proxy_refresh']     = array( 'firewall', 'visitor_ip', function () {
			return keel_proxy_ranges( (string) keel_setting( 'ip_source' ), true ) ? 'proxy_ranges' : 'proxy_ranges_failed';
		} );
		$tools['keel_waf_allow']         = array( 'firewall', 'requests', function ( $post ) {
			$key     = sanitize_key( $post['key'] ?? '' );
			$learned = (array) get_option( 'keel_waf_learned', array() );
			if ( isset( $learned[ $key ] ) ) {
				$allowed         = (array) get_option( 'keel_waf_allowed', array() );
				$allowed[ $key ] = array( 'rule' => $learned[ $key ]['rule'], 'path' => $learned[ $key ]['path'], 'time' => time() );
				update_option( 'keel_waf_allowed', $allowed, false );
			}
			return 'waf_allowed';
		} );
		$tools['keel_waf_disallow']      = array( 'firewall', 'requests', function ( $post ) {
			$allowed = (array) get_option( 'keel_waf_allowed', array() );
			unset( $allowed[ sanitize_key( $post['key'] ?? '' ) ] );
			update_option( 'keel_waf_allowed', $allowed, false );
			return 'waf_disallowed';
		} );
		$tools['keel_waf_learned_clear'] = array( 'firewall', 'requests', function () {
			delete_option( 'keel_waf_learned' );
			return 'waf_learned_cleared';
		} );
		return $tools;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $notices ) {
		return $notices + array(
			'htaccess_tested'     => array( 'ok', __( '.htaccess test done. See the result below.', 'keel-speed-security' ) ),
			'htaccess_written'    => array( 'ok', __( 'Bans written to .htaccess.', 'keel-speed-security' ) ),
			'htaccess_failed'     => array( 'error', __( 'Could not write the bans to .htaccess (the site answered with a server error, so they were removed again).', 'keel-speed-security' ) ),
			'proxy_ranges'        => array( 'ok', __( 'Proxy addresses downloaded.', 'keel-speed-security' ) ),
			'proxy_ranges_failed' => array( 'error', __( 'The proxy addresses could not be downloaded. Try again later.', 'keel-speed-security' ) ),
			'waf_allowed'         => array( 'ok', __( 'Allowed: this pattern is never blocked on that address.', 'keel-speed-security' ) ),
			'waf_disallowed'      => array( 'ok', __( 'Removed from the allowed patterns.', 'keel-speed-security' ) ),
			'waf_learned_cleared' => array( 'ok', __( 'Learned patterns cleared.', 'keel-speed-security' ) ),
		);
	}
);
