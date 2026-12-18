<?php
/**
 * robots.txt editor with checks.
 *
 * WordPress builds robots.txt on the fly. Keel adds your own lines to it.
 * When a real robots.txt file exists, the server sends that instead, so the
 * editor edits the file.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Path of a real robots.txt file, or '' when there is none.
 *
 * @return string
 */
function keel_robots_file() {
	$file = ABSPATH . 'robots.txt';
	return is_file( $file ) ? $file : '';
}

/**
 * Whether files may be edited from wp-admin.
 *
 * @return bool
 */
function keel_robots_can_edit() {
	// robots.txt holds no code, so only DISALLOW_FILE_MODS (no file changes at all) locks it.
	if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
		return false;
	}
	$file = keel_robots_file();
	return '' === $file || wp_is_writable( $file );
}

add_filter(
	'robots_txt',
	function ( $output, $public ) {
		$extra = trim( (string) get_option( 'keel_robots_extra', '' ) );
		return $extra && $public ? rtrim( $output ) . "\n\n" . $extra . "\n" : $output;
	},
	20,
	2
);

/**
 * What robots.txt sends right now.
 *
 * @return string
 */
function keel_robots_current() {
	$file = keel_robots_file();
	if ( $file ) {
		return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	// Same as WordPress's do_robots().
	$public = (string) get_option( 'blog_public' );
	$out    = "User-agent: *\n";
	if ( '0' === $public ) {
		$out .= "Disallow: /\n";
	} else {
		$path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
		$out .= "Disallow: $path/wp-admin/\nAllow: $path/wp-admin/admin-ajax.php\n";
	}
	return (string) apply_filters( 'robots_txt', $out, $public );
}

/**
 * Problems in a robots.txt text.
 *
 * @param string $text robots.txt.
 * @return array[] Each: state (bad|warn), text.
 */
function keel_robots_check( $text ) {
	$out     = array();
	$agent   = '';
	$any     = false;
	$sitemap = false;
	$known   = array( 'user-agent', 'disallow', 'allow', 'sitemap', 'crawl-delay', 'host', 'clean-param', 'content-signal' );
	foreach ( preg_split( '/\R/', $text ) as $i => $line ) {
		$line = trim( preg_replace( '/#.*$/', '', $line ) );
		if ( '' === $line ) {
			continue;
		}
		if ( false === strpos( $line, ':' ) ) {
			/* translators: %d: line number */
			$out[] = array( 'warn', sprintf( __( 'Line %d is not a valid rule (it needs a colon, like "Disallow: /path").', 'keel-speed-security' ), $i + 1 ) );
			continue;
		}
		list( $key, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
		$key                 = strtolower( $key );
		if ( ! in_array( $key, $known, true ) ) {
			/* translators: 1: line number, 2: word */
			$out[] = array( 'warn', sprintf( __( 'Line %1$d: "%2$s" is not a rule search engines know.', 'keel-speed-security' ), $i + 1, $key ) );
		} elseif ( 'user-agent' === $key ) {
			$agent = $value;
		} elseif ( 'sitemap' === $key ) {
			$sitemap = true;
		} elseif ( in_array( $key, array( 'allow', 'disallow' ), true ) ) {
			if ( '' === $agent ) {
				/* translators: %d: line number */
				$out[] = array( 'warn', sprintf( __( 'Line %d comes before any "User-agent" line, so search engines ignore it.', 'keel-speed-security' ), $i + 1 ) );
			}
			if ( 'disallow' === $key && '*' === $agent && '/' === $value ) {
				$any = true;
			}
			if ( 'disallow' === $key && preg_match( '#^/(wp-content|wp-includes)/?$|\.(css|js)\$?$#i', $value ) ) {
				/* translators: %s: rule */
				$out[] = array( 'warn', sprintf( __( '"Disallow: %s" stops Google loading styles or scripts, so it cannot see the pages as visitors do.', 'keel-speed-security' ), $value ) );
			}
		}
	}
	if ( $any ) {
		array_unshift( $out, array( 'bad', __( '"Disallow: /" for all search engines hides the whole site from Google.', 'keel-speed-security' ) ) );
	}
	if ( '0' === (string) get_option( 'blog_public' ) ) {
		array_unshift( $out, array( 'bad', __( 'Settings › Reading asks search engines not to index this site.', 'keel-speed-security' ) ) );
	}
	if ( ! $sitemap ) {
		$out[] = array( 'warn', __( 'No "Sitemap:" line. Adding one helps search engines find every page.', 'keel-speed-security' ) );
	}
	return $out;
}

add_action(
	'admin_post_keel_robots_save',
	function () {
		check_admin_referer( 'keel_robots_save' );
		if ( ! current_user_can( 'manage_options' ) || ! keel_robots_can_edit() ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		$text = isset( $_POST['robots'] ) ? sanitize_textarea_field( wp_unslash( $_POST['robots'] ) ) : '';
		$text = substr( str_replace( "\r\n", "\n", $text ), 0, 20000 );
		$file = keel_robots_file();
		if ( $file ) {
			$ok = false !== file_put_contents( $file, rtrim( $text ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} else {
			$ok = true;
			update_option( 'keel_robots_extra', trim( $text ), false );
		}
		if ( function_exists( 'keel_activity' ) ) {
			keel_activity( __( 'robots.txt changed', 'keel-speed-security' ), 'robots.txt', 'settings' );
		}
		wp_safe_redirect( keel_admin_url( 'seo', 'robots', array( 'notice' => $ok ? 'robots_saved' : 'robots_failed' ) ) );
		exit;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $texts ) {
		return $texts + array(
			'robots_saved'  => array( 'ok', __( 'robots.txt saved.', 'keel-speed-security' ) ),
			'robots_failed' => array( 'bad', __( 'Could not write robots.txt. Check the file permissions.', 'keel-speed-security' ) ),
		);
	}
);

/**
 * SEO › robots.txt.
 */
function keel_panel_robots() {
	$file    = keel_robots_file();
	$can     = keel_robots_can_edit();
	$current = keel_robots_current();
	$edit    = $file ? $current : (string) get_option( 'keel_robots_extra', '' );

	keel_admin_card_open(
		__( 'Edit robots.txt', 'keel-speed-security' ),
		'file-text',
		$file
			? __( 'This site has a real robots.txt file, so the server sends it as it is. You are editing that file.', 'keel-speed-security' )
			: __( 'WordPress makes robots.txt for you, and Keel adds the sitemap and AI bot rules to it. Add your own rules here; they go at the end.', 'keel-speed-security' )
	);
	if ( ! $can ) {
		echo '<p class="st-muted">' . esc_html( keel_robots_file() && ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ? __( 'WordPress cannot write the robots.txt file (file permissions).', 'keel-speed-security' ) : __( 'File changes are switched off on this site (DISALLOW_FILE_MODS in wp-config.php).', 'keel-speed-security' ) ) . '</p>';
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="keel_robots_save">
		<?php wp_nonce_field( 'keel_robots_save' ); ?>
		<textarea name="robots" class="st-input st-code" rows="10" spellcheck="false" <?php disabled( ! $can ); ?> placeholder="User-agent: *&#10;Disallow: /private/"><?php echo esc_textarea( $edit ); ?></textarea>
		<p><button type="submit" class="st-btn st-btn--primary" <?php disabled( ! $can ); ?>><?php esc_html_e( 'Save', 'keel-speed-security' ); ?></button>
			<a class="st-btn" href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'external', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Open robots.txt', 'keel-speed-security' ); ?></span></a></p>
	</form>
	<?php
	keel_admin_card_close();

	$problems = keel_robots_check( $current );
	keel_admin_card_open( __( 'What search engines get', 'keel-speed-security' ), 'eye', $problems ? __( 'Keel checked the robots.txt below and found something to look at.', 'keel-speed-security' ) : __( 'Keel checked the robots.txt below and found no problems.', 'keel-speed-security' ) );
	foreach ( $problems as $p ) {
		echo '<p>' . wp_kses( keel_admin_pill( $p[0], 'bad' === $p[0] ? __( 'Problem', 'keel-speed-security' ) : __( 'Check', 'keel-speed-security' ) ), keel_allowed_html() ) . ' ' . esc_html( $p[1] ) . '</p>';
	}
	echo '<pre class="st-pre">' . esc_html( $current ) . '</pre>';
	keel_admin_card_close();
}
