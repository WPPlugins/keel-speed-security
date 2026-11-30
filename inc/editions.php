<?php
/**
 * Keel and Keel Pro.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * The edition installed: free | pro.
 *
 * @return string
 */
function keel_edition() {
	return defined( 'KEEL_EDITION' ) && 'pro' === KEEL_EDITION ? 'pro' : 'free';
}

/**
 * Where to buy Keel Pro.
 *
 * @param string $from What was clicked (for the shop's statistics).
 * @return string
 */
function keel_upgrade_url( $from = '' ) {
	return add_query_arg( array_filter( array( 'from' => sanitize_key( $from ) ) ), 'https://keelwp.com/pricing/' );
}

/**
 * "Premium" badge.
 *
 * @return string HTML.
 */
function keel_pro_badge() {
	return '<span class="st-pro-badge">' . esc_html__( 'Keel Pro', 'keel-speed-security' ) . '</span>';
}

// Upgrade page: "What Keel Pro adds".

/**
 * What Keel Pro adds, for the upgrade page.
 *
 * @return array[] [ icon, title, text ].
 */
function keel_pro_benefits() {
	return array(
		array( 'zap', __( 'Every speed tool', 'keel-speed-security' ), __( 'WebP images, delayed scripts, minify, hover prefetch, local Google Fonts, video previews, cache preload, Redis and REST caches.', 'keel-speed-security' ) ),
		array( 'shield', __( 'The full firewall', 'keel-speed-security' ), __( 'Attack blocking, country blocking, public blocklists, rate limits, server rules, password guessing through XML-RPC and the API, bans written to .htaccess.', 'keel-speed-security' ) ),
		array( 'message', __( 'Spam-free forms everywhere', 'keel-speed-security' ), __( 'Contact Form 7, WPForms, Gravity, Elementor, Fluent, Formidable and WooCommerce, captchas, link and word filters, fake email checks.', 'keel-speed-security' ) ),
		array( 'search', __( 'SEO that ranks', 'keel-speed-security' ), __( 'Sitemap, social sharing tags, rich results (FAQ, product, local business), bulk editor, SEO audit, IndexNow, llms.txt, redirect suggestions.', 'keel-speed-security' ) ),
		array( 'hard-drive', __( 'Backups', 'keel-speed-security' ), __( 'Nightly database and weekly files, a backup before every update, cloud storage, one-click restore.', 'keel-speed-security' ) ),
		array( 'mail', __( 'Email that arrives', 'keel-speed-security' ), __( 'SMTP and Gmail sending, "Send again", alerts when emails fail.', 'keel-speed-security' ) ),
		array( 'lock', __( 'Accounts', 'keel-speed-security' ), __( 'Authenticator apps, 2FA per role, Turnstile, idle logout, login history, "choose a new password".', 'keel-speed-security' ) ),
		array( 'file-check', __( 'Monitoring', 'keel-speed-security' ), __( 'File integrity scan, known vulnerabilities, broken links, CSV export, longer log history.', 'keel-speed-security' ) ),
		array( 'layers', __( 'For agencies', 'keel-speed-security' ), __( 'Presets, import and export, multisite network settings, headless mode.', 'keel-speed-security' ) ),
	);
}

/**
 * The Keel Pro hero with the buy button.
 */
function keel_render_pro_hero() {
	?>
	<section class="st-pro-hero">
		<div>
			<?php echo wp_kses( keel_pro_badge(), keel_allowed_html() ); ?>
			<h2><?php esc_html_e( 'Keel Pro: everything, on every site', 'keel-speed-security' ); ?></h2>
			<p><?php esc_html_e( 'Keel Pro is a separate plugin, sold on keelwp.com, with the extra tools below. Your settings stay as they are when you switch.', 'keel-speed-security' ); ?></p>
			<div class="st-pro-lock__actions">
				<a class="st-btn st-btn--primary" href="<?php echo esc_url( keel_upgrade_url( 'license' ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'sparkles', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Get Keel Pro', 'keel-speed-security' ); ?></span></a>
				<a class="st-btn" href="<?php echo esc_url( KEEL_MEETING_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Questions? Book a call', 'keel-speed-security' ); ?></a>
			</div>
			<p class="st-muted"><?php esc_html_e( 'Already bought it? The email with your key has the Keel Pro download link. Install it (Plugins > Add New > Upload): it takes over from Keel automatically.', 'keel-speed-security' ); ?></p>
		</div>
	</section>
	<?php
}

/**
 * The "What Keel Pro adds" card.
 */
function keel_render_pro_benefits() {
	keel_admin_card_open( __( 'What Keel Pro adds', 'keel-speed-security' ), 'sparkles' );
	echo '<ul class="st-reasons">';
	foreach ( keel_pro_benefits() as $benefit ) {
		echo wp_kses( '<li><span class="st-reasons__icon">' . keel_icon( $benefit[0], 20 ) . '</span><span><strong>' . esc_html( $benefit[1] ) . '</strong> ' . esc_html( $benefit[2] ) . '</span></li>', keel_allowed_html() );
	}
	echo '</ul>';
	echo '<p class="st-muted">' . esc_html( sprintf( /* translators: 1: author, 2: email */ __( 'Keel is made by %1$s. Questions, custom work or a headless site: %2$s', 'keel-speed-security' ), KEEL_AUTHOR, KEEL_CONTACT_EMAIL ) ) . '</p>';
	keel_admin_card_close();
}

/**
 * Panel: Setup > Keel Pro.
 */
function keel_panel_pro_upgrade() {
	keel_render_pro_hero();
	keel_render_pro_benefits();
}

