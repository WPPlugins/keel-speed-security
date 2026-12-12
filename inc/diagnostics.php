<?php
/**
 * Site tools > Diagnostics: scheduled tasks, database tables, PHP limits, connection tests,
 * a report to download for support, a test email; and the security news box on the dashboard.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bytes from a php.ini size like "256M".
 *
 * @param string $value Value.
 * @return int
 */
function keel_ini_bytes( $value ) {
	$value = trim( (string) $value );
	$num   = (float) $value;
	switch ( strtolower( substr( $value, -1 ) ) ) {
		case 'g':
			$num *= 1024;
			// Fall through.
		case 'm':
			$num *= 1024;
			// Fall through.
		case 'k':
			$num *= 1024;
	}
	return (int) $num;
}

/**
 * PHP and server facts: label => [ value, state, hint ].
 *
 * @return array
 */
function keel_diag_php() {
	global $wpdb;
	$memory = keel_ini_bytes( (string) ini_get( 'memory_limit' ) );
	$time   = (int) ini_get( 'max_execution_time' );
	$upload = wp_max_upload_size();
	$rows   = array(
		'PHP'                     => array( PHP_VERSION, version_compare( PHP_VERSION, '8.1', '>=' ) ? 'ok' : 'warn', __( 'PHP 8.1 or newer is faster and still gets security fixes.', 'keel-speed-security' ) ),
		'WordPress'               => array( get_bloginfo( 'version' ), 'ok', '' ),
		__( 'Database', 'keel-speed-security' )  => array( $wpdb->db_server_info(), 'ok', '' ),
		__( 'Web server', 'keel-speed-security' ) => array( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '?', 'ok', '' ),
		__( 'Memory limit', 'keel-speed-security' ) => array( size_format( $memory ), -1 === $memory || $memory >= 128 * MB_IN_BYTES ? 'ok' : 'warn', __( 'At least 128 MB is recommended; scans and backups need room.', 'keel-speed-security' ) ),
		__( 'Longest run time', 'keel-speed-security' ) => array( $time ? $time . ' s' : __( 'no limit', 'keel-speed-security' ), ! $time || $time >= 30 ? 'ok' : 'warn', __( 'Under 30 seconds can cut long tasks short.', 'keel-speed-security' ) ),
		__( 'Largest upload', 'keel-speed-security' ) => array( size_format( $upload ), $upload >= 8 * MB_IN_BYTES ? 'ok' : 'warn', '' ),
		'OpenSSL'                 => array( defined( 'OPENSSL_VERSION_TEXT' ) ? OPENSSL_VERSION_TEXT : __( 'missing', 'keel-speed-security' ), extension_loaded( 'openssl' ) ? 'ok' : 'bad', __( 'Needed for passkeys, secure connections and encrypted settings.', 'keel-speed-security' ) ),
		'cURL'                    => array( function_exists( 'curl_version' ) ? curl_version()['version'] : __( 'missing', 'keel-speed-security' ), function_exists( 'curl_version' ) ? 'ok' : 'warn', '' ),
		__( 'Image library', 'keel-speed-security' ) => array( extension_loaded( 'imagick' ) ? 'Imagick' : ( extension_loaded( 'gd' ) ? 'GD' : __( 'none', 'keel-speed-security' ) ), extension_loaded( 'imagick' ) || extension_loaded( 'gd' ) ? 'ok' : 'bad', __( 'Needed for WebP images and compression.', 'keel-speed-security' ) ),
		__( 'Object cache', 'keel-speed-security' ) => array( wp_using_ext_object_cache() ? __( 'persistent', 'keel-speed-security' ) : __( 'off', 'keel-speed-security' ), 'ok', '' ),
		__( 'Site time zone', 'keel-speed-security' ) => array( wp_timezone_string() . ' (' . wp_date( 'H:i' ) . ')', 'ok', '' ),
		'WP_DEBUG'                => array( defined( 'WP_DEBUG' ) && WP_DEBUG ? __( 'on', 'keel-speed-security' ) : __( 'off', 'keel-speed-security' ), defined( 'WP_DEBUG' ) && WP_DEBUG ? 'warn' : 'ok', __( 'Switch it off on a live site: errors can show private paths to visitors.', 'keel-speed-security' ) ),
		'DISABLE_WP_CRON'         => array( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? __( 'yes (a real cron job must call wp-cron.php)', 'keel-speed-security' ) : __( 'no', 'keel-speed-security' ), 'ok', '' ),
	);
	return $rows;
}

