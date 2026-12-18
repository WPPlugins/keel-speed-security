<?php
/**
 * Scheduled tasks manager: see every WP-Cron task, run one now, pause, resume or delete it.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paused tasks: key => { hook, args, schedule, interval, paused }.
 *
 * @return array
 */
function keel_cron_paused() {
	$paused = get_option( 'keel_cron_paused', array() );
	return is_array( $paused ) ? $paused : array();
}

// A paused task stays paused: plugins that add their task back on every page load are refused.
add_filter(
	'pre_schedule_event',
	function ( $pre, $event ) {
		if ( null === $pre && is_object( $event ) && isset( keel_cron_paused()[ keel_cron_key( $event->hook, (array) $event->args ) ] ) ) {
			return false;
		}
		return $pre;
	},
	10,
	2
);

// Switching Keel off puts paused tasks back: many plugins only add theirs when activated.
add_action(
	'keel_deactivate',
	function () {
		$paused = keel_cron_paused();
		delete_option( 'keel_cron_paused' );
		foreach ( $paused as $p ) {
			if ( empty( $p['hook'] ) || wp_next_scheduled( $p['hook'], (array) $p['args'] ) ) {
				continue;
			}
			if ( ! empty( $p['schedule'] ) && isset( wp_get_schedules()[ $p['schedule'] ] ) ) {
				wp_schedule_event( time() + MINUTE_IN_SECONDS, $p['schedule'], $p['hook'], (array) $p['args'] );
			} else {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, $p['hook'], (array) $p['args'] );
			}
		}
	}
);

/**
 * Key that identifies one task (hook + arguments).
 *
 * @param string $hook Hook.
 * @param array  $args Arguments.
 * @return string
 */
function keel_cron_key( $hook, $args ) {
	return substr( md5( $hook . '|' . serialize( (array) $args ) ), 0, 12 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- same key WordPress uses.
}

/**
 * Every task, with what it is and whether anything handles it.
 *
 * @return array[]
 */
function keel_cron_list() {
	$out = array();
	foreach ( (array) _get_cron_array() as $time => $hooks ) {
		foreach ( (array) $hooks as $hook => $events ) {
			foreach ( (array) $events as $event ) {
				$args  = (array) ( $event['args'] ?? array() );
				$out[] = array(
					'key'      => keel_cron_key( $hook, $args ),
					'hook'     => (string) $hook,
					'args'     => $args,
					'next'     => (int) $time,
					'schedule' => (string) ( $event['schedule'] ?? '' ),
					'interval' => (int) ( $event['interval'] ?? 0 ),
					'owner'    => keel_cron_owner( (string) $hook ),
					'orphan'   => ! has_action( $hook ),
					'late'     => (int) $time < time() - 15 * MINUTE_IN_SECONDS,
					'paused'   => false,
				);
			}
		}
	}
	foreach ( keel_cron_paused() as $key => $p ) {
		$out[] = array(
			'key'      => $key,
			'hook'     => (string) $p['hook'],
			'args'     => (array) $p['args'],
			'next'     => 0,
			'schedule' => (string) $p['schedule'],
			'interval' => (int) $p['interval'],
			'owner'    => keel_cron_owner( (string) $p['hook'] ),
			'orphan'   => ! has_action( $p['hook'] ),
			'late'     => false,
			'paused'   => (int) $p['paused'],
		);
	}
	return $out;
}

/**
 * Who a task belongs to: WordPress, Keel, a plugin or theme name, or ''.
 *
 * @param string $hook Hook.
 * @return string
 */
function keel_cron_owner( $hook ) {
	if ( 0 === strpos( $hook, 'keel_' ) ) {
		return 'Keel';
	}
	$core = array( 'wp_version_check', 'wp_update_plugins', 'wp_update_themes', 'wp_scheduled_delete', 'wp_scheduled_auto_draft_delete', 'delete_expired_transients', 'wp_privacy_delete_old_export_files', 'wp_site_health_scheduled_check', 'recovery_mode_clean_expired_keys', 'wp_https_detection', 'wp_update_user_counts', 'wp_delete_temp_updater_backups', 'wp_maybe_auto_update', 'importer_scheduled_cleanup', 'upgrader_scheduled_cleanup', 'publish_future_post', 'do_pings', 'wp_split_shared_term_batch', 'wp_update_comment_type_batch', 'wp_cron_heartbeat', 'wp_privacy_personal_data_cleanup_requests', 'wp_delete_old_privacy_requests' );
	if ( in_array( $hook, $core, true ) ) {
		return __( 'WordPress', 'keel-speed-security' );
	}
	// The plugin or theme file that added a handler.
	global $wp_filter;
	if ( isset( $wp_filter[ $hook ] ) ) {
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				$file = keel_cron_callback_file( $cb['function'] );
				if ( $file && preg_match( '#/(wp-includes|wp-admin)/#', wp_normalize_path( $file ) ) ) {
					return __( 'WordPress', 'keel-speed-security' );
				}
				if ( $file && preg_match( '#/(plugins|themes|mu-plugins)/([^/]+)#', wp_normalize_path( $file ), $m ) ) {
					return 'themes' === $m[1] ? sprintf( /* translators: %s: theme */ __( 'Theme: %s', 'keel-speed-security' ), $m[2] ) : $m[2];
				}
			}
		}
	}
	return '';
}

