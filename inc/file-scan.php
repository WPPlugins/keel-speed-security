<?php
/**
 * Malware scan and the administrator watch.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_SCAN_RULES_SHA256 = 'dd100311d6971d494e48a060f5f73c129db190009c76bf29817095883e5798ef'; // Of data/scan-rules.json; release.py checks it.
const KEEL_FSCAN_STATE    = 'keel_malware_scan';
const KEEL_FSCAN_FINDINGS = 'keel_malware_findings';
const KEEL_FSCAN_IGNORED  = 'keel_malware_ignored';
const KEEL_FSCAN_BG       = 'keel_malware_bg';
const KEEL_ADMIN_WATCH_CRON = 'keel_admin_watch';

// Storage.

/**
 * Protected working folder in uploads (file lists, checksums, baseline).
 *
 * @param string $sub Optional sub folder.
 * @return string
 */
function keel_fscan_dir( $sub = '' ) {
	$name = (string) get_option( 'keel_malware_folder', '' );
	if ( ! preg_match( '/^(?:keel|mp)-malware-[a-z0-9]{12}$/', $name ) ) {
		$name = 'keel-malware-' . strtolower( wp_generate_password( 12, false ) );
		update_option( 'keel_malware_folder', $name, false );
	}
	$base = function_exists( 'keel_uploads_base' ) ? keel_uploads_base() : untrailingslashit( wp_get_upload_dir()['basedir'] );
	$dir  = $base . '/' . $name;
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		$fs = keel_filesystem();
		$fs->put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
		$fs->put_contents( $dir . '/index.php', "<?php\n// Silence.\n" );
		$fs->put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );
	}
	if ( $sub ) {
		$dir .= '/' . $sub;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
	}
	return $dir;
}

/**
 * Read a JSON working file.
 *
 * @param string $name File name in the working folder.
 * @return array
 */
function keel_fscan_read_json( $name ) {
	$path = keel_fscan_dir() . '/' . $name;
	if ( ! is_readable( $path ) ) {
		return array();
	}
	$data = json_decode( (string) keel_read_file( $path ), true );
	return is_array( $data ) ? $data : array();
}

/**
 * Write a JSON working file.
 *
 * @param string $name File name.
 * @param array  $data Data.
 */
function keel_fscan_write_json( $name, $data ) {
	keel_filesystem()->put_contents( keel_fscan_dir() . '/' . $name, (string) wp_json_encode( $data ) );
}

/**
 * Path relative to the site folder, for display and storage.
 *
 * @param string $path Absolute path.
 * @return string
 */
function keel_fscan_rel( $path ) {
	$path = wp_normalize_path( $path );
	$abs  = wp_normalize_path( keel_wp_dir() );
	if ( 0 === strpos( $path, $abs ) ) {
		return substr( $path, strlen( $abs ) );
	}
	$content = wp_normalize_path( keel_content_dir() ) . '/';
	if ( 0 === strpos( $path, $content ) ) {
		return 'wp-content/' . substr( $path, strlen( $content ) );
	}
	// Outside WordPress, in the hosting account: "~/folder/file.php".
	$account = keel_fscan_account_root();
	if ( $account && 0 === strpos( $path, $account . '/' ) ) {
		return '~/' . substr( $path, strlen( $account ) + 1 );
	}
	return $path;
}

/**
 * The hosting account folder around the site.
 *
 * @return string Normalized, no trailing slash.
 */
