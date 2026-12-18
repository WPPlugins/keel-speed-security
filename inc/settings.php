<?php
/**
 * Keel settings: the structure of the settings page.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * The full Keel structure.
 *
 * @return array
 */
function keel_settings_schema() {
	return array(

		'overview' => array(
			'title'       => __( 'Overview', 'keel-speed-security' ),
			'icon'        => 'grid',
			'description' => __( 'The state of the whole site at a glance.', 'keel-speed-security' ),
			'sections'    => array(
				'dashboard' => array(
					'title'       => __( 'Dashboard', 'keel-speed-security' ),
					'icon'        => 'grid',
					'description' => __( 'What needs attention and quick actions.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_dashboard',
				),
			),
		),

		'setup' => array(
			'title'       => __( 'Setup', 'keel-speed-security' ),
			'icon'        => 'wand',
			'description' => __( 'Get a new site configured in a minute, apply a ready-made preset, or copy your settings to another site.', 'keel-speed-security' ),
			'sections'    => array(
				'tour'     => array(
					'title'       => __( 'Welcome tour', 'keel-speed-security' ),
					'icon'        => 'sparkles',
					'description' => __( 'A guided 3-5 minute walk through everything the plugin can do. Choose which sections this site uses; the rest are switched off but stay visible.', 'keel-speed-security' ),
				),
				'wizard'   => array(
					'title'       => __( 'Quick setup', 'keel-speed-security' ),
					'icon'        => 'wand',
					'description' => __( 'Answer three questions and the plugin configures itself. You can change anything afterwards.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_wizard',
				),
				'notifications' => array(
					'title'       => __( 'Notifications', 'keel-speed-security' ),
					'icon'        => 'mail',
					'description' => __( 'Where the plugin sends its emails: the weekly summary, security alerts and file-check warnings.', 'keel-speed-security' ),
					'fields'      => array(
						'notify_email' => array(
							'type'    => 'email',
							'default' => '',
							'label'   => __( 'Send reports and alerts to', 'keel-speed-security' ),
							'help'    => __( 'One email address. Only this address gets them, not every administrator. Left empty, they go to the site admin email (Settings > General).', 'keel-speed-security' ),
						),
						'warnings_daily' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'One daily email', 'keel-speed-security' ),
							'help'    => __( 'Everything that can wait (warnings, new-login notices to this address, administrators added by an administrator, the weekly summary) is sent together in the morning; nothing is sent on quiet days. When your Keel Hub sends its alerts to the same address, the Hub puts all your sites in its own daily email. Only serious problems come straight away: malware rated critical, changed or unknown WordPress files, PHP in uploads, an administrator that neither an administrator nor your host added (or a password login to a host account), or a stolen session (another address and another browser). Off: every message is its own email.', 'keel-speed-security' ),
						),
						'alerts_per_hour' => array(
							'type'    => 'number',
							'default' => 5,
							'label'   => __( 'Most alert emails per hour', 'keel-speed-security' ),
							'help'    => __( 'Stops a flood of emails during an attack. Alerts over the limit wait for the daily email, and you get one note that the limit was reached. 0 = no limit.', 'keel-speed-security' ),
							'min'     => 0,
							'max'     => 100,
						),
					),
				),
				'hub'      => array(
					'title'       => __( 'Hub connection', 'keel-speed-security' ),
					'icon'        => 'globe',
					'description' => __( 'Where this site sends its reports, alerts, shared bans and update checks. By default that is the Keel hub. A site looked after by an agency can use the agency\'s own hub instead.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_hub',
					'fields'      => array(
						'hub_agency'  => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Agency hub', 'keel-speed-security' ),
							'help'    => __( 'On: everything goes to your agency\'s hub (Keel Agency Hub), and Keel Pro and updates can come from it. Off: the Keel hub.', 'keel-speed-security' ),
						),
						'hub_address' => array(
							'type'    => 'url',
							'default' => '',
							'label'   => __( 'Agency hub address', 'keel-speed-security' ),
							'help'    => __( 'The website your agency\'s hub runs on, for example https://your-agency.com. Keel finds the hub there. Switching hubs starts a new connection: the old hub keeps its history.', 'keel-speed-security' ),
							'depends' => 'hub_agency',
						),
					),
				),
				'license'  => array(
					'title'       => __( 'Keel Pro', 'keel-speed-security' ),
					'icon'        => 'sparkles',
					'description' => __( 'What the separate Keel Pro plugin adds.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_pro_upgrade',
				),
			),
		),

		'speed' => array(
			'title'       => __( 'Speed', 'keel-speed-security' ),
			'icon'        => 'gauge',
			'description' => __( 'Make pages load faster with lighter images.', 'keel-speed-security' ),
			'sections'    => array(
				'lazy'   => array(
					'title'       => __( 'Lazy loading', 'keel-speed-security' ),
					'icon'        => 'zap',
					'description' => __( 'Images and videos further down the page only load when the visitor scrolls near them, so the top of the page appears sooner.', 'keel-speed-security' ),
					'fields'      => array(
						'lazy_enabled' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Lazy load images', 'keel-speed-security' ),
							'help'    => __( 'Every image on the page waits until it is about to scroll into view, including images in text fields and hard-coded ones.', 'keel-speed-security' ),
						),
						'lazy_iframes' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Lazy load videos and embeds', 'keel-speed-security' ),
							'help'    => __( 'YouTube, Vimeo, maps and other embeds wait until they are needed. These are often the heaviest things on a page.', 'keel-speed-security' ),
							'depends' => 'lazy_enabled',
						),
						'lazy_skip'    => array(
							'type'    => 'number',
							'default' => 2,
							'min'     => 0,
							'max'     => 10,
							'label'   => __( 'Images at the top that load immediately', 'keel-speed-security' ),
							'help'    => __( 'The logo and the hero image are visible straight away, so they should not wait. 2 suits most layouts.', 'keel-speed-security' ),
							'depends' => 'lazy_enabled',
						),
						'lazy_exclude' => array(
							'type'    => 'text',
							'default' => 'no-lazy',
							'label'   => __( 'Never lazy load images with these classes', 'keel-speed-security' ),
							'help'    => __( 'Add one of these CSS classes to an image to always load it immediately. Separate several with spaces.', 'keel-speed-security' ),
							'depends' => 'lazy_enabled',
						),
						'preload_hero' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Load the main image first', 'keel-speed-security' ),
							'help'    => __( 'The first large image at the top of the page (the hero) is what Google times as "Largest Contentful Paint". It gets top download priority and starts loading before the styles. Logos and images with the class "no-hero" are skipped.', 'keel-speed-security' ),
						),
					),
				),
				'cdn'           => array(
					'title'       => __( 'CDN', 'keel-speed-security' ),
					'icon'        => 'globe',
					'description' => __( 'Serve images, CSS, JavaScript and fonts from a CDN address, so they come from a server close to each visitor.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_cdn',
					'fields'      => array(
						'cdn_enabled' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Load files from a CDN', 'keel-speed-security' ),
							'help'    => __( 'Set up a "pull zone" at your CDN (Bunny, KeyCDN, Cloudflare, CloudFront...) that points at this site first; the CDN then copies each file the first time it is asked for. Pages themselves keep coming from this site.', 'keel-speed-security' ),
						),
						'cdn_url'     => array(
							'type'        => 'text',
							'default'     => '',
							'label'       => __( 'CDN address', 'keel-speed-security' ),
							'placeholder' => 'https://cdn.example.com',
							'help'        => __( 'The address your CDN gave you. Keel checks that a file loads from it before using it.', 'keel-speed-security' ),
							'depends'     => 'cdn_enabled',
						),
						'cdn_types'   => array(
							'type'    => 'text',
							'default' => 'jpg jpeg png gif webp avif svg ico css js woff woff2 ttf otf mp4 webm pdf',
							'label'   => __( 'File types', 'keel-speed-security' ),
							'help'    => __( 'Separated by spaces. Only files in wp-content and wp-includes are moved.', 'keel-speed-security' ),
							'depends' => 'cdn_enabled',
						),
						'cdn_exclude' => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Keep these on the site', 'keel-speed-security' ),
							'help'    => __( 'Parts of file addresses separated by spaces, for example "/plugins/my-form/ .json".', 'keel-speed-security' ),
							'depends' => 'cdn_enabled',
						),
					),
				),
				'database'      => array(
					'title'       => __( 'Database cleanup', 'keel-speed-security' ),
					'icon'        => 'database',
					'description' => __( 'WordPress keeps old revisions, drafts, spam and temporary data forever. Removing it keeps the database small and fast.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_database',
					'fields'      => array(
					),
				),
				'background'    => array(
					'title'       => __( 'Background activity', 'keel-speed-security' ),
					'icon'        => 'refresh',
					'description' => __( 'Reduce the work WordPress does behind the scenes while people edit.', 'keel-speed-security' ),
					'fields'      => array(
						'heartbeat_mode'  => array(
							'type'    => 'select',
							'default' => 'reduce',
							'off'     => 'default',
							'label'   => __( 'Heartbeat', 'keel-speed-security' ),
							'options' => array(
								'default' => __( 'WordPress default (every 15-60 seconds)', 'keel-speed-security' ),
								'reduce'  => __( 'Slower: once a minute, off on the website', 'keel-speed-security' ),
								'editor'  => __( 'Only while editing content', 'keel-speed-security' ),
							),
							'help'    => __( 'Every open wp-admin tab pings the server regularly. On cheap hosting many open tabs can slow the whole site. The editor always keeps it, because it powers autosave and "someone else is editing" warnings.', 'keel-speed-security' ),
						),
						'revisions_limit' => array(
							'type'    => 'number',
							'default' => 10,
							'off'     => -1,
							'min'     => 0,
							'max'     => 100,
							'label'   => __( 'Revisions to keep per page', 'keel-speed-security' ),
							'help'    => __( 'Every save stores a full copy of the page. 10 is plenty to undo mistakes; 0 turns revisions off.', 'keel-speed-security' ),
						),
						'autosave_interval' => array(
							'type'    => 'number',
							'default' => 60,
							'off'     => 60,
							'min'     => 10,
							'max'     => 600,
							'unit'    => __( 'seconds', 'keel-speed-security' ),
							'label'   => __( 'Autosave every', 'keel-speed-security' ),
							'help'    => __( 'While someone edits, WordPress saves a draft copy this often. 60 is WordPress\'s own setting; 120-300 halves the work on busy sites with many editors.', 'keel-speed-security' ),
						),
					),
				),
			),
		),

		'caching' => array(
			'title'       => __( 'Caching', 'keel-speed-security' ),
			'icon'        => 'cache',
			'description' => __( 'Keep ready-made copies of pages, files and data so the site does not rebuild them on every visit.', 'keel-speed-security' ),
			'panel'       => 'keel_panel_caching',
			'sections'    => array(
				'page_cache'    => array(
					'title'       => __( 'Page cache', 'keel-speed-security' ),
					'icon'        => 'rocket',
					'description' => __( 'Saves each page as ready-made HTML, so the server can answer in a few milliseconds instead of building the page from the database every time.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_page_cache',
					'fields'      => array(
						'page_cache_enabled'  => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'recommended',
							'label'   => __( 'Cache pages', 'keel-speed-security' ),
							'help'    => __( 'Visitors get a saved copy of each page. Logged-in users, form submissions, carts and checkouts are never cached. The cache clears itself whenever you save content, menus or settings.', 'keel-speed-security' ),
						),
						'page_cache_lifetime' => array(
							'type'    => 'number',
							'default' => 10,
							'min'     => 1,
							'max'     => 168,
							'label'   => __( 'Keep pages for (hours)', 'keel-speed-security' ),
							'help'    => __( 'After this a page is rebuilt on the next visit. 10 hours keeps form security tokens valid.', 'keel-speed-security' ),
							'depends' => 'page_cache_enabled',
						),
						'page_cache_exclude'  => array(
							'type'    => 'text',
							'default' => '/cart /checkout /my-account /basket',
							'label'   => __( 'Never cache addresses starting with', 'keel-speed-security' ),
							'help'    => __( 'Separated by spaces. Add pages that show something different for every visitor.', 'keel-speed-security' ),
							'depends' => 'page_cache_enabled',
						),
						'page_cache_mobile'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Keep a separate copy for phones', 'keel-speed-security' ),
							'help'    => __( 'Only needed when the theme or a plugin sends different HTML to phones (for example a separate mobile menu built in PHP). Responsive themes look right without it.', 'keel-speed-security' ),
							'depends' => 'page_cache_enabled',
						),
					),
				),
				'browser_cache' => array(
					'title'       => __( 'Browser cache', 'keel-speed-security' ),
					'icon'        => 'hard-drive',
					'description' => __( 'Tells browsers to keep images, styles and scripts so returning visitors do not download them again, and compresses files on the way out.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_browser_cache',
					'fields'      => array(
						'browser_cache_enabled' => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'recommended',
							'label'   => __( 'Browser caching and compression', 'keel-speed-security' ),
							'help'    => __( 'Images, fonts, CSS and JS are kept for a year (WordPress adds a version number to theme and plugin files, so changes still show up immediately). Text files are sent gzip or Brotli compressed. Written to .htaccess on Apache and LiteSpeed.', 'keel-speed-security' ),
						),
					),
				),
			),
		),

		'seo' => array(
			'title'       => __( 'SEO', 'keel-speed-security' ),
			'icon'        => 'search',
			'description' => __( 'How the site appears in Google and when shared on social networks.', 'keel-speed-security' ),
			'sections'    => array(
				'identity'   => array(
					'title'       => __( 'Site identity', 'keel-speed-security' ),
					'icon'        => 'id-card',
					'description' => __( 'Your logo, the default title, description and share image, and the contact details Google can show about your business. Pages without their own SEO data use these.', 'keel-speed-security' ),
					'fields'      => array(
						'site_logo'               => array(
							'type'    => 'image',
							'default' => 0,
							'badge'   => 'recommended',
							'label'   => __( 'Logo', 'keel-speed-security' ),
							'help'    => __( 'Used in the structured data Google reads about your organisation, on the login page and on the maintenance page. A square or wide PNG/SVG of at least 112 pixels works best.', 'keel-speed-security' ),
						),
						'seo_default_title'       => array(
							'type'    => 'text',
							'default' => '',
							'badge'   => 'recommended',
							'label'   => __( 'Default title', 'keel-speed-security' ),
							'help'    => __( 'The homepage title in Google, e.g. "Acme Studio | Branding and web design in Bucharest". Leave empty to use "Site title | Tagline" from Settings > General.', 'keel-speed-security' ),
						),
						'seo_default_description' => array(
							'type'    => 'textarea',
							'default' => '',
							'badge'   => 'recommended',
							'label'   => __( 'Default description', 'keel-speed-security' ),
							'help'    => __( 'About 155 characters describing the business. Used for the homepage and any page without its own description.', 'keel-speed-security' ),
						),
						'seo_default_image'       => array(
							'type'    => 'image',
							'default' => 0,
							'label'   => __( 'Default share image', 'keel-speed-security' ),
							'help'    => __( 'Shown when a page without its own image or featured image is shared on social networks. Use 1200 x 630 pixels.', 'keel-speed-security' ),
						),
						'org_email'               => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Contact email', 'keel-speed-security' ),
							'help'    => __( 'Optional. Added to the organisation data for search engines.', 'keel-speed-security' ),
						),
						'org_phone'               => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Phone', 'keel-speed-security' ),
							'help'    => __( 'Optional. Use international format, e.g. +40 721 000 000.', 'keel-speed-security' ),
						),
						'org_address'             => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Address', 'keel-speed-security' ),
							'help'    => __( 'Optional. The business address on one line.', 'keel-speed-security' ),
						),
						'org_social'              => array(
							'type'    => 'textarea',
							'default' => '',
							'label'   => __( 'Social profiles', 'keel-speed-security' ),
							'help'    => __( 'One address per line (Facebook, Instagram, LinkedIn, YouTube...). Tells Google these profiles belong to your site.', 'keel-speed-security' ),
						),
					),
				),
				'status'     => array(
					'title'       => __( 'SEO status', 'keel-speed-security' ),
					'icon'        => 'chart',
					'description' => __( 'Checks that search engines can find and understand the site.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_seo_status',
				),
				'appearance' => array(
					'title'       => __( 'Search appearance', 'keel-speed-security' ),
					'icon'        => 'eye',
					'description' => __( 'The page title, description and share image that Google, Facebook, LinkedIn and others show.', 'keel-speed-security' ),
					'fields'      => array(
						'seo_enabled'      => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Add SEO tags to every page', 'keel-speed-security' ),
							'help'    => __( 'Prints the title, meta description, canonical link, social share tags and structured data from each page\'s SEO fields. Switches itself off when Yoast, Rank Math, AIOSEO or SEOPress is installed.', 'keel-speed-security' ),
						),
						'noindex_archives' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Hide author and date archives from Google', 'keel-speed-security' ),
							'help'    => __( 'These pages only repeat lists of posts, which can look like duplicate content to search engines.', 'keel-speed-security' ),
							'depends' => 'seo_enabled',
						),
					),
				),
				'robots'     => array(
					'title'       => __( 'robots.txt', 'keel-speed-security' ),
					'icon'        => 'file-text',
					'description' => __( 'Edit the file that tells search engines what they may visit, with checks for rules that hide the site by mistake.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_robots',
				),
				'import'     => array(
					'title'       => __( 'Import', 'keel-speed-security' ),
					'icon'        => 'download',
					'description' => __( 'Bring SEO titles, descriptions, focus keywords and redirects over from Yoast, Rank Math, All in One SEO, SEOPress or Redirection.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_seo_import',
				),
				'breadcrumbs' => array(
					'title'       => __( 'Breadcrumbs', 'keel-speed-security' ),
					'icon'        => 'chevron',
					'description' => __( 'The "Home › Services › Web design" trail: shown in Google results instead of the raw address, and optionally on the page itself.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_breadcrumbs',
					'fields'      => array(
						'breadcrumbs_schema'    => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Tell Google the page\'s place in the site', 'keel-speed-security' ),
							'help'    => __( 'Adds breadcrumb structured data to every page. Nothing visible changes; Google may show the trail in results.', 'keel-speed-security' ),
						),
						'breadcrumbs_home'      => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Name of the first link', 'keel-speed-security' ),
							'help'    => __( 'Leave empty for "Home".', 'keel-speed-security' ),
						),
						'breadcrumbs_separator' => array(
							'type'    => 'text',
							'default' => '›',
							'label'   => __( 'Separator', 'keel-speed-security' ),
							'help'    => __( 'Shown between the links in visible breadcrumbs, e.g. › or / or »', 'keel-speed-security' ),
						),
					),
				),
				'ai'          => array(
					'title'       => __( 'AI & LLMs', 'keel-speed-security' ),
					'icon'        => 'bot',
					'description' => __( 'Decide which AI companies may read the site, and give AI assistants a summary of it.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_ai',
					'fields'      => array(
						'ai_policy'       => array(
							'type'    => 'select',
							'default' => 'allow',
							'label'   => __( 'AI crawlers', 'keel-speed-security' ),
							'options' => array(
								'allow'          => __( 'Allow all (WordPress default)', 'keel-speed-security' ),
								'block_training' => __( 'Block AI training, allow AI search and assistants', 'keel-speed-security' ),
								'block_all'      => __( 'Block all AI crawlers', 'keel-speed-security' ),
								'custom'         => __( 'Choose below', 'keel-speed-security' ),
							),
							'help'    => __( 'Training crawlers collect content to build AI models. AI search crawlers (ChatGPT search, Perplexity, Claude search) can send visitors to you, so blocking them can cost traffic. Rules are added to robots.txt.', 'keel-speed-security' ),
						),
						'ai_custom'       => array(
							'type'    => 'choices',
							'default' => array(),
							'label'   => __( 'Block these crawlers', 'keel-speed-security' ),
							'options' => function_exists( 'keel_ai_bot_labels' ) ? keel_ai_bot_labels() : array(),
							'help'    => __( 'Only used with "Choose below".', 'keel-speed-security' ),
						),
						'ai_hard_block'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Also refuse their requests', 'keel-speed-security' ),
							'help'    => __( 'robots.txt is a request that well-behaved crawlers follow. With this on, the firewall also turns blocked crawlers away, for the few that ignore it.', 'keel-speed-security' ),
						),
					),
				),
			),
		),

		'api' => array(
			'title'       => __( 'API & Headless', 'keel-speed-security' ),
			'icon'        => 'code',
			'description' => __( 'For sites where WordPress only stores content and a separate front end (Next.js, Nuxt, Astro...) shows it.', 'keel-speed-security' ),
			'sections'    => array(
				'rest'     => array(
					'title'       => __( 'REST API access', 'keel-speed-security' ),
					'icon'        => 'code',
					'description' => __( 'The REST API (/wp-json/) lets apps and scripts read site content. By default anyone can use it.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_rest',
					'fields'      => array(
						'rest_limit'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Limit the REST API for visitors', 'keel-speed-security' ),
							'help'    => __( 'Visitors who are not logged in can only reach the parts listed below. Logged-in users keep full access. Ignored while headless mode is on.', 'keel-speed-security' ),
						),
						'rest_allowed' => array(
							'type'    => 'text',
							'default' => 'oembed contact-form-7 wc/store gf jetpack',
							'label'   => __( 'Parts that stay open', 'keel-speed-security' ),
							'help'    => __( 'Route prefixes separated by spaces. The defaults keep embeds, Contact Form 7, WooCommerce blocks, Gravity Forms and Jetpack working. Add "wp/v2" to keep content readable.', 'keel-speed-security' ),
							'depends' => 'rest_limit',
						),
					),
				),
			),
		),

		'login' => array(
			'title'       => __( 'Login & accounts', 'keel-speed-security' ),
			'icon'        => 'login',
			'description' => __( 'Protect the login page and the people who use it.', 'keel-speed-security' ),
			'sections'    => array(
				'login_page' => array(
					'title'       => __( 'Login page', 'keel-speed-security' ),
					'icon'        => 'door',
					'description' => __( 'Where and how people log in.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_login_page',
					'fields'      => array(
						'custom_login_enabled' => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'caution',
							'label'   => __( 'Move the login page to a secret address', 'keel-speed-security' ),
							'help'    => __( 'wp-login.php and /wp-admin show "not found" to visitors, so bots cannot even find the login. Copy the new address before saving. Locked out? Add define( \'KEEL_DISABLE_CUSTOM_LOGIN\', true ); to wp-config.php.', 'keel-speed-security' ),
						),
						'custom_login_slug'    => array(
							'type'    => 'slug',
							'default' => 'secure-login',
							'label'   => __( 'Login address', 'keel-speed-security' ),
							'help'    => __( 'Lowercase letters, numbers and dashes.', 'keel-speed-security' ),
							'prefix'  => trailingslashit( home_url() ),
							'depends' => 'custom_login_enabled',
						),
						'login_branding'       => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Show your logo on the login page', 'keel-speed-security' ),
							'help'    => __( 'Uses the logo from SEO > Site identity and links it to your homepage instead of wordpress.org.', 'keel-speed-security' ),
						),
						'generic_login_errors' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Don\'t reveal which part of the login was wrong', 'keel-speed-security' ),
							'help'    => __( 'Shows "Login failed." instead of "unknown username" or "wrong password", so attackers cannot find out which usernames exist.', 'keel-speed-security' ),
						),
						'unlock_email' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Locked-out administrators can email themselves an unlock link', 'keel-speed-security' ),
							'help'    => __( 'The "Access denied" page gets a short form. Only the email address of an administrator gets a link, valid for 30 minutes, that unblocks the address it is opened from. Nobody learns whether an address belongs to an administrator.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
					),
				),
				'twofa'      => array(
					'title'       => __( 'Two-factor login', 'keel-speed-security' ),
					'icon'        => 'phone',
					'description' => __( 'After the password, users also enter a 6-digit code sent by email or shown in an authenticator app. A stolen password alone is no longer enough.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_twofa',
					'fields'      => array(
						'twofa_enabled'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'recommended',
							'label'   => __( 'Turn on two-factor login', 'keel-speed-security' ),
							'help'    => __( 'Everyone receives a code by email after their password. Send a test email above first. Locked out? Add define( \'KEEL_DISABLE_2FA\', true ); to wp-config.php.', 'keel-speed-security' ),
						),
						'twofa_require_roles' => array(
							'type'    => 'roles',
							'default' => array(),
							'label'   => __( 'Require a passkey or authenticator app for', 'keel-speed-security' ),
							'help'    => __( 'Ticked roles must add a passkey (or an authenticator app) within the time below. They are reminded by email and on every admin page; after that, wp-admin only opens their profile until it is done.', 'keel-speed-security' ),
						),
						'twofa_grace_days' => array(
							'type'    => 'number',
							'default' => 7,
							'label'   => __( 'Days to set it up', 'keel-speed-security' ),
							'help'    => __( 'From their first login after this was switched on. Reminders on the first day and two days before the end.', 'keel-speed-security' ),
							'min'     => 1,
							'max'     => 90,
						),
					),
				),
				'passkeys'   => array(
					'title'       => __( 'Passkeys', 'keel-speed-security' ),
					'icon'        => 'key',
					'description' => __( "Log in with a fingerprint, face or the phone's screen lock instead of a password. Passkeys cannot be guessed, phished or leaked.", 'keel-speed-security' ),
					'panel'       => 'keel_panel_passkeys',
					'fields'      => array(
						'passkeys_enabled' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Allow passkeys', 'keel-speed-security' ),
							'help'    => __( 'Users add them in their profile (and on the WooCommerce account page). A "Log in with a passkey" button appears on the login form. A passkey login skips the two-factor code: the passkey already is two factors.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
						'passkeys_roles' => array(
							'type'    => 'roles',
							'default' => array(),
							'label'   => __( 'Who may add passkeys', 'keel-speed-security' ),
							'help'    => __( 'Leave everything unticked for every user.', 'keel-speed-security' ),
							'depends' => 'passkeys_enabled',
						),
						'passkeys_woo' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Show passkeys and two-factor on the WooCommerce account page', 'keel-speed-security' ),
							'help'    => __( 'A "Login security" tab in My account, and the passkey button on the WooCommerce login form. Use [keel_login_security] to show the same on any page.', 'keel-speed-security' ),
							'depends' => 'passkeys_enabled',
						),
					),
				),
				'passwords'  => array(
					'title'       => __( 'Passwords', 'keel-speed-security' ),
					'icon'        => 'key',
					'description' => __( 'Rules checked whenever someone sets or changes a password.', 'keel-speed-security' ),
					'fields'      => array(
						'password_min_length'  => array(
							'type'    => 'number',
							'default' => 12,
							'off'     => 0,
							'min'     => 0,
							'max'     => 64,
							'label'   => __( 'Minimum length', 'keel-speed-security' ),
							'help'    => __( 'Longer passwords are much harder to guess. 12 or more is recommended; 0 turns this rule off.', 'keel-speed-security' ),
						),
						'password_block_pwned' => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'recommended',
							'label'   => __( 'Refuse passwords that have leaked online', 'keel-speed-security' ),
							'help'    => __( 'Off until you switch it on. When on, each new password is checked against the Have I Been Pwned database (pwnedpasswords.com) of 900+ million leaked passwords. The password itself never leaves your server, only the first 5 characters of its SHA-1 hash.', 'keel-speed-security' ),
						),
						'password_require'      => array(
							'type'    => 'choices',
							'default' => array(),
							'off'     => array(),
							'label'   => __( 'Passwords must contain', 'keel-speed-security' ),
							'options' => array(
								'upper'  => __( 'A capital letter', 'keel-speed-security' ),
								'lower'  => __( 'A small letter', 'keel-speed-security' ),
								'number' => __( 'A number', 'keel-speed-security' ),
								'symbol' => __( 'A symbol', 'keel-speed-security' ),
							),
							'help'    => __( 'Length matters most; these rules add variety. Leave all unticked to only check the length.', 'keel-speed-security' ),
						),
						'password_no_personal'  => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'No names, usernames or emails inside passwords', 'keel-speed-security' ),
							'help'    => __( 'Refuses "anna2024" for Anna: the first thing attackers try.', 'keel-speed-security' ),
						),
						'password_policy_roles' => array(
							'type'    => 'roles',
							'default' => array(),
							'off'     => array(),
							'label'   => __( 'Apply these rules to', 'keel-speed-security' ),
							'help'    => __( 'Leave all unticked for everyone. On a shop you may want stricter rules only for staff.', 'keel-speed-security' ),
						),
					),
				),
				'alerts'     => array(
					'title'       => __( 'Login alerts', 'keel-speed-security' ),
					'icon'        => 'bell',
					'description' => __( 'Emails that tell people when something unusual happens to an account.', 'keel-speed-security' ),
					'fields'      => array(
						'alert_new_device' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Tell users about logins from new devices', 'keel-speed-security' ),
							'help'    => __( 'When an account logs in from a browser and network it has never used before, its owner gets an email with the device and IP.', 'keel-speed-security' ),
						),
						'alert_new_admin'  => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Tell me about new administrators', 'keel-speed-security' ),
							'help'    => __( 'A hidden new administrator is the first thing an attacker creates. Added by an administrator, WP-CLI or your host: in the daily email. Otherwise you are told at once.', 'keel-speed-security' ),
						),
						'alert_new_user'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Tell me about every new account', 'keel-speed-security' ),
							'help'    => __( 'An email for each new user, whatever the role: who it is, how the account was made (sign-up form, a purchase, added in wp-admin, a script) and from which page. Sites with open sign-up get many; with "Warnings once a day" on they arrive together in the daily email.', 'keel-speed-security' ),
						),
						'host_admins'      => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Administrator accounts of your hosting company', 'keel-speed-security' ),
							'help'    => __( 'Usernames, separated by commas, of accounts your host adds by itself for support or one-click login. When one appears, it goes in the daily email. Hosts log in without a password: if someone uses a password or an application password for one, or resets its password, you are told at once. WP Engine\'s own account (wpengine) is recognised on WP Engine.', 'keel-speed-security' ),
						),
					),
				),
				'signup'     => array(
					'title'       => __( 'New accounts', 'keel-speed-security' ),
					'icon'        => 'id-card',
					'description' => __( 'Stops attackers from giving themselves a powerful account through a sign-up form or a weak plugin.', 'keel-speed-security' ),
					'fields'      => array(
						'signup_role_guard' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'New accounts never become administrators or editors by themselves', 'keel-speed-security' ),
							'help'    => __( 'An account created without a logged-in administrator (sign-up forms, shops, plugins with a hole) that would get a role able to manage the site, users or posts by others gets the "Subscriber" role instead, and you are told. WP-CLI and the tools of your host are not affected.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
						'signup_default_guard' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Keep the default role for new users safe', 'keel-speed-security' ),
							'help'    => __( 'Refuses changes of Settings > General > "New User Default Role" to administrator or editor, and tells you when "Anyone can register" is switched on.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
					),
				),
				'botcheck'   => array(
					'title'       => __( 'Bot check', 'keel-speed-security' ),
					'icon'        => 'bot',
					'description' => __( 'Stops automated scripts on the login, lost password and registration forms.', 'keel-speed-security' ),
					'fields'      => array(
						'honeypot_enabled'   => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Invisible bot trap', 'keel-speed-security' ),
							'help'    => __( 'Adds a field people never see (bots fill it in) and rejects forms sent faster than a human could type. Nothing changes for real visitors.', 'keel-speed-security' ),
						),
					),
				),
			),
		),

		'firewall' => array(
			'title'       => __( 'Firewall', 'keel-speed-security' ),
			'icon'        => 'shield',
			'description' => __( 'Turn away attackers before they reach the site.', 'keel-speed-security' ),
			'sections'    => array(
				'blocked'    => array(
					'title'       => __( 'Blocked IPs', 'keel-speed-security' ),
					'icon'        => 'ban',
					'description' => __( 'Who is blocked for now, who is banned for good, who is always allowed, and the banned list shared by all your sites.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_blocked',
					'fields'      => array(
						'hub_share_bans' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Share permanent bans with all my sites', 'keel-speed-security' ),
							'help'    => __( 'Addresses banned for good here are sent to the Keel Hub, and addresses banned on your other sites are banned here too (checked every 15 minutes). Other sites only get the address, never why or where it was banned. Needs the site to have joined the Hub. Remove an address for every site in the Hub > Banned IPs.', 'keel-speed-security' ),
						),
						'block_message' => array(
							'type'    => 'textarea',
							'default' => '',
							'label'   => __( 'Message on the "Access denied" page', 'keel-speed-security' ),
							'help'    => __( 'Shown to blocked visitors above the reference. For example how to reach you by phone. Plain text.', 'keel-speed-security' ),
						),
						'block_report' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Blocked visitors can tell you it is a mistake', 'keel-speed-security' ),
							'help'    => __( 'A short form on the "Access denied" page sends you their message, address and why they were blocked, with a button to unblock them. At most two messages per address and hour.', 'keel-speed-security' ),
						),
						'surge_alert' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Tell me when attacks suddenly increase', 'keel-speed-security' ),
							'help'    => __( 'One alert when more requests than the number below are blocked within the minutes below, at most once per window.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
						'surge_threshold' => array(
							'type'    => 'number',
							'default' => 200,
							'label'   => __( 'Blocked requests', 'keel-speed-security' ),
							'min'     => 10,
							'max'     => 100000,
							'depends' => 'surge_alert',
						),
						'surge_minutes' => array(
							'type'    => 'number',
							'default' => 10,
							'label'   => __( 'Within minutes', 'keel-speed-security' ),
							'min'     => 1,
							'max'     => 1440,
							'depends' => 'surge_alert',
						),
					),
				),
				'visitor_ip' => array(
					'title'       => __( 'Visitor IP', 'keel-speed-security' ),
					'icon'        => 'target',
					'description' => __( 'Every block depends on knowing the visitor\'s real IP address.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_visitor_ip',
					'fields'      => array(
						'ip_source' => array(
							'type'    => 'select',
							'default' => 'remote_addr',
							'label'   => __( 'Read the visitor IP from', 'keel-speed-security' ),
							'options' => array(
								'remote_addr' => __( 'Direct connection (no proxy)', 'keel-speed-security' ),
								'cloudflare'  => __( 'Cloudflare', 'keel-speed-security' ),
								'cloudfront'  => __( 'Amazon CloudFront', 'keel-speed-security' ),
								'quiccloud'   => __( 'QUIC.cloud (LiteSpeed)', 'keel-speed-security' ),
								'fastly'      => __( 'Fastly', 'keel-speed-security' ),
								'sucuri'      => __( 'Sucuri firewall', 'keel-speed-security' ),
								'forwarded'   => __( 'Proxy or load balancer (X-Forwarded-For)', 'keel-speed-security' ),
							),
							'help'    => __( 'Behind Cloudflare or a load balancer the server only sees the proxy\'s address, so one block would block everyone. Only pick a proxy option if the site really uses one, otherwise attackers could fake their IP.', 'keel-speed-security' ),
						),
					),
				),
				'traffic'    => array(
					'title'       => __( 'Live traffic', 'keel-speed-security' ),
					'icon'        => 'activity',
					'description' => __( 'Every visit as it happens: people, search engines, bots and blocked requests, with a lookup of who owns an address.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_traffic',
					'fields'      => array(
						'traffic_enabled' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Record every visit', 'keel-speed-security' ),
							'help'    => __( 'Adds one small database row per page view (not for images, CSS or cached pages). Off by default; switch it on to watch an attack or to find out who visits.', 'keel-speed-security' ),
						),
						'traffic_days' => array(
							'type'    => 'number',
							'default' => 7,
							'label'   => __( 'Keep for days', 'keel-speed-security' ),
							'help'    => __( 'At most 50,000 rows are kept.', 'keel-speed-security' ),
							'min'     => 1,
							'max'     => 30,
							'depends' => 'traffic_enabled',
						),
						'traffic_skip_staff' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Leave out logged-in editors and administrators', 'keel-speed-security' ),
							'depends' => 'traffic_enabled',
						),
					),
				),
				'lockouts'   => array(
					'title'       => __( 'Failed logins & bans', 'keel-speed-security' ),
					'icon'        => 'lock',
					'description' => __( 'Too many failed logins block an address for a while; an address that keeps getting blocked is banned for good.', 'keel-speed-security' ),
					'fields'      => array(
						'limit_login_enabled'   => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Block addresses after failed logins', 'keel-speed-security' ),
							'help'    => __( 'Wrong passwords, wrong two-factor codes and visits to wp-login.php or /wp-admin while the login page is hidden all count.', 'keel-speed-security' ),
						),
						'limit_login_attempts'  => array(
							'type'    => 'number',
							'default' => 3,
							'min'     => 1,
							'max'     => 50,
							'label'   => __( 'Failed logins allowed', 'keel-speed-security' ),
							'help'    => __( 'From one address. A successful login from it starts the count again.', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'limit_login_days'      => array(
							'type'    => 'number',
							'default' => 1,
							'min'     => 1,
							'max'     => 30,
							'unit'    => __( 'days', 'keel-speed-security' ),
							'label'   => __( 'Counted within', 'keel-speed-security' ),
							'help'    => __( 'Failed logins older than this no longer count.', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'limit_login_hours'     => array(
							'type'    => 'number',
							'default' => 2,
							'min'     => 1,
							'max'     => 720,
							'unit'    => __( 'hours', 'keel-speed-security' ),
							'label'   => __( 'Then block the address for', 'keel-speed-security' ),
							'help'    => __( 'A first block is temporary, so a person who mistyped can try again later.', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'hidden_login_opens'    => array(
							'type'    => 'number',
							'default' => 3,
							'min'     => 0,
							'max'     => 50,
							'unit'    => __( 'times in 1 hour', 'keel-speed-security' ),
							'label'   => __( 'Block after opening the hidden login page', 'keel-speed-security' ),
							'help'    => __( 'Only when the login address is hidden (Login & accounts > Login page). Opening wp-login.php or wp-admin this many times within an hour blocks the address for the time above. Addresses where someone who can edit the site logged in during the last 30 days, and "Always allow" addresses, are not blocked by this. 0 = off.', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'hidden_login_ban'      => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Ban for good anyone who tries to log in on wp-login.php', 'keel-speed-security' ),
							'help'    => __( 'Only when the login address is hidden (Login & accounts > Login page). Your real users log in on the new address, so sending a username that does not exist to the old one is a bot or an attacker, and is banned on the first try. Real usernames keep the normal limit; just opening the page has its own limit above. Whitelisted addresses are never banned.', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'lockout_sitewide'      => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Block it from the whole website', 'keel-speed-security' ),
							'help'    => __( 'On: the address sees "Access denied" on every page until the block ends. Off: it can still browse the site, just not log in.', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'perma_enabled'         => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Ban repeat offenders for good', 'keel-speed-security' ),
							'help'    => __( 'Every block counts: failed logins, fake usernames and file scanning. A banned address can never reach the site again; lift it in Firewall > Blocked IPs.', 'keel-speed-security' ),
						),
						'perma_blocks'          => array(
							'type'    => 'number',
							'default' => 3,
							'min'     => 1,
							'max'     => 50,
							'unit'    => __( 'blocks', 'keel-speed-security' ),
							'label'   => __( 'Ban for good after', 'keel-speed-security' ),
							'help'    => __( 'With 3, an address blocked 3 times is banned for good the next time it misbehaves.', 'keel-speed-security' ),
							'depends' => 'perma_enabled',
						),
						'perma_days'            => array(
							'type'    => 'number',
							'default' => 30,
							'min'     => 1,
							'max'     => 365,
							'unit'    => __( 'days', 'keel-speed-security' ),
							'label'   => __( 'Blocks counted within', 'keel-speed-security' ),
							'help'    => __( 'Older blocks are forgotten.', 'keel-speed-security' ),
							'depends' => 'perma_enabled',
						),
						'ban_usernames_enabled' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Block anyone trying fake usernames', 'keel-speed-security' ),
							'help'    => __( 'Only bots try "admin" on a site that has no user called admin. Their address is blocked on the first try, for the time set under File scanning.', 'keel-speed-security' ),
						),
						'ban_usernames'         => array(
							'type'    => 'text',
							'default' => 'admin administrator root test demo user wpadmin',
							'label'   => __( 'Fake usernames', 'keel-speed-security' ),
							'help'    => __( 'Separated by spaces. Names that really exist on this site are never treated as fake.', 'keel-speed-security' ),
							'depends' => 'ban_usernames_enabled',
						),
						'user_lockout_attempts' => array(
							'type'    => 'number',
							'default' => 10,
							'min'     => 0,
							'max'     => 100,
							'unit'    => __( 'failed logins', 'keel-speed-security' ),
							'label'   => __( 'Protect an account attacked from many addresses after', 'keel-speed-security' ),
							'help'    => __( 'Counted per account from any address, within the days above. The account is never paused: the addresses that took part are blocked, and for the block length every new address that gets its password wrong is blocked on the first try (a new network in a country the owner logs in from: the second try). The owner\'s trusted devices and the networks they logged in from keep the normal limit, and the owner gets an email. 0 = off.', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'block_unknown_usernames' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Block anyone who tries a username that does not exist', 'keel-speed-security' ),
							'help'    => __( 'Bots guess names like "admin" or "test". Strong, but a person who mistypes their username is blocked too (they can be unblocked in Blocked IPs).', 'keel-speed-security' ),
							'depends' => 'limit_login_enabled',
						),
						'lockout_notify'        => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Include blocks in the warning email', 'keel-speed-security' ),
							'help'    => __( 'Sent to the reports address, with the other warnings (Setup > Notifications). The weekly email sums them up anyway.', 'keel-speed-security' ),
						),
					),
				),
				'probing'    => array(
					'title'       => __( 'File scanning', 'keel-speed-security' ),
					'icon'        => 'folder',
					'description' => __( 'Bots look for leftover files such as backups, .env or phpMyAdmin. Asking for several of them is a clear sign of an attack.', 'keel-speed-security' ),
					'fields'      => array(
						'probe_enabled'   => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Block addresses that scan for files', 'keel-speed-security' ),
							'help'    => __( 'Requests for missing suspicious files are counted per address. Files that really exist are served directly by the server and are not counted. Every request is listed in the security log under "File probes".', 'keel-speed-security' ),
						),
						'probe_limit'     => array(
							'type'    => 'number',
							'default' => 3,
							'min'     => 1,
							'max'     => 200,
							'label'   => __( 'Suspicious requests allowed', 'keel-speed-security' ),
							'help'    => __( 'Real visitors never ask for these files.', 'keel-speed-security' ),
							'depends' => 'probe_enabled',
						),
						'probe_days'      => array(
							'type'    => 'number',
							'default' => 1,
							'min'     => 1,
							'max'     => 30,
							'unit'    => __( 'days', 'keel-speed-security' ),
							'label'   => __( 'Counted within', 'keel-speed-security' ),
							'depends' => 'probe_enabled',
						),
						'probe_action'    => array(
							'type'    => 'select',
							'default' => 'perma',
							'label'   => __( 'Then', 'keel-speed-security' ),
							'options' => array(
								'perma' => __( 'Ban the address for good', 'keel-speed-security' ),
								'temp'  => __( 'Block it for the time below', 'keel-speed-security' ),
							),
							'help'    => __( 'A permanent ban can be lifted in Firewall > Blocked IPs.', 'keel-speed-security' ),
							'depends' => 'probe_enabled',
						),
						'probe_ban_hours' => array(
							'type'    => 'number',
							'default' => 24,
							'min'     => 1,
							'max'     => 720,
							'unit'    => __( 'hours', 'keel-speed-security' ),
							'label'   => __( 'Block length', 'keel-speed-security' ),
							'help'    => __( 'Used when the choice above is "Block", and for fake-username blocks.', 'keel-speed-security' ),
							'depends' => 'probe_enabled',
						),
						'probe_all_404'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'caution',
							'label'   => __( 'Count every "page not found"', 'keel-speed-security' ),
							'help'    => __( 'Stricter: any missing page counts, not only suspicious files. A visitor clicking a few broken links could be blocked, so raise the limit if you turn this on.', 'keel-speed-security' ),
							'depends' => 'probe_enabled',
						),
					),
				),
				'requests'   => array(
					'title'       => __( 'Bots & attacks', 'keel-speed-security' ),
					'icon'        => 'filter',
					'description' => __( 'Check each request for hacking tools and attack code. Logged-in administrators and whitelisted IPs are never filtered.', 'keel-speed-security' ),
					'fields'      => array(
						'block_bad_bots' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Block hacking tools', 'keel-speed-security' ),
							'help'    => __( 'Turns away about 30 known vulnerability scanners (sqlmap, nikto, wpscan, nuclei...) that announce themselves in their browser name.', 'keel-speed-security' ),
						),
						'block_empty_ua' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Block requests without a browser name', 'keel-speed-security' ),
							'help'    => __( 'Every real browser identifies itself; crude scripts often do not. Whitelist your uptime monitor if it is blocked.', 'keel-speed-security' ),
							'depends' => 'block_bad_bots',
						),
						'bad_bots_extra' => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Also block browser names containing', 'keel-speed-security' ),
							'help'    => __( 'Extra words separated by spaces, for example aggressive crawlers like "semrush ahrefs".', 'keel-speed-security' ),
							'depends' => 'block_bad_bots',
						),
						'waf_mode'       => array(
							'type'    => 'select',
							'default' => 'log',
							'off'     => 'off',
							'label'   => __( 'Attack code in web addresses', 'keel-speed-security' ),
							'options' => array(
								'off'   => __( 'Off', 'keel-speed-security' ),
								'log'   => __( 'Only write it to the security log', 'keel-speed-security' ),
							),
							'help'    => __( 'Spots SQL injection, script injection and "../" tricks in addresses and writes them to the security log.', 'keel-speed-security' )
								,
						),
						'fake_crawlers' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Block fake Google and Bing crawlers', 'keel-speed-security' ),
							'help'    => __( 'Bots often pretend to be Googlebot to get past firewalls. Keel asks the DNS whether the address really belongs to Google, Bing, Apple, DuckDuckGo or Yandex (once a day per address). Real crawlers also always pass country blocking and public blocklists.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
						'block_empty_post' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Block form posts without a browser name and referrer', 'keel-speed-security' ),
							'help'    => __( 'Real browsers always send both when a form is sent. Bots that post straight to the login or comment form often send neither.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
						'block_referrers' => array(
							'type'    => 'textarea',
							'default' => '',
							'label'   => __( 'Block visitors coming from', 'keel-speed-security' ),
							'help'    => __( 'One pattern per line, matched in the referrer address: spam-site.com or *casino*. ', 'keel-speed-security' ),
						),
						'block_hostnames' => array(
							'type'    => 'textarea',
							'default' => '',
							'label'   => __( 'Block addresses whose hostname matches', 'keel-speed-security' ),
							'help'    => __( 'One pattern per line, like *.amazonaws.com or *.example.net. Needs one DNS lookup per new address (cached a day), so keep the list short.', 'keel-speed-security' ),
						),
						'waf_learning' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Learning mode for attack patterns', 'keel-speed-security' ),
							'help'    => __( 'For the days below, attack patterns are only logged, never blocked. Afterwards you get a list of what would have been blocked, and allow the false alarms with one click. Use it after switching blocking on, or after adding a plugin with unusual addresses.', 'keel-speed-security' ),
						),
						'waf_learning_days' => array(
							'type'    => 'number',
							'default' => 7,
							'label'   => __( 'Learn for days', 'keel-speed-security' ),
							'min'     => 1,
							'max'     => 30,
							'depends' => 'waf_learning',
						),
					),
				),
				'forms'      => array(
					'title'       => __( 'Form protection', 'keel-speed-security' ),
					'icon'        => 'message',
					'description' => __( 'Stops bots and spam on every form of the site: comments, WooCommerce, Contact Form 7, WPForms, Gravity, Elementor, Fluent, Formidable and any other form.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_forms',
					'fields'      => array(
						'forms_enabled'       => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Protect forms', 'keel-speed-security' ),
							'help'    => __( 'Invisible checks on every protected form. Real visitors notice nothing; logged-in editors are never checked.', 'keel-speed-security' ),
						),
						'forms_targets'       => array(
							'type'    => 'choices',
							'default' => array( 'comments', 'other' ),
							'off'     => array(),
							'label'   => __( 'Which forms', 'keel-speed-security' ),
							'options' => array(
								'comments'    => __( 'Comments and reviews', 'keel-speed-security' ),
								'other'       => __( 'Any other form', 'keel-speed-security' ),
							),
							'help'    => __( '"Any other form" means every form with a message, email or password field that is sent with POST. Search boxes and cart buttons are never touched.', 'keel-speed-security' ),
							'depends' => 'forms_enabled',
						),
						'forms_min_seconds'   => array(
							'type'    => 'number',
							'default' => 3,
							'min'     => 0,
							'max'     => 30,
							'unit'    => __( 'seconds', 'keel-speed-security' ),
							'label'   => __( 'Refuse forms sent faster than', 'keel-speed-security' ),
							'help'    => __( 'Counted from when the page opened. People need a few seconds to fill in a form; bots send it at once.', 'keel-speed-security' ),
							'depends' => 'forms_enabled',
						),
						'forms_js_required'   => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Require a real visit', 'keel-speed-security' ),
							'help'    => __( 'The form must come from the page itself, with at least one tap, click or key press. Bots that post straight to the site are refused.', 'keel-speed-security' ),
							'depends' => 'forms_enabled',
						),
						'forms_ban_limit'     => array(
							'type'    => 'number',
							'default' => 5,
							'min'     => 0,
							'max'     => 100,
							'unit'    => __( 'refused in a day', 'keel-speed-security' ),
							'label'   => __( 'Block the sender after', 'keel-speed-security' ),
							'help'    => __( 'Refused messages are in the security log under "Form spam" and count towards a block, then a permanent ban like failed logins. 0 = never block.', 'keel-speed-security' ),
							'depends' => 'forms_enabled',
						),
						'forms_ban_hours'     => array(
							'type'    => 'number',
							'default' => 24,
							'min'     => 1,
							'max'     => 720,
							'unit'    => __( 'hours', 'keel-speed-security' ),
							'label'   => __( 'Block length', 'keel-speed-security' ),
							'depends' => 'forms_enabled',
						),
						'hub_share_spam'      => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Share spam with your other sites (Hub)', 'keel-speed-security' ),
							'help'    => __( 'A message refused here is refused on your other sites too. Only a fingerprint of the text is shared, never the text, names or emails. Needs the site to have joined the Hub.', 'keel-speed-security' ),
							'depends' => 'forms_enabled',
						),
					),
				),
				'lists'      => array(
					'title'       => __( 'Allow & block lists', 'keel-speed-security' ),
					'icon'        => 'list',
					'description' => __( 'Addresses that are always trusted or always blocked. One per line, single IPs or ranges like 198.51.100.0/24; IPv6 works too. Text after # is a note.', 'keel-speed-security' ),
					'fields'      => array(
						'ip_whitelist' => array(
							'type'    => 'iplist',
							'default' => '',
							'badge'   => 'recommended',
							'label'   => __( 'Always allow', 'keel-speed-security' ),
							'help'    => __( 'Your office, your home, your uptime monitor. These addresses skip every lockout, filter and block list.', 'keel-speed-security' ),
						),
						'ip_blacklist' => array(
							'type'    => 'iplist',
							'default' => '',
							'label'   => __( 'Always block', 'keel-speed-security' ),
							'help'    => __( 'These addresses see "Access denied" on every page.', 'keel-speed-security' ),
						),
					),
				),
			),
		),

		'hardening' => array(
			'title'       => __( 'Hardening', 'keel-speed-security' ),
			'icon'        => 'wrench',
			'description' => __( 'Close the doors WordPress leaves open by default.', 'keel-speed-security' ),
			'sections'    => array(
				'health'    => array(
					'title'       => __( 'Security health', 'keel-speed-security' ),
					'icon'        => 'check-circle',
					'description' => __( 'A checklist of the most important security basics for this site.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_health',
				),
				'tools'     => array(
					'title'       => __( 'Security tools', 'keel-speed-security' ),
					'icon'        => 'wrench',
					'description' => __( 'One-click fixes: change user ID 1, the database prefix and the WordPress salts, and check file permissions.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_security_tools',
				),
				'wordpress' => array(
					'title'       => __( 'WordPress', 'keel-speed-security' ),
					'icon'        => 'sliders',
					'description' => __( 'Turn off WordPress features attackers like to use.', 'keel-speed-security' ),
					'fields'      => array(
						'disable_xmlrpc'        => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Turn off XML-RPC', 'keel-speed-security' ),
							'help'    => __( 'An old remote-control interface that bots use to guess thousands of passwords at once. Leave it on only if you use the Jetpack or WordPress mobile apps.', 'keel-speed-security' ),
						),
						'block_user_enum'       => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Hide usernames', 'keel-speed-security' ),
							'help'    => __( 'Stops tricks like ?author=1 and the public users list that reveal login names. Author archive pages redirect to the homepage for visitors.', 'keel-speed-security' ),
						),
						'disable_file_edit'     => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Turn off the code editor in wp-admin', 'keel-speed-security' ),
							'help'    => __( 'Removes the theme and plugin file editor, so a stolen admin login cannot be used to insert malicious code. If your host or wp-config.php turns the editor off (DISALLOW_FILE_EDIT), it stays hidden even when this is off.', 'keel-speed-security' ),
						),
						'disable_customizer'    => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Turn off the Customizer', 'keel-speed-security' ),
							'help'    => __( 'Removes Appearance > Customize, so the site design and theme settings cannot be changed from wp-admin by mistake or by an intruder. Switch it off for a while when you need to change theme settings there.', 'keel-speed-security' ),
						),
						'disable_custom_css'    => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Turn off "Additional CSS"', 'keel-speed-security' ),
							'help'    => __( 'Nobody can add or change custom CSS from wp-admin (Customizer and Site Editor). CSS that is already there keeps working.', 'keel-speed-security' ),
						),
						'disable_site_editor'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'caution',
							'label'   => __( 'Turn off the Site Editor (block themes)', 'keel-speed-security' ),
							'help'    => __( 'Removes Appearance > Editor, where block themes edit templates, headers and styles. Only for finished sites: block themes are designed with it.', 'keel-speed-security' ),
						),
						'hide_wp_version'       => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Hide the WordPress version', 'keel-speed-security' ),
							'help'    => __( 'Bots use the version number to pick which known weaknesses to try. Removes it from the page code and feeds, and deletes readme.html (WordPress puts it back with each update; Keel removes it again).', 'keel-speed-security' ),
						),
						'uploads_index'         => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Stop folder listing in uploads', 'keel-speed-security' ),
							'help'    => __( 'Puts an empty index.html in the uploads folders, so nobody can browse every file there, also ones you never linked. Works on every server.', 'keel-speed-security' ),
						),
						'disable_ai'            => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Turn off WordPress AI', 'keel-speed-security' ),
							'help'    => __( 'WordPress 7.0 and newer can connect to AI services and send your content to them. This switches that off and hides Settings > Connectors and the AI settings. Turn it off here if you use AI features.', 'keel-speed-security' ),
						),
						'disable_app_passwords' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Turn off application passwords', 'keel-speed-security' ),
							'help'    => __( 'Application passwords let external apps log in through the API without two-factor. Turn them off unless an app or a headless front end needs them.', 'keel-speed-security' ),
						),
						'svg_uploads'           => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Allow safe SVG uploads for administrators', 'keel-speed-security' ),
							'help'    => __( 'SVG logos and icons can be uploaded; files that contain scripts are rejected.', 'keel-speed-security' ),
						),
						'lock_installs'         => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'caution',
							'label'   => __( 'Lock plugin and theme installs', 'keel-speed-security' ),
							'help'    => __( 'Nobody can install, update or delete plugins and themes (or update WordPress) from wp-admin, and automatic updates stop too. Use it when you deploy updates yourself.', 'keel-speed-security' ),
						),
					),
				),
				'headers'   => array(
					'title'       => __( 'Browser protection', 'keel-speed-security' ),
					'icon'        => 'layers',
					'description' => __( 'Instructions sent with every page that tell browsers to apply extra protections.', 'keel-speed-security' ),
					'fields'      => array(
						'security_headers' => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Send security headers', 'keel-speed-security' ),
							'help'    => __( 'Stops other sites from showing yours inside a frame (clickjacking), stops browsers guessing file types, limits what is shared when visitors follow links and blocks camera, microphone and location access.', 'keel-speed-security' ),
						),
						'hsts_site'        => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Always use HTTPS on this site (HSTS)', 'keel-speed-security' ),
							'help'    => __( 'Browsers that visited once open the site only over HTTPS for a year, so nobody can quietly send them to an unencrypted copy. Only sent when the site address starts with https://.', 'keel-speed-security' ),
						),
						'hsts'             => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'caution',
							'label'   => __( 'Also for every subdomain', 'keel-speed-security' ),
							'help'    => __( 'Browsers will refuse to open any subdomain (shop., mail., staging.) without HTTPS for a year. Only turn on when every subdomain you use works over HTTPS.', 'keel-speed-security' ),
						),
					),
				),
				'https'     => array(
					'title'       => __( 'HTTPS', 'keel-speed-security' ),
					'icon'        => 'lock',
					'description' => __( 'Stops "Not secure" warnings and blocked files caused by http:// addresses on HTTPS pages.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_mixed',
					'fields'      => array(
						'mixed_fix'          => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Fix the site\'s own http:// addresses as pages go out', 'keel-speed-security' ),
							'help'    => __( 'Only on HTTPS pages. Nothing in the database changes; use the scan below for that.', 'keel-speed-security' ),
						),
						'mixed_fix_external' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Also other sites\' files', 'keel-speed-security' ),
							'help'    => __( 'Images, scripts and styles from other sites are asked for over https:// too. Check the pages afterwards: a few old sites have no HTTPS.', 'keel-speed-security' ),
							'depends' => 'mixed_fix',
						),
						'mixed_upgrade'      => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Tell browsers to upgrade every address to HTTPS', 'keel-speed-security' ),
							'help'    => __( 'Sends upgrade-insecure-requests, which also covers addresses added by scripts.', 'keel-speed-security' ),
						),
					),
				),
			),
		),

		'monitoring' => array(
			'title'       => __( 'Monitoring', 'keel-speed-security' ),
			'icon'        => 'activity',
			'description' => __( 'Know when something changes, breaks or needs an update.', 'keel-speed-security' ),
			'sections'    => array(
				'scan'         => array(
					'title'       => __( 'Threat scan', 'keel-speed-security' ),
					'icon'        => 'radar',
					'description' => __( 'Checks WordPress, plugins and themes for known security holes four times a day, and whether Google lists the site as dangerous.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_scan',
					'fields'      => array(
						'scan_enabled'      => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Scan automatically', 'keel-speed-security' ),
							'help'    => __( 'Off until you switch it on. When on, the names and version numbers of WordPress, your plugins and your theme are sent to the free WPVulnerability service (wpvulnerability.net) four times a day. Nothing else is sent.', 'keel-speed-security' ),
						),
						'scan_notify'       => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Email me when something new is found', 'keel-speed-security' ),
							'depends' => 'scan_enabled',
						),
						'safe_browsing_key' => array(
							'type'    => 'secret',
							'encrypt' => true,
							'default' => '',
							'label'   => __( 'Google Safe Browsing API key', 'keel-speed-security' ),
							'help'    => __( 'Optional. Free from console.cloud.google.com: create a project, enable "Safe Browsing API", create an API key. Then the scan also checks Google\'s list of dangerous sites (the red "Deceptive site ahead" warning).', 'keel-speed-security' ),
							'depends' => 'scan_enabled',
						),
						'scan_abandoned' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Flag plugins that are closed or no longer looked after', 'keel-speed-security' ),
							'help'    => __( 'Asks wordpress.org about each plugin: closed (often for a security problem), or not updated in two years.', 'keel-speed-security' ),
							'depends' => 'scan_enabled',
						),
						'scan_blocklists' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Check whether the site is on spam blocklists', 'keel-speed-security' ),
							'help'    => __( 'Asks Spamhaus, SpamCop, Barracuda, SURBL and URIBL (by DNS) whether your domain or server address is listed. Listed sites land in spam and are often hacked.', 'keel-speed-security' ),
							'depends' => 'scan_enabled',
						),
						'upload_scan' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Check every upload as it arrives', 'keel-speed-security' ),
							'help'    => __( 'Refuses images and documents that hide PHP code, files with a double extension like photo.php.jpg, and SVG images with scripts. Works without the automatic scan.', 'keel-speed-security' ),
							'badge'   => 'recommended',
						),
						'quick_scan' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Daily quick check of changed files', 'keel-speed-security' ),
							'help'    => __( 'Once a day, PHP, JavaScript and .htaccess files changed in the last two days (and any PHP file in the media folder) are checked against the malware rules. Takes seconds; the full malware scan still finds older files.', 'keel-speed-security' ),
						),
					),
				),
				'malware'      => array(
					'title'       => __( 'Malware scan', 'keel-speed-security' ),
					'icon'        => 'bug',
					'description' => __( 'Reads every file and the database for malware, backdoors, hidden spam and card skimmers, and watches who is an administrator.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_file_scan',
					'fields'      => array(
						'malware_scope'    => array(
							'type'    => 'select',
							'default' => 'site',
							'label'   => __( 'What to scan', 'keel-speed-security' ),
							'help'    => __( 'Scheduled scans read this WordPress folder. Malware can also hide next to WordPress, in other sites or old copies on the same hosting account: choose "The whole hosting account", or turn on "Full scan" next to the scan button for one scan. Other WordPress sites found there are checked against the official WordPress and plugin files first. If Keel cannot scan the account folder, only this WordPress folder is scanned.', 'keel-speed-security' ),
							'options' => array(
								'site'    => __( 'Only this WordPress folder (recommended)', 'keel-speed-security' ),
								'account' => __( 'The whole hosting account', 'keel-speed-security' ),
							),
						),
						'malware_notify'   => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Email me when the scan finds something serious', 'keel-speed-security' ),
						),
						'admin_watch'      => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Watch the administrator list', 'keel-speed-security' ),
							'help'    => __( 'Every 5 minutes the administrators are compared with a saved list. Malware often adds an administrator straight into the database, which skips WordPress (and its alerts); this catches it and emails you at once. Accounts of your hosting company (Login & accounts > Login alerts) go in the daily email.', 'keel-speed-security' ),
						),
						'malware_exclude'  => array(
							'type'    => 'paths',
							'root'    => 'site',
							'default' => '',
							'label'   => __( 'Folders and files to skip', 'keel-speed-security' ),
							'help'    => __( 'For big folders you trust (an old backup, a mirror). Skipped paths are listed under "What was not fully checked".', 'keel-speed-security' ),
						),
						'malware_max_size' => array(
							'type'    => 'number',
							'default' => 2,
							'min'     => 1,
							'max'     => 20,
							'unit'    => __( 'MB', 'keel-speed-security' ),
							'label'   => __( 'Largest file to read', 'keel-speed-security' ),
							'help'    => __( 'Bigger files are listed, not read. Malware files are almost always small.', 'keel-speed-security' ),
						),
						'malware_batch'    => array(
							'type'    => 'number',
							'default' => 8,
							'min'     => 3,
							'max'     => 25,
							'unit'    => __( 'seconds', 'keel-speed-security' ),
							'label'   => __( 'Work per step', 'keel-speed-security' ),
							'help'    => __( 'The scan runs in short steps so the site stays fast. Lower it on a slow or busy host.', 'keel-speed-security' ),
						),
					),
				),
				'software'     => array(
					'title'       => __( 'Updates & vulnerabilities', 'keel-speed-security' ),
					'icon'        => 'package',
					'description' => __( 'Plugins, themes and WordPress itself, with updates waiting and known security problems.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_software',
					'fields'      => array(
						'updates_check_enabled' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Show outdated software', 'keel-speed-security' ),
							'help'    => __( 'Uses the update information WordPress already downloads twice a day, so it costs nothing.', 'keel-speed-security' ),
						),
					),
				),
				'activity'     => array(
					'title'       => __( 'Activity log', 'keel-speed-security' ),
					'icon'        => 'history',
					'description' => __( 'Who changed what in wp-admin, and when.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_activity',
					'fields'      => array(
						'activity_enabled' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Record admin activity', 'keel-speed-security' ),
							'help'    => __( 'Plugin and theme changes, WordPress updates, new or deleted users, role and password changes, important settings and deleted content. Keeps the last 500 events.', 'keel-speed-security' ),
						),
					),
				),
				'privacy'      => array(
					'title'       => __( 'Logs & privacy', 'keel-speed-security' ),
					'icon'        => 'lock',
					'description' => __( 'How long logs are kept, and when visitor IP addresses in them are anonymised. Matters for GDPR: IP addresses are personal data.', 'keel-speed-security' ),
					'fields'      => array(
						'log_retention_days' => array(
							'type'    => 'number',
							'default' => 90,
							'min'     => 0,
							'max'     => 3650,
							'badge'   => 'recommended',
							'label'   => __( 'Delete log entries after (days)', 'keel-speed-security' ),
							'help'    => __( 'Applies to the security, activity and email logs and the "page not found" list. 90 days is enough to investigate problems. 0 keeps everything forever.', 'keel-speed-security' ),
						),
						'ip_anonymize_days'  => array(
							'type'    => 'number',
							'default' => 30,
							'min'     => 0,
							'max'     => 3650,
							'badge'   => 'recommended',
							'label'   => __( 'Anonymise IP addresses after (days)', 'keel-speed-security' ),
							'help'    => __( 'The last part of each address is removed (203.0.113.45 becomes 203.0.113.0), so entries can no longer be linked to a person but still show the network. 0 never anonymises.', 'keel-speed-security' ),
						),
					),
				),
				'security_log' => array(
					'title'       => __( 'Security log', 'keel-speed-security' ),
					'icon'        => 'file-text',
					'description' => __( 'Logins, failed attempts, blocks, attack attempts and two-factor events. The last 200 are kept.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_security_log',
				),
				'errors'       => array(
					'title'       => __( 'Errors & email problems', 'keel-speed-security' ),
					'icon'        => 'alert',
					'description' => __( 'Hear about crashed pages and failing emails straight away.', 'keel-speed-security' ),
					'fields'      => array(
						'fatal_alerts'     => array(
							'type'    => 'toggle',
							'default' => 1,
							'badge'   => 'recommended',
							'label'   => __( 'Email me when a page crashes with a PHP error', 'keel-speed-security' ),
							'help'    => __( 'With the file, line and address, and which plugin or theme it comes from. Sent with the other warnings (Setup > Notifications).', 'keel-speed-security' ),
						),
					),
				),
				'report'       => array(
					'title'       => __( 'Weekly email', 'keel-speed-security' ),
					'icon'        => 'mail',
					'description' => __( 'A short security summary in your inbox every Monday morning.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_report',
					'fields'      => array(
						'report_enabled'    => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Send the weekly summary', 'keel-speed-security' ),
							'help'    => __( 'Attacks stopped, lockouts, logins, file-check results, outdated plugins and anything that needs fixing.', 'keel-speed-security' ),
						),
						'report_recipients' => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Send to', 'keel-speed-security' ),
							'help'    => __( 'Email addresses separated by spaces. Leave empty to send it to the address in Setup > Notifications.', 'keel-speed-security' ),
							'depends' => 'report_enabled',
						),
						'report_every' => array(
							'type'    => 'select',
							'default' => 'weekly',
							'label'   => __( 'How often', 'keel-speed-security' ),
							'options' => array(
								'weekly'  => __( 'Every week (Monday morning)', 'keel-speed-security' ),
								'monthly' => __( 'Every month (first Monday)', 'keel-speed-security' ),
							),
							'depends' => 'report_enabled',
						),
						'report_top' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Add the top lists', 'keel-speed-security' ),
							'help'    => __( 'The addresses that attacked most, the usernames bots tried, and the files they looked for.', 'keel-speed-security' ),
							'depends' => 'report_enabled',
						),
					),
				),
			),
		),

		'tools' => array(
			'title'       => __( 'Site tools', 'keel-speed-security' ),
			'icon'        => 'toolbox',
			'description' => __( 'Everyday tools for running the site: email, copies, redirects, maintenance and comments.', 'keel-speed-security' ),
			'sections'    => array(
				'email'       => array(
					'title'       => __( 'Email delivery', 'keel-speed-security' ),
					'icon'        => 'mail',
					'description' => __( 'Send WordPress emails (password resets, login codes, form messages) through a real mail service so they arrive instead of landing in spam.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_email',
					'fields'      => array(
						'mail_from_email' => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Send from address', 'keel-speed-security' ),
							'help'    => __( 'Use an address on a domain your mail service is allowed to send for. Leave empty for the WordPress default.', 'keel-speed-security' ),
						),
						'mail_from_name'  => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Send from name', 'keel-speed-security' ),
							'help'    => __( 'Leave empty to use the site title.', 'keel-speed-security' ),
						),
						'email_log'       => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Keep an email log', 'keel-speed-security' ),
							'help'    => __( 'Records every email: recipient, subject, time and whether sending worked.', 'keel-speed-security' ),
						),
						'email_log_content' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Keep the email content', 'keel-speed-security' ),
							'help'    => __( 'Saves the message of the last 500 emails so you can open them in the log (as the recipient saw it, or raw with headers). Login codes and password-reset links are hidden before saving. Only administrators can view them.', 'keel-speed-security' ),
							'depends' => 'email_log',
						),
					),
				),
				'duplicate'   => array(
					'title'       => __( 'Duplicate pages', 'keel-speed-security' ),
					'icon'        => 'copy',
					'description' => __( 'Copy any page, post or custom content with one click, including all custom fields, as a new draft. Menus too.', 'keel-speed-security' ),
					'fields'      => array(
						'duplicate_enabled' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Show "Duplicate" links', 'keel-speed-security' ),
							'help'    => __( 'Adds a "Duplicate" link when hovering a row in the list of pages or posts, and a button on the edit screen. The copy is saved as a draft. Appearance › Menus gets a "Duplicate this menu" button.', 'keel-speed-security' ),
						),
					),
				),
				'redirects'   => array(
					'title'       => __( 'Redirects & 404s', 'keel-speed-security' ),
					'icon'        => 'shuffle',
					'description' => __( 'Send visitors from old addresses to new ones, and see which missing pages people are landing on.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_redirects',
					'fields'      => array(
						'redirects_enabled' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Use redirects', 'keel-speed-security' ),
							'help'    => __( 'Redirects are checked with a quick lookup on each page view; they are also what keeps Google rankings when you change an address.', 'keel-speed-security' ),
						),
						'log_404'           => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Keep a "page not found" log', 'keel-speed-security' ),
							'help'    => __( 'Lists missing addresses visitors hit, how often, and where they came from, with a one-click "Redirect" button. Bot scans for hacking files are left out.', 'keel-speed-security' ),
						),
					),
				),
				'maintenance' => array(
					'title'       => __( 'Maintenance mode', 'keel-speed-security' ),
					'icon'        => 'cone',
					'description' => __( 'Show visitors a "back soon" page while you work. Logged-in editors keep seeing the real site.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_maintenance',
					'fields'      => array(
						'maintenance_enabled'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'badge'   => 'caution',
							'label'   => __( 'Turn on maintenance mode', 'keel-speed-security' ),
							'help'    => __( 'Visitors see the page below instead of the site. Logged-in editors, the REST API and the login keep working.', 'keel-speed-security' ),
						),
						'maintenance_type'      => array(
							'type'    => 'select',
							'default' => 'maintenance',
							'label'   => __( 'Kind of page', 'keel-speed-security' ),
							'help'    => __( 'Maintenance tells Google to come back later, so your pages stay in its results (use it for a few hours). Coming soon is for a site that is not launched yet: a normal page that asks not to be indexed.', 'keel-speed-security' ),
							'options' => array(
								'maintenance' => __( 'Maintenance (back soon)', 'keel-speed-security' ),
								'soon'        => __( 'Coming soon (not launched)', 'keel-speed-security' ),
							),
						),
						'maintenance_title'     => array(
							'type'    => 'text',
							'default' => 'We\'ll be back soon',
							'label'   => __( 'Heading', 'keel-speed-security' ),
							'help'    => __( 'Shown under your logo.', 'keel-speed-security' ),
						),
						'maintenance_message'   => array(
							'type'    => 'text',
							'default' => 'We\'re making some improvements. Please check back shortly.',
							'label'   => __( 'Message', 'keel-speed-security' ),
							'help'    => __( 'One or two short sentences.', 'keel-speed-security' ),
						),
						'maintenance_whitelist' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Let "Always allow" IPs see the site', 'keel-speed-security' ),
							'help'    => __( 'Useful to show a client the site before it goes live without giving them a login. Set the IPs in Firewall > Allow & block lists.', 'keel-speed-security' ),
						),
					),
				),
				'backups'     => array(
					'title'       => __( 'Backups', 'keel-speed-security' ),
					'icon'        => 'hard-drive',
					'description' => __( 'Copies of the database and files, made on a schedule and before every update, kept here and optionally in your own cloud storage.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_backups',
					'fields'      => array(
						'backups_files_uploads' => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Include uploaded images and files', 'keel-speed-security' ),
							'help'    => __( 'Usually the biggest part. Leave it out if the media library is backed up some other way.', 'keel-speed-security' ),
						),
						'backups_keep'          => array(
							'type'    => 'number',
							'default' => 7,
							'min'     => 1,
							'max'     => 60,
							'unit'    => __( 'of each kind', 'keel-speed-security' ),
							'label'   => __( 'Keep the newest', 'keel-speed-security' ),
							'help'    => __( 'Older ones are removed automatically, except backups you marked "Keep forever" and backups with an emailed download link that is still valid.', 'keel-speed-security' ),
						),
						'backups_email'         => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Email each new backup', 'keel-speed-security' ),
							'help'    => __( 'Sent to the alert address (not the ones made before updates). Up to 15 MB it comes attached; bigger ones come as a private download link that works for 30 days. A backup holds all of the site\'s data, so use an inbox you trust.', 'keel-speed-security' ),
						),
					),
				),
				'comments'    => array(
					'title'       => __( 'Comments', 'keel-speed-security' ),
					'icon'        => 'message',
					'description' => __( 'Most business sites never use comments, but WordPress keeps them switched on everywhere.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_comments',
					'fields'      => array(
						'disable_comments' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Turn off comments completely', 'keel-speed-security' ),
							'help'    => __( 'Closes comments and pingbacks on all content, removes them from wp-admin, the admin bar, the dashboard, feeds and the REST API. Existing comments stay in the database but are no longer shown.', 'keel-speed-security' ),
						),
					),
				),
				'badge'       => array(
					'title'       => __( 'Support Keel (badge)', 'keel-speed-security' ),
					'icon'        => 'shield',
					'description' => __( 'Support Keel with a small "Protected by Keel" badge on your site. It is off until you switch it on, and Keel works the same without it.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_badge',
					'fields'      => array(
						'badge_on'    => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Show the Keel badge on my site', 'keel-speed-security' ),
							'help'    => __( 'Visitors see a small animated badge that links to keelwp.com. Nothing is loaded from other servers.', 'keel-speed-security' ),
						),
						'badge_place' => array(
							'type'    => 'select',
							'default' => 'footer',
							'label'   => __( 'Where', 'keel-speed-security' ),
							'options' => array(
								'footer'    => __( 'Below the footer', 'keel-speed-security' ),
								'left'      => __( 'Bottom left corner', 'keel-speed-security' ),
								'right'     => __( 'Bottom right corner', 'keel-speed-security' ),
								'shortcode' => __( 'Only where I put [keel_badge]', 'keel-speed-security' ),
							),
							'depends' => 'badge_on',
						),
						'badge_style' => array(
							'type'    => 'select',
							'default' => 'dark',
							'label'   => __( 'Colors', 'keel-speed-security' ),
							'options' => array(
								'dark'  => __( 'Dark', 'keel-speed-security' ),
								'light' => __( 'Light', 'keel-speed-security' ),
							),
							'depends' => 'badge_on',
						),
						'badge_partner'  => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Earn a commission with my badge', 'keel-speed-security' ),
							'help'    => __( 'For sales of Keel Pro through your badge. By switching this on you accept the partner program terms (keelwp.com/partners). With your own Keel Pro key, the account of the license owner is joined and connected automatically. The badge then says "Referral link", and the link is marked as sponsored for search engines.', 'keel-speed-security' ),
							'depends' => 'badge_on',
						),
						'badge_code'  => array(
							'type'    => 'text',
							'default' => '',
							'label'   => __( 'Partner code or link', 'keel-speed-security' ),
							'help'    => __( 'From your account on keelwp.com. Leave it empty to connect automatically with your own Keel Pro key.', 'keel-speed-security' ),
							'depends' => 'badge_partner',
						),
					),
				),
				'media'       => array(
					'title'       => __( 'Media tools', 'keel-speed-security' ),
					'icon'        => 'image',
					'description' => __( 'Fill in missing alt text, make thumbnails again after a theme change, and find files nothing uses. To swap a file for a new version with the same address, use "Replace file" in the Media Library.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_media_tools',
				),
				'htaccess'    => array(
					'title'       => __( '.htaccess', 'keel-speed-security' ),
					'icon'        => 'server',
					'description' => __( 'Edit the server rules file safely: Keel tests the site after each save and puts the old file back if it breaks.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_htaccess',
				),
				'cron'        => array(
					'title'       => __( 'Scheduled tasks', 'keel-speed-security' ),
					'icon'        => 'clock',
					'description' => __( 'Everything WordPress and your plugins run on a schedule. Run a task now, pause it, or delete one a removed plugin left behind.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_cron',
				),
				'updates'     => array(
					'title'       => __( 'Plugin updates', 'keel-speed-security' ),
					'icon'        => 'refresh',
					'description' => __( 'Per plugin: update automatically, only small updates, only by hand, or hold at this version.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_update_rules',
					'fields'      => array(
						'update_window_enabled' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Automatic updates only at set times', 'keel-speed-security' ),
							'help'    => __( 'For a quiet hour when you can check the site afterwards. Updates you start by hand are not affected.', 'keel-speed-security' ),
						),
						'update_window_start'   => array(
							'type'    => 'select',
							'default' => '9',
							'label'   => __( 'From', 'keel-speed-security' ),
							'help'    => __( 'Site time.', 'keel-speed-security' ),
							'depends' => 'update_window_enabled',
							'options' => array(
								'0' => '00:00',
								'1' => '01:00',
								'2' => '02:00',
								'3' => '03:00',
								'4' => '04:00',
								'5' => '05:00',
								'6' => '06:00',
								'7' => '07:00',
								'8' => '08:00',
								'9' => '09:00',
								'10' => '10:00',
								'11' => '11:00',
								'12' => '12:00',
								'13' => '13:00',
								'14' => '14:00',
								'15' => '15:00',
								'16' => '16:00',
								'17' => '17:00',
								'18' => '18:00',
								'19' => '19:00',
								'20' => '20:00',
								'21' => '21:00',
								'22' => '22:00',
								'23' => '23:00',
							),
						),
						'update_window_hours'   => array(
							'type'    => 'number',
							'default' => 3,
							'label'   => __( 'For this many hours', 'keel-speed-security' ),
							'depends' => 'update_window_enabled',
							'min'     => 1,
							'max'     => 24,
						),
						'update_window_days'    => array(
							'type'    => 'choices',
							'default' => array( 'mon', 'tue', 'wed', 'thu' ),
							'label'   => __( 'On these days', 'keel-speed-security' ),
							'help'    => __( 'Weekdays early in the week leave time to fix anything before the weekend.', 'keel-speed-security' ),
							'depends' => 'update_window_enabled',
							'options' => array(
								'mon' => __( 'Monday', 'keel-speed-security' ),
								'tue' => __( 'Tuesday', 'keel-speed-security' ),
								'wed' => __( 'Wednesday', 'keel-speed-security' ),
								'thu' => __( 'Thursday', 'keel-speed-security' ),
								'fri' => __( 'Friday', 'keel-speed-security' ),
								'sat' => __( 'Saturday', 'keel-speed-security' ),
								'sun' => __( 'Sunday', 'keel-speed-security' ),
							),
						),
					),
				),
				'diagnostics' => array(
					'title'       => __( 'Diagnostics', 'keel-speed-security' ),
					'icon'        => 'wrench',
					'description' => __( 'Scheduled tasks, database tables, PHP limits, connection tests and a report to send to support.', 'keel-speed-security' ),
					'panel'       => 'keel_panel_diagnostics',
					'fields'      => array(
						'news_widget' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Security news on the dashboard', 'keel-speed-security' ),
							'help'    => __( 'A small box on the WordPress dashboard with the latest security articles from the Keel blog (keelwp.com). The list is fetched twice a day; nothing about your site is sent.', 'keel-speed-security' ),
						),
					),
				),
			),
		),

		'cleanup' => array(
			'title'       => __( 'Cleanup', 'keel-speed-security' ),
			'icon'        => 'sparkles',
			'description' => __( 'Remove things WordPress adds that many sites do not need.', 'keel-speed-security' ),
			'sections'    => array(
				'frontend' => array(
					'title'       => __( 'Website', 'keel-speed-security' ),
					'icon'        => 'monitor',
					'description' => __( 'Extra code WordPress adds to every page. Removing it makes pages lighter.', 'keel-speed-security' ),
					'fields'      => array(
						'remove_block_css'    => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Remove block editor styles', 'keel-speed-security' ),
							'help'    => __( 'Only for sites that do not use the block editor or blocks on the front end; block themes need these styles.', 'keel-speed-security' ),
						),
						'disable_emojis'      => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Remove the emoji script', 'keel-speed-security' ),
							'help'    => __( 'Modern browsers show emoji on their own; WordPress\'s extra script is not needed.', 'keel-speed-security' ),
						),
						'clean_head'          => array(
							'type'    => 'toggle',
							'default' => 1,
							'label'   => __( 'Remove unused links from the page header', 'keel-speed-security' ),
							'help'    => __( 'Old discovery links (RSD, Windows Live Writer, shortlinks, feeds) that nothing uses anymore.', 'keel-speed-security' ),
						),
						'remove_jq_migrate'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Remove jQuery Migrate', 'keel-speed-security' ),
							'help'    => __( 'A compatibility layer for very old jQuery code. Turn this off if an old plugin breaks.', 'keel-speed-security' ),
						),
						'wc_cart_fragments'   => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'WooCommerce: refresh the cart count only in the shop', 'keel-speed-security' ),
							'help'    => __( 'WooCommerce\'s "cart fragments" script asks the server for the cart on every page view, which also skips the page cache\'s benefit. With this on it runs only on shop, product, cart and checkout pages. Leave it off if a mini cart in the header must update on every page.', 'keel-speed-security' ),
						),
						'disable_speculation' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Turn off speculative preloading', 'keel-speed-security' ),
							'help'    => __( 'WordPress 6.8+ makes browsers load pages before they are clicked, which adds server load and skews analytics.', 'keel-speed-security' ),
						),
						'hide_admin_bar'      => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Hide the admin bar on the website', 'keel-speed-security' ),
							'help'    => __( 'Logged-in users see the site exactly as visitors do.', 'keel-speed-security' ),
						),
					),
				),
				'admin'    => array(
					'title'       => __( 'wp-admin', 'keel-speed-security' ),
					'icon'        => 'layout',
					'description' => __( 'A simpler dashboard for you and your clients.', 'keel-speed-security' ),
					'fields'      => array(
						'classic_editor'     => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Use the classic editor', 'keel-speed-security' ),
							'help'    => __( 'Switches pages and posts back to the classic editor, for sites built with custom fields or a page builder.', 'keel-speed-security' ),
						),
						'clean_dashboard'    => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Tidy up the dashboard', 'keel-speed-security' ),
							'help'    => __( 'Removes the WordPress news, quick draft, activity and welcome boxes.', 'keel-speed-security' ),
						),
						'hide_comments_menu' => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Hide the Comments menu', 'keel-speed-security' ),
							'help'    => __( 'For sites that do not use comments.', 'keel-speed-security' ),
						),
						'hide_tools_menu'    => array(
							'type'    => 'toggle',
							'default' => 0,
							'label'   => __( 'Hide the Tools menu', 'keel-speed-security' ),
							'help'    => __( 'Hides import/export and Site Health from the menu. They can still be opened directly.', 'keel-speed-security' ),
						),
					),
				),
			),
		),
	);
}

