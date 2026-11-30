<?php
/**
 * Threat scan.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_SCAN_CRON = 'keel_threat_scan';

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['keel_six_hours'] = array( 'interval' => 6 * HOUR_IN_SECONDS, 'display' => 'Every 6 hours (Keel threat scan)' );
		return $schedules;
	}
);

add_action(
	'init',
	function () {
		$want = keel_setting( 'scan_enabled' ) ? 'keel_six_hours' : '';
		$have = wp_get_schedule( KEEL_SCAN_CRON );
		if ( $want !== $have ) {
			wp_clear_scheduled_hook( KEEL_SCAN_CRON );
			if ( $want ) {
				wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, $want, KEEL_SCAN_CRON );
			}
		}
	}
);
add_action( KEEL_SCAN_CRON, 'keel_threat_scan' );

/**
 * Ask the vulnerability database (cached 6 hours).
 *
 * @param string $kind Core | plugin | theme.
 * @param string $slug Slug or version.
 * @return array|null Records, or null when unknown / unreachable.
 */
function keel_vuln_lookup( $kind, $slug ) {
	$key    = 'keel_vuln_' . md5( $kind . '|' . $slug );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached['records'];
	}
	$response = wp_remote_get( 'https://www.wpvulnerability.net/' . $kind . '/' . rawurlencode( $slug ) . '/', array( 'timeout' => 10 ) );
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}
	$data    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$records = is_array( $data['data']['vulnerability'] ?? null ) ? $data['data']['vulnerability'] : array();
	set_transient( $key, array( 'records' => $records ), 6 * HOUR_IN_SECONDS );
	return $records;
}

/**
 * Whether a version falls inside a record's range.
 *
 * @param string $version Installed version.
 * @param array  $operator Record operator.
 * @return bool
 */
function keel_vuln_affects( $version, $operator ) {
	$ops = array( 'lt' => '<', 'le' => '<=', 'gt' => '>', 'ge' => '>=', 'eq' => '==' );
	if ( ! empty( $operator['unfixed'] ) && '0' !== (string) $operator['unfixed'] && empty( $operator['max_version'] ) ) {
		return empty( $operator['min_version'] ) || version_compare( $version, (string) $operator['min_version'], $ops[ $operator['min_operator'] ?? 'ge' ] ?? '>=' );
	}
	if ( ! empty( $operator['max_version'] ) && ! version_compare( $version, (string) $operator['max_version'], $ops[ $operator['max_operator'] ?? 'lt' ] ?? '<' ) ) {
		return false;
	}
	if ( ! empty( $operator['min_version'] ) && ! version_compare( $version, (string) $operator['min_version'], $ops[ $operator['min_operator'] ?? 'ge' ] ?? '>=' ) ) {
		return false;
	}
	return ! empty( $operator['max_version'] ) || ! empty( $operator['min_version'] );
}

/**
 * Short form of a record.
 *
 * @param array $record Record.
 * @return array { title, fixed, link, severity }.
 */
function keel_vuln_summary( $record ) {
	$source = (array) ( $record['source'][0] ?? array() );
	$op     = (array) ( $record['operator'] ?? array() );
	$cvss   = $record['impact']['cvss'] ?? null;
	return array(
		'title'    => wp_strip_all_tags( (string) ( $source['name'] ?? $record['name'] ?? '' ) ),
		'fixed'    => in_array( $op['max_operator'] ?? '', array( 'lt' ), true ) ? (string) ( $op['max_version'] ?? '' ) : '',
		'link'     => esc_url_raw( (string) ( $source['link'] ?? '' ) ),
		'severity' => is_array( $cvss ) ? strtolower( (string) ( $cvss['severity'] ?? '' ) ) : '',
	);
}

/**
 * Run the scan now.
 *
 * @return array Results.
 */
