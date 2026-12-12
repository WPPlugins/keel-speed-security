<?php
/**
 * More checks for Monitoring > Threat scan: closed or abandoned plugins, spam blocklists
 * for the domain and server, uploads checked as they arrive, and a daily quick check of
 * recently changed files.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Closed and abandoned plugins.

/**
 * Plugins that wordpress.org closed, or that were not updated in two years.
 *
 * @return array { slug: { name, status, why, closed, updated } }
 */
function keel_plugins_abandoned_check() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$out = array();
	foreach ( get_plugins() as $file => $data ) {
		if ( false === strpos( $file, '/' ) || ! empty( $data['UpdateURI'] ) && false === strpos( (string) $data['UpdateURI'], 'wordpress.org' ) ) {
			continue; // Single-file and privately updated plugins are not on wordpress.org.
		}
		$slug   = dirname( $file );
		$key    = 'keel_wporg_' . md5( $slug );
		$info   = get_transient( $key );
		if ( false === $info ) {
			$response = wp_remote_get( 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slug]=' . rawurlencode( $slug ) . '&request[fields][sections]=0&request[fields][versions]=0', array( 'timeout' => 10 ) );
			if ( is_wp_error( $response ) ) {
				continue;
			}
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$info = array(
				'error'   => (string) ( $body['error'] ?? '' ),
				'closed'  => ! empty( $body['closed'] ) || 'closed' === ( $body['error'] ?? '' ),
				'reason'  => (string) ( $body['reason_text'] ?? ( $body['reason'] ?? '' ) ),
				'date'    => (string) ( $body['closed_date'] ?? '' ),
				'updated' => (string) ( $body['last_updated'] ?? '' ),
				'name'    => (string) ( $body['name'] ?? '' ),
			);
			set_transient( $key, $info, DAY_IN_SECONDS );
		}
		$name = (string) $data['Name'];
		if ( ! empty( $info['closed'] ) ) {
			$out[ $slug ] = array(
				'name'   => $name,
				'file'   => $file,
				'status' => 'closed',
				/* translators: 1: date, 2: reason */
				'why'    => trim( sprintf( __( 'Closed on wordpress.org %1$s. %2$s', 'keel-speed-security' ), $info['date'] ? wp_date( get_option( 'date_format' ), strtotime( $info['date'] ) ) : '', $info['reason'] ? sprintf( /* translators: %s: reason */ __( 'Reason: %s.', 'keel-speed-security' ), $info['reason'] ) : __( 'Plugins are often closed for an unfixed security problem.', 'keel-speed-security' ) ) ),
			);
		} elseif ( '' !== $info['updated'] && strtotime( $info['updated'] ) < time() - 2 * YEAR_IN_SECONDS ) {
			$out[ $slug ] = array(
				'name'   => $name,
				'file'   => $file,
				'status' => 'old',
				/* translators: %s: date */
				'why'    => sprintf( __( 'Last updated %s. Nobody seems to look after it, so security problems may never be fixed.', 'keel-speed-security' ), wp_date( get_option( 'date_format' ), strtotime( $info['updated'] ) ) ),
			);
		}
	}
	return $out;
}

// Spam blocklists (DNSBL).

/**
 * Lists to ask, by what they list.
 *
 * @return array
 */
function keel_dnsbl_lists() {
	return array(
		'ip'     => array(
			'zen.spamhaus.org'     => 'Spamhaus ZEN',
			'bl.spamcop.net'       => 'SpamCop',
			'b.barracudacentral.org' => 'Barracuda',
		),
		'domain' => array(
			'dbl.spamhaus.org'     => 'Spamhaus DBL',
			'multi.surbl.org'      => 'SURBL',
			'multi.uribl.com'      => 'URIBL',
		),
	);
}

/**
 * Whether a name resolves to a listing answer (127.0.0.x; 127.255.255.x means the list refused the query).
 *
 * @param string $name Query name.
 * @return string '' = not listed, 'listed' or 'refused'.
 */
function keel_dnsbl_query( $name ) {
	$ip = gethostbyname( $name . '.' );
	if ( $ip === $name . '.' || $ip === $name || 0 !== strpos( $ip, '127.' ) ) {
		return '';
	}
	return 0 === strpos( $ip, '127.255.255.' ) || '127.0.0.1' === $ip && false !== strpos( $name, 'uribl' ) ? 'refused' : 'listed';
}

