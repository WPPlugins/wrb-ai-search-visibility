=== WRB AI Search Visibility ===
Contributors: writerankbuild
Tags: ai seo, llms.txt, ai crawler, aeo, woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.14
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Get seen and cited by AI — auto llms.txt, clean markdown for crawlers, and a live dashboard of which AI engines crawl your site.

== Description ==

More and more people find things through ChatGPT, Perplexity, Google's AI answers, Claude and Grok instead of a classic search — but most sites hand those engines messy HTML, so the AI gets facts wrong or skips you. AI Search Visibility makes your site easy for AI to read, lets you welcome the engines you want, and shows you which ones are actually crawling you.

No setup. No AI cost. Works on any WordPress site, with extra power for WooCommerce stores.

**What it does (free, forever):**

* **llms.txt catalog** — publishes a clean, AI-friendly index of your site at `yoursite.com/llms.txt`, kept up to date automatically. On WooCommerce it includes each product with its live price and stock.
* **Clean markdown versions** — serves a plain, clutter-free version of any page or product so AI crawlers read the facts, not your theme, menus and scripts.
* **Welcome 30+ AI crawlers** — one setting adds explicit robots.txt rules for the AI engines people actually get cited by: OpenAI (ChatGPT), Anthropic (Claude), Perplexity, Google (Gemini), Grok, Microsoft Copilot, Meta AI, Apple, Amazon, Mistral, You.com, DuckDuckGo, Brave, Cohere, Kimi and more.
* **AI crawler dashboard** — see which AI engines crawl your site, how often, and the trend over time, so you can tell whether AI is actually reading you.
* **Verified crawlers** — each visit is checked against the AI company's official IP list, so spoofed bots pretending to be GPTBot or ClaudeBot don't count.

**Especially for WooCommerce:** your product price, stock, variations and customer ratings are fed to AI engines in both the catalog and the clean markdown — the details that win accurate product citations.

A separate Pro version (sold on writerankbuild.com) adds AI-optimized product and category descriptions, monitoring of what AI engines say about your products, CDN crawler analytics, and one-click fixes. The free plugin above always stays free.

**An honest note on llms.txt:** today the biggest AI engines don't all read llms.txt yet — and this plugin will even show you that in your own dashboard. We include it anyway because it costs nothing, can't hurt, and is simply one more machine-readable description of your site, ready for the day adoption grows. The goal is to take every avenue to be seen and cited.

== External services ==

This plugin relies on the following external services. Each is described below so you know exactly what is sent, when, and why.

1. Crawler verification (no external service; no network request). To confirm that a visiting crawler claiming to be GPTBot, ChatGPT, or ClaudeBot is genuinely from that company and not a spoof, the plugin checks the visitor's IP against each vendor's official published crawler IP ranges. Those ranges are BUNDLED WITH THE PLUGIN and refreshed on each release — the plugin does NOT contact OpenAI, Anthropic, or any third party to do this, and nothing about your site, pages, server, or visitors is ever sent anywhere. The bundled ranges are built at release time from each vendor's public lists, shown here for reference only:

* OpenAI: `https://openai.com/gptbot.json`, `https://openai.com/searchbot.json`, `https://openai.com/chatgpt-user.json`
* Anthropic: `https://claude.com/crawling/bots.json`

2. Write Rank Build anonymous AI-crawler study (opt-in; OFF by default). Nothing is sent unless you turn this on in the plugin's settings. When enabled, the plugin sends anonymous aggregate numbers to Write Rank Build at `https://writerankbuild.com/wp-json/wrb/v1/aisfw/collect`: a random site ID, the plugin version, whether WooCommerce is active, a rough product-count range, and which AI bots crawled you (including whether they fetched llms.txt). It never sends your domain, URLs, page content, or any personal or customer data. You can turn it off again at any time.
Write Rank Build terms: https://writerankbuild.com/terms/ — Write Rank Build privacy policy: https://writerankbuild.com/privacy-policy/

== Installation ==

1. Upload the plugin to the `/wp-content/plugins/` directory, or install it from the Plugins screen.
2. Activate it.
3. Go to **AI Search** in your admin menu. It works immediately — visit `yoursite.com/llms.txt` to see your catalog.

== Frequently Asked Questions ==

= Does this cost money to run or use AI credits? =

No. The free version uses only your own site's content and plain generation — no external AI calls, so there is nothing to pay for.

