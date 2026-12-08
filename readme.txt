=== Näkyvyysvahti ===
Contributors: nakyvyysvahti
Tags: llms.txt, schema, robots.txt, ai, seo
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects a WordPress site to the Näkyvyysvahti AI visibility service, and adds AI-readable company data, FAQ markup and meta descriptions.

== Description ==

Näkyvyysvahti is the WordPress side of the [Näkyvyysvahti](https://nakyvyysvahti.fi) service, a Finnish service that checks every week how well AI search engines such as ChatGPT and Perplexity can read a small business website. The service suggests fixes and new page text. The site owner turns the fixes on, and approves each new text before it is published. This plugin is the part that puts the fixes on the site, so the owner never has to edit theme files, server files or paste code. Approved page text is saved with WordPress's own REST API, not through this plugin.

The plugin also works on its own, without any account. It adds the things AI search engines look for that WordPress does not provide out of the box:

* **FAQ markup (schema.org FAQPage)** on the page you pick as your FAQ page. The markup is built from the page text: each heading that ends with a question mark is a question, and the text under it is the answer. It follows your edits, and it is added only when the page has no FAQPage markup yet.
* **Meta description** on your front page. It is added only when your theme or an SEO plugin does not already add one, so the page never has two. A description from your theme that is shorter than 50 characters is replaced; an SEO plugin's description is never touched.
* **Company markup (schema.org JSON-LD)** in the head of your front page.
* **AI crawler rules** in the robots.txt that WordPress generates. The rules allow GPTBot, OAI-SearchBot, ChatGPT-User, PerplexityBot, Perplexity-User, ClaudeBot, Claude-SearchBot, Claude-User and Google-Extended. Off until you turn it on.
* **llms.txt** at the root of your site: a plain-text summary of your company, services and contact details, written by you or by the service. The plugin does not build it from your posts.

With the Näkyvyysvahti service, the plugin also applies these, each only after you approve it in the service:

* **Page titles and descriptions** for other pages. They are not used when an SEO plugin such as Yoast or Rank Math is active.
* **Contact details** at the bottom of every page. You can remove them on the settings page.
* **Site settings**, one at a time: switching plain permalinks to Post name (kept only if your pages still open, otherwise restored at once), adding the AI crawler rules to a robots.txt file on your server (the old content is kept and restored on undo or when the plugin is deleted), and allowing Googlebot and Bingbot. Each change can be undone in the service.

When the settings change, the page cache of common caching plugins (LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, SiteGround, Breeze) is emptied, so the new markup shows at once.

Everything in the first list can be set by hand under Settings → Näkyvyysvahti.

== External services ==

This plugin can be used together with the Näkyvyysvahti service (https://nakyvyysvahti.fi), run by the plugin author. Using the service is optional. Its first test is free; writing the settings for you and the weekly check need a paid subscription.

The plugin never sends data to the service or to any other outside server. The connection works the other way round: you approve the service in your own WordPress admin with an application password, and the service then sends the settings to this plugin's REST endpoints on your site. The data the service sends is what the plugin stores: the llms.txt text, the company markup, the front page description, the FAQ page choice, the page titles and descriptions, the contact details, the crawler setting and the site settings you approved. The service also reads the plugin's status from the same endpoint (plugin version, which settings are in use, whether an SEO plugin is active, whether the site uses plain permalinks and whether a robots.txt file exists). With the same application password the service reads your published pages through the WordPress REST API, and creates or changes a page only after you approve the text in the service. You can end the connection at any time by revoking the application password under Users → Profile.

The only request the plugin makes itself goes to your own site: after switching to Post name permalinks it opens one of your pages to check that it still works.

* Service terms: https://nakyvyysvahti.fi/kayttoehdot
* Privacy policy: https://nakyvyysvahti.fi/tietosuoja

The service and its website are in Finnish.

= REST endpoint =

`/wp-json/nakyvyysvahti/v1/asetukset` accepts GET, POST and DELETE, and `/wp-json/nakyvyysvahti/v1/korjaa` accepts POST, from users with the `manage_options` capability. Nobody else can read or change the settings.

== Installation ==

1. Install the plugin and activate it.
2. Open Settings → Näkyvyysvahti.
3. Write your llms.txt, paste your company markup, write the front page description, pick your FAQ page and tick the AI crawler box. Save.

If you use the Näkyvyysvahti service, skip step 3: run the test at nakyvyysvahti.fi and follow the steps there.

Your site must use a permalink structure other than Plain. With plain permalinks WordPress does not serve /llms.txt or /robots.txt.

== Frequently Asked Questions ==

= Do I need a Näkyvyysvahti account? =

No. Everything in the plugin works from the settings page.

= Does the plugin send data anywhere? =

No. The only request it makes goes to your own site, to check that your pages still open after the permalink setting is changed.

= I already have a robots.txt file on the server. Does the crawler setting work? =

No. WordPress only generates robots.txt when there is no real file. Add the rules to your file by hand, or remove the file.

= I use Yoast SEO, Rank Math or another SEO plugin. Will my front page get two meta descriptions? =

No. The plugin checks the head of the front page first. If a meta description is already there, it adds nothing. The only exception is a description from your theme that is shorter than 50 characters: it is replaced with the plugin's description. With an SEO plugin active, nothing is replaced.

= Another plugin already adds an llms.txt. Which one wins? =

If this plugin's llms.txt field has text, this plugin answers /llms.txt. Leave the field empty to let the other plugin handle it.

= What happens when I delete the plugin? =

The settings are deleted, and the llms.txt, the markup, the meta description, the contact details and the crawler rules disappear from your site. Your pages and their text stay as they are.

== Changelog ==

= 0.7.0 =
* Fixes the site owner approves in the Näkyvyysvahti service: pretty permalinks, AI crawler rules in a robots.txt file on the server, and allowing Googlebot and Bingbot. Each is checked and can be undone.

= 0.6.1 =
* AI crawler rules also allow Claude-SearchBot, Claude-User and Perplexity-User.
* The page cache of common caching plugins is emptied when the settings change.
* The status tells whether a robots.txt file on the server hides the crawler rules.

= 0.6.0 =
* Contact details at the bottom of every page, after you approve them in the Näkyvyysvahti service.
* A front page meta description shorter than 50 characters from the theme is replaced with the plugin's description.

= 0.5.0 =
* Page-specific titles and meta descriptions, set by the Näkyvyysvahti service. Skipped when an SEO plugin is active.

= 0.4.0 =
* FAQ markup (FAQPage) for the page you pick as your FAQ page.

= 0.3.0 =
* Front page meta description. Added only when the page has none.

= 0.2.1 =
* Plugin header and readme tidied for the WordPress.org directory.

= 0.2.0 =
* Settings page under Settings → Näkyvyysvahti.
* Plugin texts in English and ready for translation.

= 0.1.1 =
* Reports whether the site uses plain permalinks.

= 0.1.0 =
* First version.
