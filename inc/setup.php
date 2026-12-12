<?php
/**
 * Setup: quick-setup wizard, presets and settings import/export.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The presets.
 *
 * @return array Key => { label, icon, description, settings }.
 */
function keel_presets() {
	$recommended = array(
		'lazy_enabled'          => 1,
		'lazy_iframes'          => 1,
		'preload_hero'          => 1,
		'webp_on_upload'        => 1,
		'compress_on_upload'    => 1,
		'max_image_size'        => 2560,
		'strip_metadata'        => 1,
		'seo_enabled'           => 1,
		'sitemap_enabled'       => 1,
		'breadcrumbs_schema'    => 1,
		'generic_login_errors'  => 1,
		'login_branding'        => 1,
		'password_block_pwned'  => 1,
		'alert_new_admin'       => 1,
		'honeypot_enabled'      => 1,
		'limit_login_enabled'   => 1,
		'limit_login_attempts'  => 3,
		'ban_usernames_enabled' => 1,
		'probe_enabled'         => 1,
		'block_bad_bots'        => 1,
		'waf_mode'              => 'log',
		'blocklists'            => array( 'spamhaus', 'firehol' ),
		'disable_xmlrpc'        => 1,
		'disable_file_edit'     => 1,
		'hide_wp_version'       => 1,
		'security_headers'      => 1,
		'rules_uploads_php'     => 1,
		'rules_sensitive_files' => 1,
		'integrity_enabled'     => 1,
		'updates_check_enabled' => 1,
		'activity_enabled'      => 1,
		'report_enabled'        => 1,
		'disable_emojis'        => 1,
		'clean_head'            => 1,
		'browser_cache_enabled' => 1,
		'minify_html'           => 1,
		'minify_css'            => 1,
		'heartbeat_mode'        => 'reduce',
		'auto_redirects'        => 1,
	);

	return array(
		'recommended' => array(
			'label'       => __( 'Recommended', 'keel-speed-security' ),
			'icon'        => 'check-circle',
			'description' => __( 'A safe, balanced setup for most sites: faster images, SEO, sensible security and monitoring. Nothing that changes how the site looks.', 'keel-speed-security' ),
			'settings'    => $recommended,
		),
		'speed'       => array(
			'label'       => __( 'Maximum speed', 'keel-speed-security' ),
			'icon'        => 'rocket',
			'description' => __( 'Recommended plus the page cache with preloading, combined CSS, instant clicks and weekly database cleanup. Test the site after applying.', 'keel-speed-security' ),
			'settings'    => array_merge(
				$recommended,
				array(
					'page_cache_enabled' => 1,
					'preload_enabled'    => 1,
					'combine_css'        => 1,
					'prefetch_enabled'   => 1,
					'db_cleanup_enabled' => 1,
					'revisions_limit'    => 10,
				)
			),
		),
		'strict'      => array(
			'label'       => __( 'Strict security', 'keel-speed-security' ),
			'icon'        => 'shield',
			'description' => __( 'Recommended plus two-factor login, a secret login address, stricter lockouts, attack blocking and extra server rules. Note the new login address before you log out.', 'keel-speed-security' ),
			'settings'    => array_merge(
				$recommended,
				array(
					'twofa_enabled'         => 1,
					'custom_login_enabled'  => 1,
					'limit_login_attempts'  => 3,
					'lockout_sitewide'      => 1,
					'waf_mode'              => 'block',
					'blocklists'            => array( 'spamhaus', 'firehol', 'blocklist_de' ),
					'alert_new_device'      => 1,
					'rules_hidden_files'    => 1,
					'rules_no_listing'      => 1,
					'disable_app_passwords' => 1,
				)
			),
		),
		'shop'        => array(
			'label'       => __( 'Online shop', 'keel-speed-security' ),
			'icon'        => 'package',
			'description' => __( 'Recommended, tuned for WooCommerce: carts, checkout and accounts are never cached, scripts are left uncombined and store API requests stay open.', 'keel-speed-security' ),
			'settings'    => array_merge(
				$recommended,
				array(
					'page_cache_enabled' => 1,
					'preload_enabled'    => 1,
					'page_cache_exclude' => '/cart /checkout /my-account /basket /wishlist',
					'combine_js'         => 0,
					'minify_js'          => 0,
					'delay_js'           => 0,
					'prefetch_exclude'   => '/wp-admin /wp-login.php /cart /checkout /my-account /logout',
					'rest_cache_exclude' => 'wc/store wc/v3 contact-form-7 gf wp/v2/users/me wp/v2/search',
				)
			),
		),
		'headless'    => array(
			'label'       => __( 'Headless', 'keel-speed-security' ),
			'icon'        => 'plug',
			'description' => __( 'For a separate front end (Next.js, Nuxt, Astro): headless mode, cached REST API answers, SEO data in the API, and no front-end optimisations.', 'keel-speed-security' ),
			'settings'    => array_merge(
				array_intersect_key( $recommended, array_flip( array( 'webp_on_upload', 'compress_on_upload', 'max_image_size', 'strip_metadata', 'seo_enabled', 'sitemap_enabled', 'generic_login_errors', 'password_block_pwned', 'alert_new_admin', 'honeypot_enabled', 'limit_login_enabled', 'ban_usernames_enabled', 'disable_xmlrpc', 'disable_file_edit', 'hide_wp_version', 'integrity_enabled', 'updates_check_enabled', 'activity_enabled', 'report_enabled', 'auto_redirects' ) ) ),
				array(
					'headless_mode'      => 1,
					'rest_cache_enabled' => 1,
					'rest_limit'         => 0,
					'page_cache_enabled' => 0,
					'minify_html'        => 0,
					'minify_css'         => 0,
					'combine_css'        => 0,
					'minify_js'          => 0,
					'combine_js'         => 0,
					'prefetch_enabled'   => 0,
					'delay_js'           => 0,
				)
			),
		),
	);
}

