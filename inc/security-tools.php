<?php
/**
 * Security tools.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// keel_wp_config_path() lives in inc/page-cache.php.

/**
 * Write wp-config.php.
 *
 * @param string $text New contents.
 * @return bool
 */
function keel_wp_config_write( $text ) {
	$path = keel_wp_config_path();
	if ( ! $path || ! wp_is_writable( $path ) ) {
		return false;
	}
	if ( false === strpos( $text, 'DB_NAME' ) || false === strpos( $text, 'wp-settings.php' ) ) {
		return false;
	}
	try {
		token_get_all( $text, TOKEN_PARSE ); // Throws ParseError on a syntax error.
	} catch ( \Throwable $e ) {
		return false;
	}
	if ( ! keel_filesystem()->put_contents( $path, $text, fileperms( $path ) & 0777 ) ) {
		return false;
	}
	if ( function_exists( 'opcache_invalidate' ) ) {
		@opcache_invalidate( $path, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	clearstatcache( true, $path );
	return true;
}

/**
 * Backup before a tool runs.
 *
 * @param string $label Label.
 * @return true|WP_Error
 */
function keel_tool_backup_first( $label ) {
	if ( ! function_exists( 'keel_backup_database' ) ) {
		return new WP_Error( 'keel_no_backup', __( 'The backup module is missing, so the tool did not run.', 'keel-speed-security' ) );
	}
	$backup = keel_backup_database( $label );
	return is_wp_error( $backup ) ? new WP_Error( 'keel_no_backup', __( 'The database backup failed, so the tool did not run: ', 'keel-speed-security' ) . $backup->get_error_message() ) : true;
}

// Change user ID 1.

/**
 * Give user 1 a new ID.
 *
 * @return int|WP_Error New ID.
 */
function keel_tool_change_user_id() {
	global $wpdb;
	if ( is_multisite() ) {
		return new WP_Error( 'keel_multisite', __( 'Not available on multisite networks (user IDs are shared by every site).', 'keel-speed-security' ) );
	}
	if ( ! get_userdata( 1 ) ) {
		return new WP_Error( 'keel_no_user', __( 'There is no user with ID 1.', 'keel-speed-security' ) );
	}
	$ok = keel_tool_backup_first( 'before-user-id' );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$new = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->users}" ) + 1;
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->users} SET ID = %d WHERE ID = 1", $new ) );
	if ( ! get_userdata( $new ) && ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d", $new ) ) ) {
		return new WP_Error( 'keel_failed', __( 'The database refused the change. Nothing was changed.', 'keel-speed-security' ) );
	}
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->usermeta} SET user_id = %d WHERE user_id = 1", $new ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_author = %d WHERE post_author = 1", $new ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->comments} SET user_id = %d WHERE user_id = 1", $new ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->links} SET link_owner = %d WHERE link_owner = 1", $new ) );
	// WooCommerce orders and customers.
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = '_customer_user' AND meta_value = '1'", (string) $new ) );
	foreach ( array( 'wc_orders' => 'customer_id', 'wc_customer_lookup' => 'user_id', 'wc_order_stats' => 'customer_id' ) as $table => $column ) {
		$name = $wpdb->prefix . $table;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) === $name ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %d WHERE %i = 1', $name, $column, $new, $column ) );
		}
	}
	$wpdb->query( "ALTER TABLE {$wpdb->users} AUTO_INCREMENT = " . ( $new + 1 ) );
	// phpcs:enable
	clean_user_cache( 1 );
	clean_user_cache( $new );
	wp_cache_flush();
	if ( 1 === get_current_user_id() ) {
		wp_set_auth_cookie( $new, false );
	}
	/* translators: %d: new ID */
	keel_security_log( 'tool', sprintf( __( 'User ID 1 changed to %d', 'keel-speed-security' ), $new ), wp_get_current_user()->user_login );
	return $new;
}

// Change the database prefix.

/**
 * Rename the tables to a new random prefix.
 *
 * @return string|WP_Error New prefix.
 */
