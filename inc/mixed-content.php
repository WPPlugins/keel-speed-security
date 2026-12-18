<?php
/**
 * Mixed content: http:// files on HTTPS pages. Rewrites them as pages go
 * out, finds them in the database and fixes the site's own links there.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * The site's host, with and without www.
 *
 * @return string[]
 */
function keel_mixed_hosts() {
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$bare = preg_replace( '/^www\./', '', $host );
	return array_unique( array( $host, $bare, 'www.' . $bare ) );
}

/**
 * Pattern for the site's own http:// address; group 1 is the slash style.
 *
 * @return string
 */
function keel_mixed_own_regex() {
	$bare = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	return '#http:(//|\\\\/\\\\/)((?:www\.)?' . preg_quote( $bare, '#' ) . ')(?![a-z0-9-]|\.[a-z0-9])#i';
}

/**
 * Change the site's own http:// addresses to https://.
 *
 * @param string $text Text.
 * @return string
 */
function keel_mixed_fix_own( $text ) {
	return (string) preg_replace( keel_mixed_own_regex(), 'https:$1$2', $text );
}

/**
 * Rewrite insecure addresses in a page.
 *
 * @param string $html Page.
 * @param bool   $external Also other sites' files.
 * @return string
 */
function keel_mixed_rewrite( $html, $external = false ) {
	// The site's own addresses, anywhere (also JSON-escaped ones in scripts).
	$html = keel_mixed_fix_own( $html );
	if ( ! $external ) {
		return $html;
	}
	// Other sites: only files the page loads, not links people click.
	$html = preg_replace_callback(
		'#<(img|script|iframe|source|video|audio|embed|track|input|link|form)\b[^>]*>#i',
		function ( $m ) {
			$tag = strtolower( $m[1] );
			if ( 'link' === $tag && ! preg_match( '#\srel\s*=\s*["\']?[^"\'>]*(stylesheet|preload|icon|modulepreload|manifest)#i', $m[0] ) ) {
				return $m[0];
			}
			$attrs = 'link' === $tag ? 'href' : ( 'form' === $tag ? 'action' : 'src|srcset|data-src|data-srcset|data-lazy-src|poster|data-mp-src' );
			return preg_replace_callback(
				'#(\s(?:' . $attrs . ')\s*=\s*["\']?)([^"\'>]*)#i',
				function ( $a ) {
					return $a[1] . preg_replace( '#(^|,\s*)http://#i', '$1https://', $a[2] );
				},
				$m[0]
			);
		},
		$html
	);
	return preg_replace( '#url\(\s*(["\']?)http://#i', 'url($1https://', $html );
}

add_action(
	'template_redirect',
	function () {
		if ( ! keel_setting( 'mixed_fix' ) || ! is_ssl() || is_admin() || is_feed() || wp_doing_ajax() || wp_is_json_request() ) {
			return;
		}
		add_filter(
			'wp_template_enhancement_output_buffer',
			function ( $html ) {
				return false === stripos( $html, 'http:' ) ? $html : keel_mixed_rewrite( $html, (bool) keel_setting( 'mixed_fix_external' ) );
			},
			5
		);
	},
	2000
);

// Ask browsers to load everything over HTTPS. With an enforced policy, it is part of that.
add_filter(
	'keel_security_header_lines',
	function ( $lines ) {
		if ( keel_setting( 'mixed_upgrade' ) && 0 === strpos( home_url(), 'https://' ) && 'enforce' !== keel_setting( 'csp_mode' ) ) {
			$lines[] = 'Content-Security-Policy: upgrade-insecure-requests';
		}
		return $lines;
	}
);

/**
 * Insecure file addresses in some HTML: own (fixable) and other sites'.
 *
 * @param string $html Content.
 * @return array { own: int, ext: string[] }
 */
function keel_mixed_find( $html ) {
	$out = array( 'own' => 0, 'ext' => array() );
	if ( false === stripos( $html, 'http://' ) ) {
		return $out;
	}
	$out['own'] = (int) preg_match_all( keel_mixed_own_regex(), $html );
	$hosts      = keel_mixed_hosts();
	preg_match_all( '#(?:\s(?:src|srcset|data-src|poster|action)\s*=\s*["\']?|<link\b[^>]*\shref\s*=\s*["\']?|url\(\s*["\']?)(http://[^\s"\'<>),]+)#i', $html, $m );
	$urls = $m[1];
	// Every entry of a srcset, not only the first.
	if ( preg_match_all( '#\ssrcset\s*=\s*["\']([^"\']+)#i', $html, $sets ) ) {
		foreach ( $sets[1] as $set ) {
			preg_match_all( '#(?:^|,)\s*(http://[^\s,]+)#i', $set, $more );
			$urls = array_merge( $urls, $more[1] );
		}
	}
	foreach ( array_unique( $urls ) as $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' !== $host && ! in_array( $host, $hosts, true ) ) {
			$out['ext'][] = $url;
		}
	}
	return $out;
}

