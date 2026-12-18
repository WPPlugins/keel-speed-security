<?php
/**
 * Turn off the AI features of WordPress (7.0 and newer).
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

if ( ! keel_setting( 'disable_ai' ) ) {
	return;
}

// Core asks this before it registers AI providers, accepts connectors or runs a prompt.
add_filter( 'wp_supports_ai', '__return_false', 99 );

/**
 * Admin screens that only configure AI: file name (loaded directly) or ?page= slug.
 *
 * @return array { files: string[], pages: string[] }
 */
function keel_ai_screens() {
	return apply_filters(
		'keel_ai_screens',
		array(
			'files' => array( 'options-connectors.php' ),
			'pages' => array( 'options-connectors-wp-admin', 'ai-wp-admin' ),
		)
	);
}

// Remove the menu items after core and plugins added theirs.
add_action(
	'admin_menu',
	function () {
		$screens = keel_ai_screens();
		foreach ( array_merge( $screens['files'], $screens['pages'] ) as $slug ) {
			remove_submenu_page( 'options-general.php', $slug );
		}
	},
	999
);

// An old bookmark or direct link goes to Settings instead.
add_action(
	'admin_init',
	function () {
		global $pagenow;
		if ( wp_doing_ajax() ) {
			return;
		}
		$screens = keel_ai_screens();
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides where to send the browser.
		if ( in_array( $pagenow, $screens['files'], true ) || ( '' !== $page && in_array( $page, $screens['pages'], true ) ) ) {
			wp_safe_redirect( admin_url( 'options-general.php' ) );
			exit;
		}
	}
);

// In case a plugin adds the items again later than priority 999.
add_action(
	'admin_head',
	function () {
		$screens = keel_ai_screens();
		$hide    = array( '.ai-plugin-callout' );
		$links   = array();
		foreach ( $screens['files'] as $file ) {
			$links[] = 'a[href$="' . esc_attr( $file ) . '"]';
		}
		foreach ( $screens['pages'] as $page ) {
			$links[] = 'a[href*="page=' . esc_attr( $page ) . '"]';
		}
		foreach ( $links as $link ) {
			$hide[] = '#adminmenu li:has(> ' . $link . ')';
			$hide[] = '#adminmenu ' . $link;
		}
		echo '<style id="keel-ai-off">' . implode( ',', $hide ) . '{display:none!important}</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- built from escaped slugs above.
	}
);
