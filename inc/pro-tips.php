<?php
/**
 * Keel Pro tips.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether tips are shown at all.
 *
 * @return bool
 */
function keel_pro_tips_on() {
	return 'free' === keel_edition() && current_user_can( 'manage_options' ) && ! get_user_meta( get_current_user_id(), '_keel_tips_off', true );
}

/**
 * A form plugin Keel Pro protects, when one is active ('' when none).
 *
 * @return string
 */
function keel_pro_tips_form_plugin() {
	$plugins = array(
		'Contact Form 7' => defined( 'WPCF7_VERSION' ),
		'WPForms'        => function_exists( 'wpforms' ),
		'Gravity Forms'  => class_exists( 'GFForms' ),
		'Elementor Pro'  => defined( 'ELEMENTOR_PRO_VERSION' ),
		'Fluent Forms'   => defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' ),
		'Formidable'     => class_exists( 'FrmForm' ),
		'WooCommerce'    => class_exists( 'WooCommerce' ),
	);
	foreach ( $plugins as $name => $active ) {
		if ( $active ) {
			return $name;
		}
	}
	return '';
}

/**
 * The tip for a section: [ icon, text ], or null.
 *
 * @param string $key "category/section".
 * @return array|null
 */
function keel_pro_tip( $key ) {
	$week = time() - WEEK_IN_SECONDS;
	switch ( $key ) {
		case 'speed/lazy':
			return array( 'image', __( 'Smaller images without extra work: Keel Pro converts new uploads and your whole media library to WebP, and can minify, combine and delay scripts.', 'keel-speed-security' ) );
		case 'speed/database':
			return array( 'database', __( 'Keel Pro runs this clean-up by itself every week.', 'keel-speed-security' ) );
		case 'caching/page_cache':
			return array( 'zap', __( 'Keel Pro rebuilds the cache in the background after every clear, so no visitor gets a slow first page, and adds a Redis object cache and a REST API cache.', 'keel-speed-security' ) );
		case 'seo/identity':
		case 'seo/status':
			return array( 'search', __( 'Keel Pro adds an XML sitemap, instant indexing (IndexNow), share previews for Facebook, LinkedIn and X, rich results and a bulk SEO editor.', 'keel-speed-security' ) );
		case 'login/twofa':
			return array( 'lock', __( 'Keel Pro adds authenticator apps (Google Authenticator, 1Password, Authy), two-step login per role, login links and trusted devices.', 'keel-speed-security' ) );
		case 'firewall/requests':
			$seen = function_exists( 'keel_log_count' ) ? keel_log_count( 'security', 'waf_log', $week ) : 0;
			if ( $seen ) {
				/* translators: %s: number of requests */
				return array( 'shield', sprintf( _n( 'Keel logged %s request with attack code this week. Keel Pro can block such requests instead of only logging them, and adds rate limits, country blocking and public blocklists.', 'Keel logged %s requests with attack code this week. Keel Pro can block such requests instead of only logging them, and adds rate limits, country blocking and public blocklists.', $seen, 'keel-speed-security' ), number_format_i18n( $seen ) ) );
			}
			return array( 'shield', __( 'Keel Pro can block attack code instead of only logging it, and adds rate limits, country blocking and public blocklists.', 'keel-speed-security' ) );
		case 'firewall/forms':
			$plugin = keel_pro_tips_form_plugin();
			if ( $plugin ) {
				/* translators: %s: plugin name */
				return array( 'message', sprintf( __( 'You use %s: Keel Pro protects its forms too, with the same invisible checks plus optional captchas.', 'keel-speed-security' ), $plugin ) );
			}
			return array( 'message', __( 'Keel Pro also protects Contact Form 7, WPForms, Gravity Forms, Elementor, Fluent Forms, Formidable and WooCommerce, with optional captchas.', 'keel-speed-security' ) );
		case 'monitoring/scan':
		case 'monitoring/software':
			return array( 'file-check', __( 'Keel Pro checks your files against the official copies every day and adds the WPScan vulnerability database.', 'keel-speed-security' ) );
		case 'monitoring/activity':
			return array( 'activity', __( 'Keel Pro also records logins, content, media, menu and comment changes per user.', 'keel-speed-security' ) );
		case 'tools/email':
			$failed = function_exists( 'keel_log_count' ) ? keel_log_count( 'email', 'failed', $week ) : 0;
			if ( $failed ) {
				/* translators: %s: number of emails */
				return array( 'mail', sprintf( _n( '%s email failed this week. Keel Pro sends through SMTP or your Gmail account, emails you when sending fails and lets you send an email again.', '%s emails failed this week. Keel Pro sends through SMTP or your Gmail account, emails you when sending fails and lets you send an email again.', $failed, 'keel-speed-security' ), number_format_i18n( $failed ) ) );
			}
			return array( 'mail', __( 'Emails landing in spam? Keel Pro sends through SMTP or your Gmail account and emails you when sending fails.', 'keel-speed-security' ) );
		case 'tools/redirects':
			return array( 'shuffle', __( 'Keel Pro adds a redirect by itself when you change a page address, and suggests where each missing page should go.', 'keel-speed-security' ) );
		case 'tools/backups':
			return array( 'hard-drive', __( 'Keel Pro backs up the database every night and your files every week, makes a backup before every update, copies it to cloud storage and restores in one click.', 'keel-speed-security' ) );
	}
	return null;
}

