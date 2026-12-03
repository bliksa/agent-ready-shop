<?php
/**
 * Welcomat for PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Welcomat
 * @copyright 2026 Welcomat
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
/**
 * Discovery surfaces: the agent manifest, llms.txt, the product feed, the robots.txt policy,
 * head links and Product JSON-LD. Port of Welcomat_Discovery and Welcomat_Structured_Data.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class WelcomatDiscovery
{
    /** Crawlers used mainly for model training (same list as the WooCommerce plugin). */
    public static $trainingBots = array('CCBot', 'Google-Extended', 'Applebot-Extended', 'Bytespider', 'GPTBot', 'ClaudeBot', 'Meta-ExternalAgent');

    /**
     * The machine-readable store manifest served at /.well-known/agent-shop.json. Same shape as the
     * WooCommerce plugin's; the "generator" prefix and endpoints.products are what the Welcomat audit checks.
     *
     * @return array
     */
    public static function manifest()
    {
        $context = Context::getContext();
        $products = WelcomatCatalog::url('products');
        $endpoints = array(
            'manifest' => WelcomatCatalog::url('manifest'),
            'products' => $products,
            'product' => WelcomatCatalog::url('product', '{id}'),
            'search' => $products . WelcomatCatalog::sep($products) . 'search={query}',
            'categories' => WelcomatCatalog::url('categories'),
            'openapi' => WelcomatCatalog::url('openapi'),
            'store_api_cart' => null,
            'store_api_checkout' => null,
        );
        if (WelcomatSettings::on('FEED')) {
            $endpoints['product_feed_xml'] = WelcomatCatalog::url('feed');
        }
        $language = $context->language;

        return array(
            'name' => (string) Configuration::get('PS_SHOP_NAME'),
            'description' => self::description(),
            'url' => $context->shop->getBaseURL(true),
            'generator' => 'agent-ready-shop/' . Welcomat::VERSION,
            'edition' => 'free',
            'certificate' => null,
            'language' => !empty($language->locale) ? (string) $language->locale : (string) $language->iso_code,
            'commerce' => array(
                'platform' => 'prestashop',
                'currency' => $context->currency->iso_code,
                'enabled' => true,
            ),
            'capabilities' => array(
                'browse_products' => true,
                'search_products' => true,
                'read_inventory' => (bool) Configuration::get('PS_STOCK_MANAGEMENT'),
                'read_pricing' => true,
                'add_to_cart' => false,
                'programmatic_checkout' => false,
            ),
            'endpoints' => $endpoints,
            'rate_limits' => null,
            'documentation' => WelcomatCatalog::url('llms'),
            'policies' => self::policies(),
            'contact' => Configuration::get('PS_SHOP_EMAIL') ? array('email' => (string) Configuration::get('PS_SHOP_EMAIL')) : null,
        );
    }

    /** The shop's meta description of the home page, if any. */
    private static function description()
    {
        $meta = Meta::getMetaByPage('index', (int) Context::getContext()->language->id);

        return !empty($meta['description']) ? (string) $meta['description'] : '';
    }

    /** Known policy pages: the terms and conditions CMS page set in the order settings. */
    private static function policies()
    {
        $out = array();
        $terms = (int) Configuration::get('PS_CONDITIONS_CMS_ID');
        if ($terms > 0 && Configuration::get('PS_CONDITIONS')) {
            $cms = new CMS($terms, (int) Context::getContext()->language->id);
            if (Validate::isLoadedObject($cms) && $cms->active) {
                $out['terms'] = Context::getContext()->link->getCMSLink($cms);
            }
        }

        return $out;
    }

    /** llms.txt: H1, a summary quote, then sections of links (the llms.txt convention). */
    public static function llmsTxt()
    {
        $context = Context::getContext();
        $desc = self::description();
        $lines = array(
            '# ' . Configuration::get('PS_SHOP_NAME'),
            '',
            '> ' . ('' !== $desc ? $desc : 'Online shop. Product data is available to AI agents in structured form.'),
            '',
            'This store is optimized for AI shopping agents. Product, pricing, and',
            'availability data is available as JSON. Prefer the API endpoints below over',
            'scraping HTML.',
            '',
            '## Machine-readable endpoints',
            '',
        );
        $products = WelcomatCatalog::url('products');
        if (WelcomatSettings::on('API')) {
            $lines[] = sprintf('- [Agent manifest](%s): capabilities and endpoint index (JSON)', WelcomatCatalog::url('manifest'));
            $lines[] = sprintf('- [OpenAPI spec](%s): formal API description', WelcomatCatalog::url('openapi'));
            $lines[] = sprintf('- [Product feed](%s): all products with price, stock, SKU, GTIN', $products);
            $lines[] = sprintf('- [Product search](%s): full-text search', $products . WelcomatCatalog::sep($products) . 'search=QUERY');
            $lines[] = sprintf('- [Categories](%s): product taxonomy', WelcomatCatalog::url('categories'));
        }
        if (WelcomatSettings::on('FEED')) {
            $lines[] = sprintf('- [Google product feed](%s): RSS 2.0 / Merchant format', WelcomatCatalog::url('feed'));
        }
        $lines[] = '';

        $top = array();
        foreach ((array) WelcomatCatalog::categories()['categories'] as $category) {
            if (null === $category['parent'] && $category['count'] > 0) {
                $top[] = sprintf('- [%s](%s)', str_replace(array('[', ']'), '', $category['name']), $category['url']);
            }
            if (count($top) >= 30) {
                break;
            }
        }
        if ($top) {
            $lines[] = '## Categories';
            $lines[] = '';
            $lines = array_merge($lines, $top);
            $lines[] = '';
        }

        $policies = self::policies();
        if ($policies) {
            $lines[] = '## Policies';
            $lines[] = '';
            foreach ($policies as $label => $url) {
                $lines[] = sprintf('- [%s policy](%s)', ucfirst($label), $url);
            }
            $lines[] = '';
        }

        $lines[] = '## Notes';
        $lines[] = '';
        $lines[] = '- Prices include the store currency in each product object.';
        $lines[] = '- Availability values map to schema.org: InStock, OutOfStock, OnBackOrder.';
        $lines[] = '- To order, open the product URL; this store does not take orders from agents directly yet.';
        $lines[] = '- Respect robots.txt. Identify your agent in the User-Agent header.';
        $lines[] = '';
        $lines[] = '---';
        $lines[] = 'Generated by Welcomat (free edition).';

        return implode("\n", $lines) . "\n";
    }

    /** Google Merchant-style RSS 2.0 feed. */
    public static function feed()
    {
        $context = Context::getContext();
        // Descriptions hold HTML entities such as &nbsp;: decode them, so the feed
        // carries the characters rather than the literal entity text.
        $esc = function ($s) {
            return htmlspecialchars(html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        $max = max(10, min(5000, (int) WelcomatSettings::get('FEED_MAX')));
        $currency = $context->currency->iso_code;

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n  <channel>\n";
        $xml .= '    <title>' . $esc(Configuration::get('PS_SHOP_NAME')) . "</title>\n";
        $xml .= '    <link>' . $esc($context->shop->getBaseURL(true)) . "</link>\n";
        $xml .= '    <description>' . $esc(self::description()) . "</description>\n";

        for ($page = 1, $done = 0; $done < $max; ++$page) {
            $chunk = WelcomatCatalog::listProducts(array('search' => '', 'category' => '', 'in_stock' => null, 'min_price' => null, 'max_price' => null,
                'per_page' => WelcomatCatalog::MAX_PER_PAGE, 'page' => $page, 'orderby' => 'date', 'order' => 'desc'));
            foreach ($chunk['products'] as $p) {
                if (null === $p['price'] || $done >= $max) {
                    continue;
                }
                ++$done;
                $availability = array('InStock' => 'in_stock', 'OnBackOrder' => 'backorder')[$p['availability']] ?? 'out_of_stock';
                $xml .= "    <item>\n";
                $xml .= '      <g:id>' . $esc($p['sku'] ?: $p['id']) . "</g:id>\n";
                $xml .= '      <g:title>' . $esc($p['name']) . "</g:title>\n";
                $xml .= '      <g:description>' . $esc($p['short_description']) . "</g:description>\n";
                $xml .= '      <g:link>' . $esc($p['url']) . "</g:link>\n";
                if (!empty($p['images'][0])) {
                    $xml .= '      <g:image_link>' . $esc($p['images'][0]) . "</g:image_link>\n";
                }
                $xml .= '      <g:availability>' . $availability . "</g:availability>\n";
                $xml .= '      <g:price>' . $esc(number_format($p['price'], 2, '.', '') . ' ' . $currency) . "</g:price>\n";
                $xml .= "      <g:condition>new</g:condition>\n";
                if ($p['brand']) {
                    $xml .= '      <g:brand>' . $esc($p['brand']) . "</g:brand>\n";
                }
                if ($p['gtin']) {
                    $xml .= '      <g:gtin>' . $esc($p['gtin']) . "</g:gtin>\n";
                }
                $xml .= "    </item>\n";
            }
            if ($page >= $chunk['pages']) {
                break;
            }
        }

        return $xml . "  </channel>\n</rss>\n";
    }

    /**
     * The AI-agent part of robots.txt, written after PrestaShop's own rules (actionAdminMetaAfterWriteRobotsFile).
     * Agents are allowed in, but kept out of the same private pages PrestaShop closes to everyone: a crawler
     * that finds a group naming it ignores the "User-agent: *" group.
     *
     * @param array $rb PrestaShop's robots data (Allow, GB, Directories, Files).
     *
     * @return string
     */
    public static function robotsBlock(array $rb)
    {
        $out = "\n# --- Welcomat: AI shopping agents ---\n";
        if (WelcomatSettings::on('API')) {
            $out .= '# Machine-readable manifest: ' . WelcomatCatalog::url('manifest') . "\n";
        }
        if (WelcomatSettings::on('LLMS')) {
            $out .= '# LLM guide: ' . WelcomatCatalog::url('llms') . "\n";
        }
        if (WelcomatSettings::on('FEED')) {
            $out .= '# Product feed: ' . WelcomatCatalog::url('feed') . "\n";
        }
        $block = WelcomatSettings::on('BLOCK_TRAINING');
        $agents = array();
        foreach (WelcomatSettings::agents() as $agent) {
            if (!$block || !in_array($agent, self::$trainingBots, true)) {
                $agents[] = $agent;
            }
        }
        if ($agents) {
            $out .= "\n";
            foreach ($agents as $agent) {
                $out .= 'User-agent: ' . $agent . "\n";
            }
            $out .= "Allow: /\n";
            foreach ((array) (isset($rb['GB']) ? $rb['GB'] : array()) as $private) {
                $out .= 'Disallow: /*' . $private . "\n";
            }
        }
        if ($block) {
            $out .= "\n# Blocked: AI training crawlers (shopping agents stay welcome)\n";
            foreach (self::$trainingBots as $bot) {
                $out .= 'User-agent: ' . $bot . "\n";
            }
            $out .= "Disallow: /\n";
        }

        return $out . "# --- end Welcomat ---\n";
    }

    /** Links in <head> that point agents to the machine-readable surfaces. */
    public static function headLinks()
    {
        $out = '';
        if (WelcomatSettings::on('API')) {
            $out .= '<link rel="alternate" type="application/json" title="Agent product feed" href="' . htmlspecialchars(WelcomatCatalog::url('products'), ENT_QUOTES, 'UTF-8') . '" />' . "\n";
            $out .= '<link rel="alternate" type="application/json" title="Agent manifest" href="' . htmlspecialchars(WelcomatCatalog::url('manifest'), ENT_QUOTES, 'UTF-8') . '" />' . "\n";
            $out .= '<meta name="ai-agent-api" content="' . htmlspecialchars(WelcomatCatalog::url('manifest'), ENT_QUOTES, 'UTF-8') . '" />' . "\n";
        }
        if (WelcomatSettings::on('LLMS')) {
            $out .= '<link rel="alternate" type="text/plain" title="llms.txt" href="' . htmlspecialchars(WelcomatCatalog::url('llms'), ENT_QUOTES, 'UTF-8') . '" />' . "\n";
        }

        return $out;
    }

    /**
     * Product JSON-LD for a product page. Encoded with JSON_HEX_TAG so text from the catalogue can
     * never close the <script> element.
     *
     * @param int $id
     *
     * @return string
     */
    public static function productJsonLd($id)
    {
        $p = WelcomatCatalog::normalize($id, false);
        if (!$p || null === $p['price']) {
            return '';
        }
        $schema = array(
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => $p['name'],
            'description' => $p['short_description'],
            'sku' => $p['sku'],
            'url' => $p['url'],
            'offers' => array(
                '@type' => 'Offer',
                'url' => $p['url'],
                'priceCurrency' => $p['currency'],
                'price' => $p['price'],
                'availability' => 'https://schema.org/' . $p['availability'],
                'itemCondition' => 'https://schema.org/NewCondition',
            ),
        );
        if ($p['gtin']) {
            $schema['gtin'] = $p['gtin'];
        }
        if ($p['mpn']) {
            $schema['mpn'] = $p['mpn'];
        }
        if ($p['brand']) {
            $schema['brand'] = array('@type' => 'Brand', 'name' => $p['brand']);
        }
        if ($p['images']) {
            $schema['image'] = $p['images'];
        }

        return "\n" . '<script type="application/ld+json">'
            . json_encode(array_filter($schema, function ($v) { return null !== $v; }), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
            . '</script>' . "\n";
    }
}
