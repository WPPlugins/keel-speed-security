<?php
/**
 * "WP to Headless" box (wp-admin only): at the bottom of the Overview and of the Simple page.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the box.
 */
function keel_render_promo() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$site = add_query_arg(
		array(
			'utm_source'   => 'keel-plugin',
			'utm_medium'   => 'wp-admin',
			'utm_campaign' => 'promo-box',
		),
		'https://www.wptoheadless.com/'
	);
	$call  = 'https://app.eu.cal.com/wptoheadless/30min';
	$email = 'contact@wptoheadless.com';
	?>
	<section class="st-promo" aria-labelledby="st-promo-title">
		<div class="st-promo__glow" aria-hidden="true"></div>
		<div class="st-promo__body">
			<span class="st-promo__kicker"><?php echo wp_kses( keel_icon( 'rocket', 14 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'From the team behind this plugin', 'keel-speed-security' ); ?></span></span>
			<h2 id="st-promo-title"><?php esc_html_e( 'Keep WordPress. Lose the slow loading.', 'keel-speed-security' ); ?></h2>
			<p><?php esc_html_e( 'WP to Headless builds sites where your team keeps the WordPress editor it knows, and visitors get a lightning-fast front end. We also build custom sites, iOS and Android apps, move shops off Shopify and Webflow, and fix Core Web Vitals.', 'keel-speed-security' ); ?></p>
			<ul class="st-promo__points">
				<li><?php echo wp_kses( keel_icon( 'zap', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Sub-second page loads', 'keel-speed-security' ); ?></span></li>
				<li><?php echo wp_kses( keel_icon( 'shield', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Nothing for classic WordPress hacks to reach', 'keel-speed-security' ); ?></span></li>
				<li><?php echo wp_kses( keel_icon( 'search', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Migrations with zero SEO loss', 'keel-speed-security' ); ?></span></li>
			</ul>
			<div class="st-promo__actions">
				<a class="st-promo__btn st-promo__btn--primary" href="<?php echo esc_url( $call ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'clock', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Book a 30-minute call', 'keel-speed-security' ); ?></span></a>
				<a class="st-promo__btn" href="<?php echo esc_url( $site ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( keel_icon( 'external', 16 ), keel_allowed_html() ); ?><span>wptoheadless.com</span></a>
				<a class="st-promo__btn st-promo__btn--ghost" href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php echo wp_kses( keel_icon( 'mail', 16 ), keel_allowed_html() ); ?><span><?php echo esc_html( $email ); ?></span></a>
			</div>
		</div>
		<div class="st-promo__visual" aria-hidden="true">
			<div class="st-promo__window">
				<div class="st-promo__bar"><i></i><i></i><i></i><span>your-site.com</span></div>
				<div class="st-promo__score">
					<svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="50" class="st-promo__ring-bg"/><circle cx="60" cy="60" r="50" class="st-promo__ring"/></svg>
					<strong>100</strong>
					<small><?php esc_html_e( 'Performance', 'keel-speed-security' ); ?></small>
				</div>
				<div class="st-promo__stats">
					<span><b>0.4s</b><?php esc_html_e( 'load', 'keel-speed-security' ); ?></span>
					<span><b>0</b><?php esc_html_e( 'layout shift', 'keel-speed-security' ); ?></span>
					<span><b>A+</b><?php esc_html_e( 'security', 'keel-speed-security' ); ?></span>
				</div>
			</div>
			<div class="st-promo__chips"><span>WordPress</span><span>Next.js</span><span>React</span><span>Flutter</span></div>
		</div>
	</section>
	<?php
}

/**
 * Numbers for the "Keel stopped" card: the last 30 days of the security log (cached 1 hour).
 *
 * @return array { total, logins, probes, spam, ips, bans }.
 */
function keel_stopped_data() {
	$cached = get_transient( 'keel_stopped_data' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$since  = time() - 30 * DAY_IN_SECONDS;
	$groups = array(
		'logins' => array( 'login_failed', 'login_hidden', '2fa_failed', 'lockout', 'user_locked' ),
		'probes' => array( 'probe', 'waf_block', 'blocked', 'rate_limit', 'botcheck', 'session_hijack' ),
		'spam'   => array( 'form_spam' ),
	);
	$counts = function_exists( 'keel_log_type_counts' ) ? keel_log_type_counts( 'security', $since ) : array();
	$out    = array( 'total' => 0, 'ips' => 0, 'bans' => 0 );
	foreach ( $groups as $g => $types ) {
		$out[ $g ] = 0;
		foreach ( $types as $t ) {
			$out[ $g ] += (int) ( $counts[ $t ] ?? 0 );
		}
		$out['total'] += $out[ $g ];
	}
	$all = array_merge( $groups['logins'], $groups['probes'], $groups['spam'] );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names and a fixed list only.
	$marks       = implode( ', ', array_fill( 0, count( $all ), '%s' ) );
	$out['ips']  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT ip) FROM %i WHERE channel = 'security' AND created >= %d AND ip <> '' AND type IN ({$marks})", array_merge( array( keel_table( 'log' ) ), array_merge( array( $since ), $all ) ) ) );
	$out['bans'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE until > %d', keel_table( 'bans' ), time() ) );
	// phpcs:enable
	set_transient( 'keel_stopped_data', $out, HOUR_IN_SECONDS );
	return $out;
}

/**
 * What Keel stopped this month, from the site's own log.
 */
function keel_render_stopped() {
	if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'keel_table' ) ) {
		return;
	}
	$d    = keel_stopped_data();
	$more = array();
	if ( $d['logins'] ) {
		/* translators: %s: number */
		$more[] = array( 'lock', sprintf( _n( '%s login attempt hit your accounts. Pro adds login links and trusted devices, so a stolen password alone cannot get in.', '%s login attempts hit your accounts. Pro adds login links and trusted devices, so a stolen password alone cannot get in.', $d['logins'], 'keel-speed-security' ), number_format_i18n( $d['logins'] ) ) );
	}
	if ( $d['ips'] ) {
		/* translators: %s: number */
		$more[] = array( 'globe', sprintf( _n( '%s address attacked this site. Pro blocks known attackers from public blocklists, and whole countries if you like, before their first try.', '%s different addresses attacked this site. Pro blocks known attackers from public blocklists, and whole countries if you like, before their first try.', $d['ips'], 'keel-speed-security' ), number_format_i18n( $d['ips'] ) ) );
	}
	$more[] = array( 'file-check', __( 'Pro checks your files every day and emails you the moment one changes, so a hack is found in hours, not months.', 'keel-speed-security' ) );
	$more   = array_slice( $more, 0, 3 );
	?>
	<section class="st-stopped" aria-labelledby="st-stopped-title">
		<div class="st-stopped__num">
			<span class="st-stopped__kicker"><?php echo wp_kses( keel_icon( 'shield', 14 ), keel_allowed_html() ); ?><?php esc_html_e( 'Last 30 days', 'keel-speed-security' ); ?></span>
			<?php if ( $d['total'] ) : ?>
				<h2 id="st-stopped-title"><?php echo wp_kses( sprintf( /* translators: %s: number */ _n( 'Keel stopped %s attack', 'Keel stopped %s attacks', $d['total'], 'keel-speed-security' ), '<b>' . esc_html( number_format_i18n( $d['total'] ) ) . '</b>' ), array( 'b' => array() ) ); ?></h2>
			<?php else : ?>
				<h2 id="st-stopped-title"><?php esc_html_e( 'A quiet month: no attacks got through', 'keel-speed-security' ); ?></h2>
			<?php endif; ?>
			<ul class="st-stopped__chips">
				<li><b><?php echo esc_html( number_format_i18n( $d['logins'] ) ); ?></b> <?php esc_html_e( 'login attempts', 'keel-speed-security' ); ?></li>
				<li><b><?php echo esc_html( number_format_i18n( $d['probes'] ) ); ?></b> <?php esc_html_e( 'probes and bad bots', 'keel-speed-security' ); ?></li>
				<li><b><?php echo esc_html( number_format_i18n( $d['spam'] ) ); ?></b> <?php esc_html_e( 'spam forms', 'keel-speed-security' ); ?></li>
				<li><b><?php echo esc_html( number_format_i18n( $d['bans'] ) ); ?></b> <?php esc_html_e( 'banned now', 'keel-speed-security' ); ?></li>
			</ul>
		</div>
		<div class="st-stopped__pro">
			<h3><?php esc_html_e( 'Keel Pro would also have…', 'keel-speed-security' ); ?></h3>
			<ul>
				<?php foreach ( $more as $m ) : ?>
					<li><?php echo wp_kses( keel_icon( $m[0], 16 ), keel_allowed_html() ); ?><span><?php echo esc_html( $m[1] ); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<a class="st-stopped__btn" href="<?php echo esc_url( keel_upgrade_url( 'stopped' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See what Keel Pro adds', 'keel-speed-security' ); ?><?php echo wp_kses( keel_icon( 'external', 14 ), keel_allowed_html() ); ?></a>
		</div>
	</section>
	<?php
}
