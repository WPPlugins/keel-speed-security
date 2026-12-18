<?php
/**
 * Keel admin page.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Current category and section from the URL (validated).
 *
 * @return array { 0: category, 1: section or '' }.
 */
function keel_admin_current() {
	$schema   = keel_admin_schema();
	$category = isset( $_GET['cat'] ) ? sanitize_key( $_GET['cat'] ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$section  = isset( $_GET['section'] ) ? sanitize_key( $_GET['section'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( ! isset( $schema[ $category ] ) ) {
		$category = 'overview';
	}
	if ( $section && ! isset( $schema[ $category ]['sections'][ $section ] ) ) {
		$section = '';
	}
	// Categories with a single section open it directly.
	if ( ! $section && 1 === count( $schema[ $category ]['sections'] ) ) {
		$section = array_key_first( $schema[ $category ]['sections'] );
	}

	return array( $category, $section );
}

/**
 * Menu icon (data URI).
 *
 * @return string
 */
function keel_admin_menu_icon() {
	return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-3.5 8-10V5.5L12 2.5 4 5.5V12c0 6.5 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

/**
 * Categories and sections shown on this settings page.
 *
 * @return array
 */
function keel_admin_schema() {
	$schema = keel_settings_schema();
	return $schema; // Keel: no Network Admin page.
}

add_action(
	'admin_menu',
	function () {
		$icon = keel_admin_menu_icon();

		add_menu_page( __( 'Keel', 'keel-speed-security' ), __( 'Keel', 'keel-speed-security' ), 'manage_options', KEEL_ADMIN_SLUG, 'keel_admin_render', $icon, 81 );

		// One wp-admin submenu entry per category (simple mode: none, the page is all there is).
		foreach ( 'simple' === keel_ui_mode() ? array() : keel_settings_schema() as $key => $category ) {
			$slug = 'overview' === $key ? KEEL_ADMIN_SLUG : 'admin.php?page=' . KEEL_ADMIN_SLUG . '&cat=' . $key;
			add_submenu_page( KEEL_ADMIN_SLUG, $category['title'], $category['title'], 'manage_options', $slug, 'overview' === $key ? 'keel_admin_render' : '' );
		}
	}
);

/**
 * Light or dark look for the Keel screens, chosen per user (bottom-right switch).
 *
 * @return string Light | dark.
 */
function keel_ui_theme() {
	return 'light' === get_user_meta( get_current_user_id(), '_keel_ui_theme', true ) ? 'light' : 'dark';
}

/**
 * The Keel mark (a K made of a stem and two blades; the lower blade is the keel).
 *
 * @param int $size Pixels.
 * @return string
 */
function keel_brand_mark( $size = 32 ) {
	return sprintf(
		'<svg class="st-mark" width="%1$d" height="%1$d" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><rect x=".5" y=".5" width="39" height="39" rx="11" fill="#0f1726" stroke="#26324a"/><path d="M9 8h6v24H9z" fill="#eef2f8"/><path d="M17 20 27 8h6.5L23.5 20z" fill="#eef2f8"/><path d="M17.5 21h6.4L33 32h-6.6z" fill="#ff7a1a"/></svg>',
		(int) $size
	);
}

// The theme classes go on <body> so the first paint is already right (no flash).
add_filter(
	'admin_body_class',
	function ( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, KEEL_ADMIN_SLUG ) ) {
			$classes .= ' st-ui' . ( 'dark' === keel_ui_theme() ? ' st-dark' : '' );
		}
		return $classes;
	}
);

// Save the light/dark choice.
add_action(
	'wp_ajax_keel_ui_theme',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$theme = isset( $_POST['theme'] ) && 'light' === $_POST['theme'] ? 'light' : 'dark';
		update_user_meta( get_current_user_id(), '_keel_ui_theme', $theme );
		wp_send_json_success( array( 'theme' => $theme ) );
	}
);

// Highlight the right submenu entry.
add_filter(
	'submenu_file',
	function ( $submenu_file, $parent_file ) {
		if ( KEEL_ADMIN_SLUG === $parent_file && ! empty( $_GET['cat'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 'admin.php?page=' . KEEL_ADMIN_SLUG . '&cat=' . sanitize_key( $_GET['cat'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return $submenu_file;
	},
	10,
	2
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'toplevel_page_' . KEEL_ADMIN_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_script( 'keel-media', KEEL_URI . '/assets/admin/media.js', array( 'jquery' ), keel_asset_version( 'assets/admin/media.js' ), true );
		wp_enqueue_style( 'keel-seo-box', KEEL_URI . '/assets/admin/seo-box.css', array(), keel_asset_version( 'assets/admin/seo-box.css' ) );
		wp_enqueue_style( 'keel-admin', KEEL_URI . '/assets/admin/admin.css', array(), keel_asset_version( 'assets/admin/admin.css' ) );
		wp_enqueue_style( 'keel-admin-theme', KEEL_URI . '/assets/admin/theme.css', array( 'keel-admin' ), keel_asset_version( 'assets/admin/theme.css' ) );
		wp_enqueue_script( 'keel-admin', KEEL_URI . '/assets/admin/admin.js', array(), keel_asset_version( 'assets/admin/admin.js' ), true );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a script.
		if ( isset( $_GET['section'] ) && 'tour' === $_GET['section'] ) {
			wp_enqueue_script( 'keel-tour', KEEL_URI . '/assets/admin/tour.js', array( 'keel-admin' ), keel_asset_version( 'assets/admin/tour.js' ), true );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a script.
		if ( ( empty( $_GET['cat'] ) || 'overview' === $_GET['cat'] ) && ! is_network_admin() ) {
			wp_enqueue_script( 'keel-dashboard', KEEL_URI . '/assets/admin/dashboard.js', array( 'keel-admin' ), keel_asset_version( 'assets/admin/dashboard.js' ), true );
		}
		wp_localize_script(
			'keel-admin',
			'KeelAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'keel_admin' ),
				'theme' => keel_ui_theme(),
				'i18n'  => array(
					'confirmDelete' => __( 'Delete all kept original images? Old image URLs in your content will stop working. This cannot be undone.', 'keel-speed-security' ),
					'converted'     => __( 'converted', 'keel-speed-security' ),
					'skipped'       => __( 'skipped', 'keel-speed-security' ),
					'done'          => __( 'Finished.', 'keel-speed-security' ),
					'stopped'       => __( 'Stopped.', 'keel-speed-security' ),
					'error'         => __( 'Error:', 'keel-speed-security' ),
					'deleted'       => __( 'files deleted', 'keel-speed-security' ),
					'copied'        => __( 'Copied', 'keel-speed-security' ),
					'unsaved'       => __( 'You have unsaved changes.', 'keel-speed-security' ),
					'unsavedTitle'  => __( 'You have unsaved changes', 'keel-speed-security' ),
					'unsavedText'   => __( 'Save them before leaving this page, or discard them.', 'keel-speed-security' ),
					'stay'          => __( 'Stay', 'keel-speed-security' ),
					'discard'       => __( 'Discard changes', 'keel-speed-security' ),
					'saveChanges'   => __( 'Save changes', 'keel-speed-security' ),
					'noCountries'   => __( 'No countries selected.', 'keel-speed-security' ),
					'country'       => __( 'country', 'keel-speed-security' ),
					'countries'     => __( 'countries', 'keel-speed-security' ),
					'remove'        => __( 'Remove', 'keel-speed-security' ),
					'tourReset'     => __( 'Reset your choices to the suggestions for this kind of site?', 'keel-speed-security' ),
					'tourOn'        => __( 'switched on', 'keel-speed-security' ),
					'tourStart'     => __( 'Let\'s go', 'keel-speed-security' ),
					'tourNext'      => __( 'Next', 'keel-speed-security' ),
					'tourReview'    => __( 'Review', 'keel-speed-security' ),
					'tourMin'       => __( 'min left', 'keel-speed-security' ),
					'tourAlmost'    => __( 'almost done', 'keel-speed-security' ),
					'dashReset'     => __( 'Go back to the default overview? Your widget layout will be reset.', 'keel-speed-security' ),
					'dashSaving'    => __( 'Saving...', 'keel-speed-security' ),
					'dashSaved'     => __( 'Saved automatically.', 'keel-speed-security' ),
					'shareSending'  => __( 'Sending...', 'keel-speed-security' ),
					'loading'       => __( 'Loading...', 'keel-speed-security' ),
					'close'         => __( 'Close', 'keel-speed-security' ),
					'dupTitle'      => __( 'Pages with the same title', 'keel-speed-security' ),
					'dupDesc'       => __( 'Pages with the same description', 'keel-speed-security' ),
					'showMore'      => __( 'Show more', 'keel-speed-security' ),
					'newTab'        => __( 'Open in a new tab', 'keel-speed-security' ),
					'emptyFolder'   => __( 'Nothing here', 'keel-speed-security' ),
					'loadFailed'    => __( 'Could not load the folder.', 'keel-speed-security' ),
					'shareCrash'    => __( 'The server hit an error while building the report. Check the PHP error log (wp-content/debug.log).', 'keel-speed-security' ),
				),
			)
		);
	}
);

function keel_admin_guard( $action ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
	}
	check_admin_referer( $action );

	// Multisite: tools of network-wide sections.
	$tool = keel_admin_tools()[ $action ] ?? null;
	if ( ( keel_network_mode() || ( $tool && keel_is_network_section( $tool[0] . '/' . $tool[1] ) ) ) && ! current_user_can( 'manage_network_options' ) ) {
		wp_die( esc_html__( 'This is set for the whole network. Only a network administrator can change it, in Network Admin > Keel.', 'keel-speed-security' ) );
	}
}

/**
 * Tool actions: action => [ category, section, callback returning a notice key ].
 *
 * @return array
 */
function keel_admin_tools() {
	return apply_filters(
		'keel_admin_tools',
		array(
		'keel_clear_log'          => array( 'monitoring', 'security_log', function ( $post ) {
			keel_log_clear( 'security' );
			return 'log';
		} ),
		'keel_test_email'         => array( 'login', 'twofa', function ( $post ) {
			$user = wp_get_current_user();
			$sent = keel_mail(
				$user->user_email,
				/* translators: %s: site name */
				sprintf( __( 'Test email from %s', 'keel-speed-security' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				__( 'If you can read this, the site can send email and two-factor login codes will arrive.', 'keel-speed-security' )
			);
			return $sent ? 'mail_ok' : 'mail_fail';
		} ),
		'keel_unlock'             => array( 'firewall', 'blocked', function ( $post ) {
			$ip = isset( $post['ip'] ) ? sanitize_text_field( $post['ip'] ) : '';
			$scope = isset( $post['scope'] ) ? sanitize_key( $post['scope'] ) : '';
			keel_unlock_ip( filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '', $scope );
			return 'unlocked';
		} ),
		'keel_hub_bans_now'       => array( 'firewall', 'blocked', function ( $post ) {
			$result = keel_hub_bans_sync();
			keel_firewall_htaccess_sync( true );
			return is_wp_error( $result ) ? 'bans_sync_failed' : 'bans_synced';
		} ),
		'keel_list_remove'        => array( 'firewall', 'blocked', function ( $post ) {
			$list  = isset( $post['list'] ) ? sanitize_key( $post['list'] ) : '';
			$entry = isset( $post['entry'] ) ? trim( sanitize_text_field( $post['entry'] ) ) : '';
			if ( ! in_array( $list, array( 'ip_whitelist', 'ip_blacklist' ), true ) || '' === $entry ) {
				return 'list_removed';
			}
			$keep = array();
			foreach ( preg_split( '/\r\n|\r|\n/', (string) keel_setting_raw( $list ) ) as $line ) {
				$parts = explode( '#', $line, 2 );
				if ( trim( $parts[0] ) !== $entry ) {
					$keep[] = $line;
				}
			}
			keel_setting_update( $list, trim( implode( "\n", $keep ) ) );
			return 'list_removed';
		} ),
		'keel_whitelist_me'       => array( 'firewall', 'blocked', function ( $post ) {
			$ip = keel_client_ip();
			if ( keel_ip_is_public( $ip ) && ! keel_ip_in_list( $ip, 'ip_whitelist' ) ) {
				keel_setting_update( 'ip_whitelist', trim( trim( (string) keel_setting( 'ip_whitelist' ) ) . "\n" . $ip . '  # ' . wp_get_current_user()->user_login . ' ' . wp_date( 'Y-m-d' ) ) );
				keel_unlock_ip( $ip );
			}
			return 'whitelisted';
		} ),
		'keel_clear_activity'     => array( 'monitoring', 'activity', function ( $post ) {
			keel_log_clear( 'activity' );
			return 'activity_cleared';
		} ),
		'keel_report_now'         => array( 'monitoring', 'report', function ( $post ) {
			return keel_report_send( false ) ? 'report_sent' : 'mail_fail';
		} ),
		'keel_clear_all_caches'   => array( 'caching', '', function ( $post ) {
			$cleared = keel_clear_all_caches();
			return array( 'all_cleared', array( 'what' => rawurlencode( implode( ', ', $cleared ) ) ) );
		} ),
		'keel_cache_clear'        => array( 'caching', 'page_cache', function ( $post ) {
			keel_cache_purge_all();
			return 'cache_cleared';
		} ),
		'keel_backup_keep'        => array( 'tools', 'backups', function ( $post ) {
			$file = isset( $post['file'] ) ? sanitize_file_name( $post['file'] ) : '';
			$list = keel_backups();
			foreach ( $list as &$item ) {
				if ( $item['file'] === $file ) {
					$item['keep'] = empty( $item['keep'] ) ? 1 : 0;
				}
			}
			unset( $item );
			update_option( 'keel_backups', $list, false );
			return 'backup_keep';
		} ),
		'keel_tour_dismiss'       => array( 'overview', '', function ( $post ) {
			if ( ! get_option( 'keel_tour_done' ) ) {
				update_option( 'keel_tour_done', array( 'time' => time(), 'type' => 'dismissed' ), false );
			}
			return 'tour_dismissed';
		} ),
		'keel_section_switch'     => array( 'overview', '', function ( $post ) {
			$target = isset( $post['target'] ) ? sanitize_text_field( $post['target'] ) : '';
			$on     = ! empty( $post['on'] );
			$targets = array( $target );
			if ( '/*' === substr( $target, -2 ) ) { // A whole category.
				$prefix  = substr( $target, 0, -1 );
				$targets = array_filter( keel_switchable_sections(), function ( $key ) use ( $prefix ) { return 0 === strpos( $key, $prefix ); } );
			}
			$disabled = keel_disabled_sections();
			$disabled = $on ? array_diff( $disabled, $targets ) : array_merge( $disabled, $targets );
			keel_set_disabled_sections( $disabled );
			return $on ? 'section_on' : 'section_off';
		} ),
		'keel_page_cache_sync'    => array( 'caching', 'page_cache', function ( $post ) {
			return 'on' === keel_page_cache_sync() ? 'page_cache_on' : 'page_cache_checked';
		} ),
		'keel_browser_cache_apply' => array( 'caching', 'browser_cache', function ( $post ) {
			$result = keel_apply_browser_cache_rules();
			set_transient( 'keel_browser_cache_test', keel_test_browser_cache(), 10 * MINUTE_IN_SECONDS );
			return false === $result ? 'rules_error' : 'browser_cache_tested';
		} ),
		'keel_db_clean'           => array( 'speed', 'database', function ( $post ) {
			$item  = isset( $post['item'] ) ? sanitize_key( $post['item'] ) : '';
			$items = 'all' === $item ? array_keys( keel_db_items() ) : array( $item );
			$items = array_diff( $items, 'all' === $item ? array( 'trash_posts' ) : array() );
			$count = 0;
			foreach ( $items as $one ) {
				if ( isset( keel_db_items()[ $one ] ) ) {
					$count += keel_db_clean( $one );
				}
			}
			return array( 'db_cleaned', array( 'n' => $count ) );
		} ),
		'keel_db_optimize'        => array( 'speed', 'database', function ( $post ) {
			global $wpdb;
			$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $tables as $table ) {
				$wpdb->query( 'OPTIMIZE TABLE `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
			}
			return 'db_optimized';
		} ),
		'keel_smtp_test'          => array( 'tools', 'email', function ( $post ) {
			$result = keel_smtp_test( wp_get_current_user()->user_email );
			if ( ! $result['ok'] ) {
				set_transient( 'keel_smtp_error', $result['error'], 10 * MINUTE_IN_SECONDS );
			}
			return $result['ok'] ? 'mail_ok' : 'smtp_fail';
		} ),
		'keel_email_log_clear'    => array( 'tools', 'email', function ( $post ) {
			keel_log_clear( 'email' );
			return 'log';
		} ),
		'keel_simple_toggle'      => array( 'overview', '', function ( $post ) {
			$card = isset( $post['card'] ) ? sanitize_key( $post['card'] ) : '';
			$on   = ! empty( $post['on'] );
			$cards = keel_simple_cards();
			if ( ! keel_simple_switch( $card, $on ) ) {
				return 'not_allowed';
			}
			return array( $on ? 'simple_on' : 'simple_off', array( 'msg' => rawurlencode( $cards[ $card ]['title'] ) ) );
		} ),
		'keel_scan_now'           => array( 'monitoring', 'scan', function ( $post ) {
			keel_threat_scan();
			return 'scan_done';
		} ),
		'keel_user_unlock'        => array( 'firewall', 'blocked', function ( $post ) {
			$id = isset( $post['user'] ) ? absint( $post['user'] ) : 0;
			delete_user_meta( $id, '_keel_account_locked' );
			keel_user_unlock( $id );
			return 'user_unlocked';
		} ),
		// Security health: switch on one setting. Only these two, and only on.
		'keel_health_on'          => array( 'hardening', 'health', function ( $post ) {
			$key = isset( $post['key'] ) ? sanitize_key( $post['key'] ) : '';
			if ( ! in_array( $key, array( 'disable_file_edit', 'limit_login_enabled' ), true ) || ( keel_is_network_key( $key ) && ! current_user_can( 'manage_network_options' ) ) ) {
				wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ), 403 );
			}
			keel_setting_update( $key, 1 );
			return 'health_on';
		} ),
		'keel_badge_save'         => array( 'tools', 'badge', function ( $post ) {
			$on     = ! empty( $post['badge_on'] );
			$values = array(
				'badge_on'   => $on ? 1 : 0,
				'badge_partner' => empty( $post['badge_partner'] ) ? 0 : 1,
			);
			if ( isset( $post['badge_code'] ) ) { // Not there when the account is connected with the key.
				$values['badge_code'] = sanitize_text_field( (string) $post['badge_code'] );
			}
			$place = sanitize_key( (string) ( $post['badge_place'] ?? '' ) );
			if ( isset( keel_settings_fields()['badge_place']['options'][ $place ] ) ) {
				$values['badge_place'] = $place;
			}
			keel_settings_apply( $values );
			if ( $on && keel_section_disabled( 'tools', 'badge' ) ) {
				keel_set_disabled_sections( array_diff( keel_disabled_sections(), array( 'tools/badge' ) ) );
			}
			return $on ? 'badge_on' : 'badge_off';
		} ),
		'keel_health_names'       => array( 'hardening', 'health', function ( $post ) {
			list( $saved, $error ) = keel_health_save_names( isset( $post['names'] ) && is_array( $post['names'] ) ? $post['names'] : array() );
			return $error ? array( 'tool_failed', array( 'msg' => rawurlencode( $error ) ) ) : array( 'health_names', array( 'n' => $saved ) );
		} ),
		'keel_tool_user_id'       => array( 'hardening', 'tools', function ( $post ) {
			$result = keel_tool_change_user_id();
			return is_wp_error( $result ) ? array( 'tool_failed', array( 'msg' => rawurlencode( $result->get_error_message() ) ) ) : array( 'tool_user_id', array( 'n' => $result ) );
		} ),
		'keel_tool_db_prefix'     => array( 'hardening', 'tools', function ( $post ) {
			$result = keel_tool_change_db_prefix();
			return is_wp_error( $result ) ? array( 'tool_failed', array( 'msg' => rawurlencode( $result->get_error_message() ) ) ) : array( 'tool_prefix', array( 'msg' => rawurlencode( $result ) ) );
		} ),
		'keel_tool_salts'         => array( 'hardening', 'tools', function ( $post ) {
			$result = keel_tool_change_salts();
			return is_wp_error( $result ) ? array( 'tool_failed', array( 'msg' => rawurlencode( $result->get_error_message() ) ) ) : 'tool_salts';
		} ),
		'keel_backup_now'         => array( 'tools', 'backups', function ( $post ) {
			$kind = 'db';
			if ( get_transient( 'keel_backup_running' ) ) {
				return 'backup_busy';
			}
			set_transient( 'keel_backup_running', $kind, 10 * MINUTE_IN_SECONDS );
			wp_schedule_single_event( time(), 'keel_backup_now', array( $kind ) );
			spawn_cron();
			return 'backup_started';
		} ),
		'keel_backup_email'       => array( 'tools', 'backups', function ( $post ) {
			$file   = isset( $post['file'] ) ? keel_backup_clean_name( $post['file'] ) : '';
			$result = keel_backup_email( $file );
			if ( is_wp_error( $result ) ) {
				return array( 'backup_email_failed', array( 'msg' => rawurlencode( $result->get_error_message() ) ) );
			}
			return 'link' === $result ? 'backup_emailed_link' : 'backup_emailed';
		} ),
		'keel_backup_delete'      => array( 'tools', 'backups', function ( $post ) {
			$file = isset( $post['file'] ) ? keel_backup_clean_name( $post['file'] ) : '';
			$list = keel_backups();
			foreach ( $list as $i => $item ) {
				if ( $item['file'] === $file ) {
					keel_backup_delete_file( $item );
					unset( $list[ $i ] );
				}
			}
			update_option( 'keel_backups', array_values( $list ), false );
			return 'backup_deleted';
		} ),
		'keel_simple_settings'    => array( 'overview', '', function ( $post ) {
			$card  = isset( $post['card'] ) ? sanitize_key( $post['card'] ) : '';
			$cards = keel_simple_cards();
			if ( ! isset( $cards[ $card ] ) ) {
				return 'not_allowed';
			}
			$given  = isset( $post[ KEEL_SETTINGS_OPTION ] ) && is_array( $post[ KEEL_SETTINGS_OPTION ] ) ? $post[ KEEL_SETTINGS_OPTION ] : array();
			$fields = keel_settings_fields();
			$values = array();
			foreach ( (array) ( $cards[ $card ]['fields'] ?? array() ) as $key ) {
				if ( ! isset( $fields[ $key ] ) || keel_network_locked( $fields[ $key ]['section'] ) ) {
					continue;
				}
				$type = $fields[ $key ]['type'];
				if ( 'toggle' === $type ) {
					$values[ $key ] = empty( $given[ $key ] ) ? 0 : 1; // Unticked boxes are not posted.
				} elseif ( in_array( $type, array( 'choices', 'roles' ), true ) ) {
					$values[ $key ] = isset( $given[ $key ] ) ? (array) $given[ $key ] : array();
				} elseif ( isset( $given[ $key ] ) ) {
					$values[ $key ] = $given[ $key ];
				}
			}
			if ( $values ) {
				keel_settings_apply( $values );
				if ( function_exists( 'keel_activity' ) ) {
					/* translators: %s: card */
					keel_activity( sprintf( __( 'Simple view: %s settings changed', 'keel-speed-security' ), $cards[ $card ]['title'] ), implode( ', ', array_keys( $values ) ), 'settings' );
				}
			}
			return array( 'simple_saved', array( 'msg' => rawurlencode( $cards[ $card ]['title'] ) ) );
		} ),
		'keel_notice_accept'      => array( 'overview', '', function ( $post ) {
			if ( empty( $post['accept'] ) ) {
				return 'notice_needed';
			}
			keel_notice_accept();
			return 'notice_ok';
		} ),
		'keel_hub_join'           => array( 'overview', '', function ( $post ) {
			if ( ! empty( $post['on'] ) ) {
				keel_hub_join();
				return 'hub_joined';
			}
			keel_hub_leave();
			return 'hub_left';
		} ),
		'keel_hub_send_now'       => array( 'setup', 'hub', function ( $post ) {
			$result = keel_telemetry_send();
			return is_wp_error( $result ) ? array( 'hub_send_failed', array( 'msg' => rawurlencode( keel_telemetry_status_text() ) ) ) : 'hub_sent';
		} ),
		'keel_hub_reset'          => array( 'setup', 'hub', function ( $post ) {
			keel_hub_reset_connection( keel_hub_url(), true );
			if ( function_exists( 'keel_activity' ) ) {
				keel_activity( __( 'Started a new hub connection', 'keel-speed-security' ), '', 'settings' );
			}
			return 'hub_reset';
		} ),
		'keel_ui_mode'            => array( 'overview', '', function ( $post ) {
			$mode = isset( $post['mode'] ) && 'simple' === $post['mode'] ? 'simple' : 'full';
			update_user_meta( get_current_user_id(), '_keel_ui_mode', $mode );
			return 'simple' === $mode ? '' : 'mode_full'; // The simple page speaks for itself.
		} ),
		'keel_simple_email'       => array( 'setup', 'notifications', function ( $post ) {
			$email = isset( $post['notify_email'] ) ? sanitize_email( $post['notify_email'] ) : '';
			if ( ! is_email( $email ) ) {
				return 'email_invalid';
			}
			keel_setting_update( 'notify_email', $email );
			return 'email_saved';
		} ),
		'keel_network_reports'    => array( 'overview', 'sites', function ( $post ) {
			if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
				return 'not_allowed';
			}
			$n = 0;
			foreach ( get_sites( array( 'number' => 500, 'fields' => 'ids', 'deleted' => 0, 'archived' => 0 ) ) as $blog ) {
				switch_to_blog( (int) $blog );
				if ( keel_telemetry_state()['enabled'] ) {
					keel_telemetry_queue_report();
					++$n;
				}
				restore_current_blog();
			}
			return array( 'network_reports', array( 'n' => $n ) );
		} ),
		)
	);
}

foreach ( array_keys( keel_admin_tools() ) as $keel_action ) {
	add_action(
		'admin_post_' . $keel_action,
		function () use ( $keel_action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
			}
			check_admin_referer( $keel_action );
			keel_admin_guard( $keel_action );
			$tool   = keel_admin_tools()[ $keel_action ];
			$result = call_user_func( $tool[2], wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each tool sanitizes the fields it reads.
			$args   = is_array( $result ) ? array_merge( array( 'notice' => $result[0] ), $result[1] ) : array( 'notice' => $result );

			// Buttons outside this page (toolbar, dashboard) send people back where they were.
			$back = isset( $_REQUEST['_st_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_REQUEST['_st_return'] ) ), '' ) : '';
			if ( $back ) {
				$on_settings = false !== strpos( $back, 'page=' . KEEL_ADMIN_SLUG );
				wp_safe_redirect( add_query_arg( $on_settings ? $args : array( 'keel_notice' => $args['notice'] ), remove_query_arg( array( 'notice', 'keel_notice', 'what', 'n' ), $back ) ) );
				exit;
			}

			wp_safe_redirect( keel_admin_url( $tool[0], $tool[1], $args ) );
			exit;
		}
	);
}
unset( $keel_action );

/**
 * Notice texts: key => [ state, message ].
 *
 * @return array
 */
function keel_admin_notices() {
	return apply_filters(
		'keel_admin_notices',
		array(
		'simple_on'        => array( 'ok', __( '%m is on. It sets itself up automatically.', 'keel-speed-security' ) ),
		'simple_saved'     => array( 'ok', __( '%m: settings saved.', 'keel-speed-security' ) ),
		'scan_done'        => array( 'ok', __( 'Scan finished.', 'keel-speed-security' ) ),
		'health_on'        => array( 'ok', __( 'Done. This is fixed now.', 'keel-speed-security' ) ),
		'badge_on'         => array( 'ok', __( 'Saved. The Keel badge is on. Thank you for your support!', 'keel-speed-security' ) ),
		'badge_off'        => array( 'ok', __( 'Saved. The Keel badge is off.', 'keel-speed-security' ) ),
		'health_names'     => array( 'ok', /* translators: %s: count */ __( '%s public name(s) changed. Login names stay the same.', 'keel-speed-security' ) ),
		'user_unlocked'    => array( 'ok', __( 'Account unlocked.', 'keel-speed-security' ) ),
		'tool_failed'      => array( 'bad', '%m' ),
		'tool_user_id'     => array( 'ok', /* translators: %s: value */ __( 'User ID 1 now has the ID %s. A database backup was made first.', 'keel-speed-security' ) ),
		'tool_prefix'      => array( 'ok', __( 'The database prefix is now %m. A database backup was made first.', 'keel-speed-security' ) ),
		'tool_salts'       => array( 'ok', __( 'The salts were changed. Everyone has to log in again; 2FA backup codes must be made again.', 'keel-speed-security' ) ),
		'users_done'       => array( 'ok', /* translators: %s: value */ __( 'Done for %s account(s); %r skipped (your own account, or not possible).', 'keel-speed-security' ) ),
		'passwords_forced' => array( 'ok', /* translators: %s: value */ __( '%s administrator(s) must choose a new password at their next visit.', 'keel-speed-security' ) ),
		'links_started'    => array( 'ok', __( 'Link check started. It runs in the background, a batch every few minutes; come back later.', 'keel-speed-security' ) ),
		'backup_started'   => array( 'ok', __( 'Backup started in the background. Reload this page in a minute or two.', 'keel-speed-security' ) ),
		'backup_busy'      => array( 'warn', __( 'A backup is already running.', 'keel-speed-security' ) ),
		'backup_restored'  => array( 'ok', __( 'Restored. A backup of what was there just before was saved too.', 'keel-speed-security' ) ),
		'backup_cancelled' => array( 'ok', __( 'Backup stopped. What it had made so far was removed.', 'keel-speed-security' ) ),
		'keel_remote_ok'   => array( 'ok', __( '%m works: a test file was uploaded and removed.', 'keel-speed-security' ) ),
		'keel_remote_failed' => array( 'bad', '%m' ),
		'keel_remote_connected' => array( 'ok', __( '%m is connected. Backups are sent there from now on.', 'keel-speed-security' ) ),
		'keel_remote_disconnected' => array( 'ok', __( 'Disconnected. Copies already sent stay where they are.', 'keel-speed-security' ) ),
		'keel_remote_setup' => array( 'bad', __( 'Fill in the app\'s ID and secret below and save first.', 'keel-speed-security' ) ),
		'installer_ready'  => array( 'ok', __( 'Installer ready: download it from the "Move to another server" card below. Its key is shown there for 30 minutes.', 'keel-speed-security' ) ),
		'replace_invalid'  => array( 'bad', __( 'Fill in both: the text to find (at least 4 characters) and what to put instead.', 'keel-speed-security' ) ),
		'replace_failed'   => array( 'bad', '%m' ),
		'replace_done'     => array( 'ok', '%m' ),
		'backup_restore_failed' => array( 'bad', '%m' ),
		'backup_deleted'   => array( 'ok', __( 'Backup deleted.', 'keel-speed-security' ) ),
		's3_ok'            => array( 'ok', __( 'Cloud storage works: a test file was uploaded and removed.', 'keel-speed-security' ) ),
		's3_failed'        => array( 'bad', __( 'Cloud storage refused the upload: %m', 'keel-speed-security' ) ),
		'mail_resent'      => array( 'ok', __( 'Email sent again.', 'keel-speed-security' ) ),
		'mail_resend_failed' => array( 'bad', __( 'Could not send it again: %m', 'keel-speed-security' ) ),
		'notice_ok'        => array( 'ok', __( 'Thank you. The notice is accepted.', 'keel-speed-security' ) ),
		'notice_needed'    => array( 'bad', __( 'Tick the box to confirm you have read the notice.', 'keel-speed-security' ) ),
		'hub_joined'       => array( 'ok', __( 'Welcome to the Hub! A first full report is on its way, and shared bans start within minutes.', 'keel-speed-security' ) ),
		'hub_left'         => array( 'ok', function_exists( 'keel_telemetry_basic_on' ) && ! keel_telemetry_basic_on() ? __( 'This site left the Hub. Nothing is sent any more.', 'keel-speed-security' ) : __( 'This site left the Hub. Only basic details (address, versions) are still sent once a day.', 'keel-speed-security' ) ),
		'hub_sent'         => array( 'ok', __( 'Report sent to the hub.', 'keel-speed-security' ) ),
		'hub_send_failed'  => array( 'bad', '%m' ),
		'hub_reset'        => array( 'ok', __( 'New connection started: a fresh report is on its way and the hub lists this site as a new one.', 'keel-speed-security' ) ),
		'simple_off'       => array( 'ok', __( '%m is off. Its settings are kept for when you switch it back on.', 'keel-speed-security' ) ),
		'email_saved'      => array( 'ok', __( 'Saved. Alerts and reports now go to this address.', 'keel-speed-security' ) ),
		'email_invalid'    => array( 'bad', __( 'That is not a valid email address.', 'keel-speed-security' ) ),
		'mode_full'        => array( 'ok', __( 'Simple mode is off: every setting is shown.', 'keel-speed-security' ) ),
		'network_reports'  => array( 'ok', /* translators: %s: value */ __( 'Reports queued for %s site(s): each sends at the end of its next page view.', 'keel-speed-security' ) ),
		'not_allowed'      => array( 'bad', __( 'Only a network administrator can do that.', 'keel-speed-security' ) ),
		'sitemap'          => array( 'ok', __( 'Sitemap regenerated.', 'keel-speed-security' ) ),
		'log'              => array( 'ok', __( 'Security log cleared.', 'keel-speed-security' ) ),
		'unlocked'         => array( 'ok', __( 'Unblocked.', 'keel-speed-security' ) ),
		'list_removed'     => array( 'ok', __( 'Removed from the list.', 'keel-speed-security' ) ),
		'bans_synced'      => array( 'ok', __( 'Bans synced with the hub.', 'keel-speed-security' ) ),
		'bans_sync_failed' => array( 'bad', __( 'The hub could not be reached; the reason is shown under "Shared with your sites".', 'keel-speed-security' ) ),
		'whitelisted'      => array( 'ok', __( 'Your IP was added to "Always allow".', 'keel-speed-security' ) ),
		'mail_ok'          => array( 'ok', sprintf( /* translators: %s: email */ __( 'Test email sent to %s. Check the inbox and the spam folder.', 'keel-speed-security' ), wp_get_current_user()->user_email ) ),
		'mail_fail'        => array( 'bad', __( 'WordPress could not send the email. Set up SMTP (for example with an SMTP plugin) before turning on two-factor login.', 'keel-speed-security' ) ),
		'lists_ok'         => array( 'ok', __( 'Blocklists updated.', 'keel-speed-security' ) ),
		'lists_partial'    => array( 'warn', __( 'Some blocklists could not be downloaded; they retry tomorrow.', 'keel-speed-security' ) ),
		'geo_done'         => array( 'ok', __( 'Country database updated.', 'keel-speed-security' ) ),
		'geo_error'        => array( 'bad', __( 'The country database could not be downloaded. It retries automatically.', 'keel-speed-security' ) ),
		'rules_done'       => array( 'ok', __( 'Server rules written.', 'keel-speed-security' ) ),
		'rules_error'      => array( 'bad', __( 'A .htaccess file could not be written. Check its permissions, or add the rules manually.', 'keel-speed-security' ) ),
		'rules_tested'     => array( 'ok', __( 'Server rules tested, results below.', 'keel-speed-security' ) ),
		'scan_done'        => array( 'ok', __( 'File check finished.', 'keel-speed-security' ) ),
		'empty_deleted'    => array( 'ok', __( 'Empty PHP files deleted from uploads.', 'keel-speed-security' ) ),
		'ignored'          => array( 'ok', __( 'Added to the skip list. It will not be reported again.', 'keel-speed-security' ) ),
		'empty_none'       => array( 'warn', __( 'No empty PHP files could be deleted (already gone, changed since the scan, or not writable).', 'keel-speed-security' ) ),
		'scan_error'       => array( 'warn', __( 'File check finished, but the official checksums could not be downloaded.', 'keel-speed-security' ) ),
		'wpscan_done'      => array( 'ok', __( 'Vulnerability check finished (up to 20 items per run).', 'keel-speed-security' ) ),
		'wpscan_error'     => array( 'bad', __( 'The vulnerability check failed. Check the WPScan token.', 'keel-speed-security' ) ),
		'activity_cleared' => array( 'ok', __( 'Activity log cleared.', 'keel-speed-security' ) ),
		'report_sent'      => array( 'ok', __( 'Test report sent.', 'keel-speed-security' ) ),
		'cache_cleared'        => array( 'ok', __( 'Cache cleared.', 'keel-speed-security' ) ),
		'preload_started'      => array( 'ok', __( 'Rebuilding the cache in the background. Progress is shown below.', 'keel-speed-security' ) ),
		'all_cleared'          => array( 'ok', '%w' ),
		'page_cache_on'        => array( 'ok', __( 'Page cache installed and running.', 'keel-speed-security' ) ),
		'page_cache_checked'   => array( 'warn', __( 'The page cache could not be installed. See the status below.', 'keel-speed-security' ) ),
		'browser_cache_tested' => array( 'ok', __( 'Rules written and tested. Results below.', 'keel-speed-security' ) ),
		'object_cache_on'      => array( 'ok', __( 'Redis object cache installed and connected.', 'keel-speed-security' ) ),
		'object_cache_checked' => array( 'warn', __( 'The object cache could not be turned on. See the status below.', 'keel-speed-security' ) ),
		'object_cache_flushed' => array( 'ok', __( 'Object cache emptied.', 'keel-speed-security' ) ),
		/* translators: %s: number */
		'db_cleaned'           => array( 'ok', __( 'Database cleaned: %s items removed.', 'keel-speed-security' ) ),
		'db_optimized'         => array( 'ok', __( 'Database tables optimized.', 'keel-speed-security' ) ),
		'smtp_fail'            => array( 'bad', __( 'The test email could not be sent. The error is shown below.', 'keel-speed-security' ) ),
		'google_connected'     => array( 'ok', __( 'Connected to Google. Send a test email to check it.', 'keel-speed-security' ) ),
		'google_selected'      => array( 'ok', __( 'Google selected. Follow the steps below once, then click "Connect with Google".', 'keel-speed-security' ) ),
		/* translators: %s: number */
		'tour_done'            => array( 'ok', __( 'All set! %s sections are on. Switched-off sections stay in the menu, greyed out, whenever you need them.', 'keel-speed-security' ) ),
		'section_on'           => array( 'ok', __( 'Section switched on. Its saved settings are working again.', 'keel-speed-security' ) ),
		'section_off'          => array( 'ok', __( 'Section switched off. Nothing in it runs; its settings are kept for later.', 'keel-speed-security' ) ),
		'software_updated'     => array( 'ok', __( 'Updated. A backup was made first when "Back up before every update" is on.', 'keel-speed-security' ) ),
		'software_deleted'     => array( 'ok', __( 'Deleted. Its files were removed from the server.', 'keel-speed-security' ) ),
		'software_failed'      => array( 'bad', __( 'That did not work. The reason is shown above the list.', 'keel-speed-security' ) ),
		'backup_keep'          => array( 'ok', __( 'Saved. Backups marked "Kept" are never removed automatically.', 'keel-speed-security' ) ),
		'backup_emailed'       => array( 'ok', __( 'Backup emailed with the file attached.', 'keel-speed-security' ) ),
		'backup_emailed_link'  => array( 'ok', __( 'Backup emailed as a download link (too big to attach). The link works for 30 days and the backup is kept until then.', 'keel-speed-security' ) ),
		'backup_email_failed'  => array( 'bad', '%m' ),
		'tour_dismissed'       => array( 'ok', __( 'Got it. The tour stays available in Setup.', 'keel-speed-security' ) ),
		'google_disconnected'  => array( 'ok', __( 'Disconnected from Google and the permission was revoked.', 'keel-speed-security' ) ),
		'google_error'         => array( 'bad', '%m' ),
		'redirect_saved'       => array( 'ok', __( 'Redirect saved.', 'keel-speed-security' ) ),
		'redirect_deleted'     => array( 'ok', __( 'Redirect deleted.', 'keel-speed-security' ) ),
		'redirect_error'       => array( 'bad', '%m' ),
		'404_cleared'          => array( 'ok', __( '"Page not found" log cleared.', 'keel-speed-security' ) ),
		'404_deleted'          => array( 'ok', __( 'Address removed from the "Page not found" log.', 'keel-speed-security' ) ),
		'schema_saved'         => array( 'ok', __( 'Schema settings saved.', 'keel-speed-security' ) ),
		'schema_json_bad'      => array( 'warn', __( 'Saved, but the extra JSON-LD is not valid, so it is not printed. See below.', 'keel-speed-security' ) ),
		/* translators: %s: number */
		'preset_applied'       => array( 'ok', __( 'Preset applied: %s settings changed.', 'keel-speed-security' ) ),
		'wizard_done'          => array( 'ok', __( 'Setup complete. The site is configured; everything can still be changed in each section.', 'keel-speed-security' ) ),
		/* translators: 1: settings, %r: redirects */
		'import_done'          => array( 'ok', __( 'Import complete: %s settings and %r redirects loaded.', 'keel-speed-security' ) ),
		/* translators: %s: number */
		'bulk_saved'           => array( 'ok', __( 'Saved: %s fields changed.', 'keel-speed-security' ) ),
		/* translators: %s: number */
		'indexnow_sent'        => array( 'ok', __( '%s addresses sent to IndexNow.', 'keel-speed-security' ) ),
		'indexnow_failed'      => array( 'bad', __( 'IndexNow did not accept the submission. Check that the key file opens, then try again.', 'keel-speed-security' ) ),
		'import_error'         => array( 'bad', __( 'That file could not be imported. Use a .json file exported by Keel (max 1 MB).', 'keel-speed-security' ) ),
		)
	);
}

/**
 * Status pill.
 *
 * @param string $state Ok | warn | bad | off | info.
 * @param string $text Label.
 * @return string
 */
function keel_admin_pill( $state, $text ) {
	return '<span class="st-pill st-pill--' . esc_attr( $state ) . '">' . esc_html( $text ) . '</span>';
}

/**
 * A button that posts to a tool action.
 *
 * @param string $action Action.
 * @param string $label Label.
 * @param string $style Primary | default | danger | small.
 * @param string $icon Icon name.
 * @param array  $fields Extra hidden fields.
 */
function keel_admin_tool_button( $action, $label, $style = '', $icon = '', $fields = array(), $confirm = '' ) {
	$classes = 'st-btn' . ( $style ? ' st-btn--' . implode( ' st-btn--', explode( ' ', $style ) ) : '' );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-inline-form"<?php echo $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : ''; ?>>
		<?php if ( keel_network_mode() ) : ?>
			<input type="hidden" name="_keel_network" value="1">
		<?php endif; ?>
		<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
		<?php foreach ( $fields as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php endforeach; ?>
		<?php wp_nonce_field( $action ); ?>
		<button type="submit" class="<?php echo esc_attr( $classes ); ?>"><?php echo wp_kses( $icon ? keel_icon( $icon, 16 ) : '', keel_allowed_html() ); ?><span><?php echo esc_html( $label ); ?></span></button>
	</form>
	<?php
}

/**
 * Checklist: rows of { label, ok, help, warn?, link?
 *
 * @param array[] $checks Checks.
 */
function keel_admin_checks( $checks ) {
	$todo = array_values( array_filter( $checks, function ( $check ) { return ! $check['ok']; } ) );
	$done = array_values( array_filter( $checks, function ( $check ) { return (bool) $check['ok']; } ) );
	// Required fixes before optional ones.
	usort( $todo, function ( $a, $b ) { return (int) ! empty( $a['warn'] ) <=> (int) ! empty( $b['warn'] ); } );
	if ( $todo ) {
		/* translators: %d: count */
		echo $done ? '<h4 class="st-checks__title">' . esc_html( sprintf( __( 'To improve (%d)', 'keel-speed-security' ), count( $todo ) ) ) . '</h4>' : '';
		keel_admin_check_list( $todo, 'st-checks st-checks--todo' );
	}
	if ( $done ) {
		/* translators: %d: count */
		echo $todo ? '<h4 class="st-checks__title">' . esc_html( sprintf( __( 'In place (%d)', 'keel-speed-security' ), count( $done ) ) ) . '</h4>' : '';
		keel_admin_check_list( $done, 'st-checks st-checks--done' );
	}
}

/**
 * One list of checks.
 *
 * @param array  $checks Checks.
 * @param string $class CSS classes.
 */
function keel_admin_check_list( $checks, $class ) {
	echo '<ul class="' . esc_attr( $class ) . '">';
	foreach ( $checks as $check ) {
		$state = $check['ok'] ? 'ok' : ( ! empty( $check['warn'] ) ? 'warn' : 'bad' );
		echo '<li class="st-check st-check--' . esc_attr( $state ) . '">';
		echo wp_kses( '<span class="st-check__icon" aria-hidden="true">' . keel_icon( 'ok' === $state ? 'check-circle' : 'alert', 17 ) . '</span>', keel_allowed_html() );
		echo '<span class="st-check__body"><strong>' . esc_html( ! $check['ok'] && isset( $check['todo'] ) ? $check['todo'] : $check['label'] ) . '</strong>';
		if ( ! $check['ok'] && ! empty( $check['help'] ) ) {
			echo '<span class="st-check__help">' . esc_html( $check['help'] ) . '</span>';
		}
		echo '</span>';
		$can_turn_on = ! empty( $check['on'] ) && ( ! keel_is_network_key( $check['on'] ) || current_user_can( 'manage_network_options' ) );
		if ( ! $check['ok'] && ! empty( $check['popup'] ) ) {
			echo wp_kses( '<button type="button" class="st-check__link" aria-haspopup="dialog" data-mp-dialog="' . esc_attr( $check['popup'] ) . '">' . esc_html__( 'Fix', 'keel-speed-security' ) . keel_icon( 'chevron', 14 ) . '</button>', keel_allowed_html() );
		} elseif ( ! $check['ok'] && $can_turn_on ) {
			keel_admin_tool_button( 'keel_health_on', $check['button'] ?? __( 'Turn on', 'keel-speed-security' ), 'small primary', 'check-circle', array( 'key' => $check['on'], '_st_return' => keel_admin_url( 'hardening', 'health' ) ) );
		} elseif ( ! $check['ok'] && ! empty( $check['link'] ) ) {
			echo wp_kses( '<a class="st-check__link" href="' . esc_url( $check['link'] ) . '">' . esc_html__( 'Fix', 'keel-speed-security' ) . keel_icon( 'chevron', 14 ) . '</a>', keel_allowed_html() );
		}
		echo '</li>';
	}
	echo '</ul>';
}

/**
 * Open / close a panel card.
 *
 * @param string $title Title.
 * @param string $icon Icon.
 * @param string $text Subtitle.
 * @param string $actions HTML for the header actions (already escaped).
 */
function keel_admin_card_open( $title, $icon = '', $text = '', $actions = '' ) {
	echo '<section class="st-card">';
	echo '<header class="st-card__header">';
	if ( $icon ) {
		echo wp_kses( '<span class="st-card__icon">' . keel_icon( $icon, 18 ) . '</span>', keel_allowed_html() );
	}
	echo '<div class="st-card__titles"><h3>' . esc_html( $title ) . '</h3>';
	if ( $text ) {
		echo '<p>' . esc_html( $text ) . '</p>';
	}
	echo '</div>';
	if ( $actions ) {
		echo wp_kses( '<div class="st-card__actions">' . $actions . '</div>', keel_allowed_html() );
	}
	echo '</header>';
}

function keel_admin_card_close() {
	echo '</section>';
}

/**
 * Capture a tool button as a string (for card headers).
 *
 * @param mixed ...$args keel_admin_tool_button() arguments.
 * @return string
 */
function keel_admin_tool_button_html( ...$args ) {
	ob_start();
	keel_admin_tool_button( ...$args );
	return (string) ob_get_clean();
}

/**
 * Notice box.
 *
 * @param string $state Ok | warn | bad | info.
 * @param string $text Message.
 */
function keel_admin_notice( $state, $text ) {
	$icons = array( 'ok' => 'check-circle', 'warn' => 'alert', 'bad' => 'alert', 'info' => 'info' );
	echo wp_kses( '<div class="st-notice st-notice--' . esc_attr( $state ) . '">' . keel_icon( $icons[ $state ] ?? 'info', 18 ) . '<span>' . esc_html( $text ) . '</span></div>', keel_allowed_html() );
}

/**
 * Short status for a section.
 *
 * @param string $category Category key.
 * @param string $section Section key.
 * @return array { 0: state ok|warn|bad|off|info, 1: text }.
 */
function keel_admin_section_status( $category, $section ) {
	$on = __( 'On', 'keel-speed-security' );
	$off = __( 'Off', 'keel-speed-security' );

	switch ( $category . '/' . $section ) {
		case 'setup/tour':
			return get_option( 'keel_tour_done' )
				? array( 'ok', sprintf( /* translators: %d: count */ __( '%d sections switched off', 'keel-speed-security' ), count( keel_disabled_sections() ) ) )
				: array( 'info', __( 'Start here', 'keel-speed-security' ) );
		case 'seo/status':
			if ( ! get_option( 'blog_public' ) ) {
				return array( 'bad', __( 'Hidden from Google', 'keel-speed-security' ) );
			}
			return keel_seo_plugin() ? array( 'info', keel_seo_plugin() ) : array( 'ok', __( 'Visible to Google', 'keel-speed-security' ) );
		case 'seo/identity':
			$filled = (bool) keel_option( 'logo' ) + (bool) keel_option( 'default_title' ) + (bool) keel_option( 'default_description' ) + (bool) keel_option( 'default_image' );
			return array( 4 === $filled ? 'ok' : 'warn', sprintf( /* translators: %d: count */ __( '%d of 4 filled in', 'keel-speed-security' ), $filled ) );
		case 'seo/ai':
			$blocked = function_exists( 'keel_ai_blocked_bots' ) ? count( keel_ai_blocked_bots() ) : 0;
			$total   = function_exists( 'keel_ai_bots' ) ? count( keel_ai_bots() ) : 0;
			$policy  = array(
				'allow'          => __( 'All AI crawlers allowed', 'keel-speed-security' ),
				'block_training' => __( 'AI training blocked', 'keel-speed-security' ),
				'block_all'      => __( 'All AI crawlers blocked', 'keel-speed-security' ),
			);
			/* translators: 1: blocked, 2: total */
			$text = $policy[ (string) keel_setting( 'ai_policy' ) ] ?? sprintf( __( '%1$d of %2$d crawlers blocked', 'keel-speed-security' ), $blocked, $total );
			return array( 'info', $text . ( keel_setting( 'llms_enabled' ) ? ' · llms.txt' : '' ) );
		case 'api/headless':
			return keel_headless() ? array( 'ok', __( 'Headless', 'keel-speed-security' ) ) : array( 'off', __( 'Normal site', 'keel-speed-security' ) );
		case 'api/rest':
			if ( keel_headless() ) {
				return array( 'info', __( 'Open (headless)', 'keel-speed-security' ) );
			}
			return keel_setting( 'rest_limit' ) ? array( 'ok', __( 'Limited', 'keel-speed-security' ) ) : array( 'off', __( 'Open to everyone', 'keel-speed-security' ) );
		case 'login/login_page':
			return keel_custom_login_active() ? array( 'ok', __( 'Hidden login address', 'keel-speed-security' ) ) : array( 'off', __( 'Default address', 'keel-speed-security' ) );
		case 'login/twofa':
			return keel_2fa_active() ? array( 'ok', $on ) : array( 'warn', $off );
		case 'firewall/forms':
			if ( ! keel_setting( 'forms_enabled' ) ) {
				return array( 'warn', $off );
			}
			global $wpdb;
			$spam = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE channel = 'security' AND type = 'form_spam' AND created > %d", keel_table( 'log' ), time() - WEEK_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			/* translators: %d: count */
			return array( 'ok', sprintf( _n( '%d spam stopped this week', '%d spam stopped this week', $spam, 'keel-speed-security' ), $spam ) );
		case 'monitoring/errors':
			if ( get_option( 'keel_mail_failing' ) ) {
				return array( 'bad', __( 'Emails are failing', 'keel-speed-security' ) );
			}
			return keel_setting( 'fatal_alerts' ) ? array( 'ok', $on ) : array( 'info', $off );
		case 'tools/backups':
			$list = keel_backups();
			if ( ! $list ) {
				return array( keel_setting( 'backups_enabled' ) ? 'info' : 'warn', __( 'No backups yet', 'keel-speed-security' ) );
			}
			/* translators: %s: time */
			return array( $list[0]['time'] < time() - 8 * DAY_IN_SECONDS ? 'warn' : 'ok', sprintf( __( 'Last %s ago', 'keel-speed-security' ), human_time_diff( (int) $list[0]['time'] ) ) );
		case 'firewall/blocked':
			$bans  = keel_firewall_bans();
			$perma = count( array_filter( wp_list_pluck( $bans, 'permanent' ) ) );
			$count = count( $bans ) - $perma;
			/* translators: 1: blocked, 2: banned */
			return array( 'ok', sprintf( __( '%1$d blocked, %2$d banned for good', 'keel-speed-security' ), $count, $perma ) );
		case 'firewall/visitor_ip':
			$cf = ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] );
			if ( $cf && 'cloudflare' !== keel_setting( 'ip_source' ) ) {
				return array( 'bad', __( 'Set to Cloudflare', 'keel-speed-security' ) );
			}
			$sources = keel_settings_fields()['ip_source']['options'];
			return array( 'info', $sources[ keel_setting( 'ip_source' ) ] ?? '' );
		case 'firewall/lists':
			$count = count( keel_ip_list( 'ip_whitelist' ) ) + count( keel_ip_list( 'ip_blacklist' ) );
			return array( 'info', sprintf( /* translators: %d: count */ _n( '%d entry', '%d entries', $count, 'keel-speed-security' ), $count ) );
		case 'firewall/requests':
			$mode = keel_setting( 'waf_mode' );
			return array( 'block' === $mode ? 'ok' : 'info', 'block' === $mode ? __( 'Blocking attacks', 'keel-speed-security' ) : ( 'log' === $mode ? __( 'Logging attacks', 'keel-speed-security' ) : $off ) );
		case 'hardening/health':
			$checks = keel_security_checks();
			$passed = count( array_filter( wp_list_pluck( $checks, 'ok' ) ) );
			return array( $passed === count( $checks ) ? 'ok' : 'warn', $passed . ' / ' . count( $checks ) );
		case 'monitoring/software':
			if ( ! keel_setting( 'updates_check_enabled' ) ) {
				return array( 'off', $off );
			}
			$summary = keel_software_summary();
			if ( $summary['vulnerable'] ) {
				return array( 'bad', sprintf( /* translators: %d: count */ _n( '%d vulnerable', '%d vulnerable', $summary['vulnerable'], 'keel-speed-security' ), $summary['vulnerable'] ) );
			}
			return $summary['outdated'] ? array( 'warn', sprintf( /* translators: %d: count */ _n( '%d update', '%d updates', $summary['outdated'], 'keel-speed-security' ), $summary['outdated'] ) ) : array( 'ok', __( 'Up to date', 'keel-speed-security' ) );
		case 'monitoring/security_log':
			return array( 'info', sprintf( /* translators: %s: count */ __( '%s events', 'keel-speed-security' ), number_format_i18n( keel_log_count( 'security' ) ) ) );
		case 'monitoring/report':
			return keel_setting( 'report_enabled' ) ? array( 'ok', __( 'Every Monday', 'keel-speed-security' ) ) : array( 'off', $off );
		case 'caching/page_cache':
			if ( keel_page_cache_active() ) {
				return array( 'ok', $on );
			}
			if ( keel_host_cache() ) {
				return array( 'info', sprintf( /* translators: %s: name */ __( 'By %s', 'keel-speed-security' ), keel_host_cache() ) );
			}
			return keel_setting( 'page_cache_enabled' ) ? array( 'bad', __( 'Not running', 'keel-speed-security' ) ) : array( 'warn', $off );
		case 'caching/browser_cache':
			return keel_setting( 'browser_cache_enabled' ) ? array( 'ok', $on ) : array( 'warn', $off );
		case 'speed/database':
			$items = keel_db_items();
			$total = array_sum( wp_list_pluck( $items, 'count' ) ) - $items['trash_posts']['count'];
			return array( $total > 500 ? 'warn' : 'ok', sprintf( /* translators: %s: count */ __( '%s items to clean', 'keel-speed-security' ), number_format_i18n( $total ) ) );
		case 'speed/background':
			return array( 'info', sprintf( /* translators: %d: count */ __( '%d revisions kept', 'keel-speed-security' ), (int) keel_setting( 'revisions_limit' ) ) );
		case 'tools/email':
			$mail = keel_mail_state();
			if ( 'bad' === $mail[0] ) {
				return array( 'bad', $mail[2] );
			}
			if ( ! keel_setting( 'smtp_enabled' ) ) {
				return array( $mail[0], $mail[1] );
			}
		case 'tools/redirects':
			$redirects = count( keel_redirects() );
			global $wpdb;
			$missing   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', keel_table( '404' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			/* translators: 1: redirects, 2: 404s */
			return array( 'info', sprintf( __( '%1$d redirects, %2$d missing pages', 'keel-speed-security' ), $redirects, $missing ) );
		case 'tools/maintenance':
			return keel_setting( 'maintenance_enabled' ) ? array( 'warn', __( 'ON: visitors see "back soon"', 'keel-speed-security' ) ) : array( 'off', $off );
		case 'tools/badge':
			return keel_setting( 'badge_on' ) ? array( 'ok', $on ) : array( 'info', $off );
		case 'tools/comments':
			return keel_setting( 'disable_comments' ) ? array( 'ok', __( 'Comments off', 'keel-speed-security' ) ) : array( 'info', __( 'Comments on', 'keel-speed-security' ) );
	}

	// Generic: how many switches in the section are on.
	$fields  = keel_settings_schema()[ $category ]['sections'][ $section ]['fields'] ?? array();
	$toggles = array_keys( wp_list_filter( $fields, array( 'type' => 'toggle' ) ) );
	if ( ! $toggles ) {
		return array( 'info', '' );
	}
	$count = count( array_filter( array_map( 'keel_setting', $toggles ) ) );
	if ( 1 === count( $toggles ) ) {
		return $count ? array( 'ok', $on ) : array( 'off', $off );
	}
	/* translators: 1: on, 2: total */
	return array( $count ? 'ok' : 'off', sprintf( __( '%1$d of %2$d options on', 'keel-speed-security' ), $count, count( $toggles ) ) );
}

/**
 * One setting as a card row.
 *
 * @param string $key Setting key.
 * @param array  $field Definition.
 */
function keel_admin_field( $key, $field ) {
	$name    = KEEL_SETTINGS_OPTION . '[' . $key . ']';
	$id      = 'st-field-' . $key;
	$value   = keel_setting_raw( $key );
	$type    = $field['type'];
	$wide    = in_array( $type, array( 'iplist', 'roles', 'choices', 'countries', 'text', 'url', 'slug', 'secret', 'select', 'textarea', 'image', 'paths', 'email' ), true );
	$depends = ! empty( $field['depends'] ) ? ' data-depends="' . esc_attr( $field['depends'] ) . '"' : '';
	$badges  = array(
		'recommended' => __( 'Recommended', 'keel-speed-security' ),
		'caution'     => __( 'Use with care', 'keel-speed-security' ),
	);
	?>
	<div class="st-item st-item--<?php echo esc_attr( $type ); ?><?php echo $wide ? ' st-item--wide' : ''; ?>"<?php echo wp_kses( $depends, keel_allowed_html() ); ?>>
		<div class="st-item__text">
			<label class="st-item__label" for="<?php echo esc_attr( $id ); ?>">
				<?php echo esc_html( $field['label'] ); ?>
				<?php if ( ! empty( $field['badge'] ) && isset( $badges[ $field['badge'] ] ) ) : ?>
					<span class="st-badge st-badge--<?php echo esc_attr( $field['badge'] ); ?>"><?php echo esc_html( $badges[ $field['badge'] ] ); ?></span>
				<?php endif; ?>
			</label>
			<?php if ( ! empty( $field['help'] ) ) : ?>
				<p class="st-item__help"><?php echo esc_html( $field['help'] ); ?></p>
			<?php endif; ?>
		</div>
		<div class="st-item__control">
			<?php
			$browse = ! empty( $field['browse'] ) && in_array( $type, array( 'text', 'textarea' ), true ) ? $field['browse'] : null;
			switch ( $type ) {
				case 'toggle':
					printf(
						'<label class="st-switch"><input type="checkbox" id="%1$s" name="%2$s" value="1" data-key="%3$s" %4$s><span class="st-switch__track"></span><span class="screen-reader-text">%5$s</span></label>',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( $key ),
						checked( (bool) $value, true, false ),
						esc_html( $field['label'] )
					);
					break;

				case 'number':
					printf(
						'<input type="number" class="st-input st-input--number" id="%1$s" name="%2$s" value="%3$d" min="%4$d" max="%5$d">',
						esc_attr( $id ),
						esc_attr( $name ),
						(int) $value,
						(int) $field['min'],
						(int) $field['max']
					);
					if ( ! empty( $field['unit'] ) ) {
						echo ' <span class="st-unit">' . esc_html( $field['unit'] ) . '</span>';
					}
					break;

				case 'slug':
					printf(
						'<div class="st-prefixed"><span>%1$s</span><input type="text" class="st-input" id="%2$s" name="%3$s" value="%4$s" pattern="[a-z0-9-]+"></div>',
						esc_html( $field['prefix'] ?? '' ),
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( $value )
					);
					break;

				case 'url':
					printf( '<input type="url" class="st-input" id="%1$s" name="%2$s" value="%3$s" placeholder="https://">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
					break;

				case 'email':
					printf( '<input type="email" class="st-input" id="%1$s" name="%2$s" value="%3$s" placeholder="%4$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_attr( (string) get_option( 'admin_email' ) ) );
					break;

				case 'secret':
					printf(
						'<input type="password" class="st-input" id="%1$s" name="%2$s" value="" autocomplete="new-password" placeholder="%3$s">',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( $value ? __( 'Saved. Leave empty to keep it, type - to remove it.', 'keel-speed-security' ) : __( 'Paste the key', 'keel-speed-security' ) )
					);
					break;

				case 'select':
					// Long lists (hours, many choices) as a dropdown; short ones as buttons.
					if ( count( $field['options'] ) > 6 ) {
						echo '<select class="st-input st-input--select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
						foreach ( $field['options'] as $option => $label ) {
							printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $option ), selected( (string) $value, (string) $option, false ), esc_html( $label ) );
						}
						echo '</select>';
						break;
					}
					echo '<div class="st-segment" role="radiogroup">';
					foreach ( $field['options'] as $option => $label ) {
						printf(
							'<label class="st-segment__option"><input type="radio" name="%1$s" value="%2$s" %3$s><span>%4$s</span></label>',
							esc_attr( $name ),
							esc_attr( $option ),
							checked( $value, $option, false ),
							esc_html( $label )
						);
					}
					echo '</div>';
					break;

				case 'choices':
				case 'roles':
					$options = 'roles' === $type ? array_map( 'translate_user_role', wp_roles()->get_names() ) : $field['options'];
					echo '<div class="st-chips" id="' . esc_attr( $id ) . '">';
					foreach ( $options as $option => $label ) {
						printf(
							'<label class="st-chip-check"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s><span>%4$s</span></label>',
							esc_attr( $name ),
							esc_attr( $option ),
							checked( in_array( $option, (array) $value, true ), true, false ),
							esc_html( $label )
						);
					}
					echo '</div>';
					break;


				case 'image':
					$image_url = $value ? wp_get_attachment_image_url( (int) $value, 'medium' ) : '';
					?>
					<div class="keel-media" data-mp-media>
						<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ? (int) $value : '' ); ?>" data-mp-media-input>
						<div class="keel-media__preview" data-mp-media-preview><?php echo $image_url ? '<img src="' . esc_url( $image_url ) . '" alt="">' : ''; ?></div>
						<button type="button" class="st-btn st-btn--small" data-mp-media-choose data-title="<?php echo esc_attr( $field['label'] ); ?>"><?php esc_html_e( 'Choose image', 'keel-speed-security' ); ?></button>
						<button type="button" class="button-link keel-media__remove" data-mp-media-remove <?php echo $value ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'keel-speed-security' ); ?></button>
					</div>
					<?php
					break;

				case 'textarea':
					printf( '<textarea class="st-input" id="%1$s" name="%2$s" rows="4">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
					break;

				case 'paths':
					printf( '<textarea class="st-input" id="%1$s" name="%2$s" rows="4" placeholder="wp-content/uploads/backup">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
					keel_admin_path_picker( $id, array( 'root' => $field['root'] ?? 'site', 'ext' => '' ), 'line' );
					break;

				case 'iplist':
					printf(
						'<textarea class="st-input st-textarea" id="%1$s" name="%2$s" rows="5" spellcheck="false" placeholder="203.0.113.7&#10;198.51.100.0/24  # office">%3$s</textarea>',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_textarea( (string) $value )
					);
					break;

				default:
					printf( '<input type="text" class="st-input" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
			}
			if ( $browse ) {
				keel_admin_path_picker( $id, $browse, 'textarea' === $type ? 'line' : 'space' );
			}
			?>
		</div>
	</div>
	<?php
}

/**
 * Settings form for one section.
 *
 * @param string $category Category key.
 * @param string $section Section key.
 * @param array  $fields Items.
 */
function keel_admin_form( $category, $section, $fields ) {
	?>
	<?php $network = keel_network_mode(); ?>
	<form method="post" action="<?php echo esc_url( $network ? network_admin_url( 'edit.php?action=keel_network_settings' ) : admin_url( 'options.php' ) ); ?>" class="st-form" data-st-form>
		<?php
		if ( $network ) {
			wp_nonce_field( 'keel_network_settings' );
		} else {
			settings_fields( 'keel_settings' );
		}
		?>
		<input type="hidden" name="<?php echo esc_attr( KEEL_SETTINGS_OPTION ); ?>[_section]" value="<?php echo esc_attr( $category . '/' . $section ); ?>">
		<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( keel_admin_url( $category, $section ) ); ?>">

		<div class="st-items">
			<?php
			foreach ( $fields as $key => $field ) {
				keel_admin_field( $key, $field );
			}
			?>
		</div>

		<div class="st-savebar">
			<span class="st-savebar__hint" data-st-dirty hidden><?php esc_html_e( 'You have unsaved changes', 'keel-speed-security' ); ?></span>
			<button type="submit" class="st-btn st-btn--primary"><?php esc_html_e( 'Save changes', 'keel-speed-security' ); ?></button>
		</div>
	</form>
	<?php
}

function keel_admin_render() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$schema = keel_admin_schema();
	list( $category, $section ) = keel_admin_current();
	$group = $schema[ $category ];

	if ( 'setup' === $category && 'tour' === $section ) {
		keel_admin_render_tour();
		return;
	}


	// Simple mode: the big-switch page replaces the overview.
	$simple = ! keel_network_mode() && 'simple' === keel_ui_mode();
	if ( $simple ) {
		// Logs and lists open as simple pages; everything else shows the simple page.
		if ( $section && keel_simple_view_key( $category, $section ) ) {
			keel_admin_render_simple_view( $category, $section );
			return;
		}
		keel_admin_render_simple(); // Settings pages only with Simple mode off.
		return;
	}

	?>
	<div class="wrap st-wrap">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Keel', 'keel-speed-security' ); ?></h1>

		<div class="st-layout st-a-<?php echo esc_attr( $category ); ?>">
			<aside class="st-sidebar">
				<div class="st-brand">
					<span class="st-brand__logo"><?php echo wp_kses( keel_brand_mark( 34 ), keel_allowed_html() ); ?></span>
					<span>
						<strong>Keel</strong>
						<small><?php echo esc_html( keel_network_mode() ? __( 'Network settings', 'keel-speed-security' ) : sprintf( /* translators: %s: version */ __( 'Version %s', 'keel-speed-security' ), KEEL_VERSION ) ); ?></small>
					</span>
				</div>

				<div class="st-nav-search">
					<?php echo wp_kses( keel_icon( 'search', 15 ), keel_allowed_html() ); ?>
					<input type="search" placeholder="<?php esc_attr_e( 'Find a setting area...', 'keel-speed-security' ); ?>" aria-label="<?php esc_attr_e( 'Filter the menu', 'keel-speed-security' ); ?>" data-nav-search>
				</div>

				<nav class="st-nav" aria-label="<?php esc_attr_e( 'Settings categories', 'keel-speed-security' ); ?>" data-nav>
					<?php foreach ( $schema as $key => $item ) : ?>
						<?php
						$active  = $key === $category;
						$keys    = array_map( function ( $s ) use ( $key ) { return $key . '/' . $s; }, array_keys( $item['sections'] ) );
						$off     = array_intersect( $keys, keel_disabled_sections() );
						$all_off = ! in_array( $key, keel_sections_always_on(), true ) && count( $off ) === count( $keys );
						$single  = 1 === count( $item['sections'] );
						?>
						<?php if ( $single ) : ?>
							<a class="st-nav__item st-a-<?php echo esc_attr( $key ); ?><?php echo $active ? ' is-active is-current' : ''; ?><?php echo $all_off ? ' is-off' : ''; ?>" href="<?php echo esc_url( keel_admin_url( $key ) ); ?>" data-nav-item data-search="<?php echo esc_attr( strtolower( $item['title'] . ' ' . implode( ' ', wp_list_pluck( $item['sections'], 'title' ) ) ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
								<?php echo wp_kses( keel_icon( $item['icon'], 19 ), keel_allowed_html() ); ?>
								<span><?php echo esc_html( $item['title'] ); ?></span>
							</a>
						<?php else : ?>
							<details class="st-nav__group st-a-<?php echo esc_attr( $key ); ?>" data-nav-group="<?php echo esc_attr( $key ); ?>"<?php echo $active ? ' open data-nav-active' : ''; ?>>
								<summary class="st-nav__item<?php echo $active ? ' is-active' : ''; ?><?php echo $all_off ? ' is-off' : ''; ?>">
									<?php echo wp_kses( keel_icon( $item['icon'], 19 ), keel_allowed_html() ); ?>
									<span><?php echo esc_html( $item['title'] ); ?></span>
									<?php if ( $off && ! $all_off ) : ?>
										<span class="st-nav__count" title="<?php esc_attr_e( 'Sections switched on', 'keel-speed-security' ); ?>"><?php echo esc_html( ( count( $keys ) - count( $off ) ) . '/' . count( $keys ) ); ?></span>
									<?php endif; ?>
									<span class="st-nav__caret" aria-hidden="true"><?php echo wp_kses( keel_icon( 'chevron', 15 ), keel_allowed_html() ); ?></span>
								</summary>
								<div class="st-nav__sub">
									<a class="st-nav__subitem st-nav__subitem--all<?php echo $active && ! $section ? ' is-current' : ''; ?>" href="<?php echo esc_url( keel_admin_url( $key ) ); ?>" data-nav-item data-search="<?php echo esc_attr( strtolower( $item['title'] ) ); ?>"<?php echo $active && ! $section ? ' aria-current="page"' : ''; ?>>
										<?php echo wp_kses( keel_icon( 'grid', 16 ), keel_allowed_html() ); ?>
										<span><?php echo esc_html( sprintf( /* translators: %s: category */ __( 'All of %s', 'keel-speed-security' ), $item['title'] ) ); ?></span>
									</a>
									<?php foreach ( $item['sections'] as $sub_key => $sub ) : ?>
										<?php $current = $active && $sub_key === $section; ?>
										<a class="st-nav__subitem<?php echo $current ? ' is-current' : ''; ?><?php echo keel_section_disabled( $key, $sub_key ) ? ' is-off' : ''; ?>" href="<?php echo esc_url( keel_admin_url( $key, $sub_key ) ); ?>" data-nav-item data-search="<?php echo esc_attr( strtolower( $item['title'] . ' ' . $sub['title'] . ' ' . ( $sub['description'] ?? '' ) ) ); ?>"<?php echo $current ? ' aria-current="page"' : ''; ?>>
											<?php echo wp_kses( keel_icon( $sub['icon'], 16 ), keel_allowed_html() ); ?>
											<span><?php echo esc_html( $sub['title'] ); ?></span>
										</a>
									<?php endforeach; ?>
								</div>
							</details>
						<?php endif; ?>
					<?php endforeach; ?>
					<p class="st-nav__empty" data-nav-empty hidden><?php esc_html_e( 'Nothing found.', 'keel-speed-security' ); ?></p>
				</nav>

				<?php if ( ! keel_network_mode() ) : ?>
					<?php keel_simple_mode_switch( 'st-modeswitch--sidebar' ); ?>
				<?php endif; ?>
				<?php keel_render_support_nav(); ?>
				<div class="st-hire">
					<span class="st-hire__eyebrow"><?php echo wp_kses( keel_icon( 'rocket', 12 ), keel_allowed_html() ); ?><?php esc_html_e( 'From the team behind Keel', 'keel-speed-security' ); ?></span>
					<b><?php esc_html_e( 'Keep WordPress. Lose the slow loading.', 'keel-speed-security' ); ?></b>
					<p><?php esc_html_e( 'Headless sites, apps, migrations and Core Web Vitals fixes.', 'keel-speed-security' ); ?></p>
					<div class="st-hire__links">
						<a class="is-main" href="<?php echo esc_url( add_query_arg( array( 'embed' => 'true', 'theme' => 'dark', 'layout' => 'month_view' ), KEEL_MEETING_URL ) ); ?>" data-mp-modal target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'clock', 14 ), keel_allowed_html() ); ?><?php esc_html_e( 'Book a 30-minute call', 'keel-speed-security' ); ?></a>
						<a href="<?php echo esc_url( 'mailto:' . KEEL_CONTACT_EMAIL ); ?>"><?php echo wp_kses( keel_icon( 'mail', 14 ), keel_allowed_html() ); ?><?php esc_html_e( 'Support', 'keel-speed-security' ); ?></a>
						<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'external', 14 ), keel_allowed_html() ); ?><?php esc_html_e( 'View website', 'keel-speed-security' ); ?></a>
						<?php if ( 'pro' !== keel_edition() ) : ?>
							<a href="<?php echo esc_url( keel_upgrade_url( 'sidebar' ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'sparkles', 14 ), keel_allowed_html() ); ?><?php esc_html_e( 'Get Keel Pro', 'keel-speed-security' ); ?></a>
						<?php endif; ?>
					</div>
					<span class="st-hire__by"><?php echo esc_html( 'pro' === keel_edition() ? 'Keel Pro' : 'Keel' ); ?> <?php esc_html_e( 'by', 'keel-speed-security' ); ?> <a href="<?php echo esc_url( KEEL_AUTHOR_URL ); ?>" target="_blank" rel="noopener"><?php echo esc_html( KEEL_AUTHOR ); ?></a></span>
				</div>
			</aside>

			<main class="st-main">
				<?php
				keel_admin_render_notices();
					if ( function_exists( 'keel_render_notice_box' ) && ! keel_network_mode() ) {
						keel_render_notice_box( keel_admin_url( $category, (string) $section ) );
						if ( 'overview' === $category && in_array( $section, array( '', 'dashboard' ), true ) ) { // The Overview opens as its only section, "dashboard".
							keel_render_join_card( keel_admin_url( 'overview' ) );
						}
					}

				if ( ! $section ) {
					keel_admin_render_category( $category, $group );
				} else {
					keel_admin_render_section( $category, $section, $group );
				}
				if ( 'overview' === $category && in_array( $section, array( '', 'dashboard' ), true ) ) {
					keel_render_support( keel_admin_url( 'overview' ) );
				}
				if ( 'overview' === $category && in_array( $section, array( '', 'dashboard' ), true ) && function_exists( 'keel_render_promo' ) ) {
					keel_render_stopped();
					keel_render_promo();
				}
				?>
			</main>
		</div>
	</div>
	<?php
}

