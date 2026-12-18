<?php
/**
 * Moves data saved under the old mp_ prefix to keel_.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keel's stored names (exact) and name beginnings (ending in _), new prefix.
 *
 * @return array{0:string[],1:string[]}
 */
function keel_migrate_names() {
	return array(
		array(
		'keel_settings', 'keel_prefix_done', 'keel_tables_done', '_keel_2fa_app_declined', '_keel_2fa_backup', '_keel_2fa_backup_old', '_keel_2fa_last_step',
		'_keel_2fa_pending', '_keel_2fa_secret', '_keel_account_locked', '_keel_cached',
		'_keel_dashboard', '_keel_dashboard_note', '_keel_device_pending', '_keel_force_password',
		'_keel_known_devices', '_keel_last_login', '_keel_last_seen', '_keel_login_history',
		'_keel_magic', '_keel_network', '_keel_neutralized_roles', '_keel_pw_changed',
		'_keel_pw_history', '_keel_pw_reset_from', '_keel_pw_warned', '_keel_schema_data',
		'_keel_schema_faq', '_keel_schema_type', '_keel_seo_description', '_keel_seo_image',
		'_keel_seo_noindex', '_keel_seo_text', '_keel_seo_title', '_keel_trusted_devices',
		'_keel_ui_mode', '_keel_ui_theme', '_keel_user_lock_reset', '_keel_user_locked_until',
		'_keel_webp_originals', 'keel_2fa', 'keel_2fa_app_code', 'keel_2fa_applies',
		'keel_2fa_authenticate', 'keel_2fa_choice', 'keel_2fa_code', 'keel_2fa_confirm',
		'keel_2fa_disable', 'keel_2fa_expired', 'keel_2fa_form', 'keel_2fa_login', 'keel_2fa_new_codes',
		'keel_2fa_nonce', 'keel_2fa_notice', 'keel_2fa_profile_section', 'keel_2fa_resend',
		'keel_2fa_token', 'keel_2fa_user_enabled', 'keel_404_clear', 'keel_404_index', 'keel_404_log',
		'keel_404_sources', 'keel_404_suggest', 'keel_404_trim', 'keel_activate', 'keel_active_bans',
		'keel_activity', 'keel_activity_log', 'keel_admin', 'keel_admin_emails', 'keel_admin_render',
		'keel_admin_section_status', 'keel_admin_snapshot', 'keel_admin_url',
		'keel_admin_username_checked', 'keel_admin_username_warned', 'keel_admin_watch',
		'keel_admin_watch_check', 'keel_admin_watch_recent', 'keel_admin_watch_resnap',
		'keel_ai_block_reason', 'keel_ai_blocked_bots', 'keel_ai_bot_labels', 'keel_ai_bots',
		'keel_apply_browser_cache_rules', 'keel_apply_preset', 'keel_apply_rules',
		'keel_apply_server_rules', 'keel_assets_gc', 'keel_backup_crash', 'keel_backup_daily',
		'keel_backup_database', 'keel_backup_delete', 'keel_backup_dir', 'keel_backup_folder',
		'keel_backup_foreign', 'keel_backup_hour', 'keel_backup_keep', 'keel_backup_last',
		'keel_backup_missing', 'keel_backup_now', 'keel_backup_partial', 'keel_backup_pre_update',
		'keel_backup_restore', 'keel_backup_running', 'keel_backup_s3_test', 'keel_backup_write',
		'keel_backup_zip', 'keel_backups', 'keel_bans', 'keel_bans_off', 'keel_blocklist_match',
		'keel_blocklist_update_all', 'keel_blocklists_meta', 'keel_blocklists_update',
		'keel_blocklists_update_now', 'keel_boost_page', 'keel_botcheck', 'keel_botcheck_fields',
		'keel_breadcrumb_items', 'keel_breadcrumbs', 'keel_browser_cache_apply',
		'keel_browser_cache_result', 'keel_browser_cache_test', 'keel_browser_name', 'keel_buy',
		'keel_cache_clear', 'keel_cache_dir', 'keel_cache_purge_all', 'keel_cache_purged',
		'keel_cache_stats', 'keel_caches_cleared', 'keel_check_admin_username', 'keel_clear_activity',
		'keel_clear_all_caches', 'keel_clear_log', 'keel_client_ip', 'keel_cloudflare_ranges',
		'keel_config', 'keel_country_for_ip', 'keel_country_reason', 'keel_custom_login_active',
		'keel_dashboard_attention', 'keel_dashboard_data', 'keel_db_clean', 'keel_db_cleanup',
		'keel_db_cleanup_last', 'keel_db_cleanup_run', 'keel_db_install', 'keel_db_optimize',
		'keel_db_version', 'keel_deactivate', 'keel_decrypt', 'keel_delete', 'keel_dev', 'keel_device',
		'keel_device_key', 'keel_device_old_keys', 'keel_digest', 'keel_digest_hub', 'keel_digest_send', 'keel_digest_sent', 'keel_device_remove', 'keel_device_resend', 'keel_disabled_sections',
		'keel_duplicate', 'keel_email_log', 'keel_email_log_clear', 'keel_email_log_extra',
		'keel_email_log_id', 'keel_email_resend', 'keel_export', 'keel_failed', 'keel_field',
		'keel_field_locked', 'keel_firewall_bans', 'keel_firewall_cleanup', 'keel_firewall_gate',
		'keel_firewall_hidden_login', 'keel_firewall_hits', 'keel_firewall_is_suspicious',
		'keel_five_minutes', 'keel_fix', 'keel_flush_rewrites', 'keel_fonts_fetch', 'keel_force_pass',
		'keel_force_password', 'keel_force_password_admins', 'keel_forced', 'keel_forms',
		'keel_forms_captcha', 'keel_forms_disposable_domains', 'keel_forms_target_on',
		'keel_forms_targets', 'keel_fp', 'keel_fp_j', 'keel_fp_s', 'keel_fp_t', 'keel_fp_website',
		'keel_geo_meta', 'keel_geo_now', 'keel_geo_update', 'keel_google', 'keel_google_connect',
		'keel_google_disconnect', 'keel_google_oauth', 'keel_google_ready', 'keel_google_token',
		'keel_google_use', 'keel_host_cache', 'keel_htaccess_bans_hash', 'keel_htaccess_bans_result',
		'keel_hub_bans_now', 'keel_hub_bans_soon', 'keel_hub_bans_state', 'keel_hub_bans_sync',
		'keel_hub_bans_sync_hourly', 'keel_hub_join', 'keel_hub_joined', 'keel_hub_off',
		'keel_hub_reset', 'keel_hub_send_now', 'keel_hub_switch_check', 'keel_hub_url', 'keel_import',
		'keel_import_file', 'keel_indexnow_all', 'keel_indexnow_key', 'keel_indexnow_log',
		'keel_indexnow_queue', 'keel_integrity_delete_empty', 'keel_integrity_ignore',
		'keel_integrity_ignored', 'keel_integrity_new', 'keel_integrity_now', 'keel_integrity_result',
		'keel_integrity_scan', 'keel_integrity_uploads_rel', 'keel_integrity_versions',
		'keel_integrity_view', 'keel_ip_in_list', 'keel_ip_is_cloudflare', 'keel_is_pro',
		'keel_lazy_filter_html', 'keel_lazy_start_buffer', 'keel_license', 'keel_license_answer',
		'keel_license_check', 'keel_license_format', 'keel_license_from_hub',
		'keel_license_hub_declined', 'keel_license_hub_off', 'keel_license_no_hub', 'keel_license_ok',
		'keel_license_prompted', 'keel_license_save', 'keel_links', 'keel_links_batch',
		'keel_links_check', 'keel_links_now', 'keel_links_start', 'keel_list_remove', 'keel_llms_txt',
		'keel_locked', 'keel_lockout_notify', 'keel_log_export', 'keel_log_type_counts',
		'keel_login_filter_url', 'keel_login_history_section', 'keel_login_route', 'keel_magic',
		'keel_magic_form', 'keel_magic_links_on', 'keel_magic_login', 'keel_magic_nonce',
		'keel_magic_request', 'keel_magic_sent', 'keel_mail_failing', 'keel_mail_fails', 'keel_mail_get',
		'keel_malware_bg', 'keel_malware_cron', 'keel_malware_findings', 'keel_malware_fix_button',
		'keel_malware_folder', 'keel_malware_hero', 'keel_malware_history', 'keel_malware_ignored',
		'keel_malware_known', 'keel_malware_lock', 'keel_malware_panel_quarantine',
		'keel_malware_quarantine', 'keel_malware_recent', 'keel_malware_rel_root', 'keel_malware_report',
		'keel_malware_report_hub', 'keel_malware_save', 'keel_malware_scan', 'keel_malware_unreadable',
		'keel_malware_view', 'keel_minify_html_stat', 'keel_minify_stats', 'keel_multisite',
		'keel_network_managed', 'keel_network_mode', 'keel_network_reports', 'keel_network_sections',
		'keel_network_settings', 'keel_neutral', 'keel_no_backup', 'keel_no_content', 'keel_no_official',
		'keel_no_to', 'keel_no_user', 'keel_nocache', 'keel_nooptimize', 'keel_notice',
		'keel_notice_accept', 'keel_notice_required', 'keel_notice_state', 'keel_object_cache_error',
		'keel_object_cache_flush', 'keel_object_cache_status', 'keel_object_cache_sync',
		'keel_old_permalinks', 'keel_open_wizard', 'keel_openssl', 'keel_optimize_page',
		'keel_optimize_upload', 'keel_page_cache_active', 'keel_page_cache_built',
		'keel_page_cache_heal', 'keel_page_cache_problem', 'keel_page_cache_status',
		'keel_page_cache_sync', 'keel_panel_activity', 'keel_panel_ai', 'keel_panel_audit',
		'keel_panel_backups', 'keel_panel_blocked', 'keel_panel_blocklists', 'keel_panel_breadcrumbs',
		'keel_panel_browser_cache', 'keel_panel_caching', 'keel_panel_comments', 'keel_panel_countries',
		'keel_panel_dashboard', 'keel_panel_database', 'keel_panel_email', 'keel_panel_forms',
		'keel_panel_health', 'keel_panel_hub', 'keel_panel_indexnow', 'keel_panel_integrity',
		'keel_panel_license', 'keel_panel_links', 'keel_panel_login_page', 'keel_panel_maintenance',
		'keel_panel_malware', 'keel_panel_minify', 'keel_panel_network_sites', 'keel_panel_object_cache',
		'keel_panel_page_cache', 'keel_panel_presets', 'keel_panel_pro_upgrade', 'keel_panel_redirects',
		'keel_panel_report', 'keel_panel_rest', 'keel_panel_rest_cache', 'keel_panel_scan',
		'keel_panel_security_log', 'keel_panel_security_tools', 'keel_panel_seo_bulk',
		'keel_panel_seo_status', 'keel_panel_server_rules', 'keel_panel_sessions', 'keel_panel_sitemap',
		'keel_panel_software', 'keel_panel_transfer', 'keel_panel_twofa', 'keel_panel_users_security',
		'keel_panel_visitor_ip', 'keel_panel_webp', 'keel_panel_wizard', 'keel_password',
		'keel_password_age_check', 'keel_pc_cache_file', 'keel_preload_active', 'keel_preload_daily',
		'keel_preload_now', 'keel_preload_queue', 'keel_preload_run', 'keel_preload_start',
		'keel_preload_status', 'keel_privacy_cleanup', 'keel_q', 'keel_rate', 'keel_recent_updates',
		'keel_redirect_add', 'keel_redirect_delete', 'keel_redirects', 'keel_redirects_changed',
		'keel_regenerate_sitemap', 'keel_remote_bad', 'keel_remote_enabled', 'keel_remote_handle',
		'keel_remote_off', 'keel_remote_replay', 'keel_remote_signature', 'keel_remote_time',
		'keel_remote_verify', 'keel_rename', 'keel_renamed_notice', 'keel_render_join_card',
		'keel_render_locked_accounts', 'keel_render_notice_box', 'keel_render_promo', 'keel_repair',
		'keel_report_count', 'keel_report_counters', 'keel_report_now', 'keel_report_send',
		'keel_request_path', 'keel_rest_cache_clear', 'keel_rest_cache_serve', 'keel_rest_cache_store',
		'keel_rules_test', 'keel_s3_curl', 'keel_s3_failed', 'keel_s3_setup', 'keel_salts_changed',
		'keel_scan_now', 'keel_schema', 'keel_schema_faq', 'keel_schema_type', 'keel_section_locked',
		'keel_section_switch', 'keel_sections_changed', 'keel_security_checks', 'keel_security_event',
		'keel_security_header_lines', 'keel_security_log', 'keel_seo', 'keel_seo_audit',
		'keel_seo_audit_cached', 'keel_seo_bulk_save', 'keel_seo_data', 'keel_seo_description',
		'keel_seo_image', 'keel_seo_meta_box', 'keel_seo_noindex', 'keel_seo_nonce',
		'keel_seo_post_types', 'keel_seo_render_head', 'keel_seo_robots', 'keel_seo_save',
		'keel_seo_schema_graph', 'keel_seo_taxonomies', 'keel_seo_title', 'keel_server_rules_result',
		'keel_server_type', 'keel_setting', 'keel_settings', 'keel_settings_defaults',
		'keel_settings_sanitize', 'keel_simple_cached_pages', 'keel_simple_email',
		'keel_simple_settings', 'keel_simple_toggle', 'keel_site_ready', 'keel_sitemap',
		'keel_sitemap_cache_version', 'keel_sitemap_exclude_ids', 'keel_sitemap_flush_cache',
		'keel_sitemap_generated', 'keel_sitemap_name', 'keel_sitemap_page', 'keel_sitemap_post_types',
		'keel_sitemap_rewrite_version', 'keel_sitemap_rewrites', 'keel_sitemap_robots_txt',
		'keel_sitemap_serve', 'keel_sitemap_taxonomies', 'keel_six_hours', 'keel_smtp_error',
		'keel_smtp_test', 'keel_software_delete', 'keel_software_error', 'keel_software_status',
		'keel_software_summary', 'keel_software_update', 'keel_spam_hashes', 'keel_spam_hashes_new',
		'keel_speed_extras', 'keel_speed_extras_on', 'keel_stopped_data', 'keel_table', 'keel_tables',
		'keel_telemetry', 'keel_telemetry_alert', 'keel_telemetry_alerts', 'keel_telemetry_answer',
		'keel_telemetry_bans', 'keel_telemetry_basic_on', 'keel_telemetry_crash',
		'keel_telemetry_domain', 'keel_telemetry_errors', 'keel_telemetry_failed', 'keel_telemetry_gzip',
		'keel_telemetry_identity', 'keel_telemetry_layout', 'keel_telemetry_lock',
		'keel_telemetry_not_found', 'keel_telemetry_not_joined', 'keel_telemetry_off',
		'keel_telemetry_payload', 'keel_telemetry_pending', 'keel_telemetry_queue',
		'keel_telemetry_queue_report', 'keel_telemetry_send', 'keel_telemetry_send_at_shutdown',
		'keel_telemetry_software', 'keel_telemetry_spike', 'keel_telemetry_spike_sent',
		'keel_telemetry_state', 'keel_telemetry_version', 'keel_term_seo', 'keel_term_seo_add_fields',
		'keel_term_seo_edit_fields', 'keel_term_seo_nonce', 'keel_term_seo_save', 'keel_test_email',
		'keel_test_rules', 'keel_threat_scan', 'keel_threat_types', 'keel_tool_db_prefix',
		'keel_tool_salts', 'keel_tool_user_id', 'keel_tour', 'keel_tour_dismiss', 'keel_tour_done',
		'keel_trust', 'keel_trusted_devices_section', 'keel_ts', 'keel_ua', 'keel_ui_mode',
		'keel_ul_widgets', 'keel_unlock', 'keel_update', 'keel_update_check', 'keel_update_headers',
		'keel_update_info', 'keel_update_last', 'keel_uploads_base', 'keel_user_locked_until',
		'keel_user_lockout_check', 'keel_user_unlock', 'keel_users_bulk', 'keel_watchdog_shutdown',
		'keel_webp', 'keel_webp_bulk', 'keel_webp_on_upload', 'keel_webp_saved_bytes',
		'keel_webp_skipped', 'keel_webp_stats', 'keel_website', 'keel_weekly_report',
		'keel_whitelist_me', 'keel_widget_actions', 'keel_widget_ai', 'keel_widget_areas',
		'keel_widget_attackers', 'keel_widget_attention', 'keel_widget_blocked', 'keel_widget_cache',
		'keel_widget_changes', 'keel_widget_chart', 'keel_widget_database', 'keel_widget_email',
		'keel_widget_emails', 'keel_widget_events', 'keel_widget_glance', 'keel_widget_images',
		'keel_widget_integrity', 'keel_widget_logins', 'keel_widget_maintenance', 'keel_widget_missing',
		'keel_widget_note', 'keel_widget_notfound', 'keel_widget_redirects', 'keel_widget_report',
		'keel_widget_sections', 'keel_widget_security', 'keel_widget_seo', 'keel_widget_sitemap',
		'keel_widget_speed', 'keel_widget_system', 'keel_widget_updates', 'keel_widget_week',
		'keel_wizard', 'keel_wizard_done', 'keel_wpscan_cache', 'keel_wpscan_check', 'keel_wpscan_error',
		'keel_wpscan_now', 'keel_wpscan_run',
		'keel_passkeys', 'keel_passkey_handle', 'keel_strong_login_since', 'keel_strong_login_reminded',
		'keel_waf_learned', 'keel_waf_allowed', 'keel_waf_learning_start', 'keel_proxy_ranges',
		'keel_htaccess_selftest', 'keel_surge_refused', 'keel_surge_sent', 'keel_alert_sent',
		'keel_alert_limit_note', 'keel_muted_alerts', 'keel_scan_extra', 'keel_quick_scan', 'keel_seo_live',
		'keel_cdn_status', 'keel_vitals_db', 'keel_vitals_today', 'keel_vitals_report', 'keel_vitals_gc',
		'keel_ucss_stats', 'keel_asset_rules', 'keel_asset_map', 'keel_asset_scanned',
		'keel_unused_media', 'keel_unused_media_time', 'keel_cron_paused', 'keel_update_window_last', 'keel_prof_until', 'keel_prof_data', 'keel_update_rules', 'keel_orphans', 'keel_orphans_work', 'keel_robots_extra', 'keel_htaccess_backups', 'keel_gsc_oauth', 'keel_gsc_property', 'keel_rank_history', 'keel_rank_updated', 'keel_consent_version', 'keel_consent_stats', 'keel_consent_log', 'keel_csp_allowed', 'keel_csp_seen', 'keel_csp_policy', 'keel_mixed_scan', 'keel_mixed_work', 'keel_dbscan', 'keel_dbscan_work', 'keel_dbscan_ignore',
		'keel_woo_endpoint_flushed', 'keel_backup_job', 'keel_backup_queue', 'keel_remote_tokens', 'keel_admin_menu', 'keel_admin_menu_seen', 'keel_admin_dashboard_seen', 'keel_gdrive_folder', 'keel_news_feed', 'keel_own_addresses', 'keel_folder_tidy', 'keel_browser_cache_heal',
		),
		array(
		'_keel_seo_', 'keel_2fa_', 'keel_2fa_app_', 'keel_2fa_codes_', 'keel_backup_download_',
		'keel_crawler_', 'keel_device_resend_', 'keel_duplicate_', 'keel_email_view_', 'keel_fatal_',
		'keel_font_', 'keel_force_password_', 'keel_fp_dup_', 'keel_gate_', 'keel_license_',
		'keel_host_admin_', 'keel_lock_mail_', 'keel_magic_ip_', 'keel_magic_user_', 'keel_mx_', 'keel_remote_n_',
		'keel_rl_', 'keel_sm_', 'keel_ul_edit_', 'keel_ul_menu_', 'keel_vimeo_', 'keel_vuln_',
		'keel_webp_single_', 'keel_pk_new_', 'keel_pk_login_', 'keel_unlock_', 'keel_bf_', 'keel_rdns_',
		'keel_rdap_', 'keel_wporg_',
		),
	);
}