= Will this replace my SEO plugin? =

No. It works alongside Yoast, Rank Math, All in One SEO or no SEO plugin at all. It focuses only on making your site readable by AI engines.

= Where is the llms.txt file? =

At the root of your site: `yoursite.com/llms.txt`. If it does not load right after activating, go to Settings > Permalinks and click Save once to refresh your site's URL rules.

= Does this plugin connect to any external services? =

One, and it is opt-in and OFF by default: the Write Rank Build anonymous study, which sends anonymous aggregate numbers only after you turn it on. Crawler verification uses IP ranges bundled with the plugin, so it makes no outbound request at all. Full details and links to the provider's terms of service and privacy policy are in the "External services" section above.

== Screenshots ==

1. The live AI crawler dashboard — see which AI engines crawl your site, how often, and how many visits are verified against each AI company's official IP list.
2. A clean, AI-ready llms.txt catalog, generated and kept up to date automatically — with live product price and stock on WooCommerce.
3. Your AI-ready checklist and simple on/off settings: publish llms.txt, serve clean markdown, welcome AI crawlers, and count verified crawlers only.

== Changelog ==

= 1.6.14 =
* Security: the llms.txt catalog now excludes password-protected posts and pages, so their titles and excerpts are never listed.

= 1.6.13 =
* Privacy: the opt-in study request now uses a neutral user agent, so the request no longer carries the site URL. Nothing site-identifying is sent, as promised.
* Security: the clean markdown view now refuses password-protected and non-published posts, so protected content is never exposed through the markdown endpoint.
* Change: AI-crawler robots.txt rules are now off by default ("leave robots.txt alone"). Activation no longer changes an existing robots.txt; choose to welcome or block AI crawlers in the plugin's settings.

= 1.6.12 =
* Privacy: crawler verification no longer makes any outbound request. The official OpenAI and Anthropic IP ranges now ship bundled with the plugin and are refreshed on each release, so no data about your site is sent anywhere to verify crawlers, and there is no daily background fetch. Any scheduled fetch left by an earlier version is removed automatically on update.

= 1.6.11 =
* Privacy: the anonymous study is now strictly opt-in and off by default in all builds, with no automatic reporting on activation.
* Security: AI-crawler verification now uses the real connection IP only, so forwarded headers can no longer be used to spoof a verified crawler.
* Docs: added a dedicated "External services" section with terms-of-service and privacy-policy links for each service.

= 1.6.10 =
* Improved: user-triggered assistant fetches (Claude-User, ChatGPT-User, etc.) of llms.txt are no longer counted as autonomous crawls, keeping the dashboard and study accurate.

= 1.6.9 =
* Improved: shortened the Plugins-screen description, and third-party admin notices (for example from SEO plugins) now sit above the dashboard header instead of inside it.

= 1.6.8 =
* Housekeeping: updated the "tested up to" WordPress version, tidied the readme structure, and added code-standard annotations. No functional changes.

= 1.6.7 =
* New: an optional "enjoying the plugin?" prompt appears on the dashboard after about a week, with a one-click link to leave a review. Dismiss it any time and it won't come back.
* Improved: when the anonymous study is enabled, reports now refresh every few hours instead of once a day, so the public study reflects new crawls sooner.
* Added: clean uninstall — deleting the plugin now removes all of its options, cached data and scheduled tasks, leaving nothing behind.

= 1.6.6 =
* Improved: the llms.txt, llms-full.txt and clean-markdown endpoints are now kept out of full-page cache (SiteGround, WP Rocket, W3TC, LiteSpeed), and AI-bot requests are flagged uncacheable, so AI crawls are counted at the origin instead of being hidden behind the cache.

= 1.6.5 =
* Fix: the llms.txt and llms-full.txt catalog now decodes HTML entities (so titles read "Vaping While Pregnant – Is It Safe?" not "&#8211;") and strips page-builder scaffolding and shortcodes, so leftover tokens like "{{ content }}" no longer leak into AI-facing text.
* Improved: catalog descriptions now prefer your SEO plugin's meta description (Rank Math, Yoast, All in One SEO, SEOPress) before falling back to the excerpt or content, and the home page and blog index (navigation shells, not content) are skipped.
* Improved: the "another llms.txt exists" notice now appears only when a competing llms.txt is actually being served — not merely because another SEO plugin is installed — and explains that a cached copy can linger after you turn it off (clear your page/CDN cache, then re-check). The re-check now bypasses caches.