/**
 * Print the tip at the bottom of a section.
 *
 * @param string $category Category.
 * @param string $section Section.
 */
function keel_pro_tip_render( $category, $section ) {
	$key = $category . '/' . $section;
	if ( ! keel_pro_tips_on() || in_array( $key, (array) get_user_meta( get_current_user_id(), '_keel_tips_hidden', true ), true ) ) {
		return;
	}
	$tip = keel_pro_tip( $key );
	if ( ! $tip ) {
		return;
	}
	$hide = function ( $what ) use ( $key ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'keel_tip_hide', 'tip' => 'all' === $what ? 'all' : $key ), admin_url( 'admin-post.php' ) ), 'keel_tip_hide' );
	};
	?>
	<aside class="st-protip">
		<span class="st-protip__icon"><?php echo wp_kses( keel_icon( $tip[0], 18 ), keel_allowed_html() ); ?></span>
		<p><?php echo esc_html( $tip[1] ); ?></p>
		<a class="st-btn st-btn--small" href="<?php echo esc_url( keel_upgrade_url( 'tip-' . $category . '-' . $section ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'About Keel Pro', 'keel-speed-security' ); ?></a>
		<span class="st-protip__hide">
			<a href="<?php echo esc_url( $hide( 'one' ) ); ?>"><?php esc_html_e( 'Hide', 'keel-speed-security' ); ?></a>
			<a href="<?php echo esc_url( $hide( 'all' ) ); ?>"><?php esc_html_e( 'Hide all tips', 'keel-speed-security' ); ?></a>
		</span>
	</aside>
	<?php
}

add_action(
	'admin_post_keel_tip_hide',
	function () {
		check_admin_referer( 'keel_tip_hide' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ), 403 );
		}
		$tip  = isset( $_GET['tip'] ) ? sanitize_text_field( wp_unslash( $_GET['tip'] ) ) : '';
		$user = get_current_user_id();
		if ( 'all' === $tip ) {
			update_user_meta( $user, '_keel_tips_off', 1 );
		} elseif ( preg_match( '#^[a-z_]+/[a-z_0-9]+$#', $tip ) ) {
			$hidden   = (array) get_user_meta( $user, '_keel_tips_hidden', true );
			$hidden[] = $tip;
			update_user_meta( $user, '_keel_tips_hidden', array_values( array_unique( array_filter( $hidden ) ) ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : keel_admin_url() );
		exit;
	}
);

// Plugins screen: a "Keel Pro" link next to Settings (Keel free only).
add_filter(
	'plugin_action_links_' . plugin_basename( KEEL_FILE ),
	function ( $links ) {
		if ( 'free' === keel_edition() ) {
			$links[] = '<a href="' . esc_url( keel_upgrade_url( 'plugins-screen' ) ) . '" target="_blank" rel="noopener" style="color:#b83a00;font-weight:600;">' . esc_html__( 'Get Keel Pro', 'keel-speed-security' ) . '</a>';
		}
		return $links;
	},
	20
);

add_filter(
	'admin_footer_text',
	function ( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, KEEL_ADMIN_SLUG ) || 'free' !== keel_edition() ) {
			return $text;
		}
		return sprintf(
			/* translators: 1: Keel Pro link, 2: review link */
			esc_html__( 'Thank you for using Keel. More tools: %1$s. Does Keel help you? %2$s', 'keel-speed-security' ),
			'<a href="' . esc_url( keel_upgrade_url( 'footer' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Keel Pro', 'keel-speed-security' ) . '</a>',
			'<a href="https://wordpress.org/support/plugin/keel-speed-security/reviews/#new-post" target="_blank" rel="noopener">' . esc_html__( 'Leave a review on WordPress.org', 'keel-speed-security' ) . '</a>'
		);
	}
);