/**
 * Public IP blocklists (all free, updated by their maintainers several times a day).
 *
 * @return array Key => { label, url, info }.
 */
function keel_blocklist_sources() {
	return array(
		'spamhaus'     => array(
			'label' => 'Spamhaus DROP',
			'info'  => __( 'Hijacked networks run by spammers and criminals.', 'keel-speed-security' ),
		),
		'firehol'      => array(
			'label' => 'FireHOL Level 1',
			'info'  => __( 'Combined attack, malware and botnet sources, built to have no false positives.', 'keel-speed-security' ),
		),
		'blocklist_de' => array(
			'label' => 'blocklist.de',
			'info'  => __( 'IPs that attacked servers in the last 48 hours.', 'keel-speed-security' ),
		),
		'cins'         => array(
			'label' => 'CINS Army',
			'info'  => __( 'IPs with a poor reputation score from the CINS sensor network.', 'keel-speed-security' ),
		),
	);
}

/**
 * Validate an IP or CIDR range (IPv4 or IPv6).
 *
 * @param string $entry Entry.
 * @return bool
 */
function keel_valid_ip_entry( $entry ) {
	$parts = explode( '/', trim( $entry ), 2 );
	$ip    = $parts[0];

	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}
	if ( isset( $parts[1] ) ) {
		$max = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? 128 : 32;
		return ctype_digit( $parts[1] ) && (int) $parts[1] <= $max;
	}
	return true;
}