= 1.6.4 =
* Fix: tooltips no longer get cut off and now sit in the same spot on every stat tile; the info icon always renders as a circle.
* Improved: the dashboard is no longer store-specific. The catalog tile and AI-ready checklist now cover pages, posts and products, and "Site description" replaces "Store description" (product-only options appear only when WooCommerce is active).
* New: detects when another SEO plugin (Rank Math, Yoast, All in One SEO, SEOPress) may also be publishing an llms.txt and advises keeping a single source.
* Changed: shortened the plugin's display name to "AI Search Visibility" (keywords moved to tags and description), and the first study report now sends ~15 minutes after opt-in, then daily.

= 1.6.1 =
* Improved: when the anonymous study is enabled, the first report is sent about 15 minutes after opt-in and then daily (previously weekly), so dashboards and the study refresh faster.

= 1.6.0 =
* Improved: products, pages and posts are now all included in the catalog automatically — no checkboxes to tick. Anything set to "noindex" (hidden from search via Yoast, Rank Math or SEOPress), plus cart/checkout/account pages, is left out for you.

= 1.5.0 =
* New: verified AI crawlers. Each crawl is checked against the AI company's official published IP ranges (OpenAI and Anthropic today, more to come), so spoofed bots pretending to be GPTBot or ClaudeBot no longer count. The dashboard shows how many visits are verified.
* Improved: the visits number is now labeled "measured at your origin" — pages served from a CDN cache are not counted there (CDN analytics are planned for Pro).

= 1.4.0 =
* New: separate dashboard cards for AI engines welcomed and AI crawlers welcomed.
* New: optional, opt-in anonymous study. If you choose to join, the plugin shares anonymous numbers only (a random ID, plugin version, WooCommerce yes/no, a product-count range, and which AI bots crawled you including whether they fetched llms.txt) to help measure how AI really uses llms.txt. Off by default; no domain, URLs, content or customer data is ever sent.

= 1.3.0 =
* New: expanded AI crawler list — now welcomes 31 crawlers across the AI engines people want to be cited by (ChatGPT, Claude, Perplexity, Google Gemini, Grok, Copilot, Meta AI, Apple, Amazon, Mistral, You.com, DuckDuckGo, Brave, Cohere, Kimi, Liner and more).
* New: live-feeling dashboard — animated counters, a "visits today (live)" tile that refreshes on its own, a visits-over-time chart that animates in, and a donut chart showing your share of crawls by engine with percentages.

= 1.2.0 =
* New: redesigned dashboard with a visits-over-time chart, per-engine breakdown, stat tiles and a setup checklist — plain-language tooltips throughout.
* Improved: adaptive crawler logging. On stores with a persistent object cache, hits are counted in cache and saved to the database every few minutes instead of on every request, so high traffic never strains the database. A daily cap prevents runaway growth.

= 1.1.0 =
* New: AI crawler analytics — see which AI engines (ChatGPT, Claude, Perplexity, Google AI and more) crawled your store, and how often, over the last 30 days.
* New: variable products now show price ranges and their options (size, color, etc.) in the catalog and markdown views.
* New: customer ratings and recent review snippets are included for AI engines to quote.
* New: an expanded /llms-full.txt catalog alongside /llms.txt.
* New: detects when another plugin or a static file is already serving llms.txt and explains your options.

= 1.0.0 =
* Initial release: llms.txt catalog with product price/stock, clean markdown endpoints, AI crawler controls, and an AI-ready status dashboard.

== Upgrade Notice ==

= 1.6.0 =
Catalog now includes products, pages and posts automatically and skips noindex content — no setup.

= 1.5.0 =
Adds verified AI crawlers (checked against official IP ranges) and honest origin-measured labeling.

= 1.4.0 =
Separate engine/crawler cards and an optional, opt-in anonymous AI-crawler study (off by default).

= 1.3.0 =
Welcomes many more AI engines, plus a live, animated dashboard with charts and percentages.

= 1.2.0 =
New advanced dashboard with charts and tooltips, plus performance-safe crawler logging for large stores.

= 1.1.0 =
Adds AI crawler analytics, product variations and reviews in the catalog, and existing-llms.txt detection.

= 1.0.0 =
First release.