/**
 * Scheduled tasks.
 *
 * @return array[] { hook, next, schedule, keel, late }
 */
function keel_diag_cron() {
	$out = array();
	foreach ( (array) _get_cron_array() as $time => $hooks ) {
		foreach ( (array) $hooks as $hook => $events ) {
			foreach ( (array) $events as $event ) {
				$out[] = array(
					'hook'     => (string) $hook,
					'next'     => (int) $time,
					'schedule' => (string) ( $event['schedule'] ?? '' ),
					'keel-speed-security'     => 0 === strpos( (string) $hook, 'keel_' ),
					'late'     => (int) $time < time() - 15 * MINUTE_IN_SECONDS,
				);
			}
		}
	}
	return $out;
}

/**
 * Keel's and WordPress's tables with their size.
 *
 * @return array[]
 */
function keel_diag_tables() {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS name, TABLE_ROWS AS row_count, (DATA_LENGTH + INDEX_LENGTH) AS bytes, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s ORDER BY bytes DESC', DB_NAME, $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$keel = array( 'log', 'bans', '404', 'mail', 'traffic' );
	$have = wp_list_pluck( (array) $rows, 'name' );
	foreach ( $keel as $t ) {
		if ( ! in_array( keel_table( $t ), $have, true ) ) {
			$rows[] = array( 'name' => keel_table( $t ), 'row_count' => null, 'bytes' => 0, 'engine' => '', 'missing' => true );
		}
	}
	return (array) $rows;
}

/**
 * Connection tests: label => [ url, ok ].
 *
 * @return array
 */
function keel_diag_connect() {
	$tests = array(
		__( 'The site itself (loopback, needed for scans and scheduled tasks)', 'keel-speed-security' ) => home_url( '/wp-cron.php' ),
		__( 'wordpress.org (updates, file checks)', 'keel-speed-security' ) => 'https://api.wordpress.org/core/version-check/1.7/',
		__( 'Vulnerability database (wpvulnerability.net)', 'keel-speed-security' ) => 'https://www.wpvulnerability.net/',
		__( 'Owner lookup (rdap.org)', 'keel-speed-security' ) => 'https://rdap.org/',
		__( 'Keel (keelwp.com)', 'keel-speed-security' ) => 'https://keelwp.com/',
	);
	$out = array();
	foreach ( $tests as $label => $url ) {
		$start    = microtime( true );
		$response = wp_remote_head( $url, array( 'timeout' => 8, 'redirection' => 3, 'sslverify' => 0 !== strpos( $url, home_url() ) ) );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$out[]    = array(
			'label' => $label,
			'url'   => $url,
			'ok'    => $code > 0 && $code < 400 || ( 405 === $code ),
			'info'  => ( is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code . ' · ' . round( ( microtime( true ) - $start ) * 1000 ) . ' ms' )
				. ( in_array( $code, array( 401, 403 ), true ) ? ' · ' . __( 'refused: a firewall (Keel, the host or a CDN) blocks the server. Check that the server address is not banned in Firewall > Blocked IPs.', 'keel-speed-security' ) : '' ),
		);
	}
	return $out;
}

/**
 * Plain-text report for support.
 *
 * @return string
 */
