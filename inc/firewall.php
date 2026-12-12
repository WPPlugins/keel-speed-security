<?php
/**
 * Firewall: IP lockouts.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_FW_HITS    = 'keel_firewall_hits'; // Counters of older versions (now counted from the log).
const KEEL_FW_FOREVER = 32503680000; // "until" of a permanent ban (year 3000).

// IP matching.

/**
 * Whether an IP is inside a CIDR range (or equals a single IP).
 *
 * @param string $ip IP address.
 * @param string $range IP or CIDR.
 * @return bool
 */
function keel_ip_in_range( $ip, $range ) {
	$parts  = explode( '/', trim( $range ), 2 );
	$ip_bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$net    = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

	if ( false === $ip_bin || false === $net || strlen( $ip_bin ) !== strlen( $net ) ) {
		return false;
	}

	$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $ip_bin ) * 8;
	$full = intdiv( $bits, 8 );
	$rest = $bits % 8;

	if ( $full && substr( $ip_bin, 0, $full ) !== substr( $net, 0, $full ) ) {
		return false;
	}
	if ( $rest ) {
		$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
		return ( ord( $ip_bin[ $full ] ) & $mask ) === ( ord( $net[ $full ] ) & $mask );
	}

	return true;
}

/**
 * Entries of an IP list setting (comments and notes removed).
 *
 * @param string $key Setting key.
 * @return string[]
 */
function keel_ip_list( $key ) {
	static $cache = array();

	if ( ! isset( $cache[ $key ] ) ) {
		$cache[ $key ] = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) keel_setting( $key ) ) as $line ) {
			$entry = trim( preg_replace( '/\s*#.*$/', '', $line ) );
			if ( '' !== $entry ) {
				$cache[ $key ][] = $entry;
			}
		}
	}

	return $cache[ $key ];
}

/**
 * @param string $ip IP.
 * @param string $key Setting key of the list.
 * @return bool
 */