function keel_threat_scan() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Long-running task.
	}
	$before  = (array) get_option( 'keel_threat_scan', array() );
	$results = array( 'time' => time(), 'items' => array(), 'checked' => 0, 'unreachable' => 0, 'safe' => array( 'status' => 'off' ) );

	// WordPress itself.
	$core    = get_bloginfo( 'version' );
	$records = keel_vuln_lookup( 'core', $core );
	$results['checked']++;
	if ( null === $records ) {
		$results['unreachable']++;
	}
	foreach ( (array) $records as $record ) {
		$results['items'][] = array( 'kind' => 'core', 'name' => 'WordPress', 'slug' => 'wordpress', 'version' => $core ) + keel_vuln_summary( $record );
	}

	// Plugins.
	foreach ( get_plugins() as $file => $data ) {
		$slug    = false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
		$records = keel_vuln_lookup( 'plugin', $slug );
		$results['checked']++;
		if ( null === $records ) {
			$results['unreachable']++;
			continue;
		}
		foreach ( $records as $record ) {
			if ( keel_vuln_affects( (string) $data['Version'], (array) ( $record['operator'] ?? array() ) ) ) {
				$results['items'][] = array( 'kind' => 'plugin', 'name' => (string) $data['Name'], 'slug' => $slug, 'version' => (string) $data['Version'], 'file' => $file ) + keel_vuln_summary( $record );
			}
		}
	}

	// Themes.
	foreach ( wp_get_themes() as $slug => $theme ) {
		$records = keel_vuln_lookup( 'theme', $slug );
		$results['checked']++;
		if ( null === $records ) {
			$results['unreachable']++;
			continue;
		}
		foreach ( $records as $record ) {
			if ( keel_vuln_affects( (string) $theme->get( 'Version' ), (array) ( $record['operator'] ?? array() ) ) ) {
				$results['items'][] = array( 'kind' => 'theme', 'name' => (string) $theme->get( 'Name' ), 'slug' => $slug, 'version' => (string) $theme->get( 'Version' ) ) + keel_vuln_summary( $record );
			}
		}
	}

	// Google Safe Browsing.
	$key = function_exists( 'keel_decrypt' ) ? keel_decrypt( (string) keel_setting( 'safe_browsing_key' ) ) : '';
	if ( $key ) {
		$response = wp_remote_post(
			'https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . rawurlencode( $key ),
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'client'     => array( 'clientId' => 'keel-wordpress', 'clientVersion' => KEEL_VERSION ),
						'threatInfo' => array(
							'threatTypes'      => array( 'MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE', 'POTENTIALLY_HARMFUL_APPLICATION' ),
							'platformTypes'    => array( 'ANY_PLATFORM' ),
							'threatEntryTypes' => array( 'URL' ),
							'threatEntries'    => array( array( 'url' => home_url( '/' ) ), array( 'url' => untrailingslashit( home_url() ) ) ),
						),
					)
				),
			)
		);
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_wp_error( $response ) || 200 !== $code ) {
			$results['safe'] = array( 'status' => 'error', 'message' => is_wp_error( $response ) ? $response->get_error_message() : (string) ( $body['error']['message'] ?? 'HTTP ' . $code ) );
		} else {
			$matches         = (array) ( $body['matches'] ?? array() );
			$results['safe'] = array( 'status' => $matches ? 'flagged' : 'clean', 'types' => array_values( array_unique( wp_list_pluck( $matches, 'threatType' ) ) ) );
		}
	}

	update_option( 'keel_threat_scan', $results, false );
	keel_threat_scan_alert( $before, $results );
	return $results;
}

/**
 * Email and alert the Hub about what is new since the last scan.
 *
 * @param array $before Previous results.
 * @param array $after New results.
 */