/**
 * Flat list of item definitions keyed by setting name, with "category/section".
 *
 * @return array
 */
function keel_settings_fields() {
	static $fields = null;

	if ( null === $fields || ! did_action( 'init' ) ) {
		global $l10n_unloaded;
		$early = ! did_action( 'after_setup_theme' ) && ! isset( $l10n_unloaded['keel-speed-security'] );
		if ( $early ) {
			$l10n_unloaded['keel-speed-security'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restored below.
		}
		$fields = array();
		foreach ( keel_settings_schema() as $category => $group ) {
			foreach ( $group['sections'] as $section => $data ) {
				foreach ( $data['fields'] ?? array() as $key => $field ) {
					$fields[ $key ] = $field + array( 'section' => $category . '/' . $section );
				}
			}
		}
		if ( $early ) {
			unset( $l10n_unloaded['keel-speed-security'] );
		}
	}

	return $fields;
}

/**
 * Read a setting as it works right now.
 *
 * @param string $key Setting name.
 * @return mixed
 */
function keel_setting( $key ) {
	$disabled = keel_disabled_sections();

	if ( $disabled ) {
		$defaults = keel_settings_defaults();
		$section  = $defaults['_sections'][ $key ] ?? '';
		if ( $section && in_array( $section, (array) $disabled, true ) ) {
			return array_key_exists( $key, $defaults['_off'] ) ? $defaults['_off'][ $key ] : $defaults[ $key ];
		}
	}


	return keel_setting_raw( $key );
}

/**
 * Read the saved value of a setting, even when its section is switched off.
 *
 * @param string $key Setting name.
 * @return mixed
 */
function keel_setting_raw( $key ) {
	static $rebuilt = false;
	$defaults = keel_settings_defaults();
	if ( ! array_key_exists( $key, $defaults ) && ! $rebuilt ) {
		$rebuilt  = true; // At most once per request.
		$defaults = keel_settings_defaults( true );
	}
	if ( ! array_key_exists( $key, $defaults ) ) {
		return null; // Not a setting of this edition.
	}

	// Multisite: network-wide sections are read from the network option.
	$saved = keel_is_network_key( $key ) ? get_site_option( KEEL_SETTINGS_OPTION, array() ) : get_option( KEEL_SETTINGS_OPTION, array() );

	if ( is_array( $saved ) && array_key_exists( $key, $saved ) ) {
		return $saved[ $key ];
	}
	return $defaults[ $key ];
}

// Sections that are switched on / off.

/**
 * Categories that are always on (the plugin's own pages).
 *
 * @return string[]
 */
function keel_sections_always_on() {
	return array( 'overview', 'setup' );
}

/**
 * Switched-off sections ("category/section").
 *
 * @return string[]
 */
function keel_disabled_sections() {
	$site = array_values( (array) get_option( KEEL_DISABLED_OPTION, array() ) );
	if ( ! keel_network_managed() ) {
		return $site;
	}
	// Network-wide sections are switched on/off in Network Admin.
	$network = keel_network_sections();
	return array_values( array_merge( array_diff( $site, $network ), array_intersect( (array) get_site_option( KEEL_DISABLED_OPTION, array() ), $network ) ) );
}

/**
 * Whether a section is switched off.
 *
 * @param string $category Category key.
 * @param string $section Section key.
 * @return bool
 */
function keel_section_disabled( $category, $section ) {
	return in_array( $category . '/' . $section, keel_disabled_sections(), true );
}

/**
 * Every section that can be switched off ("category/section").
 *
 * @return string[]
 */
function keel_switchable_sections() {
	$list = array();
	foreach ( keel_settings_schema() as $category => $group ) {
		if ( in_array( $category, keel_sections_always_on(), true ) ) {
			continue;
		}
		foreach ( array_keys( $group['sections'] ) as $section ) {
			$list[] = $category . '/' . $section;
		}
	}
	return $list;
}

/**
 * Every setting as it works right now.
 *
 * @return array
 */
function keel_settings_effective() {
	$values = array();
	foreach ( array_keys( keel_settings_fields() ) as $key ) {
		$values[ $key ] = keel_setting( $key );
	}
	return $values;
}

/**
 * Save which sections are switched off, then let every module react.
 *
 * @param string[] $disabled "category/section" keys.
 */
function keel_set_disabled_sections( $disabled ) {
	$disabled = array_values( array_unique( array_intersect( (array) $disabled, keel_switchable_sections() ) ) );
	sort( $disabled );
	if ( keel_disabled_sections() === $disabled ) {
		return;
	}

	$before = keel_settings_effective();
	if ( keel_network_managed() ) {
		// The site's own sections here; network-wide ones only from Network Admin.
		$network = keel_network_sections();
		update_option( KEEL_DISABLED_OPTION, array_values( array_diff( $disabled, $network ) ), true );
		if ( keel_network_mode() ) {
			update_site_option( KEEL_DISABLED_OPTION, array_values( array_intersect( $disabled, $network ) ) );
		}
	} else {
		update_option( KEEL_DISABLED_OPTION, $disabled, true );
	}
	$after = keel_settings_effective();

	// Modules compare old and new values on this hook and re-sync what changed.
	do_action( 'update_option_' . KEEL_SETTINGS_OPTION, $before, $after, KEEL_SETTINGS_OPTION ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core option hook.
	do_action( 'keel_sections_changed', $disabled );
}

/**
 * Default value of every setting.
 *
 * @return array Key => default.
 */
function keel_settings_defaults( $rebuild = false ) {
	static $defaults = null;
	static $rebuilt  = false;

	// A setting the cached list does not know: rebuild it (once per request).
	if ( $rebuild && ! $rebuilt ) {
		$rebuilt  = true;
		$defaults = null;
		$force    = true;
	}
	if ( null !== $defaults ) {
		return $defaults;
	}

	// File size too: some uploads keep the old file date.
	$version = KEEL_VERSION . '-' . filemtime( __FILE__ ) . '-' . filesize( __FILE__ );
	$cached  = get_option( 'keel_settings_defaults' );

	if ( empty( $force ) && is_array( $cached ) && ( $cached['_version'] ?? '' ) === $version ) {
		$defaults = $cached;
		return $defaults;
	}

	// Also: each setting's section, and its value when the section is off.
	$defaults = array( '_version' => $version, '_sections' => array(), '_off' => array() );
	foreach ( keel_settings_fields() as $field_key => $field ) {
		$defaults[ $field_key ]                = $field['default'];
		$defaults['_sections'][ $field_key ] = $field['section'];
		if ( array_key_exists( 'off', $field ) ) {
			$defaults['_off'][ $field_key ] = $field['off'];
		} elseif ( 'toggle' === $field['type'] ) {
			$defaults['_off'][ $field_key ] = 0;
		}
	}
	update_option( 'keel_settings_defaults', $defaults, true );

	return $defaults;
}

/**
 * Sanitize a submitted section and merge it into the saved settings.
 *
 * @param array $input Submitted values.
 * @return array
 */
function keel_settings_sanitize( $input ) {
	// WordPress runs the sanitizer twice when the option is first created.
	if ( ! is_array( $input ) || empty( $input['_section'] ) ) {
		return is_array( $input ) ? keel_settings_sanitize_stored( $input ) : array();
	}

	$section = sanitize_text_field( $input['_section'] );
	$network = keel_is_network_section( $section );
	if ( $network !== keel_network_mode() ) {
		// Multisite: a site cannot change network-wide settings.
		$keep = $network ? get_option( KEEL_SETTINGS_OPTION, array() ) : get_site_option( KEEL_SETTINGS_OPTION, array() );
		return is_array( $keep ) ? $keep : array();
	}
	$saved   = $network ? get_site_option( KEEL_SETTINGS_OPTION, array() ) : get_option( KEEL_SETTINGS_OPTION, array() );
	$saved   = is_array( $saved ) ? $saved : array();
	$roles   = array_keys( wp_roles()->roles );

	foreach ( keel_settings_fields() as $key => $field ) {
		if ( $field['section'] !== $section ) {
			continue;
		}

		$value = $input[ $key ] ?? null;

		switch ( $field['type'] ) {
			case 'toggle':
				$saved[ $key ] = empty( $value ) ? 0 : 1;
				break;

			case 'number':
				$value         = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				$saved[ $key ] = min( $field['max'], max( $field['min'], $value ) );
				break;

			case 'image':
				$saved[ $key ] = absint( $value );
				break;

			case 'textarea':
				$saved[ $key ] = sanitize_textarea_field( (string) $value );
				break;

			case 'paths':
				$lines = preg_split( '/[\r\n]+/', sanitize_textarea_field( (string) $value ) );
				$lines = array_map( function ( $p ) { return trim( str_replace( '\\', '/', $p ), " /\t" ); }, $lines );
				$lines = array_filter( $lines, function ( $p ) { return '' !== $p && false === strpos( $p, '..' ); } );
				$saved[ $key ] = implode( "\n", array_values( array_unique( $lines ) ) );
				break;

			case 'email':
				$value = sanitize_email( trim( (string) $value ) );
				if ( '' !== $value && ! is_email( $value ) ) {
					/* translators: %s: setting label */
					add_settings_error( KEEL_SETTINGS_OPTION, $key, sprintf( __( '%s: that is not a valid email address.', 'keel-speed-security' ), $field['label'] ) );
					$value = $saved[ $key ] ?? $field['default'];
				}
				$saved[ $key ] = $value;
				break;

			case 'url':
				$value         = trim( (string) $value );
				$saved[ $key ] = '' === $value ? '' : untrailingslashit( esc_url_raw( $value, array( 'http', 'https' ) ) );
				break;

			case 'slug':
				$value = sanitize_title( (string) $value );
				if ( '' === $value || in_array( $value, keel_reserved_slugs(), true ) ) {
					add_settings_error(
						KEEL_SETTINGS_OPTION,
						$key,
						sprintf( /* translators: %s: setting label */ __( '%s: choose a different address, that one is reserved.', 'keel-speed-security' ), $field['label'] )
					);
					$value = $saved[ $key ] ?? $field['default'];
				}
				$saved[ $key ] = $value;
				break;

			case 'secret':
				// Empty keeps the saved secret; "-" removes it.
				$value = trim( sanitize_text_field( (string) $value ) );
				if ( '-' === $value ) {
					$saved[ $key ] = '';
				} elseif ( '' !== $value ) {
					$saved[ $key ] = empty( $field['encrypt'] ) ? $value : keel_encrypt( $value );
				}
				break;

			case 'roles':
				$value         = is_array( $value ) ? array_map( 'sanitize_key', $value ) : array();
				$saved[ $key ] = array_values( array_intersect( $value, $roles ) );
				break;


			case 'choices':
				$value         = is_array( $value ) ? array_map( 'sanitize_key', $value ) : array();
				$saved[ $key ] = array_values( array_intersect( $value, array_keys( $field['options'] ) ) );
				break;

			case 'select':
				$value         = sanitize_key( (string) $value );
				$saved[ $key ] = isset( $field['options'][ $value ] ) ? $value : $field['default'];
				break;

			case 'iplist':
				$lines   = preg_split( '/\r\n|\r|\n/', (string) $value );
				$clean   = array();
				$invalid = array();
				foreach ( $lines as $line ) {
					$line = trim( $line );
					if ( '' === $line ) {
						continue;
					}
					if ( 0 === strpos( $line, '#' ) ) {
						$clean[] = sanitize_text_field( $line );
						continue;
					}
					$entry = trim( preg_replace( '/\s*#.*$/', '', $line ) );
					if ( keel_valid_ip_entry( $entry ) ) {
						$clean[] = sanitize_text_field( $line );
					} else {
						$invalid[] = $entry;
					}
				}
				if ( $invalid ) {
					add_settings_error(
						KEEL_SETTINGS_OPTION,
						$key,
						sprintf(
							/* translators: 1: field, 2: entries */
							__( '%1$s: these lines are not valid IPs or ranges and were removed: %2$s', 'keel-speed-security' ),
							$field['label'],
							implode( ', ', array_map( 'sanitize_text_field', $invalid ) )
						)
					);
				}
				$saved[ $key ] = implode( "\n", $clean );
				break;

			default:
				$saved[ $key ] = sanitize_text_field( (string) $value );
		}
	}

	return $saved;
}

/**
 * Sanitize a complete stored settings array (no form section).
 *
 * @param array $input Key => value.
 * @return array
 */
function keel_settings_sanitize_stored( $input ) {
	$fields = keel_settings_fields();
	$clean  = array();
	$text   = function ( $value ) use ( &$text ) {
		return is_array( $value ) ? array_map( $text, $value ) : ( is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '' );
	};
	foreach ( $input as $key => $value ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key || '_section' === $key ) {
			continue;
		}
		if ( ! isset( $fields[ $key ] ) ) {
			$clean[ $key ] = $text( $value ); // Not a setting of this edition: plain text only.
			continue;
		}
		$field = $fields[ $key ];
		switch ( $field['type'] ) {
			case 'toggle':
				$clean[ $key ] = empty( $value ) ? 0 : 1;
				break;
			case 'number':
				$value         = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				$clean[ $key ] = min( $field['max'], max( $field['min'], $value ) );
				break;
			case 'image':
				$clean[ $key ] = absint( $value );
				break;
			case 'textarea':
			case 'paths':
			case 'iplist':
				$clean[ $key ] = sanitize_textarea_field( (string) $value );
				break;
			case 'email':
				$clean[ $key ] = sanitize_email( (string) $value );
				break;
			case 'url':
				$clean[ $key ] = '' === (string) $value ? '' : esc_url_raw( (string) $value, array( 'http', 'https' ) );
				break;
			case 'slug':
				$clean[ $key ] = sanitize_title( (string) $value );
				break;
			case 'roles':
			case 'choices':
				$allowed       = 'roles' === $field['type'] ? array_keys( wp_roles()->roles ) : array_keys( (array) ( $field['options'] ?? array() ) );
				$clean[ $key ] = array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), $allowed ) );
				break;
			case 'countries':
				$clean[ $key ] = array_values( preg_grep( '/^[A-Z]{2}$/', array_map( 'strtoupper', array_map( 'sanitize_text_field', (array) $value ) ) ) );
				break;
			case 'select':
				$value         = sanitize_key( (string) $value );
				$clean[ $key ] = isset( $field['options'][ $value ] ) ? $value : $field['default'];
				break;
			default: // Text, secret (stored encrypted as plain characters).
				$clean[ $key ] = sanitize_text_field( (string) $value );
		}
	}
	return $clean;
}

