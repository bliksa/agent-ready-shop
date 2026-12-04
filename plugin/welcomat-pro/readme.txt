=== Welcomat Pro ===
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: welcomat, woocommerce
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add-on for the free Welcomat plugin: let AI agents buy, state your return and shipping terms, and show a verified Agent Ready badge.

== Description ==

Welcomat Pro needs the free [Welcomat](https://wordpress.org/plugins/welcomat/) plugin and WooCommerce. Enter the license key from your purchase on the Welcomat admin page.

* **Agentic checkout** – `POST /wp-json/agent-shop/v1/quote` prices a basket (taxes, shipping options) and `POST …/checkout` creates an unpaid order and returns its payment link for the shopper. Stock and purchase limits are checked; order creation is throttled per client and capped per hour. Both endpoints are listed in the agent manifest and llms.txt.
* **Return policy and shipping details** in every product's JSON-LD (MerchantReturnPolicy, OfferShippingDetails), from the terms you enter. Nothing is stated until you fill them in.
* **Agent Ready certificate and badge** – a public verification page and an embeddable badge that show the score of a live audit of your store, so the badge cannot be faked. The storefront badge is off until you switch it on.
* **CSV export** of the AI-traffic analytics.
* **Automatic updates** of this add-on.

== External services ==

* **Welcomat service** (`https://www.godot.sk/welcomat/`, set by `WELCOMAT_SERVICE_URL`). With the badge switched on, visitors' browsers load the badge image from `badge.php` and it links to `verify.php`; both receive your store's domain only. The updater asks `api.php?action=update&plugin=welcomat-pro` for the latest version twice a day and downloads updates over HTTPS from the same host. Nothing else is sent.

== Changelog ==

= 1.1.0 =
* First release as a separate add-on.
* Agent orders that are never paid are cancelled like WooCommerce's own (after the hold-stock time), or after two days on stores without stock management.
* Checkout limits: 5 orders per hour per client address, 60 per hour for the store.
