<?php
/**
 * Live traffic: one row per page view (people, crawlers, bots, refused requests),
 * with filters, grouping by address and an owner lookup (RDAP) that can block the network.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_TRAFFIC_MAX = 50000;

// Count refused requests for the surge alert, and record the visit.
add_action(
	'shutdown',
	function () {
		$reason = (string) ( $GLOBALS['keel_block_reason'] ?? '' );
		if ( '' !== $reason && keel_setting( 'surge_alert' ) ) {
			update_option( 'keel_surge_refused', (int) get_option( 'keel_surge_refused', 0 ) + 1, false );
		}
		if ( keel_setting( 'traffic_enabled' ) ) {
			keel_traffic_record( $reason );
		}
	},
	5
);

/**
 * Record the current request.
 *
 * @param string $reason Why it was refused ('' = served).
 */
function keel_traffic_record( $reason ) {
	if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) || ( wp_doing_ajax() && '' === $reason ) ) {
		return;
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- trimmed and sanitized below.
	if ( '' === $reason && preg_match( '#^/(wp-admin/(load-|admin-ajax)|wp-cron\.php|favicon\.ico)#', $uri ) ) {
		return;
	}
	$user_id = get_current_user_id();
	if ( $user_id && '' === $reason && keel_setting( 'traffic_skip_staff' ) && current_user_can( 'edit_posts' ) ) {
		return;
	}
	$agent  = function_exists( 'keel_request_agent' ) ? keel_request_agent() : '';
	$status = (int) http_response_code();
	if ( '' !== $reason ) {
		$kind = 'blocked';
		$who  = '';
	} else {
		$v    = keel_404_visitor( $agent );
		$kind = 'people' === $v[0] ? 'human' : ( 'search' === $v[0] ? 'crawler' : 'bot' );
		$who  = (string) $v[1];
		if ( 'crawler' === $kind && ! keel_is_search_crawler( keel_client_ip() ) ) {
			$kind = 'bot';
			$who  = __( 'Claims to be', 'keel-speed-security' ) . ' ' . $who;
		}
	}
	global $wpdb;
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		keel_table( 'traffic' ),
		array(
			'created' => time(),
			'ip'      => keel_client_ip(),
			'method'  => isset( $_SERVER['REQUEST_METHOD'] ) ? substr( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ), 0, 8 ) : 'get',
			'path'    => substr( esc_url_raw( $uri ), 0, 500 ),
			'status'  => $status ? $status : 200,
			'kind'    => $kind,
			'who'     => substr( $who, 0, 80 ),
			'user_id' => $user_id,
			'reason'  => substr( $reason, 0, 120 ),
			'referer' => isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 255 ) : '',
			'agent'   => $agent,
		)
	);
}

// Daily clean-up.
add_action(
	'keel_traffic_cleanup',
	function () {
		global $wpdb;
		$table = keel_table( 'traffic' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %d', $table, time() - max( 1, (int) keel_setting( 'traffic_days' ) ) * DAY_IN_SECONDS ) );
		$cut = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', $table, KEEL_TRAFFIC_MAX ) );
		if ( $cut ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', $table, $cut ) );
		}
		if ( ! keel_setting( 'traffic_enabled' ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %d', $table, time() - DAY_IN_SECONDS ) );
		}
		// phpcs:enable
	}
);
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'keel_traffic_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'keel_traffic_cleanup' );
		}
	}
);

// Owner lookup (RDAP).

/**
 * Who owns an address: network, organisation, country, abuse contact (cached a week).
 *
 * @param string $ip IP.
 * @return array|WP_Error
 */
