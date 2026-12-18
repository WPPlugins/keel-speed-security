=== Keel Speed & Security ===
Contributors: wptoheadless
Tags: security, cache, performance, seo, firewall
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.13
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Page cache, firewall, login security, SEO and site health in one plugin, with plain-language settings. Replaces 6 to 8 plugins.

== Description ==

**Keel keeps WordPress fast, safe and found, from one calm screen.**

Most sites run a cache plugin, a security plugin, an SEO plugin, an SMTP plugin, a redirect plugin and a few more. Each has its own screens, its own updates and its own ways to conflict with the others. Keel does the core of all of them, and explains every setting in plain words right next to it.

Not sure where to start? **Simple mode** shows a handful of big On/Off cards. The **welcome tour** sets up the basics in two minutes. Every Monday, a **short email** tells you what happened on your site.

= Speed =

* **Page cache** that serves ready-made pages, with automatic clearing when you publish
* **Browser cache** rules for images, fonts, CSS and JavaScript
* **Lazy loading** for images, iframes and videos, with the hero image loaded first
* **Clean-up** of what WordPress adds by default: the emoji script, jQuery Migrate, block editor styles, unused header links, hidden photo data on upload, and more
* **Database clean-up**: revisions, drafts, spam, expired transients

= Security =

* **Firewall**: blocks probing for sensitive files and bad bots, logs known attack patterns, with automatic temporary and permanent bans
* **Login protection**: hide the login page at an address only you know, limit attempts, two-step login by email, refuse leaked passwords (opt-in), honeypot
* **Form protection** for comments and your site's own forms, without a captcha
* **Hardening**: security headers, hide the WordPress version, block user enumeration, turn off XML-RPC, disable file editing, and more
* **Threat scan** (off until you switch it on): checks WordPress, your plugins and your theme against the WPVulnerability database every 6 hours and emails you when something has a known hole
* **Malware scan**: reads every file and the database for backdoors, web shells, hidden code, PHP hidden in uploads or images, hidden spam links, search-engine redirects, card skimmers and crypto miners. WordPress core and WordPress.org plugin files are checked against the official checksums. Each finding has a severity and a confidence level, the evidence lines, and "View what changed" against the official file. A coverage list shows what could not be checked
* **Administrator watch**: every 5 minutes, catches an administrator added straight into the database (how malware gets back in) and emails you
* **Security and activity log** with filters by event; you choose how long entries are kept

= SEO =

* **SEO box** on every page and post: title, description and a live Google preview
* **Basic schema** (Organization, WebSite, Breadcrumbs) and canonical tags
* **SEO checklist** for each page
* **Redirects** and a **404 log**, so you can fix broken links in a click

= Monitoring and tools =

* **Weekly email** with what Keel blocked, what changed and what needs a look
* **Updates check** and **PHP error emails** (once per error, not hundreds)
* **Email log** so you can see whether your site's emails were sent
* **Manual database backup** and download
* **Maintenance mode**, **duplicate posts**, **turn comments off** sitewide
* **Security tools**: change the admin user ID, change the database table prefix, file permissions check, new security keys

= Keel Pro =

