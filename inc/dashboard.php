<?php
/**
 * Overview: a dashboard of widgets each user can arrange.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_DASHBOARD_META = '_keel_dashboard';
const KEEL_DASHBOARD_NOTE = '_keel_dashboard_note';

/**
 * Widget groups in the "Add widget" library.
 *
 * @return string[]
 */
function keel_dashboard_groups() {
	return array(
		'health'   => __( 'Health scores', 'keel-speed-security' ),
		'activity' => __( 'Security & activity', 'keel-speed-security' ),
		'site'     => __( 'Site', 'keel-speed-security' ),
		'speed'    => __( 'Speed', 'keel-speed-security' ),
		'seo'      => __( 'SEO & content', 'keel-speed-security' ),
		'tools'    => __( 'Tools', 'keel-speed-security' ),
	);
}

/**
 * Every widget.
 *
 * @return array
 */
function keel_dashboard_widgets() {
	return array(
		// Health.
		'security'  => array( __( 'Security score', 'keel-speed-security' ), 'shield', 'health', __( 'How many security basics are in place, and what is missing.', 'keel-speed-security' ), 1, 'keel_widget_security', array( 'hardening', 'health' ) ),
		'speed'     => array( __( 'Speed', 'keel-speed-security' ), 'gauge', 'health', __( 'Which speed features are working: cache, lazy loading, WebP, minify.', 'keel-speed-security' ), 1, 'keel_widget_speed', array( 'speed', '' ) ),
		'seo'       => array( __( 'SEO', 'keel-speed-security' ), 'search', 'health', __( 'Share of pages with an SEO description, plus visibility and sitemap.', 'keel-speed-security' ), 1, 'keel_widget_seo', function_exists( 'keel_panel_audit' ) ? array( 'seo', 'audit' ) : array( 'seo', 'status' ) ),
		'email'     => array( __( 'Email', 'keel-speed-security' ), 'mail', 'health', __( 'How email is sent and whether anything failed this week.', 'keel-speed-security' ), 1, 'keel_widget_email', array( 'tools', 'email' ) ),

		// Security & activity.
		'week'      => array( __( 'Last 7 days', 'keel-speed-security' ), 'activity', 'activity', __( 'Threats stopped, blocks, logins, wrong passwords, missing pages and changes.', 'keel-speed-security' ), 2, 'keel_widget_week', array( 'monitoring', 'security_log' ) ),
		'chart'     => array( __( 'Threats per day', 'keel-speed-security' ), 'chart', 'activity', __( 'Bar chart of threats stopped each day over the last 2 weeks.', 'keel-speed-security' ), 2, 'keel_widget_chart', array( 'monitoring', 'security_log' ) ),
		'events'    => array( __( 'Security events', 'keel-speed-security' ), 'shield', 'activity', __( 'The latest entries of the security log.', 'keel-speed-security' ), 2, 'keel_widget_events', array( 'monitoring', 'security_log' ) ),
		'changes'   => array( __( 'Recent changes', 'keel-speed-security' ), 'history', 'activity', __( 'Who changed what in wp-admin, most recent first.', 'keel-speed-security' ), 2, 'keel_widget_changes', array( 'monitoring', 'activity' ) ),
		'logins'    => array( __( 'Recent logins', 'keel-speed-security' ), 'login', 'activity', __( 'The latest successful logins with user and address.', 'keel-speed-security' ), 2, 'keel_widget_logins', array( 'monitoring', 'security_log' ) ),
		'attackers' => array( __( 'Most targeted', 'keel-speed-security' ), 'target', 'activity', __( 'Usernames attackers tried most and the busiest attacking addresses this week.', 'keel-speed-security' ), 2, 'keel_widget_attackers' ),
		'blocked'   => array( __( 'Blocked right now', 'keel-speed-security' ), 'ban', 'activity', __( 'Addresses currently locked out, with a one-click unblock.', 'keel-speed-security' ), 2, 'keel_widget_blocked', array( 'firewall', 'blocked' ) ),

		// Site.
		'attention' => array( __( 'Needs attention', 'keel-speed-security' ), 'alert', 'site', __( 'Everything that needs fixing, with a link to each fix.', 'keel-speed-security' ), 3, 'keel_widget_attention' ),
		'glance'    => array( __( 'At a glance', 'keel-speed-security' ), 'activity', 'site', __( 'WordPress and PHP versions, updates waiting, cache size, sections on.', 'keel-speed-security' ), 1, 'keel_widget_glance' ),
		'areas'     => array( __( 'All areas', 'keel-speed-security' ), 'grid', 'site', __( 'Every area of the plugin with its status.', 'keel-speed-security' ), 4, 'keel_widget_areas' ),
		'sections'  => array( __( 'Sections on/off', 'keel-speed-security' ), 'sliders', 'site', __( 'How many sections are switched on in each area.', 'keel-speed-security' ), 2, 'keel_widget_sections', array( 'setup', 'tour' ) ),
		'updates'   => array( __( 'Updates', 'keel-speed-security' ), 'package', 'site', __( 'Plugins, themes and WordPress waiting for an update, and known vulnerabilities.', 'keel-speed-security' ), 2, 'keel_widget_updates', array( 'monitoring', 'software' ) ),
		'system'    => array( __( 'Server', 'keel-speed-security' ), 'server', 'site', __( 'Web server, PHP, database, memory and upload limits.', 'keel-speed-security' ), 2, 'keel_widget_system' ),

		// Speed.
		'cache'     => array( __( 'Caches', 'keel-speed-security' ), 'cache', 'speed', __( 'Page, browser, object and REST caches at a glance, with Clear all.', 'keel-speed-security' ), 2, 'keel_widget_cache', array( 'caching', '' ) ),
		'database'  => array( __( 'Database', 'keel-speed-security' ), 'database', 'speed', __( 'Database size and how much leftover data could be cleaned.', 'keel-speed-security' ), 1, 'keel_widget_database', array( 'speed', 'database' ) ),

		// SEO.
		'missing'   => array( __( 'Pages without SEO text', 'keel-speed-security' ), 'file-text', 'seo', __( 'The newest pages that still have no SEO description.', 'keel-speed-security' ), 2, 'keel_widget_missing', array( 'seo', 'bulk' ) ),
		'notfound'  => array( __( 'Top missing pages', 'keel-speed-security' ), 'cone', 'seo', __( 'Addresses visitors hit that do not exist, with a quick redirect.', 'keel-speed-security' ), 2, 'keel_widget_notfound', array( 'tools', 'redirects' ) ),
		'redirects' => array( __( 'Redirects', 'keel-speed-security' ), 'shuffle', 'seo', __( 'How many redirects exist and how often they are used.', 'keel-speed-security' ), 1, 'keel_widget_redirects', array( 'tools', 'redirects' ) ),
		'ai'        => array( __( 'AI crawlers', 'keel-speed-security' ), 'bot', 'seo', __( 'Which AI crawlers may read the site, and llms.txt.', 'keel-speed-security' ), 1, 'keel_widget_ai', array( 'seo', 'ai' ) ),

		// Tools.
		'actions'   => array( __( 'Quick actions', 'keel-speed-security' ), 'zap', 'tools', __( 'One-click buttons: clear caches, rebuild, file check, test email and more.', 'keel-speed-security' ), 2, 'keel_widget_actions' ),
		'emails'    => array( __( 'Recent emails', 'keel-speed-security' ), 'mail', 'tools', __( 'The latest emails the site sent and whether they arrived.', 'keel-speed-security' ), 2, 'keel_widget_emails', array( 'tools', 'email' ) ),
		'report'    => array( __( 'Weekly email', 'keel-speed-security' ), 'bell', 'tools', __( 'When the next weekly summary goes out, and to whom.', 'keel-speed-security' ), 1, 'keel_widget_report', array( 'monitoring', 'report' ) ),
		'maintenance' => array( __( 'Maintenance mode', 'keel-speed-security' ), 'cone', 'tools', __( 'Whether visitors see the site or the "back soon" page.', 'keel-speed-security' ), 1, 'keel_widget_maintenance', array( 'tools', 'maintenance' ) ),
		'note'      => array( __( 'My notes', 'keel-speed-security' ), 'clipboard', 'tools', __( 'A private notepad for to-dos and reminders, saved as you type.', 'keel-speed-security' ), 2, 'keel_widget_note' ),
	);
}

/**
 * Default layout: [ [ id, width ], ...
 *
 * @return array
 */
function keel_dashboard_default_layout() {
	return array(
		array( 'security', 1 ),
		array( 'speed', 1 ),
		array( 'seo', 1 ),
		array( 'email', 1 ),
		array( 'week', 2 ),
		array( 'chart', 2 ),
		array( 'attention', 3 ),
		array( 'glance', 1 ),
		array( 'actions', 2 ),
		array( 'notfound', 2 ),
		array( 'areas', 4 ),
		array( 'events', 2 ),
		array( 'changes', 2 ),
	);
}