function keel_admin_render_notices() {
	ob_start();
	settings_errors( KEEL_SETTINGS_OPTION );
	$errors = trim( (string) ob_get_clean() );

	if ( $errors ) {
		echo wp_kses( '<div class="st-wp-notices">' . $errors . '</div>', keel_allowed_html() );
	} elseif ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		keel_admin_notice( 'ok', __( 'Settings saved.', 'keel-speed-security' ) );
	}

	$notices = keel_admin_notices();
	$notice  = isset( $_GET['notice'] ) ? sanitize_key( $_GET['notice'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $notices[ $notice ] ) ) {
		$text = $notices[ $notice ][1];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( '%w' === $text ) {
			/* translators: %s: list of caches */
			$text = sprintf( __( 'All caches cleared: %s.', 'keel-speed-security' ), isset( $_GET['what'] ) ? sanitize_text_field( rawurldecode( sanitize_text_field( wp_unslash( $_GET['what'] ) ) ) ) : '' );
		} elseif ( false !== strpos( $text, '%m' ) ) {
			$text = str_replace( '%m', isset( $_GET['msg'] ) ? sanitize_text_field( rawurldecode( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ) ) : '', $text );
		} elseif ( false !== strpos( $text, '%s' ) ) {
			$text = str_replace( '%r', number_format_i18n( isset( $_GET['r'] ) ? absint( $_GET['r'] ) : 0 ), $text );
			$text = sprintf( $text, number_format_i18n( isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0 ) );
		}
		// phpcs:enable
		keel_admin_notice( $notices[ $notice ][0], $text );
	}
}

