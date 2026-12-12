<?php
/**
 * Simple mode: a one-page view for people who just want things to work.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The current user's view.
 *
 * @return string Simple | full.
 */
function keel_ui_mode() {
	$mode = (string) get_user_meta( get_current_user_id(), '_keel_ui_mode', true );
	if ( '' === $mode ) {
		$mode = (string) get_option( 'keel_ui_mode', 'full' );
	}
	return 'simple' === $mode ? 'simple' : 'full';
}

/**
 * Every "category/section" this edition has.
 *
 * @return string[]
 */
function keel_simple_known_sections() {
	static $known = null;
	if ( null === $known ) {
		$known = array_values( array_unique( array_filter( (array) ( keel_settings_defaults()['_sections'] ?? array() ) ) ) );
	}
	return $known;
}

/**
 * Cards of the simple view.
 *
 * @return array Key => { icon, title, text, sections[], fields[], extra, warn }.
 */
function keel_simple_cards() {
	return array(
		'speed'       => array(
			'icon'     => 'rocket',
			'title'    => __( 'Faster website', 'keel-speed-security' ),
			'text'     => __( 'Pictures load when they are needed and get smaller, pages get lighter, and old clutter is cleaned from the database every week.', 'keel-speed-security' ),
			'sections' => array( 'speed/lazy', 'speed/images', 'speed/minify', 'speed/database', 'speed/background', 'cleanup/frontend' ),
			'fields'   => array( 'lazy_enabled', 'preload_hero', 'webp_on_upload', 'webp_quality', 'compress_on_upload', 'prefetch_enabled', 'minify_html', 'minify_css', 'db_cleanup_enabled', 'disable_emojis', 'heartbeat_mode' ),
		),
		'cache'       => array(
			'icon'     => 'zap',
			'title'    => __( 'Instant pages', 'keel-speed-security' ),
			'text'     => __( 'Keeps ready-made copies of your pages so they open almost instantly, even when many people visit at once. Updates itself when you edit.', 'keel-speed-security' ),
			'sections' => array( 'caching/page_cache', 'caching/browser_cache' ),
			'fields'   => array( 'page_cache_enabled', 'preload_enabled', 'browser_cache_enabled' ),
		),
		'protect'     => array(
			'icon'     => 'shield',
			'title'    => __( 'Block hackers', 'keel-speed-security' ),
			'text'     => __( 'Stops password guessing, scanning robots and known attackers before they reach your site, and closes the doors hackers use most.', 'keel-speed-security' ),
			'sections' => array( 'firewall/blocked', 'firewall/visitor_ip', 'firewall/lockouts', 'firewall/probing', 'firewall/requests', 'firewall/lists', 'firewall/blocklists', 'hardening/wordpress', 'hardening/headers' ),
			'fields'   => array( 'limit_login_enabled', 'limit_login_attempts', 'limit_login_hours', 'perma_enabled', 'probe_enabled', 'forms_enabled', 'forms_captcha', 'rate_limit_enabled', 'block_bad_bots', 'waf_mode', 'blocklists', 'hub_share_bans', 'hub_share_spam', 'hidden_login_ban', 'disable_xmlrpc', 'block_user_enum', 'disable_file_edit', 'security_headers' ),
			'views'    => array( 'blocked', 'security_log', 'health' ),
		),
		'login'       => array(
			'icon'     => 'lock',
			'title'    => __( 'Safe logins', 'keel-speed-security' ),
			'text'     => __( 'Refuses weak and leaked passwords, stops login robots, and emails you when someone logs in from a new device.', 'keel-speed-security' ),
			'sections' => array( 'login/login_page', 'login/passwords', 'login/botcheck', 'login/alerts' ),
			'fields'   => array( 'custom_login_enabled', 'custom_login_slug', 'password_min_length', 'password_block_pwned', 'honeypot_enabled', 'alert_new_device', 'alert_new_admin' ),
			'views'    => array( 'security_log' ),
		),
		'twofa'       => array(
			'icon'     => 'phone',
			'title'    => __( 'Login codes', 'keel-speed-security' ),
			'text'     => __( 'After the password, a 6-digit code is emailed to the person logging in. Even a stolen password is then useless.', 'keel-speed-security' ),
			'sections' => array( 'login/twofa' ),
			'fields'   => array( 'twofa_roles' ),
		),
		'watch'       => array(
			'icon'     => 'bell',
			'title'    => __( 'Watch for problems', 'keel-speed-security' ),
			'text'     => __( 'Checks your files every day, tells you when something needs updating, keeps a history of changes and sends a short weekly summary.', 'keel-speed-security' ),
			'sections' => array( 'monitoring/integrity', 'monitoring/software', 'monitoring/activity', 'monitoring/privacy', 'monitoring/security_log', 'monitoring/report' ),
			'fields'   => array( 'integrity_enabled', 'updates_check_enabled', 'activity_enabled', 'report_enabled', 'log_retention_days' ),
			'views'    => array( 'scan', 'activity', 'integrity', 'software', 'links' ),
		),
		'google'      => array(
			'icon'     => 'search',
			'title'    => __( 'Found on Google', 'keel-speed-security' ),
			'text'     => __( 'Adds titles, descriptions and a map of your pages for Google and Bing, and tells them right away when you publish something new.', 'keel-speed-security' ),
			'sections' => array( 'seo/identity', 'seo/status', 'seo/appearance', 'seo/sitemap', 'seo/indexing', 'seo/breadcrumbs', 'seo/audit' ),
			'fields'   => array( 'seo_enabled', 'sitemap_enabled', 'indexnow_enabled', 'breadcrumbs_schema' ),
			'views'    => array( 'audit' ),
		),
		'email'       => array(
			'icon'     => 'mail',
			'title'    => __( 'Email history', 'keel-speed-security' ),
			'text'     => __( 'Keeps a list of every email the site sends, so you can see what went out and whether it arrived.', 'keel-speed-security' ),
			'sections' => array( 'tools/email' ),
			'fields'   => array( 'email_log' ),
			'views'    => array( 'email' ),
		),
		'links'       => array(
			'icon'     => 'shuffle',
			'title'    => __( 'Fix broken links', 'keel-speed-security' ),
			'text'     => __( 'Old addresses keep working when you rename or move a page, and you can see which links lead nowhere.', 'keel-speed-security' ),
			'sections' => array( 'tools/redirects' ),
			'fields'   => array( 'redirects_enabled', 'auto_redirects', 'log_404' ),
			'views'    => array( 'redirects' ),
		),
		'comments'    => array(
			'icon'     => 'message',
			'title'    => __( 'No comments', 'keel-speed-security' ),
			'text'     => __( 'Removes comments everywhere. Most business sites never use them, but spam robots love them.', 'keel-speed-security' ),
			'sections' => array( 'tools/comments' ),
		),
		'maintenance' => array(
			'icon'     => 'cone',
			'title'    => __( 'Back soon page', 'keel-speed-security' ),
			'text'     => __( 'Visitors see a friendly "we\'ll be back soon" page while you work on the site. You still see the real site when logged in.', 'keel-speed-security' ),
			'sections' => array( 'tools/maintenance' ),
			'fields'   => array( 'maintenance_title', 'maintenance_message' ),
			'extra'    => array( 'maintenance_enabled' => 1 ),
			'warn'     => __( 'When this is on, visitors cannot see your site.', 'keel-speed-security' ),
		),
	);
}