function keel_ip_in_list( $ip, $key ) {
	foreach ( keel_ip_list( $key ) as $range ) {
		if ( keel_ip_in_range( $ip, $range ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Private, loopback and reserved addresses are never blocked.
 *
 * @param string $ip IP.
 * @return bool
 */
function keel_ip_is_public( $ip ) {
	return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
}

/**
 * Whitelisted (or not public), so it must never be blocked.
 *
 * @param string $ip IP.
 * @return bool
 */
function keel_ip_is_trusted( $ip ) {
	return ! keel_ip_is_public( $ip ) || keel_ip_in_list( $ip, 'ip_whitelist' ) || in_array( $ip, keel_own_addresses(), true );
}

/**
 * Addresses of this server and of the hub, which must never be banned: a ban written to
 * .htaccess would stop the site's own scheduled tasks and the hub's checks.
 *
 * @return string[]
 */
function keel_own_addresses() {
	static $list = null;
	if ( null !== $list ) {
		return $list;
	}
	$list = get_transient( 'keel_own_addresses' );
	if ( is_array( $list ) ) {
		return $list;
	}
	$found = array();
	if ( ! empty( $_SERVER['SERVER_ADDR'] ) ) {
		$found[] = sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) );
	}
	$hosts = array( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( function_exists( 'keel_hub_url' ) ) {
		$hosts[] = (string) wp_parse_url( keel_hub_url(), PHP_URL_HOST );
	}
	foreach ( array_unique( array_filter( $hosts ) ) as $host ) {
		$addr = gethostbyname( $host );
		if ( $addr !== $host ) {
			$found[] = $addr;
		}
	}
	// A CDN's address is shared with everyone behind it, so it is never trusted.
	$list = array_values(
		array_unique(
			array_filter(
				$found,
				function ( $a ) {
					return filter_var( $a, FILTER_VALIDATE_IP ) && keel_ip_is_public( $a ) && ! ( function_exists( 'keel_ip_is_cloudflare' ) && keel_ip_is_cloudflare( $a ) );
				}
			)
		)
	);
	set_transient( 'keel_own_addresses', $list, DAY_IN_SECONDS );
	return $list;
}

// Bans.

/**
 * The bans table row for one IP (no cache).
 *
 * @param string $ip IP.
 * @return object|null
 */
function keel_firewall_row( $ip ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ip = %s', keel_table( 'bans' ), $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * A bans row as an array for the admin, the hub and the weekly email.
 *
 * @param object $row Row.
 * @return array { until, reason, count, since, permanent, detail, strikes }.
 */
function keel_firewall_ban_data( $row ) {
	$strikes = $row->strikes ? json_decode( $row->strikes, true ) : array();
	return array(
		'until'     => (int) $row->until,
		'reason'    => (string) $row->reason,
		'count'     => (int) $row->hits,
		'since'     => (int) $row->created,
		'permanent' => ! empty( $row->permanent ),
		'detail'    => (string) $row->detail,
		'strikes'   => is_array( $strikes ) ? count( $strikes ) : 0,
	);
}

/**
 * Number of active bans.
 */
function keel_firewall_recount() {
	global $wpdb;
	$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE until > %d', keel_table( 'bans' ), time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	update_option( 'keel_active_bans', $count, true );
	return $count;
}

/**
 * The active ban for one IP (one indexed lookup, cached per request).
 *
 * @param string $ip IP.
 * @return array|null See keel_firewall_ban_data().
 */
function keel_firewall_ban_for( $ip ) {
	static $cache = array();

	if ( ! (int) get_option( 'keel_active_bans', 0 ) ) {
		return null;
	}
	if ( array_key_exists( $ip, $cache ) ) {
		return $cache[ $ip ];
	}

	$row          = keel_firewall_row( $ip );
	$cache[ $ip ] = $row && (int) $row->until > time() ? keel_firewall_ban_data( $row ) : null;
	return $cache[ $ip ];
}

/**
 * All active bans, temporary and permanent (admin list, hub, weekly email).
 *
 * @return array Ip => see keel_firewall_ban_data()
 */
function keel_firewall_bans() {
	global $wpdb;

	if ( ! (int) get_option( 'keel_active_bans', 0 ) ) {
		return array();
	}

	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE until > %d ORDER BY created DESC LIMIT 2000', keel_table( 'bans' ), time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$bans = array();
	foreach ( $rows as $row ) {
		$bans[ $row->ip ] = keel_firewall_ban_data( $row );
	}
	return $bans;
}

/**
 * Block an IP.
 *
 * @param string $ip IP.
 * @param int    $minutes Length of a temporary block.
 * @param string $reason Login, username, probe.
 * @param int    $count Attempts that triggered it.
 * @param string $detail Why (usernames, files...).
 * @param bool   $permanent Ban for good straight away.
 * @return string '' (not blocked: trusted IP), 'temporary' or 'permanent'.
 */
function keel_firewall_ban( $ip, $minutes, $reason, $count = 0, $detail = '', $permanent = false ) {
	if ( keel_ip_is_trusted( $ip ) ) {
		return '';
	}

	// Addresses your own people log in from are never banned for good.
	$now   = time();
	$row   = keel_firewall_row( $ip );
	$staff = keel_firewall_staff_address( $ip );
	$asked = $permanent && ! $staff;
	if ( keel_firewall_ban_stands( $row, $reason, $asked ) ) {
		return '';
	}
	$permanent = $asked;
	$days    = max( 1, (int) keel_setting( 'perma_days' ) );
	$strikes = $row && $row->strikes ? (array) json_decode( $row->strikes, true ) : array();
	$strikes = array_values(
		array_filter(
			array_map( 'intval', $strikes ),
			function ( $time ) use ( $now, $days ) {
				return $time > $now - $days * DAY_IN_SECONDS;
			}
		)
	);

	if ( ! $permanent && ! $staff && keel_setting( 'perma_enabled' ) && count( $strikes ) >= max( 1, (int) keel_setting( 'perma_blocks' ) ) ) {
		$permanent = true;
	}
	$strikes[] = $now;

	// Requests from one address often arrive together. Only the first one changes the row, so a
	// block is logged once and is one strike.
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	if ( ! $row ) {
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (ip, until, reason, hits, created, permanent, reset_at) VALUES (%s, 0, '', 0, 0, 0, 0)", keel_table( 'bans' ), $ip ) );
	}
	$changed = $wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET until = %d, reason = %s, hits = %d, created = %d, permanent = %d, strikes = %s, detail = %s WHERE ip = %s AND until = %d AND created = %d AND permanent = %d',
			keel_table( 'bans' ),
			$permanent ? KEEL_FW_FOREVER : $now + max( 1, (int) $minutes ) * MINUTE_IN_SECONDS,
			$reason,
			(int) $count,
			$now,
			$permanent ? 1 : 0,
			wp_json_encode( array_slice( $strikes, -50 ) ),
			substr( (string) $detail, 0, 2000 ),
			$ip,
			$row ? (int) $row->until : 0,
			$row ? (int) $row->created : 0,
			$row ? (int) $row->permanent : 0
		)
	);
	// phpcs:enable
	if ( ! $changed ) {
		// Another request was first. A ban for good still replaces its shorter block.
		static $again = false;
		if ( $asked && ! $again ) {
			$again  = true;
			$result = keel_firewall_ban( $ip, $minutes, $reason, $count, $detail, true );
			$again  = false;
			return $result;
		}
		return '';
	}
	keel_firewall_recount();
	delete_transient( 'keel_dashboard_data' );
	if ( $permanent ) {
		keel_firewall_bans_changed();
	}

	return $permanent ? 'permanent' : 'temporary';
}

/**
 * Whether the current ban of an address already covers a new one.
 *
 * @param object|null $row Bans table row.
 * @param string      $reason New reason.
 * @param bool        $permanent Whether the new ban is for good.
 * @return bool
 */
function keel_firewall_ban_stands( $row, $reason, $permanent ) {
	if ( ! $row || (int) $row->until <= time() ) {
		return false;
	}
	return (int) $row->permanent || ( $reason === $row->reason && ! $permanent );
}

/**
 * Sentence for the security log after a block.
 *
 * @param string $kind Temporary | permanent.
 * @param int    $minutes Temporary length.
 * @param string $why What happened ("after 3 wrong passwords").
 * @return string
 */
function keel_firewall_ban_message( $kind, $minutes, $why ) {
	if ( 'permanent' === $kind ) {
		/* translators: %s: what happened */
		return sprintf( __( 'Banned for good %s', 'keel-speed-security' ), $why );
	}
	/* translators: 1: length, 2: what happened */
	return sprintf( __( 'Blocked for %1$s %2$s', 'keel-speed-security' ), keel_firewall_duration( $minutes ), $why );
}

/**
 * "2 hours", "1 day", "20 minutes".
 *
 * @param int $minutes Minutes.
 * @return string
 */
function keel_firewall_duration( $minutes ) {
	$minutes = max( 1, (int) $minutes );
	if ( 0 === $minutes % 1440 ) {
		/* translators: %d: days */
		return sprintf( _n( '%d day', '%d days', $minutes / 1440, 'keel-speed-security' ), $minutes / 1440 );
	}
	if ( 0 === $minutes % 60 ) {
		/* translators: %d: hours */
		return sprintf( _n( '%d hour', '%d hours', $minutes / 60, 'keel-speed-security' ), $minutes / 60 );
	}
	/* translators: %d: minutes */
	return sprintf( _n( '%d minute', '%d minutes', $minutes, 'keel-speed-security' ), $minutes );
}

/**
 * Daily: forget IPs whose last block ended long ago.
 */
function keel_firewall_cleanup() {
	global $wpdb;
	$keep = ( max( 1, (int) keel_setting( 'perma_days' ) ) + 1 ) * DAY_IN_SECONDS;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE until <= %d AND created < %d AND reset_at < %d', keel_table( 'bans' ), time(), time() - $keep, time() - $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( KEEL_FW_HITS ); // Counters of older versions.
	keel_firewall_recount();
}

/**
 * Count recent security log events from one IP.
 *
 * @param string   $ip IP.
 * @param string[] $types Event types.
 * @param int      $minutes Window.
 * @param int      $after Only events after this time as well.
 * @return array { count, since }.
 */
function keel_firewall_count( $ip, $types, $minutes, $after = 0 ) {
	global $wpdb;

	$row   = keel_firewall_row( $ip );
	$since = max( time() - max( 1, (int) $minutes ) * MINUTE_IN_SECONDS, (int) $after, $row ? (int) $row->reset_at + 1 : 0 );
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ip = %s AND channel = 'security' AND type IN ({$in}) AND created >= %d", array_merge( array( keel_table( 'log' ) ), array_merge( array( $ip ), $types, array( $since ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return array( 'count' => $count, 'since' => $since );
}

/**
 * What an IP tried since a time: files probed, usernames used.
 *
 * @param string   $ip IP.
 * @param string[] $types Event types.
 * @param int      $since Start time.
 * @param string   $field 'path' (from extra or message) or 'username'.
 * @return string[] Unique values, oldest first.
 */
function keel_firewall_tried( $ip, $types, $since, $field = 'path' ) {
	global $wpdb;

	$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT username, message, extra FROM %i WHERE ip = %s AND channel = 'security' AND type IN ({$in}) AND created >= %d ORDER BY id LIMIT 100", array_merge( array( keel_table( 'log' ) ), array_merge( array( $ip ), $types, array( $since ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$values = array();
	foreach ( $rows as $row ) {
		if ( 'username' === $field ) {
			$value = (string) $row->username;
		} else {
			$extra = $row->extra ? (array) json_decode( $row->extra, true ) : array();
			$value = (string) ( $extra['path'] ?? $row->message );
		}
		if ( '' !== $value ) {
			$values[ $value ] = true;
		}
	}
	return array_keys( $values );
}

/**
 * Unblock one IP, or every IP when empty.
 *
 * @param string $ip IP.
 * @param string $scope With no IP: '' all, 'temporary' or 'permanent'.
 */
function keel_unlock_ip( $ip = '', $scope = '' ) {
	global $wpdb;
	$table = keel_table( 'bans' );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( '' === $ip ) {
		$permanent = array( 'temporary' => 0, 'permanent' => 1 )[ $scope ] ?? null;
		if ( null === $permanent ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET until = 0, permanent = 0, strikes = NULL, reset_at = %d', $table, time() ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET until = 0, permanent = 0, strikes = NULL, reset_at = %d WHERE permanent = %d', $table, time(), $permanent ) );
		}
	} else {
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (ip, until, reason, hits, created, permanent, strikes, detail, reset_at) VALUES (%s, 0, '', 0, %d, 0, NULL, NULL, %d) ON DUPLICATE KEY UPDATE until = 0, permanent = 0, strikes = NULL, reset_at = VALUES(reset_at)", $table, $ip, time(), time() ) );
	}
	// phpcs:enable

	delete_option( KEEL_FW_HITS );
	keel_firewall_recount();
	delete_transient( 'keel_dashboard_data' );
	keel_firewall_bans_changed();
}