add_action(
	'wp_ajax_keel_mixed_step',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		global $wpdb;
		$after = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
		$work  = $after ? (array) get_option( 'keel_mixed_work', array() ) : array( 'own' => array(), 'ext' => array(), 'checked' => 0 );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('revision','attachment','nav_menu_item') AND post_status IN ('publish','draft','private','future','pending') ORDER BY ID LIMIT 300", $after ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment','nav_menu_item') AND post_status IN ('publish','draft','private','future','pending')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			$found = keel_mixed_find( $row->post_content );
			if ( $found['own'] ) {
				$work['own'][ $row->ID ] = $found['own'];
			}
			foreach ( $found['ext'] as $url ) {
				$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( ! isset( $work['ext'][ $host ] ) && count( $work['ext'] ) < 50 ) {
					$work['ext'][ $host ] = array( $url, (int) $row->ID, 0 );
				}
				if ( isset( $work['ext'][ $host ] ) ) {
					$work['ext'][ $host ][2]++;
				}
			}
			$work['checked']++;
			$after = (int) $row->ID;
		}
		if ( count( $rows ) === 300 ) {
			update_option( 'keel_mixed_work', $work, false );
			/* translators: 1: done, 2: total */
			wp_send_json_success( array( 'done' => false, 'after' => $after, 'line' => sprintf( __( 'Checked %1$s of %2$s', 'keel-speed-security' ), number_format_i18n( $work['checked'] ), number_format_i18n( $total ) ) ) );
		}
		// Widgets and theme settings.
		$opts = array();
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE 'widget\_%' OR option_name LIKE 'theme\_mods\_%') AND option_value LIKE '%http://%'" ) as $name ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( preg_match( keel_mixed_own_regex(), (string) maybe_serialize( get_option( $name ) ) ) ) {
				$opts[] = $name;
			}
		}
		$work['options'] = $opts;
		$work['time']    = time();
		update_option( 'keel_mixed_scan', $work, false );
		delete_option( 'keel_mixed_work' );
		wp_send_json_success( array( 'done' => true, 'reload' => true, 'line' => __( 'Done.', 'keel-speed-security' ) ) );
	}
);

/**
 * Replace the site's own http:// addresses in a value (arrays and objects too).
 *
 * @param mixed $value Value.
 * @return mixed
 */
function keel_mixed_fix_value( $value ) {
	if ( is_string( $value ) ) {
		return keel_mixed_fix_own( $value );
	}
	if ( is_array( $value ) ) {
		return array_map( 'keel_mixed_fix_value', $value );
	}
	if ( is_object( $value ) && ! ( $value instanceof __PHP_Incomplete_Class ) ) {
		foreach ( get_object_vars( $value ) as $k => $v ) {
			$value->$k = keel_mixed_fix_value( $v );
		}
	}
	return $value;
}

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_mixed_fix'] = array(
			'hardening',
			'https',
			function () {
				global $wpdb;
				$scan = (array) get_option( 'keel_mixed_scan', array() );
				$n    = 0;
				foreach ( array_keys( (array) ( $scan['own'] ?? array() ) ) as $id ) {
					$post = get_post( (int) $id );
					if ( ! $post ) {
						continue;
					}
					$fixed = keel_mixed_fix_value( $post->post_content );
					if ( $fixed !== $post->post_content ) {
						wp_save_post_revision( $post->ID ); // The old text stays in the revisions.
						$wpdb->update( $wpdb->posts, array( 'post_content' => $fixed ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						clean_post_cache( $post->ID );
						$n++;
					}
				}
				foreach ( (array) ( $scan['options'] ?? array() ) as $name ) {
					$old = get_option( $name );
					$new = keel_mixed_fix_value( $old );
					if ( $new !== $old ) {
						update_option( $name, $new );
						$n++;
					}
				}
				$scan['own']     = array();
				$scan['options'] = array();
				update_option( 'keel_mixed_scan', $scan, false );
				if ( function_exists( 'keel_cache_purge_all' ) ) {
					keel_cache_purge_all();
				}
				if ( function_exists( 'keel_activity' ) ) {
					keel_activity( __( 'Insecure links fixed in the database', 'keel-speed-security' ), (string) $n, 'settings' );
				}
				return array( 'mixed_fixed', array( 'msg' => $n ) );
			},
		);
		return $tools;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $texts ) {
		/* translators: %m: count */
		return $texts + array( 'mixed_fixed' => array( 'ok', __( 'Fixed %m pages and settings. Earlier versions of pages are in their revisions.', 'keel-speed-security' ) ) );
	}
);

