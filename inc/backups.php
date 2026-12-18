<?php
/**
 * Backups.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_BACKUP_CRON = 'keel_backup_daily';

/**
 * The backups folder (created on first use, never reachable from the web).
 *
 * @return string
 */
function keel_backup_dir() {
	$name = (string) get_option( 'keel_backup_folder' );
	if ( ! preg_match( '/^(?:keel|mp)-backups-[a-z0-9]{16}$/', $name ) ) {
		$name = 'keel-backups-' . strtolower( wp_generate_password( 16, false ) );
		update_option( 'keel_backup_folder', $name, false );
	}
	$uploads = wp_upload_dir( null, false );
	$dir     = untrailingslashit( function_exists( 'keel_uploads_base' ) ? keel_uploads_base() : $uploads['basedir'] ) . '/' . $name;
	$old     = keel_content_dir() . '/' . $name;
	if ( ! is_dir( $dir ) && is_dir( $old ) ) {
		wp_mkdir_p( dirname( $dir ) );
		keel_filesystem()->move( $old, $dir );
	}
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		$fs = keel_filesystem();
		$fs->put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
		$fs->put_contents( $dir . '/index.php', "<?php\n// Silence.\n" );
		$fs->put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );
	}
	return $dir;
}

/**
 * A backup file name from a request.
 *
 * @param string $name Name.
 * @return string
 */
function keel_backup_clean_name( $name ) {
	return (string) preg_replace( '/[^A-Za-z0-9._-]/', '', basename( (string) $name ) );
}

/**
 * Backups made, newest first.
 *
 * @return array[]
 */
function keel_backups() {
	$list = get_option( 'keel_backups', array() );
	$list = is_array( $list ) ? $list : array();
	usort( $list, function ( $a, $b ) { return (int) $b['time'] <=> (int) $a['time']; } );
	return $list;
}

/**
 * Remember a new backup, upload it, and remove the oldest of its kind.
 *
 * @param string $path File.
 * @param string $kind Db | files | plugin | theme.
 * @param string $label Why it was made.
 */
function keel_backup_add( $path, $kind, $label, $extra = array() ) {
	$entry = array_merge(
		array(
			'file'   => basename( $path ),
			'kind'   => $kind,
			'size'   => (int) filesize( $path ),
			'time'   => time(),
			'label'  => $label,
			'remote' => '',
		),
		$extra
	);
	$list = keel_backups();
	array_unshift( $list, $entry );
	$keep = max( 1, (int) keel_setting( 'backups_keep' ) );
	$hold = keel_backup_hold();

	// An incremental chain is kept or removed as a whole: its backups need each other.
	$guarded = array();
	foreach ( $list as $item ) {
		if ( 'incr' === $item['kind'] && ( ! empty( $item['keep'] ) || (int) ( $item['link_until'] ?? 0 ) > time() || in_array( $item['file'], $hold, true ) ) ) {
			$guarded[ (string) ( $item['chain'] ?? '' ) ] = true;
		}
	}
	$counts = array();
	$chains = array();
	foreach ( $list as $i => $item ) {
		if ( ! empty( $item['keep'] ) ) {
			continue; // Kept for ever: never removed automatically, and not counted.
		}
		if ( (int) ( $item['link_until'] ?? 0 ) > time() || in_array( $item['file'], $hold, true ) ) {
			continue; // An emailed link must keep working; a backup being restored stays.
		}
		if ( 'incr' === $item['kind'] ) {
			$chain = (string) ( $item['chain'] ?? $item['file'] );
			if ( ! isset( $chains[ $chain ] ) ) {
				$chains[ $chain ] = count( $chains );
			}
			if ( $chains[ $chain ] < $keep || isset( $guarded[ $chain ] ) ) {
				continue;
			}
		} else {
			$counts[ $item['kind'] ] = ( $counts[ $item['kind'] ] ?? 0 ) + 1;
			if ( $counts[ $item['kind'] ] <= $keep ) {
				continue;
			}
		}
		keel_backup_delete_file( $item );
		unset( $list[ $i ] );
	}
	update_option( 'keel_backups', array_values( $list ), false );
	/* translators: 1: kind, 2: size */
	keel_security_log( 'backup', sprintf( __( 'Backup made: %1$s (%2$s)', 'keel-speed-security' ), keel_backup_kind_label( $kind ), size_format( $entry['size'] ) ), '', array( 'file' => $entry['file'], 'label' => $label, 'remote' => $entry['remote'] ) );
	do_action( 'keel_backup_added', $entry );
}

