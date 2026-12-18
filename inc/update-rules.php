<?php
/**
 * Plugin update rules: per plugin, always update automatically, only small updates, never
 * automatically, or hold at this version. Pro: automatic updates only in a chosen time window,
 * and a log of every update with the version before and after.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rules: plugin file => auto | minor | manual | hold.
 *
 * @return array
 */
function keel_update_rules() {
	$rules = get_option( 'keel_update_rules', array() );
	return is_array( $rules ) ? $rules : array();
}

/**
 * Whether going from one version to another is a small (bugfix) update: same first two numbers.
 *
 * @param string $from Current version.
 * @param string $to New version.
 * @return bool
 */
function keel_update_is_minor( $from, $to ) {
	$a = array_pad( explode( '.', preg_replace( '/[^0-9.].*$/', '', (string) $from ) ), 2, '0' );
	$b = array_pad( explode( '.', preg_replace( '/[^0-9.].*$/', '', (string) $to ) ), 2, '0' );
	return (int) $a[0] === (int) $b[0] && (int) $a[1] === (int) $b[1] && version_compare( $to, $from, '>' );
}

/**
 * Installed version of a plugin.
 *
 * @param string $file Plugin file.
 * @return string
 */
function keel_update_plugin_version( $file ) {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$plugins = get_plugins();
	return (string) ( $plugins[ $file ]['Version'] ?? '' );
}

// The rules decide WordPress's automatic plugin updates.
add_filter(
	'auto_update_plugin',
	function ( $update, $item ) {
		$file = is_object( $item ) ? (string) ( $item->plugin ?? '' ) : '';
		$rule = keel_update_rules()[ $file ] ?? '';
		switch ( $rule ) {
			case 'auto':
				$update = true;
				break;
			case 'minor':
				$update = keel_update_is_minor( keel_update_plugin_version( $file ), (string) ( $item->new_version ?? '' ) );
				break;
			case 'manual':
			case 'hold':
				$update = false;
				break;
		}
		return $update && keel_update_allowed_now() ? $update : ( $update ? false : $update );
	},
	20,
	2
);

// "Hold at this version": the update is not offered at all.
add_filter(
	'site_transient_update_plugins',
	function ( $value ) {
		if ( ! is_object( $value ) || empty( $value->response ) ) {
			return $value;
		}
		foreach ( keel_update_rules() as $file => $rule ) {
			if ( 'hold' === $rule && isset( $value->response[ $file ] ) ) {
				$value->no_update[ $file ] = $value->response[ $file ];
				unset( $value->response[ $file ] );
			}
		}
		return $value;
	}
);

/**
 * Whether now is inside the update window (always true when no window is set).
 *
 * @return bool
 */
function keel_update_in_window() {
	if ( ! keel_setting( 'update_window_enabled' ) ) {
		return true;
	}
	$now   = current_datetime();
	$days  = (array) keel_setting( 'update_window_days' );
	$start = (int) keel_setting( 'update_window_start' );
	$len   = max( 1, (int) keel_setting( 'update_window_hours' ) );
	$hour  = (int) $now->format( 'G' );
	$day   = strtolower( $now->format( 'D' ) );
	// A window that started yesterday evening and runs past midnight counts for yesterday's day.
	$since = ( $hour - $start + 24 ) % 24;
	if ( $since >= $len ) {
		return false;
	}
	$window_day = $hour < $start ? strtolower( $now->modify( '-1 day' )->format( 'D' ) ) : $day;
	return ! $days || in_array( $window_day, $days, true );
}

// Themes follow the window too.
add_filter(
	'auto_update_theme',
	function ( $update ) {
		return $update && ! keel_update_allowed_now() ? false : $update;
	},
	20
);

/**
 * Whether automatic updates may run now: inside the window, or in Keel's catch-up run.
 *
 * @return bool
 */
function keel_update_allowed_now() {
	return keel_update_in_window() || ! empty( $GLOBALS['keel_update_window_late'] );
}

// When a window is set, run WordPress's update check inside it. WP-Cron only runs on a visit,
// so a quiet site may miss its window: after 3 days without a run, updates run anyway.
add_action(
	'keel_update_window',
	function () {
		if ( ! keel_setting( 'update_window_enabled' ) ) {
			return;
		}
		$last = (int) get_option( 'keel_update_window_last', 0 );
		$in   = keel_update_in_window();
		if ( $in ? $last > time() - 12 * HOUR_IN_SECONDS : $last > time() - 3 * DAY_IN_SECONDS ) {
			return;
		}
		update_option( 'keel_update_window_last', time(), false );
		$GLOBALS['keel_update_window_late'] = ! $in;
		wp_update_plugins();
		wp_update_themes();
		if ( function_exists( 'wp_maybe_auto_update' ) ) {
			wp_maybe_auto_update();
		}
	}
);

