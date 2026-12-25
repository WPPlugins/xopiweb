=== Xopiweb – Visibilité IA et SEO ===
Contributors: xopiweb
Tags: seo, ai, llms.txt, schema, geo
Requires at least: 5.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Apply the corrections selected in Xopiweb to help Google and AI assistants (ChatGPT, Claude, Gemini, and Perplexity) understand your website.

== Description ==

Xopiweb helps improve how search engines and AI assistants discover and understand your website. It analyzes your website and lets you review and apply selected changes, including:

* Search engine and AI crawler access rules in robots.txt.
* An llms.txt file describing your website for AI systems.
* Your homepage title and meta description.
* Your canonical URL and Open Graph metadata.
* Structured data describing your business.

You choose and review each change in Xopiweb before applying it. The plugin then makes the selected changes available in the HTML and other responses served by your WordPress site.

* Changes are served by your website, so crawlers that do not execute JavaScript can read them.
* The plugin does not send your website content or visitor data to Xopiweb. It retrieves the configuration you have approved.
* The plugin is designed to work with Yoast SEO, Rank Math, All in One SEO, and SEOPress. Homepage title and description changes are handled through their supported filters.
* Deactivating the plugin stops it from applying these changes.

== External services ==

This plugin connects to the Xopiweb service (https://xopiweb.com) to retrieve the configuration you have approved for your website.

* What is requested: https://xopiweb.com/api/correction?site=<site key>, every five minutes and when Xopiweb asks for an immediate refresh.
* What is sent: only the site key. The site key is a public identifier of your website, not a password: it only allows reading the configuration your website already displays to its visitors.
* What is never sent: your website content, your visitors' data, or any personal data.

Xopiweb terms of service: https://xopiweb.com/conditions
Xopiweb privacy policy: https://xopiweb.com/confidentialite

== Installation ==

1. Install and activate the plugin.
2. In Xopiweb, open "Live correction" and copy your site key.
3. In WordPress, go to Settings > Xopiweb, paste the key and save.

== Frequently Asked Questions ==

= Is the site key a secret? =

No. The site key is a public identifier. It is added to your pages in a meta tag so that Xopiweb can confirm the plugin is installed. It cannot be used to change anything on your website or in your Xopiweb account.

= What does the REST endpoint do? =

The endpoint /wp-json/xopiweb/v1/rafraichir lets Xopiweb ask the plugin to read the approved configuration again right away. It accepts no data, runs at most once every ten seconds, and only re-reads the configuration from xopiweb.com.

= What happens if I deactivate the plugin? =

All changes stop being applied immediately. Uninstalling the plugin also deletes its settings.

== Screenshots ==

1. The llms.txt file served by your site, written from your own pages.

== Changelog ==

= 1.0.0 =
* First release.