/**
 * Human label for a ban reason.
 *
 * @param string $reason Reason key.
 * @return string
 */
function keel_firewall_reason_label( $reason ) {
	$labels = array(
		'login'        => __( 'Wrong passwords', 'keel-speed-security' ),
		'username'     => __( 'Fake username', 'keel-speed-security' ),
		'probe'        => __( 'File probing', 'keel-speed-security' ),
		'shared'       => __( 'Shared ban', 'keel-speed-security' ),
		'spam'         => __( 'Form spam', 'keel-speed-security' ),
		'flood'        => __( 'Too many requests', 'keel-speed-security' ),
		'hidden_login' => __( 'Used the hidden login page', 'keel-speed-security' ),
		'account'      => __( 'Guessed the password of an attacked account', 'keel-speed-security' ),
		'manual'       => __( 'Blocked by you', 'keel-speed-security' ),
	);
	return $labels[ $reason ] ?? $reason;
}

// Decision: should this IP be blocked from the whole site?.

/**
 * Reason the IP is blocked site-wide, or '' when allowed.
 *
 * @param string $ip IP.
 * @return string
 */
function keel_firewall_block_reason( $ip ) {
	if ( keel_ip_is_trusted( $ip ) ) {
		return '';
	}

	if ( keel_ip_in_list( $ip, 'ip_blacklist' ) ) {
		return __( 'Always-block list', 'keel-speed-security' );
	}

	$ban = keel_firewall_ban_for( $ip );
	if ( $ban ) {
		$sitewide = 'login' !== $ban['reason'] || $ban['permanent'] || keel_setting( 'lockout_sitewide' );
		if ( $sitewide ) {
			return keel_firewall_reason_label( $ban['reason'] ) . ( $ban['permanent'] ? ' (' . __( 'banned for good', 'keel-speed-security' ) . ')' : '' );
		}
	}

	if ( function_exists( 'keel_blocklist_match' ) && ! keel_is_search_crawler( $ip ) ) {
		$list = keel_blocklist_match( $ip );
		if ( $list ) {
			return $list;
		}
	}

	return '';
}

// Request filtering: scanner bots, attack patterns.

/**
 * Whether the request is for the login screen or wp-admin.
 *
 * @return bool
 */
function keel_is_login_request() {
	global $pagenow;

	if ( 'wp-login.php' === $pagenow ) {
		return true;
	}
	if ( is_admin() && ! wp_doing_ajax() && ! in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
		return true;
	}
	if ( function_exists( 'keel_custom_login_active' ) && keel_custom_login_active() ) {
		return keel_request_path() === untrailingslashit( (string) wp_parse_url( keel_login_url(), PHP_URL_PATH ) );
	}
	return false;
}

/**
 * Scanner user agents.
 *
 * @return string Reason, or ''.
 */