/**
 * Schedule the window task: every hour, from the next start hour (site time).
 */
function keel_update_window_schedule() {
	wp_clear_scheduled_hook( 'keel_update_window' );
	if ( ! keel_setting( 'update_window_enabled' ) ) {
		return;
	}
	$next = current_datetime()->setTime( (int) keel_setting( 'update_window_start' ), 5 );
	if ( $next->getTimestamp() <= time() ) {
		$next = $next->modify( '+1 day' );
	}
	wp_schedule_event( $next->getTimestamp(), 'hourly', 'keel_update_window' );
}
add_action( 'update_option_keel_settings', 'keel_update_window_schedule' );
add_action(
	'init',
	function () {
		$event = wp_get_scheduled_event( 'keel_update_window' );
		if ( keel_setting( 'update_window_enabled' ) && ( ! $event || 'hourly' !== $event->schedule ) ) {
			keel_update_window_schedule();
		}
	}
);


add_action(
	'admin_post_keel_update_rules_save',
	function () {
		check_admin_referer( 'keel_update_rules_save' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = get_plugins();
		$rules   = array();
		foreach ( (array) ( $_POST['rule'] ?? array() ) as $file => $rule ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked below.
			$file = wp_unslash( (string) $file );
			$rule = sanitize_key( wp_unslash( (string) $rule ) );
			if ( isset( $plugins[ $file ] ) && in_array( $rule, array( 'auto', 'minor', 'manual', 'hold' ), true ) ) {
				$rules[ $file ] = $rule;
			}
		}
		update_option( 'keel_update_rules', $rules, false );
		delete_site_transient( 'update_plugins' ); // Show or hide held updates right away.
		wp_safe_redirect( add_query_arg( 'keel_rules_saved', 1, keel_admin_url( 'tools', 'updates' ) ) );
		exit;
	}
);

/**
 * Settings panel.
 */
function keel_panel_update_rules() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$plugins = get_plugins();
	$rules   = keel_update_rules();
	$avail   = get_site_transient( 'update_plugins' );
	$raw     = is_object( $avail ) ? (array) ( $avail->response ?? array() ) : array();
	$wp_auto = (array) get_site_option( 'auto_update_plugins', array() );
	$names   = array(
		''       => __( 'WordPress setting', 'keel-speed-security' ),
		'auto'   => __( 'Always automatically', 'keel-speed-security' ),
		'minor'  => __( 'Automatically, small updates only', 'keel-speed-security' ),
		'manual' => __( 'Only by hand', 'keel-speed-security' ),
		'hold'   => __( 'Hold at this version', 'keel-speed-security' ),
	);
	keel_admin_card_open( __( 'Update rules per plugin', 'keel-speed-security' ), 'refresh', __( '"Small updates only" means bug fixes such as 2.4.1 to 2.4.2, not 2.4 to 2.5. "Hold" hides updates for that plugin until you change the rule, for when a newer version breaks something.', 'keel-speed-security' ) );
	if ( isset( $_GET['keel_rules_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		keel_admin_notice( 'ok', __( 'Update rules saved.', 'keel-speed-security' ) );
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="keel_update_rules_save">
		<?php wp_nonce_field( 'keel_update_rules_save' ); ?>
		<div class="st-table-wrap"><table class="st-table">
			<thead><tr><th><?php esc_html_e( 'Plugin', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Version', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Update', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Rule', 'keel-speed-security' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $plugins as $file => $p ) : ?>
				<?php
				$rule = $rules[ $file ] ?? '';
				$new  = isset( $raw[ $file ] ) ? (string) $raw[ $file ]->new_version : '';
				$wp   = in_array( $file, $wp_auto, true ) ? __( 'automatic', 'keel-speed-security' ) : __( 'by hand', 'keel-speed-security' );
				?>
				<tr>
					<td><?php echo esc_html( $p['Name'] ); ?></td>
					<td><?php echo esc_html( $p['Version'] ); ?></td>
					<td><?php echo $new ? wp_kses( keel_admin_pill( 'hold' === $rule ? 'warn' : 'info', $new . ( 'hold' === $rule ? ' ' . __( '(held)', 'keel-speed-security' ) : '' ) ), keel_allowed_html() ) : '<span class="st-muted">-</span>'; ?></td>
					<td>
						<select class="st-input st-input--select" name="rule[<?php echo esc_attr( $file ); ?>]">
							<?php foreach ( $names as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $rule, $key ); ?>><?php echo esc_html( '' === $key ? $label . ' (' . $wp . ')' : $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<p><button type="submit" class="st-btn st-btn--primary"><?php esc_html_e( 'Save rules', 'keel-speed-security' ); ?></button></p>
	</form>
	<?php
	keel_admin_card_close();

	if ( function_exists( 'keel_panel_update_log' ) ) {
		keel_panel_update_log();
	}
}