/**
 * File a callback is defined in.
 *
 * @param mixed $cb Callback.
 * @return string
 */
function keel_cron_callback_file( $cb ) {
	try {
		if ( is_string( $cb ) && false !== strpos( $cb, '::' ) ) {
			$cb = explode( '::', $cb, 2 );
		}
		if ( is_array( $cb ) && 2 === count( $cb ) ) {
			return (string) ( new ReflectionMethod( $cb[0], $cb[1] ) )->getFileName();
		}
		if ( $cb instanceof Closure || ( is_string( $cb ) && function_exists( $cb ) ) ) {
			return (string) ( new ReflectionFunction( $cb ) )->getFileName();
		}
		if ( is_object( $cb ) && method_exists( $cb, '__invoke' ) ) {
			return (string) ( new ReflectionMethod( $cb, '__invoke' ) )->getFileName();
		}
	} catch ( ReflectionException $e ) {
		return '';
	}
	return '';
}

/**
 * Find a task by key.
 *
 * @param string $key Key.
 * @return array|null
 */
function keel_cron_find( $key ) {
	foreach ( keel_cron_list() as $task ) {
		if ( $task['key'] === $key ) {
			return $task;
		}
	}
	return null;
}

/**
 * Run, pause, resume or delete a task.
 *
 * @param string $do run | pause | resume | delete.
 * @param string $key Task key.
 * @return string Notice code.
 */
function keel_cron_action( $do, $key ) {
	$task = keel_cron_find( $key );
	if ( ! $task ) {
		return 'cron_missing';
	}
	switch ( $do ) {
		case 'run':
			if ( $task['orphan'] ) {
				return 'cron_orphan';
			}
			// Same as WP-Cron does it, in this request.
			do_action_ref_array( $task['hook'], $task['args'] );
			if ( function_exists( 'keel_activity' ) ) {
				keel_activity( __( 'Scheduled task run by hand', 'keel-speed-security' ), $task['hook'], 'settings' );
			}
			return 'cron_ran';
		case 'pause':
			if ( $task['paused'] || 'Keel' === $task['owner'] ) {
				return 'cron_missing';
			}
			wp_unschedule_event( $task['next'], $task['hook'], $task['args'] );
			$paused         = keel_cron_paused();
			$paused[ $key ] = array( 'hook' => $task['hook'], 'args' => $task['args'], 'schedule' => $task['schedule'], 'interval' => $task['interval'], 'paused' => time() );
			update_option( 'keel_cron_paused', $paused, false );
			return 'cron_paused';
		case 'resume':
			$paused = keel_cron_paused();
			if ( ! isset( $paused[ $key ] ) ) {
				return 'cron_missing';
			}
			$p = $paused[ $key ];
			unset( $paused[ $key ] );
			update_option( 'keel_cron_paused', $paused, false );
			if ( ! wp_next_scheduled( $p['hook'], $p['args'] ) ) {
				if ( $p['schedule'] && isset( wp_get_schedules()[ $p['schedule'] ] ) ) {
					wp_schedule_event( time() + MINUTE_IN_SECONDS, $p['schedule'], $p['hook'], $p['args'] );
				} else {
					wp_schedule_single_event( time() + MINUTE_IN_SECONDS, $p['hook'], $p['args'] );
				}
			}
			return 'cron_resumed';
		case 'delete':
			if ( 'Keel' === $task['owner'] && ! $task['orphan'] ) {
				return 'cron_missing'; // Keel adds its own tasks back; pausing it is done in its settings.
			}
			if ( $task['paused'] ) {
				$paused = keel_cron_paused();
				unset( $paused[ $key ] );
				update_option( 'keel_cron_paused', $paused, false );
			} else {
				wp_unschedule_event( $task['next'], $task['hook'], $task['args'] );
			}
			if ( function_exists( 'keel_activity' ) ) {
				keel_activity( __( 'Scheduled task deleted', 'keel-speed-security' ), $task['hook'], 'settings' );
			}
			return 'cron_deleted';
	}
	return 'cron_missing';
}

add_filter(
	'keel_admin_tools',
	function ( $tools ) {
		$tools['keel_cron_do'] = array(
			'tools',
			'cron',
			function ( $post ) {
				$do  = isset( $post['do'] ) ? sanitize_key( $post['do'] ) : '';
				$key = isset( $post['task'] ) ? sanitize_key( $post['task'] ) : '';
				return keel_cron_action( $do, $key );
			},
		);
		return $tools;
	}
);