function keel_tool_change_db_prefix() {
	global $wpdb;
	if ( is_multisite() ) {
		return new WP_Error( 'keel_multisite', __( 'Not available on multisite networks.', 'keel-speed-security' ) );
	}
	$path = keel_wp_config_path();
	if ( ! $path || ! wp_is_writable( $path ) ) {
		return new WP_Error( 'keel_config', __( 'wp-config.php cannot be written by WordPress. Change the prefix by hand, or make the file writable for a moment.', 'keel-speed-security' ) );
	}
	$old    = $wpdb->prefix;
	$config = (string) keel_read_file( $path );
	$line   = '/(\$table_prefix\s*=\s*)([\'"])' . preg_quote( $old, '/' ) . '\2(\s*;)/';
	if ( 1 !== preg_match_all( $line, $config ) ) {
		return new WP_Error( 'keel_config', __( 'The $table_prefix line in wp-config.php has an unusual form, so it was not changed.', 'keel-speed-security' ) );
	}
	$new = 'k' . strtolower( wp_generate_password( 4, false, false ) ) . '_';
	$ok  = keel_tool_backup_first( 'before-db-prefix' );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Long-running task.
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) . '%' ) );
	if ( ! $tables ) {
		return new WP_Error( 'keel_tables', __( 'No tables with the current prefix were found.', 'keel-speed-security' ) );
	}
	// One RENAME TABLE statement renames every table at once (or none).
	$names = array();
	$back  = array();
	foreach ( $tables as $table ) {
		$target  = $new . substr( $table, strlen( $old ) );
		$names[] = $table;
		$names[] = $target;
		$back[]  = $target;
		$back[]  = $table;
	}
	$pairs = implode( ', ', array_fill( 0, count( $tables ), '%i TO %i' ) );
	if ( false === $wpdb->query( $wpdb->prepare( "RENAME TABLE {$pairs}", $names ) ) ) {
		return new WP_Error( 'keel_rename', __( 'The database refused to rename the tables. Nothing was changed.', 'keel-speed-security' ) . ' ' . $wpdb->last_error );
	}
	$length = strlen( $old ) + 1;
	$like   = $wpdb->esc_like( $old ) . '%';
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_name = CONCAT(%s, SUBSTRING(option_name, %d)) WHERE option_name LIKE %s', $new . 'options', $new, $length, $like ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s', $new . 'usermeta', $new, $length, $like ) );

	if ( ! keel_wp_config_write( preg_replace( $line, '${1}${2}' . $new . '${2}${3}', $config ) ) ) {
		// Put everything back.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_name = CONCAT(%s, SUBSTRING(option_name, %d)) WHERE option_name LIKE %s', $new . 'options', $old, strlen( $new ) + 1, $wpdb->esc_like( $new ) . '%' ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s', $new . 'usermeta', $old, strlen( $new ) + 1, $wpdb->esc_like( $new ) . '%' ) );
		$wpdb->query( $wpdb->prepare( "RENAME TABLE {$pairs}", $back ) );
		return new WP_Error( 'keel_config', __( 'wp-config.php could not be written, so every table was renamed back. Nothing changed.', 'keel-speed-security' ) );
	}
	// phpcs:enable
	$wpdb->set_prefix( $new );
	wp_cache_flush();
	/* translators: 1: old, 2: new */
	keel_security_log( 'tool', sprintf( __( 'Database prefix changed from %1$s to %2$s', 'keel-speed-security' ), $old, $new ), wp_get_current_user()->user_login );
	return $new;
}

// File permissions.

/**
 * Key files and folders with their permissions and a verdict.
 *
 * @return array[] { label, path, perms, state: ok|warn|bad, advice }.
 */
function keel_file_permissions() {
	$config = keel_wp_config_path();
	$items  = array(
		array( __( 'WordPress folder', 'keel-speed-security' ), keel_wp_dir(), 'dir' ),
		array( 'wp-config.php', $config, 'config' ),
		array( '.htaccess', keel_home_dir() . '.htaccess', 'file' ),
		array( 'index.php', keel_wp_dir() . 'index.php', 'file' ),
		array( 'wp-admin', keel_wp_dir() . 'wp-admin', 'dir' ),
		array( 'wp-includes', keel_wp_dir() . 'wp-includes', 'dir' ),
		array( 'wp-content', keel_content_dir(), 'dir' ),
		array( 'wp-content/plugins', keel_plugins_dir(), 'dir' ),
		array( 'wp-content/themes', get_theme_root(), 'dir' ),
		array( 'wp-content/uploads', wp_upload_dir( null, false )['basedir'], 'dir' ),
	);
	$out = array();
	foreach ( $items as $item ) {
		list( $label, $path, $kind ) = $item;
		if ( ! $path || ! file_exists( $path ) ) {
			continue;
		}
		$perms = fileperms( $path ) & 0777;
		$state = 'ok';
		$tip   = 'dir' === $kind ? __( '755 is right for folders.', 'keel-speed-security' ) : __( '644 is right for files.', 'keel-speed-security' );
		if ( $perms & 0002 ) {
			$state = 'bad';
			$tip   = __( 'Anyone on the server can change this. Set it to 755 (folders) or 644 (files) in your hosting file manager.', 'keel-speed-security' );
		} elseif ( 'config' === $kind && ( $perms & 0004 ) ) {
			$state = 'warn';
			$tip   = __( 'Other accounts on the server can read your database password. 640 or 600 is safer (ask your host if the site stops working).', 'keel-speed-security' );
		} elseif ( 'config' === $kind ) {
			$tip = __( 'Only the owner and the web server can read it. Good.', 'keel-speed-security' );
		}
		$out[] = array( 'label' => $label, 'path' => $path, 'perms' => sprintf( '%o', $perms ), 'state' => $state, 'advice' => $tip );
	}
	return $out;
}

