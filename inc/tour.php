<?php
/**
 * Welcome tour: the first-run setup.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site types offered on the first step.
 *
 * @return array Type => [ icon, title, text ].
 */
function keel_tour_site_types() {
	return array(
		'business' => array( 'monitor', __( 'Business site', 'keel-speed-security' ), __( 'Company, services, portfolio, contact. Mostly pages.', 'keel-speed-security' ) ),
		'blog'     => array( 'file-text', __( 'Blog or magazine', 'keel-speed-security' ), __( 'Regular posts, categories and comments.', 'keel-speed-security' ) ),
		'shop'     => array( 'package', __( 'Online shop', 'keel-speed-security' ), __( 'WooCommerce with carts, checkout and accounts.', 'keel-speed-security' ) ),
		'headless' => array( 'plug', __( 'Headless', 'keel-speed-security' ), __( 'A separate front end reads the content through the API.', 'keel-speed-security' ) ),
	);
}

/**
 * Tour content for each area.
 *
 * @return array
 */
function keel_tour_content() {
	$sites = array( 'business', 'blog', 'shop' );

	return array(
		'speed'      => array(
			'kicker'   => __( 'Make it fly', 'keel-speed-security' ),
			'intro'    => __( 'Visitors decide in a couple of seconds whether to stay. These tools make pages lighter and quicker without changing how they look: images load when they are needed, photos get smaller and code gets trimmed.', 'keel-speed-security' ),
			'tip'      => __( 'Google uses loading speed when ranking pages, especially on phones.', 'keel-speed-security' ),
			'sections' => array(
				'lazy'       => array( 'level' => 'essential', 'rec' => $sites, 'on' => array( 'lazy_enabled' => 1, 'preload_hero' => 1 ), 'why' => __( 'A long page with 40 images no longer downloads all 40 before showing anything. The main image at the top is fetched first, so the page looks ready sooner.', 'keel-speed-security' ) ),
				'images'     => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'webp_on_upload' => 1 ), 'why' => __( 'Images are usually the heaviest part of a page. Every upload is converted automatically, huge phone photos are shrunk, and their hidden GPS location is removed.', 'keel-speed-security' ) ),
				'prefetch'   => array( 'level' => 'recommended', 'rec' => array( 'business', 'blog' ), 'on' => array( 'prefetch_enabled' => 1 ), 'why' => __( 'While the visitor\'s pointer rests on a link, the next page is already loading. Clicking around the site feels instant.', 'keel-speed-security' ) ),
				'delay'      => array( 'level' => 'advanced', 'rec' => array(), 'on' => array( 'delay_js' => 1 ), 'why' => __( 'Chat bubbles, analytics and pixels are often the heaviest part of a page. Delaying them until the visitor interacts is usually the biggest speed-score gain after caching.', 'keel-speed-security' ), 'caution' => __( 'Check that chat and tracking still work afterwards.', 'keel-speed-security' ) ),
				'minify'     => array( 'level' => 'recommended', 'rec' => array( 'business', 'blog' ), 'on' => array( 'minify_html' => 1, 'minify_css' => 1 ), 'why' => __( 'Removes spaces and comments from the page\'s HTML and CSS so there is less to download. JavaScript minify and combining files stay off: they can break some themes and plugins, so only try them yourself and test the site.', 'keel-speed-security' ), 'caution' => __( 'Have a quick look at the site after switching it on.', 'keel-speed-security' ) ),
				'database'   => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'db_cleanup_enabled' => 1 ), 'why' => __( 'Old revisions, spam and expired temporary data pile up over the years. A weekly clean keeps the database small and backups quick.', 'keel-speed-security' ) ),
				'fonts'      => array( 'level' => 'optional', 'rec' => array( 'business', 'blog' ), 'on' => array( 'local_fonts' => 1, 'preconnect_auto' => 1 ), 'why' => __( 'Google Fonts served from your own site load faster and send no visitor data to Google, which also helps with GDPR.', 'keel-speed-security' ) ),
				'background' => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Every open wp-admin tab pings the server, and every save stores a full copy of the page. Calming both down helps on smaller hosting plans.', 'keel-speed-security' ) ),
			),
		),
		'caching'    => array(
			'kicker'   => __( 'Answer in milliseconds', 'keel-speed-security' ),
			'intro'    => __( 'Without a cache, WordPress builds every page from the database for every single visitor. A cache keeps ready-made copies, so the server answers almost instantly even when many people visit at once.', 'keel-speed-security' ),
			'tip'      => __( 'Caches clear themselves when you save content, and the toolbar gets a "Clear cache" button.', 'keel-speed-security' ),
			'sections' => array(
				'page_cache'    => array( 'level' => 'essential', 'rec' => $sites, 'on' => array( 'page_cache_enabled' => 1, 'preload_enabled' => 1 ), 'why' => __( 'The single biggest speed improvement: pages are sent as ready-made files. After a clear, the cache rebuilds itself in the background.', 'keel-speed-security' ), 'caution' => __( 'If your host already caches pages (LiteSpeed, SiteGround, WP Engine...), it is detected and this stays out of the way.', 'keel-speed-security' ) ),
				'browser_cache' => array( 'level' => 'recommended', 'rec' => $sites, 'on' => array( 'browser_cache_enabled' => 1 ), 'why' => __( 'Returning visitors keep your images, styles and scripts instead of downloading them again, and files are compressed on the way out.', 'keel-speed-security' ) ),
				'object_cache'  => array( 'level' => 'advanced', 'rec' => array(), 'on' => array(), 'why' => __( 'Keeps database answers in memory with Redis. Great for shops, memberships and busy wp-admin screens, but your host must provide Redis.', 'keel-speed-security' ), 'caution' => __( 'Enter the Redis details in the section afterwards; nothing is installed until the connection works.', 'keel-speed-security' ) ),
				'rest_cache'    => array( 'level' => 'optional', 'rec' => array( 'headless' ), 'on' => array( 'rest_cache_enabled' => 1 ), 'why' => __( 'A headless front end asks the API for the same content again and again. Caching the answers makes it fast and spares the server.', 'keel-speed-security' ) ),
			),
		),
		'seo'        => array(
			'kicker'   => __( 'Get found', 'keel-speed-security' ),
			'intro'    => __( 'Search engines need clear titles and descriptions, a map of your pages and a few technical signals. All of it is handled here, with no ACF or extra SEO plugin.', 'keel-speed-security' ),
			'tip'      => __( 'Every page, post and custom post type gets an SEO box with a live Google preview.', 'keel-speed-security' ),
			'sections' => array(
				'identity'    => array( 'level' => 'essential', 'rec' => 'all', 'on' => array(), 'why' => __( 'Your logo, default title, description and share image: the fallback for every page that has none of its own, and what people see when your site is shared.', 'keel-speed-security' ) ),
				'status'      => array( 'level' => 'essential', 'rec' => 'all', 'on' => array(), 'why' => __( 'A checklist that catches the classic mistakes, like a site still hidden from Google after launch.', 'keel-speed-security' ) ),
				'appearance'  => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'seo_enabled' => 1 ), 'why' => __( 'Adds the title, description, canonical address, social sharing tags and structured data to every page.', 'keel-speed-security' ) ),
				'sitemap'     => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'sitemap_enabled' => 1 ), 'why' => __( 'A list of all your pages for Google and Bing, kept up to date automatically, so new pages are found quickly.', 'keel-speed-security' ) ),
				'bulk'        => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Fill in titles and descriptions for 50 pages in one table instead of opening them one by one.', 'keel-speed-security' ) ),
				'indexing'    => array( 'level' => 'recommended', 'rec' => $sites, 'on' => array( 'indexnow_enabled' => 1 ), 'why' => __( 'Tells Bing (which also powers ChatGPT search) and others about new and changed pages within seconds instead of days.', 'keel-speed-security' ) ),
				'breadcrumbs' => array( 'level' => 'recommended', 'rec' => $sites, 'on' => array( 'breadcrumbs_schema' => 1 ), 'why' => __( 'Google can show "Home > Services > Web design" under your result instead of a long address, which looks more trustworthy.', 'keel-speed-security' ) ),
				'ai'          => array( 'level' => 'optional', 'rec' => 'all', 'on' => array(), 'why' => __( 'Decide whether AI companies may use your content for training, and give AI assistants a tidy summary of the site.', 'keel-speed-security' ) ),
				'audit'       => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Scans every page for missing or too-long titles and descriptions, so you know exactly what to fix.', 'keel-speed-security' ) ),
			),
		),
		'api'        => array(
			'kicker'   => __( 'For developers', 'keel-speed-security' ),
			'intro'    => __( 'WordPress has a built-in API that apps and other websites can read. These matter if a separate front end (Next.js, Nuxt, a mobile app) shows your content, or to stop strangers listing your data.', 'keel-speed-security' ),
			'tip'      => __( 'Not building headless? Keep "REST API access" to limit what strangers can read.', 'keel-speed-security' ),
			'sections' => array(
				'headless' => array( 'level' => 'advanced', 'rec' => array( 'headless' ), 'on' => array(), 'why' => __( 'Sends visitors to your real front end, fixes preview links and makes SEO data point to the right addresses.', 'keel-speed-security' ), 'caution' => __( 'Only for sites with a separate front end. Set its address in the section.', 'keel-speed-security' ) ),
				'rest'     => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Controls who may read the API. Hiding the list of user accounts alone stops a common first step of attacks.', 'keel-speed-security' ) ),
			),
		),
		'login'      => array(
			'kicker'   => __( 'Lock the front door', 'keel-speed-security' ),
			'intro'    => __( 'Most attacks on WordPress sites are login attempts. These sections make the login page harder to abuse and accounts harder to take over, while staying easy for you and your team.', 'keel-speed-security' ),
			'tip'      => __( 'Two-factor login sends a 6-digit code by email; an authenticator app is optional.', 'keel-speed-security' ),
			'sections' => array(
				'login_page' => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Puts your logo on the login page, hides which part of a login was wrong, and can move the login to a secret address bots never find.', 'keel-speed-security' ) ),
				'twofa'      => array( 'level' => 'recommended', 'rec' => array(), 'on' => array( 'twofa_enabled' => 1 ), 'why' => __( 'Even a stolen password is useless without the code sent to the person\'s email. The strongest single protection for accounts.', 'keel-speed-security' ), 'caution' => __( 'Codes go by email: set up "Email delivery" (Site tools) so they always arrive.', 'keel-speed-security' ) ),
				'passwords'  => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'password_block_pwned' => 1 ), 'why' => __( 'Refuses short passwords and the hundreds of millions that already leaked online, which attackers try first.', 'keel-speed-security' ) ),
				'alerts'     => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'alert_new_device' => 1, 'alert_new_admin' => 1 ), 'why' => __( 'An email when an account logs in from a new device or a new administrator appears, so a break-in is noticed in minutes, not months.', 'keel-speed-security' ) ),
				'sessions'   => array( 'level' => 'optional', 'rec' => array(), 'on' => array(), 'why' => __( 'Logs out computers left signed in, and lets you make every administrator pick a new password after a scare.', 'keel-speed-security' ) ),
				'botcheck'   => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'honeypot_enabled' => 1 ), 'why' => __( 'An invisible trap on login and registration forms that stops bots without bothering people with puzzles.', 'keel-speed-security' ) ),
			),
		),
		'firewall'   => array(
			'kicker'   => __( 'Keep bad traffic out', 'keel-speed-security' ),
			'intro'    => __( 'The firewall spots people guessing passwords, scanning for weak files or sending attack code, and stops them before WordPress does any work. It is light: most checks are one quick lookup.', 'keel-speed-security' ),
			'tip'      => __( 'Add your own IP to "Always allow" so you can never lock yourself out.', 'keel-speed-security' ),
			'sections' => array(
				'blocked'    => array( 'level' => 'essential', 'rec' => 'all', 'on' => array(), 'why' => __( 'See who is blocked right now and why, and unblock anyone with one click.', 'keel-speed-security' ) ),
				'visitor_ip' => array( 'level' => 'essential', 'rec' => 'all', 'on' => array(), 'why' => __( 'Behind Cloudflare or a proxy, the firewall must read the real visitor address, or it could block the proxy itself.', 'keel-speed-security' ) ),
				'lockouts'   => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'limit_login_enabled' => 1 ), 'why' => __( 'After 3 wrong passwords the address waits 20 minutes. Password-guessing bots give up.', 'keel-speed-security' ) ),
				'probing'    => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'probe_enabled' => 1 ), 'why' => __( 'Scanners request dozens of known weak files in seconds. They are recognised and blocked for a day.', 'keel-speed-security' ) ),
				'forms'      => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'forms_enabled' => 1 ), 'why' => __( 'Contact forms, comments and checkouts are where spam robots arrive. Invisible checks stop them without puzzles for real people.', 'keel-speed-security' ) ),
				'requests'   => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'block_bad_bots' => 1 ), 'why' => __( 'Turns away hacking tools and catches attack code in addresses (starts in "log only" mode, so nothing real is blocked by surprise).', 'keel-speed-security' ) ),
				'countries'  => array( 'level' => 'optional', 'rec' => array(), 'on' => array(), 'why' => __( 'Block or allow whole countries, for the whole site or only the login page. Useful when all your customers are in a few countries.', 'keel-speed-security' ) ),
				'lists'      => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Addresses that are always allowed (you, your office) or always blocked.', 'keel-speed-security' ) ),
				'blocklists' => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Daily-updated public lists of known attackers, blocked before they try anything. Checked with one fast lookup.', 'keel-speed-security' ) ),
			),
		),
		'hardening'  => array(
			'kicker'   => __( 'Close the side doors', 'keel-speed-security' ),
			'intro'    => __( 'WordPress ships with a few features most sites never use but attackers love. Hardening switches them off and tells browsers to protect your visitors.', 'keel-speed-security' ),
			'tip'      => __( '"Security health" gives the site a score and lists exactly what is still missing.', 'keel-speed-security' ),
			'sections' => array(
				'health'    => array( 'level' => 'essential', 'rec' => 'all', 'on' => array(), 'why' => __( 'One page that checks everything and says what to fix next, in order of importance.', 'keel-speed-security' ) ),
				'wordpress' => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'disable_xmlrpc' => 1, 'block_user_enum' => 1, 'disable_file_edit' => 1 ), 'why' => __( 'Switches off XML-RPC (a favourite for password attacks), hides usernames and removes the code editor from wp-admin.', 'keel-speed-security' ) ),
				'headers'   => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'security_headers' => 1 ), 'why' => __( 'Instructions that make browsers refuse to show your site inside other sites and block some kinds of malicious code.', 'keel-speed-security' ) ),
				'server'    => array( 'level' => 'advanced', 'rec' => $sites, 'on' => array( 'rules_sensitive_files' => 1, 'rules_hidden_files' => 1, 'rules_no_listing' => 1, 'rules_uploads_php' => 1 ), 'why' => __( 'Server rules that block access to sensitive files and stop uploaded scripts from running, the most common way hacked sites get infected.', 'keel-speed-security' ), 'caution' => __( 'Apache and LiteSpeed only; each rule is tested after writing.', 'keel-speed-security' ) ),
			),
		),
		'monitoring' => array(
			'kicker'   => __( 'Know what happens', 'keel-speed-security' ),
			'intro'    => __( 'Get told when core files change, when a plugin needs a security update, and who changed what in wp-admin. A weekly email sums it up, so you never have to log in just to check.', 'keel-speed-security' ),
			'tip'      => __( 'Logs are kept 90 days and IP addresses are anonymized after 30, out of the box.', 'keel-speed-security' ),
			'sections' => array(
				'integrity'    => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'integrity_enabled' => 1 ), 'why' => __( 'Compares WordPress\' own files with the official copies every day and looks for scripts hidden in uploads.', 'keel-speed-security' ) ),
				'software'     => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'updates_check_enabled' => 1 ), 'why' => __( 'Outdated plugins are the number one way WordPress sites get hacked. See what needs updating and what has known vulnerabilities.', 'keel-speed-security' ) ),
				'activity'     => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'activity_enabled' => 1 ), 'why' => __( 'Who published, deleted, installed or changed settings, and when. Invaluable when several people manage the site.', 'keel-speed-security' ) ),
				'privacy'      => array( 'level' => 'essential', 'rec' => 'all', 'on' => array(), 'why' => __( 'How long logs are kept and when IP addresses are anonymized, so the logs stay useful and privacy-friendly.', 'keel-speed-security' ) ),
				'security_log' => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array(), 'why' => __( 'Every blocked login, ban and attack in one searchable list, with CSV export.', 'keel-speed-security' ) ),
				'errors'       => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'fatal_alerts' => 1, 'mail_fail_alerts' => 1 ), 'why' => __( 'A crashed page or emails that stop arriving are noticed the same day, not weeks later by a customer.', 'keel-speed-security' ) ),
					'links'        => array( 'level' => 'recommended', 'rec' => array( 'business', 'blog', 'shop' ), 'on' => array( 'links_enabled' => 1 ), 'why' => __( 'Broken links annoy visitors and hurt search rankings. A weekly check lists them with the page they are on.', 'keel-speed-security' ) ),
				'report'       => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'report_enabled' => 1 ), 'why' => __( 'A short Monday email: blocked attacks, logins, updates needed and anything unusual.', 'keel-speed-security' ) ),
			),
		),
		'tools'      => array(
			'kicker'   => __( 'Everyday helpers', 'keel-speed-security' ),
			'intro'    => __( 'Small tools that save time on every project: reliable email, one-click page copies, redirects, a maintenance page and an off switch for comments.', 'keel-speed-security' ),
			'tip'      => __( 'Email delivery matters more than it looks: password resets and login codes depend on it.', 'keel-speed-security' ),
			'sections' => array(
				'email'       => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'email_log' => 1 ), 'why' => __( 'Sends through Google, Microsoft 365 or a mail service so emails reach the inbox instead of spam, and logs every email so you can see what was sent.', 'keel-speed-security' ), 'caution' => __( 'Connect your mail account in the section after the tour.', 'keel-speed-security' ) ),
				'duplicate'   => array( 'level' => 'recommended', 'rec' => 'all', 'on' => array( 'duplicate_enabled' => 1 ), 'why' => __( 'A "Duplicate" link on every page and post: copy a finished page as a starting point for the next one.', 'keel-speed-security' ) ),
				'redirects'   => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'redirects_enabled' => 1, 'auto_redirects' => 1, 'log_404' => 1 ), 'why' => __( 'Old addresses keep working after you rename or move pages (automatically), and you see which links lead nowhere.', 'keel-speed-security' ) ),
				'maintenance' => array( 'level' => 'optional', 'rec' => array(), 'on' => array(), 'why' => __( 'A "back soon" page for visitors while you build or fix things; logged-in users still see the real site.', 'keel-speed-security' ), 'caution' => __( 'Switching the section on does not close the site; you switch maintenance mode on inside it.', 'keel-speed-security' ) ),
				'backups'     => array( 'level' => 'essential', 'rec' => 'all', 'on' => array( 'backups_enabled' => 1, 'backup_before_updates' => 1 ), 'why' => __( 'The one thing that always gets a site back: after a hack, a bad update or a mistake. Nightly database, weekly files, and a copy before every update.', 'keel-speed-security' ), 'caution' => __( 'Backups use disk space on your hosting; send them to cloud storage in the section if space is tight.', 'keel-speed-security' ) ),
				'comments'    => array( 'level' => 'optional', 'rec' => array( 'business', 'shop', 'headless' ), 'on' => array( 'disable_comments' => 1 ), 'why' => __( 'Most business sites never use comments, yet they attract spam bots. This removes comments everywhere, including wp-admin.', 'keel-speed-security' ), 'caution' => __( 'Choosing this turns comments off.', 'keel-speed-security' ) ),
			),
		),
		'cleanup'    => array(
			'kicker'   => __( 'Less clutter', 'keel-speed-security' ),
			'intro'    => __( 'WordPress adds bits to every page and to wp-admin that most sites never need. Removing them gives slightly lighter pages and a calmer dashboard.', 'keel-speed-security' ),
			'tip'      => __( 'Anything that could change how your theme looks starts off: you choose exactly what to remove.', 'keel-speed-security' ),
			'sections' => array(
				'frontend' => array( 'level' => 'recommended', 'rec' => $sites, 'on' => array( 'disable_emojis' => 1, 'clean_head' => 1 ), 'why' => __( 'Removes the emoji script and a dozen unused tags WordPress adds to every page.', 'keel-speed-security' ) ),
				'admin'    => array( 'level' => 'optional', 'rec' => array(), 'on' => array(), 'why' => __( 'Classic editor, a tidier dashboard and fewer menu items: handy when handing a site over to a client.', 'keel-speed-security' ) ),
			),
		),
	);
}