function keel_fscan_account_root() {
	static $root = null;
	if ( null !== $root ) {
		return $root;
	}
	$root = '';
	$abs  = wp_normalize_path( untrailingslashit( keel_wp_dir() ) );
	$cand = array();
	if ( function_exists( 'posix_getpwuid' ) && function_exists( 'posix_geteuid' ) ) {
		$pw = @posix_getpwuid( posix_geteuid() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! empty( $pw['dir'] ) ) {
			$cand[] = $pw['dir'];
		}
	}
	foreach ( array( getenv( 'HOME' ), $_SERVER['HOME'] ?? '' ) as $home ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_string( $home ) && '' !== $home ) {
			$cand[] = $home;
		}
	}
	foreach ( explode( PATH_SEPARATOR, (string) ini_get( 'open_basedir' ) ) as $base ) {
		if ( '' !== trim( $base ) ) {
			$cand[] = $base;
		}
	}
	$best = '';
	foreach ( $cand as $dir ) {
		$dir = untrailingslashit( wp_normalize_path( (string) realpath( $dir ) ) );
		if ( '' === $dir || substr_count( $dir, '/' ) < 2 || 0 !== strpos( $abs . '/', $dir . '/' ) || $dir === $abs ) {
			continue;
		}
		if ( @is_readable( $dir ) && false !== @scandir( $dir ) && ( '' === $best || strlen( $dir ) < strlen( $best ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$best = $dir;
		}
	}
	// No home or open_basedir to go by.
	if ( '' === $best ) {
		$up = dirname( $abs );
		if ( substr_count( $up, '/' ) >= 2 && @is_readable( $up ) && false !== @scandir( $up ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$best = $up;
		}
	}
	$root = $best;
	return $root;
}

/**
 * Why Full scan is not possible here.
 *
 * @return string '' when it is.
 */
function keel_fscan_no_account() {
	if ( keel_fscan_account_root() ) {
		return '';
	}
	$up = dirname( wp_normalize_path( untrailingslashit( keel_wp_dir() ) ) );
	$up = strlen( $up ) < 2 ? '/' : $up;
	if ( substr_count( $up, '/' ) < 2 ) {
		/* translators: %s: folder */
		return sprintf( __( 'Not available on this site. The folder above WordPress (%s) is at the top of the server and may hold more than your account, so Keel does not scan it. The normal scan covers your WordPress files and the database.', 'keel-speed-security' ), $up );
	}
	/* translators: %s: folder */
	return sprintf( __( 'Not available on this site. Keel cannot read the folder above WordPress (%s). Hosts often block this. The normal scan covers your WordPress files and the database. To check the rest of the account, ask your host.', 'keel-speed-security' ), $up );
}

/**
 * Whether a path is inside the site (the only places the scanner reads and cleaning may touch).
 *
 * @param string $path Absolute path.
 * @return bool
 */
function keel_fscan_path_ok( $path ) {
	$real = realpath( dirname( $path ) );
	if ( false === $real ) {
		return false;
	}
	$real = wp_normalize_path( $real ) . '/';
	foreach ( array_filter( array( keel_wp_dir(), keel_content_dir() . '/', keel_fscan_account_root() ? keel_fscan_account_root() . '/' : '' ) ) as $root ) {
		$root = wp_normalize_path( (string) realpath( $root ) ) . '/';
		if ( '/' !== $root && 0 === strpos( $real, $root ) ) {
			return true;
		}
	}
	return false;
}

/**
 * PHP inside a media file: 'strong' (real code doing something), 'weak' (a PHP tag with readable code) or ''.
 * Compressed images often contain the bytes "<?=" by chance; those are followed by binary noise, not code.
 *
 * @param string $path Absolute path.
 * @param int    $size File size.
 * @return string
 */
function keel_fscan_php_in_media( $path, $size ) {
	$bytes = (string) keel_read_file( $path, 16384 );
	if ( $size > 16384 ) {
		// Code is often appended at the end of a real image.
		$bytes .= "\n" . (string) @file_get_contents( $path, false, null, max( 0, $size - 16384 ), 16384 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- reading the tail of a local file.
	}
	if ( ! preg_match_all( '/<\?(?:php\b|=)/i', $bytes, $tags, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}
	$verdict = '';
	foreach ( array_slice( $tags[0], 0, 20 ) as $tag ) {
		// The code up to its closing tag (or 400 bytes) must read as text.
		$after = substr( $bytes, (int) $tag[1], 400 );
		$end   = strpos( $after, '?>' );
		$after = false !== $end ? substr( $after, 0, $end + 2 ) : $after;
		$plain = preg_match_all( '/[\x20-\x7e\t\r\n]/', $after );
		if ( strlen( $after ) < 8 || $plain / strlen( $after ) < 0.9 ) {
			continue;
		}
		if ( preg_match( keel_fscan_data()['media_code'], $after ) ) {
			return 'strong';
		}
		if ( 0 === stripos( $tag[0], '<?php' ) ) {
			$verdict = 'weak';
		}
	}
	return $verdict;
}

/**
 * Whether a file of another WordPress site in the account is an unchanged official copy
 * (WordPress core of that site's version, or a WordPress.org plugin).
 *
 * @param string $path Absolute path.
 * @param string $rel Relative path.
 * @return bool
 */
function keel_fscan_other_official( $path, $rel ) {
	static $versions = array(), $sums = array();
	$path = wp_normalize_path( $path );
	if ( preg_match( '#^(.*/)((?:wp-admin|wp-includes)/.+|wp-[a-z-]+\.php|index\.php|xmlrpc\.php)$#', $path, $m ) ) {
		$root = $m[1];
		if ( ! isset( $versions[ $root ] ) ) {
			$versions[ $root ] = preg_match( "/\\\$wp_version\s*=\s*'([^']+)'/", (string) keel_read_file( $root . 'wp-includes/version.php', 4096 ), $v ) ? $v[1] : '';
		}
		$version = $versions[ $root ];
		if ( '' !== $version ) {
			if ( ! isset( $sums[ 'core-' . $version ] ) ) {
				$sums[ 'core-' . $version ] = keel_fscan_checksums( 'core', '', $version );
			}
			$want = $sums[ 'core-' . $version ][ $m[2] ] ?? '';
			return '' !== $want && @md5_file( $path ) === $want; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
	if ( preg_match( '#^(.*/wp-content/plugins/([a-z0-9._-]+)/)(.+)$#i', $path, $m ) ) {
		$dir  = $m[1];
		$slug = strtolower( $m[2] );
		if ( ! isset( $versions[ $dir ] ) ) {
			$versions[ $dir ] = '';
			$mains            = array_merge( array( $dir . $slug . '.php' ), array_slice( (array) glob( $dir . '*.php' ), 0, 15 ) );
			foreach ( array_unique( $mains ) as $main ) {
				$head = (string) keel_read_file( $main, 8192 );
				if ( preg_match( '/^[ \t\/*#@]*Plugin Name:/mi', $head ) && preg_match( '/^[ \t\/*#@]*Version:\s*([0-9][0-9a-z.\-]*)/mi', $head, $v ) ) {
					$versions[ $dir ] = trim( $v[1] );
					break;
				}
			}
		}
		$version = $versions[ $dir ];
		if ( '' === $version ) {
			return false;
		}
		$key = 'plugin-' . $slug . '-' . $version;
		if ( ! isset( $sums[ $key ] ) ) {
			$sums[ $key ] = keel_fscan_checksums( 'plugin', $slug, $version );
		}
		$want = (array) ( $sums[ $key ][ $m[3] ] ?? array() );
		return $want && in_array( @hash_file( 'sha256', $path ), $want, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	return false;
}

/**
 * Official checksums from WordPress.org, kept between scans (versions never change).
 *
 * @param string $type core|plugin.
 * @param string $slug Plugin slug.
 * @param string $version Version.
 * @return array core: path => md5; plugin: path => sha256[].
 */
function keel_fscan_checksums( $type, $slug, $version ) {
	$name = sanitize_file_name( 'sums-' . $type . '-' . $slug . '-' . $version . '.json' );
	$have = keel_fscan_read_json( $name );
	if ( $have ) {
		return $have;
	}
	$miss = 'keel_mw_nosum_' . md5( $name );
	if ( get_transient( $miss ) ) {
		return array();
	}
	$out = array();
	if ( 'core' === $type ) {
		if ( ! function_exists( 'get_core_checksums' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		$data = get_core_checksums( $version, 'en_US' );
		$out  = is_array( $data ) ? $data : array();
	} else {
		$response = wp_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $version ) . '.json', array( 'timeout' => 8 ) );
		$data     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		foreach ( (array) ( $data['files'] ?? array() ) as $file => $hashes ) {
			$out[ $file ] = array_values( (array) ( $hashes['sha256'] ?? array() ) );
		}
	}
	if ( $out ) {
		keel_fscan_write_json( $name, $out );
	} else {
		set_transient( $miss, 1, DAY_IN_SECONDS );
	}
	return $out;
}

/**
 * Fingerprint of what a finding matched (rules + the matched lines), the same on every site.
 *
 * @param array $f Finding.
 * @return string
 */
function keel_fscan_sig( $f ) {
	$lines = array_map(
		function ( $line ) {
			return strtolower( (string) preg_replace( '/\s+/', ' ', trim( (string) $line ) ) );
		},
		array_values( (array) ( $f['evidence'] ?? array() ) )
	);
	return md5( ( $f['why'] ?? '' ) . '|' . implode( ',', (array) ( $f['rules'] ?? array() ) ) . '|' . implode( "\n", $lines ) );
}

/**
 * The matched lines of a finding as they may leave the site: code files only (no database content,
 * no configuration files), with values that look like passwords, keys or emails masked.
 *
 * @param array $f Finding.
 * @return array [ line => text ].
 */
function keel_fscan_share_lines( $f ) {
	$name = strtolower( basename( (string) ( $f['path'] ?? '' ) ) );
	if ( ! in_array( $f['kind'] ?? '', array( 'file', 'mu' ), true ) || preg_match( '/^(?:wp-config|\.env|\.htpasswd|auth\.json)|\.(?:ini|env|sql|log|json|ya?ml|key|pem|txt|csv|xml)$/', $name ) ) {
		return array();
	}
	$names = '(?:pass(?:wd|word|phrase)?|pwd|secret|token|api_?key|private_?key|access_?key|auth_?key|secure_auth|logged_in|nonce|salt|credentials?|[a-z0-9_]+_(?:key|salt))';
	$out   = array();
	foreach ( (array) ( $f['evidence'] ?? array() ) as $n => $line ) {
		$safe = preg_replace(
			array(
				// define( 'DB_PASSWORD', '...' ) and 'api_key' => '...' and $password = '...' (also when the line was cut).
				'/(\b[a-z0-9_]*' . $names . '[a-z0-9_]*[\'"]?\]?\s*(?:,|=>|=|:)\s*)([\'"])(?:(?!\2).)*(?:\2|$)/i',
				'/(\b(?:mysqli?_connect|new\s+(?:mysqli|PDO|wpdb))\s*\()[^)]*/i',
				'#(://[^/\s:@\'"]+:)[^@\s\'"]+@#',
				'/(\b(?:Bearer|Basic)\s+)[A-Za-z0-9._~+\/=-]{8,}/i',
				'/\b(?:sk|pk|rk|whsec)_(?:(?:live|test)_)?[A-Za-z0-9]{10,}|\bAKIA[A-Z0-9]{16}|\bAIza[\w-]{30,}|\bgh[pousr]_[A-Za-z0-9]{20,}/',
				'/[A-Z0-9._%+-]+@[A-Z0-9-]+(?:\.[A-Z0-9-]+)*\.[A-Z]{2,}/i',
			),
			array( '$1$2***$2', '$1***', '$1***@', '$1***', '***', '***@***' ),
			(string) $line
		);
		if ( null !== $safe ) {
			$out[ $n ] = $safe;
		}
	}
	return $out;
}

/**
 * What is shared with the Keel team about a finding: never the whole file, only the matched lines.
 *
 * @param array $f Finding.
 * @return array
 */
function keel_fscan_share( $f ) {
	$path = (string) ( $f['path'] ?? '' );
	return array(
		'kind'     => (string) ( $f['kind'] ?? '' ),
		'severity' => (string) ( $f['severity'] ?? '' ),
		'title'    => (string) ( $f['title'] ?? '' ),
		'why'      => (string) ( $f['why'] ?? '' ),
		'rules'    => array_values( (array) ( $f['rules'] ?? array() ) ),
		'path'     => $path,
		'file'     => basename( $path ),
		'hash'     => (string) ( $f['hash'] ?? '' ),
		'size'     => (int) ( $f['size'] ?? 0 ),
		'sig'      => (string) ( $f['sig'] ?? keel_fscan_sig( $f ) ),
		'lines'    => keel_fscan_share_lines( $f ),
	);
}

/**
 * Files and matches the Keel team confirmed as safe: { files: { sha256: 1 }, sigs: { md5: 1 } }.
 *
 * @return array
 */
function keel_fscan_safe_list() {
	static $list = null;
	if ( null === $list ) {
		$saved = get_option( 'keel_malware_safe', array() );
		$list  = array(
			'files' => array_fill_keys( (array) ( $saved['files'] ?? array() ), 1 ),
			'sigs'  => array_fill_keys( (array) ( $saved['sigs'] ?? array() ), 1 ),
		);
	}
	return $list;
}

/**
 * Download the safe list from keelwp.com (at most twice a day, only while the site talks to the hub).
 */
function keel_fscan_safe_refresh() {
	if ( get_transient( 'keel_malware_safe_fresh' ) || ( function_exists( 'keel_hub_off' ) && keel_hub_off() ) || ! function_exists( 'keel_telemetry_state' ) || empty( keel_telemetry_state()['enabled'] ) ) {
		return;
	}
	set_transient( 'keel_malware_safe_fresh', 1, 12 * HOUR_IN_SECONDS );
	$url      = preg_replace( '#/report$#', '/malware-safe', KEEL_HUB_URL );
	$response = wp_remote_get( $url, array( 'timeout' => 8 ) );
	$data     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $data ) ) {
		return;
	}
	$clean = function ( $list, $len ) {
		return array_values( array_filter( array_map( 'strtolower', (array) $list ), function ( $h ) use ( $len ) { return (bool) preg_match( '/^[a-f0-9]{' . $len . '}$/', $h ); } ) );
	};
	update_option( 'keel_malware_safe', array( 'files' => $clean( $data['files'] ?? array(), 64 ), 'sigs' => $clean( $data['sigs'] ?? array(), 32 ), 'at' => time() ), false );
}

// Rules.

/**
 * Detection rules: id => [ kinds, pattern, severity, confidence, title, extra ].
 *
 * @return array
 */
function keel_fscan_rules() {
	static $rules = null;
	if ( null !== $rules ) {
		return $rules;
	}
	$titles = keel_fscan_rule_titles();
	$rules  = array();
	foreach ( keel_fscan_data()['rules'] as $id => $rule ) {
		$rules[ $id ] = array( $rule['kinds'], $rule['pattern'], $rule['severity'], $rule['confidence'], $titles[ $id ] ?? $id, array_intersect_key( $rule, array( 'min' => 1, 'also' => 1 ) ) );
	}
	return $rules;
}

/**
 * What each rule means, in plain words.
 *
 * @return array Rule => text.
 */
function keel_fscan_rule_titles() {
	return array(
		'eicar' => __( 'EICAR antivirus test file (harmless, used to test scanners)', 'keel-speed-security' ),
		'php_eval_decode' => __( 'Runs hidden (encoded) code', 'keel-speed-security' ),
		'php_exec_input' => __( 'Runs commands sent by a visitor (backdoor)', 'keel-speed-security' ),
		'php_input_call' => __( 'Calls a function named by the visitor (backdoor)', 'keel-speed-security' ),
		'php_create_func' => __( 'Builds code from visitor input (backdoor)', 'keel-speed-security' ),
		'php_secret_switch' => __( 'Secret switch that logs someone in or runs code', 'keel-speed-security' ),
		'php_shell' => __( 'Known web shell (gives an attacker full control)', 'keel-speed-security' ),
		'php_wpvcd' => __( 'WP-VCD malware', 'keel-speed-security' ),
		'php_remote_include' => __( 'Loads PHP code from another website', 'keel-speed-security' ),
		'php_include_odd' => __( 'Runs PHP hidden in an image or another file', 'keel-speed-security' ),
		'php_remote_write' => __( 'Downloads code from the internet and saves it', 'keel-speed-security' ),
		'php_hidden_func' => __( 'Hides a dangerous function name in a variable', 'keel-speed-security' ),
		'php_chr_chain' => __( 'Builds hidden words letter by letter', 'keel-speed-security' ),
		'php_hex_words' => __( 'Text hidden in hex codes', 'keel-speed-security' ),
		'php_preg_e' => __( 'Old preg_replace /e trick that runs code', 'keel-speed-security' ),
		'php_goto_maze' => __( 'Scrambled code (a maze of goto jumps)', 'keel-speed-security' ),
		'php_long_blob' => __( 'Very long block of encoded text', 'keel-speed-security' ),
		'php_eval_var' => __( 'Runs code stored in a variable', 'keel-speed-security' ),
		'php_hide_user' => __( 'Hides a user from the Users list', 'keel-speed-security' ),
		'php_make_admin' => __( 'Creates an administrator account', 'keel-speed-security' ),
		'php_uploader' => __( 'Accepts file uploads directly', 'keel-speed-security' ),
		'js_eval_decode' => __( 'Runs hidden JavaScript', 'keel-speed-security' ),
		'js_write_decode' => __( 'Writes hidden code into the page', 'keel-speed-security' ),
		'js_charcodes' => __( 'JavaScript hidden as numbers', 'keel-speed-security' ),
		'js_hidden_iframe' => __( 'Invisible iframe (loads another site in secret)', 'keel-speed-security' ),
		'js_search_redirect' => __( 'Sends visitors from search engines to another site', 'keel-speed-security' ),
		'js_skimmer' => __( 'Possible card skimmer: reads card fields and sends them away', 'keel-speed-security' ),
		'js_miner' => __( 'Crypto miner (uses visitors\' computers)', 'keel-speed-security' ),
		'js_scrambled' => __( 'Scrambled JavaScript (often malware, sometimes a protected script)', 'keel-speed-security' ),
		'spam_hidden_links' => __( 'Hidden links (SEO spam)', 'keel-speed-security' ),
		'spam_words' => __( 'Spam words (pharma, casino, replicas)', 'keel-speed-security' ),
		'ht_prepend' => __( 'Loads a PHP file before every page', 'keel-speed-security' ),
		'ht_image_php' => __( 'Lets images run as PHP', 'keel-speed-security' ),
		'ht_redirect' => __( 'Sends search or phone visitors to another site', 'keel-speed-security' ),
		'ht_error_remote' => __( 'Error pages point to another website', 'keel-speed-security' ),
		'ini_prepend' => __( 'Loads a PHP file before every page', 'keel-speed-security' ),
	);
}

/**
 * The detection patterns (data/scan-rules.json). They must be exactly as released: a scan without
 * them, or with changed ones, would miss things and still say "nothing found".
 *
 * @return array
 * @throws RuntimeException When the file is missing or was changed.
 */
function keel_fscan_data() {
	static $data = null;
	if ( null === $data ) {
		$text = (string) keel_read_file( KEEL_DIR . '/data/scan-rules.json' );
		$json = hash_equals( KEEL_SCAN_RULES_SHA256, hash( 'sha256', $text ) ) ? json_decode( $text, true ) : null;
		if ( ! is_array( $json ) || empty( $json['rules'] ) ) {
			throw new RuntimeException( esc_html__( 'The detection rules (data/scan-rules.json) are missing or were changed. Install Keel again, then scan.', 'keel-speed-security' ) );
		}
		$data = $json;
	}
	return $data;
}

/**
 * Whether the detection rules can be used.
 *
 * @return bool
 */
function keel_fscan_ready() {
	try {
		return (bool) keel_fscan_data();
	} catch ( RuntimeException $e ) {
		return false;
	}
}

/**
 * Run the rules on some content.
 *
 * @param string $content Content.
 * @param string $kind Php | js | html | htaccess | ini | db.
 * @return array [ { rule, title, severity, confidence, lines[] } ].
 */
function keel_fscan_match( $content, $kind ) {
	$hits = array();
	if ( '' === $content ) {
		return $hits;
	}
	foreach ( keel_fscan_rules() as $id => $rule ) {
		if ( ! in_array( $kind, $rule[0], true ) ) {
			continue;
		}
		$extra = $rule[5] ?? array();
		$count = preg_match_all( $rule[1], $content, $m, PREG_OFFSET_CAPTURE );
		if ( ! $count || $count < (int) ( $extra['min'] ?? 1 ) ) {
			continue;
		}
		if ( ! empty( $extra['also'] ) && ! preg_match( $extra['also'], $content ) ) {
			continue;
		}
		$lines = array();
		foreach ( array_slice( $m[0], 0, 5 ) as $match ) {
			$lines[] = substr_count( $content, "\n", 0, (int) $match[1] ) + 1;
		}
		$hits[] = array( 'rule' => $id, 'title' => $rule[4], 'severity' => $rule[2], 'confidence' => $rule[3], 'lines' => array_values( array_unique( $lines ) ) );
	}
	return $hits;
}

/**
 * Severity order (higher is worse).
 *
 * @param string $severity Severity.
 * @return int
 */
function keel_fscan_rank( $severity ) {
	$order = array( 'info' => 0, 'low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4 );
	return $order[ $severity ] ?? 0;
}

/**
 * Where Keel's stylesheets come from, for the Content-Security-Policy of the file viewer.
 *
 * @return string
 */
function keel_fscan_style_origin() {
	$parts = wp_parse_url( KEEL_URI );
	if ( empty( $parts['host'] ) ) {
		return "'self'";
	}
	return ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( empty( $parts['port'] ) ? '' : ':' . (int) $parts['port'] );
}

/**
 * Labels.
 *
 * @return array
 */
function keel_fscan_labels() {
	return array(
		'critical' => __( 'Critical', 'keel-speed-security' ),
		'high'     => __( 'High', 'keel-speed-security' ),
		'medium'   => __( 'Medium', 'keel-speed-security' ),
		'low'      => __( 'Low', 'keel-speed-security' ),
		'info'     => __( 'Info', 'keel-speed-security' ),
	);
}

/**
 * Evidence lines (trimmed) from content.
 *
 * @param string $content Content.
 * @param int[]  $lines Line numbers.
 * @return array [ line => text ].
 */
function keel_fscan_evidence( $content, $lines ) {
	$all = explode( "\n", $content );
	$out = array();
	foreach ( array_slice( $lines, 0, 4 ) as $n ) {
		$text = trim( (string) ( $all[ $n - 1 ] ?? '' ) );
		if ( strlen( $text ) > 180 ) {
			$text = substr( $text, 0, 180 ) . '…';
		}
		$out[ (string) $n ] = wp_check_invalid_utf8( $text, true );
	}
	return $out;
}

// Scan: start, steps, phases.

/**
 * The scan state.
 *
 * @return array
 */
function keel_fscan_state() {
	return (array) get_option( KEEL_FSCAN_STATE, array() );
}

/**
 * Save the scan state.
 *
 * @param array $state State.
 */
function keel_fscan_save_state( $state ) {
	update_option( KEEL_FSCAN_STATE, $state, false );
}

/**
 * Whether a scan is running (or paused).
 *
 * @return bool
 */
function keel_fscan_busy() {
	return in_array( keel_fscan_state()['status'] ?? '', array( 'running', 'paused' ), true );
}

/**
 * Start a scan.
 *
 * @param string $by Manual | schedule.
 * @return array State.
 */
function keel_fscan_start( $by = 'manual', $wide = null ) {
	$old = keel_fscan_state();
	if ( in_array( $old['status'] ?? '', array( 'running', 'paused' ), true ) ) {
		return $old;
	}
	keel_fscan_safe_refresh();
	$roots = keel_fscan_roots( $wide );
	$state = array(
		'id'       => time(),
		'status'   => 'running',
		'by'       => $by,
		'started'  => time(),
		'finished' => 0,
		'phase'    => 'list',
		'stack'    => $roots,
		'listed'   => 0,
		'offset'   => 0,
		'plugins'  => array(),
		'cursor'   => array( 'table' => 0, 'id' => 0 ),
		'files'    => 0,
		'bytes'    => 0,
		'step'     => 0,
		'roots'    => array_map( 'keel_fscan_rel_root', $roots ),
		'coverage' => array( 'large' => array(), 'unreadable' => 0, 'no_checksums' => array(), 'excluded' => keel_fscan_excluded(), 'skipped_dirs' => array() ),
		'found'    => array(),
	);
	// The file list grows while listing; start empty.
	keel_filesystem()->put_contents( keel_fscan_dir() . '/list.txt', '' );
	keel_fscan_write_json( 'found.json', array() );
	keel_fscan_save_state( $state );
	keel_fscan_kick();
	return $state;
}

/**
 * How a scanned folder is shown.
 *
 * @param string $dir Folder.
 * @return string
 */
function keel_fscan_rel_root( $dir ) {
	return $dir === keel_fscan_account_root() ? $dir . ' ' . __( '(the whole hosting account)', 'keel-speed-security' ) : $dir;
}

/**
 * Folders the scan starts from: the site folder, and wp-content when it lives elsewhere.
 *
 * @return string[]
 */
function keel_fscan_roots( $wide = null ) {
	$abs     = wp_normalize_path( untrailingslashit( keel_wp_dir() ) );
	$content = wp_normalize_path( keel_content_dir() );
	$wide    = null === $wide ? 'account' === keel_setting( 'malware_scope' ) : (bool) $wide;
	$account = $wide ? keel_fscan_account_root() : '';
	if ( $account ) {
		// The whole account; wp-content is listed on its own only when it lives outside it.
		return 0 === strpos( $content . '/', $account . '/' ) ? array( $account ) : array( $account, $content );
	}
	return 0 === strpos( $content . '/', $abs . '/' ) ? array( $abs ) : array( $abs, $content );
}

/**
 * Absolute path of a stored relative path.
 *
 * @param string $rel Relative path (from keel_fscan_rel()).
 * @return string
 */
function keel_fscan_abs( $rel ) {
	if ( 0 === strpos( $rel, '~/' ) && keel_fscan_account_root() ) {
		return keel_fscan_account_root() . '/' . substr( $rel, 2 );
	}
	$abs     = wp_normalize_path( keel_wp_dir() );
	$content = wp_normalize_path( keel_content_dir() );
	if ( 0 === strpos( $rel, 'wp-content/' ) && 0 !== strpos( $content . '/', $abs ) ) {
		return $content . '/' . substr( $rel, 11 );
	}
	return $abs . $rel;
}

/**
 * Make sure the background runner will continue the scan.
 */
function keel_fscan_kick() {
	if ( ! wp_next_scheduled( KEEL_FSCAN_BG ) ) {
		wp_schedule_single_event( time() + 60, KEEL_FSCAN_BG );
	}
}

add_action(
	KEEL_FSCAN_BG,
	function () {
		$state = keel_fscan_state();
		if ( 'running' !== ( $state['status'] ?? '' ) ) {
			return;
		}
		// The admin page drives the scan while it is open.
		if ( time() - (int) ( $state['step'] ?? 0 ) > 45 ) {
			$end = time() + 25;
			do {
				$state = keel_fscan_step();
			} while ( 'running' === ( $state['status'] ?? '' ) && time() < $end );
		}
		if ( 'running' === ( keel_fscan_state()['status'] ?? '' ) ) {
			keel_fscan_kick();
		}
	}
);

/**
 * Excluded paths (setting), relative to the site folder.
 *
 * @return string[]
 */
function keel_fscan_excluded() {
	$list = preg_split( '/[\r\n]+/', (string) keel_setting( 'malware_exclude' ) );
	return array_values( array_filter( array_map( function ( $p ) { return trim( wp_normalize_path( (string) $p ), '/ ' ); }, (array) $list ) ) );
}

/**
 * Run one step of the scan (at most malware_batch seconds).
 *
 * @return array State.
 */
function keel_fscan_step( $budget = 0 ) {
	$state = keel_fscan_state();
	if ( 'running' !== ( $state['status'] ?? '' ) ) {
		return $state;
	}
	if ( get_transient( 'keel_malware_lock' ) ) {
		return $state;
	}
	set_transient( 'keel_malware_lock', 1, 90 );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- long job (scan) on hosts with a short time limit.
	}
	$budget = $budget ? $budget : max( 3, min( 25, (int) keel_setting( 'malware_batch' ) ) );
	$end    = microtime( true ) + $budget;
	$GLOBALS['keel_malware_recent'] = array();
	$found  = keel_fscan_read_json( 'found.json' );

	try {
		keel_fscan_data(); // Stops here when the rules cannot be trusted.
		while ( microtime( true ) < $end && 'running' === $state['status'] ) {
			switch ( $state['phase'] ) {
				case 'list':
					keel_fscan_phase_list( $state, $end );
					break;
				case 'checksums':
					keel_fscan_phase_checksums( $state, $end );
					break;
				case 'files':
					keel_fscan_phase_files( $state, $found, $end );
					break;
				case 'database':
					keel_fscan_phase_database( $state, $found, $end );
					break;
				case 'system':
					keel_fscan_phase_system( $state, $found );
					break;
				default:
					keel_fscan_finish( $state, $found );
					break 2;
			}
		}
	} catch ( Throwable $e ) {
		$state['status'] = 'failed';
		$state['error']  = $e->getMessage();
	}

	$state['step'] = time();
	if ( ! empty( $GLOBALS['keel_malware_recent'] ) ) {
		$state['recent'] = array_slice( $GLOBALS['keel_malware_recent'], -14 );
	}
	$state['threats'] = count( array_filter( $found, function ( $f ) { return keel_fscan_rank( $f['severity'] ) >= 3; } ) );
	if ( 'done' !== $state['status'] ) {
		keel_fscan_write_json( 'found.json', $found );
	}
	keel_fscan_save_state( $state );
	delete_transient( 'keel_malware_lock' );
	return $state;
}

/**
 * Whether a folder is skipped while listing.
 *
 * @param string $dir Absolute, normalized.
 * @param array  $skip Excluded relative paths.
 * @return string Reason, '' = scan it.
 */
function keel_fscan_skip_dir( $dir, $skip ) {
	$name = basename( $dir );
	if ( in_array( $name, array( '.git', '.svn', '.hg', 'node_modules' ), true ) ) {
		return $name;
	}
	$account = keel_fscan_account_root();
	if ( $account && dirname( $dir ) === $account && in_array( $name, array( 'mail', 'Maildir', '.trash', 'virtfs', '.cpanel', '.cagefs', 'logs', 'access-logs', '.spamassassin', 'etc', 'ssl', '.ssh', '.gnupg' ), true ) ) {
		return 'account';
	}
	$rel = keel_fscan_rel( $dir );
	foreach ( $skip as $path ) {
		if ( $rel === $path || 0 === strpos( $rel . '/', $path . '/' ) ) {
			return 'excluded';
		}
	}
	$own = wp_normalize_path( keel_fscan_dir() );
	if ( $dir === $own ) {
		return 'keel-speed-security';
	}
	// Keel's own quarantine and backups (zips, compressed copies).
	if ( preg_match( '#/(?:(?:keel|mp)-malware-[a-z0-9]{12}|(?:keel|mp)-backups-[a-z0-9]{16}|(?:keel|mp)-firewall)$#', $dir ) ) {
		return 'keel-speed-security';
	}
	return '';
}

/**
 * Phase 1: list every file (folder by folder, resumable).
 *
 * @param array $state State (by reference).
 * @param float $end Deadline.
 */
function keel_fscan_phase_list( &$state, $end ) {
	$skip  = keel_fscan_excluded();
	$list  = keel_fscan_dir() . '/list.txt';
	$lines = '';
	$seen  = 0;
	while ( $state['stack'] && microtime( true ) < $end ) {
		$dir     = array_pop( $state['stack'] );
		$GLOBALS['keel_malware_recent'][] = keel_fscan_rel( $dir ) . '/';
		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable folders are counted below.
		if ( false === $entries ) {
			++$state['coverage']['unreadable'];
			continue;
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$path = $dir . '/' . $entry;
			if ( is_link( $path ) ) {
				continue;
			}
			if ( is_dir( $path ) ) {
				$why = keel_fscan_skip_dir( $path, $skip );
				if ( '' === $why ) {
					$state['stack'][] = $path;
				} elseif ( 'excluded' === $why && count( $state['coverage']['skipped_dirs'] ) < 50 ) {
					$state['coverage']['skipped_dirs'][] = keel_fscan_rel( $path );
				}
				continue;
			}
			$lines .= $path . "\n";
			++$seen;
		}
	}
	if ( '' !== $lines ) {
		file_put_contents( $list, $lines, FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- appending to our own list.
	}
	$state['listed'] += $seen;
	if ( ! $state['stack'] ) {
		$state['phase'] = 'checksums';
	}
}

/**
 * Phase 2: official checksums.
 *
 * @param array $state State (by reference).
 * @param float $end Deadline.
 */
function keel_fscan_phase_checksums( &$state, $end ) {
	if ( ! isset( $state['core_done'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		global $wp_version;
		$sums = get_core_checksums( $wp_version, get_locale() ? get_locale() : 'en_US' );
		if ( ! is_array( $sums ) && 'en_US' !== get_locale() ) {
			$sums = get_core_checksums( $wp_version, 'en_US' );
		}
		keel_fscan_write_json( 'core.json', is_array( $sums ) ? $sums : array() );
		if ( ! is_array( $sums ) ) {
			$state['coverage']['no_checksums'][] = 'WordPress ' . $wp_version;
		}
		$state['core_done'] = 1;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$state['plugins'] = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( false !== strpos( $file, '/' ) ) {
				$state['plugins'][ dirname( $file ) ] = array( 'version' => (string) $data['Version'], 'name' => (string) $data['Name'], 'sums' => -1 );
			}
		}
		return;
	}
	foreach ( $state['plugins'] as $slug => $plugin ) {
		if ( -1 !== $plugin['sums'] ) {
			continue;
		}
		if ( microtime( true ) >= $end ) {
			return;
		}
		$response = wp_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $plugin['version'] ) . '.json', array( 'timeout' => 8 ) );
		$data     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$files    = ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) && is_array( $data['files'] ?? null ) ) ? $data['files'] : null;
		if ( $files ) {
			$sums = array();
			foreach ( $files as $path => $hashes ) {
				$sums[ $path ] = array_values( (array) ( $hashes['sha256'] ?? array() ) );
			}
			keel_fscan_write_json( 'sums-' . sanitize_file_name( $slug ) . '.json', $sums );
			$state['plugins'][ $slug ]['sums'] = 1;
		} else {
			$state['plugins'][ $slug ]['sums'] = 0;
			$state['coverage']['no_checksums'][] = $plugin['name'];
		}
	}
	$state['phase'] = 'files';
}

/**
 * What a file is: { area, item, sub } from its path.
 *
 * @param string $rel Relative path.
 * @return array
 */
function keel_fscan_where( $rel ) {
	static $bases = null;
	if ( null === $bases ) {
		$bases = array(
			'content' => trim( keel_fscan_rel( keel_content_dir() ), '/' ),
			'areas'   => array(
				'plugins' => trim( keel_fscan_rel( keel_plugins_dir() ), '/' ),
				'mu'      => trim( keel_fscan_rel( keel_mu_plugins_dir() ), '/' ),
				'themes'  => trim( keel_fscan_rel( get_theme_root() ), '/' ),
				'uploads' => trim( keel_fscan_rel( function_exists( 'keel_uploads_base' ) ? keel_uploads_base() : wp_get_upload_dir()['basedir'] ), '/' ),
			),
		);
	}
	$content = $bases['content'];
	foreach ( $bases['areas'] as $area => $base ) {
		if ( 0 === strpos( $rel, $base . '/' ) ) {
			$sub  = substr( $rel, strlen( $base ) + 1 );
			$item = false !== strpos( $sub, '/' ) ? strstr( $sub, '/', true ) : '';
			return array( 'area' => $area, 'item' => $item, 'sub' => '' !== $item ? substr( $sub, strlen( $item ) + 1 ) : $sub );
		}
	}
	if ( 0 === strpos( $rel, 'wp-admin/' ) || 0 === strpos( $rel, 'wp-includes/' ) ) {
		return array( 'area' => 'core', 'item' => '', 'sub' => $rel );
	}
	if ( 0 === strpos( $rel, $content . '/' ) ) {
		$sub = substr( $rel, strlen( $content ) + 1 );
		return array( 'area' => false === strpos( $sub, '/' ) ? 'content_root' : 'content', 'item' => '', 'sub' => $sub );
	}
	return array( 'area' => false === strpos( $rel, '/' ) ? 'root' : 'other', 'item' => '', 'sub' => $rel );
}

/**
 * Kind of content for the rules, from the file name ('' = not code).
 *
 * @param string $name File name.
 * @return string
 */
function keel_fscan_kind( $name ) {
	$name = strtolower( $name );
	if ( '.htaccess' === $name ) {
		return 'htaccess';
	}
	if ( in_array( $name, array( '.user.ini', 'php.ini' ), true ) ) {
		return 'ini';
	}
	$ext = pathinfo( $name, PATHINFO_EXTENSION );
	if ( in_array( $ext, array( 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'inc', 'suspected' ), true ) ) {
		return 'php';
	}
	if ( in_array( $ext, array( 'js', 'mjs' ), true ) ) {
		return 'js';
	}
	if ( in_array( $ext, array( 'html', 'htm', 'svg' ), true ) ) {
		return 'html';
	}
	return '';
}

/**
 * Phase 3: read the files.
 *
 * @param array $state State (by reference).
 * @param array $found Findings (by reference).
 * @param float $end Deadline.
 */
function keel_fscan_phase_files( &$state, &$found, $end ) {
	$list = keel_fscan_dir() . '/list.txt';
	$fh   = fopen( $list, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading our own list line by line.
	if ( ! $fh ) {
		throw new RuntimeException( 'The file list could not be read.' );
	}
	fseek( $fh, (int) $state['offset'] );
	if ( ! function_exists( '_get_dropins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$core    = null;
	$sums    = array();
	$next    = array();
	$dropins = array_keys( _get_dropins() );
	$max      = max( 1, (int) keel_setting( 'malware_max_size' ) ) * MB_IN_BYTES;
	$own      = wp_normalize_path( KEEL_DIR ) . '/';
	while ( microtime( true ) < $end ) {
		$line = fgets( $fh );
		if ( false === $line ) {
			$state['phase'] = 'database';
			break;
		}
		$path = rtrim( $line, "\r\n" );
		if ( '' === $path || ! is_file( $path ) ) {
			continue;
		}
		if ( false !== strpos( $path, '/cache/' ) && 'php' !== keel_fscan_kind( basename( $path ) ) ) {
			continue;
		}
		++$state['files'];
		$rel   = keel_fscan_rel( $path );
		$GLOBALS['keel_malware_recent'][] = $rel;
		if ( count( $GLOBALS['keel_malware_recent'] ) > 40 ) {
			array_shift( $GLOBALS['keel_malware_recent'] );
		}
		$where = keel_fscan_where( $rel );
		$name  = basename( $path );
		$kind  = keel_fscan_kind( $name );
		$size  = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$ext   = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		// Official files: a match means nothing to read.
		if ( 'core' === $where['area'] || ( 'root' === $where['area'] && 'wp-config.php' !== $name && 'php' === $kind ) ) {
			if ( null === $core ) {
				$core = keel_fscan_read_json( 'core.json' );
			}
			if ( $core && isset( $core[ $rel ] ) ) {
				if ( @md5_file( $path ) === $core[ $rel ] ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				keel_fscan_add_file( $found, $path, $rel, $where, 'modified', 'core', $kind, $max );
				continue;
			}
			if ( $core && 'core' === $where['area'] && 'php' === $kind ) {
				keel_fscan_add_file( $found, $path, $rel, $where, 'unknown_core', '', $kind, $max );
				continue;
			}
			if ( $core && 'root' === $where['area'] ) {
				keel_fscan_add_file( $found, $path, $rel, $where, 'unknown_root', '', $kind, $max );
				continue;
			}
		}
		// The "Silence is golden" files WordPress ships inside wp-content.
		if ( 'index.php' === $name && preg_match( '#^wp-content/(?:plugins/|themes/)?index\.php$#', $rel ) ) {
			if ( null === $core ) {
				$core = keel_fscan_read_json( 'core.json' );
			}
			if ( isset( $core[ $rel ] ) ) {
				if ( @md5_file( $path ) === $core[ $rel ] ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				keel_fscan_add_file( $found, $path, $rel, $where, 'modified', 'core', $kind, $max );
				continue;
			}
		}
		// Keel's own plugins and theme: the checksums.json they ship with.
		$manifest = keel_fscan_manifest( $where );
		if ( null !== $manifest ) {
			if ( 'checksums.json' === $where['sub'] ) {
				continue;
			}
			$shipped = $manifest[ $where['sub'] ] ?? null;
			if ( null !== $shipped ) {
				if ( @hash_file( 'sha256', $path ) === $shipped ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				keel_fscan_add_file( $found, $path, $rel, $where, 'modified', 'keel-speed-security', $kind, $max );
				continue;
			}
			if ( 'php' === $kind ) {
				keel_fscan_add_file( $found, $path, $rel, $where, 'unknown_plugin', '', $kind, $max );
				continue;
			}
		}
		if ( 'plugins' === $where['area'] && '' !== $where['item'] && 1 === ( $state['plugins'][ $where['item'] ]['sums'] ?? 0 ) ) {
			if ( ! isset( $sums[ $where['item'] ] ) ) {
				$sums[ $where['item'] ] = keel_fscan_read_json( 'sums-' . sanitize_file_name( $where['item'] ) . '.json' );
			}
			$official = $sums[ $where['item'] ][ $where['sub'] ] ?? null;
			if ( null !== $official ) {
				if ( in_array( @hash_file( 'sha256', $path ), $official, true ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				keel_fscan_add_file( $found, $path, $rel, $where, 'modified', 'plugin', $kind, $max );
				continue;
			}
			if ( 'php' === $kind ) {
				keel_fscan_add_file( $found, $path, $rel, $where, 'unknown_plugin', '', $kind, $max );
				continue;
			}
		}

		// Other WordPress sites in the hosting account: unchanged official files need no reading.
		if ( 'other' === $where['area'] && in_array( $kind, array( 'php', 'js', 'html' ), true ) && keel_fscan_other_official( $path, $rel ) ) {
			continue;
		}

		// PHP where only media belongs, and PHP hidden in images anywhere.
		$image = in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'ico', 'webp', 'bmp', 'pdf', 'svg' ), true );
		if ( $image || ( 'uploads' === $where['area'] && '' === $kind ) ) {
			$php = keel_fscan_php_in_media( $path, $size );
			if ( '' !== $php ) {
				keel_fscan_add_file( $found, $path, $rel, $where, 'disguised', '', 'php', $max, 'strong' === $php ? ( $image ? 'critical' : 'high' ) : 'medium' );
				continue;
			}
			if ( 'svg' !== $ext ) {
				continue;
			}
		}
		if ( '' === $kind ) {
			continue;
		}
		if ( 'uploads' === $where['area'] && 'php' === $kind ) {
			keel_fscan_add_file( $found, $path, $rel, $where, 'uploads_php', '', $kind, $max );
			continue;
		}
		if ( 'content_root' === $where['area'] && 'php' === $kind && ! in_array( $name, $dropins, true ) && 'index.php' !== $name ) {
			keel_fscan_add_file( $found, $path, $rel, $where, 'unknown_content', '', $kind, $max );
			continue;
		}
		// Keel's own files hold the patterns it looks for; only changes count.
		$is_own = ( 0 === strpos( wp_normalize_path( $path ), $own ) || keel_fscan_is_keel( $where ) ) && null === $manifest;
		if ( ! $is_own ) {
			keel_fscan_add_file( $found, $path, $rel, $where, 'rules', '', $kind, $max );
		}
		// Baseline for code no official checksum covers.
		if ( in_array( $kind, array( 'php', 'js' ), true ) ) {
			$md5 = @md5_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable files are listed in the coverage notes.
			if ( false !== $md5 ) {
				$next[ $rel ] = $size . ':' . substr( $md5, 0, 12 );
			}
		}
		if ( $size > $max ) {
			$state['coverage']['large'][] = $rel;
		}
	}
	if ( ! empty( $GLOBALS['keel_malware_unreadable'] ) ) {
		$state['coverage']['locked'] = array_slice( array_merge( (array) ( $state['coverage']['locked'] ?? array() ), $GLOBALS['keel_malware_unreadable'] ), 0, 100 );
		$GLOBALS['keel_malware_unreadable'] = array();
	}
	$state['offset'] = ftell( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	if ( $next ) {
		$pending = keel_fscan_read_json( 'baseline-next.json' );
		keel_fscan_write_json( 'baseline-next.json', array_merge( $pending, $next ) );
	}
}

/**
 * Read a file and record what it is (when there is something to say).
 *
 * @param array  $found Findings (by reference).
 * @param string $path Absolute path.
 * @param string $rel Relative path.
 * @param array  $where From keel_fscan_where().
 * @param string $why
 * @param string $official Core | plugin | ''.
 * @param string $kind Rules kind.
 * @param int    $max Size limit.
 * @param string $severity Forced severity (disguised).
 */
function keel_fscan_add_file( &$found, $path, $rel, $where, $why, $official, $kind, $max, $severity = '' ) {
	$size    = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$content = '';
	$hits    = array();
	if ( $size <= $max ) {
		$raw = keel_read_file( $path );
		if ( false === $raw ) {
			// Locked (often by the server's antivirus, which is itself a sign) or no permission.
			$GLOBALS['keel_malware_unreadable'][] = $rel;
			return;
		}
		$content = (string) $raw;
		$hits    = keel_fscan_match( $content, $kind ? $kind : 'php' );
	}
	$titles = array(
		'modified'        => 'core' === $official ? __( 'WordPress core file changed', 'keel-speed-security' ) : ( 'keel-speed-security' === $official ? __( 'Keel file differs from the copy Keel shipped', 'keel-speed-security' ) : __( 'Plugin file differs from the official copy', 'keel-speed-security' ) ),
		'unknown_core'    => __( 'Unknown PHP file in WordPress core folders', 'keel-speed-security' ),
		'unknown_root'    => __( 'Unknown PHP file in the site folder', 'keel-speed-security' ),
		'unknown_plugin'  => __( 'PHP file the official plugin does not have', 'keel-speed-security' ),
		'unknown_content' => __( 'Unknown PHP file in wp-content', 'keel-speed-security' ),
		'uploads_php'     => __( 'PHP file in uploads (only media belongs there)', 'keel-speed-security' ),
		'disguised'       => __( 'PHP code hidden in a media file', 'keel-speed-security' ),
	);
	$base = array(
		'modified'        => array( 'core' === $official ? 'high' : 'medium', 'medium' ),
		'unknown_core'    => array( 'high', 'medium' ),
		'unknown_root'    => array( 'medium', 'low' ),
		'unknown_plugin'  => array( 'medium', 'low' ),
		'unknown_content' => array( 'medium', 'low' ),
		'uploads_php'     => array( 'high', 'medium' ),
		'disguised'       => array( $severity ? $severity : 'critical', 'high' ),
	);
	if ( 'uploads_php' === $why ) {
		$plain = trim( (string) preg_replace( '#<\?php|\?>|/\*.*?\*/|//[^\n]*|\#[^\n]*#s', '', $content ) );
		if ( $size <= 600 && '' === $plain ) {
			return; // "Silence is golden" index files written by plugins.
		}
		if ( preg_match( '#/(?:cache|[a-z0-9_-]*-cache|wpml|twig)/#i', '/' . $rel ) && ! $hits ) {
			$base['uploads_php'] = array( 'low', 'low' );
		}
	}
	if ( $hits && in_array( $kind, array( 'htaccess', 'ini' ), true ) && preg_match( '/auto_(?:prepend|append)_file[^\n]*(?:wordfence-waf|ninjafirewall|nfwlog|malcare|aios-bootstrap|sucuri|bv_?waf)/i', $content ) ) {
		$hits = array_values( array_filter( $hits, function ( $h ) { return ! in_array( $h['rule'], array( 'ht_prepend', 'ini_prepend' ), true ); } ) );
	}
	if ( 'rules' === $why && ! $hits ) {
		return;
	}
	$evidence = $content ? keel_fscan_evidence( $content, array() ) : array();
	if ( 'disguised' === $why && preg_match( '/<\?(?:php\b|=)[\x20-\x7e\t\r\n]{6,240}/i', $content, $tag ) ) {
		$evidence = array( '0' => trim( (string) preg_replace( '/\s+/', ' ', $tag[0] ) ) );
	}
	$severity   = 'rules' === $why ? 'info' : $base[ $why ][0];
	$confidence = 'rules' === $why ? 'low' : $base[ $why ][1];
	$lines      = array();
	$titles_hit = array();
	$high_rules = 0;
	foreach ( $hits as $hit ) {
		if ( keel_fscan_rank( $hit['severity'] ) > keel_fscan_rank( $severity ) ) {
			$severity = $hit['severity'];
		}
		if ( 'high' === $hit['confidence'] ) {
			++$high_rules;
		}
		$titles_hit[] = $hit['title'];
		$lines        = array_merge( $lines, $hit['lines'] );
	}
	if ( $hits ) {
		$best       = max( array_map( function ( $h ) { return array( 'low' => 1, 'medium' => 2, 'high' => 3 )[ $h['confidence'] ]; }, $hits ) );
		$confidence = $high_rules || count( $hits ) >= 2 ? 'high' : ( 3 === $best ? 'high' : ( 2 === $best ? 'medium' : $confidence ) );
	}
	$title = $hits ? $titles_hit[0] : $titles[ $why ];
	if ( 'rules' !== $why && $hits ) {
		$title = $titles[ $why ] . ': ' . strtolower( $titles_hit[0] );
	}
	sort( $lines );
	keel_fscan_add(
		$found,
		array(
			'kind'       => 'file',
			'why'        => $why,
			'official'   => $official,
			'path'       => $rel,
			'area'       => $where['area'],
			'item'       => $where['item'],
			'sub'        => $where['sub'],
			'severity'   => $severity,
			'confidence' => $confidence,
			'title'      => $title,
			'reasons'    => array_values( array_unique( $titles_hit ) ),
			'rules'      => wp_list_pluck( $hits, 'rule' ),
			'evidence'   => $lines && $content && 'disguised' !== $why ? keel_fscan_evidence( $content, array_values( array_unique( $lines ) ) ) : $evidence,
			'hash'       => (string) @hash_file( 'sha256', $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			'size'       => $size,
			'too_big'    => $size > $max,
		)
	);
}

/**
 * Saved findings, without any in Keel's own code.
 *
 * @return array
 */
function keel_fscan_findings() {
	$all  = (array) get_option( KEEL_FSCAN_FINDINGS, array() );
	$keep = array_filter(
		$all,
		function ( $f ) {
			return ! ( 'file' === ( $f['kind'] ?? '' ) && 'rules' === ( $f['why'] ?? '' ) && array( 'spam_words' ) === array_values( (array) ( $f['rules'] ?? array() ) ) );
		}
	);
	foreach ( $keep as $id => $f ) {
		$keep[ $id ]['fix'] = keel_fscan_fix_kind( $f ); // Saved by an older version.
	}
	if ( count( $keep ) !== count( $all ) ) {
		update_option( KEEL_FSCAN_FINDINGS, $keep, false );
	}
	return $keep;
}

/**
 * The checksums a Keel plugin or theme ships with (checksums.json).
 *
 * @param array $where From keel_fscan_where().
 * @return array|null
 */
function keel_fscan_manifest( $where ) {
	static $cache = array();
	if ( ! keel_fscan_is_keel( $where ) ) {
		return null;
	}
	$key = $where['area'] . '/' . $where['item'];
	if ( ! array_key_exists( $key, $cache ) ) {
		$base          = 'plugins' === $where['area'] ? keel_plugins_dir() : get_theme_root();
		$file          = $base . '/' . $where['item'] . '/checksums.json';
		$data          = is_readable( $file ) ? json_decode( (string) keel_read_file( $file ), true ) : null;
		$cache[ $key ] = is_array( $data['files'] ?? null ) ? $data['files'] : null;
	}
	return $cache[ $key ];
}

/**
 * Whether a file belongs to Keel itself (the plugins, Keel Hub, the keelwp.com theme).
 *
 * @param array $where From keel_fscan_where().
 * @return bool
 */
function keel_fscan_is_keel( $where ) {
	$own = array(
		'plugins' => array( 'keel-speed-security', 'keel-pro', 'keel-speed-security', 'keel-hub', 'keel-agency-hub' ),
		'themes'  => array( 'keel-site' ),
	);
	return isset( $own[ $where['area'] ] ) && in_array( $where['item'], $own[ $where['area'] ], true );
}

/**
 * Store a finding (keyed, capped at 1000; accounts are always stored).
 *
 * @param array $found Findings (by reference).
 * @param array $finding Finding.
 */
function keel_fscan_add( &$found, $finding ) {
	$account = 'user' === $finding['kind'];
	if ( count( $found ) >= 1000 && ! $account ) {
		return;
	}
	$finding['sig'] = keel_fscan_sig( $finding );
	if ( 'file' === $finding['kind'] ) {
		$safe = keel_fscan_safe_list();
		if ( ! empty( $finding['hash'] ) && isset( $safe['files'][ $finding['hash'] ] ) ) {
			return; // Exactly this file.
		}
		// Only the same lines: other code in the file can be bad, so never for high or critical
		// findings, and never without lines (that would match every file of the kind).
		if ( isset( $safe['sigs'][ $finding['sig'] ] ) && ! empty( $finding['evidence'] ) && ! empty( $finding['rules'] ) && keel_fscan_rank( $finding['severity'] ) < 3 ) {
			return;
		}
	}
	$finding['id']   = substr( md5( $finding['kind'] . '|' . ( $finding['path'] ?? '' ) . '|' . ( $finding['ref'] ?? '' ) . '|' . implode( ',', (array) ( $finding['rules'] ?? array() ) ) . '|' . ( $finding['why'] ?? '' ) ), 0, 16 );
	$finding['fix']  = keel_fscan_fix_kind( $finding );
	$found[ $finding['id'] ] = $finding;
}

/**
 * Official WordPress checksums saved by the last scan.
 *
 * @return array
 */
function keel_fscan_core_sums() {
	static $sums = null;
	if ( null === $sums ) {
		$sums = keel_fscan_read_json( 'core.json' );
	}
	return $sums;
}

/**
 * Whether WordPress ships this file (and so it can be repaired from the official copy).
 *
 * @param string $rel Relative path.
 * @return bool
 */
function keel_fscan_is_core_file( $rel ) {
	return isset( keel_fscan_core_sums()[ $rel ] );
}

/**
 * Which cleaning action fits a finding: repair | quarantine | neutralize | edit | review.
 *
 * @param array $f Finding.
 * @return string
 */
function keel_fscan_fix_kind( $f ) {
	if ( 'file' === $f['kind'] ) {
		// A file WordPress ships: put the official copy back.
		if ( keel_fscan_is_core_file( (string) $f['path'] ) ) {
			return 'repair';
		}
		if ( 'modified' === ( $f['why'] ?? '' ) ) {
			return 'keel-speed-security' === ( $f['official'] ?? '' ) ? 'review' : 'repair';
		}
		// Only the site's own startup and server settings files are edited by hand.
		if ( in_array( (string) $f['path'], array( 'wp-config.php', 'index.php', '.htaccess', '.user.ini', 'php.ini' ), true ) || in_array( basename( (string) $f['path'] ), array( '.htaccess', '.user.ini', 'php.ini' ), true ) ) {
			return 'review';
		}
		return 'quarantine';
	}
	if ( in_array( $f['kind'], array( 'cron', 'user' ), true ) ) {
		return 'neutralize';
	}
	if ( 'mu' === $f['kind'] ) {
		return 'quarantine';
	}
	return 'db' === $f['kind'] ? 'edit' : 'review';
}

/**
 * Phase 4: database content.
 *
 * @param array $state State (by reference).
 * @param array $found Findings (by reference).
 * @param float $end Deadline.
 */
function keel_fscan_phase_database( &$state, &$found, $end ) {
	global $wpdb;
	$like   = keel_fscan_data()['database_words'];
	$tables = array(
		array( $wpdb->posts, 'ID', 'post_content', "post_status IN ('publish','draft','pending','private','future','inherit')" ),
		array( $wpdb->options, 'option_id', 'option_value', "option_name NOT LIKE '\\_transient%%' AND option_name NOT LIKE '\\_site\\_transient%%' AND option_name NOT LIKE 'keel\\_%%' AND option_name NOT LIKE 'mp\\_%%' AND option_name <> 'multipurpose_settings'" ),
		array( $wpdb->postmeta, 'meta_id', 'meta_value', "meta_key NOT LIKE '\\_oembed%%'" ),
		array( $wpdb->comments, 'comment_ID', 'comment_content', "comment_approved = '1'" ),
	);
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	while ( microtime( true ) < $end ) {
		$t = (int) $state['cursor']['table'];
		if ( ! isset( $tables[ $t ] ) ) {
			$state['phase'] = 'system';
			return;
		}
		list( $table, $key, $col, $where ) = $tables[ $t ];
		$ors  = implode( ' OR ', array_fill( 0, count( $like ), '%i LIKE %s' ) );
		$args = array( $key, $col, $table, $key, (int) $state['cursor']['id'] );
		foreach ( $like as $w ) {
			$args[] = $col;
			$args[] = '%' . $wpdb->esc_like( $w ) . '%';
		}
		$args[] = $key;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is one of the fixed conditions in $tables; $ors holds one placeholder pair per value.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT %i AS id, %i AS body FROM %i WHERE %i > %d AND ({$where}) AND ({$ors}) ORDER BY %i ASC LIMIT 200", $args ), ARRAY_A );
		if ( ! $rows ) {
			$state['cursor'] = array( 'table' => $t + 1, 'id' => 0 );
			continue;
		}
		foreach ( $rows as $row ) {
			$state['cursor']['id'] = (int) $row['id'];
			$body                  = (string) $row['body'];
			if ( is_serialized( $body ) ) {
				$body = str_replace( '\\"', '"', $body );
			}
			$hits = keel_fscan_match( $body, 'db' );
			if ( $t > 0 ) {
				$hits = array_values( array_filter( $hits, function ( $h ) { return 'high' === $h['confidence'] || 'js_skimmer' === $h['rule']; } ) );
			}
			if ( ! $hits ) {
				continue;
			}
			$severity = 'info';
			$lines    = array();
			foreach ( $hits as $hit ) {
				if ( keel_fscan_rank( $hit['severity'] ) > keel_fscan_rank( $severity ) ) {
					$severity = $hit['severity'];
				}
				$lines = array_merge( $lines, $hit['lines'] );
			}
			$label = '';
			if ( 0 === $t ) {
				$label = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} elseif ( 1 === $t ) {
				$label = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_id = %d", (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} elseif ( 2 === $t ) {
				$label = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->postmeta} WHERE meta_id = %d", (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			$where_names = array( __( 'Post or page', 'keel-speed-security' ), __( 'Setting (option)', 'keel-speed-security' ), __( 'Post data (meta)', 'keel-speed-security' ), __( 'Comment', 'keel-speed-security' ) );
			keel_fscan_add(
				$found,
				array(
					'kind'       => 'db',
					'table'      => $t,
					'ref'        => $t . ':' . (int) $row['id'],
					'path'       => $where_names[ $t ] . ' #' . (int) $row['id'] . ( '' !== $label ? ' (' . wp_strip_all_tags( $label ) . ')' : '' ),
					'area'       => 'database',
					'item'       => '',
					'severity'   => $severity,
					'confidence' => count( $hits ) > 1 ? 'high' : $hits[0]['confidence'],
					'title'      => $hits[0]['title'],
					'reasons'    => array_values( array_unique( wp_list_pluck( $hits, 'title' ) ) ),
					'rules'      => wp_list_pluck( $hits, 'rule' ),
					'evidence'   => keel_fscan_evidence( $body, array_values( array_unique( $lines ) ) ),
					'hash'       => md5( $body ),
					'host'       => $host,
				)
			);
		}
	}
}

/**
 * Phase 5: scheduled tasks, must-use plugins, drop-ins, administrators.
 *
 * @param array $state State (by reference).
 * @param array $found Findings (by reference).
 */
function keel_fscan_phase_system( &$state, &$found ) {
	if ( ! function_exists( '_get_dropins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$previous = (array) get_option( 'keel_malware_known', array() );
	$known    = array( 'mu' => array(), 'dropins' => array() );

	// Scheduled tasks that carry code or a download address.
	foreach ( (array) _get_cron_array() as $time => $hooks ) {
		foreach ( (array) $hooks as $hook => $events ) {
			foreach ( (array) $events as $sig => $event ) {
				$args = wp_json_encode( $event['args'] ?? array(), JSON_UNESCAPED_SLASHES );
				$bad  = preg_match( keel_fscan_data()['task_args'], (string) $args ) || preg_match( keel_fscan_data()['task_hook'], (string) $hook );
				if ( ! $bad ) {
					continue;
				}
				keel_fscan_add(
					$found,
					array(
						'kind'       => 'cron',
						'ref'        => $hook . '|' . $sig,
						'path'       => $hook,
						'area'       => 'cron',
						'item'       => '',
						'severity'   => has_action( $hook ) ? 'high' : 'medium',
						'confidence' => 'medium',
						'title'      => __( 'Scheduled task carries code or a download address', 'keel-speed-security' ),
						'reasons'    => array(),
						'rules'      => array( 'cron_code' ),
						'evidence'   => array( '1' => substr( (string) $args, 0, 180 ) ),
						'hash'       => md5( $hook . $args ),
						'cron'       => array( 'hook' => $hook, 'args' => $event['args'] ?? array(), 'time' => (int) $time ),
					)
				);
			}
		}
	}

	// Must-use plugins and drop-ins: new ones since the last scan.
	foreach ( (array) glob( keel_mu_plugins_dir() . '/*.php' ) as $file ) {
		$rel                  = keel_fscan_rel( $file );
		$known['mu'][ $rel ]  = 1;
		if ( ! empty( $previous['time'] ) && empty( $previous['mu'][ $rel ] ) ) {
			keel_fscan_add( $found, array( 'kind' => 'mu', 'ref' => $rel, 'path' => $rel, 'area' => 'mu', 'item' => '', 'severity' => 'medium', 'confidence' => 'low', 'title' => __( 'New must-use plugin (loads on every page, cannot be switched off)', 'keel-speed-security' ), 'reasons' => array(), 'rules' => array( 'mu_new' ), 'evidence' => array(), 'hash' => (string) hash_file( 'sha256', $file ) ) );
		}
	}
	foreach ( array_keys( _get_dropins() ) as $name ) {
		$file = keel_content_dir() . '/' . $name;
		if ( ! is_file( $file ) ) {
			continue;
		}
		$rel                       = keel_fscan_rel( $file );
		$known['dropins'][ $rel ]  = 1;
		if ( ! empty( $previous['time'] ) && empty( $previous['dropins'][ $rel ] ) && false === strpos( (string) keel_read_file( $file, 2048 ), 'Keel' ) ) {
			keel_fscan_add( $found, array( 'kind' => 'mu', 'ref' => $rel, 'path' => $rel, 'area' => 'dropin', 'item' => '', 'severity' => 'medium', 'confidence' => 'low', 'title' => __( 'New drop-in (replaces a part of WordPress)', 'keel-speed-security' ), 'reasons' => array(), 'rules' => array( 'dropin_new' ), 'evidence' => array(), 'hash' => (string) hash_file( 'sha256', $file ) ) );
		}
	}
	$known['time'] = time();
	update_option( 'keel_malware_known', $known, false );

	// Administrators: added in the last 7 days, or found by the administrator watch.
	foreach ( keel_admin_watch_list() as $id => $user ) {
		$new = max( (int) strtotime( $user['registered'] . ' UTC' ), $user['since'] ) > time() - 7 * DAY_IN_SECONDS;
		if ( $new || ! empty( $user['outside'] ) ) {
			keel_fscan_add( $found, keel_admin_watch_finding( (int) $id, $user, ! empty( $user['outside'] ) ) );
		}
	}
	$state['phase'] = 'finish';
}

/**
 * Last phase: compare with the previous scan, save, alert.
 *
 * @param array $state State (by reference).
 * @param array $found Findings.
 */
function keel_fscan_finish( &$state, $found ) {
	$before  = (array) get_option( KEEL_FSCAN_FINDINGS, array() );
	$ignored = (array) get_option( KEEL_FSCAN_IGNORED, array() );

	// Baseline: new and changed code files since the last scan (not after an update).
	$next     = keel_fscan_read_json( 'baseline-next.json' );
	$baseline = keel_fscan_read_json( 'baseline.json' );
	$versions = keel_fscan_versions();
	$was      = (array) ( $baseline['_versions'] ?? array() );
	unset( $baseline['_versions'] );
	if ( $baseline ) {
		$count = 0;
		foreach ( $next as $rel => $sig ) {
			if ( isset( $baseline[ $rel ] ) && $baseline[ $rel ] === $sig ) {
				continue;
			}
			$where = keel_fscan_where( $rel );
			$key   = $where['area'] . '/' . $where['item'];
			// Installed or updated since the last scan: its files are expected to change.
			if ( '' !== $where['item'] && ( $versions[ $key ] ?? '' ) !== ( $was[ $key ] ?? '' ) ) {
				continue;
			}
			if ( ++$count > 100 ) {
				continue;
			}
			$exists = false;
			foreach ( $found as $f ) {
				if ( ( $f['path'] ?? '' ) === $rel ) {
					$exists = true;
					break;
				}
			}
			if ( ! $exists ) {
				keel_fscan_add( $found, array( 'kind' => 'file', 'why' => isset( $baseline[ $rel ] ) ? 'changed' : 'new', 'official' => '', 'path' => $rel, 'area' => $where['area'], 'item' => $where['item'], 'sub' => $where['sub'], 'severity' => 'info', 'confidence' => 'low', 'title' => isset( $baseline[ $rel ] ) ? __( 'Changed since the last scan', 'keel-speed-security' ) : __( 'New since the last scan', 'keel-speed-security' ), 'reasons' => array(), 'rules' => array(), 'evidence' => array(), 'hash' => '', 'size' => 0 ) );
			}
		}
	}
	if ( $next ) {
		keel_fscan_write_json( 'baseline.json', $next + array( '_versions' => $versions ) );
	}
	wp_delete_file( keel_fscan_dir() . '/baseline-next.json' );

	foreach ( $found as $id => $f ) {
		$found[ $id ]['status'] = isset( $ignored[ $id ] ) && $ignored[ $id ] === $f['hash'] ? 'ignored' : 'open';
		$found[ $id ]['new']    = ! isset( $before[ $id ] );
	}
	uasort(
		$found,
		function ( $a, $b ) {
			return keel_fscan_rank( $b['severity'] ) <=> keel_fscan_rank( $a['severity'] );
		}
	);
	update_option( KEEL_FSCAN_FINDINGS, $found, false );

	$counts = array_fill_keys( array_keys( keel_fscan_labels() ), 0 );
	foreach ( $found as $f ) {
		if ( 'open' === $f['status'] ) {
			++$counts[ $f['severity'] ];
		}
	}
	$state['status']   = 'done';
	$state['finished'] = time();
	$state['counts']   = $counts;
	$state['phase']    = 'done';
	$state['stack']    = array();

	$history = (array) get_option( 'keel_malware_history', array() );
	array_unshift( $history, array( 'time' => $state['finished'], 'by' => $state['by'], 'files' => $state['files'], 'counts' => $counts, 'took' => $state['finished'] - $state['started'] ) );
	update_option( 'keel_malware_history', array_slice( $history, 0, 20 ), false );
	wp_delete_file( keel_fscan_dir() . '/found.json' );
	wp_delete_file( keel_fscan_dir() . '/list.txt' );

	keel_fscan_alert( $found );

	// The Hub shows the result straight away (the daily report carries it too).
	if ( function_exists( 'keel_telemetry_send' ) && function_exists( 'keel_telemetry_state' ) && keel_telemetry_state()['enabled'] ) {
		wp_schedule_single_event( time() + 5, 'keel_malware_report_hub' );
	}
}

add_action(
	'keel_malware_report_hub',
	function () {
		if ( function_exists( 'keel_telemetry_send' ) ) {
			keel_telemetry_send();
		}
	}
);

/**
 * Summary for the Hub report: last scan, counts and the open findings.
 *
 * @return array
 */
function keel_fscan_report() {
	$history = (array) get_option( 'keel_malware_history', array() );
	if ( ! $history ) {
		return array();
	}
	$items = array();
	foreach ( keel_fscan_findings() as $f ) {
		if ( 'open' !== ( $f['status'] ?? 'open' ) || 'info' === $f['severity'] ) {
			continue;
		}
		$items[] = array(
			'severity'   => $f['severity'],
			'confidence' => $f['confidence'],
			'title'      => $f['title'],
			'path'       => $f['path'],
			'item'       => (string) $f['item'],
			'reasons'    => array_slice( (array) $f['reasons'], 0, 4 ),
			'evidence'   => array_slice( keel_fscan_share_lines( $f ), 0, 3, true ),
			'new'        => ! empty( $f['new'] ),
		);
		if ( count( $items ) >= 50 ) {
			break;
		}
	}
	$state = keel_fscan_state();
	return array(
		'time'     => (int) $history[0]['time'],
		'files'    => (int) $history[0]['files'],
		'took'     => (int) $history[0]['took'],
		'by'       => (string) $history[0]['by'],
		'counts'   => (array) $history[0]['counts'],
		'items'    => $items,
		'history'  => array_slice( $history, 0, 10 ),
		'running'  => in_array( $state['status'] ?? '', array( 'running', 'paused' ), true ),
		'schedule' => (string) keel_setting( 'malware_schedule' ),
	);
}

/**
 * Installed versions: "plugins/slug" and "themes/slug" => version.
 *
 * @return array
 */
function keel_fscan_versions() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$out = array();
	foreach ( get_plugins() as $file => $data ) {
		$out[ 'plugins/' . ( false !== strpos( $file, '/' ) ? dirname( $file ) : '' ) ] = (string) $data['Version'];
	}
	foreach ( wp_get_themes() as $slug => $theme ) {
		$out[ 'themes/' . $slug ] = (string) $theme->get( 'Version' );
	}
	return $out;
}

/**
 * Email (and tell the Hub) about new critical or high findings.
 *
 * @param array $found Findings.
 */
function keel_fscan_alert( $found ) {
	$new = array_filter(
		$found,
		function ( $f ) {
			return ! empty( $f['new'] ) && 'open' === $f['status'] && keel_fscan_rank( $f['severity'] ) >= 3;
		}
	);
	if ( ! $new ) {
		return;
	}
	$severe = (bool) array_filter( $new, function ( $f ) { return 'critical' === $f['severity']; } );
	$lines  = array();
	foreach ( array_slice( $new, 0, 15 ) as $f ) {
		$lines[] = '[' . keel_fscan_labels()[ $f['severity'] ] . '] ' . $f['title'] . "\n" . $f['path'];
	}
	keel_security_log( 'malware_found', sprintf( /* translators: %d: count */ _n( 'Malware scan: %d new serious finding', 'Malware scan: %d new serious findings', count( $new ), 'keel-speed-security' ), count( $new ) ) . ': ' . implode( '; ', array_map( function ( $f ) { return $f['path'] . ' (' . $f['title'] . ')'; }, array_slice( $new, 0, 5 ) ) ) . ( count( $new ) > 5 ? '…' : '' ) );
	if ( keel_setting( 'malware_notify' ) ) {
		keel_warn(
			__( 'Malware scan: possible infection found', 'keel-speed-security' ),
			__( 'The malware scan found something that looks like a hack. Open the results to see each file and why it was flagged:', 'keel-speed-security' ) . "\n" . keel_admin_url( 'monitoring', 'malware' ) . "\n\n" . implode( "\n\n", $lines ) . "\n\n" . __( 'Need help cleaning it? Book a free call with the Keel team:', 'keel-speed-security' ) . ' ' . KEEL_MEETING_URL,
			$severe,
			'malware'
		);
	}
	if ( function_exists( 'keel_telemetry_alert' ) ) {
		keel_telemetry_alert( 'malware', $severe ? 'critical' : 'warning', sprintf( /* translators: %d: count */ _n( 'Malware scan: %d new serious finding', 'Malware scan: %d new serious findings', count( $new ), 'keel-speed-security' ), count( $new ) ), array( 'items' => $lines, 'findings' => array_values( array_map( 'keel_fscan_share', array_slice( array_filter( $new, function ( $f ) { return 'file' === $f['kind']; } ), 0, 15 ) ) ) ) );
	}
}

// Administrator watch.

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['keel_five_minutes'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Every 5 minutes (Keel administrator watch)' );
		return $schedules;
	}
);

add_action(
	'init',
	function () {
		$want = keel_setting( 'admin_watch' ) ? 'keel_five_minutes' : '';
		if ( wp_get_schedule( KEEL_ADMIN_WATCH_CRON ) !== ( $want ? $want : false ) ) {
			wp_clear_scheduled_hook( KEEL_ADMIN_WATCH_CRON );
			if ( $want ) {
				wp_schedule_event( time() + MINUTE_IN_SECONDS, $want, KEEL_ADMIN_WATCH_CRON );
			}
		}
	}
);
add_action( KEEL_ADMIN_WATCH_CRON, 'keel_admin_watch_check' );

// Admin pages check too (at most once a minute), for sites where WP-Cron does not run.
add_action(
	'admin_init',
	function () {
		if ( keel_setting( 'admin_watch' ) && ! wp_doing_ajax() && ! get_transient( 'keel_admin_watch_recent' ) ) {
			set_transient( 'keel_admin_watch_recent', 1, MINUTE_IN_SECONDS );
			keel_admin_watch_check();
		}
	}
);

// Changes made through WordPress: take a new copy afterwards.
foreach ( array( 'user_register', 'set_user_role', 'add_user_role', 'remove_user_role', 'profile_update', 'deleted_user', 'granted_super_admin', 'revoked_super_admin' ) as $keel_hook ) {
	add_action(
		$keel_hook,
		function () {
			if ( ! has_action( 'shutdown', 'keel_admin_watch_resnap' ) ) {
				add_action( 'shutdown', 'keel_admin_watch_resnap' );
			}
		}
	);
}
unset( $keel_hook );

/**
 * Current administrators: id => { login, email, registered, super }.
 *
 * @return array
 */
function keel_admin_watch_current() {
	$out   = array();
	$users = get_users( array( 'role' => 'administrator', 'fields' => array( 'ID', 'user_login', 'user_email', 'user_registered' ), 'number' => 500 ) );
	foreach ( $users as $u ) {
		$out[ (int) $u->ID ] = array( 'login' => $u->user_login, 'email' => $u->user_email, 'registered' => $u->user_registered, 'super' => 0 );
	}
	if ( is_multisite() ) {
		foreach ( (array) get_super_admins() as $login ) {
			$u = get_user_by( 'login', $login );
			if ( $u ) {
				$out[ (int) $u->ID ] = array( 'login' => $u->user_login, 'email' => $u->user_email, 'registered' => $u->user_registered, 'super' => 1 );
			}
		}
	}
	return $out;
}

/**
 * When each administrator got the role, for those who got it after the first saved list.
 *
 * @param array $snap Saved list.
 * @param array $now Current administrators.
 * @return array ID => time.
 */
function keel_admin_watch_since( $snap, $now ) {
	if ( empty( $snap['time'] ) ) {
		return array();
	}
	$since = array_intersect_key( (array) ( $snap['since'] ?? array() ), $now );
	foreach ( array_keys( array_diff_key( $now, (array) ( $snap['admins'] ?? array() ) ) ) as $id ) {
		$since[ $id ] = time();
	}
	return $since;
}

/**
 * Save the current administrators as the known list.
 */
function keel_admin_watch_resnap() {
	$snap = (array) get_option( 'keel_admin_snapshot', array() );
	$now  = keel_admin_watch_current();
	update_option( 'keel_admin_snapshot', array( 'time' => time(), 'admins' => $now, 'outside' => (array) ( $snap['outside'] ?? array() ), 'since' => keel_admin_watch_since( $snap, $now ) ), false );
}

/**
 * Known administrators with the "added outside WordPress" marks.
 *
 * @return array
 */
function keel_admin_watch_list() {
	$snap  = (array) get_option( 'keel_admin_snapshot', array() );
	$list  = keel_admin_watch_current();
	$marks = (array) ( $snap['outside'] ?? array() );
	foreach ( $list as $id => $user ) {
		// Listed as a hosting account later: no longer "added outside", but still shown as new.
		$list[ $id ]['outside'] = isset( $marks[ $id ] ) && ! keel_host_admin( $user['login'], $user['email'] ) ? (int) $marks[ $id ] : 0;
		$list[ $id ]['since']   = (int) ( $snap['since'][ $id ] ?? 0 );
	}
	return $list;
}

/**
 * Compare the administrators with the saved list.
 */
function keel_admin_watch_check() {
	$snap = (array) get_option( 'keel_admin_snapshot', array() );
	$now  = keel_admin_watch_current();
	if ( empty( $snap['time'] ) ) {
		update_option( 'keel_admin_snapshot', array( 'time' => time(), 'admins' => $now, 'outside' => array() ), false );
		return;
	}
	$old     = (array) ( $snap['admins'] ?? array() );
	$outside = (array) ( $snap['outside'] ?? array() );
	$added   = array_diff_key( $now, $old );
	$emails  = array();
	foreach ( $now as $id => $user ) {
		if ( isset( $old[ $id ] ) && $old[ $id ]['email'] !== $user['email'] ) {
			$emails[ $id ] = array( $old[ $id ]['email'], $user['email'] );
		}
	}
	if ( ! $added && ! $emails && count( $old ) === count( $now ) ) {
		return;
	}
	$since = keel_admin_watch_since( $snap, $now );
	$lines = array();
	$host  = array();
	foreach ( $added as $id => $user ) {
		if ( keel_host_admin( $user['login'], $user['email'] ) ) {
			/* translators: 1: login, 2: email */
			$host[] = sprintf( __( 'Hosting account "%1$s" (%2$s) was added as an administrator, without WordPress.', 'keel-speed-security' ), $user['login'], $user['email'] );
			unset( $added[ $id ] );
			continue;
		}
		$outside[ $id ] = time();
		/* translators: 1: login, 2: email */
		$lines[] = sprintf( __( 'New administrator "%1$s" (%2$s) appeared without being added through WordPress.', 'keel-speed-security' ), $user['login'], $user['email'] );
	}
	foreach ( $emails as $id => $pair ) {
		/* translators: 1: login, 2: old email, 3: new email */
		$lines[] = sprintf( __( 'The email of administrator "%1$s" changed from %2$s to %3$s without WordPress.', 'keel-speed-security' ), $now[ $id ]['login'], $pair[0], $pair[1] );
	}
	update_option( 'keel_admin_snapshot', array( 'time' => time(), 'admins' => $now, 'outside' => $outside, 'since' => $since ), false );
	if ( $host ) {
		keel_security_log( 'host_admin', implode( ' | ', $host ) );
		keel_warn( __( 'Your host added an administrator account', 'keel-speed-security' ), implode( "\n", $host ) . "\n" . __( 'This is normal for some hosts. You will be told at once if a password is used for it.', 'keel-speed-security' ), false, 'host_admin' );
	}
	if ( ! $lines ) {
		return;
	}
	keel_security_log( 'admin_outside', implode( ' | ', $lines ) );
	keel_warn(
		__( 'URGENT: an administrator was added behind WordPress\' back', 'keel-speed-security' ),
		implode( "\n", $lines ) . "\n\n" . __( 'This is how malware gives itself a way back in. If you did not do this, remove the account\'s administrator rights now and run a malware scan:', 'keel-speed-security' ) . "\n" . keel_admin_url( 'monitoring', 'malware' ) . "\n\n" . __( 'Need help? Book a free call:', 'keel-speed-security' ) . ' ' . KEEL_MEETING_URL,
		true,
		'admin_outside'
	);
	if ( function_exists( 'keel_telemetry_alert' ) ) {
		keel_telemetry_alert( 'admin_outside', 'critical', __( 'Administrator added outside WordPress', 'keel-speed-security' ), array( 'items' => $lines ) );
	}
	// Show it in the scan results straight away.
	$found = (array) get_option( KEEL_FSCAN_FINDINGS, array() );
	foreach ( $added as $id => $user ) {
		keel_fscan_add( $found, keel_admin_watch_finding( (int) $id, $user + array( 'outside' => 1 ), true ) + array( 'status' => 'open', 'new' => true ) );
	}
	update_option( KEEL_FSCAN_FINDINGS, $found, false );
}

/**
 * Finding for an administrator account.
 *
 * @param int   $id User ID.
 * @param array $user { login, email, registered }.
 * @param bool  $outside Added outside WordPress.
 * @return array
 */
function keel_admin_watch_finding( $id, $user, $outside ) {
	return array(
		'kind'       => 'user',
		'ref'        => (string) $id,
		'path'       => $user['login'] . ' (' . $user['email'] . ')',
		'area'       => 'users',
		'item'       => '',
		'severity'   => $outside ? 'critical' : 'low',
		'confidence' => $outside ? 'high' : 'low',
		'title'      => $outside ? __( 'Administrator added outside WordPress (straight into the database)', 'keel-speed-security' ) : __( 'New administrator in the last 7 days', 'keel-speed-security' ),
		'reasons'    => array(),
		'rules'      => array( $outside ? 'admin_outside' : 'admin_new' ),
		/* translators: %s: date */
		'evidence'   => array( '1' => sprintf( __( 'Registered %s', 'keel-speed-security' ), $user['registered'] ) . ( empty( $user['since'] ) ? '' : ', ' . sprintf( /* translators: %s: date */ __( 'administrator since %s', 'keel-speed-security' ), gmdate( 'Y-m-d H:i', $user['since'] ) ) ) ),
		'hash'       => md5( $id . $user['email'] . ( empty( $user['since'] ) ? '' : $user['since'] ) ), // Got the role again: ignoring it starts again.
		'user'       => $id,
	);
}

// AJAX.

/**
 * Capability and nonce for the scanner's requests.
 */
function keel_fscan_guard() {
	check_ajax_referer( 'keel_admin', 'nonce' );
	if ( ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'keel-speed-security' ) ), 403 );
	}
}

/**
 * Progress for the page.
 *
 * @param array $state State.
 * @return array
 */
function keel_fscan_progress( $state ) {
	$phases = array(
		'list'      => __( 'Listing files', 'keel-speed-security' ),
		'checksums' => __( 'Getting official checksums from WordPress.org', 'keel-speed-security' ),
		'files'     => __( 'Reading files', 'keel-speed-security' ),
		'database'  => __( 'Checking the database', 'keel-speed-security' ),
		'system'    => __( 'Checking tasks, drop-ins and administrators', 'keel-speed-security' ),
		'finish'    => __( 'Finishing', 'keel-speed-security' ),
		'done'      => __( 'Finished', 'keel-speed-security' ),
	);
	$order = array_keys( $phases );
	$pct   = 0;
	$i     = array_search( $state['phase'] ?? 'list', $order, true );
	if ( 'files' === ( $state['phase'] ?? '' ) && ! empty( $state['listed'] ) ) {
		$pct = 15 + (int) round( 70 * min( 1, $state['files'] / max( 1, $state['listed'] ) ) );
	} else {
		$pct = array( 'list' => 3, 'checksums' => 10, 'database' => 88, 'system' => 95, 'finish' => 98, 'done' => 100 )[ $state['phase'] ?? 'list' ] ?? 0;
	}
	return array(
		'status' => $state['status'] ?? '',
		'phase'  => $phases[ $state['phase'] ?? 'list' ] ?? '',
		'pct'    => $pct,
		/* translators: 1: checked, 2: total */
		'files'  => sprintf( __( '%1$s of %2$s files', 'keel-speed-security' ), number_format_i18n( (int) ( $state['files'] ?? 0 ) ), number_format_i18n( (int) ( $state['listed'] ?? 0 ) ) ),
		'step'    => false !== $i ? $i : 0,
		'error'   => (string) ( $state['error'] ?? '' ),
		'checked' => number_format_i18n( (int) ( $state['files'] ?? 0 ) ),
		'total'   => number_format_i18n( (int) ( $state['listed'] ?? 0 ) ),
		'threats' => (int) ( $state['threats'] ?? 0 ),
		'recent'  => array_values( (array) ( $state['recent'] ?? array() ) ),
	);
}

add_action(
	'wp_ajax_keel_malware',
	function () {
		keel_fscan_guard();
		$do    = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : 'step'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in keel_fscan_guard().
		$state = keel_fscan_state();
		switch ( $do ) {
			case 'start':
				$state = keel_fscan_start( 'manual', ! empty( $_POST['wide'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in keel_fscan_guard().
				break;
			case 'pause':
				if ( 'running' === ( $state['status'] ?? '' ) ) {
					$state['status'] = 'paused';
					keel_fscan_save_state( $state );
				}
				break;
			case 'resume':
				if ( 'paused' === ( $state['status'] ?? '' ) ) {
					$state['status'] = 'running';
					keel_fscan_save_state( $state );
					keel_fscan_kick();
				}
				break;
			case 'cancel':
				if ( in_array( $state['status'] ?? '', array( 'running', 'paused' ), true ) ) {
					$state['status'] = 'cancelled';
					keel_fscan_save_state( $state );
					wp_delete_file( keel_fscan_dir() . '/list.txt' );
					wp_delete_file( keel_fscan_dir() . '/baseline-next.json' );
				}
				break;
			case 'ignore':
			case 'unignore':
				$id       = isset( $_POST['id'] ) ? sanitize_key( $_POST['id'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in keel_fscan_guard().
				$findings = (array) get_option( KEEL_FSCAN_FINDINGS, array() );
				$ignored  = (array) get_option( KEEL_FSCAN_IGNORED, array() );
				if ( isset( $findings[ $id ] ) ) {
					if ( 'ignore' === $do ) {
						$ignored[ $id ]             = $findings[ $id ]['hash'];
						$findings[ $id ]['status'] = 'ignored';
						// Only files are sent to the hub for review. An ignored account stays between you and this site.
						if ( function_exists( 'keel_telemetry_alert' ) && 'file' === ( $findings[ $id ]['kind'] ?? '' ) ) {
							/* translators: %s: finding */
							keel_telemetry_alert( 'malware_safe', 'info', sprintf( __( 'Marked safe: %s', 'keel-speed-security' ), $findings[ $id ]['title'] ), array( 'finding' => keel_fscan_share( $findings[ $id ] ) ) );
						}
					} else {
						unset( $ignored[ $id ] );
						$findings[ $id ]['status'] = 'open';
					}
					update_option( KEEL_FSCAN_IGNORED, $ignored, false );
					update_option( KEEL_FSCAN_FINDINGS, $findings, false );
				}
				wp_send_json_success( array( 'reload' => true ) );
				break;
			case 'check':
				$in   = isset( $_POST['path'] ) ? trim( wp_normalize_path( sanitize_text_field( wp_unslash( $_POST['path'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in keel_fscan_guard().
				$path = '' === $in ? '' : ( preg_match( '#^(/|[A-Za-z]:/)#', $in ) ? $in : keel_fscan_abs( ltrim( $in, '/' ) ) );
				wp_send_json_success( array( 'html' => keel_fscan_explain( $path ) ) );
				break;
			default:
				$state = keel_fscan_step( 2 );
		}
		wp_send_json_success( keel_fscan_progress( $state ) );
	}
);

// Viewer: a file (read only) or "what changed" against the official copy.

/**
 * What the scanner thinks of one file, as HTML (Check one file).
 *
 * @param string $path Absolute path.
 * @return string
 */
function keel_fscan_explain( $path ) {
	if ( '' === $path || ! is_file( $path ) ) {
		return '<p>' . esc_html__( 'No such file. Type the path from the site folder (wp-content/themes/x/file.php), from the hosting account (~/folder/file.php) or the full path.', 'keel-speed-security' ) . '</p>';
	}
	if ( ! keel_fscan_path_ok( $path ) ) {
		return '<p>' . esc_html__( 'That file is outside what this site may read.', 'keel-speed-security' ) . '</p>';
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$rel      = keel_fscan_rel( $path );
	$where    = keel_fscan_where( $rel );
	$kind     = keel_fscan_kind( basename( $path ) );
	$lines    = array();
	$lines[]  = sprintf( /* translators: 1: path, 2: area */ __( '%1$s · area: %2$s', 'keel-speed-security' ), $rel, $where['area'] . ( $where['item'] ? '/' . $where['item'] : '' ) );
	if ( keel_fscan_is_core_file( $rel ) ) {
		$lines[] = md5_file( $path ) === keel_fscan_core_sums()[ $rel ] ? __( 'WordPress ships this file and it matches the official copy: skipped.', 'keel-speed-security' ) : __( 'WordPress ships this file and it differs from the official copy: reported, and Repair puts the official copy back.', 'keel-speed-security' );
	}
	$manifest = keel_fscan_manifest( $where );
	if ( null !== $manifest ) {
		$shipped = $manifest[ $where['sub'] ] ?? null;
		$lines[] = null === $shipped ? __( 'Not part of the Keel copy that was installed (added later): it is read with every rule.', 'keel-speed-security' ) : ( hash_file( 'sha256', $path ) === $shipped ? __( 'Matches the copy Keel shipped: skipped.', 'keel-speed-security' ) : __( 'Differs from the copy Keel shipped: reported.', 'keel-speed-security' ) );
	}
	$raw  = keel_read_file( $path, max( 1, (int) keel_setting( 'malware_max_size' ) ) * MB_IN_BYTES );
	if ( false === $raw ) {
		$lines[] = __( 'Could not be read (no permission or locked).', 'keel-speed-security' );
	} else {
		$hits = ! keel_fscan_ready() ? array() : keel_fscan_match( (string) $raw, $kind ? $kind : ( preg_match( '/<\?(?:php|=)/i', substr( (string) $raw, 0, 4096 ) ) ? 'php' : 'php' ) );
		$lines[] = $hits ? sprintf( /* translators: %s: rules */ __( 'Rules that match: %s', 'keel-speed-security' ), implode( '; ', array_map( function ( $h ) { return $h['title'] . ' (' . $h['severity'] . ', ' . __( 'lines', 'keel-speed-security' ) . ' ' . implode( ', ', $h['lines'] ) . ')'; }, $hits ) ) ) : __( 'No rule matches its content.', 'keel-speed-security' );
	}
	$skip = keel_fscan_skip_dir( wp_normalize_path( dirname( $path ) ), keel_fscan_excluded() );
	if ( '' !== $skip ) {
		/* translators: %s: reason */
		$lines[] = sprintf( __( 'Its folder is skipped by the scan (%s).', 'keel-speed-security' ), $skip );
	}
	$found = array_filter( keel_fscan_findings(), function ( $f ) use ( $rel ) { return ( $f['path'] ?? '' ) === $rel; } );
	$lines[] = $found ? __( 'It is in the latest scan results.', 'keel-speed-security' ) : __( 'It is not in the latest scan results.', 'keel-speed-security' );
	return '<ul class="st-mw__notes"><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul>';
}

/**
 * Address of the viewer for a finding.
 *
 * @param string $id Finding.
 * @param string $mode View | diff.
 * @return string
 */
function keel_fscan_view_url( $id, $mode = 'view' ) {
	return add_query_arg( array( 'action' => 'keel_malware_view', 'id' => $id, 'mode' => $mode, 'embed' => 1, '_wpnonce' => wp_create_nonce( 'keel_malware_view' ) ), admin_url( 'admin-post.php' ) );
}

/**
 * The official copy of a changed file.
 *
 * @param array $f Finding.
 * @return string|WP_Error
 */
function keel_fscan_official_copy( $f ) {
	global $wp_version;
	if ( 'file' === $f['kind'] && keel_fscan_is_core_file( (string) $f['path'] ) ) {
		$f['official'] = 'core';
	}
	if ( 'core' === ( $f['official'] ?? '' ) ) {
		$url = 'https://core.svn.wordpress.org/tags/' . rawurlencode( $wp_version ) . '/' . str_replace( '%2F', '/', rawurlencode( $f['path'] ) );
	} elseif ( 'plugin' === $f['official'] ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$version = '';
		foreach ( get_plugins() as $file => $data ) {
			if ( dirname( $file ) === $f['item'] ) {
				$version = (string) $data['Version'];
			}
		}
		$url = 'https://plugins.svn.wordpress.org/' . rawurlencode( $f['item'] ) . '/tags/' . rawurlencode( $version ) . '/' . str_replace( '%2F', '/', rawurlencode( $f['sub'] ) );
	} else {
		return new WP_Error( 'keel_no_official', __( 'There is no official copy of this file.', 'keel-speed-security' ) );
	}
	$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return new WP_Error( 'keel_no_official', __( 'The official copy could not be downloaded.', 'keel-speed-security' ) );
	}
	return (string) wp_remote_retrieve_body( $response );
}

add_action(
	'admin_post_keel_malware_view',
	function () {
		if ( ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ), 403 );
		}
		check_admin_referer( 'keel_malware_view' );
		$id       = isset( $_GET['id'] ) ? sanitize_key( $_GET['id'] ) : '';
		$mode     = isset( $_GET['mode'] ) && in_array( $_GET['mode'], array( 'diff', 'edit' ), true ) ? sanitize_key( $_GET['mode'] ) : 'view';
		$findings = (array) get_option( KEEL_FSCAN_FINDINGS, array() );
		$f        = $findings[ $id ] ?? null;
		$saved    = isset( $_GET['saved'] ) ? sanitize_key( $_GET['saved'] ) : '';
		if ( ! $f && 'clean' === $saved ) {
			nocache_headers();
			header( "Content-Security-Policy: default-src 'none'; style-src " . keel_fscan_style_origin() );
			wp_register_style( 'keel-file-viewer', KEEL_URI . '/assets/css/file-viewer.css', array(), KEEL_VERSION );
			echo '<!doctype html><html><head><meta charset="utf-8"><title>' . esc_html__( 'Saved', 'keel-speed-security' ) . '</title>';
			wp_print_styles( 'keel-file-viewer' );
			echo '</head><body class="keel-saved"><p><strong>' . esc_html__( 'Saved.', 'keel-speed-security' ) . '</strong><br>' . esc_html__( 'The file no longer matches any malware rule, so it was removed from the results. A copy of the old version is kept in the malware folder.', 'keel-speed-security' ) . '</p></body></html>';
			exit;
		}
		if ( ! $f ) {
			wp_die( esc_html__( 'This finding is not in the latest results.', 'keel-speed-security' ), 404 );
		}
		if ( 'edit' === $mode && ( ! in_array( $f['kind'], array( 'file', 'mu' ), true ) || ! keel_fscan_can_edit() ) ) {
			$mode = 'view';
		}
		$code = '';
		if ( 'file' === $f['kind'] || 'mu' === $f['kind'] ) {
			$path = keel_fscan_abs( $f['path'] );
			if ( ! is_file( $path ) || ! keel_fscan_path_ok( $path ) ) {
				wp_die( esc_html__( 'The file no longer exists.', 'keel-speed-security' ), 404 );
			}
			$code = (string) keel_read_file( $path, 2 * MB_IN_BYTES );
		} elseif ( 'db' === $f['kind'] ) {
			global $wpdb;
			list( $t, $row ) = array_map( 'intval', explode( ':', $f['ref'] ) );
			$map  = array( array( $wpdb->posts, 'ID', 'post_content' ), array( $wpdb->options, 'option_id', 'option_value' ), array( $wpdb->postmeta, 'meta_id', 'meta_value' ), array( $wpdb->comments, 'comment_ID', 'comment_content' ) );
			$code = isset( $map[ $t ] ) ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT {$map[ $t ][2]} FROM {$map[ $t ][0]} WHERE {$map[ $t ][1]} = %d", $row ) ) : ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$code = implode( "\n", (array) $f['evidence'] );
		}
		$diff = '';
		if ( 'diff' === $mode ) {
			$official = keel_fscan_official_copy( $f );
			if ( ! function_exists( 'wp_text_diff' ) ) {
				require_once ABSPATH . WPINC . '/pluggable.php';
			}
			$diff = is_wp_error( $official ) ? '<p class="warn">' . esc_html( $official->get_error_message() ) . '</p>' : (string) wp_text_diff( $official, $code, array( 'title_left' => __( 'Official copy', 'keel-speed-security' ), 'title_right' => __( 'On this site', 'keel-speed-security' ) ) );
			if ( '' === $diff && ! is_wp_error( $official ) ) {
				$diff = '<p class="ok">' . esc_html__( 'Only spaces or line endings differ.', 'keel-speed-security' ) . '</p>';
			}
		}
		$flag = array();
		foreach ( array_keys( (array) $f['evidence'] ) as $n ) {
			$flag[ (int) $n ] = true;
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( "Content-Security-Policy: default-src 'none'; style-src " . keel_fscan_style_origin() . '; img-src data:' );
		wp_register_style( 'keel-file-viewer', KEEL_URI . '/assets/css/file-viewer.css', array(), KEEL_VERSION );
		header( 'X-Content-Type-Options: nosniff' );
		$labels = keel_fscan_labels();
		?>
		<!doctype html>
		<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
		<title><?php echo esc_html( $f['title'] ); ?></title>
		<?php wp_print_styles( 'keel-file-viewer' ); ?>
		</head><body>
		<div class="top">
			<h1><?php echo esc_html( $f['path'] ); ?></h1>
			<div class="meta"><?php echo esc_html( $labels[ $f['severity'] ] . ' · ' . $f['title'] ); ?></div>
			<?php if ( ! empty( $f['reasons'] ) ) : ?>
				<div class="warn"><strong><?php esc_html_e( 'Why it was flagged:', 'keel-speed-security' ); ?></strong> <?php echo esc_html( implode( '; ', $f['reasons'] ) ); ?></div>
			<?php endif; ?>
		</div>
		<?php if ( 'diff' === $mode ) : ?>
			<?php echo wp_kses_post( $diff ); ?>
		<?php elseif ( 'edit' !== $mode ) : ?>
			<div class="code">
				<?php foreach ( explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $code ) ) as $i => $text ) : ?>
					<div class="n<?php echo isset( $flag[ $i + 1 ] ) ? ' hit' : ''; ?>"><?php echo (int) ( $i + 1 ); ?></div><div class="l<?php echo isset( $flag[ $i + 1 ] ) ? ' hit' : ''; ?>"><?php echo esc_html( wp_check_invalid_utf8( $text, true ) ); ?></div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		</body></html>
		<?php
		exit;
	}
);


// Panel.

/**
 * The scan card: start button.
 *
 * @param string $where Overview | page.
 */
function keel_fscan_hero( $where = 'page' ) {
	$state    = keel_fscan_state();
	$findings = keel_fscan_findings();
	$history  = (array) get_option( 'keel_malware_history', array() );
	$status   = (string) ( $state['status'] ?? '' );
	$busy     = in_array( $status, array( 'running', 'paused' ), true );
	$progress = keel_fscan_progress( $state );
	$labels   = keel_fscan_labels();
	$open     = array_filter( $findings, function ( $f ) { return 'open' === ( $f['status'] ?? 'open' ); } );
	$bad      = array_filter( $open, function ( $f ) { return keel_fscan_rank( $f['severity'] ) >= 3; } );
	$mid      = array_filter( $open, function ( $f ) { return 2 === keel_fscan_rank( $f['severity'] ); } );
	$last     = $history ? $history[0] : null;
	$tone     = $busy ? 'busy' : ( ! $last ? 'new' : ( $bad ? 'bad' : ( $mid ? 'warn' : 'ok' ) ) );

	if ( $busy ) {
		$title = __( 'Scanning your site for malware', 'keel-speed-security' );
		$text  = __( 'Every file and the database are read. You can leave this page: the scan carries on in the background.', 'keel-speed-security' );
	} elseif ( ! $last ) {
		$title = __( 'Is your site clean? Scan it for malware', 'keel-speed-security' );
		$text  = __( 'Reads every file and the database for backdoors, hidden code, spam links, redirects and card skimmers. Takes a few minutes and keeps the site fast.', 'keel-speed-security' );
	} elseif ( $bad ) {
		/* translators: %d: count */
		$title = sprintf( _n( '%d threat found on your site', '%d threats found on your site', count( $bad ), 'keel-speed-security' ), count( $bad ) );
		$text  = __( 'Possible malware: look at each file below, then clean it or ask us to.', 'keel-speed-security' );
	} elseif ( $mid ) {
		$title = __( 'No clear malware, but some things need your decision', 'keel-speed-security' );
		$text  = __( 'Changed or unknown files that are often fine but are worth a look.', 'keel-speed-security' );
	} elseif ( 'failed' === $status ) {
		$tone  = 'warn';
		$title = __( 'The last scan did not finish', 'keel-speed-security' );
		$text  = (string) ( $state['error'] ?? '' );
	} else {
		$title = __( 'No malware found', 'keel-speed-security' );
		$text  = __( 'Every file and the database were read; nothing looked like malware.', 'keel-speed-security' );
	}
	$icon = array( 'busy' => 'refresh', 'new' => 'shield', 'bad' => 'alert', 'warn' => 'eye', 'ok' => 'check-circle' )[ $tone ];
	?>
	<section class="st-mwhero st-mwhero--<?php echo esc_attr( $tone ); ?>" data-mw-box data-mw-status="<?php echo esc_attr( $status ); ?>">
		<div class="st-mwhero__top">
			<span class="st-mwhero__icon"><?php echo wp_kses( keel_icon( $icon, 26 ), keel_allowed_html() ); ?></span>
			<div class="st-mwhero__titles">
				<span class="st-mwhero__eyebrow"><?php esc_html_e( 'Malware scan', 'keel-speed-security' ); ?><?php echo $last && ! $busy ? ' · ' . esc_html( sprintf( /* translators: %s: time */ __( 'last scan %s ago', 'keel-speed-security' ), human_time_diff( (int) $last['time'] ) ) ) : ''; ?></span>
				<h2 data-mw-title><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $text ); ?></p>
			</div>
			<div class="st-mwhero__actions">
				<?php
				$fixable = array_keys( array_filter( $bad, function ( $f ) { return in_array( $f['fix'], array( 'repair', 'quarantine', 'neutralize' ), true ); } ) );
				if ( $fixable && ! $busy ) {
					if ( function_exists( 'keel_fscan_fix_button' ) ) {
						echo wp_kses( str_replace( 'st-btn--small', 'st-btn--lg', keel_fscan_fix_button( $fixable, true ) ), keel_allowed_html() );
					} else {
						echo wp_kses( '<a class="st-btn st-btn--lg st-btn--danger-solid" href="' . esc_url( keel_upgrade_url( 'malware' ) ) . '" target="_blank" rel="noopener">' . keel_icon( 'sparkles', 16 ) . '<span>' . esc_html__( 'Clean it with Keel Pro', 'keel-speed-security' ) . '</span></a>', keel_allowed_html() );
					}
				}
				?>
				<button type="button" class="st-btn st-btn--primary st-btn--lg" data-mw="start"<?php echo $busy ? ' hidden' : ''; ?>><?php echo wp_kses( keel_icon( 'play', 16 ), keel_allowed_html() ); ?><span><?php echo $last ? esc_html__( 'Scan again', 'keel-speed-security' ) : esc_html__( 'Start scanning', 'keel-speed-security' ); ?></span></button>
				<?php $no_wide = keel_fscan_no_account(); ?>
					<div class="st-mwide<?php echo $no_wide ? ' is-off' : ''; ?>" data-mw-widebox<?php echo $busy ? ' hidden' : ''; ?>>
						<label class="st-mwide__switch">
							<input type="checkbox" role="switch" data-mw-wide autocomplete="off" aria-describedby="keel-mwide-info"<?php disabled( '' !== $no_wide ); ?>>
							<span class="st-modeswitch__track" aria-hidden="true"><span></span></span>
							<strong><?php esc_html_e( 'Full scan', 'keel-speed-security' ); ?></strong>
						</label>
						<button type="button" class="st-mwide__info" data-mw-info aria-expanded="false" aria-controls="keel-mwide-info" aria-label="<?php esc_attr_e( 'About Full scan', 'keel-speed-security' ); ?>"><?php echo wp_kses( keel_icon( 'info', 16 ), keel_allowed_html() ); ?></button>
						<span class="st-mwide__pop" id="keel-mwide-info" role="tooltip"><strong><?php esc_html_e( 'Full scan', 'keel-speed-security' ); ?></strong><?php echo $no_wide ? esc_html( $no_wide ) : esc_html__( 'Scans your whole hosting account, including any other sites on it. This takes longer.', 'keel-speed-security' ); ?></span>
					</div>
				<button type="button" class="st-btn" data-mw="pause"<?php echo 'running' === $status ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Pause', 'keel-speed-security' ); ?></span></button>
				<button type="button" class="st-btn st-btn--primary" data-mw="resume"<?php echo 'paused' === $status ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Resume', 'keel-speed-security' ); ?></span></button>
				<button type="button" class="st-btn st-btn--ghost" data-mw="cancel"<?php echo $busy ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Cancel', 'keel-speed-security' ); ?></span></button>
			</div>
		</div>

		<div class="st-mwhero__live" data-mw-live<?php echo $busy ? '' : ' hidden'; ?>>
			<div class="st-mwhero__bar"><span data-mw-bar style="width:<?php echo (int) $progress['pct']; ?>%"></span></div>
			<div class="st-mwhero__stats">
				<div><b data-mw-pct><?php echo (int) $progress['pct']; ?>%</b><span data-mw-phase><?php echo esc_html( $progress['phase'] ); ?></span></div>
				<div><b data-mw-checked><?php echo esc_html( number_format_i18n( (int) ( $state['files'] ?? 0 ) ) ); ?></b><span><?php esc_html_e( 'files checked', 'keel-speed-security' ); ?></span></div>
				<div><b data-mw-total><?php echo esc_html( number_format_i18n( (int) ( $state['listed'] ?? 0 ) ) ); ?></b><span><?php esc_html_e( 'files found', 'keel-speed-security' ); ?></span></div>
				<div class="st-mwhero__threats"><b data-mw-threats><?php echo (int) ( $state['threats'] ?? 0 ); ?></b><span><?php esc_html_e( 'threats so far', 'keel-speed-security' ); ?></span></div>
			</div>
			<ol class="st-mwhero__feed" data-mw-feed aria-live="off">
				<?php foreach ( array_reverse( (array) ( $state['recent'] ?? array() ) ) as $file ) : ?>
					<li><?php echo esc_html( $file ); ?></li>
				<?php endforeach; ?>
			</ol>
			<p class="st-mwhero__paused" data-mw-paused<?php echo 'paused' === $status ? '' : ' hidden'; ?>><?php esc_html_e( 'Paused. Press Resume to carry on.', 'keel-speed-security' ); ?></p>
		</div>

		<?php if ( ! $busy ) : ?>
			<?php
			if ( 'failed' === $status ) {
				/* translators: %s: error */
				keel_admin_notice( 'warn', sprintf( __( 'The last scan stopped: %s Press "Scan again" to try again.', 'keel-speed-security' ), (string) ( $state['error'] ?? '' ) ) );
			} elseif ( 'cancelled' === $status ) {
				keel_admin_notice( 'info', __( 'The last scan was cancelled. The results are from the scan before it.', 'keel-speed-security' ) );
			}
			?>
			<?php if ( $last ) : ?>
				<div class="st-mwhero__counts">
					<?php
					foreach ( array( 'critical', 'high', 'medium', 'low' ) as $sev ) {
						$n = count( array_filter( $open, function ( $f ) use ( $sev ) { return $sev === $f['severity'] || ( 'low' === $sev && 'info' === $f['severity'] ); } ) );
						printf( '<div class="st-mwhero__count st-mwhero__count--%1$s"><b>%2$s</b><span>%3$s</span></div>', esc_attr( $n ? $sev : 'zero' ), esc_html( number_format_i18n( $n ) ), esc_html( 'low' === $sev ? __( 'Low and info', 'keel-speed-security' ) : $labels[ $sev ] ) );
					}
					?>
					<div class="st-mwhero__count st-mwhero__count--zero"><b><?php echo esc_html( number_format_i18n( (int) $last['files'] ) ); ?></b><span><?php esc_html_e( 'files checked', 'keel-speed-security' ); ?></span></div>
				</div>
			<?php endif; ?>

			<?php if ( $bad ) : ?>
				<p class="st-mwhero__how"><?php echo wp_kses( keel_icon( 'info', 14 ), keel_allowed_html() ); ?><?php echo function_exists( 'keel_fscan_fix_button' ) ? esc_html__( 'Clean removes the bad files to quarantine (you can restore them), replaces changed WordPress and plugin files with the official copy, and takes admin rights from accounts added by malware. Each threat below also has its own button, plus View and Edit.', 'keel-speed-security' ) : esc_html__( 'Open each threat to see the file and the lines that matched, then remove the bad code (or the file) by hand. One-click cleaning is part of Keel Pro.', 'keel-speed-security' ); ?></p>
			<?php endif; ?>
			<?php if ( $bad && 'overview' === $where ) : ?>
				<div class="st-mwhero__top5">
					<?php foreach ( array_slice( $bad, 0, 5 ) as $f ) : ?>
						<div class="st-mwhero__item">
							<?php echo wp_kses( keel_admin_pill( 'bad', $labels[ $f['severity'] ] ), keel_allowed_html() ); ?>
							<span><strong><?php echo esc_html( $f['title'] ); ?></strong><code><?php echo esc_html( $f['path'] ); ?></code></span>
							<?php keel_fscan_file_buttons( $f ); ?>
							<?php if ( function_exists( 'keel_fscan_fix_button' ) && in_array( $f['fix'], array( 'repair', 'quarantine', 'neutralize' ), true ) ) : ?>
								<?php echo wp_kses( keel_fscan_fix_button( array( $f['id'] ), false, $f['fix'] ), keel_allowed_html() ); ?>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<a class="st-link" href="<?php echo esc_url( keel_admin_url( 'monitoring', 'malware' ) ); ?>"><?php esc_html_e( 'See every finding and clean them', 'keel-speed-security' ); ?> &rarr;</a>
				</div>
			<?php elseif ( $last && 'overview' === $where ) : ?>
				<p class="st-mwhero__more"><a class="st-link" href="<?php echo esc_url( keel_admin_url( 'monitoring', 'malware' ) ); ?>"><?php esc_html_e( 'See the full report', 'keel-speed-security' ); ?> &rarr;</a></p>
			<?php endif; ?>

			<?php if ( count( $history ) > 1 || ( $history && 'page' === $where ) ) : ?>
				<details class="st-mwhero__history"<?php echo 'page' === $where ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Recent scans', 'keel-speed-security' ); ?></summary>
					<table class="st-table">
						<thead><tr><th><?php esc_html_e( 'When', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Files', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Critical / high', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Medium', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Took', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Started by', 'keel-speed-security' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( array_slice( $history, 0, 6 ) as $h ) : ?>
								<?php $serious = (int) ( $h['counts']['critical'] ?? 0 ) + (int) ( $h['counts']['high'] ?? 0 ); ?>
								<tr>
									<td><?php echo esc_html( wp_date( 'j M Y, H:i', (int) $h['time'] ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( (int) $h['files'] ) ); ?></td>
									<td><?php echo wp_kses( $serious ? keel_admin_pill( 'bad', (string) $serious ) : keel_admin_pill( 'ok', '0' ), keel_allowed_html() ); ?></td>
									<td><?php echo esc_html( (string) (int) ( $h['counts']['medium'] ?? 0 ) ); ?></td>
									<td><?php echo esc_html( human_time_diff( 0, max( 1, (int) $h['took'] ) ) ); ?></td>
									<td><?php echo 'schedule' === $h['by'] ? esc_html__( 'Schedule', 'keel-speed-security' ) : esc_html__( 'You', 'keel-speed-security' ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</details>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $bad ) : ?>
			<?php keel_fscan_help_ad(); ?>
			<div class="st-mwpop" data-mw-pop="<?php echo esc_attr( (string) ( $last['time'] ?? 0 ) ); ?>" hidden>
				<div class="st-mwpop__card" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Help with the malware', 'keel-speed-security' ); ?>">
					<button type="button" class="st-mwpop__x" data-mw-pop-close aria-label="<?php esc_attr_e( 'Close', 'keel-speed-security' ); ?>">&times;</button>
					<span class="st-mwpop__badge"><?php echo wp_kses( keel_icon( 'alert', 28 ), keel_allowed_html() ); ?></span>
					<h2>
						<?php
						/* translators: %d: count */
						echo esc_html( sprintf( _n( 'The scan found %d threat', 'The scan found %d threats', count( $bad ), 'keel-speed-security' ), count( $bad ) ) );
						?>
					</h2>
					<p><?php esc_html_e( 'You can look at each file and clean it yourself. If you would rather not take any chances, the team behind Keel removes the malware, repairs the site and closes the hole the attacker used.', 'keel-speed-security' ); ?></p>
					<div class="st-mwpop__actions">
						<a class="st-btn st-btn--primary st-btn--lg" href="<?php echo esc_url( keel_fscan_call_url() ); ?>" data-mp-modal data-mw-pop-close target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'phone', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Get help: Book a free call', 'keel-speed-security' ); ?></span></a>
						<button type="button" class="st-btn st-btn--lg" data-mw-pop-close><?php esc_html_e( 'I will look at it myself', 'keel-speed-security' ); ?></button>
					</div>
				</div>
			</div>
		<?php elseif ( 'overview' !== $where || $last ) : ?>
			<p class="st-mwhero__hint"><?php echo wp_kses( keel_icon( 'phone', 14 ), keel_allowed_html() ); ?><?php esc_html_e( 'Strange redirects, spam pages or a Google warning, but the scan looks clean?', 'keel-speed-security' ); ?> <a href="<?php echo esc_url( keel_fscan_call_url() ); ?>" data-mp-modal target="_blank" rel="noopener"><?php esc_html_e( 'Book a free call with our team', 'keel-speed-security' ); ?></a></p>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * Booking page of the WpToHeadless team (opens in the Keel popup).
 *
 * @return string
 */
function keel_fscan_call_url() {
	return add_query_arg( array( 'embed' => 'true', 'theme' => 'dark', 'layout' => 'month_view' ), KEEL_MEETING_URL );
}

/**
 * Malware removal service box, shown when the scan finds threats.
 */
function keel_fscan_help_ad() {
	?>
	<div class="st-mwhelp">
		<div class="st-mwhelp__glow" aria-hidden="true"></div>
		<div class="st-mwhelp__body">
			<span class="st-mwhelp__eyebrow"><?php echo wp_kses( keel_icon( 'shield', 13 ), keel_allowed_html() ); ?><?php esc_html_e( 'Hacked? Do not panic', 'keel-speed-security' ); ?></span>
			<h3><?php esc_html_e( 'We remove the malware and repair your site', 'keel-speed-security' ); ?></h3>
			<p><?php esc_html_e( 'The WpToHeadless team, who build Keel, clean hacked WordPress sites by hand: nothing is guessed, nothing is left behind.', 'keel-speed-security' ); ?></p>
			<ul>
				<li><?php echo wp_kses( keel_icon( 'check-circle', 15 ), keel_allowed_html() ); ?><?php esc_html_e( 'Malware, backdoors and spam removed; changed files repaired', 'keel-speed-security' ); ?></li>
				<li><?php echo wp_kses( keel_icon( 'check-circle', 15 ), keel_allowed_html() ); ?><?php esc_html_e( 'The hole the attacker used found and closed', 'keel-speed-security' ); ?></li>
				<li><?php echo wp_kses( keel_icon( 'check-circle', 15 ), keel_allowed_html() ); ?><?php esc_html_e( 'Google and browser warnings cleared (review request)', 'keel-speed-security' ); ?></li>
				<li><?php echo wp_kses( keel_icon( 'check-circle', 15 ), keel_allowed_html() ); ?><?php esc_html_e( 'Passwords, keys and admin accounts reset safely', 'keel-speed-security' ); ?></li>
			</ul>
			<div class="st-mwhelp__actions">
				<a class="st-btn st-btn--lg st-mwhelp__cta" href="<?php echo esc_url( keel_fscan_call_url() ); ?>" data-mp-modal target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'phone', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Book a free call', 'keel-speed-security' ); ?></span></a>
				<a class="st-btn st-btn--lg st-mwhelp__alt" href="<?php echo esc_url( 'mailto:' . KEEL_CONTACT_EMAIL . '?subject=' . rawurlencode( 'Malware cleanup: ' . home_url() ) ); ?>"><?php echo wp_kses( keel_icon( 'mail', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Email us', 'keel-speed-security' ); ?></span></a>
			</div>
		</div>
	</div>
	<?php
}

/**
 * View / What changed / Edit buttons for a file finding.
 *
 * @param array $f Finding.
 */
function keel_fscan_file_buttons( $f ) {
	if ( ! in_array( $f['kind'], array( 'file', 'mu', 'db' ), true ) ) {
		return;
	}
	echo '<span class="st-mw__btns">';
	echo '<a class="st-btn st-btn--small" data-mp-modal target="_blank" rel="noopener" href="' . esc_url( keel_fscan_view_url( $f['id'] ) ) . '">' . esc_html__( 'View', 'keel-speed-security' ) . '</a>';
	if ( 'modified' === ( $f['why'] ?? '' ) ) {
		echo '<a class="st-btn st-btn--small" data-mp-modal target="_blank" rel="noopener" href="' . esc_url( keel_fscan_view_url( $f['id'], 'diff' ) ) . '">' . esc_html__( 'What changed', 'keel-speed-security' ) . '</a>';
	}
	if ( in_array( $f['kind'], array( 'file', 'mu' ), true ) && empty( $f['too_big'] ) && keel_fscan_can_edit() ) {
		echo '<a class="st-btn st-btn--small" data-mp-modal target="_blank" rel="noopener" href="' . esc_url( keel_fscan_view_url( $f['id'], 'edit' ) ) . '">' . esc_html__( 'Edit', 'keel-speed-security' ) . '</a>';
	}
	echo '</span>';
}

/**
 * Whether files may be edited from the scan results. The editor switch (and DISALLOW_FILE_EDIT) applies here too.
 *
 * @return bool
 */
function keel_fscan_can_edit() {
	return false;
}

/**
 * Panel: Monitoring > Malware scan.
 */
function keel_panel_file_scan() {
	$state    = keel_fscan_state();
	$findings = keel_fscan_findings();
	$status   = (string) ( $state['status'] ?? '' );
	$can_fix  = function_exists( 'keel_fscan_fix_button' );
	$open     = array_filter( $findings, function ( $f ) { return 'open' === ( $f['status'] ?? 'open' ); } );
	$bad      = array_filter( $open, function ( $f ) { return keel_fscan_rank( $f['severity'] ) >= 3; } );

	keel_fscan_hero( 'page' );

	if ( $findings ) {
		$groups = array(
			'threats' => array( __( 'Threats', 'keel-speed-security' ), 'alert', function ( $f ) { return 'open' === $f['status'] && keel_fscan_rank( $f['severity'] ) >= 3; } ),
			'decide'  => array( __( 'Needs your decision', 'keel-speed-security' ), 'eye', function ( $f ) { return 'open' === $f['status'] && 2 === keel_fscan_rank( $f['severity'] ); } ),
			'notes'   => array( __( 'Review notes', 'keel-speed-security' ), 'info', function ( $f ) { return 'open' === $f['status'] && keel_fscan_rank( $f['severity'] ) <= 1; } ),
			'ignored' => array( __( 'Ignored', 'keel-speed-security' ), 'check-circle', function ( $f ) { return 'ignored' === $f['status']; } ),
		);
		foreach ( $groups as $key => $group ) {
			$rows = array_filter( $findings, $group[2] );
			if ( ! $rows ) {
				continue;
			}
			$fixable = array_filter( $rows, function ( $f ) { return in_array( $f['fix'], array( 'repair', 'quarantine', 'neutralize' ), true ); } );
			$action  = '';
			if ( 'threats' === $key && $fixable ) {
				$action = $can_fix ? keel_fscan_fix_button( array_keys( $fixable ), true ) : '<a class="st-btn st-btn--small st-btn--primary" href="' . esc_url( keel_upgrade_url( 'malware' ) ) . '" target="_blank" rel="noopener">' . keel_icon( 'sparkles', 16 ) . '<span>' . esc_html__( 'Clean in one click with Keel Pro', 'keel-speed-security' ) . '</span></a>';
			}
			/* translators: %d: count */
			keel_admin_card_open( $group[0], $group[1], sprintf( _n( '%d item', '%d items', count( $rows ), 'keel-speed-security' ), count( $rows ) ), $action );
			if ( 'notes' === $key ) {
				echo '<p class="st-muted">' . esc_html__( 'Changes and additions that are usually fine (an update, a new plugin), listed so nothing changes unnoticed.', 'keel-speed-security' ) . '</p>';
			}
			echo '<div class="st-mw__list">';
			foreach ( array_slice( $rows, 0, 200 ) as $f ) {
				keel_fscan_render_row( $f, $can_fix );
			}
			echo '</div>';
			keel_admin_card_close();
		}
	}

	if ( function_exists( 'keel_fscan_panel_quarantine' ) ) {
		keel_fscan_panel_quarantine();
	}

	// Coverage.
	$cov = (array) ( $state['coverage'] ?? array() );
	if ( 'done' === $status ) {
		$notes = array();
		if ( ! empty( $cov['no_checksums'] ) ) {
			/* translators: %s: names */
			$notes[] = sprintf( __( 'No official checksums (premium, custom or closed plugins), so their files were read with the rules and tracked for changes instead: %s.', 'keel-speed-security' ), implode( ', ', array_slice( (array) $cov['no_checksums'], 0, 20 ) ) );
		}
		$notes[] = __( 'Themes have no official checksums: their files were read with the rules and tracked for changes.', 'keel-speed-security' );
		if ( ! empty( $cov['large'] ) ) {
			/* translators: 1: count, 2: size */
			$notes[] = sprintf( _n( '%1$d file is larger than %2$d MB and was not read: ', '%1$d files are larger than %2$d MB and were not read: ', count( $cov['large'] ), 'keel-speed-security' ), count( $cov['large'] ), (int) keel_setting( 'malware_max_size' ) ) . implode( ', ', array_slice( (array) $cov['large'], 0, 10 ) );
		}
		if ( ! empty( $cov['locked'] ) ) {
			/* translators: %s: files */
			$notes[] = sprintf( __( 'Could not be read (no permission, or locked by the server\'s antivirus, which usually means it found malware in them): %s', 'keel-speed-security' ), implode( ', ', array_slice( (array) $cov['locked'], 0, 20 ) ) );
		}
		if ( ! empty( $cov['unreadable'] ) ) {
			/* translators: %d: count */
			$notes[] = sprintf( _n( '%d folder could not be opened.', '%d folders could not be opened.', (int) $cov['unreadable'], 'keel-speed-security' ), (int) $cov['unreadable'] );
		}
		if ( ! empty( $cov['excluded'] ) ) {
			/* translators: %s: paths */
			$notes[] = sprintf( __( 'Skipped on purpose (settings): %s', 'keel-speed-security' ), implode( ', ', (array) $cov['excluded'] ) );
		}
		if ( ! empty( $state['roots'] ) ) {
			/* translators: %s: folders */
			array_unshift( $notes, sprintf( __( 'Scanned: %s.', 'keel-speed-security' ), implode( ', ', (array) $state['roots'] ) ) );
		}
		$notes[] = __( 'Not checked: version-control and node_modules folders, the account\'s mail, logs and settings folders, non-PHP files in cache folders, and Keel\'s own backups.', 'keel-speed-security' );
		keel_admin_card_open( __( 'What was scanned, and what was not fully checked', 'keel-speed-security' ), 'info', __( 'An area that was not checked is never counted as clean.', 'keel-speed-security' ) );
		echo '<ul class="st-mw__notes">';
		foreach ( $notes as $note ) {
			echo '<li>' . esc_html( $note ) . '</li>';
		}
		echo '</ul>';
		keel_admin_card_close();
	}

	keel_admin_card_open( __( 'Check one file', 'keel-speed-security' ), 'search', __( 'See exactly what the scanner thinks of a file: where it belongs, whether it matches an official copy, and which rules match.', 'keel-speed-security' ) );
	echo '<div class="st-mw__check"><input type="text" class="regular-text code" data-mw-path placeholder="wp-content/themes/my-theme/functions.php"> <button type="button" class="st-btn st-btn--small" data-mw="check">' . esc_html__( 'Check', 'keel-speed-security' ) . '</button></div><div data-mw-check-out></div>';
	keel_admin_card_close();
}

/**
 * One finding row.
 *
 * @param array $f Finding.
 * @param bool  $can_fix Cleaning available.
 */
function keel_fscan_render_row( $f, $can_fix ) {
	$labels = keel_fscan_labels();
	$tone   = keel_fscan_rank( $f['severity'] ) >= 3 ? 'bad' : ( 'medium' === $f['severity'] ? 'warn' : 'info' );
	$conf   = array( 'high' => __( 'high confidence', 'keel-speed-security' ), 'medium' => __( 'medium confidence', 'keel-speed-security' ), 'low' => __( 'low confidence', 'keel-speed-security' ) );
	?>
	<details class="st-mw__row st-mw__row--<?php echo esc_attr( $tone ); ?>"<?php echo 'bad' === $tone && 'open' === $f['status'] ? ' open' : ''; ?>>
		<summary>
			<?php echo wp_kses( keel_admin_pill( $tone, $labels[ $f['severity'] ] ), keel_allowed_html() ); ?>
			<span class="st-mw__what"><strong><?php echo esc_html( $f['title'] ); ?></strong><code><?php echo esc_html( $f['path'] ); ?></code></span>
			<?php if ( ! empty( $f['new'] ) && 'info' !== $f['severity'] ) : ?><span class="st-mw__new"><?php esc_html_e( 'New', 'keel-speed-security' ); ?></span><?php endif; ?>
		</summary>
		<div class="st-mw__body">
			<p class="st-muted"><?php echo esc_html( $conf[ $f['confidence'] ] ?? '' ); ?><?php echo ! empty( $f['item'] ) ? ' · ' . esc_html( $f['item'] ) : ''; ?></p>
			<?php if ( count( (array) $f['reasons'] ) > 1 ) : ?>
				<ul class="st-mw__reasons"><?php foreach ( $f['reasons'] as $why ) : ?><li><?php echo esc_html( $why ); ?></li><?php endforeach; ?></ul>
			<?php endif; ?>
			<?php if ( ! empty( $f['evidence'] ) ) : ?>
				<pre class="st-mw__evidence"><?php foreach ( $f['evidence'] as $n => $line ) { echo esc_html( str_pad( (string) $n, 5, ' ', STR_PAD_LEFT ) . '  ' . $line ) . "\n"; } ?></pre>
			<?php endif; ?>
			<div class="st-mw__actions">
				<?php keel_fscan_file_buttons( $f ); ?>
				<?php if ( 'db' === $f['kind'] && 0 === (int) ( $f['table'] ?? -1 ) ) : ?>
					<a class="st-btn st-btn--small" href="<?php echo esc_url( (string) get_edit_post_link( (int) explode( ':', $f['ref'] )[1], 'raw' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Edit', 'keel-speed-security' ); ?></a>
				<?php elseif ( 'user' === $f['kind'] ) : ?>
					<a class="st-btn st-btn--small" href="<?php echo esc_url( get_edit_user_link( (int) $f['user'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open account', 'keel-speed-security' ); ?></a>
				<?php endif; ?>
				<?php if ( 'open' === $f['status'] && in_array( $f['fix'], array( 'repair', 'quarantine', 'neutralize' ), true ) ) : ?>
					<?php if ( $can_fix ) : ?>
						<?php echo wp_kses( keel_fscan_fix_button( array( $f['id'] ), false, $f['fix'] ), keel_allowed_html() ); ?>
					<?php else : ?>
						<a class="st-btn st-btn--small" href="<?php echo esc_url( keel_upgrade_url( 'malware' ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'sparkles', 14 ), keel_allowed_html() ); ?><span><?php echo esc_html( array( 'repair' => __( 'Repair (Keel Pro)', 'keel-speed-security' ), 'quarantine' => __( 'Quarantine (Keel Pro)', 'keel-speed-security' ), 'neutralize' => __( 'Neutralize (Keel Pro)', 'keel-speed-security' ) )[ $f['fix'] ] ); ?></span></a>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( 'review' === $f['fix'] && 'open' === $f['status'] ) : ?>
					<span class="st-muted"><?php esc_html_e( 'WordPress needs this file: remove only the bad lines and keep the rest.', 'keel-speed-security' ); ?></span>
				<?php endif; ?>
				<button type="button" class="st-btn st-btn--small st-btn--ghost" data-mw="<?php echo 'ignored' === $f['status'] ? 'unignore' : 'ignore'; ?>" data-id="<?php echo esc_attr( $f['id'] ); ?>"><?php echo 'ignored' === $f['status'] ? esc_html__( 'Stop ignoring', 'keel-speed-security' ) : esc_html__( 'Ignore (it is fine)', 'keel-speed-security' ); ?></button>
			</div>
		</div>
	</details>
	<?php
}

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a script.
		$section = isset( $_GET['section'] ) ? sanitize_key( $_GET['section'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cat     = isset( $_GET['cat'] ) ? sanitize_key( $_GET['cat'] ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'toplevel_page_' . KEEL_ADMIN_SLUG === $hook && ( 'malware' === $section || ( 'overview' === $cat && in_array( $section, array( '', 'dashboard' ), true ) ) ) ) {
			wp_enqueue_script( 'keel-file-scan', KEEL_URI . '/assets/admin/file-scan.js', array( 'keel-admin' ), keel_asset_version( 'assets/admin/file-scan.js' ), true );
			wp_localize_script(
				'keel-file-scan',
				'KeelMalware',
				array(
					'confirmCancel' => __( 'Cancel the scan? The results of the previous scan stay.', 'keel-speed-security' ),
					'failed'        => __( 'The scan step failed. It carries on in the background; reload the page in a minute.', 'keel-speed-security' ),
					'scanning'      => __( 'Scanning your site for malware', 'keel-speed-security' ),
					'starting'      => __( 'Starting', 'keel-speed-security' ),
				)
			);
		}
	}
);

// Scans now read this WordPress folder unless asked for more; sites still on the old default follow once.
add_action(
	'admin_init',
	function () {
		if ( get_option( 'keel_malware_scope_v2' ) ) {
			return;
		}
		update_option( 'keel_malware_scope_v2', 1, false );
		if ( 'account' === keel_setting( 'malware_scope' ) ) {
			keel_setting_update( 'malware_scope', 'site' );
		}
	}
);