// Change WordPress salts.

/**
 * New salts in wp-config.php, with Keel's encrypted values carried over.
 *
 * @return true|WP_Error
 */
function keel_tool_change_salts() {
	global $wpdb;
	$path = keel_wp_config_path();
	if ( ! $path || ! wp_is_writable( $path ) ) {
		return new WP_Error( 'keel_config', __( 'wp-config.php cannot be written by WordPress, so the salts were not changed.', 'keel-speed-security' ) );
	}
	if ( ! function_exists( 'openssl_encrypt' ) ) {
		return new WP_Error( 'keel_openssl', __( 'This server has no OpenSSL, which is needed to carry encrypted settings over.', 'keel-speed-security' ) );
	}
	$config = (string) keel_read_file( $path );
	$names  = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );
	$chars  = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!#%&()*+,-./:;<=>?@[]^_{|}~ ';
	$values = array();
	foreach ( $names as $name ) {
		$pattern = '/define\(\s*([\'"])' . $name . '\1\s*,\s*([\'"]).*?\2\s*\)\s*;/';
		if ( 1 !== preg_match_all( $pattern, $config ) ) {
			/* translators: %s: constant */
			return new WP_Error( 'keel_config', sprintf( __( '%s was not found in wp-config.php in the usual form, so nothing was changed.', 'keel-speed-security' ), $name ) );
		}
		$value = '';
		for ( $i = 0; $i < 64; $i++ ) {
			$value .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
		}
		$values[ $name ] = $value;
		$config          = preg_replace_callback(
			$pattern,
			function () use ( $name, $value ) {
				return "define( '" . $name . "', '" . $value . "' );";
			},
			$config
		);
	}
	$ok = keel_tool_backup_first( 'before-salts' );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}

	// Keel's encrypted values: decrypt with the old key, encrypt with the new one.
	$new_key   = hash( 'sha256', $values['AUTH_KEY'] . $values['AUTH_SALT'], true );
	$reencrypt = function ( $stored ) use ( $new_key ) {
		if ( ! is_string( $stored ) || 0 !== strpos( $stored, 'e:' ) ) {
			return $stored;
		}
		$plain = keel_decrypt( $stored );
		if ( '' === $plain ) {
			return $stored;
		}
		$iv = random_bytes( 16 );
		return 'e:' . base64_encode( $iv . openssl_encrypt( $plain, 'aes-256-cbc', $new_key, OPENSSL_RAW_DATA, $iv ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	};
	$walk      = function ( $value ) use ( &$walk, $reencrypt ) {
		return is_array( $value ) ? array_map( $walk, $value ) : $reencrypt( $value );
	};
	$changes = array();
	foreach ( array( defined( 'KEEL_SETTINGS_OPTION' ) ? KEEL_SETTINGS_OPTION : 'keel_settings', 'keel_google_oauth' ) as $option ) {
		$value = get_option( $option );
		if ( false !== $value ) {
			$changes[] = array( 'option', $option, $walk( $value ) );
		}
	}
	$meta = $wpdb->get_results( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ('_keel_2fa_secret', '_keel_2fa_pending')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $meta as $row ) {
		$changes[] = array( 'meta', $row, $reencrypt( maybe_unserialize( $row->meta_value ) ) );
	}

	if ( ! keel_wp_config_write( $config ) ) {
		return new WP_Error( 'keel_config', __( 'wp-config.php could not be written. Nothing was changed.', 'keel-speed-security' ) );
	}
	foreach ( $changes as $change ) {
		if ( 'option' === $change[0] ) {
			update_option( $change[1], $change[2] );
		} else {
			update_user_meta( (int) $change[1]->user_id, $change[1]->meta_key, $change[2] );
		}
	}
	// Backup codes were hashed with the old salt: they must be made again.
	$wpdb->query( "UPDATE {$wpdb->usermeta} SET meta_key = '_keel_2fa_backup_old' WHERE meta_key = '_keel_2fa_backup'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	update_option( 'keel_salts_changed', time(), false );
	keel_security_log( 'tool', __( 'WordPress salts changed: everyone was logged out', 'keel-speed-security' ), wp_get_current_user()->user_login );
	return true;
}

// Panel.

/**
 * A tool card with a confirm button.
 *
 * @param string $action Tool action.
 * @param string $title Title.
 * @param string $text Status text.
 * @param string $button Button label.
 * @param string $confirm Confirmation question.
 * @param bool   $enabled Whether the button can be used.
 */
function keel_tool_card( $action, $title, $text, $button, $confirm, $enabled ) {
	?>
	<div class="st-tool">
		<div>
			<strong><?php echo esc_html( $title ); ?></strong>
			<p class="st-muted"><?php echo esc_html( $text ); ?></p>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( $confirm ) ); ?>)">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="_st_return" value="<?php echo esc_attr( keel_admin_url( 'hardening', 'tools' ) ); ?>">
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="st-btn st-btn--small"<?php disabled( ! $enabled ); ?>><?php echo esc_html( $button ); ?></button>
		</form>
	</div>
	<?php
}