/**
 * The backups being restored right now: never rotated out by the safety copy made first.
 *
 * @param string|string[]|null $files Set them, or '' to clear.
 * @return string[]
 */
function keel_backup_hold( $files = null ) {
	static $hold = array();
	if ( null !== $files ) {
		$hold = array_values( array_filter( (array) $files ) );
	}
	return $hold;
}

/**
 * Remove a backup's file here and in the off-site copy.
 *
 * @param array $item Backup.
 */
function keel_backup_delete_file( $item ) {
	foreach ( keel_backup_item_files( $item ) as $name ) {
		$path = keel_backup_dir() . '/' . $name;
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}
	$manifest = keel_backup_dir() . '/' . basename( (string) $item['file'] ) . '.manifest.gz';
	if ( is_file( $manifest ) ) {
		wp_delete_file( $manifest );
	}
}

/**
 * The files of a backup (more than one when it was split into parts).
 *
 * @param array $item Backup.
 * @return string[]
 */
function keel_backup_item_files( $item ) {
	return array_map( 'basename', ! empty( $item['parts'] ) ? (array) $item['parts'] : array( (string) $item['file'] ) );
}

/**
 * Human name of a kind.
 *
 * @param string $kind Kind.
 * @return string
 */
function keel_backup_kind_label( $kind ) {
	$labels = array(
		'db'     => __( 'Database', 'keel-speed-security' ),
		'files'  => __( 'Files', 'keel-speed-security' ),
		'full'    => __( 'Full site', 'keel-speed-security' ),
		'plugins' => __( 'Plugins', 'keel-speed-security' ),
		'themes'  => __( 'Themes', 'keel-speed-security' ),
		'uploads' => __( 'Uploads', 'keel-speed-security' ),
		'plugin'  => __( 'Plugin before update', 'keel-speed-security' ),
		'theme'  => __( 'Theme before update', 'keel-speed-security' ),
		'incr'    => __( 'Incremental', 'keel-speed-security' ),
	);
	return $labels[ $kind ] ?? $kind;
}

// Database.

/**
 * Back up the database.
 *
 * @param string $label Why.
 * @return string|WP_Error File path.
 */
function keel_backup_database( $label = 'manual' ) {
	global $wpdb;
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Long-running task.
	}
	$path   = keel_backup_dir() . '/db-' . gmdate( 'Ymd-His' ) . '-' . sanitize_key( $label ) . '-' . strtolower( wp_generate_password( 6, false ) ) . '.sql.gz';
	$result = keel_backup_write_sql( $path );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$extra = array();
	keel_backup_add( $path, 'db', $label, $extra );
	return $path;
}

/**
 * Write the whole database as gzipped SQL.
 *
 * @param string $path File to write.
 * @return true|WP_Error
 */
function keel_backup_write_sql( $path ) {
	$gz = gzopen( $path, 'wb6' );
	if ( ! $gz ) {
		return new WP_Error( 'keel_backup_write', __( 'The backup file could not be created in wp-content.', 'keel-speed-security' ) );
	}
	gzwrite( $gz, keel_backup_sql_header() );
	foreach ( keel_backup_tables() as $table ) {
		$offset = 0;
		do {
			$rows    = keel_backup_sql_table( $gz, $table, $offset, 2000 );
			$offset += $rows;
		} while ( 2000 === $rows );
	}
	gzwrite( $gz, "SET FOREIGN_KEY_CHECKS=1;\n-- end\n" );
	gzclose( $gz );
	return true;
}

/**
 * The first lines of every dump: where it came from and the table prefix.
 *
 * @return string
 */
