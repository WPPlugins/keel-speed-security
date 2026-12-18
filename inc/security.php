<?php
/**
 * Security: hardening toggles, the security log, health checks and the "admin" username warning.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Helpers.

/**
 * Visitor IP.
 *
 * @return string
 */
function keel_client_ip() {
	static $ip = null;

	if ( null !== $ip ) {
		return $ip;
	}

	$candidate = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$source    = keel_setting( 'ip_source' );

	// Proxy headers can be sent by anyone.
	if ( 'cloudflare' === $source && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && keel_ip_is_cloudflare( $candidate ) ) {
		$candidate = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	} elseif ( 'forwarded' === $source && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		// The right-most address is the one the proxy added itself.
		$parts     = array_values( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) ) ) );
		$candidate = $parts ? (string) end( $parts ) : $candidate;
	}

	$candidate = filter_var( $candidate, FILTER_VALIDATE_IP ) ? $candidate : '0.0.0.0';
	$ip        = (string) apply_filters( 'keel_client_ip', $candidate );

	return $ip;
}

/**
 * Whether an address belongs to Cloudflare.
 *
 * @param string $ip IP.
 * @return bool
 */
function keel_ip_is_cloudflare( $ip ) {
	$ranges = apply_filters(
		'keel_cloudflare_ranges',
		array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
			'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		)
	);
	$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( false === $bin ) {
		return false;
	}
	foreach ( $ranges as $range ) {
		list( $net, $bits ) = array_pad( explode( '/', $range, 2 ), 2, null );
		$net_bin            = @inet_pton( $net ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $net_bin || strlen( $net_bin ) !== strlen( $bin ) ) {
			continue;
		}
		$bits = null === $bits ? strlen( $bin ) * 8 : (int) $bits;
		$full = intdiv( $bits, 8 );
		$rest = $bits % 8;
		if ( $full && substr( $bin, 0, $full ) !== substr( $net_bin, 0, $full ) ) {
			continue;
		}
		if ( $rest && ( ord( $bin[ $full ] ) & ( ( 0xff << ( 8 - $rest ) ) & 0xff ) ) !== ( ord( $net_bin[ $full ] ) & ( ( 0xff << ( 8 - $rest ) ) & 0xff ) ) ) {
			continue;
		}
		return true;
	}
	return false;
}

/**
 * Security log event types that are threats stopped.
 *
 * @return string[]
 */
function keel_threat_types() {
	return array( 'lockout', 'login_failed', 'login_hidden', '2fa_failed', 'botcheck', 'waf_block', 'probe', 'blocked', 'form_spam', 'rate_limit', 'user_locked', 'account_attacked', 'session_hijack' );
}

/**
 * Add an entry to the security log.
 *
 * @param string $type
 * @param string $message Human readable message.
 * @param string $user Username, if known.
 * @param array  $extra Extra data (for example { path } of a probe).
 */
function keel_security_log( $type, $message, $user = '', $extra = array() ) {
	keel_log_add( 'security', $type, $message, $user, $extra );

	// Lets other modules react.
	do_action( 'keel_security_event', $type, $message, $user );

	// Weekly email counters.
	if ( function_exists( 'keel_report_count' ) ) {
		keel_report_count( $type );
	}
}

// "admin" username warning.

/**
 * Users whose login is a name bots always try first.
 *
 * @return WP_User[]
 */
function keel_risky_admin_users() {
	$users = array();
	foreach ( array( 'admin', 'administrator' ) as $login ) {
		$user = get_user_by( 'login', $login );
		if ( $user ) {
			$users[ $user->ID ] = $user;
		}
	}
	return $users;
}

/**
 * Accounts that can edit the site and whose public name is their login name. Accounts of the
 * hosting company are left out: the host manages them.
 *
 * @return WP_User[]
 */
function keel_exposed_logins() {
	return array_values(
		array_filter(
			get_users( array( 'capability' => 'edit_posts', 'number' => 200 ) ),
			function ( $user ) {
				return 0 === strcasecmp( $user->user_login, $user->display_name ) && ! keel_host_admin( $user->user_login, $user->user_email );
			}
		)
	);
}

