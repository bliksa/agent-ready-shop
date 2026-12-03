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
 * One front controller for every machine-readable surface: ?what=llms|manifest|feed|products|product|categories|openapi.
 * With friendly URLs on, the module's routes map /llms.txt, /.well-known/agent-shop.json, /agent-shop-feed.xml and
 * /agent-shop/v1/... here (Welcomat::hookModuleRoutes); without them the index.php?fc=module URLs reach it directly.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class WelcomatServeModuleFrontController extends ModuleFrontController
{
    /**
     * Raw output, not a themed page: with $ajax set, run() calls displayAjax() instead of rendering a template.
     * Set in init(), because the controller constructor resets it from the request.
     */
    public function init()
    {
        parent::init();
        $this->ajax = true;
    }

    /** Fallback for a PrestaShop that renders anyway: the endpoints never have a template. */
    public function display()
    {
        $this->displayAjax();

        return true;
    }

    public function initContent()
    {
        // Nothing to assign: no template is rendered.
    }

    public function displayAjax()
    {
        $what = (string) Tools::getValue('what');
        switch ($what) {
            case 'llms':
                if (!WelcomatSettings::on('LLMS')) {
                    return $this->notFound();
                }
                return $this->send('text/plain; charset=utf-8', WelcomatDiscovery::llmsTxt(), 300);
            case 'manifest':
                if (!WelcomatSettings::on('API')) {
                    return $this->notFound();
                }
                return $this->json(WelcomatDiscovery::manifest(), 300);
            case 'feed':
                if (!WelcomatSettings::on('FEED')) {
                    return $this->notFound();
                }
                return $this->send('application/xml; charset=utf-8', $this->cachedFeed(), 900);
            case 'products':
                if (!WelcomatSettings::on('API')) {
                    return $this->notFound();
                }
                return $this->json(WelcomatCatalog::listProducts($this->productQuery()), 0);
            case 'product':
                if (!WelcomatSettings::on('API')) {
                    return $this->notFound();
                }
                $product = WelcomatCatalog::normalize((int) Tools::getValue('id'), true);
                return $product ? $this->json($product, 0) : $this->notFound();
            case 'categories':
                if (!WelcomatSettings::on('API')) {
                    return $this->notFound();
                }
                return $this->json(WelcomatCatalog::categories(), 300);
            case 'openapi':
                if (!WelcomatSettings::on('API')) {
                    return $this->notFound();
                }
                return $this->json(WelcomatCatalog::openapi(), 300);
        }

        return $this->notFound();
    }

    /** Query parameters of GET products, cast and bounded (same names and defaults as the WooCommerce plugin). */
    private function productQuery()
    {
        $flag = function ($name) {
            $v = Tools::getValue($name, null);
            if (null === $v || '' === $v) {
                return null;
            }

            return in_array(strtolower((string) $v), array('1', 'true', 'yes'), true);
        };
        $number = function ($name) {
            $v = Tools::getValue($name, null);

            return null === $v || '' === $v || !is_numeric($v) ? null : (float) $v;
        };
        $orderby = (string) Tools::getValue('orderby', 'date');
        $search = (string) Tools::getValue('search', '');

        return array(
            'search' => function_exists('mb_substr') ? mb_substr($search, 0, 100, 'UTF-8') : substr($search, 0, 100),
            'category' => substr((string) Tools::getValue('category', ''), 0, 128),
            'in_stock' => $flag('in_stock'),
            'min_price' => $number('min_price'),
            'max_price' => $number('max_price'),
            'per_page' => (int) Tools::getValue('per_page', 20) ?: 20,
            'page' => (int) Tools::getValue('page', 1) ?: 1,
            'orderby' => in_array($orderby, array('date', 'price', 'popularity', 'rating', 'title'), true) ? $orderby : 'date',
            'order' => 'asc' === strtolower((string) Tools::getValue('order', 'desc')) ? 'asc' : 'desc',
        );
    }

    /** The feed reads every product, so it is built at most once per 15 minutes per shop, language and currency. */
    private function cachedFeed()
    {
        $file = _PS_CACHE_DIR_ . 'welcomat_feed_' . (int) $this->context->shop->id . '_' . (int) $this->context->language->id . '_' . (int) $this->context->currency->id . '.xml';
        if (is_file($file) && time() - filemtime($file) < 900) {
            return (string) file_get_contents($file);
        }
        $xml = WelcomatDiscovery::feed();
        @file_put_contents($file, $xml, LOCK_EX);

        return $xml;
    }

    private function json($data, $maxAge)
    {
        return $this->send('application/json; charset=utf-8', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), $maxAge);
    }

    private function notFound()
    {
        header('HTTP/1.1 404 Not Found');

        return $this->send('application/json; charset=utf-8', '{"error":"not_found"}', 0);
    }

    private function send($type, $body, $maxAge)
    {
        header('Content-Type: ' . $type);
        header('X-Robots-Tag: noindex');
        header('Access-Control-Allow-Origin: *');
        header($maxAge > 0 ? 'Cache-Control: public, max-age=' . (int) $maxAge : 'Cache-Control: no-store');
        echo $body;
        exit;
    }
}
