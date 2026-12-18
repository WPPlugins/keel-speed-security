<?php
/**
 * Page cache.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/page-cache-lib.php';

const KEEL_PC_MARKER  = 'MP-PAGE-CACHE';
const KEEL_PC_CONFIG_LINE = "define( 'WP_CACHE', true ); // Added by the Keel plugin page cache.";

// Shared cache helpers (also used by the REST API cache).

/**
 * Cache folder for a cache type.
 *
 * @param string $type Page | rest.
 * @return string No trailing slash.
 */
function keel_cache_dir( $type ) {
	return keel_content_dir() . '/cache/keel-' . sanitize_key( $type );
}

/**
 * Delete a cache folder completely.
 *
 * @param string $dir Folder.
 */
function keel_cache_rmdir( $dir ) {
	if ( ! is_dir( $dir ) || ! preg_match( '#/cache/(?:keel|mp)-[a-z0-9_-]+/?$#', wp_normalize_path( $dir ) ) ) {
		return;
	}

	// Move it aside first so visitors never read a half-deleted cache.
	$trash = $dir . '-old-' . wp_generate_password( 6, false, false );
	if ( ! @rename( $dir, $trash ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
		$trash = $dir;
	}

	keel_filesystem()->rmdir( $trash, true );
}


/**
 * Count files and bytes in a cache folder.
 *
 * @param string $dir Folder.
 * @return array { files, bytes }.
 */
function keel_cache_stats( $dir ) {
	$stats = array( 'files' => 0, 'bytes' => 0 );
	if ( ! is_dir( $dir ) ) {
		return $stats;
	}
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$stats['files']++;
		$stats['bytes'] += $file->getSize();
	}
	return $stats;
}

/**
 * Clear every cache (page + REST) once, at the end of the request.
 */
function keel_cache_purge_all() {
	static $scheduled = false;
	if ( $scheduled ) {
		return;
	}
	$scheduled = true;

	add_action(
		'shutdown',
		function () {
			keel_cache_rmdir( keel_cache_dir( 'page' ) );
			keel_cache_rmdir( keel_cache_dir( 'rest' ) );
			if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
				wp_cache_flush_group( 'multipurpose' );
			}
			do_action( 'keel_cache_purged' );
		},
		1
	);
}

/**
 * Clear every cache right now.
 *
 * @return string[] Names of what was cleared.
 */
function keel_clear_all_caches() {
	$cleared = array();

	keel_cache_rmdir( keel_cache_dir( 'page' ) );
	$cleared[] = __( 'pages', 'keel-speed-security' );

	keel_cache_rmdir( keel_cache_dir( 'rest' ) );
	$cleared[] = __( 'REST API', 'keel-speed-security' );

	keel_cache_rmdir( keel_cache_dir( 'assets' ) );
	$cleared[] = __( 'minified files', 'keel-speed-security' );

	wp_cache_flush();
	$cleared[] = __( 'object cache', 'keel-speed-security' );

	// Caches run by the host or another plugin (each only if present).
	$external = array(
		'LiteSpeed'      => function () { do_action( 'litespeed_purge_all' ); }, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party hook.
		'WP Rocket'      => function () { rocket_clean_domain(); },
		'W3 Total Cache' => function () { w3tc_flush_all(); },
		'WP Super Cache' => function () { wp_cache_clear_cache(); },
		'SiteGround'     => function () { sg_cachepress_purge_cache(); },
		'WP Engine'      => function () { WpeCommon::purge_memcached(); WpeCommon::purge_varnish_cache(); },
	);
	$available = array(
		'LiteSpeed'      => defined( 'LSCWP_V' ),
		'WP Rocket'      => function_exists( 'rocket_clean_domain' ),
		'W3 Total Cache' => function_exists( 'w3tc_flush_all' ),
		'WP Super Cache' => function_exists( 'wp_cache_clear_cache' ),
		'SiteGround'     => function_exists( 'sg_cachepress_purge_cache' ),
		'WP Engine'      => class_exists( 'WpeCommon' ) && method_exists( 'WpeCommon', 'purge_varnish_cache' ),
	);
	foreach ( $external as $name => $purge ) {
		if ( $available[ $name ] ) {
			try {
				$purge();
				$cleared[] = $name;
			} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- best effort.
			}
		}
	}

	update_option( 'keel_caches_cleared', time(), false );
	do_action( 'keel_cache_purged' );
	return $cleared;
}

