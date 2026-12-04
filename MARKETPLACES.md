# Marketplaces: how Welcomat is published and sold

Freemium: the free plugins go where shop owners search for plugins; Pro is a separate add-on sold
from the Welcomat site. Nothing in a free package is locked or limited (WordPress.org forbids
"trialware"), so Pro has to add features of its own.

| Package | Built to | Goes to | Price |
|---|---|---|---|
| `plugin/welcomat` | `release/wordpress/welcomat.<v>.zip` | WordPress.org plugin directory (shown in every WordPress admin under Plugins → Add New) | free |
| `plugin/welcomat-pro` | `release/pro/welcomat-pro.<v>.zip` | the Welcomat site; updates itself from `api.php?action=update&plugin=welcomat-pro` | paid licence |
| `plugin/prestashop/welcomat` | `release/prestashop/welcomat.zip` | PrestaShop Addons marketplace | free |

```bash
node scripts/build-release.mjs   # all three zips + the WordPress.org assets
node test/php-lint.mjs           # syntax of every PHP file in plugin/
```

## What is free and what is Pro

**Free (WooCommerce and PrestaShop):** llms.txt, the agent manifest, the product API with search
and OpenAPI, the XML product feed, Product JSON-LD, the AI-agent group in robots.txt (optionally
blocking training crawlers), AI-traffic analytics with searches and searches without results,
rate limiting for agents (WooCommerce). No limits on products, agents or feed size.

**Pro (WooCommerce only, needs the free plugin):** agentic checkout (`/quote`, `/checkout`),
return policy and shipping details in the JSON-LD (from the merchant's own settings), the Agent
Ready certificate and badge, the CSV export, automatic updates of Pro.

## 1. WordPress.org (free plugin)

Checked: the official **Plugin Check** (`wp plugin check welcomat`, WordPress 7.1.5, WooCommerce
11.3.1) reports no errors and no warnings. What the review team usually asks about is already
done: unique prefix (`welcomat` / `Welcomat_` / `WELCOMAT_`), text domain = slug, no updater,
no credit links on the public site, external requests listed under "External services" in
`readme.txt`, admin notices only on the plugin's own screens, input sanitized and output escaped.

What the owner does:

1. **Create a WordPress.org account** (wordpress.org/support/register.php). Put its username in
   `Contributors:` in `plugin/welcomat/readme.txt` (it says `welcomat` now) and rebuild.
2. **Submit** `release/wordpress/welcomat.<v>.zip` at <https://wordpress.org/plugins/developers/add/>.
   The plugin name "Welcomat" gives the slug `welcomat`, which matches the folder and text domain;
   the slug was free on 2026-12-03.
3. **Answer the review e-mail.** Reviewers reply from plugins@wordpress.org; fix what they ask in
   `plugin/welcomat`, rebuild and upload the new zip on the same page.
4. **After approval, publish through SVN** (the e-mail gives the URL):

   ```bash
   svn co https://plugins.svn.wordpress.org/welcomat welcomat-svn
   ```

   ```bash
   cp -r plugin/welcomat/* welcomat-svn/trunk/ && cp release/wordpress/assets/* welcomat-svn/assets/
   ```

   ```bash
   cd welcomat-svn && svn add --force trunk assets && svn cp trunk tags/1.1.0 && svn ci -m "Welcomat 1.1.0" --username YOUR_WPORG_USER
   ```

   Every later release: raise `Version` in `welcomat.php`, `WELCOMAT_VERSION`, `Stable tag` and the
   changelog in `readme.txt`, copy to `trunk/`, `svn cp trunk tags/<v>`, commit.

Assets in `wporg-assets/` (copied to `release/wordpress/assets/`): `icon-128x128.png`,
`icon-256x256.png`, `banner-772x250.png`, `banner-1544x500.png` (from `node scripts/make-assets.mjs`),
and `screenshot-1..3.png`, taken from the plugin's admin page in a WooCommerce test store. Their
order matches `== Screenshots ==` in `readme.txt`.

## 2. Welcomat Pro (paid add-on)

Licences are Ed25519-signed keys checked offline by the plugin; Pro ships only the public key
(`Welcomat_Pro_License::PUBLIC_KEY`). The key pair was made in 2026-12; **the private key is not in
this repository** and was handed to the owner separately. Keep it in a password manager: whoever has
it can issue licences, and without it no new key validates.

Issue a key by hand (bound to the customer's shop domain, one year):

```bash
ARS_LICENSE_SK="<private key>" php scripts/generate-license.php --plan=pro --features='*' --expires=+1year --domain=customer-shop.sk
```

Feature codes, if a cheaper plan should get fewer of them: `ck` checkout, `sx` return and shipping
terms, `cb` certificate and badge, `an` CSV export, `au` updates; `*` is all.

**Taking payments.** Until a payment provider is connected, sell by invoice and send the key by
e-mail. To sell online, open an account with a merchant of record that handles EU VAT and invoices
for digital goods (Paddle, Lemon Squeezy or Freemius), create the product "Welcomat Pro" at €149 per
store per year (the price on the site), and either issue keys by hand from its sale notifications or
add a webhook that calls the generator. The purchase box on the site (`src/BuyPro.tsx`) says "not on
sale yet" in the static build until then.

The Pro zip is public at `…/welcomat/welcomat-pro.zip` (the updater downloads it from there). That is
normal for GPL software: it does nothing without a key.

## 3. PrestaShop Addons (free module)

Checked: installs on PrestaShop 9.0, the configuration page works (save, robots.txt regeneration,
CSV export), every endpoint answers, the audit scores the demo shop 22 without and 100 with it.
Prepared for the Addons validator: the standard AFL-3.0 notice at the top of every PHP file,
`LICENSE.txt`, an `index.php` guard in every folder, the `_PS_VERSION_` check in every class, no
`config.xml` in the package, zip named `welcomat.zip` holding the `welcomat/` folder.

What the owner does:

1. **Create a seller account** at <https://addons.prestashop.com> (company details, tax number and
   bank account are asked for, also for free modules).
2. **Submit** `release/prestashop/welcomat.zip` as a new free module, category SEO or "Traffic &
   Marketplaces". Listing text: take it from `plugin/prestashop/welcomat/README.md`. Screenshot:
   `marketplace-assets/prestashop/screenshot-1.png`. The module's documentation is its `README.md`.
3. Addons runs its validator and a manual review, then gives the module a **module key**. Add it to
   the constructor in `plugin/prestashop/welcomat/welcomat.php` as `$this->module_key = '…';`,
   rebuild and upload that version.

## 4. Later

- **WooCommerce.com Marketplace** (sells Pro to WooCommerce users; the vendor gets 70 %). It takes
  extensions through an application and a technical review and uses its own licensing and update
  system, so Pro's licence and updater would be swapped for theirs in that build.
- **Shoptet** is a hosted platform: plugins cannot be installed. A Welcomat for Shoptet would be a
  Shoptet add-on through their partner programme, built on their API.