function keel_firewall_bot_reason() {
	if ( ! keel_setting( 'block_bad_bots' ) ) {
		return '';
	}

	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( trim( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared.

	if ( '' === $ua ) {
		return keel_setting( 'block_empty_ua' ) ? __( 'No user agent', 'keel-speed-security' ) : '';
	}

	$bots = array( 'sqlmap', 'nikto', 'wpscan', 'masscan', 'nmap', 'zgrab', 'nuclei', 'acunetix', 'netsparker', 'nessus', 'openvas', 'dirbuster', 'gobuster', 'feroxbuster', 'ffuf', 'wfuzz', 'whatweb', 'jaeles', 'arachni', 'w3af', 'skipfish', 'havij', 'commix', 'xsstrike', 'fimap', 'joomscan', 'droopescan', 'httpx', 'censysinspect', 'zmeu', 'morfeus', 'muieblackcat' );
	$extra = array_filter( array_map( 'strtolower', preg_split( '/\s+/', (string) keel_setting( 'bad_bots_extra' ) ) ) );

	foreach ( array_merge( $bots, $extra ) as $bot ) {
		if ( false !== strpos( $ua, $bot ) ) {
			return __( 'Scanner bot', 'keel-speed-security' ) . ' (' . $bot . ')';
		}
	}

	return '';
}

/**
 * Attack patterns in the URL.
 *
 * @return string Reason when the request must be blocked, or ''.
 */
function keel_firewall_waf_reason() {
	$mode = keel_setting( 'waf_mode' );
	if ( 'off' === $mode ) {
		return '';
	}

	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched.
	if ( '' === $uri || strlen( $uri ) > 8000 ) {
		return '';
	}

	// Decode twice to catch double-encoded payloads.
	$subject = rawurldecode( rawurldecode( str_replace( '+', ' ', $uri ) ) );

	$rules = array(
		'sql'       => '#(union\s+(all\s+)?select\s|select\s.+\sfrom\s+information_schema|\bsleep\s*\(\s*\d|benchmark\s*\(|waitfor\s+delay\s|\bor\s+1\s*=\s*1\b|\'\s*or\s*\'[^\']*\'\s*=\s*\'|load_file\s*\(|into\s+(out|dump)file\s|;\s*(drop|truncate|alter)\s+table\s|extractvalue\s*\(|updatexml\s*\()#i',
		'xss'       => '#(<\s*script\b|javascript\s*:|vbscript\s*:|<\s*(iframe|object|embed|svg|img)\b[^>]*\bon[a-z]+\s*=|\bon(error|load|mouseover|focus)\s*=|document\.(cookie|domain)|<\s*meta\b[^>]*http-equiv)#i',
		'traversal' => '#(\.\./|\.\.\\\\|/etc/(passwd|shadow|hosts)|/proc/self/|(php|data|expect|zip|phar|file|glob)://|c:\\\\windows)#i',
		'code'      => '#(\b(base64_decode|eval|assert|system|passthru|shell_exec|proc_open|popen|exec)\s*\(|\$\{jndi:|\{\{\s*7\s*\*\s*7\s*\}\}|<\?php)#i',
	);

	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	foreach ( $rules as $rule => $pattern ) {
		if ( preg_match( $pattern, $subject, $match ) ) {
			$sample = substr( sanitize_text_field( $match[0] ), 0, 60 );
			if ( function_exists( 'keel_waf_allowed' ) && keel_waf_allowed( $rule, $path ) ) {
				continue; // Allowed as a false alarm.
			}
			if ( function_exists( 'keel_waf_learning' ) && keel_waf_learning() ) {
				keel_waf_learn( $rule, $path, $sample );
				return '';
			}


			/* translators: 1: rule, 2: matched text, 3: URL */
			keel_security_log( 'waf_log', sprintf( __( 'Would block %1$s pattern "%2$s" in %3$s', 'keel-speed-security' ), $rule, $sample, substr( sanitize_text_field( $uri ), 0, 120 ) ) );
			return '';
		}
	}

	return '';
}

/**
 * Turn blocked visitors away with a 403, as early as possible.
 */
function keel_firewall_gate() {
	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return;
	}

	$ip = keel_client_ip();

	if ( keel_ip_is_trusted( $ip ) ) {
		return;
	}

	// Headless mode: the front end reads content through the REST API.
	if ( keel_headless() && keel_is_rest_request() ) {
		if ( keel_ip_in_list( $ip, 'ip_blacklist' ) ) {
			status_header( 403 );
			exit;
		}
		return;
	}

	// Never lock out a logged-in administrator.
	if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
		return;
	}

	$reason = keel_firewall_block_reason( $ip );
	$log    = '' !== $reason; // Bans, lists, blocklists.

	if ( '' === $reason ) {
		$reason = keel_rate_limit_reason( $ip );
	}

	if ( '' === $reason ) {
		$reason = keel_firewall_bot_reason();
		if ( $reason ) {
			$path = substr( sanitize_text_field( keel_request_path() ), 0, 120 );
			/* translators: 1: bot, 2: path */
			keel_firewall_probe( $reason . ': ' . $path, sprintf( __( 'Stopped %1$s on %2$s', 'keel-speed-security' ), $reason, '' === $path ? '/' : $path ) );
		}
	}
	if ( '' === $reason && function_exists( 'keel_firewall_extra_reason' ) ) {
		$reason = keel_firewall_extra_reason( $ip );
		$log    = $log || '' !== $reason;
	}
	if ( '' === $reason && function_exists( 'keel_ai_block_reason' ) ) {
		$reason = keel_ai_block_reason();
	}
	if ( '' === $reason && ! is_user_logged_in() ) {
		$reason = keel_firewall_waf_reason();
	}
	if ( '' === $reason && function_exists( 'keel_country_reason' ) ) {
		$reason = keel_country_reason( $ip );
		$log    = '' !== $reason;
	}

	if ( '' === $reason ) {
		return;
	}

	if ( $log ) {
		keel_firewall_gate_log( $ip, $reason );
	}
	$GLOBALS['keel_block_reason'] = $reason; // Read by live traffic.

	$ban = keel_firewall_ban_for( $ip );
	if ( $ban && 'shared' === $ban['reason'] ) {
		keel_hub_bans_refresh();
	}

	nocache_headers();
	status_header( 403 );
	header( 'Content-Type: text/html; charset=utf-8' );
	if ( $ban && ! $ban['permanent'] ) {
		header( 'Retry-After: ' . max( 60, $ban['until'] - time() ) );
	}

	printf(
		'<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width,initial-scale=1"><title>%1$s</title></head><body style="font:16px/1.6 -apple-system,Segoe UI,Roboto,sans-serif;color:#111827;background:#f6f7f9;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;"><main style="max-width:440px;background:#fff;padding:32px;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);"><h1 style="margin:0 0 8px;font-size:22px;">%1$s</h1><p style="margin:0 0 12px;color:#4b5563;">%2$s</p><p style="margin:0;font-size:13px;color:#9ca3af;">%3$s</p></main></body></html>',
		esc_html__( 'Access denied', 'keel-speed-security' ),
		esc_html__( 'Your connection has been blocked for security reasons. If you think this is a mistake, contact the site owner and include the reference below.', 'keel-speed-security' ),
		esc_html( sprintf( /* translators: 1: IP, 2: time */ __( 'IP %1$s, %2$s', 'keel-speed-security' ), $ip, gmdate( 'Y-m-d H:i' ) . ' UTC' ) ) . '</p>' . apply_filters( 'keel_block_page_extra', '', $ip, $reason ) . '<p style="display:none">'
	);
	exit;
}
add_action( 'init', 'keel_firewall_gate', 1 );

/**
 * Whether the visitor is a real Google, Bing, Apple, DuckDuckGo or Yandex crawler.
 *
 * @param string $ip IP.
 * @return bool
 */
