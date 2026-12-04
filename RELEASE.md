# Release guide

How the plugins are packaged, checked and published: **[MARKETPLACES.md](MARKETPLACES.md)**.

Website (analyzer, downloads, badge and update service): `npm run build:static` builds `site/welcomat/`,
deployed by the workflow described in [DEPLOY.md](DEPLOY.md). The site serves the free plugin
(`agent-ready-shop.zip`, folder `welcomat/`), `welcomat-pro.zip`, `welcomat-prestashop.zip` and the
Pro update manifest (`api.php?action=update&plugin=welcomat-pro`), with versions read from the
plugins' headers at build time.