/**
 * A setting value as readable text.
 *
 * @param array $field Field definition.
 * @param mixed $value Value.
 * @return string
 */
function keel_setting_display( $field, $value ) {
	switch ( $field['type'] ) {
		case 'toggle':
			return $value ? __( 'On', 'keel-speed-security' ) : __( 'Off', 'keel-speed-security' );
		case 'select':
			return (string) ( $field['options'][ $value ] ?? $value );
		case 'choices':
			return implode( ', ', array_map( function ( $v ) use ( $field ) { return $field['options'][ $v ] ?? $v; }, (array) $value ) ) ?: __( 'None', 'keel-speed-security' );
		case 'roles':
		case 'countries':
			return implode( ', ', (array) $value ) ?: __( 'None', 'keel-speed-security' );
		case 'secret':
			return $value ? '••••' : __( 'Not set', 'keel-speed-security' );
		default:
			return '' === (string) $value ? __( 'Empty', 'keel-speed-security' ) : (string) $value;
	}
}

/**
 * What a preset would change compared with the current settings.
 *
 * @param string $preset Preset key.
 * @return array[] { label, from, to }.
 */
function keel_preset_diff( $preset ) {
	$presets = keel_presets();
	$fields  = keel_settings_fields();
	$diff    = array();

	foreach ( $presets[ $preset ]['settings'] as $key => $value ) {
		if ( ! isset( $fields[ $key ] ) ) {
			continue;
		}
		$current = keel_setting_raw( $key );
		$same    = is_array( $value ) ? ( array_values( (array) $current ) == array_values( $value ) ) : ( (string) $current === (string) $value ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
		if ( ! $same ) {
			$diff[] = array(
				'label' => $fields[ $key ]['label'],
				'from'  => keel_setting_display( $fields[ $key ], $current ),
				'to'    => keel_setting_display( $fields[ $key ], $value ),
			);
		}
	}

	return $diff;
}

// Actions.


add_action(
	'admin_post_keel_wizard',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_wizard' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$type     = isset( $_POST['site_type'] ) ? sanitize_key( $_POST['site_type'] ) : 'business';
		$security = isset( $_POST['security'] ) ? sanitize_key( $_POST['security'] ) : 'recommended';
		$presets  = keel_presets();

		$values = $presets['recommended']['settings'];
		if ( 'shop' === $type ) {
			$values = array_merge( $values, $presets['shop']['settings'] );
		} elseif ( 'headless' === $type ) {
			$values = $presets['headless']['settings'];
		} else {
			$values = array_merge( $values, $presets['speed']['settings'] );
		}
		if ( 'strict' === $security && 'headless' !== $type ) {
			$values = array_merge( $values, array_diff_key( $presets['strict']['settings'], $presets['recommended']['settings'] ), array( 'limit_login_attempts' => 3, 'waf_mode' => 'block' ) );
		}
		if ( 'blog' === $type ) {
			$values['disable_comments'] = 0;
		}

		$values['site_logo']               = isset( $_POST['site_logo'] ) ? absint( $_POST['site_logo'] ) : 0;
		$values['seo_default_title']       = isset( $_POST['seo_default_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seo_default_title'] ) ) : '';
		$values['seo_default_description'] = isset( $_POST['seo_default_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['seo_default_description'] ) ) : '';
		// phpcs:enable

		keel_settings_apply( $values );
		// Only when the administrator ticked "Add my IP address".
		if ( ! empty( $_POST['allow_my_ip'] ) && function_exists( 'keel_allow_admin_ip' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
			keel_allow_admin_ip();
		}
		update_option( 'keel_wizard_done', time(), false );
		keel_activity( __( 'Quick setup completed', 'keel-speed-security' ), $type . ' / ' . $security, 'settings' );

		wp_safe_redirect( keel_admin_url( 'overview', '', array( 'notice' => 'wizard_done' ) ) );
		exit;
	}
);



// Open the wizard once, right after the first activation.

add_action(
	'keel_activate',
	function () {
		if ( ! get_option( 'keel_wizard_done' ) && ! get_option( 'keel_tour_done' ) ) {
			set_transient( 'keel_open_wizard', 1, MINUTE_IN_SECONDS );
		}
	}
);

add_action(
	'admin_init',
	function () {
		if ( ! get_transient( 'keel_open_wizard' ) || wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		delete_transient( 'keel_open_wizard' );
		wp_safe_redirect( keel_admin_url( 'setup', 'tour' ) );
		exit;
	}
);