// Anything that can change what visitors see clears the caches.
foreach ( array(
	'save_post',
	'deleted_post',
	'trashed_post',
	'untrashed_post',
	'edited_term',
	'created_term',
	'delete_term',
	'wp_update_nav_menu',
	'switch_theme',
	'customize_save_after',
	'activated_plugin',
	'deactivated_plugin',
	'upgrader_process_complete',
	'comment_post',
	'edit_comment',
	'wp_set_comment_status',
	'update_option_' . KEEL_SETTINGS_OPTION,
	'update_option_blogname',
	'update_option_blogdescription',
	'update_option_permalink_structure',
	'update_option_page_on_front',
	'update_option_show_on_front',
	'keel_redirects_changed',
) as $keel_hook ) {
	add_action(
		$keel_hook,
		function ( $post_id = null ) {
			if ( is_numeric( $post_id ) && ( wp_is_post_revision( (int) $post_id ) || wp_is_post_autosave( (int) $post_id ) ) ) {
				return;
			}
			keel_cache_purge_all();
		}
	);
}
unset( $keel_hook );

// ACF options pages (if a site uses them) are not posts.
add_action(
	'acf/save_post',
	function ( $post_id ) {
		if ( 'options' === $post_id || 'option' === $post_id ) {
			keel_cache_purge_all();
		}
	}
);

// Configuration.

/**
 * Something else already caches pages (host or plugin).
 *
 * @return string Name, or ''.
 */
function keel_host_cache() {
	$checks = array(
		'WP Engine'        => defined( 'WPE_APIKEY' ) || function_exists( 'is_wpe' ),
		'Kinsta'           => defined( 'KINSTAMU_VERSION' ),
		'SiteGround'       => defined( 'SG_OPTIMIZER_VERSION' ) || class_exists( 'SiteGround_Optimizer\Loader\Loader' ),
		'Pantheon'         => defined( 'PANTHEON_ENVIRONMENT' ),
		'Flywheel'         => defined( 'FLYWHEEL_CONFIG_DIR' ),
		'Pressable'        => defined( 'IS_PRESSABLE' ),
		'LiteSpeed Cache'  => defined( 'LSCWP_V' ),
		'WP Rocket'        => defined( 'WP_ROCKET_VERSION' ),
		'W3 Total Cache'   => defined( 'W3TC' ),
		'WP Super Cache'   => defined( 'WPCACHEHOME' ),
		'WP Fastest Cache' => defined( 'WPFC_MAIN_PATH' ),
		'WP-Optimize'      => defined( 'WPO_VERSION' ) && class_exists( 'WPO_Page_Cache' ),
	);

	foreach ( $checks as $name => $found ) {
		if ( $found ) {
			return $name;
		}
	}
	return '';
}

/**
 * Settings the drop-in needs.
 *
 * @return array
 */
