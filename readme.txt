=== Conflict Finder ===
Contributors: ankitmaru
Tags: conflict, troubleshooting, debug, plugin conflict, white screen
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find which plugin broke your site in about a minute. Plugins are switched off for you only, so visitors never see a thing.

== Description ==

Something broke after an update. A page shows "There has been a critical error", a button stopped working, or "Add to cart" vanished. The usual advice: deactivate every plugin, then turn them back on one by one. On a live site that means visitors see a broken shop while you test, and with 30 plugins it takes an hour.

Conflict Finder does the testing for you. Tell it what is broken and which page shows it. It switches plugins off in halves, for your login only, runs the check after each round, and names the plugin (or the pair of plugins) that causes the problem. With 30 plugins that takes about 8 rounds.

Visitors, customers and other admins see the normal site the whole time. Your plugin settings are never touched.

This plugin is made by ApplyFilters.

= What it can check =

* **The page shows an error or a blank screen**: fatal errors, "There has been a critical error", server errors.
* **A JavaScript error on the page**: for example a button that does nothing, or a block editor that won't load.
* **Something is missing**: text that should be on the page, such as "Add to cart".
* **Unwanted text appears**: such as "Warning:" or "Deprecated:".
* **You look yourself**: for layout problems no check can see. You answer one yes-or-no question each round.

The checks work on any page of the site, including dashboard pages.

= What the result tells you =

* The plugin that causes the problem, or the two or three plugins that clash only when they are on together.
* Whether your theme is the cause.
* When it is not a plugin at all, so you can stop looking at plugins.
* The error it saw: the PHP error with the file and line, or the JavaScript error.
* Links to the plugin's support forum and changelog, a "Deactivate for everyone" button, and a report you can paste into a support forum.

= Safe on a live site =

* Plugins are switched off for the admin running the search only. The test runs in a signed session tied to your login: copying the cookie to another browser does nothing.
* Your list of active plugins is never written during a search.
* Scheduled tasks (WP-Cron) don't run during your test rounds, so nothing runs with half your plugins off.
* Test pages are never stored in a page cache.
* A session ends on its own after one hour, when you log out, or with the Exit button in the toolbar.
* If a plugin breaks your dashboard, the rescue link (shown on the Conflict Finder screen, bookmark it) switches every plugin off for you only, so you can get in and run a search.
* Add-ons keep the plugin they need: a WooCommerce add-on is always tested with WooCommerce on.

Conflict Finder is inspired by the troubleshooting mode of the Health Check & Troubleshooting plugin, and adds the automatic search on top.

== Installation ==

1. Install and activate the plugin from **Plugins → Add New**.
2. Go to **Tools → Conflict Finder**.
3. Bookmark the rescue link, then pick what is broken and start the search.

On activation the plugin copies a small loader file into `wp-content/mu-plugins`, the only way to switch plugins off before they load. If that folder can't be written, the Conflict Finder screen shows how to copy the file by hand. The loader is removed when you deactivate the plugin.

== Frequently Asked Questions ==

= Will my visitors see the site with plugins switched off? =

No. Plugins are switched off only for the admin running the search, in their own browser. Everyone else sees the normal site.

= Does it change my plugin settings? =

No. The list of active plugins in the database is never written during a search. The only change Conflict Finder can make is when you click "Deactivate for everyone" on the result, and it asks first.

= My dashboard shows a critical error. Can I still use it? =

Yes, if you bookmarked the rescue link before. Open it while logged in: every plugin is switched off for you only, the dashboard works, and you can start a search. Each link works once; a new one appears on the Conflict Finder screen.

= It says the page came from a cache. =

Your page cache or CDN served a stored copy, so the test round could not be checked. Clear the cache, or set it not to cache pages for logged-in users, and start again.

= It says the problem comes and goes. =

Each automatic check runs twice per round. When the two results differ, Conflict Finder stops rather than name the wrong plugin. Try a check that fails every time, or choose "I look at the page myself".

= Does it work on multisite? =

Yes. On multisite it needs a network admin, and network-activated plugins are tested too.

= Does it send any data anywhere? =

No. The checks run in your browser against your own site. Nothing is sent to ApplyFilters or anyone else.

== Screenshots ==

1. Pick what is broken and the page that shows it.
2. The search, round by round.
3. The result: the plugin, the error it caused, and what to do next.
4. The rescue link, for when the dashboard itself is broken.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
