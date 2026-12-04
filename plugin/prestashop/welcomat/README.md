# Welcomat for PrestaShop

The welcome mat for AI shopping agents. Welcomat makes a PrestaShop store readable and searchable for
ChatGPT, Claude, Perplexity and other AI shopping agents, and shows you what they do in your shop.

PrestaShop 1.7.8 – 9.x, PHP 7.2 or newer. Free. Licence: Academic Free License 3.0 (AFL-3.0).

## What it adds

| Address | What it is |
|---|---|
| `/llms.txt` | A Markdown guide for language models: what the shop is, its categories and policies, and where the data is. |
| `/.well-known/agent-shop.json` | The agent manifest: capabilities and the index of endpoints. |
| `/agent-shop/v1/products` | JSON product API: `search`, `category` (id or slug), `in_stock`, `min_price`, `max_price`, `per_page` (≤ 50), `page`, `orderby` (`date`, `price`, `title`), `order`. |
| `/agent-shop/v1/products/{id}` | One product with its full description. |
| `/agent-shop/v1/categories` | Categories with product counts. |
| `/agent-shop/v1/openapi.json` | OpenAPI 3.1 description of the API. |
| `/agent-shop-feed.xml` | Google-style RSS product feed (up to 500 products by default; built at most every 15 minutes). |
| `robots.txt` | An AI-agent group appended to the file PrestaShop generates: shopping and answer agents allowed, kept out of the same private pages as everyone else; optionally AI *training* crawlers blocked. |
| Product pages | Product JSON-LD (switch it off if your theme already outputs Product structured data). |

Prices are the ones a guest sees, with tax as the shop displays it. Products that are inactive or not visible in the
catalogue are never listed; catalogue mode without prices hides prices in the API too.

### AI traffic

**Modules → Welcomat** shows the last 30 days: visits per AI agent (verified against the operators' published IP
ranges where they publish them), the pages agents read, what agents searched for — on the storefront and through the
API — which agent searched for what, the searches that found nothing (demand your catalogue does not meet), and the
people AI assistants sent to you. CSV export included.

Everything stays in your shop's database (table `PREFIX_welcomat_traffic`). Only requests from AI agents and visitors
referred by AI assistants are counted; people's searches are never recorded.

## Install

1. **Modules → Module Manager → Upload a module**, choose `welcomat-prestashop.zip`.
2. Turn on **friendly URLs** (Shop Parameters → Traffic & SEO). The root addresses `/llms.txt` and
   `/.well-known/agent-shop.json` — the ones agents and the Welcomat audit look for — need them. Without friendly URLs
   every endpoint still works at `index.php?fc=module&module=welcomat&controller=serve&what=…`
   (`llms`, `manifest`, `feed`, `products`, `product&id=…`, `categories`, `openapi`).
3. If PrestaShop manages your `robots.txt`, Welcomat regenerates it on install and on every settings save. A hand-written
   `robots.txt` is never overwritten; add the lines yourself or regenerate it in Shop Parameters → Traffic & SEO.
4. Check the result with the free audit at https://www.godot.sk/welcomat/.

On nginx, make sure unknown paths (including `/.well-known/agent-shop.json`) are passed to `index.php` like the rest of
PrestaShop's friendly URLs.

## Not in this version

Agent checkout, the Agent Ready certificate and the Pro licence of the WooCommerce plugin; rate limiting.