function keel_page_cache_config() {
	$home     = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$base     = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	$exclude  = array( '/wp-admin', '/wp-json', '/wp-content', '/wp-includes', '/wp-login' );
	$extra    = preg_split( '/\s+/', (string) keel_setting( 'page_cache_exclude' ) );

	if ( function_exists( 'keel_custom_login_active' ) && keel_custom_login_active() ) {
		$exclude[] = '/' . keel_setting( 'custom_login_slug' );
	}

	$exclude = array_map(
		function ( $prefix ) use ( $base ) {
			return $base . '/' . ltrim( $prefix, '/' );
		},
		array_filter( array_merge( $exclude, (array) $extra ) )
	);

	$hosts = array_unique( array( strtolower( $home ), strtolower( preg_replace( '/^www\./', '', $home ) ), 'www.' . strtolower( preg_replace( '/^www\./', '', $home ) ) ) );

	return array(
		'dir'            => keel_cache_dir( 'page' ),
		'lifetime'       => (int) keel_setting( 'page_cache_lifetime' ) * HOUR_IN_SECONDS,
		'hosts'          => array_values( $hosts ),
		'cookies'        => array( 'wordpress_logged_in_', 'wordpress_sec_', 'wp-postpass_', 'comment_author_', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'wp_woocommerce_session_', 'edd_items_in_cart', 'keel_nocache' ),
		'exclude'        => array_values( array_unique( $exclude ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- cache rules, not a query.
		'ignore_params'  => array( 'fbclid', 'gclid', 'gbraid', 'wbraid', 'msclkid', 'dclid', 'mc_cid', 'mc_eid', '_ga', '_gl', 'ref', 'igshid', 'srsltid' ),
		'trailing_slash' => '/' === substr( (string) get_option( 'permalink_structure' ), -1 ),
		'maintenance'    => (bool) keel_setting( 'maintenance_enabled' ),
		'charset'        => get_option( 'blog_charset' ) ?: 'UTF-8',
		'headers'        => function_exists( 'keel_security_header_lines' ) ? keel_security_header_lines() : array(),
		'mobile'         => (bool) keel_setting( 'page_cache_mobile' ),
	);
}

// Drop-in + wp-config.php.

function keel_page_cache_dropin_path() {
	return keel_content_dir() . '/advanced-cache.php';
}

/**
 * Whether advanced-cache.php is ours.
 *
 * @return bool|null True ours, false someone else's, null none.
 */
function keel_page_cache_dropin_owner() {
	$file = keel_page_cache_dropin_path();
	if ( ! file_exists( $file ) ) {
		return null;
	}
	return false !== strpos( (string) keel_read_file( $file, 600 ), KEEL_PC_MARKER );
}

/**
 * Where the drop-in reads its settings (plain JSON data, no code).
 *
 * @return string
 */
function keel_page_cache_config_path() {
	return keel_content_dir() . '/cache/keel-page-config.json';
}

/**
 * Write the drop-in and its JSON settings.
 *
 * @return bool
 */
function keel_page_cache_write_dropin() {
	$fs     = keel_filesystem();
	$config = keel_page_cache_config();
	$dir    = wp_normalize_path( $config['dir'] );
	$base   = wp_normalize_path( keel_content_dir() ) . '/';
	$config['dir']    = 0 === strpos( $dir, $base ) ? substr( $dir, strlen( $base ) ) : $dir;
	$config['plugin'] = basename( KEEL_DIR );
	$config['lib']    = wp_normalize_path( plugin_dir_path( KEEL_FILE ) . 'inc/page-cache-lib.php' );
	wp_mkdir_p( dirname( keel_page_cache_config_path() ) );
	return $fs->put_contents( keel_page_cache_config_path(), (string) wp_json_encode( $config ) )
		&& $fs->copy( KEEL_DIR . '/inc/dropins/advanced-cache.php', keel_page_cache_dropin_path(), true );
}

/**
 * Path to wp-config.php (WordPress also allows it one folder up).
 *
 * @return string
 */
function keel_wp_config_path() {
	if ( file_exists( keel_wp_dir() . 'wp-config.php' ) ) {
		return keel_wp_dir() . 'wp-config.php';
	}
	if ( file_exists( dirname( keel_wp_dir() ) . '/wp-config.php' ) && ! file_exists( dirname( keel_wp_dir() ) . '/wp-settings.php' ) ) {
		return dirname( keel_wp_dir() ) . '/wp-config.php';
	}
	return '';
}

/**
 * Add or remove the WP_CACHE line in wp-config.php.
 *
 * @param bool $on Add (true) or remove (false).
 * @return bool Success.
 */
function keel_set_wp_cache_constant( $on ) {
	$file = keel_wp_config_path();
	if ( ! $file || ! is_writable( $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		return false;
	}

	$config = (string) keel_read_file( $file );
	$has    = false !== strpos( $config, KEEL_PC_CONFIG_LINE );

	if ( $on ) {
		if ( $has || preg_match( "/define\(\s*['\"]WP_CACHE['\"]\s*,\s*true\s*\)/i", $config ) ) {
			return true;
		}
		if ( preg_match( "/define\(\s*['\"]WP_CACHE['\"]/i", $config ) ) {
			return false; // Defined as false by someone else; leave it to the admin.
		}
		$config = preg_replace( '/^<\?php\s*/', "<?php\n" . KEEL_PC_CONFIG_LINE . "\n", $config, 1 );
	} else {
		if ( ! $has ) {
			return true;
		}
		$config = str_replace( KEEL_PC_CONFIG_LINE . "\n", '', $config );
	}

	return keel_replace_file( $file, $config );
}

/**
 * Bring the drop-in and wp-config.php in line with the settings.
 */
function keel_page_cache_sync( $purge = true ) {
	$owner  = keel_page_cache_dropin_owner();
	$status = 'off';

	if ( keel_setting( 'page_cache_enabled' ) ) {
		$host = keel_host_cache();

		if ( $host ) {
			$status = 'host';
		} elseif ( false === $owner ) {
			$status = 'conflict';
		} elseif ( ! wp_is_writable( keel_content_dir() ) ) {
			$status = 'not_writable';
		} else {
			keel_page_cache_write_dropin();
			$status = ( defined( 'WP_CACHE' ) && WP_CACHE ) || keel_set_wp_cache_constant( true ) ? 'on' : 'wp_config';
			update_option( 'keel_page_cache_built', keel_page_cache_build_id(), false );
		}
	}

	if ( 'on' !== $status && true === $owner ) {
		wp_delete_file( keel_page_cache_dropin_path() );
		wp_delete_file( keel_page_cache_config_path() );
		keel_set_wp_cache_constant( false );
	}

	update_option( 'keel_page_cache_status', $status, false );
	if ( false !== $purge ) { // Hooks pass other values.
		keel_cache_rmdir( keel_cache_dir( 'page' ) );
	}
	foreach ( array( 'page', 'rest' ) as $keel_old_cache ) {
		keel_cache_rmdir( keel_content_dir() . '/cache/mp-' . $keel_old_cache );
	}

	return $status;
}

add_action( 'update_option_' . KEEL_SETTINGS_OPTION, 'keel_page_cache_sync', 30 );
add_action( 'add_option_' . KEEL_SETTINGS_OPTION, 'keel_page_cache_sync', 30 );

/**
 * Which copy of Keel wrote the drop-in: version, edition and plugin file.
 *
 * @return string
 */
function keel_page_cache_build_id() {
	// The settings part makes cached pages pick up new headers or rules without a version change.
	return KEEL_VERSION . '|' . ( defined( 'KEEL_EDITION' ) ? KEEL_EDITION : '' ) . '|' . plugin_basename( KEEL_FILE ) . '|' . substr( md5( (string) wp_json_encode( keel_page_cache_config() ) ), 0, 10 );
}

// Switching between Keel and Keel Pro deactivates one copy.
add_action( 'keel_activate', 'keel_page_cache_sync', 20 );

// And in wp-admin whenever the cache should run but the drop-in is missing.
add_action(
	'admin_init',
	function () {
		if ( ! keel_setting( 'page_cache_enabled' ) || wp_doing_ajax() || ! current_user_can( 'manage_options' ) || get_transient( 'keel_page_cache_heal' ) ) {
			return;
		}
		$broken = 'on' === get_option( 'keel_page_cache_status' ) && ( true !== keel_page_cache_dropin_owner() || ! ( defined( 'WP_CACHE' ) && WP_CACHE ) );
		if ( ! $broken && get_option( 'keel_page_cache_built' ) === keel_page_cache_build_id() ) {
			return;
		}
		if ( in_array( get_option( 'keel_page_cache_status' ), array( 'conflict', 'not_writable', 'host' ), true ) && ! $broken && get_option( 'keel_page_cache_built' ) ) {
			return; // A known problem the panel explains; "Check again" retries.
		}
		set_transient( 'keel_page_cache_heal', 1, 10 * MINUTE_IN_SECONDS );
		keel_page_cache_sync(); // Settings changed: cached copies carry the old headers.
	}
);

/**
 * Why the page cache is switched on but not running ('' when it runs).
 *
 * @return string
 */
function keel_page_cache_problem() {
	if ( ! keel_setting( 'page_cache_enabled' ) || keel_page_cache_active() ) {
		return '';
	}
	$owner = keel_page_cache_dropin_owner();
	if ( false === $owner ) {
		return __( 'Another plugin already uses wp-content/advanced-cache.php. Remove that plugin\'s page cache first.', 'keel-speed-security' );
	}
	if ( null === $owner ) {
		return wp_is_writable( keel_content_dir() )
			? __( 'The cache file wp-content/advanced-cache.php is missing (for example after switching between Keel and Keel Pro). Press "Check again" to write it.', 'keel-speed-security' )
			: __( 'WordPress cannot write to the wp-content folder, so the cache could not be installed.', 'keel-speed-security' );
	}
	if ( ! ( defined( 'WP_CACHE' ) && WP_CACHE ) ) {
		return __( 'wp-config.php does not switch caching on. Add this line near the top of wp-config.php, then press "Check again": define( \'WP_CACHE\', true );', 'keel-speed-security' );
	}
	return __( 'The cache is not running yet. Press "Check again".', 'keel-speed-security' );
}

// Never leave the drop-in behind when the plugin is deactivated.
add_action(
	'keel_deactivate',
	function () {
		if ( true === keel_page_cache_dropin_owner() ) {
			wp_delete_file( keel_page_cache_dropin_path() );
			keel_set_wp_cache_constant( false );
		}
		wp_delete_file( keel_page_cache_config_path() );
		keel_cache_rmdir( keel_cache_dir( 'page' ) );
	}
);

/**
 * The cache is installed and working.
 *
 * @return bool
 */
function keel_page_cache_active() {
	return keel_setting( 'page_cache_enabled' )
		&& 'on' === get_option( 'keel_page_cache_status' )
		&& defined( 'WP_CACHE' ) && WP_CACHE
		&& true === keel_page_cache_dropin_owner();
}

// Saving pages.

add_action(
	'template_redirect',
	function () {
		if ( ! keel_page_cache_active() ) {
			return;
		}
		if ( is_user_logged_in() || is_admin() || is_preview() || is_404() || is_search() || is_feed() || is_robots() || is_trackback() || is_embed() ) {
			return;
		}
		if ( is_singular() && post_password_required() ) {
			return;
		}

		$file = keel_pc_cache_file( keel_page_cache_config() );
		if ( ! $file ) {
			return;
		}

		add_action(
			'wp_template_enhancement_output_buffer_started',
			function () {
				header( 'X-Keel-Cache: MISS' );
			}
		);
		add_action(
			'wp_finalized_template_enhancement_output_buffer',
			function ( $html ) use ( $file ) {
				if ( 200 !== http_response_code() || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
					return;
				}
				if ( strlen( $html ) < 255 || false === stripos( $html, '</html>' ) ) {
					return;
				}
				foreach ( headers_list() as $header ) {
					if ( 0 === stripos( $header, 'Set-Cookie' ) ) {
						return; // Personalised response.
					}
				}

				if ( wp_mkdir_p( dirname( $file ) ) ) {
					$tmp = $file . '.' . wp_generate_password( 6, false, false ) . '.tmp';
					if ( false !== file_put_contents( $tmp, $html . "\n<!-- Keel page cache: " . gmdate( 'Y-m-d H:i:s' ) . " UTC -->\n" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
						@rename( $tmp, $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
					}
				}
			}
		);
	},
	0
);