function keel_diag_report() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$lines   = array( 'Keel diagnostics ' . wp_date( 'Y-m-d H:i' ), 'Site: ' . home_url( '/' ), 'Keel ' . KEEL_VERSION . ' (' . keel_edition() . ')', '' );
	$lines[] = '== Server';
	foreach ( keel_diag_php() as $label => $row ) {
		$lines[] = $label . ': ' . $row[0] . ( 'ok' !== $row[1] ? '  [' . $row[1] . ']' : '' );
	}
	$lines[] = '';
	$lines[] = '== Active plugins';
	$active  = (array) get_option( 'active_plugins', array() );
	foreach ( get_plugins() as $file => $data ) {
		if ( in_array( $file, $active, true ) ) {
			$lines[] = $data['Name'] . ' ' . $data['Version'];
		}
	}
	$theme   = wp_get_theme();
	$lines[] = '';
	$lines[] = '== Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' );
	$lines[] = '';
	$lines[] = '== Scheduled tasks (Keel)';
	foreach ( keel_diag_cron() as $c ) {
		if ( $c['keel-speed-security'] ) {
			$lines[] = $c['hook'] . ' · ' . ( $c['schedule'] ? $c['schedule'] : 'once' ) . ' · ' . wp_date( 'Y-m-d H:i', $c['next'] ) . ( $c['late'] ? ' [late]' : '' );
		}
	}
	$lines[] = '';
	$lines[] = '== Tables';
	foreach ( keel_diag_tables() as $t ) {
		$lines[] = $t['name'] . ': ' . ( ! empty( $t['missing'] ) ? 'MISSING' : number_format( (int) $t['row_count'] ) . ' rows, ' . size_format( (int) $t['bytes'] ) );
	}
	$lines[] = '';
	$lines[] = '== Settings changed from the defaults';
	$defaults = keel_settings_defaults();
	foreach ( keel_settings_fields() as $key => $field ) {
		if ( 'secret' === $field['type'] ) {
			continue;
		}
		$value = keel_setting( $key );
		if ( isset( $defaults[ $key ] ) && $value != $defaults[ $key ] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- "1" and 1 are the same setting.
			$text    = is_array( $value ) ? implode( ',', array_map( 'strval', $value ) ) : (string) $value;
			$private = 'email' === $field['type'] || false !== strpos( $text, '@' ) || in_array( $key, array( 'ip_whitelist', 'report_recipients' ), true );
			$lines[] = $key . ' = ' . ( $private ? '(hidden)' : mb_substr( str_replace( "\n", ' | ', $text ), 0, 120 ) );
		}
	}
	return implode( "\n", $lines ) . "\n";
}

/**
 * Site tools > Diagnostics.
 */