/**
 * Pages Simple mode can open: key => [ category, section, icon, title, what you see ].
 *
 * @return array
 */
function keel_simple_views() {
	return array(
		'email'        => array( 'tools', 'email', 'mail', __( 'Sent emails', 'keel-speed-security' ), __( 'Every email the site sent, and whether it arrived.', 'keel-speed-security' ) ),
		'blocked'      => array( 'firewall', 'blocked', 'shield', __( 'Blocked addresses', 'keel-speed-security' ), __( 'Who is blocked or banned right now and why, with Unblock.', 'keel-speed-security' ) ),
		'backups'      => array( 'tools', 'backups', 'hard-drive', __( 'Backups', 'keel-speed-security' ), __( 'Your backups, with Download and Restore.', 'keel-speed-security' ) ),
		'links'        => array( 'monitoring', 'links', 'external', __( 'Broken links', 'keel-speed-security' ), __( 'Links and images on your pages that lead nowhere.', 'keel-speed-security' ) ),
		'scan'         => array( 'monitoring', 'scan', 'shield', __( 'Threat scan', 'keel-speed-security' ), __( 'Known security holes in WordPress, plugins and themes, and Google\'s blocklist.', 'keel-speed-security' ) ),
		'security_log' => array( 'monitoring', 'security_log', 'alert', __( 'Security log', 'keel-speed-security' ), __( 'Failed logins, blocked attacks, bans and file scans.', 'keel-speed-security' ) ),
		'activity'     => array( 'monitoring', 'activity', 'activity', __( 'Activity log', 'keel-speed-security' ), __( 'Who changed what in wp-admin, and when.', 'keel-speed-security' ) ),
		'redirects'    => array( 'tools', 'redirects', 'shuffle', __( 'Redirects & missing pages', 'keel-speed-security' ), __( 'Links that lead nowhere, where visitors came from, and redirects.', 'keel-speed-security' ) ),
		'integrity'    => array( 'monitoring', 'integrity', 'file-check', __( 'File check', 'keel-speed-security' ), __( 'Changed WordPress files and scripts hidden in uploads.', 'keel-speed-security' ) ),
		'software'     => array( 'monitoring', 'software', 'refresh', __( 'Updates & risky plugins', 'keel-speed-security' ), __( 'What needs updating and what has known security problems.', 'keel-speed-security' ) ),
		'health'       => array( 'hardening', 'health', 'check-circle', __( 'Security health', 'keel-speed-security' ), __( 'The security checklist and what to fix next.', 'keel-speed-security' ) ),
		'audit'        => array( 'seo', 'audit', 'search', __( 'SEO check', 'keel-speed-security' ), __( 'Pages with missing or too-long titles and descriptions.', 'keel-speed-security' ) ),
	);
}

/**
 * Whether a settings page may be shown as a simple page.
 *
 * @param string $category Category.
 * @param string $section Section.
 * @return string View key, or ''.
 */
function keel_simple_view_key( $category, $section ) {
	foreach ( keel_simple_views() as $key => $view ) {
		if ( $view[0] === $category && $view[1] === $section ) {
			return $key;
		}
	}
	return '';
}

/**
 * A log or list as a simple page: back link, title, the real panel.
 *
 * @param string $category Category.
 * @param string $section Section.
 */