function keel_ip_owner( $ip ) {
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return new WP_Error( 'keel_rdap', __( 'Not a valid address.', 'keel-speed-security' ) );
	}
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		return new WP_Error( 'keel_rdap', __( 'This is a private or local address; it has no public owner.', 'keel-speed-security' ) );
	}
	$key    = 'keel_rdap_' . md5( $ip );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$response = wp_remote_get( 'https://rdap.org/ip/' . rawurlencode( $ip ), array( 'timeout' => 12, 'headers' => array( 'Accept' => 'application/rdap+json' ) ) );
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return new WP_Error( 'keel_rdap', __( 'The owner lookup did not answer. Try again in a minute.', 'keel-speed-security' ) );
	}
	$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'keel_rdap', __( 'The owner lookup sent an unreadable answer.', 'keel-speed-security' ) );
	}
	$out = array(
		'ip'      => $ip,
		'name'    => (string) ( $data['name'] ?? '' ),
		'handle'  => (string) ( $data['handle'] ?? '' ),
		'country' => (string) ( $data['country'] ?? '' ),
		'start'   => (string) ( $data['startAddress'] ?? '' ),
		'end'     => (string) ( $data['endAddress'] ?? '' ),
		'cidr'    => array(),
		'org'     => '',
		'abuse'   => '',
		'host'    => function_exists( 'keel_ip_hostname' ) ? keel_ip_hostname( $ip ) : '',
	);
	foreach ( (array) ( $data['cidr0_cidrs'] ?? array() ) as $c ) {
		$prefix = $c['v4prefix'] ?? ( $c['v6prefix'] ?? '' );
		if ( '' !== $prefix && isset( $c['length'] ) ) {
			$out['cidr'][] = $prefix . '/' . (int) $c['length'];
		}
	}
	if ( ! $out['cidr'] && $out['start'] && $out['end'] && filter_var( $out['start'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		$range = ip2long( $out['end'] ) - ip2long( $out['start'] ) + 1;
		$bits  = 32 - (int) round( log( max( 1, $range ), 2 ) );
		if ( 1 << ( 32 - $bits ) === $range ) {
			$out['cidr'][] = $out['start'] . '/' . $bits;
		}
	}
	$walk = function ( $entities ) use ( &$walk, &$out ) {
		foreach ( (array) $entities as $e ) {
			$roles = (array) ( $e['roles'] ?? array() );
			$card  = (array) ( $e['vcardArray'][1] ?? array() );
			$fn    = '';
			$email = '';
			foreach ( $card as $prop ) {
				if ( 'fn' === ( $prop[0] ?? '' ) ) {
					$fn = (string) $prop[3];
				} elseif ( 'email' === ( $prop[0] ?? '' ) ) {
					$email = (string) $prop[3];
				}
			}
			if ( in_array( 'registrant', $roles, true ) && '' === $out['org'] && '' !== $fn ) {
				$out['org'] = $fn;
			}
			if ( in_array( 'abuse', $roles, true ) && '' === $out['abuse'] && '' !== $email ) {
				$out['abuse'] = $email;
			}
			if ( ! empty( $e['entities'] ) ) {
				$walk( $e['entities'] );
			}
		}
	};
	$walk( $data['entities'] ?? array() );
	set_transient( $key, $out, WEEK_IN_SECONDS );
	return $out;
}

/**
 * Lookup result as HTML, with block buttons.
 *
 * @param string $ip IP.
 */
function keel_ip_owner_html( $ip ) {
	$owner = keel_ip_owner( $ip );
	if ( is_wp_error( $owner ) ) {
		keel_admin_notice( 'warn', $owner->get_error_message() );
		return;
	}
	$rows = array(
		__( 'Address', 'keel-speed-security' )       => $owner['ip'] . ( $owner['host'] ? ' (' . $owner['host'] . ')' : '' ),
		__( 'Network', 'keel-speed-security' )       => trim( $owner['name'] . ' ' . ( $owner['handle'] ? '[' . $owner['handle'] . ']' : '' ) ),
		__( 'Owner', 'keel-speed-security' )         => $owner['org'],
		__( 'Country', 'keel-speed-security' )       => $owner['country'],
		__( 'Range', 'keel-speed-security' )         => $owner['cidr'] ? implode( ', ', $owner['cidr'] ) : trim( $owner['start'] . ' - ' . $owner['end'], ' -' ),
		__( 'Abuse contact', 'keel-speed-security' ) => $owner['abuse'],
	);
	echo '<table class="st-table"><tbody>';
	foreach ( $rows as $label => $value ) {
		if ( '' !== $value ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
	}
	echo '</tbody></table><p>';
	keel_admin_tool_button( 'keel_traffic_block_ip', __( 'Block this address', 'keel-speed-security' ), 'small', 'ban', array( 'ip' => $ip ) );
	foreach ( array_slice( $owner['cidr'], 0, 3 ) as $cidr ) {
		$size = (int) substr( $cidr, strpos( $cidr, '/' ) + 1 );
		$wide = false !== strpos( $cidr, ':' ) ? $size < 32 : $size < 16;
		if ( ! $wide ) {
			echo ' ';
			/* translators: %s: range */
			keel_admin_tool_button( 'keel_traffic_block_net', sprintf( __( 'Block the whole network %s', 'keel-speed-security' ), $cidr ), 'small danger', 'ban', array( 'cidr' => $cidr, 'ip' => $ip ), __( 'Every address of this network will be refused, also real visitors who use the same provider. Continue?', 'keel-speed-security' ) );
		}
	}
	echo '</p>';
}

// The panel.

/**
 * Firewall > Live traffic.
 */
function keel_panel_traffic() {
	global $wpdb;
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
	$kind   = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
	$ip     = isset( $_GET['ip'] ) ? sanitize_text_field( wp_unslash( $_GET['ip'] ) ) : '';
	$search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$group  = ! empty( $_GET['group'] );
	$lookup = isset( $_GET['lookup'] ) ? sanitize_text_field( wp_unslash( $_GET['lookup'] ) ) : '';
	$page   = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
	// phpcs:enable
	$base  = keel_admin_url( 'firewall', 'traffic' );
	$table = keel_table( 'traffic' );

	if ( '' !== $lookup ) {
		/* translators: %s: IP */
		keel_admin_card_open( sprintf( __( 'Who is %s?', 'keel-speed-security' ), $lookup ), 'search', __( 'From the public registry of address owners (RDAP).', 'keel-speed-security' ) );
		keel_ip_owner_html( $lookup );
		keel_admin_card_close();
	}

	if ( ! keel_setting( 'traffic_enabled' ) ) {
		keel_admin_notice( 'info', __( 'Recording is off. Switch on "Record every visit" below to see visits here.', 'keel-speed-security' ) );
	}

	$where = array( '1=1' );
	$args  = array( $table );
	if ( in_array( $kind, array( 'human', 'crawler', 'bot', 'blocked' ), true ) ) {
		$where[] = 'kind = %s';
		$args[]  = $kind;
	} elseif ( 'logged' === $kind ) {
		$where[] = 'user_id > 0';
	} elseif ( 'notfound' === $kind ) {
		$where[] = 'status = 404';
	}
	if ( '' !== $ip ) {
		$where[] = 'ip = %s';
		$args[]  = $ip;
	}
	if ( '' !== $search ) {
		$like    = '%' . $wpdb->esc_like( $search ) . '%';
		$where[] = '(path LIKE %s OR agent LIKE %s OR referer LIKE %s OR who LIKE %s)';
		array_push( $args, $like, $like, $like, $like );
	}
	$sql_where = implode( ' AND ', $where );
	$per       = 50;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $sql_where is built from fixed strings with placeholders.
	$counts = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, COUNT(*) AS n FROM %i WHERE created >= %d GROUP BY kind', $table, time() - DAY_IN_SECONDS ), OBJECT_K );
	if ( $group ) {
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT ip) FROM %i WHERE $sql_where", $args ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ip, COUNT(*) AS n, MAX(created) AS last, SUM(kind = 'blocked') AS blocked, SUM(status = 404) AS missing, MAX(who) AS who, MAX(agent) AS agent FROM %i WHERE $sql_where GROUP BY ip ORDER BY n DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ) );
	} else {
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $sql_where", $args ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE $sql_where ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ) );
	}
	// phpcs:enable

	$tabs = array(
		''         => __( 'All', 'keel-speed-security' ),
		'human'    => __( 'People', 'keel-speed-security' ),
		'crawler'  => __( 'Search engines', 'keel-speed-security' ),
		'bot'      => __( 'Other bots', 'keel-speed-security' ),
		'blocked'  => __( 'Refused', 'keel-speed-security' ),
		'notfound' => __( 'Not found (404)', 'keel-speed-security' ),
		'logged'   => __( 'Logged in', 'keel-speed-security' ),
	);
	$keep = array_filter( array( 'ip' => $ip, 'q' => $search, 'group' => $group ? 1 : '' ) );

	keel_admin_card_open( __( 'Live traffic', 'keel-speed-security' ), 'activity', __( 'Newest first. The page refreshes itself every 20 seconds while you watch the first page.', 'keel-speed-security' ) );
	echo '<div class="st-filter st-404__tabs">';
	foreach ( $tabs as $key => $label ) {
		$n = '' === $key ? array_sum( array_map( function ( $r ) { return (int) $r->n; }, $counts ) ) : ( isset( $counts[ $key ] ) ? (int) $counts[ $key ]->n : null );
		echo '<a class="st-chip' . ( $kind === $key ? ' is-active' : '' ) . '" href="' . esc_url( add_query_arg( array_merge( $keep, array( 'kind' => $key ) ), $base ) ) . '">' . esc_html( $label ) . ( null !== $n ? ' <span class="st-muted">' . (int) $n . '</span>' : '' ) . '</a>';
	}
	echo '</div>';
	?>
	<form method="get" class="st-traffic-filter" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0;">
		<?php
		foreach ( wp_parse_args( (string) wp_parse_url( $base, PHP_URL_QUERY ) ) as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		?>
		<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
		<input type="search" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Address, browser or referrer contains…', 'keel-speed-security' ); ?>" style="min-width:260px">
		<input type="text" name="ip" value="<?php echo esc_attr( $ip ); ?>" placeholder="<?php esc_attr_e( 'IP address', 'keel-speed-security' ); ?>" style="width:160px">
		<label><input type="checkbox" name="group" value="1" <?php checked( $group ); ?>> <?php esc_html_e( 'Group by IP', 'keel-speed-security' ); ?></label>
		<button class="st-btn st-btn--small" type="submit"><?php esc_html_e( 'Filter', 'keel-speed-security' ); ?></button>
		<?php if ( $keep || $kind ) : ?>
			<a class="st-btn st-btn--small" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Clear', 'keel-speed-security' ); ?></a>
		<?php endif; ?>
	</form>
	<?php
	if ( ! $rows ) {
		echo '<p class="st-muted">' . esc_html__( 'Nothing recorded for this filter.', 'keel-speed-security' ) . '</p>';
		keel_admin_card_close();
		return;
	}
	$who_link = function ( $row_ip ) use ( $base, $kind, $keep ) {
		return '<a href="' . esc_url( add_query_arg( array( 'ip' => $row_ip, 'kind' => $kind ), $base ) ) . '"><code>' . esc_html( $row_ip ) . '</code></a> <a class="st-muted" href="' . esc_url( add_query_arg( array_merge( $keep, array( 'kind' => $kind, 'lookup' => $row_ip ) ), $base ) ) . '">' . esc_html__( 'who?', 'keel-speed-security' ) . '</a>';
	};
	$pill = array( 'human' => 'ok', 'crawler' => 'info', 'bot' => 'warn', 'blocked' => 'bad' );
	if ( $group ) {
		echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'Address', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Requests', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Refused', 'keel-speed-security' ) . '</th><th class="num">404</th><th>' . esc_html__( 'Visitor', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Last', 'keel-speed-security' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . $who_link( $row->ip ) . '</td><td class="num">' . (int) $row->n . '</td><td class="num">' . (int) $row->blocked . '</td><td class="num">' . (int) $row->missing . '</td><td>' . esc_html( $row->who ? $row->who : keel_describe_user_agent( $row->agent ) ) . '</td><td>' . esc_html( human_time_diff( (int) $row->last ) ) . '</td><td class="num">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $who_link.
			keel_admin_tool_button( 'keel_traffic_block_ip', __( 'Block', 'keel-speed-security' ), 'small', '', array( 'ip' => $row->ip ) );
			echo '</td></tr>';
		}
	} else {
		echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'When', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Visitor', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Address', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Page', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Status', 'keel-speed-security' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$label = 'blocked' === $row->kind ? __( 'Refused', 'keel-speed-security' ) : ( $row->who ? $row->who : keel_describe_user_agent( $row->agent ) );
			$user  = $row->user_id ? get_userdata( (int) $row->user_id ) : false;
			echo '<tr><td title="' . esc_attr( wp_date( 'Y-m-d H:i:s', (int) $row->created ) ) . '">' . esc_html( human_time_diff( (int) $row->created ) ) . '</td>';
			echo '<td><span class="st-pill st-pill--' . esc_attr( $pill[ $row->kind ] ?? 'info' ) . '">' . esc_html( $label ) . '</span>' . ( $user ? ' <strong>' . esc_html( $user->user_login ) . '</strong>' : '' ) . ( $row->reason ? '<br><small class="st-muted">' . esc_html( $row->reason ) . '</small>' : '' ) . '</td>';
			echo '<td>' . $who_link( $row->ip ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $who_link.
			echo '<td><code title="' . esc_attr( $row->agent ) . '">' . esc_html( strtoupper( $row->method ) . ' ' . mb_strimwidth( rawurldecode( $row->path ), 0, 90, '…' ) ) . '</code>' . ( $row->referer ? '<br><small class="st-muted">' . esc_html__( 'from', 'keel-speed-security' ) . ' ' . esc_html( mb_strimwidth( $row->referer, 0, 80, '…' ) ) . '</small>' : '' ) . '</td>';
			echo '<td class="num">' . (int) $row->status . '</td></tr>';
		}
	}
	echo '</tbody></table></div>';
	$pages = (int) ceil( $total / $per );
	if ( $pages > 1 ) {
		echo '<p class="st-pager">';
		if ( $page > 1 ) {
			echo '<a class="st-btn st-btn--small" href="' . esc_url( add_query_arg( array_merge( $keep, array( 'kind' => $kind, 'paged' => $page - 1 ) ), $base ) ) . '">&larr; ' . esc_html__( 'Newer', 'keel-speed-security' ) . '</a> ';
		}
		/* translators: 1: page, 2: pages */
		echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'keel-speed-security' ), $page, $pages ) );
		if ( $page < $pages ) {
			echo ' <a class="st-btn st-btn--small" href="' . esc_url( add_query_arg( array_merge( $keep, array( 'kind' => $kind, 'paged' => $page + 1 ) ), $base ) ) . '">' . esc_html__( 'Older', 'keel-speed-security' ) . ' &rarr;</a>';
		}
		echo '</p>';
	}
	if ( 1 === $page && '' === $lookup && keel_setting( 'traffic_enabled' ) ) {
		echo '<script>setTimeout(function(){ if (!document.querySelector(".st-traffic-filter input:focus")) { location.reload(); } }, 20000);</script>';
	}
	keel_admin_card_close();
}