/**
 * Category landing: one tile per section.
 *
 * @param string $category Category key.
 * @param array  $group Category definition.
 */
function keel_admin_render_category( $category, $group ) {
	?>
	<header class="st-page-header">
		<span class="st-page-header__icon"><?php echo wp_kses( keel_icon( $group['icon'], 28 ), keel_allowed_html() ); ?></span>
		<div>
			<h2><?php echo esc_html( $group['title'] ); ?></h2>
			<p><?php echo esc_html( $group['description'] ); ?></p>
		</div>
	</header>

	<?php
	if ( ! empty( $group['panel'] ) && function_exists( $group['panel'] ) ) {
		echo '<div class="st-panel">';
		call_user_func( $group['panel'] );
		echo '</div>';
	}
	?>

	<div class="st-tiles">
		<?php foreach ( $group['sections'] as $key => $section ) : ?>
			<?php
			$off = keel_section_disabled( $category, $key );
			list( $state, $text ) = $off ? array( 'off', __( 'Switched off', 'keel-speed-security' ) ) : keel_admin_section_status( $category, $key );
			if ( keel_network_locked( $category . '/' . $key ) ) {
				$text = trim( $text . ' · ' . __( 'set for the network', 'keel-speed-security' ), ' ·' );
			}
			?>
			<a class="st-tile<?php echo $off ? ' st-tile--off' : ''; ?>" href="<?php echo esc_url( keel_admin_url( $category, $key ) ); ?>">
				<span class="st-tile__top">
					<span class="st-tile__icon"><?php echo wp_kses( keel_icon( $section['icon'], 18 ), keel_allowed_html() ); ?></span>
					<strong><?php echo esc_html( $section['title'] ); ?></strong>
					<span class="st-tile__arrow"><?php echo wp_kses( keel_icon( 'chevron', 16 ), keel_allowed_html() ); ?></span>
				</span>
				<span class="st-tile__body"><span><?php echo esc_html( $section['description'] ); ?></span></span>
				<?php if ( $text ) : ?>
					<span class="st-tile__footer"><?php echo wp_kses( keel_admin_pill( $state, $text ), keel_allowed_html() ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Section page: header, panel, settings.
 *
 * @param string $category Category key.
 * @param string $section Section key.
 * @param array  $group Category definition.
 */
function keel_admin_render_section( $category, $section, $group ) {
	$data = $group['sections'][ $section ];
	?>
	<?php if ( count( $group['sections'] ) > 1 ) : ?>
		<nav class="st-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'keel-speed-security' ); ?>">
			<a href="<?php echo esc_url( keel_admin_url( $category ) ); ?>"><?php echo esc_html( $group['title'] ); ?></a>
			<?php echo wp_kses( keel_icon( 'chevron', 14 ), keel_allowed_html() ); ?>
			<span><?php echo esc_html( $data['title'] ); ?></span>
		</nav>
	<?php endif; ?>

	<header class="st-page-header">
		<span class="st-page-header__icon"><?php echo wp_kses( keel_icon( $data['icon'], 28 ), keel_allowed_html() ); ?></span>
		<div>
			<h2><?php echo esc_html( $data['title'] ); ?></h2>
			<p><?php echo esc_html( $data['description'] ); ?></p>
		</div>
	</header>

	<?php

	$switchable = ! in_array( $category, keel_sections_always_on(), true );
	$here       = keel_admin_url( $category, $section );

	// Multisite: set once for the whole network, shown read-only here.
	if ( keel_network_locked( $category . '/' . $section ) ) {
		$super = current_user_can( 'manage_network_options' );
		?>
		<div class="st-off-banner st-off-banner--network">
			<span class="st-off-banner__icon"><?php echo wp_kses( keel_icon( 'globe', 22 ), keel_allowed_html() ); ?></span>
			<div>
				<strong><?php echo esc_html( keel_section_disabled( $category, $section ) ? __( 'Set for the whole network: switched off', 'keel-speed-security' ) : __( 'Set for the whole network', 'keel-speed-security' ) ); ?></strong>
				<p><?php echo esc_html( $super ? __( 'Every site of this network shares these files and settings, so they are changed once in Network Admin. This is what applies to this site.', 'keel-speed-security' ) : __( 'Every site of this network shares these files and settings. Only a network administrator can change them. This is what applies to this site.', 'keel-speed-security' ) ); ?></p>
			</div>
			<?php if ( $super ) : ?>
				<a class="st-btn st-btn--primary" href="<?php echo esc_url( add_query_arg( array( 'page' => KEEL_ADMIN_SLUG, 'cat' => $category, 'section' => $section ), network_admin_url( 'admin.php' ) ) ); ?>"><?php echo wp_kses( keel_icon( 'sliders', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Change in Network Admin', 'keel-speed-security' ); ?></span></a>
			<?php endif; ?>
		</div>
		<?php
		if ( ! empty( $data['fields'] ) ) {
			echo '<div class="st-off-preview" inert aria-hidden="true">';
			keel_admin_form( $category, $section, $data['fields'] );
			echo '</div>';
		}
		return;
	}

	if ( $switchable && keel_section_disabled( $category, $section ) ) {
		?>
		<div class="st-off-banner">
			<span class="st-off-banner__icon"><?php echo wp_kses( keel_icon( 'sliders', 22 ), keel_allowed_html() ); ?></span>
			<div>
				<strong><?php esc_html_e( 'This section is switched off', 'keel-speed-security' ); ?></strong>
				<p><?php esc_html_e( 'Nothing in it runs and it adds no load to the site. Switch it on to use it: any settings saved earlier come back exactly as they were.', 'keel-speed-security' ); ?></p>
			</div>
			<?php keel_admin_tool_button( 'keel_section_switch', __( 'Switch on', 'keel-speed-security' ), 'primary', 'play', array( 'target' => $category . '/' . $section, 'on' => 1, '_st_return' => $here ) ); ?>
		</div>
		<?php
		if ( ! empty( $data['fields'] ) ) {
			echo '<div class="st-off-preview" inert aria-hidden="true">';
			keel_admin_form( $category, $section, $data['fields'] );
			echo '</div>';
		}
		return;
	}

	if ( ! empty( $data['panel'] ) && function_exists( $data['panel'] ) ) {
		echo '<div class="st-panel">';
		call_user_func( $data['panel'] );
		echo '</div>';
	}

	if ( has_action( 'keel_panel_extra_' . $category . '_' . $section ) ) {
		echo '<div class="st-panel">';
		do_action( 'keel_panel_extra_' . $category . '_' . $section );
		echo '</div>';
	}

	if ( ! empty( $data['fields'] ) ) {
		keel_admin_form( $category, $section, $data['fields'] );
	}

	if ( function_exists( 'keel_pro_tip_render' ) ) {
		keel_pro_tip_render( $category, $section );
	}

	if ( $switchable ) {
		?>
		<div class="st-switch-off">
			<span class="st-muted"><?php esc_html_e( 'Not using this? Switch the whole section off. Its settings are kept and it can be switched back on any time.', 'keel-speed-security' ); ?></span>
			<?php keel_admin_tool_button( 'keel_section_switch', __( 'Switch section off', 'keel-speed-security' ), 'small', '', array( 'target' => $category . '/' . $section, 'on' => 0, '_st_return' => $here ) ); ?>
		</div>
		<?php
	}
}

// Overview.

// Speed.


// SEO.

function keel_panel_seo_status() {
	$plugin      = keel_seo_plugin();
	$robots_file = file_exists( keel_home_dir() . 'robots.txt' );
	$options     = keel_admin_url( 'seo', 'identity' );

	keel_admin_card_open( __( 'Checklist', 'keel-speed-security' ), 'chart' );
	keel_admin_checks(
		array(
			array(
				'label' => __( 'Search engines are allowed to index the site', 'keel-speed-security' ),
				'todo'  => __( 'Search engines are asked not to show this site', 'keel-speed-security' ),
				'ok'    => (bool) get_option( 'blog_public' ),
				'help'  => __( 'Settings > Reading: untick "Discourage search engines" when the site goes live.', 'keel-speed-security' ),
				'link'  => admin_url( 'options-reading.php' ),
			),
			array(
				'label' => __( 'Readable page addresses (permalinks) are on', 'keel-speed-security' ),
				'todo'  => __( 'Readable page addresses (permalinks) are off', 'keel-speed-security' ),
				'ok'    => (bool) get_option( 'permalink_structure' ),
				'help'  => __( 'Settings > Permalinks: choose "Post name". The sitemap needs it.', 'keel-speed-security' ),
				'link'  => admin_url( 'options-permalink.php' ),
			),
			array(
				'label' => $plugin ? sprintf( /* translators: %s: plugin */ __( '%s is active, so the Keel SEO tags are off', 'keel-speed-security' ), $plugin ) : __( 'No other SEO plugin is active', 'keel-speed-security' ),
				'ok'    => ! $plugin,
				'warn'  => true,
			),
			array(
				'label' => __( 'Default title and description are filled in', 'keel-speed-security' ),
				'todo'  => __( 'The default title or description is missing', 'keel-speed-security' ),
				'ok'    => keel_option( 'default_title' ) && keel_option( 'default_description' ),
				'help'  => __( 'SEO > Site identity. Used for the homepage and any page without its own.', 'keel-speed-security' ),
				'link'  => $options,
			),
			array(
				'label' => __( 'A default share image is set', 'keel-speed-security' ),
				'todo'  => __( 'There is no default share image', 'keel-speed-security' ),
				'ok'    => (bool) keel_option( 'default_image' ),
				'help'  => __( 'SEO > Site identity, 1200x630 pixels. Shown when a page is shared without its own image.', 'keel-speed-security' ),
				'warn'  => true,
				'link'  => $options,
			),
			array(
				'label' => __( 'A logo is set (used in Google\'s knowledge panel data)', 'keel-speed-security' ),
				'todo'  => __( 'There is no logo (Google can show it with your site)', 'keel-speed-security' ),
				'ok'    => (bool) keel_option( 'logo' ),
				'help'  => __( 'SEO > Site identity.', 'keel-speed-security' ),
				'warn'  => true,
				'link'  => $options,
			),
			array(
				'label' => $robots_file ? __( 'A robots.txt file was uploaded to the server', 'keel-speed-security' ) : __( 'robots.txt is created automatically', 'keel-speed-security' ),
				'ok'    => ! $robots_file,
				'help'  => __( 'Add "Sitemap: /sitemap.xml" to it yourself, or delete it so WordPress creates one.', 'keel-speed-security' ),
				'warn'  => true,
			),
		)
	);
	keel_admin_card_close();
}



// API & Headless.

function keel_panel_rest() {
	if ( keel_headless() ) {
		keel_admin_notice( 'info', __( 'Headless mode is on, so the REST API stays fully open and these settings are ignored.', 'keel-speed-security' ) );
	}
	$url = get_rest_url();
	keel_admin_card_open( __( 'Your REST API', 'keel-speed-security' ), 'code', '', '<a class="st-btn st-btn--small" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . keel_icon( 'external', 14 ) . '<span>' . esc_html__( 'Open', 'keel-speed-security' ) . '</span></a>' );
	echo '<div class="st-callout"><span>' . esc_html__( 'Address', 'keel-speed-security' ) . '</span><code>' . esc_html( $url ) . '</code></div>';
	keel_admin_card_close();
}

// Login & accounts.

function keel_panel_login_page() {
	if ( keel_custom_login_active() ) {
		?>
		<div class="st-callout st-callout--strong">
			<?php echo wp_kses( keel_icon( 'door', 18 ), keel_allowed_html() ); ?>
			<span><?php esc_html_e( 'Your login address', 'keel-speed-security' ); ?></span>
			<code><?php echo esc_html( keel_login_url() ); ?></code>
			<button type="button" class="st-btn st-btn--small" data-copy="<?php echo esc_attr( keel_login_url() ); ?>"><?php echo wp_kses( keel_icon( 'copy', 14 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Copy', 'keel-speed-security' ); ?></span></button>
		</div>
		<?php
	} elseif ( defined( 'KEEL_DISABLE_CUSTOM_LOGIN' ) && KEEL_DISABLE_CUSTOM_LOGIN ) {
		keel_admin_notice( 'warn', __( 'The secret login address is switched off by KEEL_DISABLE_CUSTOM_LOGIN in wp-config.php.', 'keel-speed-security' ) );
	}
}

function keel_panel_twofa() {
	if ( defined( 'KEEL_DISABLE_2FA' ) && KEEL_DISABLE_2FA ) {
		keel_admin_notice( 'warn', __( 'Two-factor login is switched off by KEEL_DISABLE_2FA in wp-config.php.', 'keel-speed-security' ) );
	}

	$actions = keel_admin_tool_button_html( 'keel_test_email', __( 'Send test email', 'keel-speed-security' ), 'small', 'mail' )
		. '<a class="st-btn st-btn--small" href="' . esc_url( admin_url( 'profile.php#keel-2fa' ) ) . '">' . keel_icon( 'phone', 14 ) . '<span>' . esc_html__( 'My two-factor', 'keel-speed-security' ) . '</span></a>';

	keel_admin_card_open( __( 'Before you turn it on', 'keel-speed-security' ), 'mail', __( 'Codes are sent by email, so check that the site can send email: you should receive the test within a minute.', 'keel-speed-security' ), $actions );

	$admins = get_users( array( 'role' => 'administrator' ) );
	$app    = count( array_filter( $admins, 'keel_2fa_user_enabled' ) );
	keel_admin_checks(
		array(
			array(
				'label' => sprintf( /* translators: 1: count, 2: total */ __( 'Administrators using an authenticator app: %1$d of %2$d', 'keel-speed-security' ), $app, count( $admins ) ),
				'ok'    => $app === count( $admins ),
				'help'  => __( 'Optional. App codes are stronger than email codes because they do not depend on the mailbox.', 'keel-speed-security' ),
				'warn'  => true,
			),
		)
	);
	keel_admin_card_close();
}

// Firewall.

function keel_panel_blocked() {
	$ip   = keel_client_ip();
	$bans = keel_firewall_bans();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup.
	$check = isset( $_GET['check_ip'] ) ? sanitize_text_field( wp_unslash( $_GET['check_ip'] ) ) : '';
	?>
	<div class="st-columns">
		<?php keel_admin_card_open( __( 'You', 'keel-speed-security' ), 'target' ); ?>
		<div class="st-callout">
			<span><?php esc_html_e( 'Your IP', 'keel-speed-security' ); ?></span>
			<code><?php echo esc_html( $ip ); ?></code>
			<?php
			if ( keel_ip_in_list( $ip, 'ip_whitelist' ) ) {
				echo wp_kses( keel_admin_pill( 'ok', __( 'Always allowed', 'keel-speed-security' ) ), keel_allowed_html() );
			} elseif ( keel_ip_is_public( $ip ) ) {
				keel_admin_tool_button( 'keel_whitelist_me', __( 'Always allow my IP', 'keel-speed-security' ), 'small' );
			} else {
				echo wp_kses( keel_admin_pill( 'ok', __( 'Private network, never blocked', 'keel-speed-security' ) ), keel_allowed_html() );
			}
			?>
		</div>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="st-ipcheck">
			<input type="hidden" name="page" value="<?php echo esc_attr( KEEL_ADMIN_SLUG ); ?>">
			<input type="hidden" name="cat" value="firewall">
			<input type="hidden" name="section" value="blocked">
			<label for="st-check-ip"><?php esc_html_e( 'Check any IP address', 'keel-speed-security' ); ?></label>
			<div class="st-ipcheck__row">
				<input type="text" class="st-input" id="st-check-ip" name="check_ip" value="<?php echo esc_attr( $check ); ?>" placeholder="203.0.113.7">
				<button type="submit" class="st-btn"><?php echo wp_kses( keel_icon( 'search', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Check', 'keel-speed-security' ); ?></span></button>
			</div>
			<?php
			if ( $check ) {
				if ( ! filter_var( $check, FILTER_VALIDATE_IP ) ) {
					keel_admin_notice( 'warn', __( 'That is not a valid IP address.', 'keel-speed-security' ) );
				} elseif ( keel_ip_in_list( $check, 'ip_whitelist' ) ) {
					keel_admin_notice( 'ok', __( 'On the "Always allow" list: never blocked.', 'keel-speed-security' ) );
				} elseif ( ! keel_ip_is_public( $check ) ) {
					keel_admin_notice( 'ok', __( 'Private or reserved address: never blocked.', 'keel-speed-security' ) );
				} else {
					$reason = keel_firewall_block_reason( $check );
					if ( '' === $reason && isset( $bans[ $check ] ) ) {
						$reason = __( 'Locked out of the login page only', 'keel-speed-security' );
					}
					$country = function_exists( 'keel_country_for_ip' ) ? keel_country_for_ip( $check ) : '';
					$suffix  = $country ? ' (' . $country . ')' : '';
					$reason
						? keel_admin_notice( 'bad', sprintf( /* translators: %s: reason */ __( 'Blocked: %s', 'keel-speed-security' ), $reason ) . $suffix )
						: keel_admin_notice( 'ok', __( 'Allowed: not on any list and not blocked.', 'keel-speed-security' ) . $suffix );
				}
			}
			?>
		</form>
		<?php keel_admin_card_close(); ?>

		<?php
		$temporary = array_filter( $bans, function ( $ban ) { return ! $ban['permanent']; } );
		$permanent = array_diff_key( $bans, $temporary );

		$actions = $temporary ? keel_admin_tool_button_html( 'keel_unlock', __( 'Unblock all', 'keel-speed-security' ), 'small', '', array( 'ip' => '', 'scope' => 'temporary' ) ) : '';
		keel_admin_card_open( __( 'Blocked for now', 'keel-speed-security' ), 'ban', __( 'Temporary blocks from failed logins, fake usernames and file scanning. Every block counts towards a permanent ban.', 'keel-speed-security' ), $actions );
		keel_firewall_admin_table( $temporary, false );
		keel_admin_card_close();
		?>
	</div>

	<?php
	$actions = $permanent ? keel_admin_tool_button_html( 'keel_unlock', __( 'Unban all', 'keel-speed-security' ), 'small', '', array( 'ip' => '', 'scope' => 'permanent' ) ) : '';
	keel_admin_card_open( __( 'Banned for good', 'keel-speed-security' ), 'shield', __( 'These addresses can never reach the site again: repeat offenders and file scanners.', 'keel-speed-security' ), $actions );
	keel_firewall_admin_table( $permanent, true );
	keel_admin_card_close();

	keel_firewall_admin_sharing();
	?>

	<div class="st-columns">
		<?php
		foreach ( array(
			'ip_whitelist' => array( __( 'Always allowed', 'keel-speed-security' ), 'check-circle', __( 'Never blocked by anything.', 'keel-speed-security' ), __( 'Nobody is on the "Always allow" list.', 'keel-speed-security' ) ),
			'ip_blacklist' => array( __( 'Always blocked', 'keel-speed-security' ), 'lock', __( 'Your own block list.', 'keel-speed-security' ), __( 'Nobody is on the "Always block" list.', 'keel-speed-security' ) ),
		) as $list => $info ) {
			keel_admin_card_open( $info[0], $info[1], $info[2], '<a class="st-btn st-btn--small" href="' . esc_url( keel_admin_url( 'firewall', 'lists' ) ) . '">' . esc_html__( 'Edit list', 'keel-speed-security' ) . '</a>' );
			$entries = keel_ip_list_entries( $list );
			if ( $entries ) {
				echo '<div class="st-table-wrap"><table class="st-table"><thead><tr><th>' . esc_html__( 'IP or range', 'keel-speed-security' ) . '</th><th>' . esc_html__( 'Note', 'keel-speed-security' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $entries as $entry => $note ) {
					echo '<tr><td><code>' . esc_html( $entry ) . '</code></td><td class="st-muted">' . esc_html( $note ) . '</td><td class="num">';
					keel_admin_tool_button( 'keel_list_remove', __( 'Remove', 'keel-speed-security' ), 'small', '', array( 'list' => $list, 'entry' => $entry ) );
					echo '</td></tr>';
				}
				echo '</tbody></table></div>';
			} else {
				echo '<p class="st-empty">' . esc_html( $info[3] ) . '</p>';
			}
			keel_admin_card_close();
		}
		?>
	</div>
	<?php

	// Accounts paused or locked.
	if ( function_exists( 'keel_render_locked_accounts' ) ) {
		keel_render_locked_accounts();
	}
}

/**
 * Overview (both views): "Support Keel" with the badge checkboxes. Nothing is ticked by default.
 *
 * @param string $return Page to come back to.
 */
function keel_render_support( $return ) {
	if ( keel_network_mode() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$place = keel_setting( 'badge_place' );
	?>
	<section class="st-support" id="keel-support" aria-labelledby="keel-support-title">
		<div class="st-support__head">
			<div>
				<h2 id="keel-support-title"><?php esc_html_e( 'Support Keel', 'keel-speed-security' ); ?></h2>
				<p><?php esc_html_e( 'Like Keel? Show a small badge on your site. It is your choice: Keel works the same without it.', 'keel-speed-security' ); ?></p>
			</div>
			<?php echo wp_kses( keel_badge_html(), keel_allowed_html() ); ?>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="keel_badge_save">
			<input type="hidden" name="_st_return" value="<?php echo esc_attr( $return ); ?>">
			<?php wp_nonce_field( 'keel_badge_save' ); ?>
			<label class="st-support__check">
				<input type="checkbox" name="badge_on" value="1" autocomplete="off" <?php checked( (bool) keel_setting( 'badge_on' ) ); ?>>
				<span><strong><?php esc_html_e( 'Show the "Protected by Keel" badge on my site', 'keel-speed-security' ); ?></strong><?php esc_html_e( 'Visitors see it, and it links to keelwp.com.', 'keel-speed-security' ); ?></span>
			</label>
			<div class="st-support__more">
				<label class="st-support__field">
					<span><?php esc_html_e( 'Where', 'keel-speed-security' ); ?></span>
					<select name="badge_place">
						<?php foreach ( keel_settings_fields()['badge_place']['options'] as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $place, $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="st-support__check">
					<input type="checkbox" name="badge_partner" value="1" autocomplete="off" <?php checked( (bool) keel_setting( 'badge_partner' ) ); ?>>
					<span><strong><?php esc_html_e( 'Earn a commission with my badge', 'keel-speed-security' ); ?></strong><?php esc_html_e( 'When someone buys Keel Pro through it. The badge then says "Referral link".', 'keel-speed-security' ); ?>
					<?php echo wp_kses( sprintf( /* translators: %s: link */ __( 'By ticking this you accept the <a href="%s" target="_blank" rel="noopener">partner program terms</a>.', 'keel-speed-security' ), 'https://keelwp.com/partners/#terms' ), array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) ); ?></span>
				</label>
				<div class="st-support__code">
					<?php keel_render_support_partner(); ?>
				</div>
			</div>
			<button type="submit" class="st-btn st-btn--primary"><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Save', 'keel-speed-security' ); ?></span></button>
		</form>
	</section>
	<?php
}

/**
 * Support Keel: connected, what to do next, or sign up and enter the code.
 */
function keel_render_support_partner() {
	$code   = keel_badge_code();
	$typed  = trim( (string) keel_setting( 'badge_code' ) );
	$manual = true;
	$signup = 'https://keelwp.com/account/?view=register&goal=partner';
	if ( $code ) {
		/* translators: %s: partner code */
		keel_admin_notice( 'ok', sprintf( __( 'Connected. Your badge uses the partner code "%s".', 'keel-speed-security' ), $code ) );
	} elseif ( '' !== $typed ) {
		keel_admin_notice( 'warn', __( 'This does not look like a partner code or link. Copy it again from your account on keelwp.com.', 'keel-speed-security' ) );
	}
	if ( ! $manual ) {
		return;
	}
	if ( ! $code ) :
		?>
		<ol class="st-support__steps">
			<li><?php esc_html_e( 'Create a free account (or log in) and join the partner program.', 'keel-speed-security' ); ?></li>
			<li><?php esc_html_e( 'Copy your partner code, come back here, paste it and press Save.', 'keel-speed-security' ); ?></li>
		</ol>
		<?php
		keel_render_support_link( $signup, __( 'Create my account and get my code', 'keel-speed-security' ) );
	endif;
	?>
	<label class="st-support__field">
		<span><?php esc_html_e( 'Partner code or link', 'keel-speed-security' ); ?></span>
		<input type="text" class="st-input" name="badge_code" value="<?php echo esc_attr( $typed ); ?>" autocomplete="off" spellcheck="false">
	</label>
	<?php
}

/**
 * Button that opens keelwp.com in a new tab.
 *
 * @param string $url Address.
 * @param string $label Text.
 */
function keel_render_support_link( $url, $label ) {
	echo wp_kses( '<a class="st-btn" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . keel_icon( 'external', 15 ) . '<span>' . esc_html( $label ) . '</span></a>', keel_allowed_html() );
}

/**
 * Small link to the "Support Keel" box, always in the same place.
 *
 * @param string $class Extra class.
 */
function keel_render_support_nav( $class = '' ) {
	if ( keel_network_mode() ) {
		return;
	}
	$on = (bool) keel_setting( 'badge_on' );
	echo wp_kses(
		'<a class="st-supportnav ' . esc_attr( $class ) . '" href="' . esc_url( keel_admin_url( 'overview' ) . '#keel-support' ) . '">' . keel_badge_mark( 26 )
		. '<span><strong>' . esc_html__( 'Support Keel', 'keel-speed-security' ) . '</strong><small>' . ( $on ? esc_html__( 'Badge on. Thank you!', 'keel-speed-security' ) : esc_html__( 'Show a badge, earn with it', 'keel-speed-security' ) ) . '</small></span>'
		. ( $on ? keel_icon( 'check-circle', 15 ) : keel_icon( 'chevron', 15 ) ) . '</a>',
		keel_allowed_html()
	);
}

/**
 * Panel: Site tools > Keel badge.
 */
function keel_panel_badge() {
	keel_admin_card_open( __( 'Preview', 'keel-speed-security' ), 'eye', __( 'With your saved settings.', 'keel-speed-security' ) );
	echo wp_kses( '<div style="margin-bottom:14px;">' . keel_badge_html() . '</div>', keel_allowed_html() );
	$code = keel_badge_code();
	if ( $code ) {
		/* translators: %s: partner code */
		keel_admin_notice( 'ok', sprintf( __( 'Connected. Your badge uses the partner code "%s".', 'keel-speed-security' ), $code ) );
	} elseif ( keel_setting( 'badge_on' ) && keel_setting( 'badge_partner' ) ) {
		keel_admin_notice( 'warn', __( 'No partner account is connected yet, so the badge has no partner code. "Support Keel" on the Overview shows the next step.', 'keel-speed-security' ) );
	}
	echo '<p style="margin:14px 0 0;"><a class="st-link" href="' . esc_url( keel_admin_url( 'overview' ) . '#keel-support' ) . '">' . esc_html__( 'Open Support Keel', 'keel-speed-security' ) . ' &rarr;</a> &nbsp; <a class="st-link" href="https://keelwp.com/partners/" target="_blank" rel="noopener">' . esc_html__( 'Partner program: rate, terms and sign-up', 'keel-speed-security' ) . ' &rarr;</a></p>';
	keel_admin_card_close();
}

/**
 * Status of the shared ban list (hub) and the .htaccess block.
 */
function keel_firewall_admin_sharing() {
	$hub     = wp_parse_args( (array) get_option( 'keel_hub_bans_state', array() ), array( 'last' => 0, 'error' => '', 'added' => 0, 'removed' => 0 ) );
	$file    = (array) get_option( 'keel_htaccess_bans_result', array() );
	$sharing = function_exists( 'keel_telemetry_state' ) && keel_telemetry_state()['enabled'];
	$actions = keel_setting( 'hub_share_bans' ) && $sharing ? keel_admin_tool_button_html( 'keel_hub_bans_now', __( 'Sync now', 'keel-speed-security' ), 'small' ) : '';

	keel_admin_card_open( __( 'Shared with your sites and the server', 'keel-speed-security' ), 'cloud', '', $actions );
	echo '<ul class="st-list">';

	if ( ! keel_setting( 'hub_share_bans' ) ) {
		echo wp_kses( '<li>' . keel_admin_pill( 'off', __( 'Off', 'keel-speed-security' ) ) . ' ' . esc_html__( 'Bans are not shared with your other sites (setting below).', 'keel-speed-security' ) . '</li>', keel_allowed_html() );
	} elseif ( ! $sharing ) {
		echo wp_kses( '<li>' . keel_admin_pill( 'warn', __( 'Waiting', 'keel-speed-security' ) ) . ' ' . esc_html__( 'Join the Hub (Overview page) to share bans with your other sites.', 'keel-speed-security' ) . '</li>', keel_allowed_html() );
	} elseif ( $hub['error'] ) {
		echo wp_kses( '<li>' . keel_admin_pill( 'bad', __( 'Hub', 'keel-speed-security' ) ) . ' ' . esc_html( $hub['error'] ) . '</li>', keel_allowed_html() );
	} elseif ( $hub['last'] ) {
		/* translators: 1: time ago, 2: added, 3: lifted */
		echo wp_kses( '<li>' . keel_admin_pill( 'ok', __( 'Hub', 'keel-speed-security' ) ) . ' ' . esc_html( sprintf( __( 'Last synced %1$s ago: %2$d bans from other sites added, %3$d lifted. Checked every 15 minutes.', 'keel-speed-security' ), human_time_diff( (int) $hub['last'] ), (int) $hub['added'], (int) $hub['removed'] ) ) . '</li>', keel_allowed_html() );
	} else {
		echo wp_kses( '<li>' . keel_admin_pill( 'info', __( 'Hub', 'keel-speed-security' ) ) . ' ' . esc_html__( 'Not synced yet; it runs within 15 minutes, or press Sync now.', 'keel-speed-security' ) . '</li>', keel_allowed_html() );
	}


	echo '</ul>';
	keel_admin_card_close();
}

/**
 * Entries of an IP list with their notes.
 *
 * @param string $key Setting key.
 * @return array Entry => note.
 */
function keel_ip_list_entries( $key ) {
	$entries = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) keel_setting_raw( $key ) ) as $line ) {
		$parts = explode( '#', $line, 2 );
		$entry = trim( $parts[0] );
		if ( '' !== $entry ) {
			$entries[ $entry ] = isset( $parts[1] ) ? trim( $parts[1] ) : '';
		}
	}
	return $entries;
}

/**
 * Table of bans with the reason, what the IP tried, when, and Unblock.
 *
 * @param array $bans Ip => ban data.
 * @param bool  $permanent Banned-for-good list.
 */
function keel_firewall_admin_table( $bans, $permanent ) {
	if ( ! $bans ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html( $permanent ? __( 'Nobody is banned for good.', 'keel-speed-security' ) : __( 'Nobody is blocked right now.', 'keel-speed-security' ) ) . '</p>', keel_allowed_html() );
		return;
	}

	$total = count( $bans );
	$bans  = array_slice( $bans, 0, 300, true );
	?>
	<div class="st-table-wrap">
		<table class="st-table st-bans">
			<thead><tr>
				<th><?php esc_html_e( 'IP', 'keel-speed-security' ); ?></th>
				<th><?php esc_html_e( 'Why', 'keel-speed-security' ); ?></th>
				<th><?php echo esc_html( $permanent ? __( 'Banned', 'keel-speed-security' ) : __( 'Blocked', 'keel-speed-security' ) ); ?></th>
				<?php if ( ! $permanent ) : ?><th><?php esc_html_e( 'Ends in', 'keel-speed-security' ); ?></th><?php endif; ?>
				<th><?php esc_html_e( 'Blocks', 'keel-speed-security' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $bans as $ban_ip => $ban ) : ?>
					<tr>
						<td><code><?php echo esc_html( $ban_ip ); ?></code></td>
						<td>
							<strong><?php echo esc_html( keel_firewall_reason_label( $ban['reason'] ) ); ?></strong>
							<?php if ( ! $permanent && 'login' === $ban['reason'] && ! keel_setting( 'lockout_sitewide' ) ) : ?>
								<span class="st-muted">(<?php esc_html_e( 'login only', 'keel-speed-security' ); ?>)</span>
							<?php endif; ?>
							<?php if ( $ban['detail'] ) : ?>
								<span class="st-bans__detail"><?php echo esc_html( $ban['detail'] ); ?></span>
							<?php endif; ?>
						</td>
						<td title="<?php echo esc_attr( wp_date( 'Y-m-d H:i', $ban['since'] ) ); ?>"><?php echo esc_html( wp_date( 'j M, H:i', $ban['since'] ) ); ?></td>
						<?php if ( ! $permanent ) : ?><td><?php echo esc_html( human_time_diff( $ban['until'] ) ); ?></td><?php endif; ?>
						<td class="num"><?php echo (int) $ban['strikes']; ?></td>
						<td class="num"><?php keel_admin_tool_button( 'keel_unlock', $permanent ? __( 'Unban', 'keel-speed-security' ) : __( 'Unblock', 'keel-speed-security' ), 'small', '', array( 'ip' => $ban_ip ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
	if ( $total > 300 ) {
		/* translators: 1: shown, 2: total */
		echo '<p class="st-muted">' . esc_html( sprintf( __( 'Showing the newest %1$d of %2$d.', 'keel-speed-security' ), 300, $total ) ) . '</p>';
	}
}

function keel_panel_visitor_ip() {
	$behind_cf   = ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] );
	$behind_prox = ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	$source      = keel_setting( 'ip_source' );

	if ( $behind_cf && 'cloudflare' !== $source ) {
		keel_admin_notice( 'bad', __( 'This site is behind Cloudflare, but the firewall reads the address of a Cloudflare server. Choose "Cloudflare" below, or one block could block every visitor.', 'keel-speed-security' ) );
	} elseif ( ! $behind_cf && $behind_prox && 'remote_addr' === $source ) {
		keel_admin_notice( 'warn', __( 'Requests arrive through a proxy. If your host uses a load balancer, choose "Proxy or load balancer" below.', 'keel-speed-security' ) );
	} else {
		keel_admin_notice( 'ok', sprintf( /* translators: %s: IP */ __( 'Detected your IP as %s. If that matches your real address, this is set up correctly.', 'keel-speed-security' ), keel_client_ip() ) );
	}
}



// Hardening.

function keel_panel_health() {
	$checks = keel_security_checks();
	$passed = count( array_filter( wp_list_pluck( $checks, 'ok' ) ) );
	/* translators: 1: passed, 2: total */
	keel_admin_card_open( __( 'Checklist', 'keel-speed-security' ), 'check-circle', sprintf( __( '%1$d of %2$d basics in place', 'keel-speed-security' ), $passed, count( $checks ) ) );
	keel_admin_checks( $checks );
	keel_admin_card_close();

	$popups = array(
		'keel-fix-names' => 'keel_health_popup_names',
		'keel-fix-admin' => 'keel_health_popup_admin',
	);
	foreach ( $checks as $check ) {
		if ( ! $check['ok'] && isset( $check['popup'], $popups[ $check['popup'] ] ) ) {
			call_user_func( $popups[ $check['popup'] ], $check['popup'] );
		}
	}
}

/**
 * Top of a "Fix" popup.
 *
 * @param string $id Popup ID.
 * @param string $icon Icon.
 * @param string $title Title.
 * @param string $text Text.
 */
function keel_health_popup_open( $id, $icon, $title, $text ) {
	?>
	<dialog class="st-adjust" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="<?php echo esc_attr( $id . '-title' ); ?>">
		<div class="st-adjust__form">
			<header class="st-adjust__head">
				<span class="st-adjust__icon"><?php echo wp_kses( keel_icon( $icon, 24 ), keel_allowed_html() ); ?></span>
				<div>
					<h2 id="<?php echo esc_attr( $id . '-title' ); ?>"><?php echo esc_html( $title ); ?></h2>
					<p><?php echo esc_html( $text ); ?></p>
				</div>
				<button type="button" class="st-modal__close" data-mp-dialog-close aria-label="<?php esc_attr_e( 'Close', 'keel-speed-security' ); ?>">&times;</button>
			</header>
	<?php
}

/**
 * A public name to suggest for an account: first and last name, or the nickname, or the site's team.
 *
 * @param WP_User $user User.
 * @return array { name, where it comes from }.
 */
function keel_health_suggest_name( $user ) {
	$full = trim( $user->first_name . ' ' . $user->last_name );
	if ( '' !== $full && 0 !== strcasecmp( $full, $user->user_login ) ) {
		return array( $full, __( 'From their first and last name.', 'keel-speed-security' ) );
	}
	if ( '' !== (string) $user->nickname && 0 !== strcasecmp( $user->nickname, $user->user_login ) && ! is_email( $user->nickname ) ) {
		return array( $user->nickname, __( 'From their nickname.', 'keel-speed-security' ) );
	}
	$site = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	/* translators: %s: site name */
	return array( '' === $site ? __( 'Website team', 'keel-speed-security' ) : sprintf( __( '%s team', 'keel-speed-security' ), $site ), __( 'Their profile has no full name. If they publish articles, type their full name.', 'keel-speed-security' ) );
}

/**
 * Popup: other public names.
 *
 * @param string $id Popup ID.
 */
function keel_health_popup_names( $id ) {
	keel_health_popup_open( $id, 'id-card', __( 'Choose public names', 'keel-speed-security' ), __( 'We filled in a suggestion for each account. Change any you like, then save.', 'keel-speed-security' ) );
	?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-fixnames">
				<input type="hidden" name="action" value="keel_health_names">
				<input type="hidden" name="_st_return" value="<?php echo esc_attr( keel_admin_url( 'hardening', 'health' ) ); ?>">
				<?php wp_nonce_field( 'keel_health_names' ); ?>
				<div class="st-adjust__body">
					<?php $can_save = false; ?>
					<?php foreach ( keel_exposed_logins() as $user ) : ?>
						<?php
						$allowed  = current_user_can( 'edit_user', $user->ID );
						$can_save = $can_save || $allowed;
						$suggest  = keel_health_suggest_name( $user );
						$field    = $id . '-' . $user->ID;
						?>
						<div class="st-fixname">
							<label for="<?php echo esc_attr( $field ); ?>">
								<?php /* translators: %s: login name */ ?>
								<span><?php echo esc_html( sprintf( __( 'Public name for %s', 'keel-speed-security' ), $user->user_login ) ); ?></span>
							</label>
							<?php if ( $allowed ) : ?>
								<input type="text" class="st-input" id="<?php echo esc_attr( $field ); ?>" name="names[<?php echo (int) $user->ID; ?>]" value="<?php echo esc_attr( $suggest[0] ); ?>" maxlength="100" autocomplete="off" data-login="<?php echo esc_attr( $user->user_login ); ?>" data-same="<?php esc_attr_e( 'This is the login name. Choose another public name.', 'keel-speed-security' ); ?>" aria-describedby="<?php echo esc_attr( $field . '-help' ); ?>">
								<span class="st-muted" id="<?php echo esc_attr( $field . '-help' ); ?>"><?php echo esc_html( $suggest[1] ); ?></span>
							<?php else : ?>
								<span class="st-muted"><?php esc_html_e( 'Only someone who can edit this account can change it.', 'keel-speed-security' ); ?></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<p class="st-adjust__note"><?php echo wp_kses( keel_icon( 'info', 15 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Login names and passwords stay the same. Names shown next to existing articles change too. Leave a field empty to keep that name.', 'keel-speed-security' ); ?></span></p>
				</div>
				<footer class="st-adjust__foot">
					<button type="button" class="st-btn" data-mp-dialog-close><?php esc_html_e( 'Cancel', 'keel-speed-security' ); ?></button>
					<?php if ( $can_save ) : ?>
						<button type="submit" class="st-btn st-btn--primary"><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Save names', 'keel-speed-security' ); ?></span></button>
					<?php endif; ?>
				</footer>
			</form>
		</div>
	</dialog>
	<?php
}

/**
 * Save the names from the popup. Only accounts from its list, and only public names.
 *
 * @param array $names User ID => name.
 * @return array { saved, error }.
 */
function keel_health_save_names( $names ) {
	$listed = array();
	foreach ( keel_exposed_logins() as $user ) {
		$listed[ $user->ID ] = $user;
	}
	$change = array();
	foreach ( $names as $id => $name ) {
		$user = $listed[ (int) $id ] ?? null;
		$name = is_string( $name ) ? trim( sanitize_text_field( $name ) ) : '';
		if ( ! $user || '' === $name || ! current_user_can( 'edit_user', $user->ID ) ) {
			continue;
		}
		if ( 0 === strcasecmp( $name, $user->user_login ) || is_email( $name ) ) {
			/* translators: %s: login name */
			return array( 0, sprintf( __( 'Nothing was saved: choose a public name for %s that is not the login name or an email address.', 'keel-speed-security' ), $user->user_login ) );
		}
		$change[ $user->ID ] = array( $user, mb_substr( $name, 0, 100 ) );
	}
	$saved = 0;
	foreach ( $change as $id => list( $user, $name ) ) {
		$data = array( 'ID' => $id, 'display_name' => $name );
		// Some themes show the nickname instead. WordPress fills it in with the login name.
		if ( 0 === strcasecmp( (string) $user->nickname, $user->user_login ) ) {
			$data['nickname'] = $name;
		}
		$result = wp_update_user( wp_slash( $data ) );
		if ( is_wp_error( $result ) ) {
			return array( $saved, $user->user_login . ': ' . $result->get_error_message() );
		}
		$saved++;
	}
	return array( $saved, '' );
}

/**
 * Popup: replace an account called "admin".
 *
 * @param string $id Popup ID.
 */
function keel_health_popup_admin( $id ) {
	$names = implode( ', ', wp_list_pluck( keel_risky_admin_users(), 'user_login' ) );
	/* translators: %s: login names */
	keel_health_popup_open( $id, 'id-card', sprintf( __( 'Replace the account %s', 'keel-speed-security' ), $names ), __( 'WordPress cannot rename a login, so you make a new account and move everything to it. It takes about two minutes.', 'keel-speed-security' ) );
	?>
			<div class="st-adjust__body">
				<ol class="st-fixsteps">
					<li><?php esc_html_e( 'Create a new Administrator with a login name that is hard to guess. It needs an email address no other account uses.', 'keel-speed-security' ); ?></li>
					<li><?php esc_html_e( 'Log out, then log in with the new account. Check that you can open this page.', 'keel-speed-security' ); ?></li>
					<li><?php esc_html_e( 'In Users, delete the old account. Choose "Attribute all content to" and pick the new account, or its pages and posts are deleted.', 'keel-speed-security' ); ?></li>
				</ol>
			</div>
			<footer class="st-adjust__foot">
				<button type="button" class="st-btn" data-mp-dialog-close><?php esc_html_e( 'Close', 'keel-speed-security' ); ?></button>
				<a class="st-btn" href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'Open Users', 'keel-speed-security' ); ?></a>
				<?php if ( current_user_can( 'create_users' ) ) : ?>
					<a class="st-btn st-btn--primary" href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Create the new account', 'keel-speed-security' ); ?></a>
				<?php endif; ?>
			</footer>
		</div>
	</dialog>
	<?php
}



// Monitoring.



/**
 * "Browse" button with a folder tree of checkboxes that adds and removes entries in a text field.
 *
 * @param string $for Field ID.
 * @param array  $browse { root: site | content, ext: "js,css" or "" for folders only }.
 * @param string $sep Line | space.
 */
function keel_admin_path_picker( $for, $browse, $sep = 'line' ) {
	$roots = array( 'site' => __( 'Site folder', 'keel-speed-security' ), 'content' => 'wp-content' );
	$root  = isset( $roots[ $browse['root'] ?? '' ] ) ? $browse['root'] : 'site';
	echo wp_kses( sprintf(
		'<div class="st-picker" data-picker data-for="%1$s" data-root="%2$s" data-ext="%3$s" data-sep="%4$s"><button type="button" class="st-btn st-btn--small" data-picker-open>%5$s<span>%6$s</span></button><div class="st-picker__panel" data-picker-panel hidden><div class="st-picker__head"><strong>%7$s</strong><span class="st-muted">%8$s</span></div><ul class="st-picker__tree" data-picker-tree></ul></div></div>',
		esc_attr( $for ),
		esc_attr( $root ),
		esc_attr( (string) ( $browse['ext'] ?? '' ) ),
		esc_attr( 'space' === $sep ? 'space' : 'line' ),
		keel_icon( 'folder', 14 ),
		esc_html__( 'Browse', 'keel-speed-security' ),
		esc_html( $roots[ $root ] ),
		esc_html__( 'Tick folders or files to add them. Ticking a folder covers everything inside it.', 'keel-speed-security' )
	), keel_allowed_html() );
}

// Folder browser for the picker: names only, inside the chosen root, never above it.
add_action(
	'wp_ajax_keel_paths_browse',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$roots = array( 'site' => untrailingslashit( keel_wp_dir() ), 'content' => untrailingslashit( keel_content_dir() ) );
		$root  = isset( $_POST['root'], $roots[ $_POST['root'] ] ) ? $roots[ sanitize_key( $_POST['root'] ) ] : $roots['site'];
		$dir   = isset( $_POST['dir'] ) ? trim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $_POST['dir'] ) ) ), '/' ) : '';
		$exts  = isset( $_POST['ext'] ) ? array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['ext'] ) ) ) ) ) : array();

		$base = realpath( $root );
		$path = realpath( $root . ( '' === $dir ? '' : '/' . $dir ) );
		if ( false === $base || false === $path || ! is_dir( $path ) || ( $path !== $base && 0 !== strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $base ) ) ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Folder not found.', 'keel-speed-security' ) ), 404 );
		}

		$dirs  = array();
		$files = array();
		$skip  = array( 'node_modules', '.git', '.svn', 'vendor' === $dir ? '' : '__never__' );
		foreach ( (array) @scandir( $path ) as $name ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( '' === $name || '.' === $name[0] || in_array( $name, $skip, true ) ) {
				continue;
			}
			$rel = ( '' === $dir ? '' : $dir . '/' ) . $name;
			if ( is_dir( $path . '/' . $name ) ) {
				$dirs[] = array( 'name' => $name, 'path' => $rel, 'dir' => true );
			} elseif ( $exts && in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), $exts, true ) ) {
				$files[] = array( 'name' => $name, 'path' => $rel, 'dir' => false );
			}
			if ( count( $dirs ) + count( $files ) >= 500 ) {
				break;
			}
		}
		wp_send_json_success( array( 'items' => array_merge( $dirs, $files ) ) );
	}
);