/**
 * Panel: Hardening > Security tools.
 */
function keel_panel_security_tools() {
	global $wpdb;
	$config   = keel_wp_config_path();
	$writable = $config && wp_is_writable( $config );
	$user1    = get_userdata( 1 );
	$single   = ! is_multisite();

	keel_admin_card_open( __( 'One-click fixes', 'keel-speed-security' ), 'wrench', __( 'Each tool asks first and makes a database backup before it changes anything (Site tools > Backups).', 'keel-speed-security' ) );
	echo '<div class="st-tools">';
	keel_tool_card(
		'keel_tool_user_id',
		__( 'Change user ID 1', 'keel-speed-security' ),
		$user1 ? sprintf( /* translators: %s: user */ __( 'User ID 1 is "%s". Attacks often assume user 1 is the administrator.', 'keel-speed-security' ), $user1->user_login ) : __( 'There is no user with ID 1. Nothing to do.', 'keel-speed-security' ),
		__( 'Change the ID', 'keel-speed-security' ),
		__( 'Give user 1 a new ID? Their posts, comments and orders follow them. A database backup is made first.', 'keel-speed-security' ),
		$user1 && $single
	);
	keel_tool_card(
		'keel_tool_db_prefix',
		__( 'Change the database prefix', 'keel-speed-security' ),
		'wp_' === $wpdb->prefix
			? __( 'Tables start with "wp_", which every attack tool tries first.', 'keel-speed-security' ) . ( $writable ? '' : ' ' . __( 'wp-config.php is not writable, so this cannot run.', 'keel-speed-security' ) )
			/* translators: %s: prefix */
			: sprintf( __( 'Tables start with "%s". You can still change it.', 'keel-speed-security' ), $wpdb->prefix ),
		__( 'Change the prefix', 'keel-speed-security' ),
		__( 'Rename every table to a new random prefix and update wp-config.php? A database backup is made first. Other plugins that hard-code "wp_" (rare) may need attention.', 'keel-speed-security' ),
		$writable && $single
	);
	$changed = (int) get_option( 'keel_salts_changed' );
	keel_tool_card(
		'keel_tool_salts',
		__( 'Change WordPress salts', 'keel-speed-security' ),
		( $changed ? sprintf( /* translators: %s: time */ __( 'Last changed %s ago.', 'keel-speed-security' ), human_time_diff( $changed ) ) : __( 'Never changed by Keel.', 'keel-speed-security' ) ) . ' ' . __( 'Do this after a break-in: every login cookie stops working and everyone logs in again.', 'keel-speed-security' ) . ( $writable ? '' : ' ' . __( 'wp-config.php is not writable, so this cannot run.', 'keel-speed-security' ) ),
		__( 'Change the salts', 'keel-speed-security' ),
		__( 'Change the salts now? Everyone, including you, is logged out. 2FA backup codes must be made again.', 'keel-speed-security' ),
		$writable
	);
	echo '</div>';
	keel_admin_card_close();

	keel_admin_card_open( __( 'File permissions', 'keel-speed-security' ), 'folder', __( 'Who may read and change the key files and folders. Numbers like 755 and 644 are what hosts and WordPress recommend.', 'keel-speed-security' ) );
	if ( 'WIN' === strtoupper( substr( PHP_OS, 0, 3 ) ) ) {
		keel_admin_notice( 'info', __( 'This server runs Windows, which does not use these permissions.', 'keel-speed-security' ) );
	} else {
		?>
		<div class="st-table-wrap">
			<table class="st-table">
				<thead><tr><th><?php esc_html_e( 'File or folder', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Now', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Verdict', 'keel-speed-security' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( keel_file_permissions() as $item ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $item['label'] ); ?></strong></td>
							<td><code><?php echo esc_html( $item['perms'] ); ?></code></td>
							<td><?php echo wp_kses( keel_admin_pill( $item['state'], array( 'ok' => __( 'Good', 'keel-speed-security' ), 'warn' => __( 'Could be safer', 'keel-speed-security' ), 'bad' => __( 'Fix this', 'keel-speed-security' ) )[ $item['state'] ] ), keel_allowed_html() ); ?> <span class="st-muted"><?php echo esc_html( $item['advice'] ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
	keel_admin_card_close();
}
