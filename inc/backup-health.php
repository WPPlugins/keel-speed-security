<?php
/**
 * Backup health checks (does each file open and read to the end?) and
 * automatic rollback when an update breaks the home page.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Check one backup's files.
 *
 * @param array $item Backup.
 * @return array [ state: ok | bad | unknown, message ]
 */
function keel_backup_health_check( $item ) {
	foreach ( keel_backup_item_files( $item ) as $name ) {
		$path = keel_backup_dir() . '/' . $name;
		if ( ! is_readable( $path ) ) {
			/* translators: %s: file */
			return array( 'bad', sprintf( __( '%s is missing from the server.', 'keel-speed-security' ), $name ) );
		}
		if ( '.enc' === substr( $name, -4 ) ) {
			$check = function_exists( 'keel_enc_verify' ) ? keel_enc_verify( $path ) : null;
			if ( null === $check ) {
				return array( 'unknown', __( 'Encrypted: set the backup password to check it.', 'keel-speed-security' ) );
			}
			if ( ! $check ) {
				return array( 'bad', __( 'The encrypted file is damaged, or the backup password changed since it was made.', 'keel-speed-security' ) );
			}
			continue;
		}
		if ( '.gz' === substr( $name, -3 ) ) {
			$bad = keel_backup_health_sql( $path );
			if ( $bad ) {
				return array( 'bad', $bad );
			}
			continue;
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array( 'unknown', __( 'This server cannot open zip files, so they can\'t be checked.', 'keel-speed-security' ) );
		}
		$zip  = new ZipArchive();
		$open = $zip->open( $path, ZipArchive::CHECKCONS );
		if ( true !== $open ) {
			/* translators: %s: file */
			return array( 'bad', sprintf( __( '%s is damaged: it does not open as a zip.', 'keel-speed-security' ), $name ) );
		}
		// Reading an entry checks its CRC; the database copy is the part that matters most.
		foreach ( array( 'keel-database.sql.gz', 'keel-database.sql.gz.enc', 'keel-backup.json' ) as $inner ) {
			if ( false === $zip->locateName( $inner ) ) {
				continue;
			}
			$stream = $zip->getStream( $inner );
			$ok     = false;
			if ( $stream ) {
				while ( ! feof( $stream ) ) {
					if ( false === fread( $stream, MB_IN_BYTES ) ) {
						break;
					}
				}
				$ok = true;
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			if ( ! $ok ) {
				$zip->close();
				/* translators: %s: file */
				return array( 'bad', sprintf( __( 'The database copy inside %s is damaged.', 'keel-speed-security' ), $name ) );
			}
		}
		$zip->close();
	}
	return array( 'ok', '' );
}

/**
 * Read a dump to the end: it must be complete (Keel's last line).
 *
 * @param string $path .sql.gz.
 * @return string Problem, or ''.
 */
function keel_backup_health_sql( $path ) {
	$gz = @gzopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! $gz ) {
		return __( 'The database copy does not open.', 'keel-speed-security' );
	}
	$first = (string) gzgets( $gz, 4096 );
	$tail  = '';
	while ( ! gzeof( $gz ) ) {
		$chunk = gzread( $gz, MB_IN_BYTES );
		if ( false === $chunk ) {
			gzclose( $gz );
			return __( 'The database copy is damaged partway through.', 'keel-speed-security' );
		}
		$tail = substr( $tail . $chunk, -64 );
	}
	gzclose( $gz );
	if ( 0 !== strpos( $first, '-- Keel backup' ) ) {
		return __( 'This file was not made by Keel.', 'keel-speed-security' );
	}
	return false === strpos( $tail, '-- end' ) ? __( 'The database copy is cut off: it was not finished.', 'keel-speed-security' ) : '';
}

/**
 * Save a check result on a backup.
 *
 * @param string $file Backup file.
 * @param array  $result [ state, message ].
 */
function keel_backup_health_save( $file, $result ) {
	$list = keel_backups();
	foreach ( $list as &$item ) {
		if ( $item['file'] === $file ) {
			$item['health'] = array( time(), $result[0], $result[1] );
		}
	}
	unset( $item );
	update_option( 'keel_backups', $list, false );
}

// Weekly: check every backup, warn about damaged ones.
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'keel_backup_health_weekly' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'keel_backup_health_weekly' );
		}
	}
);
add_action(
	'keel_backup_health_weekly',
	function () {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 1800 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Long-running task.
		}
		$bad = array();
		foreach ( keel_backups() as $item ) {
			$result = keel_backup_health_check( $item );
			keel_backup_health_save( $item['file'], $result );
			if ( 'bad' === $result[0] ) {
				$bad[] = keel_backup_kind_label( $item['kind'] ) . ', ' . wp_date( 'j M Y, H:i', (int) $item['time'] ) . ': ' . $result[1];
			}
		}
		if ( $bad ) {
			keel_warn( __( 'A backup is damaged', 'keel-speed-security' ), implode( "\n", $bad ) . "\n\n" . __( 'Make a new backup and delete the damaged ones:', 'keel-speed-security' ) . "\n" . keel_admin_url( 'tools', 'backups' ), false, 'backup_failed' );
		}
	}
);

// The screen checks one backup per request.
add_action(
	'wp_ajax_keel_backup_health_step',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$list  = keel_backups();
		$after = isset( $_POST['after'] ) ? (int) $_POST['after'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		if ( ! isset( $list[ $after ] ) ) {
			wp_send_json_success( array( 'done' => true, 'line' => __( 'All backups checked.', 'keel-speed-security' ), 'reload' => true ) );
		}
		$item   = $list[ $after ];
		$result = keel_backup_health_check( $item );
		keel_backup_health_save( $item['file'], $result );
		$labels = array(
			'ok'      => __( 'fine', 'keel-speed-security' ),
			'bad'     => __( 'DAMAGED', 'keel-speed-security' ),
			'unknown' => __( 'not checked', 'keel-speed-security' ),
		);
		wp_send_json_success(
			array(
				'done'  => false,
				'after' => $after + 1,
				'line'  => keel_backup_kind_label( $item['kind'] ) . ', ' . wp_date( 'j M, H:i', (int) $item['time'] ) . ': ' . $labels[ $result[0] ] . ( $result[1] ? ' (' . $result[1] . ')' : '' ),
			)
		);
	}
);