function keel_panel_software() {
	if ( ! keel_setting( 'updates_check_enabled' ) ) {
		return;
	}

	$items   = keel_software_status();
	$error   = (string) get_option( 'keel_wpscan_error', '' );
	$actions = ''
		. '<a class="st-btn st-btn--small" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . keel_icon( 'refresh', 14 ) . '<span>' . esc_html__( 'Updates', 'keel-speed-security' ) . '</span></a>';

	keel_admin_card_open(
		__( 'Installed software', 'keel-speed-security' ),
		'package',
		keel_setting( 'wpscan_token' ) ? __( 'Known vulnerabilities from WPScan, checked daily.', 'keel-speed-security' ) : __( 'WordPress, plugins and themes installed on this site, with their updates.', 'keel-speed-security' ),
		$actions
	);

	if ( $error ) {
		keel_admin_notice( 'warn', $error );
	}
	$soft_error = get_transient( 'keel_software_error' );
	if ( $soft_error ) {
		delete_transient( 'keel_software_error' );
		keel_admin_notice( 'bad', (string) $soft_error );
	}

	usort(
		$items,
		function ( $a, $b ) {
			return ( count( $b['vulns'] ) * 10 + (int) $b['outdated'] ) <=> ( count( $a['vulns'] ) * 10 + (int) $a['outdated'] );
		}
	);
	?>
	<div class="st-table-wrap">
		<table class="st-table">
			<thead><tr><th><?php esc_html_e( 'Name', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Installed', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Latest', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Status', 'keel-speed-security' ); ?></th><th></th></tr></thead>
			<tbody>
				<?php foreach ( $items as $item ) : ?>
					<tr>
						<td><span class="st-soft__name"><span class="st-soft__ic st-soft__ic--<?php echo esc_attr( $item['type'] ); ?>"><?php echo wp_kses( keel_icon( 'core' === $item['type'] ? 'layout' : ( 'theme' === $item['type'] ? 'image' : 'plug' ), 16 ), keel_allowed_html() ); ?></span><span><strong><?php echo esc_html( $item['name'] ); ?></strong><br><span class="st-muted"><?php echo esc_html( ucfirst( $item['type'] ) . ( $item['active'] ? '' : ' · ' . __( 'inactive', 'keel-speed-security' ) ) ); ?></span></span></span></td>
						<td><?php echo esc_html( $item['installed'] ); ?></td>
						<td><?php echo esc_html( $item['latest'] ); ?></td>
						<td>
							<?php foreach ( $item['vulns'] as $vuln ) : ?>
								<span class="st-issue st-issue--error" title="<?php echo esc_attr( $vuln['fixed_in'] ? sprintf( /* translators: %s: version */ __( 'Fixed in %s', 'keel-speed-security' ), $vuln['fixed_in'] ) : __( 'No fix yet', 'keel-speed-security' ) ); ?>"><?php echo esc_html( $vuln['title'] ); ?></span>
							<?php endforeach; ?>
							<?php if ( $item['outdated'] ) : ?>
								<span class="st-issue st-issue--warn"><?php esc_html_e( 'Update available', 'keel-speed-security' ); ?></span>
							<?php elseif ( ! $item['vulns'] ) : ?>
								<span class="st-issue st-issue--ok"><?php esc_html_e( 'Up to date', 'keel-speed-security' ); ?></span>
							<?php endif; ?>
							<?php if ( ! $item['active'] && 'core' !== $item['type'] ) : ?>
								<span class="st-issue st-issue--info"><?php esc_html_e( 'Delete if unused', 'keel-speed-security' ); ?></span>
							<?php endif; ?>
						</td>
						<td><div class="st-soft__actions"><?php keel_software_buttons( $item ); ?></div></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
	keel_admin_card_close();
}

/**
 * Search, filter and page through a log channel, with CSV export.
 *
 * @param string $channel Security | activity | email.
 * @param array  $location [ category, section ] this panel lives in.
 * @param string $clear Tool action that empties the log ('' = none).
 */
/**
 * Tabs for a log: groups of event types, each with an icon.
 *
 * @param string $channel Channel.
 * @return array Key => { label, icon, types[] } (types empty = everything else)
 */
function keel_admin_log_groups( $channel ) {
	if ( 'security' !== $channel ) {
		return array();
	}
	return array(
		'logins'   => array( __( 'Logins', 'keel-speed-security' ), 'login', array( 'login_ok', 'new_device' ) ),
		'failed'   => array( __( 'Failed logins', 'keel-speed-security' ), 'key', array( 'login_failed', '2fa_failed', '2fa_mistake', 'login_hidden' ) ),
		'blocked'  => array( __( 'Blocked', 'keel-speed-security' ), 'ban', array( 'lockout', 'blocked', 'botcheck', 'country_block', 'blocklist', 'username_block' ) ),
		'system'   => array( __( 'Errors & backups', 'keel-speed-security' ), 'alert', array( 'php_fatal', 'backup', 'backup_failed', 'password_forced', 'idle_logout' ) ),
		'probes'   => array( __( 'File probes', 'keel-speed-security' ), 'folder', array( 'probe' ) ),
		'forms'    => array( __( 'Form spam', 'keel-speed-security' ), 'mail', array( 'form_spam' ) ),
		'floods'   => array( __( 'Too many requests', 'keel-speed-security' ), 'zap', array( 'rate_limit' ) ),
		'attacks'  => array( __( 'Attacks', 'keel-speed-security' ), 'shield', array( 'waf_block', 'waf_log' ) ),
		'files'    => array( __( 'File changes', 'keel-speed-security' ), 'file-check', array( 'integrity', 'scan_alert', 'malware_found', 'malware_cleaned' ) ),
		'accounts' => array( __( 'Accounts', 'keel-speed-security' ), 'id-card', array( 'new_admin', 'admin_outside', 'host_admin', 'host_admin_login', '2fa_enabled', '2fa_disabled', 'user_locked', 'account_attacked', 'magic_sent', 'magic_login', 'untrusted_login', 'device_trusted', 'session_refused', 'session_hijack', 'password_expired', 'tool' ) ),
		'hub'      => array( __( 'Hub', 'keel-speed-security' ), 'cloud', array( 'hub_refused', 'hub_bans' ) ),
		'other'    => array( __( 'Other', 'keel-speed-security' ), 'list', array() ),
	);
}

/**
 * Icon for a security event type (from its log group).
 *
 * @param string $type Event type.
 * @return string
 */
function keel_admin_log_icon( $type ) {
	foreach ( keel_admin_log_groups( 'security' ) as $group ) {
		if ( in_array( $type, $group[2], true ) ) {
			$own = array( 'login_ok' => 'check-circle', 'backup' => 'hard-drive', 'backup_failed' => 'hard-drive', 'hub_bans' => 'cloud', 'tool' => 'wrench' );
			return $own[ $type ] ?? $group[1];
		}
	}
	return 'activity';
}

function keel_admin_log_browser( $channel, $location, $clear = '' ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
	$search = isset( $_GET['log_s'] ) ? sanitize_text_field( wp_unslash( $_GET['log_s'] ) ) : '';
	$type   = isset( $_GET['log_type'] ) ? sanitize_key( $_GET['log_type'] ) : '';
	$page   = isset( $_GET['log_page'] ) ? max( 1, absint( $_GET['log_page'] ) ) : 1;
	$group  = isset( $_GET['log_group'] ) ? sanitize_key( $_GET['log_group'] ) : '';
	$range  = isset( $_GET['log_range'] ) ? sanitize_key( $_GET['log_range'] ) : '';
	$flat   = 'security' !== $channel || ! empty( $_GET['log_flat'] );
	// phpcs:enable

	$groups = keel_admin_log_groups( $channel );
	$group  = isset( $groups[ $group ] ) ? $group : '';
	$ranges = array( '' => __( 'Any time', 'keel-speed-security' ), '24h' => __( 'Last 24 hours', 'keel-speed-security' ), '7d' => __( 'Last 7 days', 'keel-speed-security' ), '30d' => __( 'Last 30 days', 'keel-speed-security' ) );
	$range  = isset( $ranges[ $range ] ) ? $range : '';
	$since  = array( '' => 0, '24h' => time() - DAY_IN_SECONDS, '7d' => time() - WEEK_IN_SECONDS, '30d' => time() - 30 * DAY_IN_SECONDS )[ $range ];

	// Types of every named group (for "Other").
	$named = array();
	foreach ( $groups as $g ) {
		$named = array_merge( $named, $g[2] );
	}
	$query = array( 'search' => $search, 'type' => $type, 'since' => $since, 'page' => $page, 'per_page' => 50 );
	if ( $group ) {
		if ( $groups[ $group ][2] ) {
			$query['types'] = $groups[ $group ][2];
		} else {
			$query['not_types'] = $named;
		}
	}

	$result = $flat ? keel_log_query( $channel, $query ) : keel_log_by_address( $query );
	$pages  = max( 1, (int) ceil( $result['total'] / 50 ) );
	$types  = keel_log_types( $channel );
	if ( $group ) {
		$types = array_values( array_filter( $types, function ( $one ) use ( $groups, $group, $named ) { return $groups[ $group ][2] ? in_array( $one, $groups[ $group ][2], true ) : ! in_array( $one, $named, true ); } ) );
	}

	$actions = ''
		. ( $clear && $result['total'] ? keel_admin_tool_button_html( $clear, __( 'Clear', 'keel-speed-security' ), 'small danger' ) : '' );

	/* translators: %s: count */
	$summary = $flat ? sprintf( _n( '%s entry', '%s entries', $result['total'], 'keel-speed-security' ), number_format_i18n( $result['total'] ) ) : __( 'One row per address, with the last thing it did. Click a row to see everything else.', 'keel-speed-security' );
	keel_admin_card_open( __( 'Entries', 'keel-speed-security' ), 'file-text', $summary, $actions );

	if ( $groups ) {
		$counts = keel_log_type_counts( $channel, $since );
		$link   = function ( $key ) use ( $location, $search, $range, $channel, $flat ) {
			return keel_admin_url( $location[0], $location[1], array_filter( array( 'log_group' => $key, 'log_s' => $search, 'log_range' => $range, 'log_flat' => 'security' === $channel && $flat ? 1 : 0 ) ) );
		};
		echo '<nav class="st-logtabs" aria-label="' . esc_attr__( 'Event types', 'keel-speed-security' ) . '">';
		echo wp_kses( sprintf( '<a class="st-logtab%1$s" href="%2$s">%3$s<span>%4$s</span><b>%5$s</b></a>', '' === $group ? ' is-active' : '', esc_url( $link( '' ) ), keel_icon( 'grid', 15 ), esc_html__( 'All', 'keel-speed-security' ), esc_html( number_format_i18n( array_sum( $counts ) ) ) ), keel_allowed_html() );
		foreach ( $groups as $key => $g ) {
			$n = 0;
			foreach ( $counts as $one => $c ) {
				$n += ( $g[2] ? in_array( $one, $g[2], true ) : ! in_array( $one, $named, true ) ) ? $c : 0;
			}
			if ( ! $n && 'other' === $key ) {
				continue;
			}
			echo wp_kses( sprintf( '<a class="st-logtab st-logtab--%1$s%2$s" href="%3$s">%4$s<span>%5$s</span><b>%6$s</b></a>', esc_attr( $key ), $key === $group ? ' is-active' : '', esc_url( $link( $key ) ), keel_icon( $g[1], 15 ), esc_html( $g[0] ), esc_html( number_format_i18n( $n ) ) ), keel_allowed_html() );
		}
		echo '</nav>';
	}
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="st-logfilter">
		<?php if ( $group ) : ?>
			<input type="hidden" name="log_group" value="<?php echo esc_attr( $group ); ?>">
		<?php endif; ?>
		<?php if ( 'security' === $channel && $flat ) : ?>
			<input type="hidden" name="log_flat" value="1">
		<?php endif; ?>
		<?php if ( $groups ) : ?>
			<select class="st-input" name="log_range" onchange="this.form.submit()">
				<?php foreach ( $ranges as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $range, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<input type="hidden" name="page" value="<?php echo esc_attr( KEEL_ADMIN_SLUG ); ?>">
		<input type="hidden" name="cat" value="<?php echo esc_attr( $location[0] ); ?>">
		<input type="hidden" name="section" value="<?php echo esc_attr( $location[1] ); ?>">
		<input type="search" class="st-input" name="log_s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search user, IP, text...', 'keel-speed-security' ); ?>">
		<?php if ( count( $types ) > 1 ) : ?>
			<select class="st-input" name="log_type">
				<option value=""><?php esc_html_e( 'All events', 'keel-speed-security' ); ?></option>
				<?php foreach ( $types as $one ) : ?>
					<option value="<?php echo esc_attr( $one ); ?>" <?php selected( $type, $one ); ?>><?php echo esc_html( keel_admin_log_label( $channel, $one )[1] ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<button type="submit" class="st-btn"><?php echo wp_kses( keel_icon( 'search', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Filter', 'keel-speed-security' ); ?></span></button>
		<?php if ( $search || $type || $range ) : ?>
			<a class="st-btn" href="<?php echo esc_url( keel_admin_url( $location[0], $location[1], array_filter( array( 'log_group' => $group, 'log_flat' => 'security' === $channel && $flat ? 1 : 0 ) ) ) ); ?>"><?php esc_html_e( 'Reset', 'keel-speed-security' ); ?></a>
		<?php endif; ?>
		<?php if ( 'security' === $channel ) : ?>
			<a class="st-btn" href="<?php echo esc_url( keel_admin_url( $location[0], $location[1], array_filter( array( 'log_group' => $group, 'log_s' => $search, 'log_type' => $type, 'log_range' => $range, 'log_flat' => $flat ? 0 : 1 ) ) ) ); ?>"><?php echo $flat ? esc_html__( 'Group by address', 'keel-speed-security' ) : esc_html__( 'Show every entry', 'keel-speed-security' ); ?></a>
		<?php endif; ?>
	</form>
	<?php
	keel_admin_log_rows( $channel, $result['rows'] );

	if ( $pages > 1 ) {
		echo '<div class="st-pager">';
		for ( $n = 1; $n <= $pages; $n++ ) {
			if ( $n > 3 && $n < $pages - 2 && abs( $n - $page ) > 2 ) {
				if ( 4 === $n || $pages - 3 === $n ) {
					echo '<span class="st-muted">&hellip;</span>';
				}
				continue;
			}
			$url = keel_admin_url( $location[0], $location[1], array_filter( array( 'log_s' => $search, 'log_type' => $type, 'log_group' => $group, 'log_range' => $range, 'log_flat' => 'security' === $channel && $flat ? 1 : 0, 'log_page' => $n ) ) );
			printf( '<a class="st-chip%s" href="%s">%d</a>', $n === $page ? ' is-active' : '', esc_url( $url ), (int) $n );
		}
		echo '</div>';
	}

	keel_admin_card_close();
}

/**
 * Log rows as a table.
 *
 * @param string   $channel Channel.
 * @param object[] $rows Rows from keel_log_query().
 * @param bool     $compact Fewer columns (dashboard).
 */
function keel_admin_log_rows( $channel, $rows, $compact = false ) {
	if ( ! $rows ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'Nothing logged yet.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
		return;
	}

	$when = function ( $row ) {
		return '<span title="' . esc_attr( wp_date( 'Y-m-d H:i:s', (int) $row->created ) ) . '">' . esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'keel-speed-security' ), human_time_diff( (int) $row->created ) ) ) . '</span>';
	};
	$ip = function ( $row ) use ( $channel ) {
		if ( '' === $row->ip && 'security' === $channel ) {
			return '<span class="st-muted">' . esc_html__( 'This site', 'keel-speed-security' ) . '</span>';
		}
		return $row->ip ? '<code>' . esc_html( $row->ip ) . '</code>' . ( (int) $row->anonymized ? ' <span class="st-muted" title="' . esc_attr__( 'Anonymised for privacy', 'keel-speed-security' ) . '">*</span>' : '' ) : '-';
	};
	?>
	<div class="st-table-wrap">
		<table class="st-table<?php echo 'security' === $channel && ! $compact ? ' st-logtable' : ''; ?>">
			<thead>
				<tr>
					<?php if ( 'activity' === $channel ) : ?>
						<th><?php esc_html_e( 'What', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Details', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Who', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'When', 'keel-speed-security' ); ?></th>
					<?php elseif ( 'email' === $channel ) : ?>
						<th><?php esc_html_e( 'Result', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'To', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Subject', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'When', 'keel-speed-security' ); ?></th><?php if ( ! $compact ) : ?><th></th><?php endif; ?>
					<?php else : ?>
						<th><?php esc_html_e( 'Event', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'User', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'IP', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'When', 'keel-speed-security' ); ?></th>
						<?php if ( ! $compact ) : ?><th><?php esc_html_e( 'Details', 'keel-speed-security' ); ?></th><?php endif; ?>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$label = keel_admin_log_label( $channel, $row->type );
					$more  = ! $compact && (int) ( $row->group_n ?? 1 ) > 1;
					?>
					<tr<?php echo $more ? ' class="st-logip" data-log-ip="' . esc_attr( $row->ip ) . '"' : ''; ?>>
						<?php if ( 'activity' === $channel ) : ?>
							<td><strong><?php echo esc_html( $row->message ); ?></strong></td>
							<td class="st-muted"><?php echo esc_html( $row->extra['object'] ?? '' ); ?></td>
							<td><?php echo esc_html( $row->username ?: '-' ); ?><br><?php echo wp_kses( $ip( $row ), keel_allowed_html() ); ?></td>
							<td><?php echo wp_kses( $when( $row ), keel_allowed_html() ); ?></td>
						<?php elseif ( 'email' === $channel ) : ?>
							<td><span class="st-issue st-issue--<?php echo esc_attr( $label[0] ); ?>"><?php echo esc_html( $label[1] ); ?></span><br><span class="st-muted"><?php echo esc_html( strtoupper( (string) ( $row->extra['via'] ?? '' ) ) . ( empty( $row->extra['backup'] ) ? '' : ' · ' . __( 'backup', 'keel-speed-security' ) ) ); ?></span><?php echo ( ! empty( $row->extra['opens'] ) || ! empty( $row->extra['clicks'] ) ) && function_exists( 'keel_mail_track_summary' ) ? '<br><span class="st-muted">' . esc_html( keel_mail_track_summary( $row->extra ) ) . '</span>' : ''; ?></td>
							<td><?php echo esc_html( $row->extra['to'] ?? '' ); ?></td>
							<td><?php echo esc_html( $row->message ); ?><?php echo ! empty( $row->extra['error'] ) ? '<br><span class="st-muted">' . esc_html( $row->extra['error'] ) . '</span>' : ''; ?></td>
							<td><?php echo wp_kses( $when( $row ), keel_allowed_html() ); ?></td>
							<?php if ( ! $compact ) : ?>
								<td>
									<a class="st-btn st-btn--small" href="<?php echo esc_url( keel_mail_view_url( (int) $row->id ) ); ?>" target="_blank" rel="noopener" data-mp-modal><?php echo wp_kses( keel_icon( 'eye', 14 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'View', 'keel-speed-security' ); ?></span></a>
								</td>
							<?php endif; ?>
						<?php else : ?>
							<td><span class="st-evt st-evt--<?php echo esc_attr( $label[0] ); ?>"><span class="st-evt__ic"><?php echo wp_kses( keel_icon( keel_admin_log_icon( $row->type ), 15 ), keel_allowed_html() ); ?></span><?php echo esc_html( $label[1] ); ?></span></td>
							<td><?php echo esc_html( $row->username ?: '-' ); ?></td>
							<td>
								<?php if ( $more ) : ?>
									<button type="button" class="st-logip__open" aria-expanded="false" data-log-ip-open><?php echo wp_kses( keel_icon( 'chevron', 14 ) . $ip( $row ), keel_allowed_html() ); ?><span class="st-logip__n"><?php echo esc_html( number_format_i18n( $row->group_n ) ); ?><span class="screen-reader-text"> <?php esc_html_e( 'entries', 'keel-speed-security' ); ?></span></span></button>
								<?php else : ?>
									<?php echo wp_kses( $ip( $row ), keel_allowed_html() ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo wp_kses( $when( $row ), keel_allowed_html() ); ?></td>
							<?php if ( ! $compact ) : ?>
								<td class="st-muted">
									<?php echo esc_html( keel_log_text( $row ) ); ?>
									<?php if ( ! empty( $row->refused ) && 'blocked' !== $row->type ) : ?>
										<?php /* translators: 1: count, 2: time */ ?>
										<br><strong class="st-logip__refused"><?php echo esc_html( sprintf( _n( '%1$s request refused (latest %2$s ago)', '%1$s requests refused (latest %2$s ago)', $row->refused, 'keel-speed-security' ), number_format_i18n( $row->refused ), human_time_diff( $row->refused_at ) ) ); ?></strong>
									<?php endif; ?>
								</td>
							<?php endif; ?>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

// Everything one address did (security log, opened with its row).
add_action(
	'wp_ajax_keel_log_address',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$ip   = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		$page = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			wp_send_json_error( null, 400 );
		}
		$result = keel_log_query( 'security', array( 'ip' => $ip, 'page' => $page, 'per_page' => 50, 'refused_last' => true ) );
		ob_start();
		if ( 1 === $page ) {
			$ban = keel_firewall_row( $ip );
			if ( $ban && (int) $ban->until > time() ) {
				$since = wp_date( 'j M Y, H:i', (int) $ban->created );
				echo '<p class="st-logip__ban">' . wp_kses( keel_icon( 'ban', 15 ), keel_allowed_html() ) . '<span><strong>';
				if ( (int) $ban->permanent ) {
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Banned for good on %s', 'keel-speed-security' ), $since ) );
				} else {
					/* translators: 1: date, 2: date */
					echo esc_html( sprintf( __( 'Blocked on %1$s, until %2$s', 'keel-speed-security' ), $since, wp_date( 'j M Y, H:i', (int) $ban->until ) ) );
				}
				echo '</strong> ' . esc_html( '(' . keel_firewall_reason_label( $ban->reason ) . ') ' . $ban->detail ) . '</span></p>';
			}
			echo '<ul class="st-logip__list">';
		}
		foreach ( $result['rows'] as $row ) {
			$label = keel_admin_log_label( 'security', $row->type );
			echo '<li><time>' . esc_html( wp_date( 'j M Y, H:i:s', (int) $row->created ) ) . '</time>';
			echo '<span class="st-issue st-issue--' . esc_attr( $label[0] ) . '">' . esc_html( $label[1] ) . '</span>';
			echo '<span>' . ( $row->username ? '<strong>' . esc_html( $row->username ) . '</strong> ' : '' ) . esc_html( keel_log_text( $row ) );
			if ( ! empty( $row->extra['last'] ) && ! empty( $row->extra['path'] ) ) {
				/* translators: %s: path */
				echo ' <span class="st-muted">' . esc_html( sprintf( __( 'First: %s', 'keel-speed-security' ), $row->extra['path'] ) ) . '</span>';
			}
			echo '</span></li>';
		}
		if ( 1 === $page ) {
			echo '</ul>';
		}
		wp_send_json_success( array( 'html' => ob_get_clean(), 'more' => $result['total'] > $page * 50 ) );
	}
);

function keel_panel_activity() {
	keel_admin_log_browser( 'activity', array( 'monitoring', 'activity' ), 'keel_clear_activity' );
}

function keel_panel_security_log() {
	keel_admin_log_browser( 'security', array( 'monitoring', 'security_log' ), 'keel_clear_log' );
}

function keel_panel_report() {
	$next = wp_next_scheduled( KEEL_REPORT_CRON );
	$text = $next
		/* translators: 1: date, 2: recipients */
		? sprintf( __( 'Next one: %1$s, to %2$s.', 'keel-speed-security' ), wp_date( 'l j M, H:i', $next ), implode( ', ', keel_report_recipients() ) )
		: __( 'Turned off.', 'keel-speed-security' );

	keel_admin_card_open( __( 'This week so far', 'keel-speed-security' ), 'mail', $text, keel_admin_tool_button_html( 'keel_report_now', __( 'Send a test', 'keel-speed-security' ), 'small', 'mail' ) );
	echo '<pre class="st-code">' . esc_html( keel_report_body() ) . '</pre>';
	keel_admin_card_close();
}

// Speed: caches.

function keel_panel_page_cache() {
	$status = (string) get_option( 'keel_page_cache_status', 'off' );
	$host   = keel_host_cache();
	$stats  = keel_cache_stats( keel_cache_dir( 'page' ) );

	$messages = array(
		'host'         => array( 'info', sprintf( /* translators: %s: name */ __( '%s already caches pages on this site, so this cache stays off. That is the best setup.', 'keel-speed-security' ), $host ) ),
		'conflict'     => array( 'bad', __( 'Another plugin already uses wp-content/advanced-cache.php. Remove that plugin\'s page cache first.', 'keel-speed-security' ) ),
		'not_writable' => array( 'bad', __( 'WordPress cannot write to the wp-content folder, so the cache could not be installed.', 'keel-speed-security' ) ),
		'wp_config'    => array( 'bad', __( 'Add this line near the top of wp-config.php, then click "Check again": define( \'WP_CACHE\', true );', 'keel-speed-security' ) ),
	);

	if ( $host && ! keel_setting( 'page_cache_enabled' ) ) {
		keel_admin_notice( 'info', sprintf( /* translators: %s: name */ __( '%s already caches pages here, so you can leave this off.', 'keel-speed-security' ), $host ) );
	}
	if ( keel_headless() ) {
		keel_admin_notice( 'info', __( 'Headless mode is on: visitors use your front end, so the REST API cache matters more than this page cache.', 'keel-speed-security' ) );
	}

	$actions = keel_admin_tool_button_html( 'keel_cache_clear', __( 'Clear cache', 'keel-speed-security' ), 'small', 'trash' );
	if ( keel_setting( 'page_cache_enabled' ) && ( 'on' !== $status || ! keel_page_cache_active() ) ) {
		$actions .= keel_admin_tool_button_html( 'keel_page_cache_sync', __( 'Check again', 'keel-speed-security' ), 'small', 'refresh' );
	}

	keel_admin_card_open( __( 'Status', 'keel-speed-security' ), 'rocket', '', $actions );

	if ( keel_page_cache_active() ) {
		keel_admin_notice( 'ok', __( 'Running. Pages are saved on the first visit and served from the cache after that.', 'keel-speed-security' ) );
	} elseif ( isset( $messages[ $status ] ) && keel_setting( 'page_cache_enabled' ) ) {
		keel_admin_notice( $messages[ $status ][0], $messages[ $status ][1] );
	} elseif ( function_exists( 'keel_page_cache_problem' ) && keel_page_cache_problem() ) {
		keel_admin_notice( 'bad', keel_page_cache_problem() );
	}
	?>
	<div class="st-stats">
		<div class="st-stat"><span class="st-stat__value"><?php echo esc_html( number_format_i18n( $stats['files'] ) ); ?></span><span class="st-stat__label"><?php esc_html_e( 'Pages cached', 'keel-speed-security' ); ?></span></div>
		<div class="st-stat"><span class="st-stat__value"><?php echo esc_html( size_format( $stats['bytes'] ) ?: '0 B' ); ?></span><span class="st-stat__label"><?php esc_html_e( 'Disk space', 'keel-speed-security' ); ?></span></div>
		<div class="st-stat"><span class="st-stat__value"><?php echo esc_html( (int) keel_setting( 'page_cache_lifetime' ) ); ?>h</span><span class="st-stat__label"><?php esc_html_e( 'Kept for', 'keel-speed-security' ); ?></span></div>
	</div>
	<p class="st-muted" style="margin:14px 0 0;"><?php esc_html_e( 'Cached pages are sent before WordPress loads, so the firewall\'s blocklists and country rules apply to uncached pages only. Login, wp-admin and forms are never cached and stay fully protected.', 'keel-speed-security' ); ?></p>
	<?php
	keel_admin_card_close();

}

function keel_panel_browser_cache() {
	$server = keel_server_type();
	$test   = get_transient( 'keel_browser_cache_test' );

	$actions = keel_setting( 'browser_cache_enabled' ) ? keel_admin_tool_button_html( 'keel_browser_cache_apply', __( 'Write & test', 'keel-speed-security' ), 'small', 'play' ) : '';
	/* translators: %s: server */
	keel_admin_card_open( __( 'Status', 'keel-speed-security' ), 'hard-drive', sprintf( __( 'Web server: %s.', 'keel-speed-security' ), ucfirst( $server ) ), $actions );

	if ( 'nginx' === $server ) {
		echo '<p>' . esc_html__( 'nginx ignores .htaccess. Most nginx hosts already do this; otherwise add these lines inside the server { } block:', 'keel-speed-security' ) . '</p>';
		echo '<pre class="st-code">' . esc_html( keel_browser_cache_nginx() ) . '</pre>';
	} elseif ( 'other' === $server ) {
		keel_admin_notice( 'warn', __( 'The web server type could not be detected, so nothing was written.', 'keel-speed-security' ) );
	}

	if ( is_array( $test ) ) {
		keel_admin_checks(
			array(
				array(
					/* translators: %s: header */
					'label' => sprintf( __( 'Files are cached by browsers (Cache-Control: %s)', 'keel-speed-security' ), $test['cache_control'] ?: '-' ),
					'todo'  => __( 'Browsers do not keep the files', 'keel-speed-security' ),
					'ok'    => false !== strpos( $test['cache_control'], 'max-age' ),
					'help'  => __( 'The rules may not be active yet, or the server could not request itself.', 'keel-speed-security' ),
				),
				array(
					/* translators: %s: encoding */
					'label' => sprintf( __( 'Files are compressed (%s)', 'keel-speed-security' ), $test['encoding'] ?: __( 'none', 'keel-speed-security' ) ),
					'todo'  => __( 'Files are not compressed', 'keel-speed-security' ),
					'ok'    => in_array( $test['encoding'], array( 'gzip', 'br' ), true ),
					'help'  => __( 'Ask your host to enable mod_deflate or Brotli.', 'keel-speed-security' ),
				),
			)
		);
	} elseif ( ! keel_setting( 'browser_cache_enabled' ) ) {
		echo '<p class="st-muted">' . esc_html__( 'Turn it on below. A "Write & test" button then checks the result.', 'keel-speed-security' ) . '</p>';
	}

	keel_admin_card_close();
}



function keel_panel_database() {
	$items = keel_db_items();
	$size  = keel_db_size();
	$last  = (array) get_option( 'keel_db_cleanup_last', array() );
	$total = array_sum( wp_list_pluck( $items, 'count' ) ) - $items['trash_posts']['count'];

	$actions = ( $total ? keel_admin_tool_button_html( 'keel_db_clean', __( 'Clean everything', 'keel-speed-security' ), 'small primary', 'trash', array( 'item' => 'all' ) ) : '' )
		. ( $size['overhead'] > MB_IN_BYTES ? keel_admin_tool_button_html( 'keel_db_optimize', __( 'Optimize tables', 'keel-speed-security' ), 'small', 'database' ) : '' );

	$text = sprintf(
		/* translators: 1: size, 2: tables */
		__( 'Database size %1$s in %2$d tables.', 'keel-speed-security' ),
		size_format( $size['size'] ),
		$size['tables']
	);
	if ( ! empty( $last['time'] ) ) {
		/* translators: 1: time ago, 2: count */
		$text .= ' ' . sprintf( __( 'Last automatic cleanup %1$s ago removed %2$d items.', 'keel-speed-security' ), human_time_diff( $last['time'] ), (int) $last['removed'] );
	}

	keel_admin_card_open( __( 'What can be removed', 'keel-speed-security' ), 'database', $text, $actions );
	?>
	<div class="st-table-wrap">
		<table class="st-table">
			<thead><tr><th><?php esc_html_e( 'Item', 'keel-speed-security' ); ?></th><th class="num"><?php esc_html_e( 'Count', 'keel-speed-security' ); ?></th><th></th></tr></thead>
			<tbody>
				<?php foreach ( $items as $key => $item ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $item['label'] ); ?></strong><br><span class="st-muted"><?php echo esc_html( $item['help'] ); ?></span></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $item['count'] ) ); ?></td>
						<td class="num">
							<?php
							if ( $item['count'] ) {
								keel_admin_tool_button( 'keel_db_clean', __( 'Clean', 'keel-speed-security' ), 'small', '', array( 'item' => $key ) );
							} else {
								echo wp_kses( keel_admin_pill( 'ok', __( 'Clean', 'keel-speed-security' ) ), keel_allowed_html() );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
	keel_admin_card_close();
}

// Site tools.

function keel_panel_email() {
	$error = get_transient( 'keel_smtp_error' );
	if ( $error ) {
		delete_transient( 'keel_smtp_error' );
	}

	$mode    = keel_mail_mode();
		$text = keel_mail_state()[2];
	$actions = keel_admin_tool_button_html( 'keel_smtp_test', __( 'Send test email', 'keel-speed-security' ), 'small primary', 'mail' );

	keel_admin_card_open( __( 'Status', 'keel-speed-security' ), 'mail', $text, $actions );
	if ( $error ) {
		keel_admin_notice( 'bad', $error );
	}
	keel_admin_card_close();

	keel_mail_dns_card();


	if ( keel_setting( 'email_log' ) ) {
		keel_admin_log_browser( 'email', array( 'tools', 'email' ), 'keel_email_log_clear' );
	}
}

function keel_panel_redirects() {
	$redirects = keel_redirects();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefill only.
	$prefill = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
	$prefill_to = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefill only.

	keel_admin_card_open( __( 'Add a redirect', 'keel-speed-security' ), 'shuffle', __( 'Use addresses without the domain, like /old-page. End both with * to move a whole section: /blog/* to /news/*.', 'keel-speed-security' ) );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-redirect-form">
		<input type="hidden" name="action" value="keel_redirect_add">
		<?php wp_nonce_field( 'keel_redirect_add' ); ?>
		<label><span><?php esc_html_e( 'Old address', 'keel-speed-security' ); ?></span><input type="text" class="st-input" name="from" value="<?php echo esc_attr( $prefill ); ?>" placeholder="/old-page" required></label>
		<label><span><?php esc_html_e( 'New address', 'keel-speed-security' ); ?></span><input type="text" class="st-input" name="to" value="<?php echo esc_attr( $prefill_to ); ?>" placeholder="/new-page or https://..." required></label>
		<label><span><?php esc_html_e( 'Type', 'keel-speed-security' ); ?></span>
			<select class="st-input" name="code">
				<option value="301"><?php esc_html_e( 'Permanent (301)', 'keel-speed-security' ); ?></option>
				<option value="302"><?php esc_html_e( 'Temporary (302)', 'keel-speed-security' ); ?></option>
			</select>
		</label>
		<button type="submit" class="st-btn st-btn--primary"><?php esc_html_e( 'Add', 'keel-speed-security' ); ?></button>
	</form>
	<?php
	keel_admin_card_close();

	keel_redirect_problems_card();

	keel_admin_card_open( __( 'Redirects', 'keel-speed-security' ), 'shuffle', sprintf( /* translators: %d: count */ _n( '%d redirect', '%d redirects', count( $redirects ), 'keel-speed-security' ), count( $redirects ) ) );
	if ( ! $redirects ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'info', 18 ) . esc_html__( 'No redirects yet.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
	} else {
		?>
		<div class="st-table-wrap">
			<table class="st-table">
				<thead><tr><th><?php esc_html_e( 'From', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'To', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Type', 'keel-speed-security' ); ?></th><th class="num"><?php esc_html_e( 'Used', 'keel-speed-security' ); ?></th><th></th></tr></thead>
				<tbody>
					<?php foreach ( $redirects as $redirect ) : ?>
						<tr>
							<td><code><?php echo esc_html( $redirect['from'] ); ?></code></td>
							<td><code><?php echo esc_html( $redirect['to'] ); ?></code></td>
							<td><?php echo (int) $redirect['code']; ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $redirect['hits'] ) ); ?><?php echo $redirect['last'] ? '<br><span class="st-muted">' . esc_html( human_time_diff( $redirect['last'] ) ) . '</span>' : ''; ?></td>
							<td class="num"><?php keel_admin_tool_button( 'keel_redirect_delete', __( 'Delete', 'keel-speed-security' ), 'small danger', '', array( 'from' => $redirect['from'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
	keel_admin_card_close();

	if ( ! keel_setting( 'log_404' ) ) {
		return;
	}

	global $wpdb;
	$all   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY hits DESC, last_seen DESC LIMIT 2000', keel_table( '404' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$total = count( $all );
	$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

	// Sort every address into the tabs it belongs to (one address can be in several).
	$tabs = array(
		'all'    => array( __( 'All', 'keel-speed-security' ), __( 'Every missing address, the most visited first.', 'keel-speed-security' ) ),
		'own'    => array( __( 'Broken links on your site', 'keel-speed-security' ), __( 'Your own pages link to these addresses. Fix the link in that page, or add a redirect. These matter most.', 'keel-speed-security' ) ),
		'people' => array( __( 'Visitors', 'keel-speed-security' ), __( 'Opened in a normal browser. Bots can pretend to be browsers too: a visit that "came from" a real page is almost always a person, a direct one often is not.', 'keel-speed-security' ) ),
		'search' => array( __( 'Search engines', 'keel-speed-security' ), __( 'Google, Bing and others still know these addresses. If the page moved, add a redirect so the ranking moves with it; if it is gone for good, nothing to do: they stop asking after a while.', 'keel-speed-security' ) ),
		'tools'  => array( __( 'Tests & previews', 'keel-speed-security' ), __( 'Speed tests, link previews in chat apps and monitors. Usually files they look for by habit (/llms.txt, /.well-known/...). Safe to ignore.', 'keel-speed-security' ) ),
		'bots'   => array( __( 'Bots & scanners', 'keel-speed-security' ), __( 'Scripts, AI and SEO crawlers and scanners guessing addresses. Nothing to fix: guesses that look like attacks are blocked by the firewall and not listed here.', 'keel-speed-security' ) ),
	);
	$counts = array_fill_keys( array_keys( $tabs ), 0 );
	$rows   = array();
	foreach ( $all as $row ) {
		$row->agents_list = keel_404_agents( $row );
		$row->kinds       = array( 'all' => 1 );
		foreach ( $row->agents_list as $agent ) {
			$row->kinds[ (string) ( $agent[2] ?? 'people' ) ] = 1;
		}
		foreach ( array_keys( keel_404_sources( $row ) ) as $url ) {
			if ( '' !== (string) $url && strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) === $host ) {
				$row->kinds['own'] = 1;
			}
		}
		foreach ( array_keys( $row->kinds ) as $kind ) {
			if ( isset( $counts[ $kind ] ) ) {
				$counts[ $kind ]++;
			}
		}
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view switch only.
	$view = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : 'all';
	$view = isset( $tabs[ $view ] ) ? $view : 'all';
	foreach ( $all as $row ) {
		if ( isset( $row->kinds[ $view ] ) && count( $rows ) < 100 ) {
			$rows[] = $row;
		}
	}

	$actions = ''
		. ( $total ? keel_admin_tool_button_html( 'keel_404_clear', __( 'Clear', 'keel-speed-security' ), 'small danger' ) : '' );
	/* translators: %s: count */
	keel_admin_card_open( __( 'Pages not found', 'keel-speed-security' ), 'search', sprintf( __( '%s missing addresses. Open "Details" on a row to see who asked for it and from where.', 'keel-speed-security' ), number_format_i18n( $total ) ), $actions );

	echo '<div class="st-filter st-404__tabs" id="st-404" role="tablist">';
	foreach ( $tabs as $key => $tab ) {
		if ( 'all' !== $key && ! $counts[ $key ] ) {
			continue;
		}
		echo '<a role="tab" class="st-chip' . ( $key === $view ? ' is-active' : '' ) . '" aria-selected="' . ( $key === $view ? 'true' : 'false' ) . '" href="' . esc_url( keel_admin_url( 'tools', 'redirects', 'all' === $key ? array() : array( 'view' => $key ) ) . '#st-404' ) . '">' . esc_html( $tab[0] . ' ' . number_format_i18n( $counts[ $key ] ) ) . '</a>';
	}
	echo '</div>';
	echo '<p class="st-muted st-404__about">' . esc_html( $tabs[ $view ][1] ) . '</p>';

	if ( ! $rows ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'No missing pages logged.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
	} else {
		?>
		<div class="st-table-wrap">
			<table class="st-table st-404">
				<thead><tr><th><?php esc_html_e( 'Address', 'keel-speed-security' ); ?></th><th class="num"><?php esc_html_e( 'Visits', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Who', 'keel-speed-security' ); ?></th><th></th></tr></thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td class="st-404__path">
								<code><?php echo esc_html( $row->path ); ?></code>
								<br><span class="st-muted"><?php echo esc_html( sprintf( /* translators: %s: time */ __( 'last %s ago', 'keel-speed-security' ), human_time_diff( (int) $row->last_seen ) ) ); ?></span>
								<details class="st-404__details">
									<summary><?php esc_html_e( 'Details', 'keel-speed-security' ); ?></summary>
									<dl>
										<?php if ( ! empty( $row->first_seen ) ) : ?>
											<dt><?php esc_html_e( 'First visit', 'keel-speed-security' ); ?></dt><dd><?php echo esc_html( wp_date( 'j M Y, H:i', (int) $row->first_seen ) ); ?></dd>
										<?php endif; ?>
										<dt><?php esc_html_e( 'Last visit', 'keel-speed-security' ); ?></dt><dd><?php echo esc_html( wp_date( 'j M Y, H:i', (int) $row->last_seen ) ); ?></dd>
										<?php if ( ! empty( $row->last_url ) ) : ?>
											<dt><?php esc_html_e( 'Full address asked for', 'keel-speed-security' ); ?></dt><dd class="st-404__full"><?php echo esc_html( $row->last_url ); ?></dd>
										<?php endif; ?>
										<dt><?php esc_html_e( 'Came from', 'keel-speed-security' ); ?></dt><dd><?php keel_404_sources_html( $row ); ?></dd>
										<?php if ( ! empty( $row->last_agent ) ) : ?>
											<dt><?php esc_html_e( 'Last browser string', 'keel-speed-security' ); ?></dt><dd class="st-404__full"><?php echo esc_html( $row->last_agent ); ?></dd>
										<?php endif; ?>
									</dl>
								</details>
							</td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $row->hits ) ); ?></td>
							<td class="st-404__who">
								<?php foreach ( array_slice( $row->agents_list, 0, 4, true ) as $label => $agent ) : ?>
									<div><span class="st-pill st-pill--<?php echo esc_attr( array( 'people' => 'ok', 'search' => 'info', 'tools' => 'off', 'bots' => 'warn' )[ $agent[2] ?? 'people' ] ?? 'off' ); ?>"><?php echo esc_html( array( 'people' => __( 'Visitor', 'keel-speed-security' ), 'search' => __( 'Search engine', 'keel-speed-security' ), 'tools' => __( 'Test', 'keel-speed-security' ), 'bots' => __( 'Bot', 'keel-speed-security' ) )[ $agent[2] ?? 'people' ] ?? '' ); ?></span> <?php echo esc_html( $label ); ?> <span class="st-muted">&times;<?php echo (int) $agent[0]; ?></span></div>
								<?php endforeach; ?>
								<?php if ( isset( $row->kinds['own'] ) ) : ?>
									<div><span class="st-pill st-pill--bad"><?php esc_html_e( 'Broken link', 'keel-speed-security' ); ?></span> <?php esc_html_e( 'linked from your own site', 'keel-speed-security' ); ?></div>
								<?php endif; ?>
							</td>
							<td class="num st-404__actions">
								<?php $suggest = ''; ?>
								<?php if ( $suggest ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-inline-form">
										<input type="hidden" name="action" value="keel_redirect_add">
										<?php wp_nonce_field( 'keel_redirect_add' ); ?>
										<input type="hidden" name="from" value="<?php echo esc_attr( $row->path ); ?>">
										<input type="hidden" name="to" value="<?php echo esc_attr( $suggest ); ?>">
										<input type="hidden" name="code" value="301">
										<button type="submit" class="st-btn st-btn--small st-btn--primary" title="<?php esc_attr_e( 'Suggested: the existing page whose address looks most alike', 'keel-speed-security' ); ?>"><?php echo esc_html( sprintf( /* translators: %s: address */ __( 'Redirect to %s', 'keel-speed-security' ), $suggest ) ); ?></button>
									</form>
								<?php endif; ?>
								<a class="st-btn st-btn--small" href="<?php echo esc_url( keel_admin_url( 'tools', 'redirects', array( 'from' => $row->path ) ) ); ?>"><?php echo esc_html( $suggest ? __( 'Other page...', 'keel-speed-security' ) : __( 'Redirect', 'keel-speed-security' ) ); ?></a>
								<?php keel_admin_tool_button( 'keel_404_delete', __( 'Remove', 'keel-speed-security' ), 'small', '', array( 'path' => $row->path, 'view' => 'all' === $view ? '' : $view ) ); ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
	keel_admin_card_close();
}

/**
 * Plain words for a "came from" address that is not a public web page.
 *
 * @param string $url Address.
 * @return string Empty for normal pages.
 */
function keel_404_source_note( $url ) {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( '' === $host ) {
		return '';
	}
	if ( 'localhost' === $host || false === strpos( $host, '.' ) ) {
		return __( 'the name of a single computer, not a website: someone ran a tool (often a speed test) on their own PC', 'keel-speed-security' );
	}
	if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		return __( 'a computer on a private network, not a website', 'keel-speed-security' );
	}
	if ( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $host ) {
		return __( 'one of your own pages: the broken link is there', 'keel-speed-security' );
	}
	if ( preg_match( '/(^|\.)(google|bing|duckduckgo|yahoo|yandex|baidu|ecosia)\./', $host ) ) {
		return __( 'a search engine (they never send the search words)', 'keel-speed-security' );
	}
	return '';
}

/**
 * "Came from" list: every full address that linked to a missing page, with visits.
 *
 * @param object $row 404 row.
 */
function keel_404_sources_html( $row ) {
	$sources = function_exists( 'keel_404_sources' ) ? keel_404_sources( $row ) : array();
	if ( ! $sources ) {
		echo '<span class="st-muted">-</span>';
		return;
	}
	foreach ( $sources as $url => $source ) {
		$url   = (string) $url;
		$count = (int) $source[0];
		echo '<div class="st-404__source">';
		if ( '' === $url ) {
			echo '<span>' . esc_html__( 'Direct', 'keel-speed-security' ) . '</span> <span class="st-muted">' . esc_html__( '(no page sent: typed in, a bookmark, an app, or a bot)', 'keel-speed-security' ) . '</span>';
		} else {
			$note = keel_404_source_note( $url );
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
			if ( $note ) {
				echo ' <span class="st-muted">(' . esc_html( $note ) . ')</span>';
			}
		}
		/* translators: 1: visits, 2: time */
		echo ' <span class="st-muted">&middot; ' . esc_html( $count ? sprintf( _n( '%1$s visit, last %2$s ago', '%1$s visits, last %2$s ago', $count, 'keel-speed-security' ), number_format_i18n( $count ), human_time_diff( (int) $source[1] ) ) : __( 'before the full list was kept', 'keel-speed-security' ) ) . '</span>';
		echo '</div>';
	}
}

function keel_panel_maintenance() {
	if ( keel_setting( 'maintenance_enabled' ) ) {
		keel_admin_notice( 'warn', __( 'Maintenance mode is ON. Visitors see the "back soon" page; you see the normal site because you are logged in.', 'keel-speed-security' ) );
	}
	if ( keel_setting( 'maintenance_whitelist' ) && keel_ip_list( 'ip_whitelist' ) ) {
		/* translators: %d: count */
		keel_admin_notice( 'info', sprintf( _n( '%d address on the "Always allow" list also sees the real site.', '%d addresses on the "Always allow" list also see the real site.', count( keel_ip_list( 'ip_whitelist' ) ), 'keel-speed-security' ), count( keel_ip_list( 'ip_whitelist' ) ) ) );
	}
}

function keel_panel_comments() {
	$counts = wp_count_comments();
	if ( ! $counts->total_comments ) {
		return;
	}
	keel_admin_notice(
		'info',
		sprintf(
			/* translators: 1: approved, 2: pending, 3: spam */
			__( 'The database holds %1$s approved, %2$s pending and %3$s spam comments. Turning comments off hides them; spam can be removed in Speed > Database cleanup.', 'keel-speed-security' ),
			number_format_i18n( $counts->approved ),
			number_format_i18n( $counts->moderated ),
			number_format_i18n( $counts->spam )
		)
	);
}

// Caching.

function keel_panel_caching() {
	$page   = keel_cache_stats( keel_cache_dir( 'page' ) );
	$rest   = keel_cache_stats( keel_cache_dir( 'rest' ) );
	$assets = keel_cache_stats( keel_cache_dir( 'assets' ) );
	$last   = (int) get_option( 'keel_caches_cleared' );
	$host   = keel_host_cache();

	$text = $last
		/* translators: %s: time */
		? sprintf( __( 'Last cleared by hand %s ago. Caches also clear themselves whenever content or settings change.', 'keel-speed-security' ), human_time_diff( $last ) )
		: __( 'Caches clear themselves whenever content or settings change.', 'keel-speed-security' );

	$button = '<a class="st-btn st-btn--primary" href="' . esc_url( keel_clear_all_url( keel_admin_url( 'caching' ) ) ) . '">' . keel_icon( 'refresh', 16 ) . '<span>' . esc_html__( 'Clear all caches', 'keel-speed-security' ) . '</span></a>';

	keel_admin_card_open( __( 'All caches', 'keel-speed-security' ), 'cache', $text, $button );

	if ( $host ) {
		/* translators: %s: name */
		keel_admin_notice( 'info', sprintf( __( '%s also caches this site. "Clear all caches" clears it too.', 'keel-speed-security' ), $host ) );
	}
	?>
	<div class="st-stats">
		<div class="st-stat"><span class="st-stat__value"><?php echo esc_html( number_format_i18n( $page['files'] ) ); ?></span><span class="st-stat__label"><?php esc_html_e( 'Pages cached', 'keel-speed-security' ); ?></span></div>
		<div class="st-stat"><span class="st-stat__value"><?php echo esc_html( number_format_i18n( $rest['files'] ) ); ?></span><span class="st-stat__label"><?php esc_html_e( 'REST answers cached', 'keel-speed-security' ); ?></span></div>
		<div class="st-stat"><span class="st-stat__value"><?php echo esc_html( number_format_i18n( $assets['files'] ) ); ?></span><span class="st-stat__label"><?php esc_html_e( 'Minified files', 'keel-speed-security' ); ?></span></div>
		<div class="st-stat"><span class="st-stat__value"><?php echo esc_html( size_format( $page['bytes'] + $rest['bytes'] + $assets['bytes'] ) ?: '0 B' ); ?></span><span class="st-stat__label"><?php esc_html_e( 'Disk space', 'keel-speed-security' ); ?></span></div>
	</div>
	<p class="st-muted" style="margin:14px 0 0;"><?php esc_html_e( 'The same button is in the toolbar at the top of every wp-admin screen.', 'keel-speed-security' ); ?></p>
	<?php
	keel_admin_card_close();
}

// Speed: minify.


// Setup.

/**
 * Radio cards (wizard).
 *
 * @param string $name Field name.
 * @param array  $options Value => [ icon, title, text ].
 * @param string $checked Selected value.
 */
function keel_admin_radio_cards( $name, $options, $checked ) {
	echo '<div class="st-cards">';
	foreach ( $options as $value => $option ) {
		echo wp_kses( sprintf(
			'<label class="st-card-choice"><input type="radio" name="%1$s" value="%2$s" %3$s><span class="st-card-choice__body"><span class="st-tile__icon">%4$s</span><strong>%5$s</strong><span>%6$s</span></span></label>',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( $checked, $value, false ),
			keel_icon( $option[0], 20 ),
			esc_html( $option[1] ),
			esc_html( $option[2] )
		), keel_allowed_html() );
	}
	echo '</div>';
}

function keel_panel_wizard() {
	$done = (int) get_option( 'keel_wizard_done' );
	if ( $done ) {
		/* translators: %s: time */
		keel_admin_notice( 'info', sprintf( __( 'Quick setup was completed %s ago. Running it again only changes the settings it covers.', 'keel-speed-security' ), human_time_diff( $done ) ) );
	}
	$logo     = (int) keel_setting( 'site_logo' );
	$logo_url = $logo ? wp_get_attachment_image_url( $logo, 'medium' ) : '';
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-form">
		<input type="hidden" name="action" value="keel_wizard">
		<?php wp_nonce_field( 'keel_wizard' ); ?>

		<?php keel_admin_card_open( __( '1. What kind of site is this?', 'keel-speed-security' ), 'grid' ); ?>
		<?php
		keel_admin_radio_cards(
			'site_type',
			array(
				'business' => array( 'monitor', __( 'Business site', 'keel-speed-security' ), __( 'Pages about a company, services, contact. Fast and cached.', 'keel-speed-security' ) ),
				'blog'     => array( 'file-text', __( 'Blog or magazine', 'keel-speed-security' ), __( 'Regular posts, categories, comments allowed.', 'keel-speed-security' ) ),
				'shop'     => array( 'package', __( 'Online shop', 'keel-speed-security' ), __( 'WooCommerce: carts and checkout are never cached.', 'keel-speed-security' ) ),
				'headless' => array( 'plug', __( 'Headless', 'keel-speed-security' ), __( 'A separate front end reads content through the REST API.', 'keel-speed-security' ) ),
			),
			'business'
		);
		?>
		<?php keel_admin_card_close(); ?>

		<?php keel_admin_card_open( __( '2. How strict should security be?', 'keel-speed-security' ), 'shield' ); ?>
		<?php
		keel_admin_radio_cards(
			'security',
			array(
				'recommended' => array( 'check-circle', __( 'Recommended', 'keel-speed-security' ), __( 'Strong protection that never gets in the way of visitors or editors.', 'keel-speed-security' ) ),
				'strict'      => array( 'lock', __( 'Strict', 'keel-speed-security' ), __( 'Adds two-factor login and a secret login address. Best for sites with several editors.', 'keel-speed-security' ) ),
			),
			'recommended'
		);
		$keel_my_ip = keel_client_ip();
		if ( keel_ip_is_public( $keel_my_ip ) && ! keel_ip_in_list( $keel_my_ip, 'ip_whitelist' ) ) :
			?>
			<label class="st-agree" style="margin-top:14px">
				<input type="checkbox" name="allow_my_ip" value="1">
				<span>
					<?php
					/* translators: %s: IP address */
					echo esc_html( sprintf( __( 'Add my IP address (%s) to "Always allow"', 'keel-speed-security' ), $keel_my_ip ) );
					?>
					<small class="st-item__help" style="display:block"><?php esc_html_e( 'Strict settings can then never lock you out from here. Only tick it on a fixed connection (office or home), not on public Wi-Fi or mobile data. You can remove it any time in Firewall › Allow & block lists.', 'keel-speed-security' ); ?></small>
				</span>
			</label>
		<?php endif; ?>
		<?php keel_admin_card_close(); ?>

		<?php keel_admin_card_open( __( '3. How should the site appear in Google?', 'keel-speed-security' ), 'id-card' ); ?>
		<div class="st-items st-items--flat">
			<div class="st-item st-item--wide">
				<div class="st-item__text"><span class="st-item__label"><?php esc_html_e( 'Logo', 'keel-speed-security' ); ?></span><p class="st-item__help"><?php esc_html_e( 'Also shown on the login page.', 'keel-speed-security' ); ?></p></div>
				<div class="st-item__control">
					<div class="keel-media" data-mp-media>
						<input type="hidden" name="site_logo" value="<?php echo esc_attr( $logo ? $logo : '' ); ?>" data-mp-media-input>
						<div class="keel-media__preview" data-mp-media-preview><?php echo $logo_url ? '<img src="' . esc_url( $logo_url ) . '" alt="">' : ''; ?></div>
						<button type="button" class="st-btn st-btn--small" data-mp-media-choose data-title="<?php esc_attr_e( 'Logo', 'keel-speed-security' ); ?>"><?php esc_html_e( 'Choose image', 'keel-speed-security' ); ?></button>
						<button type="button" class="button-link keel-media__remove" data-mp-media-remove <?php echo $logo ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'keel-speed-security' ); ?></button>
					</div>
				</div>
			</div>
			<div class="st-item st-item--wide">
				<div class="st-item__text"><label class="st-item__label" for="keel-wiz-title"><?php esc_html_e( 'Homepage title', 'keel-speed-security' ); ?></label><p class="st-item__help"><?php esc_html_e( 'e.g. "Acme Studio | Branding and web design in Bucharest".', 'keel-speed-security' ); ?></p></div>
				<div class="st-item__control"><input type="text" class="st-input" id="keel-wiz-title" name="seo_default_title" value="<?php echo esc_attr( (string) keel_setting( 'seo_default_title' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></div>
			</div>
			<div class="st-item st-item--wide">
				<div class="st-item__text"><label class="st-item__label" for="keel-wiz-desc"><?php esc_html_e( 'Short description', 'keel-speed-security' ); ?></label><p class="st-item__help"><?php esc_html_e( 'About 155 characters: what the business does and for whom.', 'keel-speed-security' ); ?></p></div>
				<div class="st-item__control"><textarea class="st-input" id="keel-wiz-desc" name="seo_default_description" rows="3"><?php echo esc_textarea( (string) keel_setting( 'seo_default_description' ) ); ?></textarea></div>
			</div>
		</div>
		<?php keel_admin_card_close(); ?>

		<div class="st-savebar">
			<span class="st-muted"><?php esc_html_e( 'Applies the matching presets and your details. Nothing else is touched.', 'keel-speed-security' ); ?></span>
			<button type="submit" class="st-btn st-btn--primary"><?php echo wp_kses( keel_icon( 'wand', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Set up the site', 'keel-speed-security' ); ?></span></button>
		</div>
	</form>
	<?php
}



// SEO: bulk editor + instant indexing.



// SEO: breadcrumbs + AI.

function keel_panel_breadcrumbs() {
	keel_admin_card_open( __( 'Show breadcrumbs on the site', 'keel-speed-security' ), 'code', __( 'Use any of these in your theme or content. The structured data for Google is added automatically either way.', 'keel-speed-security' ) );
	?>
	<div class="st-howto">
		<div><strong><?php esc_html_e( 'Block editor', 'keel-speed-security' ); ?></strong><p class="st-muted"><?php esc_html_e( 'Add the "Breadcrumbs" block to a template or page.', 'keel-speed-security' ); ?></p></div>
		<div><strong><?php esc_html_e( 'Shortcode', 'keel-speed-security' ); ?></strong><pre class="st-code">[keel_breadcrumbs]</pre></div>
		<div><strong><?php esc_html_e( 'Theme file (PHP)', 'keel-speed-security' ); ?></strong><pre class="st-code">&lt;?php if ( function_exists( 'keel_breadcrumbs' ) ) { keel_breadcrumbs(); } ?&gt;</pre></div>
	</div>
	<?php
	$page = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 1, 'post_parent__not_in' => array( 0 ), 'fields' => 'ids' ) );
	if ( $page ) {
		$trail = array_merge( array( (string) keel_setting( 'breadcrumbs_home' ) ?: __( 'Home', 'keel-speed-security' ) ), array_map( 'get_the_title', array_reverse( get_post_ancestors( $page[0] ) ) ), array( get_the_title( $page[0] ) ) );
		/* translators: %s: example trail */
		echo '<p class="st-muted" style="margin:14px 0 0;">' . esc_html( sprintf( __( 'Example from your site: %s', 'keel-speed-security' ), implode( ' ' . keel_setting( 'breadcrumbs_separator' ) . ' ', $trail ) ) ) . '</p>';
	}
	keel_admin_card_close();
}

function keel_panel_ai() {
	$blocked = keel_ai_blocked_bots();
	$bots    = keel_ai_bots();

	$actions = '<a class="st-btn st-btn--small" href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">' . keel_icon( 'external', 14 ) . '<span>robots.txt</span></a>';

	keel_admin_card_open( __( 'Who may read the site', 'keel-speed-security' ), 'bot', '', $actions );
	?>
	<div class="st-table-wrap">
		<table class="st-table">
			<thead><tr><th><?php esc_html_e( 'Crawler', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Company', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Purpose', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Access', 'keel-speed-security' ); ?></th></tr></thead>
			<tbody>
				<?php
				$kinds = array(
					'training'  => __( 'Trains AI models', 'keel-speed-security' ),
					'search'    => __( 'AI search (can send visitors)', 'keel-speed-security' ),
					'assistant' => __( 'Fetches pages a user asked about', 'keel-speed-security' ),
				);
				foreach ( $bots as $agent => $bot ) :
					$is_blocked = in_array( $agent, $blocked, true );
					?>
					<tr>
						<td><code><?php echo esc_html( $agent ); ?></code></td>
						<td><?php echo esc_html( $bot['company'] ); ?></td>
						<td class="st-muted"><?php echo esc_html( $kinds[ $bot['kind'] ] ); ?></td>
						<td><?php echo wp_kses( keel_admin_pill( $is_blocked ? 'bad' : 'ok', $is_blocked ? __( 'Blocked', 'keel-speed-security' ) : __( 'Allowed', 'keel-speed-security' ) ), keel_allowed_html() ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
	keel_admin_card_close();
}

// Email: Connect with Google.


// Field: country picker.


function keel_panel_forms() {
	global $wpdb;
	$week = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE channel = 'security' AND type = 'form_spam' AND created > %d", keel_table( 'log' ), time() - WEEK_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$actions = '<a class="st-btn st-btn--small" href="' . esc_url( keel_admin_url( 'monitoring', 'security_log', array( 'log_group' => 'forms' ) ) ) . '">' . keel_icon( 'file-text', 14 ) . '<span>' . esc_html__( 'Refused messages', 'keel-speed-security' ) . '</span></a>';
	/* translators: %d: count */
	keel_admin_card_open( __( 'Forms on this site', 'keel-speed-security' ), 'message', sprintf( _n( '%d spam message stopped in the last 7 days.', '%d spam messages stopped in the last 7 days.', $week, 'keel-speed-security' ), $week ), $actions );
	echo '<ul class="st-list">';
	$targets = function_exists( 'keel_forms_targets' ) ? keel_forms_targets() : array();
	foreach ( $targets as $key => $target ) {
		$on = function_exists( 'keel_forms_target_on' ) && keel_forms_target_on( $key );
		if ( ! $target[1] ) {
			$pill = keel_admin_pill( 'info', __( 'Not installed', 'keel-speed-security' ) );
		} else {
			$pill = $on ? keel_admin_pill( 'ok', __( 'Protected', 'keel-speed-security' ) ) : keel_admin_pill( 'warn', __( 'Not protected', 'keel-speed-security' ) );
		}
		echo wp_kses( '<li>' . $pill . ' <span>' . esc_html( $target[0] ) . '</span></li>', keel_allowed_html() );
	}
	echo '</ul>';
	$captcha = function_exists( 'keel_forms_captcha' ) ? keel_forms_captcha() : '';
	keel_admin_card_close();
}



function keel_panel_backups() {
	$list    = keel_backups();
	$running = get_transient( 'keel_backup_running' );
	$pro     = false;
	$kinds = array(
		'full'    => __( 'Full site (everything)', 'keel-speed-security' ),
		'db'      => __( 'Database', 'keel-speed-security' ),
		'files'   => __( 'Files (wp-content)', 'keel-speed-security' ),
		'plugins' => __( 'Plugins', 'keel-speed-security' ),
		'themes'  => __( 'Themes', 'keel-speed-security' ),
		'uploads' => __( 'Uploads (media)', 'keel-speed-security' ),
		'incr'    => __( 'Incremental (changed files)', 'keel-speed-security' ),
	);
	ob_start();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-backup__make">
		<?php if ( keel_network_mode() ) : ?>
			<input type="hidden" name="_keel_network" value="1">
		<?php endif; ?>
		<input type="hidden" name="action" value="keel_backup_now">
		<?php wp_nonce_field( 'keel_backup_now' ); ?>
		<label class="screen-reader-text" for="st-backup-kind"><?php esc_html_e( 'What to back up', 'keel-speed-security' ); ?></label>
		<select name="kind" id="st-backup-kind">
			<?php foreach ( $kinds as $key => $name ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $pro ? 'full' : 'db', $key ); ?> <?php disabled( ! $pro && 'db' !== $key ); ?>><?php echo esc_html( $name . ( ! $pro && 'db' !== $key ? ' (Pro)' : '' ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="st-btn st-btn--small st-btn--primary"><?php echo wp_kses( keel_icon( 'hard-drive', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Create backup', 'keel-speed-security' ); ?></span></button>
	</form>
	<?php
	$buttons = (string) ob_get_clean();
	$buttons .= $list ? '<button type="button" class="st-btn st-btn--small" data-keel-step="keel_backup_health_step" data-keel-log="st-health-log">' . keel_icon( 'check-circle', 16 ) . '<span>' . esc_html__( 'Check backups', 'keel-speed-security' ) . '</span></button>' : '';
	$text = isset( $text ) ? $text : __( 'Keel backs up the database when you press the button.', 'keel-speed-security' );
	keel_admin_card_open( __( 'Backups', 'keel-speed-security' ), 'hard-drive', $text, $buttons );
	echo '<ol class="st-log" id="st-health-log" hidden></ol>';
	$job = null;
	if ( $running && ! $job ) {
		keel_admin_notice( 'info', __( 'A backup is running in the background. Reload this page in a minute.', 'keel-speed-security' ) );
	}
	if ( ! $list ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'info', 18 ) . esc_html__( 'No backups yet.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
		keel_admin_card_close();
		return;
	}

	// Tabs: one per kind that has backups.
	$tabs = array(
		'all'     => __( 'All', 'keel-speed-security' ),
		'full'    => __( 'Full site', 'keel-speed-security' ),
		'db'      => __( 'Database', 'keel-speed-security' ),
		'files'   => __( 'Files', 'keel-speed-security' ),
		'plugins' => __( 'Plugins', 'keel-speed-security' ),
		'themes'  => __( 'Themes', 'keel-speed-security' ),
		'uploads' => __( 'Uploads', 'keel-speed-security' ),
		'updates' => __( 'Before updates', 'keel-speed-security' ),
	);
	$tab_of = function ( $item ) {
		return in_array( $item['kind'], array( 'plugin', 'theme' ), true ) ? 'updates' : $item['kind'];
	};
	$counts = array_fill_keys( array_keys( $tabs ), 0 );
	foreach ( $list as $item ) {
		$counts['all']++;
		$key = $tab_of( $item );
		if ( isset( $counts[ $key ] ) ) {
			$counts[ $key ]++;
		}
	}
	$view = isset( $_GET['bview'] ) ? sanitize_key( wp_unslash( $_GET['bview'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to show.
	$view = isset( $tabs[ $view ] ) && $counts[ $view ] ? $view : 'all';
	echo '<div class="st-backup__tabs" id="st-backups" role="tablist">';
	foreach ( $tabs as $key => $name ) {
		if ( 'all' !== $key && ! $counts[ $key ] ) {
			continue;
		}
		echo '<a role="tab" class="st-segtab' . ( $key === $view ? ' is-active' : '' ) . '" aria-selected="' . ( $key === $view ? 'true' : 'false' ) . '" href="' . esc_url( keel_admin_url( 'tools', 'backups', 'all' === $key ? array() : array( 'bview' => $key ) ) . '#st-backups' ) . '">' . esc_html( $name ) . '<span class="st-segtab__n">' . esc_html( number_format_i18n( $counts[ $key ] ) ) . '</span></a>';
	}
	echo '</div>';

	$cloud = (bool) array_filter( wp_list_pluck( $list, 'remote' ) );
	$confirm = array(
		'db'      => __( 'Replace the whole database with this backup? Everything changed since then (orders, posts, users, settings) is lost. A backup of the current database is made first.', 'keel-speed-security' ),
		'full'    => __( 'Put the whole site back as it was in this backup: every file and the database? Everything changed since then is lost (files added since stay). wp-config.php and Keel itself are left as they are. A full backup of the current site is made first.', 'keel-speed-security' ),
		'files'   => __( 'Write the files from this backup over the current ones? Files added since stay. wp-config.php and Keel itself are left as they are. A files backup is made first.', 'keel-speed-security' ),
		'plugins' => __( 'Put every plugin back as it was in this backup? Plugins added since stay. Keel itself is left as it is. A plugins backup is made first.', 'keel-speed-security' ),
		'themes'  => __( 'Put every theme back as it was in this backup? A themes backup is made first.', 'keel-speed-security' ),
		'uploads' => __( 'Put the uploaded files back as they were in this backup? Files added since stay. An uploads backup is made first.', 'keel-speed-security' ),
		'plugin'  => __( 'Undo the update: put this plugin back as it was? A copy of the current version is made first.', 'keel-speed-security' ),
		'theme'   => __( 'Undo the update: put this theme back as it was? A copy of the current version is made first.', 'keel-speed-security' ),
		'incr'    => __( 'Put the whole site back as it was at this backup: every file and the database? Keel uses each earlier backup of its run. Everything changed since then is lost (files added since stay). wp-config.php and Keel itself are left as they are. A full backup of the current site is made first.', 'keel-speed-security' ),
	);
	?>
	<div class="st-table-wrap">
		<table class="st-table st-backup">
			<thead><tr><th><?php esc_html_e( 'Backup', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Made', 'keel-speed-security' ); ?></th><th class="num"><?php esc_html_e( 'Size', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Emailed', 'keel-speed-security' ); ?></th><?php if ( $cloud ) : ?><th><?php esc_html_e( 'Cloud copy', 'keel-speed-security' ); ?></th><?php endif; ?><th></th></tr></thead>
			<tbody>
				<?php foreach ( $list as $item ) : ?>
					<?php
					if ( 'all' !== $view && $tab_of( $item ) !== $view ) {
						continue;
					}
					$link_live = (int) ( $item['link_until'] ?? 0 ) > time();
					?>
					<tr>
						<td><strong><?php echo esc_html( keel_backup_kind_label( $item['kind'] ) ); ?></strong> <?php echo wp_kses( ! empty( $item['keep'] ) ? '<span class="st-keep">' . keel_icon( 'lock', 11 ) . esc_html__( 'Kept', 'keel-speed-security' ) . '</span>' : '', keel_allowed_html() ); ?><br><span class="st-muted"><?php echo esc_html( keel_backup_row_note( $item ) ); ?></span></td>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $item['time'] ) ); ?><br><span class="st-muted"><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'keel-speed-security' ), human_time_diff( (int) $item['time'] ) ) ); ?></span></td>
						<td class="num"><?php echo esc_html( size_format( (int) $item['size'] ) ); ?><?php echo wp_kses( keel_backup_health_pill( $item ), keel_allowed_html() ); ?></td>
						<td class="st-backup__mail">
							<?php if ( ! empty( $item['emailed'] ) ) : ?>
								<span class="st-backup__sent"><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><?php esc_html_e( 'Sent', 'keel-speed-security' ); ?></span><br>
								<span class="st-muted">
									<?php
									echo esc_html( wp_date( 'j M, H:i', (int) $item['emailed'] ) . ' · ' );
									if ( 'link' === ( $item['emailed_how'] ?? '' ) ) {
										/* translators: %s: date */
										echo esc_html( $link_live ? sprintf( __( 'link until %s', 'keel-speed-security' ), wp_date( 'j M', (int) $item['link_until'] ) ) : __( 'link expired', 'keel-speed-security' ) );
									} else {
										esc_html_e( 'attached', 'keel-speed-security' );
									}
									?>
								</span>
							<?php else : ?>
								<span class="st-backup__unsent" title="<?php esc_attr_e( 'Not emailed', 'keel-speed-security' ); ?>"><?php echo wp_kses( keel_icon( 'circle', 16 ), keel_allowed_html() ); ?><span class="st-muted"><?php esc_html_e( 'Not sent', 'keel-speed-security' ); ?></span></span>
							<?php endif; ?>
						</td>
						<?php if ( $cloud ) : ?>
							<td>
								<?php
								echo wp_kses( keel_backup_cloud_pills( $item ), keel_allowed_html() );
								?>
							</td>
						<?php endif; ?>
						<td class="st-backup__actions">
							<div class="st-backup__btns">
								<?php $parts = keel_backup_item_files( $item ); ?>
								<?php foreach ( $parts as $n => $part ) : ?>
									<a class="st-btn st-btn--small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=keel_backup_download&file=' . rawurlencode( $part ) ), 'keel_backup_download_' . $part ) ); ?>"><?php echo wp_kses( keel_icon( 'download', 16 ), keel_allowed_html() ); ?><span><?php echo esc_html( count( $parts ) > 1 ? sprintf( /* translators: %d: part */ __( 'Part %d', 'keel-speed-security' ), $n + 1 ) : __( 'Download', 'keel-speed-security' ) ); ?></span></a>
								<?php endforeach; ?>
								<?php keel_admin_tool_button( 'keel_backup_email', empty( $item['emailed'] ) ? __( 'Email', 'keel-speed-security' ) : __( 'Email again', 'keel-speed-security' ), 'small', 'mail', array( 'file' => $item['file'] ) ); ?>
								<?php keel_admin_tool_button( 'keel_backup_keep', empty( $item['keep'] ) ? __( 'Keep forever', 'keel-speed-security' ) : __( 'Stop keeping', 'keel-speed-security' ), 'small', 'lock', array( 'file' => $item['file'] ) ); ?>
								<?php keel_admin_tool_button( 'keel_backup_delete', __( 'Delete', 'keel-speed-security' ), 'small danger', '', array( 'file' => $item['file'] ), __( 'Delete this backup (also from cloud storage)?', 'keel-speed-security' ) ); ?>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<p class="st-muted"><?php esc_html_e( 'Restore writes the backup over the current files (files added since stay) and makes a backup of the current state first. Without Keel Pro: download the zip and upload its folders over the old ones by FTP or your host\'s file manager.', 'keel-speed-security' ); ?></p>
	<?php
	keel_admin_card_close();
}

/**
 * The small grey line under a backup's kind.
 *
 * @param array $item Backup.
 * @return string
 */
function keel_backup_row_note( $item ) {
	$bits = array( str_replace( '-', ' ', (string) $item['label'] ) );
	if ( 'incr' === $item['kind'] ) {
		/* translators: %s: count */
		$bits[] = '' === (string) ( $item['prev'] ?? '' ) ? __( 'start of a run', 'keel-speed-security' ) : sprintf( _n( '%s changed file', '%s changed files', (int) ( $item['changed'] ?? 0 ), 'keel-speed-security' ), number_format_i18n( (int) ( $item['changed'] ?? 0 ) ) );
	}
	if ( ! empty( $item['parts'] ) ) {
		/* translators: %d: parts */
		$bits[] = sprintf( __( '%d parts', 'keel-speed-security' ), count( (array) $item['parts'] ) );
	}
	if ( ! empty( $item['encrypted'] ) ) {
		$bits[] = __( 'encrypted', 'keel-speed-security' );
	}
	if ( ! empty( $item['origin'] ) ) {
		/* translators: %s: address */
		$bits[] = sprintf( __( 'from %s', 'keel-speed-security' ), (string) wp_parse_url( (string) $item['origin'], PHP_URL_HOST ) );
	}
	if ( ! empty( $item['skipped'] ) ) {
		/* translators: %d: files */
		$bits[] = sprintf( _n( '%d file could not be read', '%d files could not be read', (int) $item['skipped'], 'keel-speed-security' ), (int) $item['skipped'] );
	}
	return implode( ' · ', $bits );
}

/**
 * The result of the last health check, under the size.
 *
 * @param array $item Backup.
 * @return string HTML.
 */
function keel_backup_health_pill( $item ) {
	if ( empty( $item['health'] ) ) {
		return '';
	}
	list( $when, $state, $why ) = array_pad( (array) $item['health'], 3, '' );
	$text = array(
		'ok'      => __( 'Checked', 'keel-speed-security' ),
		'bad'     => __( 'Damaged', 'keel-speed-security' ),
		'unknown' => __( 'Not checked', 'keel-speed-security' ),
	);
	/* translators: %s: time */
	$title = sprintf( __( '%s ago', 'keel-speed-security' ), human_time_diff( (int) $when ) ) . ( $why ? ': ' . $why : '' );
	return '<br><span title="' . esc_attr( $title ) . '">' . keel_admin_pill( 'ok' === $state ? 'ok' : ( 'bad' === $state ? 'bad' : 'off' ), $text[ $state ] ?? $state ) . '</span>';
}

/**
 * One pill per cloud destination a backup went to.
 *
 * @param array $item Backup.
 * @return string HTML.
 */
function keel_backup_cloud_pills( $item ) {
	$remotes = (array) ( $item['remotes'] ?? array() );
	if ( ! $remotes && '' !== (string) $item['remote'] ) {
		$remotes = array( 's3' => 0 === strpos( (string) $item['remote'], 'error' ) ? (string) $item['remote'] : 'ok' );
	}
	if ( ! $remotes ) {
		return '<span class="st-muted">-</span>';
	}
	$names = function_exists( 'keel_remote_all' ) ? keel_remote_all() : array( 's3' => 'S3' );
	$out   = array();
	foreach ( $remotes as $t => $state ) {
		$name  = $names[ $t ] ?? $t;
		$out[] = 'ok' === $state
			? keel_admin_pill( 'ok', $name )
			: '<span title="' . esc_attr( substr( (string) $state, 7 ) ) . '">' . keel_admin_pill( 'bad', $name ) . '</span>';
	}
	return implode( ' ', $out );
}