/**
 * Email every administrator once per risky account found.
 */
function keel_check_admin_username() {
	$risky  = keel_risky_admin_users();
	$warned = (array) get_option( 'keel_admin_username_warned', array() );
	$new    = array_diff( array_keys( $risky ), $warned );

	// Forget accounts that were fixed, so a new one triggers a new email.
	$still = array_values( array_intersect( $warned, array_keys( $risky ) ) );

	if ( $new ) {
		$to     = keel_admin_emails();
		$names  = implode( ', ', wp_list_pluck( array_intersect_key( $risky, array_flip( $new ) ), 'user_login' ) );

		if ( $to ) {
			keel_warn(
				__( 'An account uses the username "admin"', 'keel-speed-security' ),
				sprintf(
					/* translators: 1: usernames, 2: site URL, 3: users URL */
					__( "This site has a user called: %1\$s\n\nBots try this username first on every WordPress site, so it only takes a guessed password to get in.\n\nFix it in 3 steps:\n1. Create a new user with a unique username and the same role.\n2. Log in as the new user.\n3. Delete the old account and choose \"Attribute all content to\" the new user.\n\nSite: %2\$s\nUsers: %3\$s", 'keel-speed-security' ),
					$names,
					home_url( '/' ),
					admin_url( 'users.php' )
				)
			);
		}
		$still = array_values( array_unique( array_merge( $still, $new ) ) );
	}

	update_option( 'keel_admin_username_warned', $still, false );
}

// Check twice a day from the dashboard and whenever a user is created or renamed.
add_action(
	'admin_init',
	function () {
		if ( current_user_can( 'manage_options' ) && ! get_transient( 'keel_admin_username_checked' ) ) {
			set_transient( 'keel_admin_username_checked', 1, 12 * HOUR_IN_SECONDS );
			keel_check_admin_username();
		}
	}
);
add_action( 'user_register', 'keel_check_admin_username' );
add_action( 'profile_update', 'keel_check_admin_username' );

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Only on the Dashboard, the Users screens and Keel's own page.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! ( in_array( $screen->base, array( 'dashboard', 'users', 'user-edit', 'profile' ), true ) || false !== strpos( (string) $screen->id, KEEL_ADMIN_SLUG ) ) ) {
			return;
		}
		$risky = keel_risky_admin_users();
		if ( ! $risky ) {
			return;
		}
		printf(
			'<div class="notice notice-error' . ( 'free' === keel_edition() ? ' is-dismissible' : '' ) . '"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html( sprintf( /* translators: %s: usernames */ __( 'Security warning: this site has a user called "%s".', 'keel-speed-security' ), implode( '", "', wp_list_pluck( $risky, 'user_login' ) ) ) ),
			esc_html__( 'Bots try this username first. Create a new user with a unique username, log in with it, then delete this account and attribute its content to the new user.', 'keel-speed-security' ),
			esc_url( admin_url( 'users.php' ) ),
			esc_html__( 'Go to Users', 'keel-speed-security' )
		);
	}
);

add_action(
	'wp_login',
	function ( $user_login ) {
		keel_security_log( 'login_ok', __( 'Logged in', 'keel-speed-security' ), $user_login );
	}
);

if ( keel_setting( 'generic_login_errors' ) ) {
	add_filter(
		'login_errors',
		function ( $message ) {
			global $errors;
			// Keep lockout and two-factor messages; hide everything else.
			if ( $errors instanceof WP_Error && array_intersect( $errors->get_error_codes(), array( 'keel_locked', 'keel_2fa', 'keel_botcheck', 'keel_password', 'expired', 'empty_username', 'empty_password' ) ) ) {
				return $message;
			}
			return __( 'Login failed.', 'keel-speed-security' );
		}
	);
}

// Hardening toggles.

if ( keel_setting( 'disable_file_edit' ) && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant.
}