/**
 * Ask every list about the site's domain and server address.
 *
 * @return array { listed: [ label => what ], refused: [label], ip, domain }
 */
function keel_dnsbl_check() {
	$domain = preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$ip     = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		$ip = gethostbyname( $domain );
		$ip = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ? $ip : '';
	}
	$result = array( 'listed' => array(), 'refused' => array(), 'ip' => $ip, 'domain' => $domain, 'time' => time() );
	$local  = ! filter_var( gethostbyname( $domain ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	if ( $local ) {
		return $result; // A local test site is on no list.
	}
	$lists = keel_dnsbl_lists();
	if ( $ip ) {
		$rev = implode( '.', array_reverse( explode( '.', $ip ) ) );
		foreach ( $lists['ip'] as $zone => $label ) {
			$answer = keel_dnsbl_query( $rev . '.' . $zone );
			if ( 'listed' === $answer ) {
				/* translators: %s: IP */
				$result['listed'][ $label ] = sprintf( __( 'server address %s', 'keel-speed-security' ), $ip );
			} elseif ( 'refused' === $answer ) {
				$result['refused'][] = $label;
			}
		}
	}
	foreach ( $lists['domain'] as $zone => $label ) {
		$answer = keel_dnsbl_query( $domain . '.' . $zone );
		if ( 'listed' === $answer ) {
			$result['listed'][ $label ] = $domain;
		} elseif ( 'refused' === $answer ) {
			$result['refused'][] = $label;
		}
	}
	return $result;
}

// Both run with the threat scan and add to its results.
add_action(
	'update_option_keel_threat_scan',
	function ( $old, $value ) {
		static $busy = false;
		if ( $busy || ! is_array( $value ) || ! empty( $value['extra_done'] ) ) {
			return;
		}
		$busy  = true;
		$extra = array();
		if ( keel_setting( 'scan_abandoned' ) ) {
			$extra['abandoned'] = keel_plugins_abandoned_check();
		}
		if ( keel_setting( 'scan_blocklists' ) ) {
			$extra['dnsbl'] = keel_dnsbl_check();
		}
		$before = (array) get_option( 'keel_scan_extra', array() );
		update_option( 'keel_scan_extra', $extra, false );
		keel_scan_extra_alert( $before, $extra );
		$busy = false;
	},
	10,
	2
);
add_action(
	'add_option_keel_threat_scan',
	function ( $name, $value ) {
		do_action( 'update_option_keel_threat_scan', array(), $value, $name );
	},
	10,
	2
);

/**
 * Tell the owner about new problems.
 *
 * @param array $before Previous.
 * @param array $after Now.
 */
function keel_scan_extra_alert( $before, $after ) {
	$lines = array();
	foreach ( (array) ( $after['abandoned'] ?? array() ) as $slug => $item ) {
		if ( 'closed' === $item['status'] && empty( $before['abandoned'][ $slug ] ) ) {
			$lines[] = '- ' . $item['name'] . ': ' . $item['why'];
		}
	}
	foreach ( (array) ( $after['dnsbl']['listed'] ?? array() ) as $label => $what ) {
		if ( empty( $before['dnsbl']['listed'][ $label ] ) ) {
			/* translators: 1: list, 2: domain or address */
			$lines[] = '- ' . sprintf( __( '%1$s lists %2$s as a spam source. Emails from the site may land in spam; the site may be sending spam after a hack.', 'keel-speed-security' ), $label, $what );
		}
	}
	if ( $lines ) {
		$lines[] = '';
		/* translators: %s: address */
		$lines[] = sprintf( __( 'Details: %s', 'keel-speed-security' ), keel_admin_url( 'monitoring', 'scan' ) );
		keel_warn( __( 'Threat scan found a new problem', 'keel-speed-security' ), implode( "\n", $lines ), true );
	}
}

add_action(
	'keel_panel_extra_monitoring_scan',
	function () {
		$extra = (array) get_option( 'keel_scan_extra', array() );
		if ( keel_setting( 'scan_abandoned' ) ) {
			$items = (array) ( $extra['abandoned'] ?? array() );
			keel_admin_card_open( __( 'Closed or abandoned plugins', 'keel-speed-security' ), 'package', __( 'Checked with every threat scan against wordpress.org.', 'keel-speed-security' ) );
			if ( ! isset( $extra['abandoned'] ) ) {
				echo '<p class="st-muted">' . esc_html__( 'Checked at the next scan.', 'keel-speed-security' ) . '</p>';
			} elseif ( ! $items ) {
				echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'Every plugin from wordpress.org is open and looked after.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
			} else {
				echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'Plugin', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Problem', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'What to do', 'keel-speed-security' ) . '</th></tr></thead><tbody>';
				foreach ( $items as $item ) {
					$closed = 'closed' === $item['status'];
					echo '<tr><td><strong>' . esc_html( $item['name'] ) . '</strong></td><td><span class="st-pill st-pill--' . ( $closed ? 'bad' : 'warn' ) . '">' . esc_html( $closed ? __( 'Closed', 'keel-speed-security' ) : __( 'Abandoned', 'keel-speed-security' ) ) . '</span> ' . esc_html( $item['why'] ) . '</td><td>' . esc_html( $closed ? __( 'Replace it with another plugin and delete it.', 'keel-speed-security' ) : __( 'Look for a maintained alternative.', 'keel-speed-security' ) ) . '</td></tr>';
				}
				echo '</tbody></table></div>';
			}
			keel_admin_card_close();
		}
		if ( keel_setting( 'scan_blocklists' ) ) {
			$dnsbl = (array) ( $extra['dnsbl'] ?? array() );
			keel_admin_card_open( __( 'Spam blocklists', 'keel-speed-security' ), 'mail', __( 'Whether mail and spam filters list your domain or server address.', 'keel-speed-security' ) );
			if ( ! $dnsbl ) {
				echo '<p class="st-muted">' . esc_html__( 'Checked at the next scan.', 'keel-speed-security' ) . '</p>';
			} elseif ( $dnsbl['listed'] ) {
				echo '<ul class="st-list">';
				foreach ( $dnsbl['listed'] as $label => $what ) {
					/* translators: 1: list, 2: domain or address */
					echo '<li><span class="st-pill st-pill--bad">' . esc_html__( 'Listed', 'keel-speed-security' ) . '</span> ' . esc_html( sprintf( __( '%1$s lists %2$s.', 'keel-speed-security' ), $label, $what ) ) . '</li>';
				}
				echo '</ul><p>' . esc_html__( 'Run the malware scan to rule out a hack that sends spam, then ask the list to remove you (each list has a removal page). On shared hosting the server address may be listed because of another site: ask your host.', 'keel-speed-security' ) . '</p>';
			} else {
				/* translators: %s: names */
				echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html( sprintf( __( 'Not listed (%s).', 'keel-speed-security' ), trim( $dnsbl['domain'] . ( $dnsbl['ip'] ? ', ' . $dnsbl['ip'] : '' ) ) ) ) . '</p>', keel_allowed_html() );
			}
			if ( ! empty( $dnsbl['refused'] ) ) {
				/* translators: %s: list names */
				echo '<p class="st-muted">' . esc_html( sprintf( __( 'Not checked: %s refuse questions from your host\'s shared DNS server.', 'keel-speed-security' ), implode( ', ', $dnsbl['refused'] ) ) ) . '</p>';
			}
			keel_admin_card_close();
		}
		$quick = (array) get_option( 'keel_quick_scan', array() );
		if ( keel_setting( 'quick_scan' ) ) {
			$text = $quick
				/* translators: 1: time, 2: count */
				? sprintf( __( 'Last run %1$s ago: %2$d recently changed files checked.', 'keel-speed-security' ), human_time_diff( (int) $quick['time'] ), (int) $quick['files'] )
				: __( 'Not run yet. It runs once a day.', 'keel-speed-security' );
			keel_admin_card_open( __( 'Daily quick check', 'keel-speed-security' ), 'zap', $text, keel_admin_tool_button_html( 'keel_quick_scan_now', __( 'Check now', 'keel-speed-security' ), 'small' ) );
			if ( ! $quick ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf -- nothing to list before the first run.
			} elseif ( empty( $quick['found'] ) ) {
				echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'Nothing suspicious in recently changed files.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
			} else {
				echo '<ul class="st-list">';
				foreach ( $quick['found'] as $f ) {
					echo '<li><span class="st-pill st-pill--bad">' . esc_html( $f['title'] ) . '</span> <code>' . esc_html( $f['rel'] ) . '</code></li>';
				}
				echo '</ul><p><a class="st-btn st-btn--small st-btn--primary" href="' . esc_url( keel_admin_url( 'monitoring', 'malware' ) ) . '">' . esc_html__( 'Run the full malware scan', 'keel-speed-security' ) . '</a></p>';
			}
			keel_admin_card_close();
		}
	}
);