/**
 * The new name for an old mp_ / _mp_ name, or '' when it is not Keel's.
 *
 * @param string $old Old name.
 * @return string
 */
function keel_migrate_name( $old ) {
	static $names = null;
	if ( null === $names ) {
		$names = keel_migrate_names();
		$names = array( array_flip( $names[0] ), $names[1] );
	}
	$new = preg_replace( '/^(_?)mp_/', '$1keel_', (string) $old );
	if ( $new === $old ) {
		return '';
	}
	if ( isset( $names[0][ $new ] ) ) {
		return $new;
	}
	foreach ( $names[1] as $start ) {
		if ( 0 === strpos( $new, $start ) ) {
			return $new;
		}
	}
	return '';
}

/**
 * Rename the rows of one name column (options, meta).
 *
 * @param string $table Table.
 * @param string $column Name column.
 */
function keel_migrate_rows( $table, $column ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One-time data migration.
	$old = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE %i LIKE %s OR %i LIKE %s', $column, $table, $column, 'mp\_%', $column, '\_mp\_%' ) );
	foreach ( (array) $old as $name ) {
		$new = keel_migrate_name( $name );
		if ( '' === $new ) {
			continue;
		}
		$taken = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %s', $table, $column, $new ) );
		if ( $taken && in_array( $column, array( 'option_name', 'meta_key' ), true ) && false !== strpos( $table, 'options' ) ) {
			$wpdb->delete( $table, array( $column => $name ) ); // The new name already holds newer data.
			continue;
		}
		$wpdb->update( $table, array( $column => $new ), array( $column => $name ) );
	}
	// phpcs:enable
}

