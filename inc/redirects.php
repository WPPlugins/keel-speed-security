<?php
/**
 * Redirects and the "page not found" log.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_REDIRECTS = 'keel_redirects';

/**
 * Normalise a path for matching: leading slash, no trailing slash, no host.
 *
 * @param string $path Path or URL.
 * @return string
 */
function keel_redirect_path( $path ) {
	$path = trim( (string) $path );
	if ( preg_match( '#^https?://#i', $path ) ) {
		$path = (string) wp_parse_url( $path, PHP_URL_PATH ) . ( wp_parse_url( $path, PHP_URL_QUERY ) ? '?' . wp_parse_url( $path, PHP_URL_QUERY ) : '' );
	}
	$path = '/' . ltrim( $path, '/' );
	return '/' === $path ? '/' : untrailingslashit( $path );
}

/**
 * All redirects.
 *
 * @return array[] Id => { from, to, code, hits, last }.
 */
function keel_redirects() {
	$redirects = get_option( KEEL_REDIRECTS, array() );
	return is_array( $redirects ) ? $redirects : array();
}

/**
 * Add or update a redirect.
 *
 * @param string $from Source path.
 * @param string $to Target path or URL.
 * @param int    $code 301 or 302.
 * @return true|WP_Error
 */
function keel_redirect_save( $from, $to, $code = 301 ) {
	$from = keel_redirect_path( $from );
	$to   = trim( (string) $to );

	if ( '/' === $from || '' === $to ) {
		return new WP_Error( 'invalid', __( 'Enter both an old address and a new one. The homepage itself cannot be redirected.', 'keel-speed-security' ) );
	}
	if ( ! preg_match( '#^https?://#i', $to ) ) {
		$to = keel_redirect_path( $to );
	}
	if ( keel_redirect_path( $to ) === $from ) {
		return new WP_Error( 'loop', __( 'A page cannot redirect to itself.', 'keel-speed-security' ) );
	}

	$redirects          = keel_redirects();
	$redirects[ $from ] = array(
		'from' => $from,
		'to'   => esc_url_raw( $to ) ?: $to,
		'code' => 302 === (int) $code ? 302 : 301,
		'hits' => (int) ( $redirects[ $from ]['hits'] ?? 0 ),
		'last' => (int) ( $redirects[ $from ]['last'] ?? 0 ),
	);
	update_option( KEEL_REDIRECTS, $redirects, true );

	// The missing page is handled now.
	global $wpdb;
	$wpdb->delete( keel_table( '404' ), array( 'path' => $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	do_action( 'keel_redirects_changed' );
	return true;
}

function keel_redirect_delete( $from ) {
	$redirects = keel_redirects();
	unset( $redirects[ keel_redirect_path( $from ) ] );
	update_option( KEEL_REDIRECTS, $redirects, true );
	do_action( 'keel_redirects_changed' );
}

/**
 * Find the redirect for a path (exact first, then "/prefix/*" wildcards).
 *
 * @param string $path Request path.
 * @return array|null
 */
function keel_redirect_match( $path ) {
	$redirects = keel_redirects();

	if ( isset( $redirects[ $path ] ) ) {
		return $redirects[ $path ];
	}

	foreach ( $redirects as $from => $redirect ) {
		if ( '*' !== substr( $from, -1 ) ) {
			continue;
		}
		// "/blog/*" matches "/blog" and "/blog/anything", but not "/blogger".
		$base = rtrim( substr( $from, 0, -1 ), '/' );
		if ( $path !== $base && 0 !== strpos( $path, $base . '/' ) ) {
			continue;
		}
		// Carry the rest of the path over when the target also ends in *.
		if ( '*' === substr( $redirect['to'], -1 ) ) {
			$rest           = substr( $path, strlen( $base ) );
			$redirect['to'] = rtrim( substr( $redirect['to'], 0, -1 ), '/' ) . $rest;
		}
		return $redirect;
	}

	return null;
}

if ( keel_setting( 'redirects_enabled' ) ) {
	add_action(
		'template_redirect',
		function () {
			if ( is_admin() || ! keel_redirects() ) {
				return;
			}

			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
			$path = keel_redirect_path( '' !== $base && 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path );

			$redirect = keel_redirect_match( rawurldecode( $path ) );
			if ( ! $redirect || ( ! empty( $redirect['only404'] ) && ! is_404() ) ) {
				return;
			}

			// Count the hit (cheap: only on redirects).
			$redirects = keel_redirects();
			if ( isset( $redirects[ $redirect['from'] ] ) ) {
				$redirects[ $redirect['from'] ]['hits']++;
				$redirects[ $redirect['from'] ]['last'] = time();
				update_option( KEEL_REDIRECTS, $redirects, true );
			}

			$to = preg_match( '#^https?://#i', $redirect['to'] ) ? $redirect['to'] : home_url( $redirect['to'] );
			wp_redirect( $to, (int) $redirect['code'], 'Keel' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admins may redirect to other sites.
			exit;
		},
		-10
	);
}

// 404 log.

/**
 * Who a visitor is, from the browser string.
 *
 * @param string $agent User agent.
 * @return array { 0: people|search|tools|bots, 1: readable name }.
 */
function keel_404_visitor( $agent ) {
	$agent = (string) $agent;
	$known = array(
		// Search engines: a missing page they visit is one they have a link to.
		'search' => array(
			'Googlebot-Image'        => 'Google Images',
			'Google-InspectionTool'  => 'Google Search Console test',
			'GoogleOther'            => 'Google (other crawler)',
			'Googlebot'              => 'Google',
			'bingbot'                => 'Bing',
			'Applebot'               => 'Apple (Siri, Spotlight)',
			'DuckDuckBot'            => 'DuckDuckGo',
			'YandexBot'              => 'Yandex',
			'Baiduspider'            => 'Baidu',
			'Slurp'                  => 'Yahoo',
			'PetalBot'               => 'Huawei Petal',
			'Qwantbot'               => 'Qwant',
			'SeznamBot'              => 'Seznam',
			'Yeti'                   => 'Naver',
		),
		// Test tools and services people use on purpose.
		'tools'  => array(
			'Chrome-Lighthouse'      => 'PageSpeed / Lighthouse test',
			'Privacy Preserving Prefetch Proxy' => 'Chrome prefetch (checks /.well-known/traffic-advice)',
			'KeelLinkCheck'          => 'Keel link check',
			'KeelSiteCheck'          => 'Keel site check',
			'Google-PageRenderer'    => 'Google page preview',
			'facebookexternalhit'    => 'Facebook link preview',
			'Twitterbot'             => 'X / Twitter link preview',
			'LinkedInBot'            => 'LinkedIn link preview',
			'Slackbot'               => 'Slack link preview',
			'WhatsApp'               => 'WhatsApp link preview',
			'TelegramBot'            => 'Telegram link preview',
			'Discordbot'             => 'Discord link preview',
			'UptimeRobot'            => 'UptimeRobot monitor',
			'Pingdom'                => 'Pingdom monitor',
			'MerchantSecurityScanner' => 'Stripe security scanner',
		),
		// Everything else that is not a person.
		'bots'   => array(
			'GPTBot'                 => 'OpenAI GPTBot (AI)',
			'OAI-SearchBot'          => 'OpenAI search (AI)',
			'ChatGPT-User'           => 'ChatGPT browsing (AI)',
			'ClaudeBot'              => 'Anthropic ClaudeBot (AI)',
			'PerplexityBot'          => 'Perplexity (AI)',
			'CCBot'                  => 'Common Crawl (AI data)',
			'Bytespider'             => 'ByteDance (AI)',
			'Amazonbot'              => 'Amazon',
			'meta-externalagent'     => 'Meta (AI)',
			'SemrushBot'             => 'Semrush (SEO tool)',
			'AhrefsBot'              => 'Ahrefs (SEO tool)',
			'MJ12bot'                => 'Majestic (SEO tool)',
			'DotBot'                 => 'Moz (SEO tool)',
			'DataForSeoBot'          => 'DataForSEO (SEO tool)',
			'BLEXBot'                => 'BLEXBot (SEO tool)',
			'Dataprovider'           => 'Dataprovider.com',
			'BuiltWith'              => 'BuiltWith',
			'python-requests'        => 'Python script',
			'curl/'                  => 'curl (command line)',
			'Wget'                   => 'wget (command line)',
			'Go-http-client'         => 'Go script',
			'okhttp'                 => 'Java / Android script',
			'node-fetch'             => 'Node.js script',
			'axios'                  => 'Node.js script',
			'HeadlessChrome'         => 'Headless Chrome (automated)',
		),
	);
	foreach ( $known as $kind => $names ) {
		foreach ( $names as $needle => $label ) {
			if ( false !== stripos( $agent, $needle ) ) {
				return array( $kind, $label );
			}
		}
	}
	if ( '' === trim( $agent ) || 'Mozilla/5.0' === trim( $agent ) || preg_match( '/bot\b|bot\/|crawl|spider|scan|fetch|http-?client|java\/|libwww|scrapy|php\/|ruby|perl|^mozilla\/5\.0 \(compatible; [^)]*\)$/i', $agent ) ) {
		if ( preg_match( '/compatible; ([^;\/)]+)/i', $agent, $m ) ) {
			return array( 'bots', trim( $m[1] ) );
		}
		return array( 'bots', '' === trim( $agent ) ? 'No browser name' : 'Unknown bot or script' );
	}
	// A normal browser: a person, or a bot pretending to be one.
	$browser = preg_match( '/Edg\//', $agent ) ? 'Edge' : ( preg_match( '/Firefox\//', $agent ) ? 'Firefox' : ( preg_match( '/Chrome\//', $agent ) ? 'Chrome' : ( preg_match( '/Safari\//', $agent ) ? 'Safari' : 'Browser' ) ) );
	$os      = preg_match( '/iPhone|iPad/', $agent ) ? 'iPhone/iPad' : ( preg_match( '/Android/', $agent ) ? 'Android' : ( preg_match( '/Windows/', $agent ) ? 'Windows' : ( preg_match( '/Mac OS X/', $agent ) ? 'Mac' : ( preg_match( '/Linux/', $agent ) ? 'Linux' : '' ) ) ) );
	// Real browsers always name themselves; a bare "Mozilla/5.0 (X11; Linux)" or "Name/1.0 (+https://...)" is a script.
	if ( 'Browser' === $browser ) {
		if ( preg_match( '/^([A-Za-z][\w.-]{2,40})\/[\d.]+/', $agent, $m ) && 'Mozilla' !== $m[1] ) {
			return array( 'bots', $m[1] );
		}
		return array( 'bots', $os ? sprintf( 'Fake browser on %s (no browser name)', $os ) : 'Unknown bot or script' );
	}
	return array( 'people', $os ? sprintf( '%s on %s', $browser, $os ) : $browser );
}

/**
 * Visitor types of a 404 row: label => { 0: visits, 1: last seen, 2: kind }.
 *
 * @param object $row 404 row.
 * @return array
 */
function keel_404_agents( $row ) {
	$agents = isset( $row->agents ) && $row->agents ? json_decode( (string) $row->agents, true ) : array();
	$agents = is_array( $agents ) ? $agents : array();
	if ( ! $agents && isset( $row->last_agent ) ) {
		// Rows from before visitor types were kept: only the last browser.
		$who                = keel_404_visitor( $row->last_agent );
		$agents[ $who[1] ] = array( (int) $row->hits, (int) $row->last_seen, $who[0] );
	}
	uasort(
		$agents,
		function ( $a, $b ) {
			return (int) $b[0] <=> (int) $a[0];
		}
	);
	return $agents;
}

if ( keel_setting( 'log_404' ) ) {
	add_action(
		'template_redirect',
		function () {
			if ( ! is_404() ) {
				return;
			}

			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$path = keel_redirect_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) );

			if ( strlen( $path ) > 200 || ( function_exists( 'keel_firewall_is_suspicious' ) && keel_firewall_is_suspicious( $path ) ) ) {
				return;
			}

			$referer = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 500 ) : '';
			$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
			$full    = substr( esc_url_raw( home_url( $uri ) ), 0, 500 );

			// Bots can request thousands of made-up addresses: trim now and then, not only daily.
			if ( 1 === wp_rand( 1, 200 ) && function_exists( 'keel_404_trim' ) ) {
				keel_404_trim();
			}

			// One row per address; repeated visits bump the counter and the list of pages they came from.
			global $wpdb;
			$table = keel_table( '404' );
			$now   = time();
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT referer, sources, last_seen, agents FROM %i WHERE path = %s', $table, $path ) );
			$sources = $row && function_exists( 'keel_404_sources' ) ? keel_404_sources( $row ) : array();
			$known   = $sources[ $referer ] ?? array( 0, 0 );
			$sources[ $referer ] = array( (int) $known[0] + 1, $now );
			if ( count( $sources ) > 20 ) {
				// Drop the least visited, oldest first, but keep the one just seen.
				uasort( $sources, function ( $a, $b ) { return ( (int) $b[0] <=> (int) $a[0] ) ?: ( (int) $b[1] <=> (int) $a[1] ); } );
				$keep = array_slice( $sources, 0, 20, true );
				if ( ! isset( $keep[ $referer ] ) ) {
					array_pop( $keep );
					$keep[ $referer ] = $sources[ $referer ];
				}
				$sources = $keep;
			}
			// Same for who visited: at most 10 visitor types.
			$who    = keel_404_visitor( $agent );
			$agents = $row && ! empty( $row->agents ) ? (array) json_decode( (string) $row->agents, true ) : array();
			$seen   = $agents[ $who[1] ] ?? array( 0, 0, $who[0] );
			$agents[ $who[1] ] = array( (int) $seen[0] + 1, $now, $who[0] );
			if ( count( $agents ) > 10 ) {
				uasort( $agents, function ( $a, $b ) { return ( (int) $b[0] <=> (int) $a[0] ) ?: ( (int) $b[1] <=> (int) $a[1] ); } );
				$last   = $agents[ $who[1] ];
				$agents = array_slice( $agents, 0, 9, true );
				$agents[ $who[1] ] = $last;
			}
			$wpdb->query(
				$wpdb->prepare( "INSERT INTO %i (path, hits, last_seen, first_seen, referer, sources, last_url, last_agent, agents) VALUES (%s, 1, %d, %d, %s, %s, %s, %s, %s)
					ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referer = IF(VALUES(referer) = '', referer, VALUES(referer)), sources = VALUES(sources), last_url = VALUES(last_url), last_agent = VALUES(last_agent), agents = VALUES(agents)", $table, $path, $now, $now, substr( $referer, 0, 255 ), (string) wp_json_encode( $sources, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $full, $agent, (string) wp_json_encode( $agents, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) )
			);
			// phpcs:enable
		},
		5
	);
}

/**
 * Path of a URL relative to the site (without a subfolder install's base).
 *
 * @param string $url URL.
 * @return string
 */
function keel_relative_path( $url ) {
	$base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( '' !== $base && 0 === strpos( $path, $base ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	return keel_redirect_path( $path );
}


// A published page moved to the trash: offer a redirect for its address.
if ( keel_setting( 'redirects_enabled' ) ) {
	add_action(
		'wp_trash_post',
		function ( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$from = keel_relative_path( get_permalink( $post ) );
			if ( '/' === $from || keel_redirect_match( $from ) ) {
				return;
			}
			// A sensible place to send people: the parent page, the first category, or the home page.
			$to = '/';
			if ( $post->post_parent && 'publish' === get_post_status( $post->post_parent ) ) {
				$to = keel_relative_path( get_permalink( $post->post_parent ) );
			} else {
				$cats = 'post' === $post->post_type ? get_the_category( $post_id ) : array();
				$link = $cats ? get_category_link( $cats[0] ) : '';
				$to   = $link ? keel_relative_path( $link ) : '/';
			}
			$list          = (array) get_transient( 'keel_trashed_' . get_current_user_id() );
			$list[ $from ] = array( wp_strip_all_tags( get_the_title( $post ) ), $to, (int) $post_id );
			set_transient( 'keel_trashed_' . get_current_user_id(), array_slice( $list, -10, null, true ), DAY_IN_SECONDS );
		}
	);

	// Back from the trash: a redirect from its own address would hide it.
	add_action(
		'untrashed_post',
		function ( $post_id ) {
			$key  = 'keel_trashed_' . get_current_user_id();
			$list = (array) get_transient( $key );
			foreach ( $list as $from => $item ) {
				if ( (int) ( $item[2] ?? 0 ) === (int) $post_id ) {
					unset( $list[ $from ] );
					if ( isset( keel_redirects()[ $from ] ) ) {
						keel_redirect_delete( $from );
						/* translators: %s: address */
						keel_activity( __( 'Redirect removed', 'keel-speed-security' ), sprintf( __( '%s is back from the trash', 'keel-speed-security' ), $from ), 'content' );
					}
				}
			}
			set_transient( $key, $list, DAY_IN_SECONDS );
		}
	);

	add_action(
		'admin_notices',
		function () {
			$key  = 'keel_trashed_' . get_current_user_id();
			$list = array_filter( (array) get_transient( $key ) );
			if ( ! $list || ! current_user_can( 'manage_options' ) ) {
				return;
			}
			delete_transient( $key );
			foreach ( $list as $from => $item ) {
				if ( keel_redirect_match( $from ) || 'trash' !== get_post_status( (int) $item[2] ) ) {
					continue; // Handled or restored meanwhile.
				}
				$url = keel_admin_url( 'tools', 'redirects', array( 'from' => $from, 'to' => $item[1] ) );
				echo '<div class="notice notice-info is-dismissible"><p>';
				/* translators: 1: title, 2: address */
				echo esc_html( sprintf( __( '"%1$s" is in the trash, so %2$s now shows "page not found" to visitors and Google.', 'keel-speed-security' ), $item[0], $from ) );
				echo ' <a class="button button-small" href="' . esc_url( $url ) . '">';
				/* translators: %s: address */
				echo esc_html( sprintf( __( 'Redirect it to %s', 'keel-speed-security' ), $item[1] ) );
				echo '</a></p></div>';
			}
		}
	);
}

// Admin actions.

add_action(
	'admin_post_keel_redirect_add',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_redirect_add' );

		$result = keel_redirect_save(
			isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '',
			isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '',
			isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301
		);

		$args = is_wp_error( $result ) ? array( 'notice' => 'redirect_error', 'msg' => rawurlencode( $result->get_error_message() ) ) : array( 'notice' => 'redirect_saved' );
		wp_safe_redirect( keel_admin_url( 'tools', 'redirects', $args ) );
		exit;
	}
);

add_action(
	'admin_post_keel_redirect_delete',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_redirect_delete' );
		keel_redirect_delete( isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '' );
		wp_safe_redirect( keel_admin_url( 'tools', 'redirects', array( 'notice' => 'redirect_deleted' ) ) );
		exit;
	}
);

add_action(
	'admin_post_keel_404_delete',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_404_delete' );
		global $wpdb;
		$wpdb->delete( keel_table( '404' ), array( 'path' => isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$view = isset( $_POST['view'] ) ? sanitize_key( $_POST['view'] ) : '';
		wp_safe_redirect( keel_admin_url( 'tools', 'redirects', array_filter( array( 'notice' => '404_deleted', 'view' => $view ) ) ) . '#st-404' );
		exit;
	}
);

add_action(
	'admin_post_keel_404_clear',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_404_clear' );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', keel_table( '404' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_safe_redirect( keel_admin_url( 'tools', 'redirects', array( 'notice' => '404_cleared' ) ) );
		exit;
	}
);


// Chains and loops.

/**
 * A redirect target as a site path, or '' when it leaves the site.
 *
 * @param string $to Target.
 * @return string
 */
function keel_redirect_target_path( $to ) {
	if ( ! preg_match( '#^https?://#i', $to ) ) {
		return keel_redirect_path( $to );
	}
	$home  = wp_parse_url( home_url( '/' ) );
	$parts = wp_parse_url( $to );
	if ( empty( $parts['host'] ) || strtolower( preg_replace( '/^www\./', '', $parts['host'] ) ) !== strtolower( preg_replace( '/^www\./', '', $home['host'] ?? '' ) ) ) {
		return '';
	}
	$path = (string) ( $parts['path'] ?? '/' );
	$base = untrailingslashit( (string) ( $home['path'] ?? '' ) );
	if ( '' !== $base && 0 === strpos( $path, $base ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	return keel_redirect_path( $path );
}

/**
 * Redirects that pass through another redirect, or come back to themselves.
 *
 * @return array[] Each: from, steps (paths), final, loop.
 */
function keel_redirect_problems() {
	$out = array();
	foreach ( keel_redirects() as $from => $redirect ) {
		if ( '*' === substr( $from, -1 ) ) {
			continue;
		}
		$steps = array( $from );
		$to    = $redirect['to'];
		$loop  = false;
		for ( $i = 0; $i < 10; $i++ ) {
			$path = keel_redirect_target_path( $to );
			if ( '' === $path ) {
				break; // Leaves the site.
			}
			if ( in_array( $path, $steps, true ) ) {
				$loop    = true;
				$steps[] = $path;
				break;
			}
			$next = keel_redirect_match( $path );
			if ( ! $next ) {
				break;
			}
			$steps[] = $path;
			$to      = $next['to'];
		}
		if ( $loop || count( $steps ) > 1 ) {
			$out[] = array(
				'from'  => $from,
				'steps' => $steps,
				'final' => $loop ? '' : $to,
				'loop'  => $loop,
			);
		}
	}
	return $out;
}

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_redirect_fix_chains'] = array(
			'tools',
			'redirects',
			function () {
				$fixed     = 0;
				$redirects = keel_redirects();
				foreach ( keel_redirect_problems() as $p ) {
					if ( ! $p['loop'] && isset( $redirects[ $p['from'] ] ) ) {
						$redirects[ $p['from'] ]['to'] = $p['final'];
						++$fixed;
					}
				}
				update_option( KEEL_REDIRECTS, $redirects, true );
				return array( 'redirect_chains_fixed', array( 'msg' => $fixed ) );
			},
		);
		return $tools;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $texts ) {
		return $texts + array(
			/* translators: %m: count */
			'redirect_chains_fixed' => array( 'ok', __( 'Fixed: %m redirects now go straight to the final page.', 'keel-speed-security' ) ),
		);
	}
);

/**
 * Card in Redirects & 404s listing chains and loops.
 */
function keel_redirect_problems_card() {
	$problems = keel_redirect_problems();
	if ( ! $problems ) {
		return;
	}
	$chains = count( array_filter( $problems, function ( $p ) {
		return ! $p['loop'];
	} ) );
	keel_admin_card_open( __( 'Redirect chains and loops', 'keel-speed-security' ), 'alert', __( 'A chain sends visitors through several redirects before the page, which is slower and loses some ranking. A loop never reaches a page at all.', 'keel-speed-security' ) );
	echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'Problem', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Path', 'keel-speed-security' ) . '</th></tr></thead><tbody>';
	foreach ( $problems as $p ) {
		$path = array_map( 'esc_html', $p['steps'] );
		if ( ! $p['loop'] ) {
			$path[] = esc_html( $p['final'] );
		}
		echo '<tr><td>' . wp_kses( keel_admin_pill( $p['loop'] ? 'bad' : 'warn', $p['loop'] ? __( 'Loop', 'keel-speed-security' ) : __( 'Chain', 'keel-speed-security' ) ), keel_allowed_html() ) . '</td><td><code>' . implode( '</code> → <code>', $path ) . '</code></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</tbody></table></div>';
	if ( $chains ) {
		keel_admin_tool_button( 'keel_redirect_fix_chains', __( 'Point every chain straight at its final page', 'keel-speed-security' ), 'primary', 'wand' );
	}
	if ( count( $problems ) > $chains ) {
		echo '<p class="st-muted">' . esc_html__( 'Loops have to be fixed by hand: delete or change one of the redirects in the loop below.', 'keel-speed-security' ) . '</p>';
	}
	keel_admin_card_close();
}