function keel_threat_scan_alert( $before, $after ) {
	$known = array();
	foreach ( (array) ( $before['items'] ?? array() ) as $item ) {
		$known[ $item['slug'] . '|' . $item['version'] . '|' . $item['title'] ] = true;
	}
	$new = array_values(
		array_filter(
			$after['items'],
			function ( $item ) use ( $known ) {
				return ! isset( $known[ $item['slug'] . '|' . $item['version'] . '|' . $item['title'] ] );
			}
		)
	);
	$flagged = 'flagged' === ( $after['safe']['status'] ?? '' ) && 'flagged' !== ( $before['safe']['status'] ?? '' );
	if ( ! $new && ! $flagged ) {
		return;
	}
	$lines = array();
	if ( $flagged ) {
		/* translators: %s: threat types */
		$lines[] = sprintf( __( 'GOOGLE BLOCKLIST: Google lists this site as dangerous (%s). Visitors see a red warning in Chrome. Run "Check my files" and clean the site, then ask Google for a review in Search Console.', 'keel-speed-security' ), implode( ', ', $after['safe']['types'] ) );
	}
	foreach ( $new as $item ) {
		/* translators: 1: name, 2: version, 3: problem, 4: fixed version */
		$lines[] = sprintf( __( '%1$s %2$s: %3$s', 'keel-speed-security' ), $item['name'], $item['version'], $item['title'] ) . ( $item['fixed'] ? ' ' . sprintf( /* translators: %s: version */ __( '(fixed in %s: update it)', 'keel-speed-security' ), $item['fixed'] ) : ' ' . __( '(no fix yet: consider switching it off)', 'keel-speed-security' ) );
	}
	if ( keel_setting( 'scan_notify' ) ) {
		wp_mail(
			function_exists( 'keel_admin_emails' ) ? keel_admin_emails() : array( get_option( 'admin_email' ) ),
			/* translators: %s: site name */
			sprintf( $flagged ? __( '[%s] URGENT: Google lists the site as dangerous', 'keel-speed-security' ) : __( '[%s] Security problems found in plugins or themes', 'keel-speed-security' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			implode( "\n\n", $lines ) . "\n\n" . keel_admin_url( 'monitoring', 'scan' )
		);
	}
	if ( function_exists( 'keel_telemetry_alert' ) ) {
		keel_telemetry_alert( $flagged ? 'google_blocklist' : 'vulnerability', $flagged ? 'critical' : 'warning', $flagged ? __( 'Google lists the site as dangerous', 'keel-speed-security' ) : sprintf( /* translators: %d: count */ _n( '%d new known vulnerability', '%d new known vulnerabilities', count( $new ), 'keel-speed-security' ), count( $new ) ), array( 'items' => $lines ) );
	}
	keel_security_log( 'scan_alert', implode( ' | ', array_slice( $lines, 0, 5 ) ) );
}

/**
 * Panel: Monitoring > Threat scan.
 */
function keel_panel_scan() {
	$scan  = (array) get_option( 'keel_threat_scan', array() );
	$items = (array) ( $scan['items'] ?? array() );
	$every = __( 'four times a day', 'keel-speed-security' );
	/* translators: 1: time ago, 2: count, 3: schedule */
	$text = empty( $scan['time'] ) ? __( 'Not scanned yet.', 'keel-speed-security' ) : sprintf( __( 'Last scan %1$s ago: WordPress, plugins and themes, %2$d checked. Runs %3$s.', 'keel-speed-security' ), human_time_diff( (int) $scan['time'] ), (int) ( $scan['checked'] ?? 0 ), $every );
	keel_admin_card_open( __( 'Known vulnerabilities', 'keel-speed-security' ), 'shield', $text, keel_admin_tool_button_html( 'keel_scan_now', __( 'Scan now', 'keel-speed-security' ), 'small primary', 'refresh' ) );
	if ( ! empty( $scan['unreachable'] ) ) {
		/* translators: %d: count */
		keel_admin_notice( 'warn', sprintf( _n( '%d item could not be checked (the database did not answer); it is tried again next time.', '%d items could not be checked (the database did not answer); they are tried again next time.', (int) $scan['unreachable'], 'keel-speed-security' ), (int) $scan['unreachable'] ) );
	}
	if ( empty( $scan['time'] ) ) {
		echo '<p class="st-empty">' . esc_html__( 'Press "Scan now" for the first check.', 'keel-speed-security' ) . '</p>';
	} elseif ( ! $items ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'No known vulnerabilities in WordPress, your plugins or themes.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
	} else {
		?>
		<div class="st-table-wrap">
			<table class="st-table">
				<thead><tr><th><?php esc_html_e( 'What', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Problem', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'What to do', 'keel-speed-security' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $items as $item ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $item['name'] ); ?></strong><br><span class="st-muted"><?php echo esc_html( ucfirst( $item['kind'] ) . ' ' . $item['version'] ); ?></span></td>
							<td><?php echo $item['link'] ? '<a href="' . esc_url( $item['link'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $item['title'] ) . '</a>' : esc_html( $item['title'] ); ?><?php echo wp_kses( $item['severity'] ? ' ' . keel_admin_pill( in_array( $item['severity'], array( 'critical', 'high' ), true ) ? 'bad' : 'warn', $item['severity'] ) : '', keel_allowed_html() ); ?></td>
							<td>
								<?php if ( $item['fixed'] ) : ?>
									<?php /* translators: %s: version */ echo esc_html( sprintf( __( 'Update to %s or newer', 'keel-speed-security' ), $item['fixed'] ) ); ?><br>
									<a class="st-btn st-btn--small" href="<?php echo esc_url( 'core' === $item['kind'] ? admin_url( 'update-core.php' ) : ( 'theme' === $item['kind'] ? admin_url( 'themes.php' ) : admin_url( 'plugins.php' ) ) ); ?>"><?php esc_html_e( 'Update', 'keel-speed-security' ); ?></a>
								<?php else : ?>
									<?php esc_html_e( 'No fix yet: switch it off or replace it until there is one.', 'keel-speed-security' ); ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
	keel_admin_card_close();

	$safe = (array) ( $scan['safe'] ?? array( 'status' => 'off' ) );
	$map  = array(
		'off'     => array( 'info', __( 'Add a Google Safe Browsing API key below to check whether Google lists the site as dangerous.', 'keel-speed-security' ) ),
		'clean'   => array( 'ok', __( 'Google does not list the site as dangerous.', 'keel-speed-security' ) ),
		/* translators: %s: threat types */
		'flagged' => array( 'bad', sprintf( __( 'Google lists the site as dangerous (%s). Visitors see a red warning in Chrome. Run "Check my files" and clean the site, then request a review in Google Search Console.', 'keel-speed-security' ), implode( ', ', (array) ( $safe['types'] ?? array() ) ) ) ),
		/* translators: %s: error */
		'error'   => array( 'warn', sprintf( __( 'Google could not be asked: %s', 'keel-speed-security' ), (string) ( $safe['message'] ?? '' ) ) ),
	);
	$state = $map[ $safe['status'] ] ?? $map['off'];
	keel_admin_card_open( __( 'Google blocklist', 'keel-speed-security' ), 'globe' );
	keel_admin_notice( $state[0], $state[1] );
	keel_admin_card_close();
}