Everything in this plugin is free and works fully, on any number of sites; nothing in it is locked or needs a key. [Keel Pro](https://keelwp.com/pricing/) is a separate plugin, sold on keelwp.com and not included here. It adds the parts that need more server work or are made for busy and professional sites: WebP images, minify and delay JavaScript, Redis and REST API cache, sitemap and IndexNow, Open Graph tags, login links, trusted devices, authenticator apps, country blocking, public blocklists, one-click malware cleaning (quarantine, official repair) and scheduled malware scans, daily file checks, broken link checks, scheduled backups to S3, SMTP and Gmail sending and for agencies the Keel Agency Hub to manage every client site from one place.

Want to see where your site stands first? Run the [free site check](https://keelwp.com/site-check/): over 40 checks for security, speed and SEO in about 20 seconds.

Keel is made by [WpToHeadless](https://www.wptoheadless.com/).

== External services ==

Keel works on your own server. It contacts the services below only for the feature named, and only in the situation described. Everything that runs on its own (without you pressing a button) is off until you switch it on.

* **WPVulnerability** (https://www.wpvulnerability.net/), a free database of known WordPress vulnerabilities. Used by the Threat scan (Monitoring › Threat scan). It is off by default. When you switch on "Scan automatically", or press "Scan now", Keel sends the slugs and version numbers of WordPress, your plugins and your theme (one request each) and receives the known vulnerabilities for them. With "Scan automatically" on this happens every 6 hours. No personal data and no site address are sent. [Privacy](https://www.wpvulnerability.com/privacy/) · [Terms (data license)](https://www.wpvulnerability.com/license/)
* **Google Safe Browsing** (https://safebrowsing.googleapis.com/), Google's list of unsafe sites. Only when the threat scan runs and you have added your own Safe Browsing API key: Keel sends your site's address to check that Google does not list it as unsafe. [Terms](https://developers.google.com/safe-browsing/terms) · [Privacy](https://policies.google.com/privacy)
* **WordPress.org** (https://wordpress.org/). Used by the Malware scan, only when you start a scan. Keel downloads the official checksums of your WordPress version and of your WordPress.org plugins (api.wordpress.org, downloads.wordpress.org) to tell untouched files from changed ones. When you press "What changed" on a finding, it downloads the official copy of that one file (core.svn.wordpress.org or plugins.svn.wordpress.org). Only the WordPress version, the plugin slugs and versions and the file path are sent. [Privacy](https://wordpress.org/about/privacy/)
* **WordPress.org plugin directory** (https://api.wordpress.org/). Only when the Threat scan runs with "Flag plugins that are closed or no longer looked after" on: Keel asks for each plugin slug whether it is closed and when it was last updated (cached a day). Only plugin slugs are sent. [Privacy](https://wordpress.org/about/privacy/)
* **Spam blocklists** (Spamhaus, SpamCop, Barracuda, SURBL, URIBL). Only when the Threat scan runs with "Check whether the site is on spam blocklists" on: Keel asks by DNS whether your domain and server address are listed. Only the domain and the server address are sent, through your server's DNS. [Spamhaus terms](https://www.spamhaus.org/organization/dnsblusage/) · [SURBL](https://www.surbl.org/usage-policy) · [URIBL](https://uribl.com/about.shtml)
* **RDAP (rdap.org)** (https://rdap.org/), the public registry of who owns an IP address. Only when you press "who?" in Firewall › Live traffic: the address you look up is sent; the answer is cached a week. [About](https://about.rdap.org/)
* **CDN address lists** (Amazon CloudFront: ip-ranges.amazonaws.com, QUIC.cloud: quic.cloud, Fastly: api.fastly.com). Only when you choose that service in Firewall › Visitor IP: Keel downloads its public list of server addresses once a week, so it only trusts visitor addresses forwarded by that service. Nothing about your site is sent. [AWS privacy](https://aws.amazon.com/privacy/) · [QUIC.cloud privacy](https://quic.cloud/privacy-policy/) · [Fastly privacy](https://www.fastly.com/privacy)
* **Keel blog feed** (https://keelwp.com/feed/). Only when you switch on "Security news on the dashboard" (Site tools › Diagnostics, off by default): Keel downloads the feed twice a day to show the latest article titles. Nothing about your site is sent. [Privacy](https://keelwp.com/privacy/)
* **Have I Been Pwned – Pwned Passwords** (https://haveibeenpwned.com/Passwords). Only when you switch on "Refuse passwords that have leaked online" (off by default). When someone sets a new password, Keel sends the first 5 characters of its SHA-1 hash (never the password) to api.pwnedpasswords.com and compares the answer on your server (k-anonymity). [Terms](https://haveibeenpwned.com/TermsOfUse) · [Privacy](https://haveibeenpwned.com/Privacy)
* **Cal.com** (https://cal.com/), booking calendar of the Keel team. Only when you click "Book a call" (Keel sidebar, help box): the calendar of app.eu.cal.com opens in a popup and Cal.com receives what any visitor's browser sends (IP address, browser) plus what you type into the booking form. Nothing is loaded before you click. [Terms](https://cal.com/terms) · [Privacy](https://cal.com/privacy)
* **Keel hub (keelwp.com, or your agency's own hub)**. Only if you choose to join a hub (welcome tour, Overview or Setup › Hub connection); off by default, and until you join nothing is sent. Once joined, Keel sends a daily report (site address and name, WordPress, PHP, theme and plugin versions, Keel settings, security checks, security and activity log events, malware scan results with the lines of code that were flagged, administrator accounts and the site owner's email) and instant alerts, so you can see your sites in one place and share bans between them. The addresses banned on one site, with the reason, go to the hub; the other sites get only the addresses, never the reason or the site. The hub only receives data: it cannot change anything on your site. Page and database content is never sent, flagged lines of configuration files are left out, and values that look like passwords, keys or email addresses are masked in the other flagged lines. The report also has a fingerprint (SHA-256) of the address that gets this site's warnings. If the hub sends its own alerts to that same address, Keel sends it the messages of the daily email (warnings with their details, such as PHP error messages, and the weekly summary), and the hub emails them together with those of your other sites. While joined (to either hub), Keel also downloads from keelwp.com a list of file fingerprints the Keel team confirmed as false alarms, so the malware scan stops reporting them; when you press "Ignore (it is fine)" on a finding, its flagged lines are sent so the Keel team can review it. Leaving the hub stops it, and `define( 'KEEL_HUB_OFF', true );` in wp-config.php switches every hub connection off. [Terms](https://keelwp.com/terms/) · [Privacy](https://keelwp.com/privacy/)

== Installation ==

= Install Keel =

1. In WordPress, go to **Plugins › Add New**, search for **Keel Speed & Security**, press **Install Now**, then **Activate**.
2. Or upload the zip file: **Plugins › Add New › Upload Plugin**, choose the file, press **Install Now**, then **Activate**.

You need WordPress 6.9 or newer and PHP 7.4 or newer. If you already use a cache or security plugin, do not run the same feature in both: leave it off in one of them.

= Guided setup: the welcome tour =

The welcome tour opens after you activate Keel. Nothing in it is saved until you press **Finish setup**.

1. **Choose your view.** *Simple* shows a few big On/Off switches and takes about a minute. *Full control* shows every setting and goes through each area with you (3 to 5 minutes).
2. **In Full control, choose the email for reports and alerts and the kind of site** you have. Keel suggests settings that suit it, and you can change every one of them.
3. **In Full control, go through the areas** (speed, caching, SEO, login, firewall and more) and switch on what you want.
4. **Decide about the Keel Hub.** It is optional. If you do not join, nothing is sent to it.
5. **Check the summary** and press **Finish setup**.

You can run the tour again at any time under **Keel › Setup › Welcome tour**. For a shorter setup in Full control, use **Keel › Setup › Quick setup**: choose the kind of site, *Recommended* or *Strict* security, and how the site appears in Google. It can also add your own IP address to "Always allow" so strict settings cannot lock you out. That box is not ticked; tick it only on a fixed home or office connection.

= Default install: if you skip the tour =

Keel works with its default settings as soon as it is active.

**On by default:**

* **Login:** addresses are blocked after too many failed logins, with a hidden bot trap, new-device emails and alerts about new administrators
* **Firewall:** blocks file scanning, hacking tools and fake usernames, and protects forms from spam
* **Hardening:** security headers. XML-RPC, the WordPress code editor, the Customizer and "Additional CSS" are turned off, and usernames and the WordPress version are hidden. **If your theme uses the Customizer, switch it back on under Hardening**
* **Speed and SEO:** lazy loading, the main image loads first, SEO tags and breadcrumbs for Google
* **Monitoring:** activity and security logs, administrator watch, outdated software list, error emails and the weekly summary

**Off until you switch it on:** page cache, browser cache rules, two-step login, the hidden login address, the leaked-password check, the automatic threat scan and the Keel Hub. The malware scan runs when you start it.

= After setup =

1. Open a few pages in a private window, including your forms and checkout, to check that everything looks and works as it should.
2. Under **Keel › Site tools › Email delivery**, send a test email, to check that password resets and login codes arrive.
3. If you hide the login page, save the new address before you log out.
4. Open **Keel › Overview** to see your security score and what still needs attention.

= Removing Keel =

Deactivating Keel keeps your settings. Deleting it (**Plugins › Delete**) removes its settings and database tables, unless Keel Pro is also installed, because the two share them.

== Frequently Asked Questions ==

= What is the difference between Keel and Keel Pro? =

Keel (this plugin) is complete on its own and never asks for a key. Keel Pro is a separate plugin sold on [keelwp.com](https://keelwp.com/pricing/) that replaces Keel and keeps your settings. It adds WebP images, minify and delayed scripts, Redis and REST API caches, an XML sitemap and IndexNow, share previews and rich results, authenticator apps and login links, rate limits, attack blocking and country blocking, protection for form plugins and WooCommerce, scheduled and cloud backups, SMTP and Gmail sending, one-click malware cleaning and scheduled scans, and the Keel Hub for agencies. Keel shows a short, dismissible tip about Keel Pro at the bottom of a few related sections; "Hide all tips" removes them for good.

= Can I use Keel together with my cache or security plugin? =

Yes. Keel only does what you switch on. Turn off the same feature in the other plugin (or in Keel), so two caches or two firewalls never run at once.

= Will Keel slow my site down? =

No. Keel loads only the parts you switch on, and most of its work happens before WordPress builds the page. With the page cache on, most sites get noticeably faster.

= I locked myself out. What now? =

Add `define( 'KEEL_DISABLE_CUSTOM_LOGIN', true );` to wp-config.php to turn off the hidden login address, or rename the plugin folder over FTP to switch Keel off. Full rescue steps are in the docs: https://keelwp.com/docs/

= Does Keel work on multisite? =

Yes. Keel works on every site of a network, each with its own settings.

= Does Keel work with Nginx? =

Yes. Rules that need .htaccess show "Not used here" on Nginx, and Keel tells you what to add to your server config if you want them.

= Is there a free site check? =

Yes: https://keelwp.com/site-check/ checks any public site for security, speed and SEO in about 20 seconds, without installing anything.

== Screenshots ==

1. Overview: malware scan, security score, threats stopped and updates at a glance.
2. Simple mode: big On/Off cards, nothing else.
3. Every setting is explained in plain words next to it.
4. Firewall: who is blocked for now and who is banned for good.
5. Threat scan: known vulnerabilities in WordPress, plugins and themes.
6. SEO: titles, schema, breadcrumbs and AI crawler rules.

== Changelog ==

= 1.2.13 =
* Backups: tabs, a "Create backup" choice (full site, database, files, plugins, themes, uploads), email a backup (or a 30-day link when it is too big) and a weekly check that every backup can be restored.
* CDN support, a separate page cache for phones, an autosave interval and WooCommerce cart fragments only where needed.
* Scheduled tasks: see, run, pause and delete every WP-Cron task. Switch to another user and back.
* Plugin update rules and an update window, with a log of every update.
* robots.txt and .htaccess editors with safety checks. Import from Yoast, Rank Math, All in One SEO, SEOPress and Redirection.
* Media tools: missing alt text, regenerate thumbnails, replace a file at the same address.
* Email: a check of your domain's SPF, DKIM and DMARC records with what to add.
* HTTPS: http:// files on https pages are fixed automatically.
* Safer defaults: HSTS, no folder listing in uploads, readme.html removed, and WordPress 7.0's AI features switched off (one click to switch them on).
* Trashing a published page offers a redirect for its address. Links to scheduled posts are no longer reported as broken.
* Fixes: cached pages get new security headers at once, browser caching rules are restored if something removes them, paused scheduled tasks come back when Keel is switched off, and a .htaccess edit that makes pages refuse to load is undone.

= 1.2.12 =
* Fixed: the daily quick check reported Keel's own scanner file as suspicious after updating to 1.2.11. Keel's files are now compared with the released version instead.

= 1.2.11 =
* Passkeys: anyone can log in with a fingerprint, face or phone screen lock instead of a password. Add them in your profile, on the WooCommerce account page or with [keel_login_security]. You can require a passkey (or an authenticator app in Keel Pro) for chosen roles, with a few days to set it up.
* New accounts can no longer give themselves the administrator or editor role, and the default role for new users stays safe. Optional alert for every new account.
* Locked out? The "Access denied" page can email an administrator a 30-minute unlock link. Blocked visitors can tell you it was a mistake, and you can add your own message.
* Live traffic (off by default): every visit as it happens, with tabs for people, search engines, bots, refused requests and 404s, grouping by address, and "who owns this address" with one-click blocking of the address or its network.
* Firewall: learning mode for attack patterns, fake Google and Bing crawlers refused, form posts without a browser name and referrer refused, blocking by referrer or host name, an alert when attacks suddenly increase, and a test that checks your server really applies .htaccess rules.
* Visitor IP: Amazon CloudFront, QUIC.cloud, Fastly and Sucuri, trusted only when the request comes from their servers.
* Keel never bans the address of your own server or your Keel hub.
* Threat scan: closed or abandoned plugins and spam blocklists. Uploads are checked as they arrive, and a daily quick check looks at recently changed files.
* Alerts: a limit per hour, a "Stop emails like this one" link, and the summary weekly or monthly with top attackers, tried usernames and probed files.
* New Site tools > Diagnostics: PHP limits, connection tests, late scheduled tasks, database tables, a support report and a test email.
* Rebuilt "page not found" log with visitor types, first and last visit and where visitors came from.

= 1.2.10 =
* The pictures in Keel's emails now travel inside the email, so they also show in Yahoo Mail, Outlook and other apps that could not load them from your site.

= 1.2.9 =
* Keel's emails have a new design with pictures from your own site. Emails to your users, such as login codes, show your site's name and no Keel logo. A plain-text copy is always included, and only links to your own site can be clicked.
* "Support Keel" has a fixed place in Keel's menu, and at the top in Simple mode.
* Badge: "Earn a commission with my badge". Create an account on keelwp.com, join the partner program and paste your code. Keel Pro with your own key connects the license owner's account automatically. Ticking it accepts the partner program terms; if you used the partner option in 1.2.8, tick it again.

= 1.2.8 =
* Privacy: shared bans only contain the address. Why and on which site it was banned is no longer saved on other sites, and details saved by earlier versions are erased.
* Shared bans are checked every 15 minutes (was every hour), and soon after someone is refused because of one, so a lifted ban ends sooner.
* New, off by default: a small "Protected by Keel" badge (Overview > Support Keel, or Site tools), below the footer, in a corner or with [keel_badge]. Partner program members can use their partner link; the badge then says "Referral link".
* Plugins screen: links to the docs, support and booking a call.

= 1.2.7 =
* Fixed a crash ("Undefined constant KEEL_SETTINGS_OPTION") when a page was opened while Keel was being updated.
* Opening the hidden login page has its own limit: 3 times within an hour blocks the address (you can change or switch this off). It no longer counts as a wrong password or a file probe, and addresses where someone who can edit the site logged in during the last 30 days are not blocked by it.
* One email a day: warnings, new-login notices to the reports address, administrators added by an administrator and the weekly summary arrive together (Setup > Notifications). Only serious problems come straight away: malware rated critical, changed or unknown WordPress files, PHP in uploads, an administrator that neither an administrator nor your hosting company added, a password login to a hosting company's account, or a stolen session (another address and another browser). Accounts your hosting company adds (you can list them; WP Engine's is recognised on WP Engine) go in the daily email.
* Sites that joined a hub which sends its alerts to the same address: the hub puts all sites in one daily email. If it cannot be reached, the site sends its own.
* Security headers no longer switch off the Payment Request API, which Apple Pay and Google Pay use.
* wp-config.php keeps its file permissions when the page cache is switched on or off.
* Deactivating Keel removes its .htaccess sections from WP-CLI too, and its scheduled tasks on every site of a network.
* The scanner's detection rules are in a plain-text data file. If the file is missing or changed, the scan stops instead of reporting a clean site.
* Design fixes: confirmation boxes show a clear tick, messages are readable in dark mode, scanning the whole hosting account is now a "Full scan" switch (off by default), and Keel's screens fit phones again.
* Malware scan: existing users who were made an administrator are also listed as new for 7 days. Ignoring an administrator is only saved on your site and is never sent to a hub. The Keel team's list of false alarms only applies to files, and never hides a serious finding because a few of its lines match.
* The SEO box shows the title and description your page really uses, including the ones your theme adds.
* Keel Pro: the page check reads each page's final title, description and share image, including what the theme adds. The Edit button in the scan results follows the switch that turns off the code editor.
* Wrong passwords from a known device, a usual network or an address your own people log in from never block anyone; after 10 in 15 minutes the next try waits a few minutes. Shared bans never block your own people.
* Security log: one row per address with the last thing it did. Click it to see everything else.
* Overview boxes and their lines open the right setting.
* The Full scan switch is always shown, and says why when your host does not allow it.
* The Email box shows what really sends your email (also other mail plugins) and is green when nothing failed.
* Security health: a clearer list, and "Fix" helps right there: suggested public names you can edit and save, steps to replace an "admin" account, and one-click switches.
* Double clicks, empty or expired two-factor codes, and codes from an earlier email no longer count as failed logins.
* Security health shows correctly that the code editor is off when wp-config.php sets DISALLOW_FILE_EDIT to false.
* "Hide usernames" also covers author links, comment classes and user sitemaps.
* Fixed a crash when an update could not be installed. Failed or unfinished backups are in the daily email and the weekly summary.
* Keel Pro: the page check lists all pages with the same title or description in a popup.
* Keel Pro: fixed a possible crash after a failed login when trusted devices are off.
* Keel Pro: a request from another device is refused without ending your real session, trusted devices work across a multisite network, and the limits on new devices also apply to super admins.

= 1.2.6 =
* Privacy: when a site has joined a hub, flagged lines from the database and from configuration files are no longer sent, and values that look like passwords, keys or email addresses are masked in the other flagged lines.
* The "Join the Hub" screens say that malware scan results include the flagged lines of code.

= 1.2.5 =
* Keel Pro: social share tags use the full language code that Facebook and LinkedIn expect (ja_JP instead of ja).

= 1.2.4 =
* An account attacked from many addresses is no longer paused, so its owner is never locked out. Instead, the addresses that took part are blocked, and for the block length every new address that gets that account's password wrong is blocked on the first try (a new network in a country the owner logs in from: on the second). The owner's trusted devices and the networks they logged in from keep the normal limit, and the owner gets an email.
* Fewer false "Stolen session" alarms: when the same browser comes back from the same network with a new device cookie (cleared cookies, browser privacy limits), the session follows it instead of ending.

= 1.2.3 =
* Malware scan reads this WordPress folder by default. Tick "Also scan the rest of the hosting account" next to the scan button for one wider scan, or choose it in the settings for scheduled scans.
* Fewer false alarms: images are only flagged when real PHP code is inside them (compressed images can contain "<?=" by chance), a URL in a code comment no longer counts as loading remote code, and files of other WordPress sites in the hosting account are checked against the official WordPress and plugin files first.
* Findings the Keel team confirmed as false alarms are no longer reported (sites joined to the hub download the list twice a day). "Ignore (it is fine)" tells the Keel team, and alerts include the flagged lines.
* Quick setup asks whether to add your IP address to "Always allow" (unticked; only on a fixed connection), so strict settings cannot lock you out.

= 1.2.2 =
* The password check on the "reset password" screen only runs for forms that carry Keel's security token (nonce).
* Code for captcha services that only Keel Pro uses was removed from this plugin.

= 1.2.1 =
* Needs WordPress 6.9 or newer. Lazy loading, HTML minify, hero preload and the page cache now use WordPress' own template output buffer.
* All screens escape their output when it is printed, and every database query passes table and column names through placeholders.
* Admin tools check their nonce and permission in the request that reads the form.
* Folder locations come from WordPress functions or one small helper file.

= 1.2.0 =
* Keel's functions, options and data now use the prefix keel_ (was mp_). Settings, logs, bans and page data of earlier versions are moved over automatically on the first load.
* The threat scan and the leaked-password check are now off until you switch them on.
* Nothing in the plugin is locked: settings for Keel Pro (a separate plugin) are no longer shown here.
* Remote updates from the Keel hub are removed; the hub only receives reports.
* The page cache drop-in is now a fixed file that reads plain JSON settings.
* The security-keys tool no longer keeps a copy of wp-config.php; it checks the new file for errors before writing.
* Styles and scripts of the login page, maintenance page, breadcrumbs, email viewer and file viewer are loaded as files through WordPress.
* Keel's menu sits after Settings in wp-admin.
* Settings saved outside the settings page are checked against their type.

= 1.1.16 =
* New: Malware scan (Monitoring › Malware scan, and the first card on the Overview). Reads every file and the database for backdoors, web shells, hidden code, PHP in uploads or images, hidden iframes, redirects, spam links, card skimmers and crypto miners.
* WordPress core and WordPress.org plugin files are checked against the official checksums, Keel's own files against the checksums it ships with. Changed files show "What changed".
* Scans the whole hosting account by default, the database, scheduled tasks, must-use plugins, drop-ins and administrators.
* Severity and confidence for each finding, the lines that matched, View, Edit (with a syntax check) and Ignore. Live progress, pause and resume, recent scans, "Check one file".
* New: Administrator watch. An administrator added outside WordPress is reported within 5 minutes.
* Fix: saving files from background requests could stop with a PHP error on some hosts.
* Fix: the sidebar box was cut off when many menu groups were open.

= 1.1.8 =
* First release on WordPress.org.

== Upgrade Notice ==

= 1.2.13 =
Backups you can email and check, CDN support, scheduled tasks, update rules, editors for robots.txt and .htaccess, media tools, an email domain check and safer defaults.

= 1.2.12 =
Fixes a false "suspicious file" alert about Keel's own scanner from 1.2.11.

= 1.2.11 =
Passkeys, live traffic, a firewall that learns, Diagnostics and many new checks. Keel no longer bans its own server.

= 1.2.9 =
Privacy for shared bans (from 1.2.8) and an easier "Support Keel" badge, still off by default.

= 1.2.8 =
Privacy: why and where an address was banned is no longer saved on your other sites.

= 1.2.7 =
Fixes a crash while updating and unfair blocks on the login page. One email a day.

= 1.2.6 =
First release on WordPress.org.

= 1.2.1 =
Needs WordPress 6.9. Security and code-quality update.

= 1.2.0 =
New keel_ prefix (your data is moved automatically); threat scan and leaked-password check are now opt-in.

= 1.1.16 =
Adds a malware scan (first on the Overview) and the administrator watch.

= 1.1.8 =
General improvements.
