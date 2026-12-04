=== Welcomat ===
Contributors: welcomat
Tags: ai, woocommerce, llms.txt, structured data, chatgpt
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Make your WooCommerce store readable for AI shopping agents: llms.txt, a product API, a feed, Product JSON-LD and AI rules in robots.txt.

== Description ==

More and more shoppers ask ChatGPT, Claude, Gemini or Perplexity what to buy. Those assistants do not look at your theme: they read robots.txt, structured data, feeds and APIs. Welcomat gives a WooCommerce store all of those in one plugin, with nothing to configure.

**What it adds to your store**

* **llms.txt** – a short guide for language models: what the store is, where the product data is, your policies.
* **Agent manifest** at `/.well-known/agent-shop.json` – one JSON document that lists the store's machine-readable endpoints.
* **Product API** at `/wp-json/agent-shop/v1/` – read-only products (search, category, price and stock filters), categories, and an OpenAPI description agents can load as a tool.
* **Product feed** at `/agent-shop-feed.xml` – RSS 2.0 in the Google Merchant format, also read by AI shopping crawlers.
* **Product JSON-LD** – Schema.org Product with price or price range, availability, SKU, GTIN, brand, image and rating. Many block themes print none; WooCommerce's own output can be switched off to avoid duplicates.
* **robots.txt** – one group that welcomes the AI agents you list and keeps them out of the admin, cart, checkout and account pages. Optionally block model-training crawlers while still welcoming shopping agents.
* **AI-traffic analytics** – which agents visit, which pages they read, which pages AI assistants send visitors to, what agents searched for and which searches found nothing. Claimed bots are checked against the operators' published IP ranges, so a fake "GPTBot" shows as spoofed. Stored in your database only; ordinary visitors are never recorded.
* **Rate limiting for agents** – limits on the agent API with clear 429 responses (`Retry-After` and `X-RateLimit-*` headers). Crawlers verified against their operators' IP ranges get the full budget; other clients get a smaller one per IP address.

Everything listed here is free and has no limits.

**Welcomat Pro** is a separate add-on for stores that want agents to buy, not only read: an agentic checkout API, return policy and shipping details in the JSON-LD, the Agent Ready certificate and badge, and a CSV export of the AI traffic. You do not need it for anything above.

**Check what agents see.** The free audit at [godot.sk/welcomat](https://www.godot.sk/welcomat/) scores any store from the outside, with or without this plugin.

== Installation ==

1. Install from Plugins → Add New, or upload the `welcomat` folder to `/wp-content/plugins/`.
2. Activate it.
3. Use any permalink setting except "Plain" (Settings → Permalinks), so `/llms.txt` and `/.well-known/agent-shop.json` resolve.
4. Open **Welcomat** in the admin menu: the health checks show that every endpoint answers.

== Frequently Asked Questions ==

= Does it need an account, or send my data anywhere? =

No. There is no account and no data leaves your site. The only outbound requests are listed under "External services".

= Does it work without WooCommerce? =

llms.txt, the manifest and the robots.txt rules work on any WordPress site; the product API, feed and JSON-LD need WooCommerce.

= I have a robots.txt file in my web root. =

Then WordPress does not generate robots.txt and the plugin cannot add its rules. The admin page tells you; copy the Welcomat group from a site without the file, or delete the file.

= Will it duplicate the Product schema of my SEO plugin? =

If Yoast SEO or Rank Math already print Product schema, the admin page warns you. Switch off Welcomat's JSON-LD or the other plugin's product schema.

= Does blocking training crawlers hide my store from ChatGPT? =

No. Training crawlers (GPTBot, ClaudeBot, Google-Extended, CCBot…) collect data for model training. Shopping and search agents (OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot…) stay allowed.

== Screenshots ==

1. The dashboard: setup checklist and AI traffic – agents, pages they read, what they searched for.
2. Health checks and the store's machine-readable endpoints.
3. Settings.

== External services ==

* **AI operators' IP-range lists** – to tell a real AI crawler from one that only claims its name, the plugin downloads the IP-range files the operators publish (openai.com, perplexity.ai, developers.google.com and bing.com; the list is in `includes/class-welcomat-bot-verify.php`) and caches each for a day. It happens only when a request claiming to be that bot arrives, and only while analytics or rate limiting are on. Nothing about your store or its visitors is sent. Each operator's own terms and privacy policy apply: [OpenAI](https://openai.com/policies/privacy-policy/), [Perplexity](https://www.perplexity.ai/hub/legal/privacy-policy), [Google](https://policies.google.com/privacy), [Microsoft](https://privacy.microsoft.com/privacystatement).

Switch off both analytics and rate limiting in the settings and these requests stop.

== Changelog ==

= 1.1.0 =
* Everything in the plugin is free and unlimited; paid features moved to the separate Welcomat Pro add-on.
* robots.txt: one group for AI agents that also keeps them out of the admin, cart, checkout and account pages.
* JSON-LD: price ranges for variable products, brand, no empty SKU; safe against `</script>` in product names.
* The agent manifest link no longer uses `rel="manifest"` (reserved for web app manifests).
* Admin notices only on the plugin list and Welcomat's page.
* The manifest publishes a contact e-mail only when one is entered in the settings (it used to publish the admin e-mail).
* Product API: hidden and password-protected products are left out; ordering by price, popularity and rating works; unknown query parameters no longer create cache entries.
* XML feed: valid with HTML entities such as `&nbsp;` in descriptions, and cached for the feed-cache time.
* Rate limiting: the full budget goes only to verified crawlers and logged-in users; other clients share one budget per IP address.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
All features are free and unlimited. Checkout, certificate and CSV export moved to the Welcomat Pro add-on.