/**
 * Whether the theme and plugin file editor is off. The switch also works when wp-config.php sets
 * DISALLOW_FILE_EDIT to false, so the constant alone does not tell.
 *
 * @return bool
 */
function keel_file_editor_off() {
	return keel_setting( 'disable_file_edit' ) || ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
}

/**
 * Capabilities switched off by the hardening toggles.
 *
 * @return string[]
 */
function keel_blocked_caps() {
	$caps = array();
	if ( keel_setting( 'disable_file_edit' ) ) {
		$caps = array_merge( $caps, array( 'edit_themes', 'edit_plugins', 'edit_files' ) );
	}
	if ( keel_setting( 'disable_customizer' ) ) {
		$caps[] = 'customize';
	}
	if ( keel_setting( 'disable_custom_css' ) ) {
		$caps[] = 'edit_css';
	}
	return $caps;
}

add_filter(
	'map_meta_cap',
	function ( $caps, $cap ) {
		return in_array( $cap, keel_blocked_caps(), true ) ? array( 'do_not_allow' ) : $caps;
	},
	20,
	2
);

if ( keel_setting( 'disable_customizer' ) || keel_setting( 'disable_site_editor' ) ) {
	add_action(
		'admin_menu',
		function () {
			if ( keel_setting( 'disable_customizer' ) ) {
				global $submenu;
				foreach ( (array) ( $submenu['themes.php'] ?? array() ) as $i => $item ) {
					if ( isset( $item[2] ) && 0 === strpos( (string) $item[2], 'customize.php' ) ) {
						unset( $submenu['themes.php'][ $i ] ); // Also the "Header" / "Background" shortcuts into the Customizer.
					}
				}
			}
			if ( keel_setting( 'disable_site_editor' ) ) {
				remove_submenu_page( 'themes.php', 'site-editor.php' );
			}
		},
		999
	);
	add_action(
		'admin_bar_menu',
		function ( $bar ) {
			if ( keel_setting( 'disable_customizer' ) ) {
				$bar->remove_node( 'customize' );
			}
			if ( keel_setting( 'disable_site_editor' ) ) {
				$bar->remove_node( 'site-editor' );
			}
		},
		999
	);
	// Opening the address directly goes back to the dashboard with an explanation.
	foreach ( array( 'customize.php' => 'disable_customizer', 'site-editor.php' => 'disable_site_editor' ) as $keel_screen => $keel_key ) {
		if ( keel_setting( $keel_key ) ) {
			add_action(
				'load-' . $keel_screen,
				function () {
					wp_die(
						esc_html__( 'This editor is switched off on this site (Keel > Hardening). Switch it back on there if you need it.', 'keel-speed-security' ),
						esc_html__( 'Switched off', 'keel-speed-security' ),
						array( 'response' => 403, 'back_link' => true )
					);
				}
			);
		}
	}
	unset( $keel_screen, $keel_key );
}

if ( keel_setting( 'disable_xmlrpc' ) ) {
	add_filter( 'xmlrpc_enabled', '__return_false' );
	add_filter( 'xmlrpc_methods', '__return_empty_array' );
	add_filter( 'pings_open', '__return_false' );
	add_filter(
		'wp_headers',
		function ( $headers ) {
			unset( $headers['X-Pingback'] );
			return $headers;
		}
	);
}