function keel_admin_render_simple_view( $category, $section ) {
	$view   = keel_simple_views()[ keel_simple_view_key( $category, $section ) ];
	$schema = keel_admin_schema();
	$data   = $schema[ $category ]['sections'][ $section ];
	?>
	<div class="wrap st-wrap st-simple-wrap">
		<h1 class="screen-reader-text"><?php echo esc_html( $view[3] ); ?></h1>
		<header class="st-simple__top">
			<span class="st-brand__logo"><?php echo wp_kses( keel_icon( 'shield', 22 ), keel_allowed_html() ); ?></span>
			<div class="st-simple__brand">
				<strong>Keel</strong>
				<small><?php echo esc_html( keel_simple_site_label() ); ?></small>
			</div>
			<?php keel_simple_mode_switch(); ?>
		</header>

		<main class="st-main st-simple-view">
			<a class="st-simple-view__back" href="<?php echo esc_url( keel_admin_url( 'overview' ) ); ?>"><?php echo wp_kses( keel_icon( 'chevron', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Back to my site', 'keel-speed-security' ); ?></span></a>
			<?php keel_admin_render_notices(); ?>
			<header class="st-page-header">
				<span class="st-page-header__icon"><?php echo wp_kses( keel_icon( $view[2], 28 ), keel_allowed_html() ); ?></span>
				<div>
					<h2><?php echo esc_html( $view[3] ); ?></h2>
					<p><?php echo esc_html( $view[4] ); ?></p>
				</div>
			</header>
			<?php keel_simple_views_nav( $category . '/' . $section ); ?>
			<?php
			$switchable = ! in_array( $category, keel_sections_always_on(), true );
			if ( $switchable && keel_section_disabled( $category, $section ) && ! keel_network_locked( $category . '/' . $section ) ) {
				keel_admin_notice( 'info', __( 'This part is switched off, so nothing new is recorded. Switch on its card on the main page to use it.', 'keel-speed-security' ) );
			}
			if ( ! empty( $data['panel'] ) && function_exists( $data['panel'] ) ) {
				echo '<div class="st-panel">';
				call_user_func( $data['panel'] );
				echo '</div>';
			}
			?>
		</main>
	</div>
	<?php
}

/**
 * Chips linking every log and list (the current one highlighted).
 *
 * @param string $current "category/section" of the open page, or ''.
 */
function keel_simple_views_nav( $current = '' ) {
	echo '<nav class="st-simple-views" aria-label="' . esc_attr__( 'Logs & lists', 'keel-speed-security' ) . '">';
	foreach ( keel_simple_views() as $view ) {
		$here = $view[0] . '/' . $view[1] === $current;
		echo wp_kses( '<a class="st-simple-views__item' . ( $here ? ' is-current' : '' ) . '" href="' . esc_url( keel_admin_url( $view[0], $view[1] ) ) . '"' . ( $here ? ' aria-current="page"' : '' ) . '>' . keel_icon( $view[2], 15 ) . '<span>' . esc_html( $view[3] ) . '</span></a>', keel_allowed_html() );
	}
	echo '</nav>';
}

/**
 * Settings a card switches on, from the welcome tour's recommendations.
 *
 * @param array $card Card.
 * @return array Key => value.
 */
function keel_simple_card_values( $card ) {
	$content = keel_tour_content();
	$values  = array();
	foreach ( $card['sections'] as $key ) {
		list( $cat, $sec ) = explode( '/', $key );
		$values = array_merge( $values, (array) ( $content[ $cat ]['sections'][ $sec ]['on'] ?? array() ) );
	}
	return array_merge( $values, (array) ( $card['extra'] ?? array() ) );
}

/**
 * State of a card.
 *
 * @param array $card Card.
 * @return array { state: on | partial | off, locked: bool (set by the network) }.
 */
function keel_simple_card_state( $card ) {
	$content = keel_tour_content();
	$on      = 0;
	$locked  = 0;
	$pro     = 0;
	foreach ( $card['sections'] as $key ) {
		list( $cat, $sec ) = explode( '/', $key );
		if ( ! in_array( $key, keel_simple_known_sections(), true ) ) {
			++$pro; // Not part of this edition: not counted either way.
			continue;
		}
		$locked += keel_network_locked( $key ) ? 1 : 0;
		$ok      = ! keel_section_disabled( $cat, $sec );
		$values  = (array) ( $content[ $cat ]['sections'][ $sec ]['on'] ?? array() );
		foreach ( $card['extra'] ?? array() as $name => $value ) {
			if ( ( keel_settings_defaults()['_sections'][ $name ] ?? '' ) === $key ) {
				$values[ $name ] = $value;
			}
		}
		foreach ( $values as $name => $value ) {
			if ( ! array_key_exists( $name, keel_settings_defaults() ) ) {
				continue; // Not part of this edition.
			}
			if ( (string) keel_setting_raw( $name ) !== (string) $value ) {
				$ok = false;
			}
		}
		$on += $ok ? 1 : 0;
	}
	$total = count( $card['sections'] ) - $pro;
	return array(
		'state'  => $total && $on === $total ? 'on' : ( $on ? 'partial' : 'off' ),
		'locked' => $total && $locked === $total,
	);
}

/**
 * Switch a card on or off.
 *
 * @param string $key Card key.
 * @param bool   $on On.
 * @return bool Whether the card exists.
 */
function keel_simple_switch( $key, $on ) {
	$cards = keel_simple_cards();
	if ( ! isset( $cards[ $key ] ) ) {
		return false;
	}
	$card     = $cards[ $key ];
	$sections = array_values( array_filter( $card['sections'], function ( $s ) { return ! keel_network_locked( $s ); } ) );
	$disabled = keel_disabled_sections();

	if ( $on ) {
		keel_set_disabled_sections( array_diff( $disabled, $sections ) );
		$values = keel_simple_card_values( $card );
		if ( $values ) {
			keel_settings_apply( $values );
		}
	} else {
		keel_set_disabled_sections( array_merge( $disabled, $sections ) );
	}
	if ( function_exists( 'keel_activity' ) ) {
		/* translators: 1: card, 2: on or off */
		keel_activity( sprintf( __( 'Simple view: %1$s switched %2$s', 'keel-speed-security' ), $card['title'], $on ? __( 'on', 'keel-speed-security' ) : __( 'off', 'keel-speed-security' ) ), '', 'settings' );
	}
	return true;
}

/**
 * The "Simple mode" switch (both views).
 *
 * @param string $class Extra class.
 */
function keel_simple_mode_switch( $class = '' ) {
	$simple = 'simple' === keel_ui_mode();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-modeswitch <?php echo esc_attr( $class ); ?>">
		<input type="hidden" name="action" value="keel_ui_mode">
		<input type="hidden" name="_st_return" value="<?php echo esc_attr( keel_admin_url( 'overview' ) ); ?>">
		<?php wp_nonce_field( 'keel_ui_mode' ); ?>
		<input type="hidden" name="mode" value="full">
		<label>
			<input type="checkbox" name="mode" value="simple" <?php checked( $simple ); ?> onchange="this.form.submit()">
			<span class="st-modeswitch__track" aria-hidden="true"><span></span></span>
			<span class="st-modeswitch__text"><strong><?php esc_html_e( 'Simple mode', 'keel-speed-security' ); ?></strong></span>
		</label>
		<noscript><button type="submit" class="st-btn st-btn--small"><?php esc_html_e( 'Apply', 'keel-speed-security' ); ?></button></noscript>
	</form>
	<?php
}

/**
 * What a card did, in plain words: one main line and a few details.
 *
 * @param string $key Card key.
 * @param bool   $on Whether the card is on.
 * @param array  $data keel_dashboard_data().
 * @return array { main, facts[], tone.
 */
function keel_simple_facts( $key, $on, $data ) {
	$n = function ( $value ) {
		return number_format_i18n( (int) $value );
	};
	if ( ! $on && 'maintenance' !== $key && 'comments' !== $key ) {
		return array( 'main' => __( 'Not running', 'keel-speed-security' ), 'facts' => array() );
	}

	switch ( $key ) {
		case 'speed':
			$facts = array();
			if ( keel_setting( 'preload_hero' ) ) {
				$facts[] = __( 'The main picture of each page loads first', 'keel-speed-security' );
			}
			$facts[] = __( 'Extras WordPress adds by default are left out', 'keel-speed-security' );
			return array( 'main' => __( 'Pictures load only when visitors scroll to them', 'keel-speed-security' ), 'facts' => $facts );

		case 'cache':
			$host = function_exists( 'keel_host_cache' ) ? keel_host_cache() : '';
			if ( $host ) {
				/* translators: %s: hosting company */
				return array( 'main' => sprintf( __( 'Your host (%s) keeps the copies', 'keel-speed-security' ), $host ), 'facts' => array( __( 'Pages open almost instantly', 'keel-speed-security' ) ) );
			}
			$pages = get_transient( 'keel_simple_cached_pages' );
			if ( false === $pages ) {
				$pages = function_exists( 'keel_cache_stats' ) ? (int) keel_cache_stats( keel_cache_dir( 'page' ) )['files'] : 0;
				set_transient( 'keel_simple_cached_pages', $pages, 10 * MINUTE_IN_SECONDS );
			}
			return array(
				/* translators: %s: count */
				'main'  => sprintf( _n( '%s page ready to open instantly', '%s pages ready to open instantly', $pages, 'keel-speed-security' ), $n( $pages ) ),
				'facts' => array( __( 'Copies refresh by themselves when you edit', 'keel-speed-security' ), __( 'Returning visitors reuse pictures and styles', 'keel-speed-security' ) ),
			);

		case 'protect':
			return array(
				/* translators: %s: count */
				'main'  => sprintf( _n( '%s attack stopped this week', '%s attacks stopped this week', $data['stopped'], 'keel-speed-security' ), $n( $data['stopped'] ) ),
				/* translators: %s: count */
				'facts' => array( sprintf( _n( '%s address blocked right now', '%s addresses blocked right now', $data['bans'], 'keel-speed-security' ), $n( $data['bans'] ) ), __( 'Known attackers are blocked before they try anything', 'keel-speed-security' ) ),
			);

		case 'login':
			return array(
				/* translators: %s: count */
				'main'  => sprintf( _n( '%s wrong password stopped this week', '%s wrong passwords stopped this week', $data['failed'], 'keel-speed-security' ), $n( $data['failed'] ) ),
				/* translators: %s: count */
				'facts' => array( sprintf( _n( '%s login this week', '%s logins this week', $data['logins'], 'keel-speed-security' ), $n( $data['logins'] ) ), __( 'You get an email when someone logs in from a new device', 'keel-speed-security' ) ),
			);

		case 'twofa':
			return array( 'main' => __( 'Every login needs a code from email', 'keel-speed-security' ), 'facts' => array( __( 'A stolen password alone is not enough', 'keel-speed-security' ) ) );

		case 'watch':
			$soft  = function_exists( 'keel_software_summary' ) ? keel_software_summary() : array( 'outdated' => 0, 'vulnerable' => 0 );
			$main  = $soft['outdated']
				/* translators: %s: count */
				? sprintf( _n( '%s update waiting', '%s updates waiting', $soft['outdated'], 'keel-speed-security' ), $n( $soft['outdated'] ) )
				: __( 'Everything is up to date', 'keel-speed-security' );
			/* translators: %s: count */
			$facts = array( sprintf( _n( '%s change recorded this week', '%s changes recorded this week', $data['changes'], 'keel-speed-security' ), $n( $data['changes'] ) ) );
			if ( $soft['vulnerable'] ) {
				/* translators: %s: count */
				array_unshift( $facts, sprintf( _n( '%s plugin has a known security problem: update it', '%s plugins have a known security problem: update them', $soft['vulnerable'], 'keel-speed-security' ), $n( $soft['vulnerable'] ) ) );
			}
			return array( 'main' => $main, 'facts' => $facts, 'tone' => $soft['vulnerable'] ? 'bad' : ( $soft['outdated'] ? 'warn' : 'ok' ) );

		case 'google':
			$visible = (bool) get_option( 'blog_public' );
			return array(
				'main'  => $visible ? __( 'Google can find your site', 'keel-speed-security' ) : __( 'Hidden from Google (Settings > Reading)', 'keel-speed-security' ),
				'tone'  => $visible ? 'ok' : 'bad',
				'facts' => array(
					/* translators: %s: count */
					sprintf( _n( '%s page published', '%s pages published', $data['published'], 'keel-speed-security' ), $n( $data['published'] ) ),
					__( 'Every page gets a title, a description and a Google preview', 'keel-speed-security' ),
					__( 'Sitemap and instant indexing: Keel Pro', 'keel-speed-security' ),
				),
			);

		case 'email':
			$facts = array();
			if ( $data['mail_fail'] ) {
				/* translators: %s: count */
				$facts[] = sprintf( _n( '%s email failed to send', '%s emails failed to send', $data['mail_fail'], 'keel-speed-security' ), $n( $data['mail_fail'] ) );
			} else {
				$facts[] = __( 'No failed emails this week', 'keel-speed-security' );
			}
			/* translators: %s: count */
			return array( 'main' => sprintf( _n( '%s email sent this week', '%s emails sent this week', $data['sent'], 'keel-speed-security' ), $n( $data['sent'] ) ), 'facts' => $facts, 'tone' => $data['mail_fail'] ? 'warn' : 'ok' );

		case 'links':
			$count = function_exists( 'keel_redirects' ) ? count( keel_redirects() ) : 0;
			return array(
				/* translators: %s: count */
				'main'  => sprintf( _n( '%s old address sent to the right page', '%s old addresses sent to the right page', $count, 'keel-speed-security' ), $n( $count ) ),
				/* translators: %s: count */
				'facts' => array( sprintf( _n( '%s missing page visited this week', '%s missing pages visited this week', $data['missing'], 'keel-speed-security' ), $n( $data['missing'] ) ) ),
			);

		case 'comments':
			return array( 'main' => $on ? __( 'Comments are off everywhere', 'keel-speed-security' ) : __( 'Visitors can leave comments', 'keel-speed-security' ), 'facts' => array() );

		case 'backups':
			$list = function_exists( 'keel_backups' ) ? keel_backups() : array();
			$auto = (bool) keel_setting( 'backups_enabled' );
			if ( ! $list ) {
				return $auto
					? array( 'main' => __( 'The first backup runs tonight', 'keel-speed-security' ), 'facts' => array(), 'tone' => 'warn' )
					: array( 'main' => __( 'No backup yet: "Back up now" makes one', 'keel-speed-security' ), 'facts' => array(), 'tone' => 'ok' );
			}
			$old = $auto && (int) $list[0]['time'] < time() - 8 * DAY_IN_SECONDS;
			return array(
				/* translators: %s: time */
				'main'  => sprintf( __( 'Last backup %s ago', 'keel-speed-security' ), human_time_diff( (int) $list[0]['time'] ) ),
				/* translators: %d: count */
				'facts' => array( sprintf( _n( '%d backup kept', '%d backups kept', count( $list ), 'keel-speed-security' ), count( $list ) ) ),
				'tone'  => $old ? 'warn' : 'ok',
			);

		case 'maintenance':
			return array( 'main' => $on ? __( 'Visitors see the "back soon" page', 'keel-speed-security' ) : __( 'Visitors see your site', 'keel-speed-security' ), 'facts' => array(), 'tone' => $on ? 'bad' : 'ok' );
	}
	return array( 'main' => '', 'facts' => array() );
}

/**
 * The simple view page.
 */
function keel_admin_render_simple() {
	$cards  = keel_simple_cards();
	$states = array();
	foreach ( $cards as $key => $card ) {
		$states[ $key ] = keel_simple_card_state( $card );
	}
	$main      = array( 'speed', 'cache', 'protect', 'login', 'watch', 'google' );
	$main_on   = count( array_filter( $main, function ( $k ) use ( $states ) { return 'on' === $states[ $k ]['state']; } ) );
	$attention = function_exists( 'keel_dashboard_attention' ) ? array_slice( keel_dashboard_attention(), 0, 3 ) : array();
	$data      = function_exists( 'keel_dashboard_data' ) ? keel_dashboard_data() : array( 'stopped' => 0, 'logins' => 0, 'failed' => 0, 'bans' => 0, 'missing' => 0, 'sent' => 0, 'mail_fail' => 0, 'changes' => 0, 'published' => 0 );
	// What each card did, and its colour.
	$all_facts = array();
	$tones     = array();
	foreach ( $cards as $key => $card ) {
		$state             = $states[ $key ]['state'];
		$all_facts[ $key ] = keel_simple_facts( $key, 'off' !== $state, $data );
		if ( 'maintenance' === $key || 'comments' === $key ) {
			$tones[ $key ] = $all_facts[ $key ]['tone'] ?? 'ok';
		} elseif ( 'off' === $state ) {
			$tones[ $key ] = in_array( $key, $main, true ) ? 'warn' : 'off';
		} elseif ( 'partial' === $state ) {
			$tones[ $key ] = 'warn';
		} else {
			$tones[ $key ] = $all_facts[ $key ]['tone'] ?? 'ok';
		}
	}
	$any_bad   = in_array( 'bad', $tones, true );
	$flagged   = array();
	foreach ( $tones as $key => $tone ) {
		if ( $any_bad ? 'bad' === $tone : 'warn' === $tone ) {
			$flagged[] = $cards[ $key ]['title'];
		}
	}
	$all_good  = $main_on === count( $main ) && ! $attention && ! $any_bad && ! in_array( 'warn', $tones, true );
	$return    = keel_admin_url( 'overview' );
	$emails    = function_exists( 'keel_admin_emails' ) ? implode( ', ', keel_admin_emails() ) : '';
	$maint_on  = 'on' === $states['maintenance']['state'];
	?>
	<div class="wrap st-wrap st-simple-wrap">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Keel', 'keel-speed-security' ); ?></h1>

		<header class="st-simple__top">
			<span class="st-brand__logo"><?php echo wp_kses( keel_icon( 'shield', 22 ), keel_allowed_html() ); ?></span>
			<div class="st-simple__brand">
				<strong>Keel</strong>
				<small><?php echo esc_html( keel_simple_site_label() ); ?></small>
			</div>
			<?php keel_render_support_nav( 'st-supportnav--top' ); ?>
			<?php keel_simple_mode_switch(); ?>
		</header>

		<?php keel_admin_render_notices(); ?>
		<?php
		if ( function_exists( 'keel_render_notice_box' ) ) {
			keel_render_notice_box( $return );
		}
		?>

		<section class="st-simple__hero st-simple__hero--<?php echo esc_attr( $any_bad ? 'bad' : ( $all_good ? 'ok' : 'warn' ) ); ?>">
			<span class="st-simple__hero-icon"><?php echo wp_kses( keel_icon( $all_good && ! $maint_on ? 'check-circle' : 'alert', 44 ), keel_allowed_html() ); ?></span>
			<div>
				<h2>
					<?php
					if ( $maint_on ) {
						esc_html_e( 'Visitors see the "back soon" page right now', 'keel-speed-security' );
					} elseif ( $all_good ) {
						esc_html_e( 'Your site is fast and protected', 'keel-speed-security' );
					} elseif ( $any_bad ) {
						/* translators: %s: card names */
						echo esc_html( sprintf( __( 'Needs your attention: %s', 'keel-speed-security' ), implode( ', ', $flagged ) ) );
					} elseif ( $main_on < count( $main ) ) {
						/* translators: 1: on, 2: total */
						echo esc_html( sprintf( __( '%1$d of %2$d protections are on', 'keel-speed-security' ), $main_on, count( $main ) ) );
					} else {
						esc_html_e( 'Almost there: a few things need a look', 'keel-speed-security' );
					}
					?>
				</h2>
				<p>
					<?php
					echo esc_html(
						$all_good
							? __( 'Everything below runs on its own. You only need to come back if we email you.', 'keel-speed-security' )
							: ( $flagged && ! $any_bad
								/* translators: %s: card names */
								? sprintf( __( 'Have a look at: %s. Cards that are off switch on with one click and set themselves up.', 'keel-speed-security' ), implode( ', ', $flagged ) )
								: __( 'Switch on the cards below that are off. Each one sets itself up automatically.', 'keel-speed-security' ) )
					);
					?>
				</p>
				<?php if ( $attention ) : ?>
					<ul class="st-simple__attention">
						<?php foreach ( $attention as $item ) : ?>
							<li><?php echo wp_kses( keel_icon( 'bad' === $item[0] ? 'alert' : 'info', 16 ), keel_allowed_html() ); ?><span><?php echo esc_html( $item[1] ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</section>

		<section class="st-simple__week" aria-label="<?php esc_attr_e( 'This week', 'keel-speed-security' ); ?>">
			<h2><?php esc_html_e( 'This week', 'keel-speed-security' ); ?></h2>
			<div class="st-simple__stats">
				<?php
				$week = array(
					array( 'shield', $data['stopped'], _n( 'attack stopped', 'attacks stopped', $data['stopped'], 'keel-speed-security' ) ),
					array( 'login', $data['logins'], _n( 'login', 'logins', $data['logins'], 'keel-speed-security' ) ),
					array( 'mail', $data['sent'], _n( 'email sent', 'emails sent', $data['sent'], 'keel-speed-security' ) ),
					array( 'activity', $data['changes'], _n( 'change made', 'changes made', $data['changes'], 'keel-speed-security' ) ),
				);
				foreach ( $week as $stat ) :
					?>
					<div class="st-sstat">
						<span class="st-sstat__icon"><?php echo wp_kses( keel_icon( $stat[0], 22 ), keel_allowed_html() ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( (int) $stat[1] ) ); ?></strong>
						<span><?php echo esc_html( $stat[2] ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</section>

		<?php
		if ( function_exists( 'keel_render_join_card' ) ) {
			keel_render_join_card( $return );
		}
		?>

		<div class="st-simple__grid">
			<?php foreach ( $cards as $key => $card ) : ?>
				<?php
				$state = $states[ $key ];
				$is_on = 'on' === $state['state'];
				$next  = $is_on ? 0 : 1;
				$facts = $all_facts[ $key ];
				$tone  = $tones[ $key ];
				?>
				<article class="st-scard st-scard--<?php echo esc_attr( $state['state'] ); ?> st-scard--tone-<?php echo esc_attr( $tone ); ?>">
					<div class="st-scard__head">
						<span class="st-scard__icon"><?php echo wp_kses( keel_icon( $card['icon'], 30 ), keel_allowed_html() ); ?></span>
						<h3><?php echo esc_html( $card['title'] ); ?></h3>
					</div>
					<p class="st-scard__text"><?php echo esc_html( $card['text'] ); ?></p>
					<?php if ( $facts['main'] ) : ?>
						<div class="st-scard__now">
							<p class="st-scard__main"><?php echo wp_kses( keel_icon( 'activity', 15 ), keel_allowed_html() ); ?><span><?php echo esc_html( $facts['main'] ); ?></span></p>
							<?php if ( $facts['facts'] ) : ?>
								<ul class="st-scard__facts">
									<?php foreach ( $facts['facts'] as $fact ) : ?>
										<li><?php echo esc_html( $fact ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( ! empty( $card['warn'] ) && $is_on ) : ?>
						<p class="st-scard__warn"><?php echo wp_kses( keel_icon( 'alert', 15 ), keel_allowed_html() ); ?><?php echo esc_html( $card['warn'] ); ?></p>
					<?php endif; ?>
					<div class="st-scard__foot">
						<?php if ( $state['locked'] ) : ?>
							<span class="st-scard__managed"><?php echo wp_kses( keel_icon( 'globe', 16 ), keel_allowed_html() ); ?><?php echo esc_html( $is_on ? __( 'On for the whole network', 'keel-speed-security' ) : __( 'Set by your network administrator', 'keel-speed-security' ) ); ?></span>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="keel_simple_toggle">
								<input type="hidden" name="card" value="<?php echo esc_attr( $key ); ?>">
								<input type="hidden" name="on" value="<?php echo (int) $next; ?>">
								<input type="hidden" name="_st_return" value="<?php echo esc_attr( $return ); ?>">
								<?php wp_nonce_field( 'keel_simple_toggle' ); ?>
								<button type="submit" class="st-bigswitch<?php echo $is_on ? ' is-on' : ''; ?>" role="switch" aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $card['title'] ); ?>"<?php echo 'maintenance' === $key && ! $is_on ? ' onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Visitors will see the "back soon" page instead of your site. Continue?', 'keel-speed-security' ) ) ) . ')"' : ''; ?>>
									<span class="st-bigswitch__track"><span class="st-bigswitch__knob"></span></span>
									<span class="st-bigswitch__label"><?php echo esc_html( $is_on ? __( 'On', 'keel-speed-security' ) : ( 'partial' === $state['state'] ? __( 'Partly on', 'keel-speed-security' ) : __( 'Off', 'keel-speed-security' ) ) ); ?></span>
								</button>
							</form>
						<?php endif; ?>
					</div>
					<?php if ( ! empty( $card['views'] ) || ! empty( $card['fields'] ) ) : ?>
						<div class="st-scard__links">
							<?php foreach ( (array) ( $card['views'] ?? array() ) as $view_key ) : ?>
								<?php $view = keel_simple_views()[ $view_key ] ?? null; ?>
								<?php if ( $view ) : ?>
									<a class="st-scard__adjust-btn" href="<?php echo esc_url( keel_admin_url( $view[0], $view[1] ) ); ?>"><?php echo wp_kses( keel_icon( $view[2], 15 ), keel_allowed_html() ); ?><span><?php echo esc_html( $view[3] ); ?></span></a>
								<?php endif; ?>
							<?php endforeach; ?>
							<?php keel_simple_adjust( $key, $card, $state, $return ); ?>
						</div>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>

		<?php keel_render_support( $return ); ?>

		<section class="st-simple__actions">
			<h2><?php esc_html_e( 'Logs & lists', 'keel-speed-security' ); ?></h2>
			<div class="st-simple__buttons">
				<?php foreach ( keel_simple_views() as $view ) : ?>
					<a class="st-sbutton" href="<?php echo esc_url( keel_admin_url( $view[0], $view[1] ) ); ?>">
						<span class="st-sbutton__icon"><?php echo wp_kses( keel_icon( $view[2], 26 ), keel_allowed_html() ); ?></span>
						<strong><?php echo esc_html( $view[3] ); ?></strong>
						<small><?php echo esc_html( $view[4] ); ?></small>
					</a>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="st-simple__actions">
			<h2><?php esc_html_e( 'Quick actions', 'keel-speed-security' ); ?></h2>
			<div class="st-simple__buttons">
				<?php keel_simple_action( 'keel_clear_all_caches', 'refresh', __( 'Clear cache', 'keel-speed-security' ), __( 'Changes not showing? Press this.', 'keel-speed-security' ), $return ); ?>
				<a class="st-sbutton" href="<?php echo esc_url( keel_upgrade_url( 'simple-files' ) ); ?>" target="_blank" rel="noopener">
					<span class="st-sbutton__icon"><?php echo wp_kses( keel_icon( 'file-check', 26 ), keel_allowed_html() ); ?></span>
					<strong><?php esc_html_e( 'Check my files', 'keel-speed-security' ); ?> <?php echo wp_kses( keel_pro_badge(), keel_allowed_html() ); ?></strong>
					<small><?php esc_html_e( 'Available in Keel Pro: a daily check for hacked or changed files.', 'keel-speed-security' ); ?></small>
				</a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-sbutton st-sbutton--form">
					<input type="hidden" name="action" value="keel_simple_email">
					<input type="hidden" name="_st_return" value="<?php echo esc_attr( $return ); ?>">
					<?php wp_nonce_field( 'keel_simple_email' ); ?>
					<span class="st-sbutton__icon"><?php echo wp_kses( keel_icon( 'mail', 26 ), keel_allowed_html() ); ?></span>
					<strong><?php esc_html_e( 'Where alerts go', 'keel-speed-security' ); ?></strong>
					<span class="st-sbutton__row">
						<input type="email" class="st-input" name="notify_email" value="<?php echo esc_attr( $emails ); ?>" aria-label="<?php esc_attr_e( 'Email for reports and alerts', 'keel-speed-security' ); ?>" required>
						<button type="submit" class="st-btn st-btn--small st-btn--primary"><?php esc_html_e( 'Save', 'keel-speed-security' ); ?></button>
					</span>
				</form>
				<a class="st-sbutton" href="<?php echo esc_url( keel_admin_url( 'setup', 'tour' ) ); ?>">
					<span class="st-sbutton__icon"><?php echo wp_kses( keel_icon( 'sparkles', 26 ), keel_allowed_html() ); ?></span>
					<strong><?php esc_html_e( 'Run setup again', 'keel-speed-security' ); ?></strong>
					<small><?php esc_html_e( 'The step-by-step welcome tour.', 'keel-speed-security' ); ?></small>
				</a>
			</div>
		</section>

		<?php
		if ( function_exists( 'keel_render_promo' ) ) {
			keel_render_stopped();
			keel_render_promo();
		}
		?>

		<p class="st-simple__foot">
			<?php esc_html_e( 'Need more control? Turn off Simple mode at the top to see every setting.', 'keel-speed-security' ); ?>
		</p>
	</div>
	<?php
}

/**
 * "Adjust": the card's basic settings, saved without leaving Simple mode.
 *
 * @param string $key Card key.
 * @param array  $card Card.
 * @param array  $state keel_simple_card_state().
 * @param string $return Return URL.
 */
function keel_simple_adjust( $key, $card, $state, $return ) {
	$all    = keel_settings_fields();
	$fields = array();
	foreach ( (array) ( $card['fields'] ?? array() ) as $name ) {
		if ( isset( $all[ $name ] ) && ! keel_network_locked( $all[ $name ]['section'] ) ) {
			$fields[ $name ] = $all[ $name ];
		}
	}
	if ( ! $fields || $state['locked'] ) {
		return;
	}
	$dialog = 'keel-adjust-' . $key;
	?>
	<button type="button" class="st-scard__adjust-btn" data-mp-dialog="<?php echo esc_attr( $dialog ); ?>">
		<?php echo wp_kses( keel_icon( 'sliders', 15 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Adjust settings', 'keel-speed-security' ); ?></span>
	</button>
	<dialog class="st-adjust" id="<?php echo esc_attr( $dialog ); ?>" aria-labelledby="<?php echo esc_attr( $dialog . '-title' ); ?>">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-adjust__form">
			<input type="hidden" name="action" value="keel_simple_settings">
			<input type="hidden" name="card" value="<?php echo esc_attr( $key ); ?>">
			<input type="hidden" name="_st_return" value="<?php echo esc_attr( $return ); ?>">
			<?php wp_nonce_field( 'keel_simple_settings' ); ?>
			<header class="st-adjust__head">
				<span class="st-adjust__icon"><?php echo wp_kses( keel_icon( $card['icon'], 24 ), keel_allowed_html() ); ?></span>
				<div>
					<h2 id="<?php echo esc_attr( $dialog . '-title' ); ?>"><?php echo esc_html( $card['title'] ); ?></h2>
					<p><?php esc_html_e( 'The main switches and basic settings. Everything else keeps its recommended value.', 'keel-speed-security' ); ?></p>
				</div>
				<button type="button" class="st-modal__close" data-mp-dialog-close aria-label="<?php esc_attr_e( 'Close', 'keel-speed-security' ); ?>">&times;</button>
			</header>
			<div class="st-adjust__body">
				<?php if ( 'off' === $state['state'] ) : ?>
					<p class="st-adjust__note"><?php echo wp_kses( keel_icon( 'info', 15 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'This card is off. You can prepare the settings now; they apply once it is switched on.', 'keel-speed-security' ); ?></span></p>
				<?php endif; ?>
				<div class="st-items">
					<?php
					foreach ( $fields as $name => $field ) {
						unset( $field['depends'] ); // Every field of the card is shown.
						keel_admin_field( $name, $field );
					}
					?>
				</div>
			</div>
			<footer class="st-adjust__foot">
				<button type="button" class="st-btn" data-mp-dialog-close><?php esc_html_e( 'Cancel', 'keel-speed-security' ); ?></button>
				<button type="submit" class="st-btn st-btn--primary"><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Save changes', 'keel-speed-security' ); ?></span></button>
			</footer>
		</form>
	</dialog>
	<?php
}

/**
 * Under "Keel" in the Simple mode header.
 *
 * @return string
 */
function keel_simple_site_label() {
	$name = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	return '' === $name || 0 === strcasecmp( $name, 'Keel' ) ? (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) : $name;
}

/**
 * A big quick-action button.
 *
 * @param string $action Tool.
 * @param string $icon Icon.
 * @param string $title Title.
 * @param string $text Text.
 * @param string $return Return URL.
 */
function keel_simple_action( $action, $icon, $title, $text, $return ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
		<input type="hidden" name="_st_return" value="<?php echo esc_attr( $return ); ?>">
		<?php wp_nonce_field( $action ); ?>
		<button type="submit" class="st-sbutton">
			<span class="st-sbutton__icon"><?php echo wp_kses( keel_icon( $icon, 26 ), keel_allowed_html() ); ?></span>
			<strong><?php echo esc_html( $title ); ?></strong>
			<small><?php echo esc_html( $text ); ?></small>
		</button>
	</form>
	<?php
}