function keel_backup_sql_header() {
	global $wpdb;
	$prefix = is_multisite() ? $wpdb->base_prefix : $wpdb->prefix;
	return '-- Keel backup of ' . home_url() . ' on ' . gmdate( 'c' ) . "\n-- prefix: {$prefix}\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
}

/**
 * The site's tables.
 *
 * @return string[]
 */
function keel_backup_tables() {
	global $wpdb;
	$prefix = is_multisite() ? $wpdb->base_prefix : $wpdb->prefix;
	return (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Write part of a table (its structure first when starting at row 0).
 *
 * @param resource $gz Open dump.
 * @param string   $table Table.
 * @param int      $offset First row.
 * @param int      $limit Rows at most.
 * @return int Rows written.
 */
function keel_backup_sql_table( $gz, $table, $offset, $limit ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( 0 === (int) $offset ) {
		$create = $wpdb->get_row( 'SHOW CREATE TABLE `' . esc_sql( $table ) . '`', ARRAY_N );
		if ( ! $create ) {
			return 0;
		}
		gzwrite( $gz, "\nDROP TABLE IF EXISTS `{$table}`;\n" . str_replace( "\n", ' ', $create[1] ) . ";\n" );
	}
	if ( in_array( $table, keel_backup_excluded_tables(), true ) ) {
		return 0; // Rows left out on purpose; the empty table is kept.
	}
	$written = 0;
	for ( $at = (int) $offset; $at < $offset + $limit; $at += 500 ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d, 500', $table, $at ), ARRAY_N );
		foreach ( (array) $rows as $row ) {
			$values = array_map(
				function ( $value ) use ( $wpdb ) {
					// esc_sql() swaps % for a placeholder; the file needs the real text.
					return null === $value ? 'NULL' : "'" . str_replace( array( "\r", "\n" ), array( '\\r', '\\n' ), $wpdb->remove_placeholder_escape( esc_sql( $value ) ) ) . "'";
				},
				$row
			);
			gzwrite( $gz, "INSERT INTO `{$table}` VALUES (" . implode( ',', $values ) . ");\n" );
		}
		$written += count( (array) $rows );
		if ( count( (array) $rows ) < 500 ) {
			break;
		}
	}
	// phpcs:enable
	return $written;
}

/**
 * Tables whose rows are left out (the empty table is kept).
 *
 * @return string[]
 */
function keel_backup_excluded_tables() {
	global $wpdb;
	$prefix = is_multisite() ? $wpdb->base_prefix : $wpdb->prefix;
	$out    = array();
	foreach ( preg_split( '/[\s,]+/', (string) keel_setting( 'backups_exclude_tables' ) ) as $name ) {
		$name = preg_replace( '/[^A-Za-z0-9_$]/', '', $name );
		if ( '' !== $name ) {
			$out[] = 0 === strpos( $name, $prefix ) ? $name : $prefix . $name;
		}
	}
	return $out;
}



// Schedule, "Back up now", before updates.


/**
 * Make a backup now (logged on failure).
 *
 * @param string $kind Db | files.
 * @param string $label Why.
 * @return string|WP_Error
 */
function keel_backup_run( $kind, $label ) {
	set_transient( 'keel_backup_running', $kind, HOUR_IN_SECONDS );
	$started          = (array) get_option( 'keel_backup_started', array() );
	$started[ $kind ] = time();
	update_option( 'keel_backup_started', $started, false );
	$done = false;
	// When PHP stops halfway (time or memory limit), say so right away if it still can.
	register_shutdown_function(
		function () use ( $kind, &$done ) {
			$error = $done ? null : error_get_last();
			if ( $error && in_array( $error['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
				keel_backup_failed( $kind, strtok( (string) $error['message'], "\n" ) );
			}
		}
	);
	try {
			$result = keel_backup_database( $label );
	} catch ( \Throwable $e ) {
		$result = new WP_Error( 'keel_backup_crash', $e->getMessage() );
	}
	$done = true;
	delete_transient( 'keel_backup_running' );
	if ( is_wp_error( $result ) ) {
		keel_backup_failed( $kind, $result->get_error_message() );
		return $result;
	}
	keel_backup_done( $kind, $label, $result );
	return $result;
}

/**
 * After a backup worked: remember when, clear old errors, email it if asked.
 *
 * @param string $kind Kind.
 * @param string $label Why.
 * @param string $path First file of the backup.
 */
function keel_backup_done( $kind, $label, $path ) {
	$last          = (array) get_option( 'keel_backup_last', array() );
	$last[ $kind ] = time();
	update_option( 'keel_backup_last', $last, false );
	keel_backup_clear( 'keel_backup_started', $kind );
	keel_backup_clear( 'keel_backup_error', $kind );
	if ( keel_setting( 'backups_email' ) && ! in_array( $label, array( 'before-update', 'before-restore' ), true ) && ! ( 'incr' === $kind && 'scheduled' === $label ) ) {
		keel_backup_email( basename( $path ) );
	}
}

/**
 * Forget one kind in a list kept per kind.
 *
 * @param string $option Option.
 * @param string $kind Db | files.
 */
function keel_backup_clear( $option, $kind ) {
	$list = (array) get_option( $option, array() );
	if ( isset( $list[ $kind ] ) ) {
		unset( $list[ $kind ] );
		update_option( $option, $list, false );
	}
}

/**
 * A backup failed: log it, and tell the site's reports address (daily email) and the hub (a warning).
 * The weekly summary repeats it until a backup of that kind works again.
 *
 * @param string $kind Db | files.
 * @param string $error What went wrong.
 */
function keel_backup_failed( $kind, $error ) {
	delete_transient( 'keel_backup_running' );
	keel_backup_clear( 'keel_backup_started', $kind );
	$errors          = (array) get_option( 'keel_backup_error', array() );
	$errors[ $kind ] = array( 'time' => time(), 'error' => $error );
	update_option( 'keel_backup_error', $errors, false );

	/* translators: 1: kind, 2: error */
	$text = sprintf( __( '%1$s backup failed: %2$s', 'keel-speed-security' ), keel_backup_kind_label( $kind ), $error );
	keel_security_log( 'backup_failed', $text );
	keel_warn( __( 'A backup failed', 'keel-speed-security' ), $text . "\n" . keel_backup_last_text( $kind ) . "\n" . keel_admin_url( 'tools', 'backups' ), false, 'backup_failed' );
	if ( function_exists( 'keel_telemetry_alert' ) ) {
		keel_telemetry_alert( 'backup_failed', 'warning', __( 'A backup failed', 'keel-speed-security' ), array( 'error' => $error ) );
	}
}

/**
 * "Last good backup: ..." for one kind.
 *
 * @param string $kind Db | files.
 * @return string
 */
function keel_backup_last_text( $kind ) {
	$last = (int) ( ( (array) get_option( 'keel_backup_last', array() ) )[ $kind ] ?? 0 );
	/* translators: %s: date */
	return $last ? sprintf( __( 'Last good one: %s.', 'keel-speed-security' ), wp_date( 'j M Y, H:i', $last ) ) : __( 'There is no good one yet.', 'keel-speed-security' );
}

/**
 * Notice backups that started but never finished (the server stopped them without an error).
 */
function keel_backup_check_unfinished() {
	$job = function_exists( 'keel_backup_job' ) ? keel_backup_job() : null;
	if ( $job && function_exists( 'keel_backup_job_fail' ) && (int) $job['tick'] < time() - 2 * HOUR_IN_SECONDS ) {
		/* translators: %s: date */
		keel_backup_job_fail( $job, sprintf( __( 'The backup that started on %s stopped moving. The server probably blocks the background steps; open Site tools › Backups to run it from the screen.', 'keel-speed-security' ), wp_date( 'j M Y, H:i', (int) $job['started'] ) ) );
		$job = null;
	}
	foreach ( (array) get_option( 'keel_backup_started', array() ) as $kind => $time ) {
		if ( $job && $job['kind'] === $kind ) {
			continue; // Still moving, however long it takes.
		}
		if ( (int) $time < time() - 2 * HOUR_IN_SECONDS ) {
			/* translators: %s: date */
			keel_backup_failed( $kind, sprintf( __( 'The backup that started on %s never finished. The server probably stopped it (time or memory limit).', 'keel-speed-security' ), wp_date( 'j M Y, H:i', (int) $time ) ) );
		}
	}
}
add_action( KEEL_PRIVACY_CRON, 'keel_backup_check_unfinished' );

add_action(
	'keel_backup_now',
	function ( $kind ) {
		foreach ( 'both' === $kind ? array( 'db', 'files' ) : array( $kind ) as $one ) {
			keel_backup_run( $one, 'manual' );
		}
	}
);


// Email.

/**
 * Biggest backup sent as an attachment; bigger ones get a download link.
 * Mail servers refuse around 20-25 MB, and attachments grow by a third on the way.
 *
 * @return int Bytes.
 */
function keel_backup_email_max() {
	return (int) apply_filters( 'keel_backup_email_max', 15 * MB_IN_BYTES );
}

/**
 * Email a backup to the alert address: attached when small enough, otherwise as a
 * private download link that works for 30 days (the backup is kept that long).
 *
 * @param string $file Backup file name.
 * @return string|WP_Error 'attached' or 'link'.
 */
function keel_backup_email( $file ) {
	$file = keel_backup_clean_name( $file );
	$path = keel_backup_dir() . '/' . $file;
	$list = keel_backups();
	$at   = null;
	foreach ( $list as $i => $item ) {
		if ( $item['file'] === $file ) {
			$at = $i;
		}
	}
	if ( null === $at || ! is_file( $path ) ) {
		return new WP_Error( 'keel_backup_missing', __( 'That backup file is missing.', 'keel-speed-security' ) );
	}
	$item = $list[ $at ];
	$to   = keel_admin_emails();
	if ( ! $to ) {
		return new WP_Error( 'keel_backup_no_address', __( 'There is no address to send it to. Set one in Settings > Notifications.', 'keel-speed-security' ) );
	}
	$site  = wp_parse_url( home_url(), PHP_URL_HOST );
	$what  = keel_backup_kind_label( $item['kind'] );
	$when  = wp_date( 'j M Y, H:i', (int) $item['time'] );
	$size  = size_format( (int) $item['size'] );
	$lines = array(
		/* translators: 1: kind, 2: site, 3: date, 4: size */
		sprintf( __( '%1$s backup of %2$s, made %3$s (%4$s).', 'keel-speed-security' ), $what, $site, $when, $size ),
		'',
	);
	$parts  = keel_backup_item_files( $item );
	$attach = 1 === count( $parts ) && (int) $item['size'] <= keel_backup_email_max();
	if ( $attach ) {
		/* translators: 1: kind, 2: site, 3: date */
		$subject = sprintf( __( '%1$s backup of %2$s, %3$s', 'keel-speed-security' ), $what, $site, $when );
		$lines[] = __( 'The backup is attached. Keep this email somewhere safe: it holds a full copy of the site\'s data.', 'keel-speed-security' );
	} else {
		$token = strtolower( wp_generate_password( 40, false ) );
		$until = time() + 30 * DAY_IN_SECONDS;
		$link  = add_query_arg( 'keel-dl', $token, home_url( '/' ) );
		/* translators: 1: kind, 2: site, 3: date */
		$subject = sprintf( __( '%1$s backup of %2$s, %3$s: download link, valid 30 days', 'keel-speed-security' ), $what, $site, $when );
		/* translators: %s: size */
		$lines[] = sprintf( __( 'The backup is too big to attach (%s), so it is ready to download here:', 'keel-speed-security' ), $size );
		if ( count( $parts ) > 1 ) {
			/* translators: %d: parts */
			$lines[] = sprintf( __( 'It is split into %d parts. Download all of them:', 'keel-speed-security' ), count( $parts ) );
			foreach ( $parts as $n => $name ) {
				$lines[] = add_query_arg( 'part', $n + 1, $link );
			}
		} else {
			$lines[] = $link;
		}
		$lines[] = '';
		/* translators: %s: date */
		$lines[] = sprintf( __( 'The link works for 30 days, until %s. Keel keeps this backup on the server until then. Anyone with the link can download it, so don\'t forward this email.', 'keel-speed-security' ), wp_date( 'j M Y', $until ) );
	}
	if ( ! empty( $item['encrypted'] ) ) {
		$lines[] = '';
		$lines[] = __( 'The database in this backup is encrypted with the backup password from Site tools › Backups. Keel needs that password to put it back.', 'keel-speed-security' );
	}
	$sent = keel_mail( $to, $subject, implode( "\n", $lines ), array( 'attachments' => $attach ? array( $path ) : array() ) );
	if ( ! $sent ) {
		return new WP_Error( 'keel_backup_email', $attach ? __( 'The email could not be sent. The mail server may refuse big attachments: lower the limit with the keel_backup_email_max filter, or check Site tools > Email.', 'keel-speed-security' ) : __( 'The email could not be sent. Check Site tools > Email.', 'keel-speed-security' ) );
	}
	$list            = keel_backups(); // Fresh copy: sending can take a while.
	foreach ( $list as &$row ) {
		if ( $row['file'] !== $file ) {
			continue;
		}
		$row['emailed']     = time();
		$row['emailed_how'] = $attach ? 'attached' : 'link';
		if ( ! $attach ) {
			$row['link_hash']  = hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
			$row['link_until'] = $until;
		}
	}
	unset( $row );
	update_option( 'keel_backups', $list, false );
	/* translators: 1: kind, 2: how */
	keel_security_log( 'backup', sprintf( __( 'Backup emailed: %1$s (%2$s)', 'keel-speed-security' ), $what, $attach ? __( 'attached', 'keel-speed-security' ) : __( '30-day link', 'keel-speed-security' ) ), '', array( 'file' => $file ) );
	return $attach ? 'attached' : 'link';
}

// The emailed download link: no login, only the secret token, only until it expires.
add_action(
	'init',
	function () {
		if ( ! isset( $_GET['keel-dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the check.
			return;
		}
		$token = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) wp_unslash( $_GET['keel-dl'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$hash  = 40 === strlen( $token ) ? hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ) : '';
		foreach ( keel_backups() as $item ) {
			if ( '' === $hash || empty( $item['link_hash'] ) || ! hash_equals( (string) $item['link_hash'], $hash ) ) {
				continue;
			}
			$files = keel_backup_item_files( $item );
			$part  = isset( $_GET['part'] ) ? max( 1, (int) $_GET['part'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the check.
			$path  = keel_backup_dir() . '/' . ( $files[ $part - 1 ] ?? '' );
			if ( (int) $item['link_until'] < time() || ! isset( $files[ $part - 1 ] ) || ! is_file( $path ) ) {
				break;
			}
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Big download.
			}
			while ( ob_get_level() ) {
				ob_end_clean();
			}
			nocache_headers();
			header( 'X-Robots-Tag: noindex' );
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
			header( 'Content-Length: ' . filesize( $path ) );
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
			exit;
		}
		wp_die( esc_html__( 'This download link has expired, or the backup was removed.', 'keel-speed-security' ), '', array( 'response' => 410 ) );
	},
	1
);

// Download.
add_action(
	'admin_post_keel_backup_download',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		$file = isset( $_GET['file'] ) ? keel_backup_clean_name( wp_unslash( $_GET['file'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		check_admin_referer( 'keel_backup_download_' . $file );
		$path = keel_backup_dir() . '/' . $file;
		$known = array();
		foreach ( keel_backups() as $item ) {
			$known = array_merge( $known, keel_backup_item_files( $item ) );
		}
		if ( '' === $file || ! is_file( $path ) || ! in_array( $file, $known, true ) ) {
			wp_die( esc_html__( 'That backup file is missing.', 'keel-speed-security' ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
);