if ( keel_setting( 'hide_wp_version' ) ) {
	remove_action( 'wp_head', 'wp_generator' );
	add_filter( 'the_generator', '__return_empty_string' );

	$keel_strip_version = function ( $src ) {
		if ( $src && false !== strpos( $src, 'ver=' . get_bloginfo( 'version' ) ) ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	};
	add_filter( 'style_loader_src', $keel_strip_version, 9999 );
	add_filter( 'script_loader_src', $keel_strip_version, 9999 );
	unset( $keel_strip_version );
}

/**
 * Delete readme.html from the WordPress folder: it shows the version.
 */
function keel_remove_readme() {
	$file = ABSPATH . 'readme.html';
	if ( keel_setting( 'hide_wp_version' ) && is_file( $file ) && is_writable( $file ) ) {
		wp_delete_file( $file );
	}
}

/**
 * Add an empty index.html to the uploads folder and two levels below (year and month).
 *
 * @param string $only One folder to check instead of all of them.
 */
function keel_uploads_index( $only = '' ) {
	if ( ! keel_setting( 'uploads_index' ) ) {
		return;
	}
	$base = wp_normalize_path( (string) wp_get_upload_dir()['basedir'] );
	if ( '' === $base || ! is_dir( $base ) ) {
		return;
	}
	if ( '' !== $only ) {
		$dirs = 0 === strpos( wp_normalize_path( $only ), $base ) ? array( $only ) : array();
	} else {
		$dirs = array_merge( array( $base ), (array) glob( $base . '/*', GLOB_ONLYDIR ), (array) glob( $base . '/*/*', GLOB_ONLYDIR ) );
	}
	foreach ( array_slice( $dirs, 0, 1000 ) as $dir ) {
		if ( is_dir( $dir ) && ! file_exists( $dir . '/index.html' ) && ! file_exists( $dir . '/index.php' ) && is_writable( $dir ) ) {
			file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}
}

// New upload folders get one right away; a daily pass covers the rest and readme.html after updates.
add_filter(
	'wp_handle_upload',
	function ( $upload ) {
		if ( ! empty( $upload['file'] ) ) {
			keel_uploads_index( dirname( $upload['file'] ) );
			keel_uploads_index( dirname( $upload['file'], 2 ) );
		}
		return $upload;
	}
);
add_action(
	'admin_init',
	function () {
		if ( get_transient( 'keel_folder_tidy' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		set_transient( 'keel_folder_tidy', 1, DAY_IN_SECONDS );
		keel_uploads_index();
		keel_remove_readme();
	}
);
add_action(
	'upgrader_process_complete',
	function ( $upgrader, $extra ) {
		if ( 'core' === ( $extra['type'] ?? '' ) ) {
			keel_remove_readme();
		}
	},
	10,
	2
);
add_action(
	'update_option_' . KEEL_SETTINGS_OPTION,
	function () {
		delete_transient( 'keel_folder_tidy' );
	}
);

if ( keel_setting( 'block_user_enum' ) ) {
	add_action(
		'template_redirect',
		function () {
			if ( ! is_user_logged_in() && ( isset( $_GET['author'] ) || is_author() ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( home_url( '/' ), 301 );
				exit;
			}
		},
		1
	);

	add_filter(
		'rest_endpoints',
		function ( $endpoints ) {
			if ( ! is_user_logged_in() && ! keel_headless() ) {
				foreach ( array_keys( $endpoints ) as $route ) {
					if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
						unset( $endpoints[ $route ] );
					}
				}
			}
			return $endpoints;
		}
	);

	// Author links, sitemaps and comment classes contain the login name. Author pages already redirect
	// visitors to the homepage, so nothing is lost.
	if ( ! keel_headless() ) {
		add_filter(
			'author_link',
			function ( $link ) {
				return is_admin() || is_user_logged_in() ? $link : home_url( '/' );
			},
			99
		);
	}
	add_filter(
		'wp_sitemaps_add_provider',
		function ( $provider, $name ) {
			return 'users' === $name ? false : $provider;
		},
		10,
		2
	);
	add_filter( 'wpseo_sitemap_exclude_author', '__return_empty_array', 99 ); // Yoast SEO: the users to list.
	add_filter(
		'comment_class',
		function ( $classes ) {
			return array_values( array_filter( (array) $classes, function ( $one ) { return 0 !== strpos( (string) $one, 'comment-author-' ); } ) );
		}
	);

	// Author names out of oEmbed responses.
	add_filter(
		'oembed_response_data',
		function ( $data ) {
			unset( $data['author_name'], $data['author_url'] );
			return $data;
		}
	);
}

/**
 * Security header lines for the current settings.
 *
 * @return string[]
 */
function keel_security_header_lines() {
	$lines = array();
	if ( keel_setting( 'security_headers' ) ) {
		$lines = array(
			'X-Content-Type-Options: nosniff',
			'X-Frame-Options: SAMEORIGIN',
			'Referrer-Policy: strict-origin-when-cross-origin',
			'Permissions-Policy: geolocation=(), microphone=(), camera=()', // No payment=(): it blocks Apple Pay and Google Pay.
		);
		if ( ( keel_setting( 'hsts_site' ) || keel_setting( 'hsts' ) ) && 0 === strpos( home_url(), 'https://' ) ) {
			$lines[] = 'Strict-Transport-Security: max-age=31536000' . ( keel_setting( 'hsts' ) ? '; includeSubDomains' : '' );
		}
	}

	// Content-Security-Policy and upgrade-insecure-requests.
	return apply_filters( 'keel_security_header_lines', $lines );
}

add_action(
	'send_headers',
	function () {
		if ( headers_sent() ) {
			return;
		}
		foreach ( keel_security_header_lines() as $line ) {
			if ( 0 === strpos( $line, 'Strict-Transport-Security' ) && ! is_ssl() ) {
				continue;
			}
			header( $line );
		}
	}
);

if ( keel_setting( 'disable_app_passwords' ) ) {
	add_filter( 'wp_is_application_passwords_available', '__return_false' );
}

// SVG uploads (administrators only).

if ( keel_setting( 'svg_uploads' ) ) {
	add_filter(
		'upload_mimes',
		function ( $mimes ) {
			if ( current_user_can( 'manage_options' ) ) {
				$mimes['svg'] = 'image/svg+xml';
			}
			return $mimes;
		}
	);

	add_filter(
		'wp_check_filetype_and_ext',
		function ( $data, $file, $filename ) {
			if ( 'svg' !== strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
				return $data;
			}

			$reject = array( 'ext' => false, 'type' => false, 'proper_filename' => false );

			if ( ! current_user_can( 'manage_options' ) || ! is_readable( $file ) ) {
				return $reject;
			}

			$content = (string) keel_read_file( $file );
			if ( false !== stripos( $content, '<svg' ) ) {
				$patterns = array( '/<script[\s>]/i', '/javascript\s*:/i', '/\son\w+\s*=/i', '/<iframe[\s>]/i', '/<embed[\s>]/i', '/<object[\s>]/i', '/<foreignObject[\s>]/i', '/<!ENTITY/i' );
				foreach ( $patterns as $pattern ) {
					if ( preg_match( $pattern, $content ) ) {
						return $reject;
					}
				}
				return array( 'ext' => 'svg', 'type' => 'image/svg+xml', 'proper_filename' => false );
			}

			return $reject;
		},
		10,
		3
	);
}

// Health checks shown on the Security tab.

/**
 * @return array[] { label, ok, help, warn?, link?
 */
function keel_security_checks() {
	global $wpdb;

	$admins      = get_users( array( 'role' => 'administrator' ) );
	$admins_2fa  = array_filter( $admins, 'keel_2fa_applies' );
	$admin_login = (bool) keel_risky_admin_users();
	$shown       = wp_list_pluck( keel_exposed_logins(), 'user_login' );

	$settings = admin_url( 'admin.php?page=' . KEEL_ADMIN_SLUG );

	$checks = array(
		array(
			'label' => __( 'Site is served over HTTPS', 'keel-speed-security' ),
			'todo'  => __( 'The site address does not use HTTPS', 'keel-speed-security' ),
			'ok'    => 0 === strpos( home_url(), 'https://' ),
			'help'  => __( 'Once an SSL certificate is installed, change both addresses in Settings > General to https://.', 'keel-speed-security' ),
			'link'  => admin_url( 'options-general.php' ),
		),
		array(
			'label' => __( 'PHP errors are hidden from visitors', 'keel-speed-security' ),
			'todo'  => __( 'Visitors can see PHP errors', 'keel-speed-security' ),
			'ok'    => ! ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ),
			'help'  => __( 'Error messages can reveal file paths. Set WP_DEBUG_DISPLAY to false in wp-config.php on live sites.', 'keel-speed-security' ),
		),
		array(
			'label' => __( 'No user is called "admin" or "administrator"', 'keel-speed-security' ),
			'todo'  => __( 'A user is called "admin" or "administrator"', 'keel-speed-security' ),
			'ok'    => ! $admin_login,
			'help'  => __( 'Bots try these names first. Replace the account with one that has a unique name.', 'keel-speed-security' ),
			'popup' => 'keel-fix-admin',
		),
		array(
			'label' => __( 'Two-factor login protects administrators', 'keel-speed-security' ),
			'todo'  => __( 'Two-factor login does not protect every administrator', 'keel-speed-security' ),
			'ok'    => count( $admins ) > 0 && count( $admins_2fa ) === count( $admins ),
			'help'  => __( 'Turn on two-factor login (and include Administrator if you limited the roles).', 'keel-speed-security' ),
			'link'  => $settings . '&cat=login&section=twofa',
		),
		array(
			'label' => __( 'The code editor in wp-admin is off', 'keel-speed-security' ),
			'todo'  => __( 'The code editor in wp-admin is on', 'keel-speed-security' ),
			'ok'    => keel_file_editor_off(),
			'help'  => __( 'With a stolen admin login, the editor could be used to add malicious code.', 'keel-speed-security' ),
			'on'    => 'disable_file_edit',
			'button' => __( 'Turn off the editor', 'keel-speed-security' ),
			'link'  => $settings . '&cat=hardening&section=wordpress',
		),
		array(
			/* translators: %s: names */
			'label' => $shown ? sprintf( __( 'Public name is the same as the login name: %s', 'keel-speed-security' ), implode( ', ', array_slice( $shown, 0, 5 ) ) . ( count( $shown ) > 5 ? '…' : '' ) ) : __( 'Public names are different from login names', 'keel-speed-security' ),
			'ok'    => ! $shown,
			'warn'  => true,
			'help'  => __( 'Where the site shows author names, bots can read the login name too. Choose other public names; everyone keeps logging in the same way.', 'keel-speed-security' ),
			'popup' => 'keel-fix-names',
		),
		array(
			'label' => __( 'Database table prefix is not the default "wp_"', 'keel-speed-security' ),
			'todo'  => __( 'The database table prefix is the default "wp_"', 'keel-speed-security' ),
			'ok'    => 'wp_' !== $wpdb->prefix,
			'help'  => __( 'Optional. Makes some automated database attacks harder. The tool makes a backup of the database first.', 'keel-speed-security' ),
			'warn'  => true,
			'link'  => is_multisite() ? '' : $settings . '&cat=hardening&section=tools',
		),
		array(
			'label' => sprintf( /* translators: %s: PHP version */ __( 'PHP %s still gets security updates', 'keel-speed-security' ), PHP_VERSION ),
			'todo'  => sprintf( /* translators: %s: PHP version */ __( 'PHP %s no longer gets security updates', 'keel-speed-security' ), PHP_VERSION ),
			'ok'    => version_compare( PHP_VERSION, '8.1', '>=' ),
			'help'  => __( 'Ask your host to switch to PHP 8.1 or newer.', 'keel-speed-security' ),
		),
		array(
			'label' => __( 'Wrong-password lockout is on', 'keel-speed-security' ),
			'todo'  => __( 'Wrong-password lockout is off', 'keel-speed-security' ),
			'ok'    => (bool) keel_setting( 'limit_login_enabled' ),
			'help'  => __( 'Without it, bots can try as many passwords as they want.', 'keel-speed-security' ),
			'on'    => 'limit_login_enabled',
			'button' => __( 'Turn on the lockout', 'keel-speed-security' ),
			'link'  => $settings . '&cat=firewall&section=lockouts',
		),
	);

	// What is missing says what is wrong ("todo"), not how it should be.
	foreach ( $checks as $i => $check ) {
		if ( ! $check['ok'] && isset( $check['todo'] ) ) {
			$checks[ $i ]['label'] = $check['todo'];
		}
	}
	return $checks;
}