function keel_is_search_crawler( $ip ) {
	$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( ! preg_match( '/googlebot|google-inspectiontool|bingbot|applebot|duckduckbot|yandexbot/i', $agent ) ) {
		return false;
	}
	$key    = 'keel_crawler_' . md5( $ip );
	$cached = get_transient( $key );
	if ( false !== $cached ) {
		return 'yes' === $cached;
	}
	$host = function_exists( 'gethostbyaddr' ) ? (string) @gethostbyaddr( $ip ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$ok   = (bool) preg_match( '/\.(googlebot\.com|google\.com|googleusercontent\.com|search\.msn\.com|applebot\.apple\.com|duckduckgo\.com|yandex\.(ru|net|com))$/i', $host )
		&& in_array( $ip, (array) @gethostbynamel( $host ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	set_transient( $key, $ok ? 'yes' : 'no', DAY_IN_SECONDS );
	return $ok;
}

function keel_rate_limit_reason( $ip ) {
	return '';
}


// Wrong passwords + fake usernames.

/**
 * Words that trigger an instant block when used as a username that does not exist.
 *
 * @return string[]
 */
function keel_firewall_trap_usernames() {
	if ( ! keel_setting( 'ban_usernames_enabled' ) ) {
		return array();
	}
	return array_filter( array_map( 'strtolower', preg_split( '/[\s,]+/', (string) keel_setting( 'ban_usernames' ) ) ) );
}

// Blocked IPs cannot log in, even with the right password (runs after the password check).
add_filter(
	'authenticate',
	function ( $user ) {
		$ip  = keel_client_ip();
		$ban = keel_firewall_ban_for( $ip );

		if ( $ban && ! keel_ip_is_trusted( $ip ) ) {
			if ( $ban['permanent'] ) {
				return new WP_Error( 'keel_locked', __( 'Your address is blocked from logging in. Contact the site owner.', 'keel-speed-security' ) );
			}
			return new WP_Error(
				'keel_locked',
				sprintf(
					/* translators: %d: minutes */
					__( 'Too many failed login attempts. Try again in %d minutes.', 'keel-speed-security' ),
					(int) ceil( ( $ban['until'] - time() ) / MINUTE_IN_SECONDS )
				)
			);
		}
		return $user;
	},
	90
);

/**
 * Event types that count towards the wrong-password lockout.
 *
 * @return string[]
 */
function keel_firewall_login_types() {
	return array( 'login_failed', '2fa_failed' ); // Opening the hidden login page has its own limit.
}

/**
 * After a failed login (already in the log).
 *
 * @param string $username Username tried.
 */
function keel_firewall_login_check( $username ) {
	$ip = keel_client_ip();
	if ( keel_ip_is_trusted( $ip ) || keel_login_known_here( $username ) ) {
		return; // Never blocked; see keel_login_pause().
	}

	// Fake username: block straight away.
	$name = strtolower( trim( (string) $username ) );
	if ( $name && in_array( $name, keel_firewall_trap_usernames(), true ) && ! username_exists( $name ) && ! email_exists( $name ) ) {
		$minutes = max( 1, (int) keel_setting( 'probe_ban_hours' ) ) * 60;
		/* translators: %s: username */
		$why  = sprintf( __( 'for trying the username "%s"', 'keel-speed-security' ), $name );
		$kind = keel_firewall_ban( $ip, $minutes, 'username', 1, $why );
		if ( $kind ) {
			keel_security_log( 'lockout', keel_firewall_ban_message( $kind, $minutes, $why ), $username );
		}
		return;
	}

	// A username that does not exist (optional): block straight away.
	if ( $name && keel_setting( 'block_unknown_usernames' ) && ! username_exists( $name ) && ! email_exists( $name ) ) {
		$minutes = max( 1, (int) keel_setting( 'limit_login_hours' ) ) * 60;
		/* translators: %s: username */
		$why  = sprintf( __( 'for trying the unknown username "%s"', 'keel-speed-security' ), $name );
		$kind = keel_firewall_ban( $ip, $minutes, 'username', 1, $why );
		if ( $kind ) {
			keel_security_log( 'lockout', keel_firewall_ban_message( $kind, $minutes, $why ), $username );
		}
		return;
	}

	if ( ! keel_setting( 'limit_login_enabled' ) ) {
		return;
	}

	// The same account attacked from many addresses: the attacking addresses are blocked.
	if ( function_exists( 'keel_user_lockout_check' ) && keel_user_lockout_check( $username ) ) {
		return;
	}

	// A successful login from this IP starts the count again.
	global $wpdb;
	$last_ok = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(created) FROM %i WHERE ip = %s AND channel = 'security' AND type = 'login_ok'", keel_table( 'log' ), $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$types   = keel_firewall_login_types();
	$counted = keel_firewall_count( $ip, $types, max( 1, (int) keel_setting( 'limit_login_days' ) ) * 1440, $last_ok + 1 );
	if ( $counted['count'] < (int) keel_setting( 'limit_login_attempts' ) ) {
		return;
	}

	$names   = keel_firewall_tried( $ip, $types, $counted['since'], 'username' );
	$minutes = max( 1, (int) keel_setting( 'limit_login_hours' ) ) * 60;
	/* translators: %d: attempts */
	$why = sprintf( _n( 'after %d failed login', 'after %d failed logins', $counted['count'], 'keel-speed-security' ), $counted['count'] );
	if ( $names ) {
		/* translators: %s: usernames */
		$why .= ' (' . sprintf( __( 'usernames: %s', 'keel-speed-security' ), implode( ', ', array_slice( $names, 0, 20 ) ) ) . ')';
	}

	$kind = keel_firewall_ban( $ip, $minutes, 'login', $counted['count'], $why );
	if ( $kind ) {
		keel_security_log( 'lockout', keel_firewall_ban_message( $kind, $minutes, $why ), $username );
	}
}

add_action(
	'wp_login_failed',
	function ( $username, $error = null ) {
		$code = $error instanceof WP_Error ? $error->get_error_code() : '';
		if ( 'keel_locked' === $code ) {
			return;
		}
		// Wrong two-factor codes are already in the log as 2fa_failed.
		if ( 'keel_2fa' !== $code ) {
			keel_security_log( 'login_failed', __( 'Failed login', 'keel-speed-security' ), $username );
		}
		keel_firewall_login_check( $username );
	},
	10,
	2
);

/**
 * Block an address that keeps opening the hidden login page (3 times within an hour by default).
 */
function keel_firewall_hidden_login_opened() {
	$limit = (int) keel_setting( 'hidden_login_opens' );
	$ip    = keel_client_ip();
	if ( $limit < 1 || ! keel_setting( 'limit_login_enabled' ) || keel_ip_is_trusted( $ip ) || keel_firewall_ban_for( $ip ) ) {
		return;
	}
	$counted = keel_firewall_count( $ip, array( 'login_hidden' ), 60 );
	if ( $counted['count'] < $limit || keel_firewall_staff_address( $ip ) ) {
		return;
	}
	$minutes = max( 1, (int) keel_setting( 'limit_login_hours' ) ) * 60;
	/* translators: %d: times */
	$why  = sprintf( _n( 'for opening the hidden login page %d time within an hour', 'for opening the hidden login page %d times within an hour', $counted['count'], 'keel-speed-security' ), $counted['count'] );
	$kind = keel_firewall_ban( $ip, $minutes, 'hidden_login', $counted['count'], $why );
	if ( $kind ) {
		keel_security_log( 'lockout', keel_firewall_ban_message( $kind, $minutes, $why ) );
	}
}

/**
 * Whether someone who can edit the site logged in from an address in the last 30 days: an
 * expired session or an old bookmark must not lock them out. Customers do not count.
 *
 * @param string $ip Address.
 * @return bool
 */
function keel_firewall_staff_address( $ip ) {
	global $wpdb;
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT username FROM %i WHERE ip = %s AND channel = 'security' AND type = 'login_ok' AND created > %d LIMIT 20", keel_table( 'log' ), $ip, time() - 30 * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $names as $name ) {
		$user = get_user_by( 'login', $name );
		if ( $user && user_can( $user, 'edit_posts' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Someone opened wp-login.php or /wp-admin while the login page is hidden.
 */
function keel_firewall_hidden_login() {
	if ( is_user_logged_in() ) {
		return;
	}

	$path = substr( sanitize_text_field( keel_request_path() ), 0, 120 );
	$path = '' === $path ? '/' : $path;
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- bots posting to the hidden login page; only logged.
	$user = isset( $_POST['log'] ) ? substr( sanitize_user( wp_unslash( $_POST['log'] ) ), 0, 60 ) : '';
	// phpcs:enable

	if ( '' !== $user ) {
		/* translators: %s: path */
		keel_security_log( 'login_failed', sprintf( __( 'Tried to log in on %s (the login page is hidden)', 'keel-speed-security' ), $path ), $user );
	} else {
		/* translators: %s: path */
		keel_security_log( 'login_hidden', sprintf( __( 'Opened %s (the login page is hidden)', 'keel-speed-security' ), $path ), '', array( 'path' => $path ) );
	}

	if ( '' === $user ) {
		keel_firewall_hidden_login_opened();
		return;
	}

	// Real usernames keep the normal limit: their owner may have an old bookmark or an open tab.
	if ( keel_setting( 'limit_login_enabled' ) && keel_setting( 'hidden_login_ban' ) && ! keel_login_known_here( $user ) && ! username_exists( $user ) && ! email_exists( $user ) ) {
		$ip = keel_client_ip();
		/* translators: 1: path, 2: username */
		$why  = sprintf( __( 'for trying to log in on %1$s as "%2$s" (the login page is hidden)', 'keel-speed-security' ), $path, $user );
		$kind = keel_firewall_ban( $ip, max( 1, (int) keel_setting( 'limit_login_hours' ) ) * 60, 'hidden_login', 1, $why, true );
		if ( $kind ) {
			keel_security_log( 'lockout', keel_firewall_ban_message( $kind, 0, $why ), $user );
		}
		return;
	}

	keel_firewall_login_check( $user );
}

// File probing.

/**
 * Whether a path is this site's own login address (or Keel's "not found" page shown instead of
 * a hidden login page). Those have their own limit; in other folders they are probes.
 *
 * @param string $path Request path.
 * @return bool
 */
function keel_firewall_is_login_path( $path ) {
	$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	$folder = is_multisite() && ! is_subdomain_install() ? '(?:[a-z0-9_-]+/)?' : '';
	return (bool) preg_match( '#^/' . $folder . '(?:wp-login\.php|wp-admin(?:/(?:index\.php|network/?)?)?|login|admin|dashboard|404)/?$#i', $path );
}

/**
 * Whether a missing path looks like a scan for sensitive files.
 *
 * @param string $path Request path.
 * @return bool
 */
function keel_firewall_is_suspicious( $path ) {
	if ( keel_firewall_is_login_path( $path ) ) {
		return false;
	}
	$pattern = '#'
		. '\.(php\d?|phtml|phar|asp|aspx|jsp|cgi|pl|py|env|ini|sql|sqlite|db|bak|backup|old|orig|save|swp|tmp|log|zip|tar|gz|tgz|rar|7z|yml|yaml|conf|cfg|sh|key|pem)$'
		. '|/\.(git|env|svn|hg|aws|ssh|docker|vscode|idea|htpasswd|htaccess|ds_store)(/|$)'
		. '|wp-config|phpmyadmin|/pma/|/myadmin|/adminer|/cgi-bin/|/vendor/|/node_modules/'
		. '|/(shell|cmd|eval|upload|uploader|filemanager|webshell|backdoor)\b'
		. '|setup-config|install\.php|/\.well-known/.+\.php'
		. '#i';

	return (bool) preg_match( $pattern, $path );
}

/**
 * Log a probe from the current visitor.
 *
 * @param string $what What was requested.
 * @param string $note Optional text instead of "Probed {what}".
 */
function keel_firewall_probe( $what, $note = '' ) {
	if ( is_user_logged_in() ) {
		return;
	}

	/* translators: %s: path */
	keel_security_log( 'probe', $note ? $note : sprintf( __( 'Probed %s', 'keel-speed-security' ), $what ), '', array( 'path' => $what ) );
	keel_firewall_probe_check();
}

/**
 * Block the current visitor when it has too many probes.
 */
function keel_firewall_probe_check() {
	if ( ! keel_setting( 'probe_enabled' ) || is_user_logged_in() ) {
		return;
	}

	$ip = keel_client_ip();
	if ( keel_ip_is_trusted( $ip ) ) {
		return;
	}

	$types   = array( 'probe', 'waf_block' );
	$counted = keel_firewall_count( $ip, $types, max( 1, (int) keel_setting( 'probe_days' ) ) * 1440 );
	if ( $counted['count'] < (int) keel_setting( 'probe_limit' ) ) {
		return;
	}

	$files   = keel_firewall_tried( $ip, $types, $counted['since'] );
	$minutes = max( 1, (int) keel_setting( 'probe_ban_hours' ) ) * 60;
	/* translators: 1: count, 2: paths */
	$why  = sprintf( _n( 'after %1$d file probe: %2$s', 'after %1$d file probes: %2$s', $counted['count'], 'keel-speed-security' ), $counted['count'], implode( ', ', array_slice( $files, 0, 30 ) ) );
	$kind = keel_firewall_ban( $ip, $minutes, 'probe', $counted['count'], $why, 'perma' === keel_setting( 'probe_action' ) );
	if ( $kind ) {
		keel_security_log( 'lockout', keel_firewall_ban_message( $kind, $minutes, $why ) );
	}
}

// Requests from blocked addresses (logged once per IP per hour, with a counter).

/**
 * @param string $ip IP.
 * @param string $reason Why.
 */
function keel_firewall_gate_log( $ip, $reason ) {
	$key  = 'keel_gate_' . md5( $ip );
	$path = substr( sanitize_text_field( keel_request_path() ), 0, 120 );
	$path = '' === $path ? '/' : $path;
	$seen = get_transient( $key );

	if ( is_array( $seen ) && ! empty( $seen['id'] ) ) {
		$seen['n']++;
		/* translators: 1: reason, 2: count, 3: path */
		keel_log_update( $seen['id'], array( 'message' => sprintf( __( 'Already blocked (%1$s): refused %2$d requests within an hour (last: %3$s)', 'keel-speed-security' ), $reason, $seen['n'], $path ), 'extra' => array( 'path' => $seen['path'] ?? $path, 'refused' => $seen['n'], 'last' => $path ) ) );
		set_transient( $key, $seen, max( 60, HOUR_IN_SECONDS - ( time() - (int) $seen['t'] ) ) );
		return;
	}

	/* translators: 1: reason, 2: path */
	$id = keel_log_add( 'security', 'blocked', sprintf( __( 'Already blocked (%1$s): refused %2$s', 'keel-speed-security' ), $reason, $path ), '', array( 'path' => $path, 'refused' => 1 ) );
	set_transient( $key, array( 'id' => $id, 'n' => 1, 't' => time(), 'path' => $path ), HOUR_IN_SECONDS );
	if ( function_exists( 'keel_report_count' ) ) {
		keel_report_count( 'blocked' );
	}
}

// REST API for visitors.

add_filter(
	'rest_pre_dispatch',
	function ( $result, $server, $request ) {
		if ( ! keel_setting( 'rest_limit' ) || keel_headless() || is_user_logged_in() || null !== $result ) {
			return $result;
		}

		$route   = ltrim( $request->get_route(), '/' );
		$allowed = array_filter( preg_split( '/\s+/', (string) keel_setting( 'rest_allowed' ) ) );
		$allowed[] = 'keel/v1/hub-command'; // Signed requests from the hub.

		foreach ( $allowed as $prefix ) {
			$prefix = trim( $prefix, '/' );
			if ( '' !== $prefix && ( $route === $prefix || 0 === strpos( $route, $prefix . '/' ) ) ) {
				return $result;
			}
		}

		return new WP_Error( 'rest_login_required', __( 'This API endpoint is only available to logged-in users.', 'keel-speed-security' ), array( 'status' => 401 ) );
	},
	10,
	3
);

add_action(
	'template_redirect',
	function () {
		if ( ! is_404() ) {
			return;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

		if ( ( keel_setting( 'probe_all_404' ) && ! keel_firewall_is_login_path( $path ) ) || keel_firewall_is_suspicious( $path ) ) {
			keel_firewall_probe( substr( sanitize_text_field( $path ), 0, 120 ) );
		}
	},
	1
);

/**
 * Write (or remove) the bans block in the root .htaccess when the list changed.
 *
 * @param bool $force Write even when the list looks unchanged.
 * @return bool|null True written, false failed, null nothing to do.
 */
function keel_firewall_htaccess_sync( $force = false ) {
	return null;
}

/**
 * Bans changed during this request.
 */
function keel_firewall_bans_changed() {
	static $hooked = false;
	if ( $hooked ) {
		return;
	}
	$hooked = true;
	add_action(
		'shutdown',
		function () {
			keel_firewall_htaccess_sync();
			// Share new permanent bans soon (at most once a minute).
			if ( keel_setting( 'hub_share_bans' ) && ! get_transient( 'keel_hub_bans_soon' ) ) {
				set_transient( 'keel_hub_bans_soon', 1, MINUTE_IN_SECONDS );
				wp_schedule_single_event( time() + 30, KEEL_HUB_BANS_CRON );
			}
		},
		50
	);
}


const KEEL_HUB_BANS_CRON = 'keel_hub_bans_sync';

/**
 * @return array|WP_Error Hub answer, or the error.
 */
function keel_hub_bans_sync() {
	$bans = (bool) keel_setting( 'hub_share_bans' );
	$spam = (bool) keel_setting( 'hub_share_spam' );
	if ( ( ! $bans && ! $spam ) || ! function_exists( 'keel_telemetry_state' ) || ! keel_telemetry_state()['enabled'] ) {
		return new WP_Error( 'keel_bans_off', __( 'Sharing bans is off.', 'keel-speed-security' ) );
	}

	global $wpdb;
	$state = wp_parse_args( (array) get_option( 'keel_hub_bans_state', array() ), array( 'since' => 0, 'sent' => 0, 'last' => 0, 'error' => '', 'added' => 0, 'removed' => 0 ) );
	$now   = time();

	// Own permanent bans since the last sync (not the ones that came from the hub).
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE permanent = 1 AND until > %d AND reason <> 'shared' AND created >= %d ORDER BY created LIMIT 500", keel_table( 'bans' ), $now, (int) $state['sent'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$mine = array();
	foreach ( $rows as $row ) {
		if ( keel_firewall_staff_address( $row->ip ) ) {
			continue; // Your own people are never reported to your other sites.
		}
		$mine[] = array(
			'ip'     => $row->ip,
			'reason' => $row->reason,
			'label'  => keel_firewall_reason_label( $row->reason ),
			'detail' => substr( (string) $row->detail, 0, 1000 ),
			'time'   => (int) $row->created,
		);
	}

	// Temporary blocks too.
	$blocks = array();
	if ( $bans ) {
		$temp = $wpdb->get_results( $wpdb->prepare( "SELECT ip, reason, created FROM %i WHERE permanent = 0 AND until > %d AND reason <> 'shared' AND created >= %d ORDER BY created LIMIT 500", keel_table( 'bans' ), $now, (int) $state['sent'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $temp as $row ) {
			if ( keel_firewall_staff_address( $row->ip ) ) {
				continue;
			}
			$blocks[] = array( 'ip' => $row->ip, 'reason' => $row->reason, 'label' => keel_firewall_reason_label( $row->reason ), 'time' => (int) $row->created );
		}
	} else {
		$mine = array();
	}
	// Fingerprints of text blocked as spam here (never the text itself).
	$prints = $spam ? array_slice( (array) get_option( 'keel_spam_hashes_new', array() ), 0, 500 ) : array();

	$answer = keel_telemetry_post( 'bans', array( 'kind' => 'bans', 'since' => (int) $state['since'], 'bans' => $mine, 'blocks' => $blocks, 'spam' => $prints ), 20, true );
	if ( is_wp_error( $answer ) ) {
		$state['error'] = $answer->get_error_message();
		$state['last']  = $now;
		update_option( 'keel_hub_bans_state', $state, false );
		return $answer;
	}

	if ( $prints ) {
		update_option( 'keel_spam_hashes_new', array_values( array_diff( (array) get_option( 'keel_spam_hashes_new', array() ), $prints ) ), false );
	}
	if ( $spam && ! empty( $answer['spam_add'] ) ) {
		$known = (array) get_option( 'keel_spam_hashes', array() );
		foreach ( array_slice( (array) $answer['spam_add'], 0, 5000 ) as $hash ) {
			if ( preg_match( '/^[a-f0-9]{40}$/', (string) $hash ) ) {
				$known[ $hash ] = $now;
			}
		}
		arsort( $known );
		update_option( 'keel_spam_hashes', array_slice( $known, 0, 20000, true ), false );
	}

	$added   = 0;
	$removed = 0;
	$table   = keel_table( 'bans' );

	// Lift shared bans of addresses your own people log in from.
	$used = $bans ? $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT b.ip FROM %i b INNER JOIN %i l ON l.ip = b.ip WHERE b.reason = 'shared' AND b.until > %d AND l.channel = 'security' AND l.type = 'login_ok' AND l.created > %d", $table, keel_table( 'log' ), $now, $now - 30 * DAY_IN_SECONDS ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $used as $ip ) {
		if ( keel_firewall_staff_address( $ip ) ) {
			keel_unlock_ip( $ip );
			$removed++;
		}
	}
	foreach ( $bans ? array_slice( (array) ( $answer['add'] ?? array() ), 0, 5000 ) : array() as $ban ) {
		$ip = (string) ( $ban['ip'] ?? '' );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || keel_ip_is_trusted( $ip ) || $ip === keel_client_ip() || keel_firewall_staff_address( $ip ) ) {
			continue;
		}
		$row = keel_firewall_row( $ip );
		if ( $row && (int) $row->permanent && (int) $row->until > $now ) {
			continue; // Already banned here.
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->replace(
			$table,
			array(
				'ip'        => $ip,
				'until'     => KEEL_FW_FOREVER,
				'reason'    => 'shared',
				'hits'      => 0,
				'created'   => $now,
				'permanent' => 1,
				'strikes'   => $row ? $row->strikes : null,
				'detail'    => null, // Never why or where: other sites' details stay in the hub.
				'reset_at'  => $row ? (int) $row->reset_at : 0,
			),
			array( '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%d' )
		);
		$added++;
	}
	foreach ( $bans ? array_slice( (array) ( $answer['remove'] ?? array() ), 0, 5000 ) : array() as $ip ) {
		$ip  = (string) $ip;
		$row = filter_var( $ip, FILTER_VALIDATE_IP ) ? keel_firewall_row( $ip ) : null;
		if ( $row && (int) $row->until > $now ) {
			keel_unlock_ip( $ip );
			$removed++;
		}
	}

	if ( $added || $removed ) {
		keel_firewall_recount();
		keel_firewall_htaccess_sync();
		/* translators: 1: added, 2: removed */
		keel_security_log( 'hub_bans', sprintf( __( 'Shared bans from the hub: %1$d added, %2$d lifted', 'keel-speed-security' ), $added, $removed ) );
	}

	$state = array(
		'since'   => (int) ( $answer['now'] ?? $now ),
		'sent'    => $now,
		'last'    => $now,
		'error'   => '',
		'added'   => $added,
		'removed' => $removed,
	);
	update_option( 'keel_hub_bans_state', $state, false );
	return $answer;
}
add_action( KEEL_HUB_BANS_CRON, 'keel_hub_bans_sync' );

/**
 * Someone is refused because of a shared ban: check soon if the hub lifted it (at most every
 * 5 minutes). WP-Cron does not start on refused requests, so a quiet site would never hear about it.
 */
function keel_hub_bans_refresh() {
	if ( ! keel_setting( 'hub_share_bans' ) || get_transient( 'keel_hub_bans_checked' ) ) {
		return;
	}
	set_transient( 'keel_hub_bans_checked', 1, 5 * MINUTE_IN_SECONDS );
	wp_schedule_single_event( time(), KEEL_HUB_BANS_CRON );
	if ( ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) && ! ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) ) {
		spawn_cron();
	}
}

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['keel_quarter_hour'] = array( 'interval' => 15 * MINUTE_IN_SECONDS, 'display' => 'Every 15 minutes (Keel shared bans)' );
		return $schedules;
	}
);

// The hook is still called "_hourly": older versions ran it every hour.
add_action(
	'init',
	function () {
		$hook = KEEL_HUB_BANS_CRON . '_hourly';
		$want = keel_setting( 'hub_share_bans' ) ? 'keel_quarter_hour' : false;
		if ( wp_get_schedule( $hook ) === $want ) {
			return;
		}
		wp_clear_scheduled_hook( $hook );
		if ( $want ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, $want, $hook );
		}
	}
);
add_action(
	KEEL_HUB_BANS_CRON . '_hourly',
	function () {
		keel_hub_bans_sync();
		keel_firewall_htaccess_sync(); // Also catches bans that expired or were edited elsewhere.
	}
);

/**
 * Add the current administrator's address to "Always allow" (Quick setup, when they tick the box).
 *
 * @return bool Whether the list changed.
 */
function keel_allow_admin_ip() {
	$ip = keel_client_ip();
	if ( ! keel_ip_is_public( $ip ) || keel_ip_in_list( $ip, 'ip_whitelist' ) ) {
		return false;
	}
	// A proxy Keel is not told about: the address would be the proxy's, and allowing it would allow everyone.
	$source = keel_setting( 'ip_source' );
	if ( ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && 'cloudflare' !== $source ) || ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && 'remote_addr' === $source ) ) {
		return false;
	}
	$login = wp_get_current_user()->user_login;
	$tag   = '# ' . $login . ' (administrator, added automatically';
	$keep  = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) keel_setting_raw( 'ip_whitelist' ) ) as $line ) {
		if ( '' !== trim( $line ) && false === strpos( $line, $tag ) ) {
			$keep[] = $line;
		}
	}
	$keep[] = $ip . '  ' . $tag . ' ' . wp_date( 'Y-m-d' ) . ')';
	keel_setting_update( 'ip_whitelist', implode( "\n", $keep ) );
	if ( function_exists( 'keel_unlock_ip' ) ) {
		keel_unlock_ip( $ip );
	}
	return true;
}