// Buttons.

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_traffic_block_ip']  = array( 'firewall', 'traffic', function ( $post ) {
			$ip = sanitize_text_field( $post['ip'] ?? '' );
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || $ip === keel_client_ip() ) {
				return 'traffic_block_bad';
			}
			keel_firewall_ban( $ip, 0, 'manual', 0, __( 'Blocked from Live traffic', 'keel-speed-security' ), true );
			return array( 'traffic_blocked', array( 'msg' => rawurlencode( $ip ) ) );
		} );
		$tools['keel_traffic_block_net'] = array( 'firewall', 'traffic', function ( $post ) {
			$cidr = sanitize_text_field( $post['cidr'] ?? '' );
			if ( ! preg_match( '#^[0-9a-f:.]+/\d{1,3}$#i', $cidr ) ) {
				return 'traffic_block_bad';
			}
			if ( keel_ip_in_range( keel_client_ip(), $cidr ) ) {
				return 'traffic_block_self';
			}
			$list = (string) keel_setting( 'ip_blacklist' );
			if ( false === strpos( $list, $cidr ) ) {
				keel_settings_apply( array( 'ip_blacklist' => trim( $list . "\n" . $cidr ) ) );
			}
			/* translators: %s: range */
			keel_security_log( 'blocked', sprintf( __( 'Network %s added to the block list', 'keel-speed-security' ), $cidr ) );
			return array( 'traffic_blocked', array( 'msg' => rawurlencode( $cidr ) ) );
		} );
		return $tools;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $notices ) {
		return $notices + array(
			'traffic_blocked'    => array( 'ok', __( 'Blocked: %m. Undo it in Firewall > Blocked IPs.', 'keel-speed-security' ) ),
			'traffic_block_bad'  => array( 'error', __( 'That address cannot be blocked (not valid, or it is your own).', 'keel-speed-security' ) ),
			'traffic_block_self' => array( 'error', __( 'Not blocked: your own address is in that network.', 'keel-speed-security' ) ),
		);
	}
);