/**
 * Rename everything of the current site once.
 */
function keel_migrate_prefix() {
	if ( get_option( 'keel_prefix_done' ) ) {
		return;
	}
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time rename; names come from $wpdb.
	$had = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name IN ( %s, %s )", 'multipurpose_settings', 'mp_db_version' ) );
	if ( $had ) {
		if ( false === get_option( 'keel_settings' ) && false !== get_option( 'multipurpose_settings' ) ) {
			$wpdb->update( $wpdb->options, array( 'option_name' => 'keel_settings' ), array( 'option_name' => 'multipurpose_settings' ) );
		}
		// Caches are rebuilt on their own.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '\_transient\_mp\_%', '\_transient\_timeout\_mp\_%' ) );
		keel_migrate_rows( $wpdb->options, 'option_name' );
		keel_migrate_rows( $wpdb->usermeta, 'meta_key' );
		keel_migrate_rows( $wpdb->postmeta, 'meta_key' );
		keel_migrate_rows( $wpdb->termmeta, 'meta_key' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, %s, %s ) WHERE post_content LIKE %s", 'wp:multipurpose/breadcrumbs', 'wp:keel/breadcrumbs', '%' . $wpdb->esc_like( 'wp:multipurpose/breadcrumbs' ) . '%' ) );
		// Old scheduled tasks: Keel schedules its keel_ tasks again on the next load.
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( '' !== keel_migrate_name( $hook ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}
	}
	// phpcs:enable
	update_option( 'keel_prefix_done', 1, true );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	if ( is_multisite() && ! get_site_option( 'keel_prefix_done' ) ) {
		keel_migrate_rows( $wpdb->sitemeta, 'meta_key' );
		$wpdb->update( $wpdb->sitemeta, array( 'meta_key' => 'keel_settings' ), array( 'meta_key' => 'multipurpose_settings' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.DirectDatabaseQuery
		update_site_option( 'keel_prefix_done', 1 );
	}
}

/**
 * Move the old mp_* tables to keel_*.
 */
function keel_migrate_tables() {
	if ( get_option( 'keel_tables_done' ) ) {
		return;
	}
	global $wpdb;
	$failed = false;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time data migration.
	$exists = function ( $name ) use ( $wpdb ) {
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
	};
	foreach ( array( 'log', '404', 'mail', 'bans' ) as $table ) {
		$prefix = 'bans' === $table && is_multisite() ? $wpdb->base_prefix : $wpdb->prefix;
		$old    = $prefix . 'mp_' . $table;
		$new    = $prefix . 'keel_' . $table;
		if ( ! $exists( $old ) ) {
			continue;
		}
		if ( ! $exists( $new ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i RENAME TO %i', $old, $new ) );
			if ( ! $exists( $old ) ) {
				continue; // Renamed.
			}
		}
		if ( ! $exists( $new ) && function_exists( 'keel_db_install' ) ) {
			keel_db_install();
		}
		if ( ! $exists( $new ) ) {
			$failed = true;
			continue;
		}
		$cols = array_values( array_intersect( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $old ) ), (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $new ) ) ) );
		$had  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $old ) );
		if ( $had && $cols && ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) ) {
			$list = implode( ', ', array_fill( 0, count( $cols ), '%i' ) );
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i ({$list}) SELECT {$list} FROM %i", array_merge( array( $new ), $cols, $cols, array( $old ) ) ) );
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) >= $had ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $old ) );
		} else {
			$failed = true;
		}
	}
	// phpcs:enable
	if ( ! $failed ) {
		update_option( 'keel_tables_done', 1, true );
	}
}
add_action( 'init', 'keel_migrate_tables', 1 );
