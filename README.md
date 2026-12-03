# Welcomat

_Formerly Agent Ready Shop / A/SHOP. The repository, the plugin folder and its technical identifiers keep the old name._

The AI-commerce toolkit for online stores: a **web analyzer**, the **WooCommerce plugin**, and the **Agent Ready certification** — a verifiable trust badge stores earn once they are legible and transactable for AI shopping agents.

Three parts, one product:

1. **Analyzer** (`/`) — enter a store URL, get a live AIO (AI Optimization) score across 6 checks (robots, llms.txt, JSON-LD, Agent Commerce API, product feed, certification).
2. **Plugin dashboard** (in-app demo of the WordPress admin) — configure the plugin and see the certificate/badge studio.
3. **Certificate & badge** — the marketing centerpiece. Passing stores mint a verifiable "Agent Ready Certified" badge to embed on their site.

## Run locally

**Prerequisites:** Node.js

```bash
npm install
npm run dev      # tsx server.ts → http://localhost:3000
```

The Express server (`server.ts`) provides the live endpoints the app needs:

| Endpoint | Purpose |
|---|---|
| `GET /api/run-audit?url=` | Live audit of a store, scoring the 6 AIO checks against the plugin's real endpoints |
| `GET /api/badge?d=&style=` | Renders the embeddable SVG trust badge with the score from the server's own last live audit (never from the URL) |
| `GET /verify?d=` | Public verification page: re-audits the domain live and reports whether it is certified |
| `GET /api/download-plugin` | Zips and serves the free WooCommerce plugin from `plugin/welcomat/` |
| `GET /api/download-pro` | Zips and serves the Pro add-on from `plugin/welcomat-pro/` |
| `GET /api/download-prestashop` | Zips and serves the PrestaShop module from `plugin/prestashop/welcomat/` |

## The plugin

The free WordPress plugin lives in [`plugin/welcomat/`](plugin/welcomat) (published on WordPress.org), the paid add-on in [`plugin/welcomat-pro/`](plugin/welcomat-pro) and the PrestaShop module in [`plugin/prestashop/welcomat/`](plugin/prestashop/welcomat). The downloads on the site are built from these folders, so they always match the shipped source. How they are published and sold: [MARKETPLACES.md](MARKETPLACES.md).

Key pieces:
- Agent Commerce API (`agent-shop/v1`), manifest, OpenAPI, llms.txt, robots.txt, JSON + Google XML feeds.
- Pro: offline Ed25519 licence keys (`scripts/generate-license.php`; the private key is not in the repository).
- `welcomat-pro/includes/class-welcomat-pro-certificate.php` — mints the certificate and injects the trust badge. The plugin only passes the store domain to the service; the score shown on the badge is the one the service measured.

## How the certificate works

A store is certified when **our own live audit** of it finds a working Agent Ready Shop product API and a score of 60 or more. Tiers: **Certified** (85+), **Verified** (60–84), else not certified.

- The badge (`/api/badge?d=domain`) shows the score from the server's last audit of that domain, refreshed daily. A score or tier is never read from the URL, so a badge cannot claim what the store did not earn.
- The verification page (`/verify?d=domain`) re-audits the store when it is opened.
- A manifest alone is only a claim: it counts once the product API it points to answers on the same host with product data.
- `ARS-…` IDs are a reference label derived from the domain with a public constant. They are not secret and are not part of the verification.