/**
 * Apply a set of values.
 *
 * @param array $values Key => value.
 * @return array { applied: string[], skipped: string[] }.
 */
function keel_settings_apply( $values ) {
	$fields     = keel_settings_fields();
	$by_section = array();
	$skipped    = array();

	foreach ( (array) $values as $key => $value ) {
		if ( isset( $fields[ $key ] ) ) {
			$by_section[ $fields[ $key ]['section'] ][ $key ] = $value;
		} else {
			$skipped[] = $key;
		}
	}

	foreach ( $by_section as $section => $given ) {
		// Multisite: network-wide sections only by a super admin.
		$network = keel_is_network_section( $section );
		if ( $network && ! keel_network_mode() && ! current_user_can( 'manage_network_options' ) ) {
			$skipped = array_merge( $skipped, array_keys( $given ) );
			continue;
		}
		$input = array( '_section' => $section );
		foreach ( $fields as $key => $field ) {
			if ( $field['section'] !== $section ) {
				continue;
			}
			if ( array_key_exists( $key, $given ) ) {
				$input[ $key ] = $given[ $key ];
			} elseif ( 'secret' === $field['type'] ) {
				$input[ $key ] = ''; // Empty keeps the stored secret.
			} else {
				$raw           = keel_setting_raw( $key );
				$input[ $key ] = null === $raw ? $field['default'] : $raw; // Never save "nothing" as off.
			}
		}
		if ( $network ) {
			keel_settings_network_save( $input );
		} else {
			update_option( KEEL_SETTINGS_OPTION, keel_settings_sanitize( $input ) );
		}
	}

	return array(
		'applied' => array_values( array_diff( array_keys( (array) $values ), $skipped ) ),
		'skipped' => $skipped,
	);
}

/**
 * Addresses that can never be used as the custom login URL.
 *
 * @return string[]
 */
function keel_reserved_slugs() {
	return array( 'wp-admin', 'wp-login', 'wp-login-php', 'admin', 'login', 'dashboard', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'sitemap', 'sitemap-xml' );
}

// Some settings add or remove URLs.
add_action(
	'update_option_' . KEEL_SETTINGS_OPTION,
	function () {
		update_option( 'keel_flush_rewrites', 1, false );
		delete_option( 'keel_sitemap_rewrite_version' );
		if ( function_exists( 'keel_sitemap_flush_cache' ) ) {
			keel_sitemap_flush_cache();
		}
	}
);

add_action(
	'init',
	function () {
		if ( get_option( 'keel_flush_rewrites' ) ) {
			delete_option( 'keel_flush_rewrites' );
			flush_rewrite_rules( false );
		}
	},
	99
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'keel_settings',
			KEEL_SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'keel_settings_sanitize',
				'default'           => array(),
			)
		);
	}
);