/**
 * Clean a layout: known widgets, each once, widths 1-4.
 *
 * @param mixed $layout Layout.
 * @return array
 */
function keel_dashboard_clean_layout( $layout ) {
	$widgets = keel_dashboard_widgets();
	$clean   = array();
	$seen    = array();
	foreach ( (array) $layout as $item ) {
		$id    = is_array( $item ) ? sanitize_key( (string) ( $item[0] ?? '' ) ) : '';
		$width = is_array( $item ) ? (int) ( $item[1] ?? 0 ) : 0;
		if ( isset( $widgets[ $id ] ) && ! isset( $seen[ $id ] ) ) {
			$seen[ $id ] = true;
			$clean[]     = array( $id, max( 1, min( 4, $width ? $width : $widgets[ $id ][4] ) ) );
		}
	}
	return $clean;
}

/**
 * The current user's layout.
 *
 * @return array
 */
function keel_dashboard_layout() {
	$saved = get_user_meta( get_current_user_id(), KEEL_DASHBOARD_META, true );
	return is_array( $saved ) ? keel_dashboard_clean_layout( $saved ) : keel_dashboard_default_layout();
}

add_action(
	'wp_ajax_keel_dashboard_save',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated below.
		$layout = isset( $_POST['layout'] ) ? json_decode( wp_unslash( $_POST['layout'] ), true ) : null;
		if ( isset( $_POST['reset'] ) ) {
			delete_user_meta( get_current_user_id(), KEEL_DASHBOARD_META );
			wp_send_json_success();
		}
		update_user_meta( get_current_user_id(), KEEL_DASHBOARD_META, keel_dashboard_clean_layout( $layout ) );
		wp_send_json_success();
	}
);

add_action(
	'wp_ajax_keel_dashboard_widget',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id    = isset( $_POST['id'] ) ? sanitize_key( $_POST['id'] ) : '';
		$width = isset( $_POST['width'] ) ? (int) $_POST['width'] : 0;
		if ( ! isset( keel_dashboard_widgets()[ $id ] ) ) {
			wp_send_json_error( null, 404 );
		}
		ob_start();
		keel_dashboard_render_widget( $id, $width );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}
);

add_action(
	'wp_ajax_keel_dashboard_note',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		update_user_meta( get_current_user_id(), KEEL_DASHBOARD_NOTE, mb_substr( $note, 0, 5000 ) );
		wp_send_json_success();
	}
);

/**
 * One widget with its frame and edit controls.
 *
 * @param string $id Widget.
 * @param int    $width 1-4 (0 = default).
 */
function keel_dashboard_render_widget( $id, $width = 0 ) {
	$widget = keel_dashboard_widgets()[ $id ] ?? null;
	if ( ! $widget ) {
		return;
	}
	$width = max( 1, min( 4, $width ? (int) $width : $widget[4] ) );
	$link  = isset( $widget[6] ) ? keel_admin_url( $widget[6][0], $widget[6][1] ) : '';
	$whole = $link && in_array( $id, array( 'security', 'speed', 'seo', 'email' ), true ); // The whole box opens the section.
	$sizes = array(
		1 => __( 'Small', 'keel-speed-security' ),
		2 => __( 'Half', 'keel-speed-security' ),
		3 => __( 'Large', 'keel-speed-security' ),
		4 => __( 'Full width', 'keel-speed-security' ),
	);
	?>
	<section class="st-widget<?php echo $whole ? ' st-widget--go' : ''; ?>" data-widget="<?php echo esc_attr( $id ); ?>" data-width="<?php echo (int) $width; ?>" aria-label="<?php echo esc_attr( $widget[0] ); ?>">
		<header class="st-widget__head">
			<button type="button" class="st-widget__grip" data-widget-grip title="<?php esc_attr_e( 'Drag to move', 'keel-speed-security' ); ?>" aria-label="<?php esc_attr_e( 'Drag to move', 'keel-speed-security' ); ?>"><?php echo wp_kses( keel_icon( 'menu', 16 ), keel_allowed_html() ); ?></button>
			<span class="st-widget__icon"><?php echo wp_kses( keel_icon( $widget[1], 16 ), keel_allowed_html() ); ?></span>
			<h3><?php echo esc_html( $widget[0] ); ?></h3>
			<?php if ( $link ) : ?>
				<a class="st-widget__link" href="<?php echo esc_url( $link ); ?>" title="<?php esc_attr_e( 'Open', 'keel-speed-security' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: box */ __( 'Open %s', 'keel-speed-security' ), $widget[0] ) ); ?>"><?php echo wp_kses( keel_icon( 'chevron', 16 ), keel_allowed_html() ); ?></a>
			<?php endif; ?>
			<span class="st-widget__edit">
				<span class="st-widget__sizes" role="group" aria-label="<?php esc_attr_e( 'Width', 'keel-speed-security' ); ?>">
					<?php foreach ( $sizes as $size => $label ) : ?>
						<button type="button" data-widget-size="<?php echo (int) $size; ?>" title="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"<?php echo $size === $width ? ' aria-pressed="true"' : ''; ?>><?php echo esc_html( $size . '/4' ); ?></button>
					<?php endforeach; ?>
				</span>
				<button type="button" data-widget-move="-1" title="<?php esc_attr_e( 'Move earlier', 'keel-speed-security' ); ?>" aria-label="<?php esc_attr_e( 'Move earlier', 'keel-speed-security' ); ?>">&larr;</button>
				<button type="button" data-widget-move="1" title="<?php esc_attr_e( 'Move later', 'keel-speed-security' ); ?>" aria-label="<?php esc_attr_e( 'Move later', 'keel-speed-security' ); ?>">&rarr;</button>
				<button type="button" class="st-widget__remove" data-widget-remove title="<?php esc_attr_e( 'Remove', 'keel-speed-security' ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'keel-speed-security' ); ?>">&times;</button>
			</span>
		</header>
		<div class="st-widget__body">
			<?php call_user_func( $widget[5] ); ?>
		</div>
	</section>
	<?php
}