/**
 * Hardening › HTTPS.
 */
function keel_panel_mixed() {
	if ( 0 !== strpos( home_url(), 'https://' ) ) {
		keel_admin_card_open( __( 'Insecure content', 'keel-speed-security' ), 'lock', '' );
		keel_admin_notice( 'warn', __( 'The site address starts with http://. Switch both addresses in Settings › General to https:// first (your host must have a certificate), then come back.', 'keel-speed-security' ) );
		keel_admin_card_close();
		return;
	}
	$scan = (array) get_option( 'keel_mixed_scan', array() );
	keel_admin_card_open( __( 'Find insecure content', 'keel-speed-security' ), 'lock', __( 'Looks through every page, post, widget and theme setting for files loaded over http://. Browsers block those on HTTPS pages or show "Not secure".', 'keel-speed-security' ) );
	echo '<p><button type="button" class="st-btn st-btn--primary" data-keel-step="keel_mixed_step" data-keel-log="st-mixed-log">' . wp_kses( keel_icon( 'search', 16 ), keel_allowed_html() ) . '<span>' . esc_html__( 'Scan the database', 'keel-speed-security' ) . '</span></button></p><ol class="st-log" id="st-mixed-log" hidden></ol>';
	if ( ! empty( $scan['time'] ) ) {
		$own  = (array) ( $scan['own'] ?? array() );
		$opts = (array) ( $scan['options'] ?? array() );
		/* translators: 1: date, 2: count */
		echo '<p class="st-muted">' . esc_html( sprintf( __( 'Last scan %1$s, %2$s items checked.', 'keel-speed-security' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $scan['time'] ), number_format_i18n( (int) ( $scan['checked'] ?? 0 ) ) ) ) . '</p>';
		if ( ! $own && ! $opts && empty( $scan['ext'] ) ) {
			echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'No insecure content found.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
		}
		if ( $own || $opts ) {
			/* translators: %d: count */
			echo '<h4>' . esc_html( sprintf( __( 'The site\'s own http:// addresses: %d pages and settings', 'keel-speed-security' ), count( $own ) + count( $opts ) ) ) . '</h4><ul class="st-list">';
			foreach ( array_slice( $own, 0, 30, true ) as $id => $count ) {
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( (int) $id ) ) . '">' . esc_html( get_the_title( (int) $id ) ?: '#' . $id ) . '</a> <span class="st-muted">×' . esc_html( number_format_i18n( $count ) ) . '</span></li>';
			}
			foreach ( $opts as $name ) {
				echo '<li><code>' . esc_html( $name ) . '</code></li>';
			}
			echo '</ul><p>';
			keel_admin_tool_button( 'keel_mixed_fix', __( 'Change them to https://', 'keel-speed-security' ), 'primary', 'wand', array(), __( 'Change the site\'s own http:// addresses to https:// in these pages and settings? Earlier versions of pages stay in their revisions; a database backup first is still a good idea.', 'keel-speed-security' ) );
			echo '</p>';
		}
		if ( ! empty( $scan['ext'] ) ) {
			echo '<h4>' . esc_html__( 'Files from other sites over http://', 'keel-speed-security' ) . '</h4><p class="st-muted">' . esc_html__( 'Keel cannot know whether these sites support HTTPS. Turn on "Also other sites\' files" above, then check the pages still look right, or edit the addresses by hand.', 'keel-speed-security' ) . '</p><ul class="st-list">';
			foreach ( $scan['ext'] as $host => $info ) {
				echo '<li><code>' . esc_html( $info[0] ) . '</code> <span class="st-muted">×' . esc_html( number_format_i18n( $info[2] ) ) . '</span> <a href="' . esc_url( (string) get_edit_post_link( $info[1] ) ) . '">' . esc_html( get_the_title( $info[1] ) ?: '#' . $info[1] ) . '</a></li>';
			}
			echo '</ul>';
		}
	}
	keel_admin_card_close();
}
