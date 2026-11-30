<?php
/**
 * Front-end and wp-admin cleanup.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Emojis.
if ( keel_setting( 'disable_emojis' ) ) {
	add_action(
		'init',
		function () {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
			remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		}
	);

	add_filter(
		'tiny_mce_plugins',
		function ( $plugins ) {
			return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
		}
	);

	add_filter(
		'wp_resource_hints',
		function ( $urls, $type ) {
			if ( 'dns-prefetch' === $type ) {
				$urls = array_filter(
					$urls,
					function ( $url ) {
						return false === strpos( is_array( $url ) ? ( $url['href'] ?? '' ) : $url, 's.w' . '.org' ); // Removes core's emoji prefetch hint; nothing is loaded.
					}
				);
			}
			return $urls;
		},
		10,
		2
	);
}

// <head> links.
if ( keel_setting( 'clean_head' ) ) {
	add_action(
		'init',
		function () {
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'wp_generator' );
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
			remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'wp_head', 'rest_output_link_wp_head' );
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
			remove_action( 'wp_footer', 'the_block_template_skip_link' );
		}
	);

	add_action(
		'wp_footer',
		function () {
			wp_dequeue_script( 'wp-embed' );
		}
	);
}

// Block library, global styles, classic theme styles.

/**
 * Style handles WordPress (and WooCommerce blocks) attach CSS to.
 *
 * @return string[]
 */
function keel_blocked_style_handles() {
	return array(
		'wp-block-library',
		'wp-block-library-theme',
		'global-styles',
		'classic-theme-styles',
		'core-block-supports',
		'wp-global-styles-placeholder',
		'wp-block-styles-placeholder',
		'wp-view-transitions-placeholder',
		'wp-img-auto-sizes-contain',
		'wp-emoji-styles',
		'wc-block-style',
		'wc-blocks-style',
	);
}

if ( keel_setting( 'remove_block_css' ) ) {
	add_filter( 'wp_should_load_separate_core_block_assets', '__return_false' );
	add_filter( 'wp_img_auto_sizes_contain_css', '__return_false' );

	add_action(
		'wp_enqueue_scripts',
		function () {
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_stored_styles' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_block_custom_css', 1 );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_block_style_variation_styles', 1 );
			remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
			remove_action( 'wp_head', 'wp_print_auto_sizes_contain_css_fix', 1 );
		},
		1
	);

	add_action(
		'wp_enqueue_scripts',
		function () {
			global $wp_styles;
			foreach ( keel_blocked_style_handles() as $handle ) {
				// Inline "after"/"before" CSS survives a dequeue, so empty it first.
				if ( isset( $wp_styles->registered[ $handle ] ) ) {
					$wp_styles->registered[ $handle ]->extra['after']  = array();
					$wp_styles->registered[ $handle ]->extra['before'] = array();
				}
				wp_dequeue_style( $handle );
				wp_deregister_style( $handle );
			}
		},
		999
	);

	add_filter(
		'print_styles_array',
		function ( $handles ) {
			return is_admin() ? $handles : array_values( array_diff( $handles, keel_blocked_style_handles() ) );
		},
		9999
	);
}

// JQuery Migrate, speculation rules, admin bar.
if ( keel_setting( 'remove_jq_migrate' ) ) {
	add_action(
		'wp_default_scripts',
		function ( $scripts ) {
			if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
				$scripts->registered['jquery']->deps = array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );
			}
		}
	);
}

if ( keel_setting( 'disable_speculation' ) ) {
	add_filter( 'wp_speculation_rules_configuration', '__return_null' );
}

if ( keel_setting( 'hide_admin_bar' ) ) {
	add_filter( 'show_admin_bar', '__return_false' );
}

// wp-admin.
if ( keel_setting( 'classic_editor' ) ) {
	add_filter( 'use_block_editor_for_post_type', '__return_false', 10 );
	add_filter( 'use_widgets_block_editor', '__return_false' );
}

if ( keel_setting( 'clean_dashboard' ) ) {
	add_action(
		'wp_dashboard_setup',
		function () {
			remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
			remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
			remove_meta_box( 'dashboard_right_now', 'dashboard', 'normal' );
			remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
			remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
			remove_action( 'welcome_panel', 'wp_welcome_panel' );
		}
	);
}

add_action(
	'admin_menu',
	function () {
		if ( keel_setting( 'hide_comments_menu' ) ) {
			remove_menu_page( 'edit-comments.php' );
		}
		if ( keel_setting( 'hide_tools_menu' ) ) {
			remove_menu_page( 'tools.php' );
		}
	},
	999
);