function keel_panel_dashboard() {
	if ( ! get_option( 'keel_tour_done' ) && ! get_option( 'keel_wizard_done' ) ) {
		?>
		<div class="st-off-banner st-tour-invite">
			<span class="st-off-banner__icon"><?php echo wp_kses( keel_icon( 'sparkles', 22 ), keel_allowed_html() ); ?></span>
			<div>
				<strong><?php esc_html_e( 'New here? Take the 3-minute welcome tour', 'keel-speed-security' ); ?></strong>
				<p><?php esc_html_e( 'See everything the plugin can do, one area at a time, and switch on only what this site needs.', 'keel-speed-security' ); ?></p>
			</div>
			<a class="st-btn st-btn--primary" href="<?php echo esc_url( keel_admin_url( 'setup', 'tour' ) ); ?>"><?php echo wp_kses( keel_icon( 'play', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Start the tour', 'keel-speed-security' ); ?></span></a>
			<?php keel_admin_tool_button( 'keel_tour_dismiss', __( 'Hide', 'keel-speed-security' ), 'ghost', '', array( '_st_return' => keel_admin_url() ) ); ?>
		</div>
		<?php
	}

	// The malware scan comes first: start it, watch it, or see what it found.
	if ( function_exists( 'keel_fscan_hero' ) && ! keel_network_mode() ) {
		keel_fscan_hero( 'overview' );
	}

	$user   = wp_get_current_user();
	$hour   = (int) current_time( 'G' );
	$greet  = $hour < 12 ? __( 'Good morning', 'keel-speed-security' ) : ( $hour < 18 ? __( 'Good afternoon', 'keel-speed-security' ) : __( 'Good evening', 'keel-speed-security' ) );
	$layout = keel_dashboard_layout();
	$placed = wp_list_pluck( $layout, 0 );
	?>
	<div class="st-dashboard" data-dashboard>
		<div class="st-welcome">
			<div>
				<h2><?php echo esc_html( $greet . ', ' . $user->display_name ); ?></h2>
				<p><?php echo esc_html( sprintf( /* translators: %s: site */ __( 'Here is how %s is doing.', 'keel-speed-security' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ); ?></p>
			</div>
			<div class="st-actions st-dashboard__view">
				<a class="st-btn" href="<?php echo esc_url( keel_clear_all_url( keel_admin_url() ) ); ?>"><?php echo wp_kses( keel_icon( 'refresh', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Clear all caches', 'keel-speed-security' ); ?></span></a>
				<button type="button" class="st-btn" data-dashboard-edit><?php echo wp_kses( keel_icon( 'sliders', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Customize', 'keel-speed-security' ); ?></span></button>
			</div>
			<div class="st-actions st-dashboard__editbar">
				<span class="st-dashboard__hint"><?php esc_html_e( 'Drag widgets by the handle, pick a width, or remove them. Changes save automatically.', 'keel-speed-security' ); ?></span>
				<button type="button" class="st-btn" data-dashboard-add><?php echo wp_kses( keel_icon( 'layers', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Add widget', 'keel-speed-security' ); ?></span></button>
				<button type="button" class="st-btn" data-dashboard-reset><?php esc_html_e( 'Reset', 'keel-speed-security' ); ?></button>
				<button type="button" class="st-btn st-btn--primary" data-dashboard-done><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Done', 'keel-speed-security' ); ?></span></button>
			</div>
		</div>

		<?php keel_dashboard_kpis(); ?>

		<div class="st-widgets" data-widgets>
			<?php
			foreach ( $layout as $item ) {
				keel_dashboard_render_widget( $item[0], $item[1] );
			}
			?>
			<p class="st-widgets__empty"><?php esc_html_e( 'No widgets yet. Click "Customize", then "Add widget".', 'keel-speed-security' ); ?></p>
		</div>

		<dialog class="st-library" data-library>
			<form method="dialog" class="st-library__inner">
				<header class="st-library__head">
					<div>
						<h2><?php esc_html_e( 'Add a widget', 'keel-speed-security' ); ?></h2>
						<p><?php esc_html_e( 'Pick anything you want on your overview. Each widget can be moved, resized or removed later.', 'keel-speed-security' ); ?></p>
					</div>
					<input type="search" class="st-input" placeholder="<?php esc_attr_e( 'Search widgets...', 'keel-speed-security' ); ?>" data-library-search aria-label="<?php esc_attr_e( 'Search widgets', 'keel-speed-security' ); ?>">
					<button class="st-library__close" value="close" aria-label="<?php esc_attr_e( 'Close', 'keel-speed-security' ); ?>">&times;</button>
				</header>
				<div class="st-library__body">
					<?php
					$widgets = keel_dashboard_widgets();
					foreach ( keel_dashboard_groups() as $group => $group_label ) :
						?>
						<div class="st-library__group" data-library-group>
							<h3><?php echo esc_html( $group_label ); ?></h3>
							<div class="st-library__grid">
								<?php foreach ( $widgets as $id => $widget ) : ?>
									<?php
									if ( $widget[2] !== $group ) {
										continue;
									}
									?>
									<div class="st-library__item<?php echo in_array( $id, $placed, true ) ? ' is-added' : ''; ?>" data-library-item="<?php echo esc_attr( $id ); ?>" data-search="<?php echo esc_attr( strtolower( $widget[0] . ' ' . $widget[3] ) ); ?>">
										<span class="st-widget__icon"><?php echo wp_kses( keel_icon( $widget[1], 16 ), keel_allowed_html() ); ?></span>
										<span class="st-library__text"><strong><?php echo esc_html( $widget[0] ); ?></strong><span><?php echo esc_html( $widget[3] ); ?></span></span>
										<button type="button" class="st-btn st-btn--small" data-library-add="<?php echo esc_attr( $id ); ?>">
											<span class="st-library__add"><?php esc_html_e( 'Add', 'keel-speed-security' ); ?></span>
											<span class="st-library__added"><?php esc_html_e( 'Added', 'keel-speed-security' ); ?></span>
										</button>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</form>
		</dialog>
	</div>
	<?php
}

/**
 * Numbers used by several widgets (cached for 5 minutes).
 *
 * @return array
 */
function keel_dashboard_data() {
	$cached = get_transient( 'keel_dashboard_data' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	global $wpdb;
	$now     = time();
	$week    = $now - WEEK_IN_SECONDS;
	$log     = keel_table( 'log' );
	// Guard: during a plugin upload old and new files can be mixed for a moment.
	$threats = function_exists( 'keel_threat_types' ) ? keel_threat_types() : array( 'lockout', 'login_failed', '2fa_failed', 'botcheck', 'waf_block' );
	$in      = implode( ', ', array_fill( 0, count( $threats ), '%s' ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and fixed lists only.
	$counts = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT channel, type, COUNT(*) AS n FROM %i WHERE created >= %d GROUP BY channel, type', $log, $week ), ARRAY_A ) as $row ) {
		$counts[ $row['channel'] . '/' . $row['type'] ] = (int) $row['n'];
	}

	$start = strtotime( 'today', $now ) - 13 * DAY_IN_SECONDS;
	$days  = array_fill( 0, 14, 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ROUND(((created - %d) - 43199.5) / 86400) AS d, COUNT(*) AS n FROM %i WHERE channel = 'security' AND type IN ({$in}) AND created >= %d GROUP BY d", array_merge( array( $start, $log ), $threats, array( $start ) ) ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds one %s per value.
		$d = (int) $row['d'];
		if ( $d >= 0 && $d < 14 ) {
			$days[ $d ] = (int) $row['n'];
		}
	}

	$bans      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE until > %d', keel_table( 'bans' ), $now ) );
	$missing   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_seen >= %d', keel_table( '404' ), $week ) );
	$post_types = keel_dashboard_post_types();
	$type_list  = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
	$published  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_status = 'publish' AND post_type IN ({$type_list})", array_merge( array( $wpdb->posts ), $post_types ) ) );
	$described  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM %i p JOIN %i m ON m.post_id = p.ID AND m.meta_key IN ('_keel_seo_text', 'seo_text') AND m.meta_value <> '' WHERE p.post_status = 'publish' AND p.post_type IN ({$type_list})", array_merge( array( $wpdb->posts, $wpdb->postmeta ), $post_types ) ) );
	// phpcs:enable

	$sum = function ( $keys ) use ( $counts ) {
		$total = 0;
		foreach ( $keys as $key ) {
			$total += $counts[ $key ] ?? 0;
		}
		return $total;
	};

	$data = array(
		'stopped'   => $sum( array_map( function ( $t ) { return 'security/' . $t; }, $threats ) ),
		'logins'    => $counts['security/login_ok'] ?? 0,
		'failed'    => $sum( array( 'security/login_failed', 'security/2fa_failed' ) ),
		'bans'      => $bans,
		'missing'   => $missing,
		'sent'      => $counts['email/sent'] ?? 0,
		'mail_fail' => $counts['email/failed'] ?? 0,
		'changes'   => array_sum( array_filter( $counts, function ( $key ) { return 0 === strpos( $key, 'activity/' ); }, ARRAY_FILTER_USE_KEY ) ),
		'days'      => $days,
		'day_start' => $start,
		'published' => $published,
		'described' => min( $published, $described ),
	);

	set_transient( 'keel_dashboard_data', $data, 5 * MINUTE_IN_SECONDS );
	return $data;
}

add_action(
	'update_option_' . KEEL_SETTINGS_OPTION,
	function () {
		delete_transient( 'keel_dashboard_data' );
	}
);

/**
 * Public post types as an SQL list.
 *
 * @return string
 */
function keel_dashboard_post_types() {
	return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
}

/**
 * Rows of [ ok, text ] with the failed ones first.
 *
 * @param array $rows Rows.
 * @return array
 */
function keel_dashboard_failed_first( $rows ) {
	$failed = array_filter( $rows, function ( $row ) { return ! $row[0]; } );
	$ok     = array_filter( $rows, function ( $row ) { return (bool) $row[0]; } );
	return array_values( array_merge( $failed, $ok ) );
}

/**
 * Score widget body: big number, bar, sub line, checklist.
 *
 * @param int|null $value 0-100 (null = no bar).
 * @param string   $big Big text.
 * @param string   $sub Small line.
 * @param array    $items [ ok, text ] rows.
 */
function keel_dashboard_meter( $value, $big, $sub, $items ) {
	$state = null === $value ? 'info' : ( $value >= 80 ? 'ok' : ( $value >= 50 ? 'warn' : 'bad' ) );
	$parts = explode( '/', (string) $big );
	if ( null === $value || ! preg_match( '/^\s*\d/', (string) $big ) ) {
		$icons = array( 'ok' => 'check-circle', 'warn' => 'alert', 'bad' => 'alert', 'info' => 'info' );
		?>
		<div class="st-meter st-statcard st-statcard--<?php echo esc_attr( $state ); ?>">
			<span class="st-statcard__icon"><?php echo wp_kses( keel_icon( $icons[ $state ], 24 ), keel_allowed_html() ); ?></span>
			<span>
				<span class="st-statcard__value"><?php echo esc_html( $big ); ?></span>
				<span class="st-meter__sub"><?php echo esc_html( $sub ); ?></span>
				<span class="st-meter__items">
					<?php foreach ( array_slice( keel_dashboard_failed_first( $items ), 0, 3 ) as $item ) : ?>
						<?php keel_dashboard_meter_item( $item ); ?>
					<?php endforeach; ?>
				</span>
			</span>
		</div>
		<?php
		return;
	}
	?>
	<div class="st-meter st-meter--<?php echo esc_attr( $state ); ?> st-ringcard">
		<span class="st-ring st-ring--<?php echo esc_attr( $state ); ?>" style="--v:<?php echo (int) ( null === $value ? 100 : $value ); ?>" data-ring>
			<svg viewBox="0 0 36 36" aria-hidden="true"><circle class="t" cx="18" cy="18" r="15.9155"/><circle class="v" cx="18" cy="18" r="15.9155" pathLength="100"/></svg>
			<span class="st-ring__value"><span><?php echo esc_html( $parts[0] ); ?><?php if ( isset( $parts[1] ) ) : ?><small>/ <?php echo esc_html( $parts[1] ); ?></small><?php endif; ?></span></span>
		</span>
		<span>
		<span class="st-meter__sub"><?php echo esc_html( $sub ); ?></span>
		<span class="st-meter__items">
			<?php foreach ( array_slice( keel_dashboard_failed_first( $items ), 0, 3 ) as $item ) : ?>
				<?php keel_dashboard_meter_item( $item ); ?>
			<?php endforeach; ?>
		</span>
		</span>
	</div>
	<?php
}

/**
 * One line of a score box, as a link to its setting when it has one.
 *
 * @param array $item [ ok, text, link? ].
 */
function keel_dashboard_meter_item( $item ) {
	$class = 'st-meter__item' . ( $item[0] ? ' is-ok' : '' );
	if ( empty( $item[2] ) ) {
		echo '<span class="' . esc_attr( $class ) . '">' . esc_html( $item[1] ) . '</span>';
		return;
	}
	echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $item[2] ) . '">' . esc_html( $item[1] ) . '</a>';
}

/**
 * A key/value list.
 *
 * @param array $rows [ label, value, warn?, link?
 */
function keel_dashboard_list( $rows ) {
	echo '<dl class="st-glance">';
	foreach ( $rows as $row ) {
		$value = esc_html( (string) $row[1] );
		if ( ! empty( $row[3] ) ) {
			$value = '<a href="' . esc_url( $row[3] ) . '">' . $value . '</a>';
		}
		echo wp_kses( '<div' . ( ! empty( $row[2] ) ? ' class="is-warn"' : '' ) . '><dt>' . esc_html( $row[0] ) . '</dt><dd>' . $value . '</dd></div>', keel_allowed_html() );
	}
	echo '</dl>';
}

/**
 * Empty state.
 *
 * @param string $text Text.
 */
function keel_dashboard_empty( $text ) {
	echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html( $text ) . '</p>', keel_allowed_html() );
}

/**
 * Back to the overview after a tool button.
 *
 * @return array
 */
function keel_dashboard_return() {
	return array( '_st_return' => keel_admin_url() );
}

/**
 * Data for a score card: [ value 0-100|null, big text, small line, [ [ok, text] ] ].
 *
 * @param string $id Security | speed | seo | email | images.
 * @return array
 */
function keel_dashboard_meter_data( $id ) {
	switch ( $id ) {
		case 'security':
			$checks = keel_security_checks();
			$passed = count( array_filter( wp_list_pluck( $checks, 'ok' ) ) );
			$score  = $checks ? (int) round( $passed / count( $checks ) * 100 ) : 100;
			/* translators: 1: passed, 2: total */
			return array( $score, $score . '/100', sprintf( __( '%1$d of %2$d basics in place', 'keel-speed-security' ), $passed, count( $checks ) ), array_map( function ( $c ) { return array( (bool) $c['ok'], $c['label'], ! $c['ok'] && ! empty( $c['popup'] ) ? keel_admin_url( 'hardening', 'health' ) . '#' . $c['popup'] : ( $c['link'] ?? '' ) ); }, array_values( $checks ) ) );

		case 'speed':
			$host   = keel_host_cache();
			$items  = array(
				array( keel_page_cache_active() || $host, $host ? sprintf( /* translators: %s: host */ __( 'Page cache (%s)', 'keel-speed-security' ), $host ) : __( 'Page cache', 'keel-speed-security' ), keel_admin_url( 'caching', 'page_cache' ) ),
				array( (bool) keel_setting( 'lazy_enabled' ), __( 'Lazy loading', 'keel-speed-security' ), keel_admin_url( 'speed', 'lazy' ) ),
				array( (bool) keel_setting( 'browser_cache_enabled' ), __( 'Browser cache', 'keel-speed-security' ), keel_admin_url( 'caching', 'browser_cache' ) ),
			);
			$ok = count( array_filter( wp_list_pluck( $items, 0 ) ) );
			return array( (int) round( 100 * $ok / count( $items ) ), $ok . '/' . count( $items ), __( 'speed features working', 'keel-speed-security' ), $items );

		case 'seo':
			$audit  = function_exists( 'keel_seo_audit_cached' ) ? keel_seo_audit_cached() : array( 'totals' => array( 'items' => 0, 'error' => 0, 'warn' => 0, 'ok' => 0, 'score' => 100 ), 'issues' => array() );
			$t      = $audit['totals'];
			$top    = array();
			foreach ( array_slice( array_filter( (array) $audit['issues'], function ( $i ) { return 'info' !== $i['level']; } ), 0, 3, true ) as $key => $issue ) {
				/* translators: 1: problem, 2: pages */
				$top[] = array( false, sprintf( __( '%1$s: %2$d pages', 'keel-speed-security' ), $issue['label'], $issue['count'] ), keel_admin_url( 'seo', 'audit' ) . '#issue=' . $key );
			}
			return array(
				get_option( 'blog_public' ) ? (int) $t['score'] : 0,
				(int) $t['score'] . '/100',
				/* translators: 1: errors, 2: warnings, 3: good, 4: total */
				sprintf( __( '%1$d errors · %2$d warnings · %3$d good, of %4$d pages', 'keel-speed-security' ), $t['error'], $t['warn'], $t['ok'], $t['items'] ),
				array_merge(
					$top,
					array(
					array( (bool) get_option( 'blog_public' ), __( 'Visible to search engines', 'keel-speed-security' ), admin_url( 'options-reading.php' ) ),
					array( (bool) keel_setting( 'sitemap_enabled' ), __( 'Sitemap', 'keel-speed-security' ), keel_admin_url( 'seo', function_exists( 'keel_panel_sitemap' ) ? 'sitemap' : 'status' ) ),
					array( '' !== (string) keel_setting( 'seo_default_description' ) && (int) keel_setting( 'site_logo' ), __( 'Site identity filled in', 'keel-speed-security' ), keel_admin_url( 'seo', 'identity' ) ),
					array( (bool) keel_setting( 'indexnow_enabled' ), __( 'Instant indexing', 'keel-speed-security' ), keel_admin_url( 'seo', 'indexing' ) ),
					)
				),
			);

		case 'email':
			$data  = keel_dashboard_data();
			$state = keel_mail_state();
			$total = $data['sent'] + $data['mail_fail'];
			$empty = keel_setting( 'email_log' ) ? __( 'No emails this week', 'keel-speed-security' ) : __( 'The email log is off', 'keel-speed-security' );
			$items = array( array( 'ok' === $state[0], $state[2], keel_admin_url( 'tools', 'email' ) ) );
			if ( $total ) {
				$items[] = array(
					! $data['mail_fail'],
					/* translators: %s: count */
					$data['mail_fail'] ? sprintf( _n( '%s email failed this week', '%s emails failed this week', $data['mail_fail'], 'keel-speed-security' ), number_format_i18n( $data['mail_fail'] ) ) : __( 'No failed emails', 'keel-speed-security' ),
					keel_admin_url( 'tools', 'email' ),
				);
			}
			return array(
				'bad' === $state[0] ? 30 : ( 'warn' === $state[0] || $data['mail_fail'] ? 60 : ( $total ? 100 : null ) ),
				$state[1],
				/* translators: 1: sent, 2: failed */
				$total ? sprintf( __( '%1$d sent, %2$d failed this week', 'keel-speed-security' ), $data['sent'], $data['mail_fail'] ) : $empty,
				$items,
			);

	}
	return array( null, '', '', array() );
}

function keel_widget_security() {
	keel_dashboard_meter( ...keel_dashboard_meter_data( 'security' ) );
}

function keel_widget_speed() {
	keel_dashboard_meter( ...keel_dashboard_meter_data( 'speed' ) );
}

function keel_widget_seo() {
	keel_dashboard_meter( ...keel_dashboard_meter_data( 'seo' ) );
}

function keel_widget_email() {
	keel_dashboard_meter( ...keel_dashboard_meter_data( 'email' ) );
}

function keel_widget_week() {
	$data  = keel_dashboard_data();
	$stats = array(
		array( 'shield', $data['stopped'], __( 'Threats stopped', 'keel-speed-security' ), keel_admin_url( 'monitoring', 'security_log' ) ),
		array( 'ban', $data['bans'], __( 'Blocked now', 'keel-speed-security' ), keel_admin_url( 'firewall', 'blocked' ) ),
		array( 'login', $data['logins'], __( 'Logins', 'keel-speed-security' ), keel_admin_url( 'monitoring', 'security_log', array( 'log_group' => 'logins', 'log_range' => '7d' ) ) ),
		array( 'key', $data['failed'], __( 'Wrong passwords', 'keel-speed-security' ), keel_admin_url( 'monitoring', 'security_log', array( 'log_group' => 'failed', 'log_range' => '7d' ) ) ),
		array( 'cone', $data['missing'], __( 'Missing pages', 'keel-speed-security' ), keel_admin_url( 'tools', 'redirects' ) ),
		array( 'history', $data['changes'], __( 'Changes', 'keel-speed-security' ), keel_admin_url( 'monitoring', 'activity' ) ),
	);
	echo '<div class="st-week__stats">';
	foreach ( $stats as $stat ) {
		echo wp_kses( sprintf(
			'<a class="st-week__stat" href="%1$s">%2$s<span class="st-week__value">%3$s</span><span class="st-week__label">%4$s</span></a>',
			esc_url( $stat[3] ),
			keel_icon( $stat[0], 16 ),
			esc_html( number_format_i18n( $stat[1] ) ),
			esc_html( $stat[2] )
		), keel_allowed_html() );
	}
	echo '</div>';
}

function keel_widget_chart() {
	$data  = keel_dashboard_data();
	$days  = array_values( $data['days'] );
	$max   = max( 1, max( $days ) );
	$total = array_sum( $days );
	$last  = array_sum( array_slice( $days, 7 ) );
	$prev  = array_sum( array_slice( $days, 0, 7 ) );
	$w     = 600;
	$h     = 170;
	$step  = $w / 13;
	$pts   = array();
	foreach ( $days as $i => $count ) {
		$pts[] = array( round( $i * $step, 1 ), round( $h - 12 - ( $h - 28 ) * $count / $max, 1 ) );
	}
	// Smooth line through the points (Catmull-Rom to Bezier).
	$d = 'M' . $pts[0][0] . ' ' . $pts[0][1];
	for ( $i = 0; $i < 13; $i++ ) {
		$p0 = $pts[ max( 0, $i - 1 ) ];
		$p1 = $pts[ $i ];
		$p2 = $pts[ $i + 1 ];
		$p3 = $pts[ min( 13, $i + 2 ) ];
		$d .= sprintf( ' C%s %s %s %s %s %s', round( $p1[0] + ( $p2[0] - $p0[0] ) / 6, 1 ), round( $p1[1] + ( $p2[1] - $p0[1] ) / 6, 1 ), round( $p2[0] - ( $p3[0] - $p1[0] ) / 6, 1 ), round( $p2[1] - ( $p3[1] - $p1[1] ) / 6, 1 ), $p2[0], $p2[1] );
	}
	if ( ! $total ) {
		echo wp_kses( '<div class="st-area st-area--empty"><span class="st-statcard__icon" style="--r:var(--st-ok)">' . keel_icon( 'shield', 24 ) . '</span><div><b>' . esc_html__( 'No threats in the last 14 days', 'keel-speed-security' ) . '</b><p class="st-muted">' . esc_html__( 'Attacks the firewall stops will show here, day by day.', 'keel-speed-security' ) . '</p></div></div>', keel_allowed_html() );
		return;
	}
	$area  = $d . ' L' . $w . ' ' . $h . ' L0 ' . $h . 'Z';
	$delta = $prev ? (int) round( ( $last - $prev ) / $prev * 100 ) : 0;
	echo '<div class="st-area" data-area>';
	echo '<div class="st-area__head"><span class="st-area__total">' . esc_html( number_format_i18n( $total ) ) . '</span><span class="st-muted">' . esc_html__( 'threats stopped in 14 days', 'keel-speed-security' ) . '</span>';
	if ( $prev ) {
		/* translators: %d: percent */
		echo '<span class="st-area__delta ' . ( $delta > 0 ? 'is-up' : 'is-down' ) . '">' . esc_html( sprintf( __( '%+d%% vs the week before', 'keel-speed-security' ), $delta ) ) . '</span>';
	}
	echo '</div>';
	echo '<svg viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" preserveAspectRatio="none" role="img" aria-label="' . esc_attr( sprintf( /* translators: %d: total */ __( 'Threats stopped in the last 14 days: %d in total', 'keel-speed-security' ), $total ) ) . '">';
	echo '<defs><linearGradient id="stAreaGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--st-c-security)" stop-opacity=".35"/><stop offset="1" stop-color="var(--st-c-security)" stop-opacity="0"/></linearGradient></defs>';
	echo '<g class="grid">';
	foreach ( array( 0.25, 0.5, 0.75 ) as $g ) {
		echo '<line x1="0" x2="' . (int) $w . '" y1="' . (int) round( $h * $g ) . '" y2="' . (int) round( $h * $g ) . '"/>';
	}
	echo '</g><path class="fill" d="' . esc_attr( $area ) . '"/><path class="line" pathLength="1" d="' . esc_attr( $d ) . '"/>';
	foreach ( $pts as $i => $p ) {
		$day = $data['day_start'] + $i * DAY_IN_SECONDS;
		echo '<rect class="hit" x="' . esc_attr( (string) max( 0, $p[0] - $step / 2 ) ) . '" y="0" width="' . esc_attr( (string) $step ) . '" height="' . (int) $h . '" data-tip="' . esc_attr( wp_date( 'D j M', $day ) . ' · ' . number_format_i18n( $days[ $i ] ) ) . '"/>';
		echo '<circle class="pt' . ( 13 === $i ? ' is-last' : '' ) . '" cx="' . esc_attr( (string) $p[0] ) . '" cy="' . esc_attr( (string) $p[1] ) . '" r="4"/>';
	}
	echo '</svg><span class="st-area__tip" data-area-tip></span>';
	echo '<div class="st-area__days"><span>' . esc_html( wp_date( 'j M', $data['day_start'] ) ) . '</span><span>' . esc_html( wp_date( 'j M', $data['day_start'] + 7 * DAY_IN_SECONDS ) ) . '</span><span>' . esc_html__( 'Today', 'keel-speed-security' ) . '</span></div>';
	echo '</div>';
}

/**
 * The four numbers at the top of the overview.
 */
function keel_dashboard_kpis() {
	$data     = keel_dashboard_data();
	$security = keel_dashboard_meter_data( 'security' );
	$score    = (int) $security[0];
	$days     = array_values( $data['days'] );
	$updates  = function_exists( 'wp_get_update_data' ) ? (int) ( wp_get_update_data()['counts']['total'] ?? 0 ) : 0;
	$max      = max( 1, max( $days ) );
	$line     = '';
	foreach ( $days as $i => $n ) {
		$line .= ( $i ? ' L' : 'M' ) . round( $i * 96 / 13, 1 ) . ' ' . round( 32 - 28 * $n / $max, 1 );
	}
	$spark = array_sum( $days ) ? '<svg class="st-kpi__spark" viewBox="0 0 96 34" preserveAspectRatio="none" aria-hidden="true"><path class="a" d="' . esc_attr( $line . ' L96 34 L0 34Z' ) . '"/><path class="l" d="' . esc_attr( $line ) . '"/></svg>' : '';
	$tone     = $score >= 80 ? 'ok' : ( $score >= 50 ? 'warn' : 'bad' );
	$tiles    = array(
		array( 'shield', __( 'Security score', 'keel-speed-security' ), $score . '<small>/100</small>', '<span class="st-kpi__pill st-kpi__pill--' . $tone . '">' . esc_html( $security[2] ) . '</span>', keel_admin_url( 'hardening', 'health' ), 'var(--st-c-seo)' ),
		array( 'activity', __( 'Threats stopped', 'keel-speed-security' ), number_format_i18n( array_sum( $days ) ), esc_html__( 'last 14 days', 'keel-speed-security' ) . $spark, keel_admin_url( 'monitoring', 'security_log' ), 'var(--st-c-security)' ),
		array( 'ban', __( 'Blocked now', 'keel-speed-security' ), number_format_i18n( $data['bans'] ), esc_html( sprintf( /* translators: %d: logins */ _n( '%d login this week', '%d logins this week', $data['logins'], 'keel-speed-security' ), $data['logins'] ) ), keel_admin_url( 'firewall', 'blocked' ), 'var(--st-c-violet)' ),
		array( 'package', __( 'Updates waiting', 'keel-speed-security' ), number_format_i18n( $updates ), $updates ? '<span class="st-kpi__pill st-kpi__pill--warn">' . esc_html__( 'Update soon', 'keel-speed-security' ) . '</span>' : '<span class="st-kpi__pill st-kpi__pill--ok">' . esc_html__( 'All up to date', 'keel-speed-security' ) . '</span>', keel_admin_url( 'monitoring', 'software' ), 'var(--st-c-blue)' ),
	);
	echo '<div class="st-kpis">';
	foreach ( $tiles as $t ) {
		echo wp_kses( sprintf(
			'<a class="st-kpi" href="%1$s" style="--k:%2$s"><span class="st-kpi__label">%3$s%4$s</span><span class="st-kpi__value">%5$s</span><span class="st-kpi__sub">%6$s</span></a>',
			esc_url( $t[4] ),
			esc_attr( $t[5] ),
			keel_icon( $t[0], 15 ),
			esc_html( $t[1] ),
			wp_kses( $t[2], array( 'small' => array() ) ),
			$t[3]
		), keel_allowed_html() );
	}
	echo '</div>';
}

function keel_widget_events() {
	keel_admin_log_rows( 'security', keel_log_query( 'security', array( 'per_page' => 6 ) )['rows'], true );
}

function keel_widget_changes() {
	keel_admin_log_rows( 'activity', keel_log_query( 'activity', array( 'per_page' => 6 ) )['rows'], true );
}

function keel_widget_logins() {
	keel_admin_log_rows( 'security', keel_log_query( 'security', array( 'type' => 'login_ok', 'per_page' => 6 ) )['rows'], true );
}

function keel_widget_attackers() {
	global $wpdb;
	$since = time() - WEEK_IN_SECONDS;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	$users = $wpdb->get_results( $wpdb->prepare( "SELECT username AS label, COUNT(*) AS n FROM %i WHERE channel = 'security' AND type = 'login_failed' AND username <> '' AND created >= %d GROUP BY username ORDER BY n DESC LIMIT 5", keel_table( 'log' ), $since ), ARRAY_A );
	$types = function_exists( 'keel_threat_types' ) ? keel_threat_types() : array( 'lockout', 'login_failed' );
	$in    = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
	$ips   = $wpdb->get_results( $wpdb->prepare( "SELECT ip AS label, COUNT(*) AS n FROM %i WHERE channel = 'security' AND type IN ({$in}) AND ip <> '' AND anonymized = 0 AND created >= %d GROUP BY ip ORDER BY n DESC LIMIT 5", array_merge( array( keel_table( 'log' ) ), array_merge( $types, array( $since ) ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds one %s per value.
	// phpcs:enable
	if ( ! $users && ! $ips ) {
		keel_dashboard_empty( __( 'No attacks this week.', 'keel-speed-security' ) );
		return;
	}
	echo '<div class="st-split">';
	foreach ( array( __( 'Usernames tried', 'keel-speed-security' ) => $users, __( 'Addresses', 'keel-speed-security' ) => $ips ) as $title => $rows ) {
		echo '<div><h4>' . esc_html( $title ) . '</h4>';
		keel_dashboard_list( array_map( function ( $r ) { return array( $r['label'], number_format_i18n( $r['n'] ) ); }, $rows ) );
		echo '</div>';
	}
	echo '</div>';
}

function keel_widget_blocked() {
	$bans = keel_firewall_bans();
	if ( ! $bans ) {
		keel_dashboard_empty( __( 'Nobody is blocked right now.', 'keel-speed-security' ) );
		return;
	}
	uasort( $bans, function ( $a, $b ) { return (int) $b['since'] - (int) $a['since']; } );
	echo '<ul class="st-rows">';
	foreach ( array_slice( $bans, 0, 5, true ) as $ip => $ban ) {
		echo '<li><code>' . esc_html( $ip ) . '</code><span class="st-muted">' . esc_html( keel_firewall_reason_label( $ban['reason'] ) . ' · ' . ( $ban['permanent'] ? __( 'banned for good', 'keel-speed-security' ) : sprintf( /* translators: %s: time */ __( '%s left', 'keel-speed-security' ), human_time_diff( (int) $ban['until'] ) ) ) ) . '</span>';
		keel_admin_tool_button( 'keel_unlock', __( 'Unblock', 'keel-speed-security' ), 'small', '', array( 'ip' => $ip ) + keel_dashboard_return() );
		echo '</li>';
	}
	echo '</ul>';
}

/**
 * Everything that needs attention: [ state, text, link ].
 *
 * @return array[]
 */
function keel_dashboard_attention() {
	$attention = array();
	$failing   = get_option( 'keel_mail_failing' );
	if ( is_array( $failing ) ) {
		/* translators: %s: error */
		$attention[] = array( 'bad', sprintf( __( 'Emails from the site are failing: %s', 'keel-speed-security' ), $failing['error'] ? $failing['error'] : __( 'unknown error', 'keel-speed-security' ) ), keel_admin_url( 'tools', 'email' ) );
	}
	if ( ! get_option( 'blog_public' ) ) {
		$attention[] = array( 'bad', __( 'Search engines are blocked (Settings > Reading).', 'keel-speed-security' ), admin_url( 'options-reading.php' ) );
	}
	// Section statuses live in the admin code (not loaded for background reports).
	foreach ( function_exists( 'keel_admin_section_status' ) ? keel_settings_schema() : array() as $cat_key => $cat ) {
		if ( in_array( $cat_key, keel_sections_always_on(), true ) ) {
			continue;
		}
		foreach ( $cat['sections'] as $sec_key => $sec ) {
			if ( 'speed/images' === $cat_key . '/' . $sec_key || keel_section_disabled( $cat_key, $sec_key ) ) {
				continue;
			}
			list( $state, $text ) = keel_admin_section_status( $cat_key, $sec_key );
			if ( 'bad' === $state ) {
				$attention[] = array( 'bad', $cat['title'] . ' › ' . $sec['title'] . ': ' . $text, keel_admin_url( $cat_key, $sec_key ) );
			}
		}
	}
	foreach ( keel_security_checks() as $check ) {
		if ( ! $check['ok'] && empty( $check['warn'] ) ) {
			$attention[] = array( 'warn', $check['label'], keel_admin_url( 'hardening', 'health' ) );
		}
	}
	$data = keel_dashboard_data();
	if ( $data['mail_fail'] ) {
		/* translators: %d: count */
		$attention[] = array( 'bad', sprintf( _n( '%d email failed to send this week.', '%d emails failed to send this week.', $data['mail_fail'], 'keel-speed-security' ), $data['mail_fail'] ), keel_admin_url( 'tools', 'email' ) );
	}
	return $attention;
}

function keel_widget_attention() {
	$attention = keel_dashboard_attention();
	if ( ! $attention ) {
		keel_dashboard_empty( __( 'Nothing needs attention. Nice work.', 'keel-speed-security' ) );
		return;
	}
	echo '<ul class="st-attention">';
	foreach ( array_slice( $attention, 0, 7 ) as $row ) {
		echo wp_kses( sprintf(
			'<li class="st-attention__item st-attention__item--%1$s"><span class="st-dot st-dot--%1$s"></span><span>%2$s</span><a href="%3$s">%4$s%5$s</a></li>',
			esc_attr( $row[0] ),
			esc_html( $row[1] ),
			esc_url( $row[2] ),
			esc_html__( 'Fix', 'keel-speed-security' ),
			keel_icon( 'chevron', 14 )
		), keel_allowed_html() );
	}
	echo '</ul>';
	if ( count( $attention ) > 7 ) {
		/* translators: %d: count */
		echo '<p class="st-widget__sub">' . esc_html( sprintf( __( 'and %d more', 'keel-speed-security' ), count( $attention ) - 7 ) ) . '</p>';
	}
}

function keel_widget_glance() {
	$updates  = function_exists( 'wp_get_update_data' ) ? wp_get_update_data()['counts'] : array();
	$pending  = (int) ( $updates['plugins'] ?? 0 ) + (int) ( $updates['themes'] ?? 0 ) + (int) ( $updates['wordpress'] ?? 0 );
	$sections = keel_switchable_sections();
	$pages    = keel_cache_stats( keel_cache_dir( 'page' ) );
	$cleared  = (int) get_option( 'keel_caches_cleared' );
	keel_dashboard_list(
		array(
			array( 'WordPress', get_bloginfo( 'version' ), ! empty( $updates['wordpress'] ) ),
			array( 'PHP', PHP_VERSION, version_compare( PHP_VERSION, '8.1', '<' ) ),
			array( __( 'Updates waiting', 'keel-speed-security' ), $pending ? number_format_i18n( $pending ) : __( 'None', 'keel-speed-security' ), $pending > 0, admin_url( 'update-core.php' ) ),
			array( __( 'Cached pages', 'keel-speed-security' ), number_format_i18n( $pages['files'] ), false, keel_admin_url( 'caching', 'page_cache' ) ),
			array( __( 'Caches cleared', 'keel-speed-security' ), $cleared ? sprintf( /* translators: %s: time */ __( '%s ago', 'keel-speed-security' ), human_time_diff( $cleared ) ) : __( 'Not yet', 'keel-speed-security' ) ),
			array( __( 'Sections on', 'keel-speed-security' ), ( count( $sections ) - count( keel_disabled_sections() ) ) . ' / ' . count( $sections ), false, keel_admin_url( 'setup', 'tour' ) ),
		)
	);
}

function keel_widget_areas() {
	echo '<div class="st-tiles st-tiles--categories">';
	foreach ( keel_settings_schema() as $key => $cat ) {
		if ( 'overview' === $key ) {
			continue;
		}
		$states = array();
		$on     = 0;
		foreach ( array_keys( $cat['sections'] ) as $sec_key ) {
			if ( ! keel_section_disabled( $key, $sec_key ) ) {
				$on++;
				$states[] = keel_admin_section_status( $key, $sec_key )[0];
			}
		}
		if ( ! $on ) {
			$worst = array( 'off', __( 'Switched off', 'keel-speed-security' ) );
		} else {
			$worst = in_array( 'bad', $states, true ) ? array( 'bad', __( 'Needs attention', 'keel-speed-security' ) ) : ( in_array( 'warn', $states, true ) ? array( 'warn', __( 'Could be better', 'keel-speed-security' ) ) : array( 'ok', __( 'Looks good', 'keel-speed-security' ) ) );
		}
		$meta = in_array( $key, keel_sections_always_on(), true )
			/* translators: %d: count */
			? sprintf( _n( '%d section', '%d sections', count( $cat['sections'] ), 'keel-speed-security' ), count( $cat['sections'] ) )
			/* translators: 1: on, 2: total */
			: sprintf( __( '%1$d of %2$d on', 'keel-speed-security' ), $on, count( $cat['sections'] ) );
		?>
		<a class="st-tile<?php echo $on ? '' : ' st-tile--off'; ?>" href="<?php echo esc_url( keel_admin_url( $key ) ); ?>">
			<span class="st-tile__top">
				<span class="st-tile__icon"><?php echo wp_kses( keel_icon( $cat['icon'], 18 ), keel_allowed_html() ); ?></span>
				<strong><?php echo esc_html( $cat['title'] ); ?></strong>
				<span class="st-tile__arrow"><?php echo wp_kses( keel_icon( 'chevron', 16 ), keel_allowed_html() ); ?></span>
			</span>
			<span class="st-tile__body"><span><?php echo esc_html( $cat['description'] ); ?></span></span>
			<span class="st-tile__footer"><?php echo wp_kses( keel_admin_pill( $worst[0], $worst[1] ), keel_allowed_html() ); ?><span class="st-tile__meta"><?php echo esc_html( $meta ); ?></span></span>
		</a>
		<?php
	}
	echo '</div>';
}

function keel_widget_sections() {
	$switchable = keel_switchable_sections();
	echo '<div class="st-areas-sw">';
	foreach ( keel_settings_schema() as $key => $cat ) {
		if ( in_array( $key, keel_sections_always_on(), true ) ) {
			continue;
		}
		$keys  = array_values( array_filter( $switchable, function ( $s ) use ( $key ) { return 0 === strpos( $s, $key . '/' ); } ) );
		$total = count( $cat['sections'] );
		$on    = 0;
		foreach ( array_keys( $cat['sections'] ) as $sec_key ) {
			$on += keel_section_disabled( $key, $sec_key ) ? 0 : 1;
		}
		$state = $on >= $total ? 'true' : ( $on ? 'mixed' : 'false' );
		echo '<div class="st-area-sw st-a-' . esc_attr( $key ) . '">';
		echo wp_kses( '<span class="st-area-sw__ic">' . keel_icon( $cat['icon'], 17 ) . '</span>', keel_allowed_html() );
		/* translators: 1: on, 2: total */
		echo '<span><a href="' . esc_url( keel_admin_url( $key ) ) . '">' . esc_html( $cat['title'] ) . '</a><small>' . esc_html( sprintf( __( '%1$d of %2$d sections on', 'keel-speed-security' ), $on, $total ) ) . '</small><span class="st-area-sw__bar"><i style="width:' . (int) round( 100 * $on / max( 1, $total ) ) . '%"></i></span></span>';
		if ( $keys ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="st-inline-form">';
			echo '<input type="hidden" name="action" value="keel_section_switch"><input type="hidden" name="target" value="' . esc_attr( $key . '/*' ) . '"><input type="hidden" name="on" value="' . ( 'true' === $state ? '0' : '1' ) . '"><input type="hidden" name="_st_return" value="' . esc_attr( keel_admin_url() ) . '">';
			wp_nonce_field( 'keel_section_switch' );
			/* translators: %s: area */
			echo '<button type="submit" class="st-sw" role="switch" aria-checked="' . esc_attr( $state ) . '" aria-label="' . esc_attr( sprintf( __( 'Switch %s on or off', 'keel-speed-security' ), $cat['title'] ) ) . '"></button></form>';
		}
		echo '</div>';
	}
	echo '</div>';
}

function keel_widget_updates() {
	$counts  = function_exists( 'wp_get_update_data' ) ? wp_get_update_data()['counts'] : array();
	$summary = function_exists( 'keel_software_summary' ) ? keel_software_summary() : array( 'vulnerable' => 0 );
	$rows    = array(
		array( __( 'WordPress', 'keel-speed-security' ), ! empty( $counts['wordpress'] ) ? __( 'Update available', 'keel-speed-security' ) : __( 'Up to date', 'keel-speed-security' ), ! empty( $counts['wordpress'] ) ),
		array( __( 'Plugins', 'keel-speed-security' ), (int) ( $counts['plugins'] ?? 0 ) ? number_format_i18n( $counts['plugins'] ) . ' ' . __( 'to update', 'keel-speed-security' ) : __( 'Up to date', 'keel-speed-security' ), ! empty( $counts['plugins'] ) ),
		array( __( 'Themes', 'keel-speed-security' ), (int) ( $counts['themes'] ?? 0 ) ? number_format_i18n( $counts['themes'] ) . ' ' . __( 'to update', 'keel-speed-security' ) : __( 'Up to date', 'keel-speed-security' ), ! empty( $counts['themes'] ) ),
		array( __( 'Known vulnerabilities', 'keel-speed-security' ), $summary['vulnerable'] ? number_format_i18n( $summary['vulnerable'] ) : __( 'None found', 'keel-speed-security' ), $summary['vulnerable'] > 0, keel_admin_url( 'monitoring', 'software' ) ),
	);
	keel_dashboard_list( $rows );

	$plugins = get_site_transient( 'update_plugins' );
	if ( ! empty( $plugins->response ) && function_exists( 'get_plugins' ) ) {
		$all   = get_plugins();
		$names = array();
		foreach ( array_slice( (array) $plugins->response, 0, 4, true ) as $file => $info ) {
			$names[] = ( $all[ $file ]['Name'] ?? $file ) . ' → ' . ( $info->new_version ?? '' );
		}
		echo '<p class="st-widget__sub">' . esc_html( implode( ' · ', $names ) ) . '</p>';
	}
	if ( array_sum( array_map( 'intval', $counts ) ) ) {
		echo '<p><a class="st-btn st-btn--small" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Go to updates', 'keel-speed-security' ) . '</a></p>';
	}
}

function keel_widget_system() {
	global $wpdb;
	$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '?';
	keel_dashboard_list(
		array(
			array( __( 'Web server', 'keel-speed-security' ), mb_strimwidth( $server, 0, 32, '…' ) ),
			array( 'PHP', PHP_VERSION . ' · ' . ini_get( 'memory_limit' ), version_compare( PHP_VERSION, '8.1', '<' ) ),
			array( __( 'Database', 'keel-speed-security' ), $wpdb->db_server_info() ? mb_strimwidth( (string) $wpdb->db_server_info(), 0, 28, '…' ) : $wpdb->db_version() ),
			array( __( 'Max upload', 'keel-speed-security' ), size_format( wp_max_upload_size() ) ),
			array( __( 'HTTPS', 'keel-speed-security' ), is_ssl() ? __( 'Yes', 'keel-speed-security' ) : __( 'No', 'keel-speed-security' ), ! is_ssl() ),
			array( __( 'Environment', 'keel-speed-security' ), wp_get_environment_type() ),
		)
	);
}

function keel_widget_cache() {
	$host    = keel_host_cache();
	$pages   = keel_cache_stats( keel_cache_dir( 'page' ) );
	$rest    = keel_cache_stats( keel_cache_dir( 'rest' ) );
	$preload = (array) get_option( 'keel_preload_status', array() );
	$on      = __( 'On', 'keel-speed-security' );
	$off     = __( 'Off', 'keel-speed-security' );
	keel_dashboard_list(
		array(
			array( __( 'Page cache', 'keel-speed-security' ), keel_page_cache_active() ? sprintf( /* translators: 1: pages, 2: size */ __( '%1$s pages · %2$s', 'keel-speed-security' ), number_format_i18n( $pages['files'] ), size_format( $pages['bytes'] ) ?: '0 B' ) : ( $host ? $host : $off ), ! keel_page_cache_active() && ! $host, keel_admin_url( 'caching', 'page_cache' ) ),
			array( __( 'Background rebuild', 'keel-speed-security' ), ! empty( $preload['total'] ) ? (int) $preload['done'] . ' / ' . (int) $preload['total'] : '-' ),
			array( __( 'Browser cache', 'keel-speed-security' ), keel_setting( 'browser_cache_enabled' ) ? $on : $off, false, keel_admin_url( 'caching', 'browser_cache' ) ),
			array( __( 'Object cache', 'keel-speed-security' ), 'on' === get_option( 'keel_object_cache_status' ) ? 'Redis' : $off, false, keel_admin_url( 'caching', 'object_cache' ) ),
			array( __( 'REST API cache', 'keel-speed-security' ), keel_setting( 'rest_cache_enabled' ) ? number_format_i18n( $rest['files'] ) . ' ' . __( 'answers', 'keel-speed-security' ) : $off ),
		)
	);
	echo '<p class="st-widget__actions">';
	echo wp_kses( '<a class="st-btn st-btn--small" href="' . esc_url( keel_clear_all_url( keel_admin_url() ) ) . '">' . keel_icon( 'refresh', 14 ) . '<span>' . esc_html__( 'Clear all caches', 'keel-speed-security' ) . '</span></a>', keel_allowed_html() );
	echo '</p>';
}


function keel_widget_database() {
	$size  = keel_db_size();
	$items = keel_db_items();
	$junk  = array_sum( wp_list_pluck( $items, 'count' ) );
	keel_dashboard_meter(
		null,
		size_format( $size['size'] ) ?: '0 B',
		__( 'database size', 'keel-speed-security' ),
		array(
			/* translators: %s: count */
			array( $junk < 500, $junk ? sprintf( __( '%s leftover items to clean', 'keel-speed-security' ), number_format_i18n( $junk ) ) : __( 'Nothing to clean', 'keel-speed-security' ) ),
			/* translators: %s: size */
			array( $size['overhead'] < MB_IN_BYTES * 5, sprintf( __( '%s can be reclaimed by optimizing', 'keel-speed-security' ), size_format( $size['overhead'] ) ?: '0 B' ) ),
		)
	);
}

function keel_widget_missing() {
	global $wpdb;
	$post_types = keel_dashboard_post_types();
	$types      = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $types holds one %s per post type.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key IN ('_keel_seo_text', 'seo_text') AND m.meta_value <> '' WHERE p.post_status = 'publish' AND p.post_type IN ({$types}) AND m.meta_id IS NULL ORDER BY p.post_modified DESC LIMIT 6", array_merge( array( $wpdb->posts, $wpdb->postmeta ), $post_types ) ) );
	if ( ! $ids ) {
		keel_dashboard_empty( __( 'Every page has an SEO description.', 'keel-speed-security' ) );
		return;
	}
	echo '<ul class="st-rows">';
	foreach ( $ids as $id ) {
		$type = get_post_type_object( get_post_type( $id ) );
		echo '<li><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ?: __( '(no title)', 'keel-speed-security' ) ) . '</a><span class="st-muted">' . esc_html( $type ? $type->labels->singular_name : '' ) . '</span></li>';
	}
	echo '</ul>';
	echo '<p class="st-widget__actions"><a class="st-btn st-btn--small" href="' . esc_url( keel_admin_url( 'seo', 'bulk', array( 'bulk_only' => 'missing' ) ) ) . '">' . esc_html__( 'Fill them in, in bulk', 'keel-speed-security' ) . '</a></p>';
}

function keel_widget_notfound() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT path, hits, last_seen FROM %i ORDER BY hits DESC LIMIT 6', keel_table( '404' ) ) );
	if ( ! $rows ) {
		keel_dashboard_empty( keel_setting( 'log_404' ) ? __( 'No missing pages visited yet.', 'keel-speed-security' ) : __( 'The "page not found" log is off.', 'keel-speed-security' ) );
		return;
	}
	echo '<ul class="st-rows">';
	foreach ( $rows as $row ) {
		echo '<li><code title="' . esc_attr( $row->path ) . '">' . esc_html( mb_strimwidth( $row->path, 0, 44, '…' ) ) . '</code><span class="st-muted">' . esc_html( sprintf( /* translators: %s: hits */ _n( '%s visit', '%s visits', (int) $row->hits, 'keel-speed-security' ), number_format_i18n( $row->hits ) ) ) . '</span><a class="st-btn st-btn--small" href="' . esc_url( keel_admin_url( 'tools', 'redirects', array( 'from' => $row->path ) ) ) . '">' . esc_html__( 'Redirect', 'keel-speed-security' ) . '</a></li>';
	}
	echo '</ul>';
}

function keel_widget_redirects() {
	$redirects = keel_redirects();
	$hits      = array_sum( wp_list_pluck( $redirects, 'hits' ) );
	keel_dashboard_meter(
		null,
		number_format_i18n( count( $redirects ) ),
		__( 'redirects', 'keel-speed-security' ),
		array(
			/* translators: %s: count */
			array( true, sprintf( __( 'Used %s times in total', 'keel-speed-security' ), number_format_i18n( $hits ) ) ),
		)
	);
}


function keel_widget_ai() {
	$policies = keel_settings_fields()['ai_policy']['options'] ?? array();
	$blocked  = function_exists( 'keel_ai_blocked_bots' ) ? count( keel_ai_blocked_bots() ) : 0;
	keel_dashboard_meter(
		null,
		/* translators: %d: count */
		sprintf( _n( '%d blocked', '%d blocked', $blocked, 'keel-speed-security' ), $blocked ),
		(string) ( $policies[ keel_setting( 'ai_policy' ) ] ?? '' ),
		array(
			array( true, __( 'Rules written to robots.txt', 'keel-speed-security' ) ),
		)
	);
}

function keel_widget_actions() {
	$back    = keel_dashboard_return();
	$actions = array(
		array( 'keel_smtp_test', __( 'Send test email', 'keel-speed-security' ), 'mail', true ),
		array( 'keel_report_now', __( 'Send weekly report now', 'keel-speed-security' ), 'bell', true ),
	);
	echo '<div class="st-quick">';
	echo wp_kses( '<a class="st-btn st-btn--small" href="' . esc_url( keel_clear_all_url( keel_admin_url() ) ) . '">' . keel_icon( 'refresh', 14 ) . '<span>' . esc_html__( 'Clear all caches', 'keel-speed-security' ) . '</span></a>', keel_allowed_html() );
	foreach ( $actions as $action ) {
		if ( $action[3] ) {
			keel_admin_tool_button( $action[0], $action[1], 'small', $action[2], $back );
		}
	}
	echo '</div>';
}

function keel_widget_emails() {
	if ( ! keel_setting( 'email_log' ) ) {
		keel_dashboard_empty( __( 'The email log is off.', 'keel-speed-security' ) );
		return;
	}
	keel_admin_log_rows( 'email', keel_log_query( 'email', array( 'per_page' => 6 ) )['rows'], true );
}


function keel_widget_report() {
	$next = wp_next_scheduled( KEEL_REPORT_CRON );
	keel_dashboard_meter(
		null,
		keel_setting( 'report_enabled' ) && $next ? wp_date( 'D j M', $next ) : __( 'Off', 'keel-speed-security' ),
		keel_setting( 'report_enabled' ) ? __( 'next weekly summary', 'keel-speed-security' ) : __( 'weekly summary email', 'keel-speed-security' ),
		array( array( true, implode( ', ', array_slice( (array) keel_report_recipients(), 0, 2 ) ) ) )
	);
}

function keel_widget_maintenance() {
	$on = (bool) keel_setting( 'maintenance_enabled' );
	keel_dashboard_meter(
		$on ? 40 : 100,
		$on ? __( 'On', 'keel-speed-security' ) : __( 'Off', 'keel-speed-security' ),
		$on ? __( 'Visitors see the "back soon" page', 'keel-speed-security' ) : __( 'The site is open to everyone', 'keel-speed-security' ),
		array()
	);
}

function keel_widget_note() {
	$note = (string) get_user_meta( get_current_user_id(), KEEL_DASHBOARD_NOTE, true );
	echo '<textarea class="st-input st-note" rows="6" placeholder="' . esc_attr__( 'Ideas, to-dos, things to check before launch... Only you can see this.', 'keel-speed-security' ) . '" data-dashboard-note aria-label="' . esc_attr__( 'My notes', 'keel-speed-security' ) . '">' . esc_textarea( $note ) . '</textarea>';
	echo '<p class="st-widget__sub" data-note-status>' . esc_html__( 'Saved automatically.', 'keel-speed-security' ) . '</p>';
}