add_filter(
	'keel_admin_notices',
	function ( $texts ) {
		return $texts + array(
			'cron_ran'     => array( 'ok', __( 'The task ran.', 'keel-speed-security' ) ),
			'cron_paused'  => array( 'ok', __( 'Paused. It will not run until you resume it.', 'keel-speed-security' ) ),
			'cron_resumed' => array( 'ok', __( 'Resumed. It runs again within a minute and then on its normal schedule.', 'keel-speed-security' ) ),
			'cron_deleted' => array( 'ok', __( 'Task deleted.', 'keel-speed-security' ) ),
			'cron_orphan'  => array( 'warn', __( 'Nothing handles this task any more (its plugin was probably removed), so there is nothing to run. You can delete it.', 'keel-speed-security' ) ),
			'cron_missing' => array( 'warn', __( 'That task has already run or changed. The list below is up to date.', 'keel-speed-security' ) ),
		);
	}
);

/**
 * Settings panel.
 */
function keel_panel_cron() {
	$tasks     = keel_cron_list();
	$late      = count( array_filter( $tasks, function ( $t ) { return $t['late']; } ) );
	$orphans   = count( array_filter( $tasks, function ( $t ) { return $t['orphan']; } ) );
	$schedules = wp_get_schedules();
	/* translators: 1: tasks, 2: late, 3: orphans */
	keel_admin_card_open( __( 'Scheduled tasks', 'keel-speed-security' ), 'clock', sprintf( __( '%1$d tasks, %2$d late, %3$d with nothing to run them. Tasks run when someone visits the site, or from a server cron job.', 'keel-speed-security' ), count( $tasks ), $late, $orphans ) );
	if ( $late > 3 ) {
		keel_admin_notice( 'warn', __( 'Several tasks are late. Scheduled tasks may not run on this site: ask your host to call wp-cron.php every 5 minutes, or check Site tools › Diagnostics › Connections.', 'keel-speed-security' ) );
	}
	usort(
		$tasks,
		function ( $a, $b ) {
			return array( $b['orphan'], (bool) $b['paused'], $a['next'] ) <=> array( $a['orphan'], (bool) $a['paused'], $b['next'] );
		}
	);
	echo '<div class="st-table-wrap"><table class="st-table st-cron"><thead><tr><th>' . esc_html__( 'Task', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'From', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Repeats', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Next run', 'keel-speed-security' ) . '</th><th></th></tr></thead><tbody>';
	foreach ( $tasks as $t ) {
		if ( $t['paused'] ) {
			/* translators: %s: time ago */
			$when = '<span class="st-pill st-pill--warn">' . esc_html__( 'paused', 'keel-speed-security' ) . '</span> ' . esc_html( sprintf( __( '%s ago', 'keel-speed-security' ), human_time_diff( $t['paused'] ) ) );
		} else {
			$when = ( $t['late'] ? '<span class="st-pill st-pill--warn">' . esc_html__( 'late', 'keel-speed-security' ) . '</span> ' : '' ) . esc_html( $t['next'] <= time() ? sprintf( /* translators: %s: time */ __( '%s ago (waiting)', 'keel-speed-security' ), human_time_diff( $t['next'] ) ) : sprintf( /* translators: %s: time */ __( 'in %s', 'keel-speed-security' ), human_time_diff( $t['next'] ) ) );
		}
		$from = $t['orphan'] ? '<span class="st-pill st-pill--bad">' . esc_html__( 'nothing runs it', 'keel-speed-security' ) . '</span>' : esc_html( $t['owner'] ?: '-' );
		$args = $t['args'] ? '<br><small class="st-muted">' . esc_html( wp_trim_words( wp_json_encode( $t['args'] ), 12 ) ) . '</small>' : '';
		echo '<tr><td><code>' . esc_html( $t['hook'] ) . '</code>' . $args . '</td><td>' . $from . '</td><td>' . esc_html( $t['schedule'] ? ( $schedules[ $t['schedule'] ]['display'] ?? $t['schedule'] ) : __( 'once', 'keel-speed-security' ) ) . '</td><td>' . $when . '</td><td class="st-cron__btns">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- parts escaped above.
		$fields = array( 'task' => $t['key'] );
		if ( ! $t['paused'] && ! $t['orphan'] ) {
			keel_admin_tool_button( 'keel_cron_do', __( 'Run now', 'keel-speed-security' ), 'small', 'play', $fields + array( 'do' => 'run' ) );
		}
		if ( $t['paused'] ) {
			keel_admin_tool_button( 'keel_cron_do', __( 'Resume', 'keel-speed-security' ), 'small', 'play', $fields + array( 'do' => 'resume' ) );
		} elseif ( 'Keel' !== $t['owner'] && ! $t['orphan'] ) {
			keel_admin_tool_button( 'keel_cron_do', __( 'Pause', 'keel-speed-security' ), 'small', 'clock', $fields + array( 'do' => 'pause' ) );
		}
		if ( 'Keel' !== $t['owner'] || $t['orphan'] ) {
			/* translators: %s: hook */
			keel_admin_tool_button( 'keel_cron_do', __( 'Delete', 'keel-speed-security' ), 'small danger', 'trash', $fields + array( 'do' => 'delete' ), sprintf( __( 'Delete the scheduled task "%s"? If its plugin still needs it, the plugin usually adds it back.', 'keel-speed-security' ), $t['hook'] ) );
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
	keel_admin_card_close();
}
