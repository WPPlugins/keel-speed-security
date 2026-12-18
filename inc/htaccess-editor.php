<?php
/**
 * .htaccess editor. Keeps the last five versions and puts the old file back
 * by itself when the site stops loading after a save.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Path of the site's root .htaccess.
 *
 * @return string
 */
function keel_htaccess_file() {
	if ( ! function_exists( 'get_home_path' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	return get_home_path() . '.htaccess';
}

/**
 * Why the file cannot be edited, or '' when it can.
 *
 * @return string
 */
function keel_htaccess_blocked() {
	if ( function_exists( 'keel_server_type' ) && 'nginx' === keel_server_type() ) {
		return __( 'This server runs Nginx, which does not read .htaccess files.', 'keel-speed-security' );
	}
	if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
		return __( 'File changes are switched off on this site (DISALLOW_FILE_MODS in wp-config.php).', 'keel-speed-security' );
	}
	if ( keel_setting( 'disable_file_edit' ) ) {
		return __( 'Locked while Hardening › WordPress › "Turn off the code editor in wp-admin" is on. Switch that off while you edit, then back on.', 'keel-speed-security' );
	}
	if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
		return __( 'File editing is switched off in wp-config.php (DISALLOW_FILE_EDIT).', 'keel-speed-security' );
	}
	$file = keel_htaccess_file();
	if ( is_file( $file ) ? ! wp_is_writable( $file ) : ! wp_is_writable( dirname( $file ) ) ) {
		return __( 'WordPress cannot write the .htaccess file (file permissions).', 'keel-speed-security' );
	}
	return '';
}

/**
 * HTTP status of the home page and one static file, or 0 when the test could not run.
 *
 * @return int Worst status seen.
 */
function keel_htaccess_test() {
	$worst = 0;
	foreach ( array( add_query_arg( 'keel-check', time(), home_url( '/' ) ), KEEL_URI . '/assets/admin/admin.css?keel-check=' . time() ) as $url ) {
		$res = wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 3, 'sslverify' => false, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
		if ( is_wp_error( $res ) ) {
			continue;
		}
		$worst = max( $worst, (int) wp_remote_retrieve_response_code( $res ) );
	}
	return $worst;
}

/**
 * Save a new .htaccess, testing the site afterwards.
 *
 * @param string $text New content.
 * @return string Notice key.
 */
function keel_htaccess_save( $text ) {
	$file = keel_htaccess_file();
	$old  = is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	$text = rtrim( str_replace( "\r\n", "\n", $text ) ) . "\n";
	if ( $text === $old ) {
		return 'htaccess_same';
	}
	$backups = (array) get_option( 'keel_htaccess_backups', array() );
	array_unshift( $backups, array( 'time' => time(), 'content' => $old ) );
	update_option( 'keel_htaccess_backups', array_slice( $backups, 0, 5 ), false );

	$before = keel_htaccess_test();
	if ( false === file_put_contents( $file, $text, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		return 'htaccess_failed';
	}
	$status = keel_htaccess_test();
	// A server error, or a site that worked and now refuses or loses its pages (403, 404...).
	if ( $status >= 500 || ( $before && $before < 400 && $status >= 400 ) ) {
		file_put_contents( $file, $old, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return 'htaccess_restored';
	}
	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( __( '.htaccess edited', 'keel-speed-security' ), '.htaccess', 'settings' );
	}
	return $status ? 'htaccess_saved' : 'htaccess_untested';
}

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_htaccess_save']    = array(
			'tools',
			'htaccess',
			function ( $post ) {
				if ( keel_htaccess_blocked() ) {
					return 'htaccess_failed';
				}
				return keel_htaccess_save( isset( $post['htaccess'] ) ? (string) $post['htaccess'] : '' );
			},
		);
		$tools['keel_htaccess_restore'] = array(
			'tools',
			'htaccess',
			function ( $post ) {
				$backups = (array) get_option( 'keel_htaccess_backups', array() );
				$i       = isset( $post['backup'] ) ? absint( $post['backup'] ) : -1;
				if ( keel_htaccess_blocked() || ! isset( $backups[ $i ] ) ) {
					return 'htaccess_failed';
				}
				return keel_htaccess_save( $backups[ $i ]['content'] );
			},
		);
		return $tools;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $texts ) {
		return $texts + array(
			'htaccess_saved'    => array( 'ok', __( '.htaccess saved. Keel loaded the site afterwards and it works.', 'keel-speed-security' ) ),
			'htaccess_untested' => array( 'warn', __( '.htaccess saved, but Keel could not load the site to test it (the server blocks requests to itself). Open the site in a new tab to check.', 'keel-speed-security' ) ),
			'htaccess_restored' => array( 'bad', __( 'The site stopped working after saving (an error or refused pages), so Keel put the previous .htaccess back. Nothing was changed.', 'keel-speed-security' ) ),
			'htaccess_same'     => array( 'info', __( 'Nothing changed.', 'keel-speed-security' ) ),
			'htaccess_failed'   => array( 'bad', __( 'Could not write .htaccess.', 'keel-speed-security' ) ),
		);
	}
);

/**
 * Site tools › .htaccess.
 */
function keel_panel_htaccess() {
	$blocked = keel_htaccess_blocked();
	$file    = keel_htaccess_file();
	$content = is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions

	keel_admin_card_open( __( 'Edit .htaccess', 'keel-speed-security' ), 'server', __( 'Server rules for Apache and LiteSpeed. A typo here can take the whole site down, so Keel tests the site after saving and puts the old file back if it breaks.', 'keel-speed-security' ) );
	if ( $blocked ) {
		echo '<p class="st-muted">' . esc_html( $blocked ) . '</p>';
	}
	if ( false !== strpos( $content, '# BEGIN Keel' ) ) {
		echo '<p class="st-muted">' . esc_html__( 'The parts between "# BEGIN Keel" and "# END Keel" are rewritten when you change Keel\'s settings; edit those settings instead. The same goes for "# BEGIN WordPress".', 'keel-speed-security' ) . '</p>';
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="keel_htaccess_save">
		<?php wp_nonce_field( 'keel_htaccess_save' ); ?>
		<textarea name="htaccess" class="st-input st-code" rows="18" spellcheck="false" <?php disabled( (bool) $blocked ); ?>><?php echo esc_textarea( $content ); ?></textarea>
		<p><button type="submit" class="st-btn st-btn--primary" <?php disabled( (bool) $blocked ); ?>><?php esc_html_e( 'Save and test', 'keel-speed-security' ); ?></button></p>
	</form>
	<?php
	keel_admin_card_close();

	$backups = (array) get_option( 'keel_htaccess_backups', array() );
	if ( $backups ) {
		keel_admin_card_open( __( 'Earlier versions', 'keel-speed-security' ), 'history', __( 'The last five versions before each save.', 'keel-speed-security' ) );
		echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'Saved over', 'keel-speed-security' ) . '</th><th class="num">' . esc_html__( 'Size', 'keel-speed-security' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $backups as $i => $b ) {
			echo '<tr><td>' . esc_html( human_time_diff( (int) $b['time'] ) ) . ' ' . esc_html__( 'ago', 'keel-speed-security' ) . '</td><td class="num">' . esc_html( size_format( strlen( (string) $b['content'] ) ) ?: '0 B' ) . '</td><td>';
			if ( ! $blocked ) {
				keel_admin_tool_button( 'keel_htaccess_restore', __( 'Put this version back', 'keel-speed-security' ), 'small', 'history', array( 'backup' => $i ), __( 'Replace the current .htaccess with this earlier version?', 'keel-speed-security' ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		keel_admin_card_close();
	}
}