function keel_panel_diagnostics() {
	$state_pill = function ( $state ) {
		return '<span class="st-pill st-pill--' . esc_attr( $state ) . '">' . esc_html( 'ok' === $state ? __( 'OK', 'keel-speed-security' ) : ( 'bad' === $state ? __( 'Problem', 'keel-speed-security' ) : __( 'Check', 'keel-speed-security' ) ) ) . '</span>';
	};

	$actions = keel_admin_tool_button_html( 'keel_diag_download', __( 'Download report', 'keel-speed-security' ), 'small primary', 'file-text' )
		. ' ' . keel_admin_tool_button_html( 'keel_diag_email', __( 'Send test email', 'keel-speed-security' ), 'small', 'mail' );
	keel_admin_card_open( __( 'Server and PHP', 'keel-speed-security' ), 'server', __( 'The report holds these facts, your plugins, Keel tasks and changed settings (no passwords, keys or email addresses), for support.', 'keel-speed-security' ), $actions );
	echo '<div class="st-table-wrap"><table class="st-table"><tbody>';
	foreach ( keel_diag_php() as $label => $row ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $row[0] ) . ( 'ok' !== $row[1] && $row[2] ? '<br><small class="st-muted">' . esc_html( $row[2] ) . '</small>' : '' ) . '</td><td class="num">' . $state_pill( $row[1] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $state_pill.
	}
	echo '</tbody></table></div>';
	keel_admin_card_close();

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$run = ! empty( $_GET['connect'] );
	keel_admin_card_open( __( 'Connections', 'keel-speed-security' ), 'globe', __( 'Whether the site can reach the services Keel uses.', 'keel-speed-security' ), '<a class="st-btn st-btn--small" href="' . esc_url( add_query_arg( 'connect', 1, keel_admin_url( 'tools', 'diagnostics' ) ) ) . '">' . esc_html__( 'Test now', 'keel-speed-security' ) . '</a>' );
	if ( $run ) {
		echo '<ul class="st-list">';
		foreach ( keel_diag_connect() as $test ) {
			echo '<li>' . $state_pill( $test['ok'] ? 'ok' : 'bad' ) . ' ' . esc_html( $test['label'] ) . ' <small class="st-muted">' . esc_html( $test['info'] ) . '</small></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $state_pill.
		}
		echo '</ul>';
	} else {
		echo '<p class="st-muted">' . esc_html__( 'Press "Test now" (takes a few seconds).', 'keel-speed-security' ) . '</p>';
	}
	keel_admin_card_close();

	$cron = keel_diag_cron();
	$late = count( array_filter( $cron, function ( $c ) { return $c['late']; } ) );
	/* translators: 1: count, 2: late count */
	keel_admin_card_open( __( 'Scheduled tasks', 'keel-speed-security' ), 'clock', sprintf( __( '%1$d tasks, %2$d late. Tasks run when someone visits the site, or from a server cron job.', 'keel-speed-security' ), count( $cron ), $late ) );
	if ( $late > 3 ) {
		keel_admin_notice( 'warn', __( 'Several tasks are late. Scheduled tasks may not run on this site: ask your host to call wp-cron.php every 5 minutes, or check that the site can reach itself (Connections above).', 'keel-speed-security' ) );
	}
	echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'Task', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Repeats', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Next run', 'keel-speed-security' ) . '</th></tr></thead><tbody>';
	usort( $cron, function ( $a, $b ) { return array( $b['keel-speed-security'], $a['next'] ) <=> array( $a['keel-speed-security'], $b['next'] ); } );
	$schedules = wp_get_schedules();
	foreach ( $cron as $c ) {
		$when = $c['next'] <= time() ? sprintf( /* translators: %s: time */ __( '%s ago (waiting)', 'keel-speed-security' ), human_time_diff( $c['next'] ) ) : sprintf( /* translators: %s: time */ __( 'in %s', 'keel-speed-security' ), human_time_diff( $c['next'] ) );
		echo '<tr><td><code>' . esc_html( $c['hook'] ) . '</code>' . ( $c['keel-speed-security'] ? ' <span class="st-pill st-pill--info">Keel</span>' : '' ) . '</td><td>' . esc_html( $c['schedule'] ? ( $schedules[ $c['schedule'] ]['display'] ?? $c['schedule'] ) : __( 'once', 'keel-speed-security' ) ) . '</td><td>' . ( $c['late'] ? '<span class="st-pill st-pill--warn">' . esc_html__( 'late', 'keel-speed-security' ) . '</span> ' : '' ) . esc_html( $when ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
	keel_admin_card_close();

	$tables = keel_diag_tables();
	keel_admin_card_open( __( 'Database tables', 'keel-speed-security' ), 'database', __( 'Tables of this site, largest first. Rows are estimates for large tables.', 'keel-speed-security' ) );
	echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'Table', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Rows', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Size', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Engine', 'keel-speed-security' ) . '</th></tr></thead><tbody>';
	foreach ( $tables as $t ) {
		$keel = 0 === strpos( $t['name'], keel_table( '' ) );
		echo '<tr><td><code>' . esc_html( $t['name'] ) . '</code>' . ( $keel ? ' <span class="st-pill st-pill--info">Keel</span>' : '' ) . '</td>';
		if ( ! empty( $t['missing'] ) ) {
			echo '<td colspan="3"><span class="st-pill st-pill--bad">' . esc_html__( 'Missing', 'keel-speed-security' ) . '</span> ' . esc_html__( 'Deactivate and activate Keel to create it.', 'keel-speed-security' ) . '</td></tr>';
			continue;
		}
		echo '<td class="num">' . esc_html( number_format_i18n( (int) $t['row_count'] ) ) . '</td><td class="num">' . esc_html( size_format( (int) $t['bytes'] ) ) . '</td><td>' . esc_html( $t['engine'] ) . ( 'MyISAM' === $t['engine'] ? ' <small class="st-muted">' . esc_html__( '(old type; InnoDB is safer)', 'keel-speed-security' ) . '</small>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
	keel_admin_card_close();
}

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_diag_download'] = array( 'tools', 'diagnostics', function () {
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="keel-diagnostics-' . sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'Ymd' ) . '.txt"' );
			echo keel_diag_report(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text download.
			exit;
		} );
		$tools['keel_diag_email']    = array( 'tools', 'diagnostics', function () {
			$user = wp_get_current_user();
			$sent = keel_mail(
				$user->user_email,
				/* translators: %s: site name */
				sprintf( __( 'Test email from %s', 'keel-speed-security' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				__( 'If you can read this, the site can send email: alerts, login codes and password resets will arrive.', 'keel-speed-security' )
			);
			return $sent ? 'mail_ok' : 'mail_fail';
		} );
		return $tools;
	}
);

// Security news on the dashboard.

/**
 * Latest posts from the Keel blog (cached 12 hours).
 *
 * @return array[] { title, link, date }
 */
function keel_news_items() {
	$cached = get_transient( 'keel_news_feed' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$items    = array();
	$response = wp_remote_get( 'https://keelwp.com/feed/', array( 'timeout' => 6 ) );
	$body     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	if ( '' !== $body && function_exists( 'simplexml_load_string' ) ) {
		$prev = libxml_use_internal_errors( true );
		$xml  = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		libxml_use_internal_errors( $prev );
		if ( $xml && isset( $xml->channel->item ) ) {
			foreach ( $xml->channel->item as $item ) {
				$link = esc_url_raw( (string) $item->link );
				if ( 0 !== strpos( $link, 'https://keelwp.com/' ) ) {
					continue;
				}
				$items[] = array( 'title' => wp_strip_all_tags( (string) $item->title ), 'link' => $link, 'date' => strtotime( (string) $item->pubDate ) );
				if ( count( $items ) >= 5 ) {
					break;
				}
			}
		}
	}
	set_transient( 'keel_news_feed', $items, $items ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $items;
}

add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! keel_setting( 'news_widget' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'keel_news',
			__( 'WordPress security news (Keel)', 'keel-speed-security' ),
			function () {
				$items = keel_news_items();
				if ( ! $items ) {
					echo '<p>' . esc_html__( 'No news right now.', 'keel-speed-security' ) . '</p>';
					return;
				}
				echo '<ul>';
				foreach ( $items as $item ) {
					echo '<li style="margin-bottom:8px"><a href="' . esc_url( $item['link'] ) . '" target="_blank" rel="noopener">' . esc_html( $item['title'] ) . '</a>' . ( $item['date'] ? ' <span style="color:#646970">' . esc_html( wp_date( get_option( 'date_format' ), $item['date'] ) ) . '</span>' : '' ) . '</li>';
				}
				echo '</ul><p style="margin:0"><a href="' . esc_url( keel_admin_url( 'tools', 'diagnostics' ) ) . '">' . esc_html__( 'Turn this box off', 'keel-speed-security' ) . '</a></p>';
			}
		);
	}
);
