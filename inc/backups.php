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
function keel_backup_add( $path, $kind, $label ) {
	$entry = array(
		'file'   => basename( $path ),
		'kind'   => $kind,
		'size'   => (int) filesize( $path ),
		'time'   => time(),
		'label'  => $label,
		'remote' => '',
	);
	$list   = keel_backups();
	array_unshift( $list, $entry );
	$keep   = max( 1, (int) keel_setting( 'backups_keep' ) );
	$counts = array();
	foreach ( $list as $i => $item ) {
		if ( ! empty( $item['keep'] ) ) {
			continue; // Kept for ever: never removed automatically, and not counted.
		}
		$counts[ $item['kind'] ] = ( $counts[ $item['kind'] ] ?? 0 ) + 1;
		if ( $counts[ $item['kind'] ] > $keep ) {
			keel_backup_delete_file( $item );
			unset( $list[ $i ] );
		}
	}
	update_option( 'keel_backups', array_values( $list ), false );
	/* translators: 1: kind, 2: size */
	keel_security_log( 'backup', sprintf( __( 'Backup made: %1$s (%2$s)', 'keel-speed-security' ), keel_backup_kind_label( $kind ), size_format( $entry['size'] ) ), '', array( 'file' => $entry['file'], 'label' => $label, 'remote' => $entry['remote'] ) );
}

/**
 * Remove a backup's file here and in the off-site copy.
 *
 * @param array $item Backup.
 */
function keel_backup_delete_file( $item ) {
	$path = keel_backup_dir() . '/' . basename( (string) $item['file'] );
	if ( is_file( $path ) ) {
		wp_delete_file( $path );
	}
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
		'plugin' => __( 'Plugin before update', 'keel-speed-security' ),
		'theme'  => __( 'Theme before update', 'keel-speed-security' ),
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
	$path = keel_backup_dir() . '/db-' . gmdate( 'Ymd-His' ) . '-' . sanitize_key( $label ) . '-' . strtolower( wp_generate_password( 6, false ) ) . '.sql.gz';
	$gz   = gzopen( $path, 'wb6' );
	if ( ! $gz ) {
		return new WP_Error( 'keel_backup_write', __( 'The backup file could not be created in wp-content.', 'keel-speed-security' ) );
	}
	gzwrite( $gz, '-- Keel backup of ' . home_url() . ' on ' . gmdate( 'c' ) . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n" );

	$prefix = is_multisite() ? $wpdb->base_prefix : $wpdb->prefix;
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $tables as $table ) {
		$create = $wpdb->get_row( 'SHOW CREATE TABLE `' . esc_sql( $table ) . '`', ARRAY_N );
		if ( ! $create ) {
			continue;
		}
		gzwrite( $gz, "\nDROP TABLE IF EXISTS `{$table}`;\n" . str_replace( "\n", ' ', $create[1] ) . ";\n" );
		$offset = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d, 500', $table, $offset ), ARRAY_N );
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
			$offset += 500;
		} while ( $rows && count( $rows ) === 500 );
	}
	// phpcs:enable
	gzwrite( $gz, "SET FOREIGN_KEY_CHECKS=1;\n-- end\n" );
	gzclose( $gz );
	keel_backup_add( $path, 'db', $label );
	return $path;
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
	$last          = (array) get_option( 'keel_backup_last', array() );
	$last[ $kind ] = time();
	update_option( 'keel_backup_last', $last, false );
	keel_backup_clear( 'keel_backup_started', $kind );
	keel_backup_clear( 'keel_backup_error', $kind );
	return $result;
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
	foreach ( (array) get_option( 'keel_backup_started', array() ) as $kind => $time ) {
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
		if ( '' === $file || ! is_file( $path ) || ! in_array( $file, wp_list_pluck( keel_backups(), 'file' ), true ) ) {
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