// Uploads checked on arrival.

/**
 * Why an uploaded file is refused, or ''.
 *
 * @param string $path Temporary path.
 * @param string $name Original name.
 * @return string
 */
function keel_upload_problem( $path, $name ) {
	$name  = strtolower( (string) $name );
	$parts = explode( '.', $name );
	array_shift( $parts );
	foreach ( array_slice( $parts, 0, -1 ) as $ext ) {
		if ( preg_match( '/^(php\d?|phtml|pht|phar|cgi|pl|asp|aspx|jsp|sh)$/', $ext ) ) {
			return __( 'The name hides a program (double extension like photo.php.jpg).', 'keel-speed-security' );
		}
	}
	if ( ! is_readable( $path ) ) {
		return '';
	}
	$size = (int) filesize( $path );
	$ext  = (string) end( $parts );
	if ( 'svg' === $ext || 'svgz' === $ext ) {
		$svg = (string) keel_read_file( $path, 2 * MB_IN_BYTES );
		if ( preg_match( '/<script\b|\bon[a-z]+\s*=|javascript:|<foreignObject\b|<\?php/i', $svg ) ) {
			return __( 'The SVG image contains a script, which could take over the account of anyone who opens it.', 'keel-speed-security' );
		}
		return '';
	}
	if ( function_exists( 'keel_fscan_php_in_media' ) && keel_fscan_ready() && 'strong' === keel_fscan_php_in_media( $path, $size ) ) {
		return __( 'The file hides PHP code (a known way to plant a backdoor).', 'keel-speed-security' );
	}
	if ( ! function_exists( 'keel_fscan_php_in_media' ) ) {
		$head = (string) keel_read_file( $path, 16384 );
		if ( preg_match( '/<\?php\s+(eval|assert|system|exec|passthru|shell_exec|base64_decode)\b/i', $head ) ) {
			return __( 'The file hides PHP code (a known way to plant a backdoor).', 'keel-speed-security' );
		}
	}
	return '';
}