/**
 * Areas and sections of the tour, merged with the settings schema.
 *
 * @return array
 */
function keel_tour_steps() {
	$schema = keel_settings_schema();
	$steps  = array();

	foreach ( keel_tour_content() as $category => $area ) {
		if ( ! isset( $schema[ $category ] ) ) {
			continue;
		}
		$step = array(
			'title'    => $schema[ $category ]['title'],
			'icon'     => $schema[ $category ]['icon'],
			'kicker'   => $area['kicker'],
			'intro'    => $area['intro'],
			'tip'      => $area['tip'],
			'sections' => array(),
		);
		foreach ( $schema[ $category ]['sections'] as $section => $data ) {
			if ( 'tools/badge' === $category . '/' . $section ) {
				continue; // Only its own checkbox switches it on.
			}
			$extra = $area['sections'][ $section ] ?? array( 'level' => 'optional', 'rec' => 'all', 'on' => array(), 'why' => '' );
			$step['sections'][ $section ] = $extra + array(
				'title' => $data['title'],
				'icon'  => $data['icon'],
				'what'  => $data['description'],
			);
		}
		$steps[ $category ] = $step;
	}

	return $steps;
}

// Finish.

add_action(
	'admin_post_keel_tour',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		check_admin_referer( 'keel_tour' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$type   = isset( $_POST['site_type'] ) ? sanitize_key( $_POST['site_type'] ) : 'business';
		$type   = isset( keel_tour_site_types()[ $type ] ) ? $type : 'business';
		$chosen = isset( $_POST['sections'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['sections'] ) ) : array();
		$chosen = array_values( array_intersect( $chosen, keel_switchable_sections() ) );

		// 1.
		$presets = keel_presets();
		$values  = $presets['recommended']['settings'];
		if ( 'headless' === $type ) {
			$values = $presets['headless']['settings'];
		} elseif ( 'shop' === $type ) {
			$values = array_merge( $values, $presets['shop']['settings'] );
		}
		// Then the main switches of every chosen section.
		foreach ( keel_tour_steps() as $category => $step ) {
			foreach ( $step['sections'] as $section => $data ) {
				if ( in_array( $category . '/' . $section, $chosen, true ) ) {
					$values = array_merge( $values, $data['on'] );
				}
			}
		}
		// Site details from the last step.
		$logo  = isset( $_POST['site_logo'] ) ? absint( $_POST['site_logo'] ) : 0;
		$title = isset( $_POST['seo_default_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seo_default_title'] ) ) : '';
		$desc  = isset( $_POST['seo_default_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['seo_default_description'] ) ) : '';
		$email = isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '';
		$view  = isset( $_POST['ui_mode'] ) && 'simple' === $_POST['ui_mode'] ? 'simple' : 'full';
		$agree = ! empty( $_POST['notice_accept'] );
		$join  = ! empty( $_POST['hub_join'] );
		// phpcs:enable

		// The safety notice must be accepted (once).
		if ( function_exists( 'keel_notice_state' ) && ! keel_notice_state()['accepted'] && ( ! function_exists( 'keel_notice_required' ) || keel_notice_required() ) ) {
			if ( ! $agree ) {
				wp_safe_redirect( keel_admin_url( 'setup', 'tour', array( 'notice' => 'notice_needed' ) ) );
				exit;
			}
			keel_notice_accept();
		}
		// Reports and alerts address; anything invalid falls back to the site admin email.
		$values['notify_email'] = is_email( $email ) ? $email : '';
		if ( $logo ) {
			$values['site_logo'] = $logo;
		}
		if ( '' !== $title ) {
			$values['seo_default_title'] = $title;
		}
		if ( '' !== $desc ) {
			$values['seo_default_description'] = $desc;
		}

		keel_settings_apply( $values );

		// 2.
		$off = array_diff( keel_switchable_sections(), $chosen, array( 'tools/badge' ) );
		if ( keel_section_disabled( 'tools', 'badge' ) ) {
			$off[] = 'tools/badge'; // Not in the tour: stays as it was.
		}
		keel_set_disabled_sections( $off );

		// The chosen view: for this user, and the default for the site's other administrators.
		update_user_meta( get_current_user_id(), '_keel_ui_mode', $view );
		update_option( 'keel_ui_mode', $view, false );

		// Join or leave the hub.
		if ( function_exists( 'keel_hub_joined' ) && ! keel_hub_off() && $join !== keel_hub_joined() ) {
			if ( $join ) {
				keel_hub_join();
			} else {
				keel_hub_leave();
			}
		}

		update_option( 'keel_wizard_done', time(), false );
		update_option( 'keel_tour_done', array( 'time' => time(), 'type' => $type ), false );
		/* translators: 1: site type, 2: sections on, 3: sections total */
		keel_activity( __( 'Welcome tour completed', 'keel-speed-security' ), sprintf( '%1$s, %2$d/%3$d', $type, count( $chosen ), count( keel_switchable_sections() ) ), 'settings' );

		wp_safe_redirect( keel_admin_url( 'overview', '', array( 'notice' => 'tour_done', 'n' => count( $chosen ), 'celebrate' => 1 ) ) );
		exit;
	}
);

// Page.

/**
 * Render the tour (full width, no sidebar).
 */
function keel_admin_render_tour() {
	$steps    = keel_tour_steps();
	$done     = get_option( 'keel_tour_done' );
	$type     = is_array( $done ) && ! empty( $done['type'] ) ? $done['type'] : 'business';
	$disabled = keel_disabled_sections();
	$first    = ! $done;
	$levels   = array(
		'essential'   => __( 'Essential', 'keel-speed-security' ),
		'recommended' => __( 'Recommended', 'keel-speed-security' ),
		'optional'    => __( 'Optional', 'keel-speed-security' ),
		'advanced'    => __( 'Advanced', 'keel-speed-security' ),
	);
	$logo  = (int) keel_setting_raw( 'site_logo' );
	$logo_url = $logo ? wp_get_attachment_image_url( $logo, 'medium' ) : '';
	?>
	<div class="wrap st-wrap st-tour-wrap">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Welcome to Keel', 'keel-speed-security' ); ?></h1>
		<?php keel_admin_render_notices(); ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-tour" data-tour data-first="<?php echo $first ? '1' : '0'; ?>">
			<input type="hidden" name="action" value="keel_tour">
			<?php wp_nonce_field( 'keel_tour' ); ?>

			<div class="st-tour__top">
				<span class="st-brand__logo"><?php echo wp_kses( keel_icon( 'shield', 20 ), keel_allowed_html() ); ?></span>
				<strong>Keel</strong>
				<div class="st-tour__progress" aria-hidden="true"><span data-tour-bar></span></div>
				<span class="st-tour__counter" data-tour-counter></span>
				<a class="st-tour__exit" href="<?php echo esc_url( keel_admin_url( 'overview' ) ); ?>"><?php echo $first ? esc_html__( 'Skip for now', 'keel-speed-security' ) : esc_html__( 'Close', 'keel-speed-security' ); ?></a>
			</div>


			<?php /* View. */ ?>
			<?php $view = (string) get_user_meta( get_current_user_id(), '_keel_ui_mode', true ); ?>
			<?php $view = $view ? $view : ( $first ? 'simple' : keel_ui_mode() ); ?>
			<section class="st-tour__step st-tour__step--welcome" data-step data-name="<?php esc_attr_e( 'Your view', 'keel-speed-security' ); ?>">
				<div class="st-tour__hero">
					<span class="st-tour__hero-icon"><?php echo wp_kses( keel_icon( 'sparkles', 34 ), keel_allowed_html() ); ?></span>
					<h2><?php echo $first ? esc_html__( 'Welcome! How would you like to use Keel?', 'keel-speed-security' ) : esc_html__( 'How would you like to use Keel?', 'keel-speed-security' ); ?></h2>
					<p><?php esc_html_e( 'Pick the view that suits you. You can switch any time with the "Simple mode" switch.', 'keel-speed-security' ); ?></p>
				</div>
				<div class="st-tour__views">
					<label class="st-tour-view">
						<input type="radio" name="ui_mode" value="simple" <?php checked( 'simple', $view ); ?> data-tour-view>
						<span class="st-tour-view__body">
							<span class="st-tour-view__icon"><?php echo wp_kses( keel_icon( 'wand', 40 ), keel_allowed_html() ); ?></span>
							<strong><?php esc_html_e( 'Simple', 'keel-speed-security' ); ?></strong>
							<span class="st-tour-view__tag"><?php esc_html_e( 'Best for most people', 'keel-speed-security' ); ?></span>
							<span><?php esc_html_e( 'A few big On/Off switches with plain explanations. Everything is set up and runs automatically. Setup takes about a minute.', 'keel-speed-security' ); ?></span>
						</span>
					</label>
					<label class="st-tour-view">
						<input type="radio" name="ui_mode" value="full" <?php checked( 'full', $view ); ?> data-tour-view>
						<span class="st-tour-view__body">
							<span class="st-tour-view__icon"><?php echo wp_kses( keel_icon( 'sliders', 40 ), keel_allowed_html() ); ?></span>
							<strong><?php esc_html_e( 'Full control', 'keel-speed-security' ); ?></strong>
							<span class="st-tour-view__tag"><?php esc_html_e( 'For experienced users', 'keel-speed-security' ); ?></span>
							<span><?php esc_html_e( 'Every setting, log and tool, organised by area. The tour walks you through each area so you choose exactly what runs.', 'keel-speed-security' ); ?></span>
						</span>
					</label>
				</div>

				<?php $notice = function_exists( 'keel_notice_state' ) ? keel_notice_state() : array( 'accepted' => true ); ?>
				<div class="st-tour__notice" data-tour-required-box>
					<h3><?php echo wp_kses( keel_icon( 'info', 18 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Before you start: what Keel can and cannot do', 'keel-speed-security' ); ?></span></h3>
					<?php keel_render_notice_text(); ?>
					<?php if ( $notice['accepted'] ) : ?>
						<p class="st-tour__notice-done"><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php echo esc_html( sprintf( /* translators: 1: user, 2: date */ __( 'Accepted by %1$s on %2$s.', 'keel-speed-security' ), $notice['user'], wp_date( get_option( 'date_format' ), $notice['time'] ) ) ); ?></span></p>
					<?php elseif ( function_exists( 'keel_notice_required' ) && ! keel_notice_required() ) : ?>
					<?php else : ?>
						<label class="st-agree">
							<input type="checkbox" name="notice_accept" value="1" data-tour-required>
							<span><?php esc_html_e( 'I understand that Keel is a helper plugin and does not guarantee protection against hackers.', 'keel-speed-security' ); ?></span>
						</label>
						<p class="st-tour__notice-error" data-tour-required-error hidden><?php esc_html_e( 'Please tick the box to continue.', 'keel-speed-security' ); ?></p>
					<?php endif; ?>
				</div>
			</section>

			<?php /* Welcome. */ ?>
			<section class="st-tour__step st-tour__step--welcome" data-step data-name="<?php esc_attr_e( 'Welcome', 'keel-speed-security' ); ?>" hidden>
				<div class="st-tour__hero">
					<span class="st-tour__hero-icon"><?php echo wp_kses( keel_icon( 'sparkles', 34 ), keel_allowed_html() ); ?></span>
					<h2><?php echo $first ? esc_html__( 'Welcome! Let\'s set up your site together.', 'keel-speed-security' ) : esc_html__( 'Welcome back to the tour', 'keel-speed-security' ); ?></h2>
					<p><?php esc_html_e( 'Keel replaces a whole stack of plugins: speed, caching, SEO, security, firewall, monitoring and everyday tools. In the next few minutes you will see everything it can do, one area at a time, and choose what this site needs.', 'keel-speed-security' ); ?></p>
					<ul class="st-tour__promises">
						<li><?php echo wp_kses( keel_icon( 'clock', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'About 3 to 5 minutes', 'keel-speed-security' ); ?></span></li>
						<li><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Nothing changes until you press Finish', 'keel-speed-security' ); ?></span></li>
						<li><?php echo wp_kses( keel_icon( 'refresh', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Everything you skip stays visible and can be switched on later', 'keel-speed-security' ); ?></span></li>
					</ul>
				</div>

				<h3 class="st-tour__question"><?php esc_html_e( 'First, where should reports and alerts go?', 'keel-speed-security' ); ?></h3>
				<p class="st-tour__hint"><?php esc_html_e( 'The weekly summary, security alerts and file-check warnings go to this one address only, so other administrators are not bothered. You can change it later under Setup > Notifications.', 'keel-speed-security' ); ?></p>
				<div class="st-tour__email">
					<?php echo wp_kses( keel_icon( 'mail', 18 ), keel_allowed_html() ); ?>
					<input type="email" class="st-input" name="notify_email" id="keel-tour-email" value="<?php echo esc_attr( (string) ( keel_setting_raw( 'notify_email' ) ? keel_setting_raw( 'notify_email' ) : get_option( 'admin_email' ) ) ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" autocomplete="email" aria-label="<?php esc_attr_e( 'Email for reports and alerts', 'keel-speed-security' ); ?>">
				</div>

				<h3 class="st-tour__question"><?php esc_html_e( 'Next, what kind of site is this?', 'keel-speed-security' ); ?></h3>
				<p class="st-tour__hint"><?php esc_html_e( 'This pre-selects the sections that suit it. You can still change every one of them.', 'keel-speed-security' ); ?></p>
				<div class="st-tour__types">
					<?php foreach ( keel_tour_site_types() as $key => $site ) : ?>
						<label class="st-tour-type">
							<input type="radio" name="site_type" value="<?php echo esc_attr( $key ); ?>" <?php checked( $type, $key ); ?> data-tour-type>
							<span class="st-tour-type__body">
								<span class="st-tour-type__icon"><?php echo wp_kses( keel_icon( $site[0], 24 ), keel_allowed_html() ); ?></span>
								<strong><?php echo esc_html( $site[1] ); ?></strong>
								<span><?php echo esc_html( $site[2] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			</section>

			<?php /* One step per area. */ ?>
			<?php
			$number = 0;
			foreach ( $steps as $category => $step ) :
				$number++;
				?>
				<section class="st-tour__step" data-step data-area data-name="<?php echo esc_attr( $step['title'] ); ?>" hidden>
					<header class="st-tour__head">
						<span class="st-tour__icon"><?php echo wp_kses( keel_icon( $step['icon'], 30 ), keel_allowed_html() ); ?></span>
						<div>
							<p class="st-tour__kicker"><?php echo esc_html( sprintf( /* translators: 1: number, 2: total, 3: tagline */ __( 'Area %1$d of %2$d · %3$s', 'keel-speed-security' ), $number, count( $steps ), $step['kicker'] ) ); ?></p>
							<h2><?php echo esc_html( $step['title'] ); ?></h2>
							<p class="st-tour__intro"><?php echo esc_html( $step['intro'] ); ?></p>
						</div>
					</header>

					<div class="st-tour__quick">
						<span class="st-tour__count" data-tour-count></span>
						<span class="st-tour__quick-buttons">
							<button type="button" class="st-btn st-btn--small" data-tour-pick="rec"><?php esc_html_e( 'Recommended', 'keel-speed-security' ); ?></button>
							<button type="button" class="st-btn st-btn--small" data-tour-pick="all"><?php esc_html_e( 'All', 'keel-speed-security' ); ?></button>
							<button type="button" class="st-btn st-btn--small" data-tour-pick="none"><?php esc_html_e( 'None', 'keel-speed-security' ); ?></button>
						</span>
					</div>

					<div class="st-tour__cards">
						<?php
						foreach ( $step['sections'] as $section => $data ) :
							$key = $category . '/' . $section;
							$rec = 'all' === $data['rec'] ? array_keys( keel_tour_site_types() ) : (array) $data['rec'];
							$on  = $first ? in_array( $type, $rec, true ) : ! in_array( $key, $disabled, true );
							?>
							<label class="st-tour-card st-tour-card--<?php echo esc_attr( $data['level'] ); ?>">
								<input type="checkbox" name="sections[]" value="<?php echo esc_attr( $key ); ?>" data-rec="<?php echo esc_attr( implode( ' ', $rec ) ); ?>" data-title="<?php echo esc_attr( $data['title'] ); ?>" <?php checked( $on ); ?>>
								<span class="st-tour-card__icon"><?php echo wp_kses( keel_icon( $data['icon'], 20 ), keel_allowed_html() ); ?></span>
								<span class="st-tour-card__body">
									<span class="st-tour-card__title">
										<strong><?php echo esc_html( $data['title'] ); ?></strong>
										<span class="st-tour-card__level"><?php echo esc_html( $levels[ $data['level'] ] ?? '' ); ?></span>
										<span class="st-tour-card__suggested" data-tour-suggested hidden><?php esc_html_e( 'Suggested for your site', 'keel-speed-security' ); ?></span>
									</span>
									<span class="st-tour-card__what"><?php echo esc_html( $data['what'] ); ?></span>
									<?php if ( $data['why'] ) : ?>
										<span class="st-tour-card__why"><b><?php esc_html_e( 'Why it matters:', 'keel-speed-security' ); ?></b> <?php echo esc_html( $data['why'] ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $data['caution'] ) ) : ?>
										<span class="st-tour-card__caution"><?php echo wp_kses( keel_icon( 'info', 14 ), keel_allowed_html() ); ?><?php echo esc_html( $data['caution'] ); ?></span>
									<?php endif; ?>
								</span>
								<span class="st-tour-card__switch" aria-hidden="true"></span>
							</label>
						<?php endforeach; ?>
					</div>

					<p class="st-tour__tip"><?php echo wp_kses( keel_icon( 'sparkles', 16 ), keel_allowed_html() ); ?><span><b><?php esc_html_e( 'Good to know:', 'keel-speed-security' ); ?></b> <?php echo esc_html( $step['tip'] ); ?></span></p>
				</section>
			<?php endforeach; ?>

			<?php /* Join the hub. */ ?>
			<?php if ( function_exists( 'keel_hub_joined' ) && ! keel_hub_off() ) : ?>
				<?php $joined = $first ? keel_telemetry_basic_on() : keel_hub_joined();?>
				<section class="st-tour__step" data-step data-name="<?php esc_attr_e( 'The Hub', 'keel-speed-security' ); ?>" hidden>
					<header class="st-tour__head">
						<span class="st-tour__icon"><?php echo wp_kses( keel_icon( 'globe', 30 ), keel_allowed_html() ); ?></span>
						<div>
							<p class="st-tour__kicker"><?php esc_html_e( 'Stronger together', 'keel-speed-security' ); ?></p>
							<h2><?php esc_html_e( 'Join the Keel Hub?', 'keel-speed-security' ); ?></h2>
							<p class="st-tour__intro"><?php esc_html_e( 'The Hub connects every site running Keel. What one site learns about an attacker protects all the others. Joining is free and you can leave any time from the Overview.', 'keel-speed-security' ); ?></p>
						</div>
					</header>
					<?php keel_render_hub_reasons( 'st-reasons--tour' ); ?>
					<div class="st-tour__views st-tour__views--join">
						<label class="st-tour-view">
							<input type="radio" name="hub_join" value="1" <?php checked( $joined ); ?>>
							<span class="st-tour-view__body">
								<span class="st-tour-view__icon"><?php echo wp_kses( keel_icon( 'check-circle', 34 ), keel_allowed_html() ); ?></span>
								<strong><?php esc_html_e( 'Join the Hub', 'keel-speed-security' ); ?></strong>
								<span class="st-tour-view__tag"><?php esc_html_e( 'Recommended', 'keel-speed-security' ); ?></span>
								<span><?php esc_html_e( 'Shared bans, instant alerts and help. A daily report goes to the Hub: versions, plugins, settings, security and activity events, administrators, the owner email, and malware scan results with the flagged lines of code. Never page or database content; values that look like passwords or keys are masked in flagged lines.', 'keel-speed-security' ); ?></span>
							</span>
						</label>
						<label class="st-tour-view">
							<input type="radio" name="hub_join" value="0" <?php checked( ! $joined ); ?>>
							<span class="st-tour-view__body">
								<span class="st-tour-view__icon"><?php echo wp_kses( keel_icon( 'lock', 34 ), keel_allowed_html() ); ?></span>
								<strong><?php esc_html_e( 'Not now', 'keel-speed-security' ); ?></strong>
								<span><?php echo esc_html( keel_telemetry_basic_on() ? __( 'The site protects itself on its own. Only basic details (address, admin email, versions, the notice acceptance) are sent once a day.', 'keel-speed-security' ) : __( 'The site protects itself on its own. Nothing is sent to the Hub.', 'keel-speed-security' ) ); ?></span>
							</span>
						</label>
					</div>
				</section>
			<?php endif; ?>

			<?php /* Site details. */ ?>
			<section class="st-tour__step" data-step data-name="<?php esc_attr_e( 'Your site', 'keel-speed-security' ); ?>" hidden>
				<header class="st-tour__head">
					<span class="st-tour__icon"><?php echo wp_kses( keel_icon( 'id-card', 30 ), keel_allowed_html() ); ?></span>
					<div>
						<p class="st-tour__kicker"><?php esc_html_e( 'Almost there · Optional', 'keel-speed-security' ); ?></p>
						<h2><?php esc_html_e( 'How should the site introduce itself?', 'keel-speed-security' ); ?></h2>
						<p class="st-tour__intro"><?php esc_html_e( 'Used on Google, when the site is shared on social media and on the login page. Leave anything empty to fill it in later under SEO > Site identity.', 'keel-speed-security' ); ?></p>
					</div>
				</header>
				<div class="st-items st-items--flat">
					<div class="st-item st-item--wide">
						<div class="st-item__text"><span class="st-item__label"><?php esc_html_e( 'Logo', 'keel-speed-security' ); ?></span><p class="st-item__help"><?php esc_html_e( 'A square or wide logo; SVG and PNG both work.', 'keel-speed-security' ); ?></p></div>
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
						<div class="st-item__text"><label class="st-item__label" for="keel-tour-title"><?php esc_html_e( 'Homepage title', 'keel-speed-security' ); ?></label><p class="st-item__help"><?php esc_html_e( 'e.g. "Acme Studio | Branding and web design in Bucharest". About 60 characters.', 'keel-speed-security' ); ?></p></div>
						<div class="st-item__control"><input type="text" class="st-input" id="keel-tour-title" name="seo_default_title" value="<?php echo esc_attr( (string) keel_setting_raw( 'seo_default_title' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" data-max="60"><span class="st-count"></span></div>
					</div>
					<div class="st-item st-item--wide">
						<div class="st-item__text"><label class="st-item__label" for="keel-tour-desc"><?php esc_html_e( 'Short description', 'keel-speed-security' ); ?></label><p class="st-item__help"><?php esc_html_e( 'What the business does and for whom. About 155 characters, shown under the title in Google.', 'keel-speed-security' ); ?></p></div>
						<div class="st-item__control"><textarea class="st-input" id="keel-tour-desc" name="seo_default_description" rows="3" data-max="155"><?php echo esc_textarea( (string) keel_setting_raw( 'seo_default_description' ) ); ?></textarea><span class="st-count"></span></div>
					</div>
				</div>
			</section>

			<?php /* Summary. */ ?>
			<section class="st-tour__step" data-step data-summary data-name="<?php esc_attr_e( 'Summary', 'keel-speed-security' ); ?>" hidden>
				<header class="st-tour__head">
					<span class="st-tour__icon"><?php echo wp_kses( keel_icon( 'rocket', 30 ), keel_allowed_html() ); ?></span>
					<div>
						<p class="st-tour__kicker"><?php esc_html_e( 'Ready for launch', 'keel-speed-security' ); ?></p>
						<h2><?php esc_html_e( 'Here is your setup', 'keel-speed-security' ); ?></h2>
						<p class="st-tour__intro"><?php esc_html_e( 'Check the list, go back to change anything, then press Finish. Switched-off sections stay in the menu, greyed out, with a "Switch on" button.', 'keel-speed-security' ); ?></p>
					</div>
				</header>
				<div class="st-tour__totals">
					<div><span class="st-stat__value" data-tour-total-on>0</span><span class="st-stat__label"><?php esc_html_e( 'Sections on', 'keel-speed-security' ); ?></span></div>
					<div><span class="st-stat__value" data-tour-total-off>0</span><span class="st-stat__label"><?php esc_html_e( 'Switched off for now', 'keel-speed-security' ); ?></span></div>
				</div>
				<div class="st-tour__summary" data-tour-summary></div>
				<div class="st-tour__next">
					<strong><?php esc_html_e( 'After you finish', 'keel-speed-security' ); ?></strong>
					<ol>
						<li><?php esc_html_e( 'Overview shows the security score and anything that still needs attention.', 'keel-speed-security' ); ?></li>
						<li><?php esc_html_e( 'Set up Email delivery (Site tools) so password resets and login codes always arrive.', 'keel-speed-security' ); ?></li>
						<li><?php esc_html_e( 'Open a page in a private window to check it looks right with caching and speed tools on.', 'keel-speed-security' ); ?></li>
						<?php if ( 'free' === keel_edition() ) : ?>
							<li><?php esc_html_e( 'Curious what else is possible? Setup > Keel Pro lists what the separate Keel Pro plugin adds (WebP, backups, SMTP, one-click malware cleaning and more).', 'keel-speed-security' ); ?></li>
						<?php endif; ?>
					</ol>
				</div>
			</section>

			<div class="st-tour__nav">
				<button type="button" class="st-btn" data-tour-back><?php esc_html_e( 'Back', 'keel-speed-security' ); ?></button>
				<span class="st-tour__dots" data-tour-dots></span>
				<button type="button" class="st-btn st-btn--primary" data-tour-next><span data-tour-next-label><?php esc_html_e( 'Let\'s go', 'keel-speed-security' ); ?></span><?php echo wp_kses( keel_icon( 'chevron', 16 ), keel_allowed_html() ); ?></button>
				<button type="submit" class="st-btn st-btn--primary" data-tour-finish hidden><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Finish setup', 'keel-speed-security' ); ?></span></button>
			</div>
		</form>
	</div>
	<?php
}