add_filter(
	'wp_handle_upload_prefilter',
	function ( $file ) {
		if ( ! keel_setting( 'upload_scan' ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
			return $file;
		}
		$why = keel_upload_problem( (string) $file['tmp_name'], (string) ( $file['name'] ?? '' ) );
		if ( '' !== $why ) {
			$user = wp_get_current_user();
			/* translators: 1: file, 2: reason */
			keel_security_log( 'upload_refused', sprintf( __( 'Upload of %1$s refused: %2$s', 'keel-speed-security' ), sanitize_file_name( (string) $file['name'] ), $why ), $user->exists() ? $user->user_login : '' );
			/* translators: %s: reason */
			$file['error'] = sprintf( __( 'Keel refused this file: %s', 'keel-speed-security' ), $why );
		}
		return $file;
	}
);

// Daily quick check.

/**
 * Check files changed in the last two days, and PHP files in uploads.
 *
 * @return array Result.
 */
function keel_quick_scan() {
	$result = array( 'time' => time(), 'files' => 0, 'found' => array() );
	if ( ! function_exists( 'keel_fscan_match' ) || ! keel_fscan_ready() ) {
		return $result;
	}
	$since   = time() - 2 * DAY_IN_SECONDS;
	$uploads = wp_normalize_path( (string) wp_get_upload_dir()['basedir'] );
	$roots   = array_unique( array( wp_normalize_path( WP_CONTENT_DIR ), wp_normalize_path( ABSPATH ) ) );
	$budget  = microtime( true ) + 20;
	foreach ( $roots as $root ) {
		$deep = $root !== wp_normalize_path( ABSPATH ); // The root folder: only its own files (wp-content is walked separately).
		try {
			$iter = $deep
				? new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD )
				: new FilesystemIterator( $root, FilesystemIterator::SKIP_DOTS );
		} catch ( Exception $e ) {
			continue;
		}
		foreach ( $iter as $info ) {
			if ( microtime( true ) > $budget || $result['files'] >= 3000 ) {
				break 2;
			}
			if ( ! $info->isFile() ) {
				continue;
			}
			$path = wp_normalize_path( $info->getPathname() );
			if ( false !== strpos( $path, '/keel-scan' ) || false !== strpos( $path, '/cache/' ) ) {
				continue;
			}
			$kind     = keel_fscan_kind( $info->getFilename() );
			$in_media = 0 === strpos( $path, $uploads . '/' );
			if ( '' === $kind || ( $info->getMTime() < $since && ! ( $in_media && 'php' === $kind ) ) || $info->getSize() > 3 * MB_IN_BYTES ) {
				continue;
			}
			$result['files']++;
			// Keel's own files hold the patterns; compare them with the shipped checksums instead.
			$where = keel_fscan_where( keel_fscan_rel( $path ) );
			if ( keel_fscan_is_keel( $where ) ) {
				$manifest = keel_fscan_manifest( $where );
				$shipped  = null !== $manifest ? ( $manifest[ $where['sub'] ] ?? null ) : null;
				if ( null === $manifest || 'checksums.json' === $where['sub'] || ( null !== $shipped && hash_file( 'sha256', $path ) === $shipped ) ) {
					continue;
				}
				if ( null !== $shipped || 'php' === $kind ) {
					$result['found'][] = array( 'rel' => keel_fscan_rel( $path ), 'title' => __( 'Keel file that differs from the released version', 'keel-speed-security' ) );
				}
				continue;
			}
			$hits = keel_fscan_match( (string) keel_read_file( $path ), $kind );
			$hits = array_filter( $hits, function ( $h ) { return in_array( $h['severity'], array( 'critical', 'high' ), true ) && 'low' !== $h['confidence']; } );
			if ( $hits || ( $in_media && 'php' === $kind && 'index.php' !== $info->getFilename() ) ) {
				$first             = $hits ? reset( $hits ) : array( 'title' => __( 'PHP file in the media folder', 'keel-speed-security' ) );
				$result['found'][] = array( 'rel' => keel_fscan_rel( $path ), 'title' => $first['title'] );
			}
		}
	}
	$before = (array) get_option( 'keel_quick_scan', array() );
	update_option( 'keel_quick_scan', $result, false );
	$new = array_diff( wp_list_pluck( $result['found'], 'rel' ), wp_list_pluck( (array) ( $before['found'] ?? array() ), 'rel' ) );
	if ( $new ) {
		keel_warn(
			__( 'Suspicious recently changed files', 'keel-speed-security' ),
			__( "The daily quick check found files that look like malware:\n", 'keel-speed-security' ) . '- ' . implode( "\n- ", $new ) . "\n\n" . sprintf( /* translators: %s: address */ __( 'Run the full malware scan to see and clean them: %s', 'keel-speed-security' ), keel_admin_url( 'monitoring', 'malware' ) ),
			true
		);
	}
	return $result;
}

add_action( 'keel_quick_scan', 'keel_quick_scan' );
add_action(
	'init',
	function () {
		$want = (bool) keel_setting( 'quick_scan' );
		$next = wp_next_scheduled( 'keel_quick_scan' );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'keel_quick_scan' );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( 'keel_quick_scan' );
		}
	}
);

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_quick_scan_now'] = array( 'monitoring', 'scan', function () {
			$r = keel_quick_scan();
			return array( 'quick_scan_done', array( 'n' => count( $r['found'] ) ) );
		} );
		return $tools;
	}
);
add_filter(
	'keel_admin_notices',
	function ( $notices ) {
		/* translators: %s: count */
		return $notices + array( 'quick_scan_done' => array( 'ok', __( 'Quick check done: %s suspicious file(s).', 'keel-speed-security' ) ) );
	}
);
