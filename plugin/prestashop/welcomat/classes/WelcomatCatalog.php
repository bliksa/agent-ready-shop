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
 * The product catalogue as agents read it: URLs of the module's endpoints, product listing and
 * search, a single product, categories and the OpenAPI description. Port of Welcomat_REST_API.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class WelcomatCatalog
{
    const MAX_PER_PAGE = 50;

    /** Friendly paths of the endpoints (see Welcomat::hookModuleRoutes). */
    private static $paths = array(
        'llms' => 'llms.txt',
        'manifest' => '.well-known/agent-shop.json',
        'feed' => 'agent-shop-feed.xml',
        'products' => 'agent-shop/v1/products',
        'product' => 'agent-shop/v1/products/',
        'categories' => 'agent-shop/v1/categories',
        'openapi' => 'agent-shop/v1/openapi.json',
    );

    /**
     * Public URL of an endpoint. With friendly URLs on, the short paths above; otherwise the
     * module controller URL, which works on every server.
     *
     * @param string          $what Endpoint key.
     * @param int|string|null $id   Product id, or a placeholder such as "{id}".
     *
     * @return string
     */
    public static function url($what, $id = null)
    {
        $base = Context::getContext()->shop->getBaseURL(true);
        if (Configuration::get('PS_REWRITING_SETTINGS')) {
            return $base . self::$paths[$what] . (null !== $id ? $id : '');
        }

        return $base . 'index.php?fc=module&module=welcomat&controller=serve&what=' . $what . (null !== $id ? '&id=' . $id : '');
    }

    /** Query-string separator for appending to url(). */
    public static function sep($url)
    {
        return false === strpos($url, '?') ? '?' : '&';
    }

    /**
     * GET products: list or search.
     *
     * @param array $q search, category, in_stock, min_price, max_price, per_page, page, orderby, order
     *
     * @return array
     */
    public static function listProducts(array $q)
    {
        $context = Context::getContext();
        $idLang = (int) $context->language->id;
        $perPage = max(1, min(self::MAX_PER_PAGE, (int) $q['per_page']));
        $page = max(1, (int) $q['page']);
        $order = 'asc' === $q['order'] ? 'asc' : 'desc';
        $search = trim((string) $q['search']);
        $categoryId = self::categoryId((string) $q['category']);

        if ('' !== $search) {
            // PrestaShop's own search index: same relevance and visibility rules as the storefront.
            $orderBy = array('price' => 'price', 'title' => 'name', 'date' => 'date_add')[$q['orderby']] ?? 'position';
            $found = Search::find($idLang, $search, $page, $perPage, $orderBy, $order, false, false, $context);
            $ids = array();
            foreach ((array) ($found['result'] ?? array()) as $row) {
                $ids[] = (int) $row['id_product'];
            }
            $total = (int) ($found['total'] ?? 0);
            WelcomatAnalytics::noteSearch($search, $total);
        } else {
            list($ids, $total) = self::query($categoryId, $q['in_stock'], (string) $q['orderby'], $order, $perPage, ($page - 1) * $perPage);
        }

        $products = array();
        foreach ($ids as $id) {
            $p = self::normalize($id, false);
            if (!$p) {
                continue;
            }
            // Filters the search index cannot apply, and the price range (kept simple, as in the WooCommerce plugin).
            if ('' !== $search && $categoryId && !in_array($categoryId, $p['category_ids'], true)) {
                continue;
            }
            if ('' !== $search && null !== $q['in_stock'] && $p['in_stock'] !== (bool) $q['in_stock']) {
                continue;
            }
            if (null !== $q['min_price'] && (null === $p['price'] || $p['price'] < (float) $q['min_price'])) {
                continue;
            }
            if (null !== $q['max_price'] && (null === $p['price'] || $p['price'] > (float) $q['max_price'])) {
                continue;
            }
            unset($p['category_ids']);
            $products[] = $p;
        }

        return array(
            'currency' => $context->currency->iso_code,
            'total' => $total,
            'pages' => (int) ceil($total / $perPage),
            'page' => $page,
            'products' => $products,
        );
    }

    /**
     * Active products visible in the catalogue, filtered and paged in SQL.
     *
     * @return array [ids, total]
     */
    private static function query($categoryId, $inStock, $orderby, $order, $limit, $offset)
    {
        $shop = (int) Context::getContext()->shop->id;
        $lang = (int) Context::getContext()->language->id;
        $from = ' FROM `' . _DB_PREFIX_ . 'product` p
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON (ps.id_product = p.id_product AND ps.id_shop = ' . $shop . ')
            LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.id_product = p.id_product AND pl.id_lang = ' . $lang . ' AND pl.id_shop = ' . $shop . ')';
        if ($categoryId) {
            $from .= ' INNER JOIN `' . _DB_PREFIX_ . 'category_product` cp ON (cp.id_product = p.id_product AND cp.id_category = ' . (int) $categoryId . ')';
        }
        $where = " WHERE ps.active = 1 AND ps.visibility IN ('both', 'catalog')";
        if (null !== $inStock) {
            if (!Configuration::get('PS_STOCK_MANAGEMENT')) {
                // Without stock management everything counts as in stock.
                if (!$inStock) {
                    return array(array(), 0);
                }
            } else {
                $from .= Product::sqlStock('p', 0);
                $where .= $inStock ? ' AND stock.quantity > 0' : ' AND (stock.quantity IS NULL OR stock.quantity <= 0)';
            }
        }
        $sort = array('price' => 'ps.price', 'title' => 'pl.name', 'popularity' => 'p.id_product', 'rating' => 'p.id_product')[$orderby] ?? 'p.date_add';

        $db = Db::getInstance(_PS_USE_SQL_SLAVE_);
        $total = (int) $db->getValue('SELECT COUNT(DISTINCT p.id_product)' . $from . $where);
        $rows = $db->executeS('SELECT DISTINCT p.id_product, ' . $sort . ' AS sort_key' . $from . $where
            . ' ORDER BY sort_key ' . ('asc' === $order ? 'ASC' : 'DESC') . ', p.id_product DESC LIMIT ' . (int) $offset . ', ' . (int) $limit);
        $ids = array();
        foreach ((array) $rows as $row) {
            $ids[] = (int) $row['id_product'];
        }

        return array($ids, $total);
    }

    /** A category filter given as an id or a URL slug (link_rewrite). */
    private static function categoryId($value)
    {
        if ('' === $value) {
            return 0;
        }
        if (ctype_digit($value)) {
            return (int) $value;
        }

        return (int) Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue(
            'SELECT cl.id_category FROM `' . _DB_PREFIX_ . 'category_lang` cl
             WHERE cl.link_rewrite = \'' . pSQL($value) . '\' AND cl.id_shop = ' . (int) Context::getContext()->shop->id
        );
    }

    /**
     * A product as a flat, agent-friendly object (same fields as the WooCommerce plugin), or null
     * when it is not public.
     *
     * @param int  $id
     * @param bool $full Include the long description and dimensions.
     *
     * @return array|null
     */
    public static function normalize($id, $full)
    {
        $context = Context::getContext();
        $idLang = (int) $context->language->id;
        $product = new Product((int) $id, false, $idLang, (int) $context->shop->id);
        if (!Validate::isLoadedObject($product) || !$product->active || 'none' === $product->visibility) {
            return null;
        }
        $link = $context->link;
        $prices = self::prices($product);
        $stockManaged = (bool) Configuration::get('PS_STOCK_MANAGEMENT');
        $quantity = $stockManaged ? (int) StockAvailable::getQuantityAvailableByProduct($product->id, 0) : null;
        $availability = self::availability($product, $quantity);

        $images = array();
        foreach ((array) Image::getImages($idLang, $product->id) as $image) {
            $images[] = $link->getImageLink($product->link_rewrite, (int) $image['id_image'], ImageType::getFormattedName('large'));
        }
        $categories = array();
        $categoryIds = array();
        foreach ((array) Product::getProductCategoriesFull($product->id, $idLang) as $category) {
            $categories[] = $category['name'];
            $categoryIds[] = (int) $category['id_category'];
        }
        $attributes = array();
        foreach ((array) Product::getFrontFeaturesStatic($idLang, $product->id) as $feature) {
            $attributes[$feature['name']][] = $feature['value'];
        }
        $gtin = $product->ean13 ?: ($product->upc ?: ($product->isbn ?: null));
        $url = $link->getProductLink($product);
        $catalogMode = (bool) Configuration::get('PS_CATALOG_MODE');

        $data = array(
            'id' => (int) $product->id,
            'type' => $product->hasAttributes() ? 'variable' : 'simple',
            'sku' => $product->reference ?: null,
            'gtin' => $gtin ? (string) $gtin : null,
            'mpn' => !empty($product->mpn) ? (string) $product->mpn : null,
            'name' => (string) $product->name,
            'slug' => (string) $product->link_rewrite,
            'url' => $url,
            'brand' => $product->id_manufacturer ? (Manufacturer::getNameById((int) $product->id_manufacturer) ?: null) : null,
            'currency' => $context->currency->iso_code,
            'price' => $prices['price'],
            'regular_price' => $prices['regular'],
            'sale_price' => $prices['on_sale'] ? $prices['price'] : null,
            'on_sale' => $prices['on_sale'],
            'in_stock' => 'InStock' === $availability,
            'availability' => $availability,
            'stock_quantity' => $quantity,
            'short_description' => self::text($product->description_short),
            'categories' => $categories,
            'category_ids' => $categoryIds,
            'images' => $images,
            'attributes' => $attributes,
            'rating' => null,
            'review_count' => 0,
            'add_to_cart_url' => method_exists($link, 'getAddToCartURL') ? $link->getAddToCartURL($product->id, 0) : $url,
            'purchasable' => (bool) $product->available_for_order && !$catalogMode && null !== $prices['price'] && 'OutOfStock' !== $availability,
        );
        if ($full) {
            unset($data['category_ids']);
            $data['description'] = self::text($product->description);
            $data['condition'] = (string) $product->condition;
            $data['weight'] = (float) $product->weight ?: null;
            $data['dimensions'] = array(
                'length' => (float) $product->depth ?: null,
                'width' => (float) $product->width ?: null,
                'height' => (float) $product->height ?: null,
            );
        }

        return $data;
    }

    /**
     * Prices as a guest sees them (tax included as the shop displays it), or null where the shop
     * hides prices (catalogue mode without prices, or a guest group that does not show prices).
     *
     * @return array price, regular, on_sale
     */
    public static function prices(Product $product)
    {
        $hidden = (Configuration::get('PS_CATALOG_MODE') && !Configuration::get('PS_CATALOG_MODE_WITH_PRICES'))
            || !Group::getCurrent()->show_prices;
        if ($hidden) {
            return array('price' => null, 'regular' => null, 'on_sale' => false);
        }
        $tax = !Product::getTaxCalculationMethod();
        $price = (float) Product::getPriceStatic((int) $product->id, $tax, null, 6);
        $regular = (float) Product::getPriceStatic((int) $product->id, $tax, null, 6, null, false, false);

        return array('price' => round($price, 2), 'regular' => round($regular, 2), 'on_sale' => $price < $regular - 0.005);
    }

    /** schema.org availability leaf: InStock, OutOfStock or OnBackOrder. */
    public static function availability(Product $product, $quantity)
    {
        if (null === $quantity || $quantity > 0) {
            return 'InStock';
        }

        return Product::isAvailableWhenOutOfStock($product->out_of_stock) ? 'OnBackOrder' : 'OutOfStock';
    }

    /** Active categories below Home, with the number of public products in each. */
    public static function categories()
    {
        $context = Context::getContext();
        $shop = (int) $context->shop->id;
        $lang = (int) $context->language->id;
        $db = Db::getInstance(_PS_USE_SQL_SLAVE_);
        $rows = $db->executeS(
            'SELECT c.id_category, c.id_parent, c.level_depth, cl.name, cl.link_rewrite, cl.description
             FROM `' . _DB_PREFIX_ . 'category` c
             INNER JOIN `' . _DB_PREFIX_ . 'category_shop` cs ON (cs.id_category = c.id_category AND cs.id_shop = ' . $shop . ')
             INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON (cl.id_category = c.id_category AND cl.id_lang = ' . $lang . ' AND cl.id_shop = ' . $shop . ')
             WHERE c.active = 1 AND c.is_root_category = 0 AND c.level_depth > 1
             ORDER BY c.level_depth, cs.position'
        );
        $counts = array();
        foreach ((array) $db->executeS(
            'SELECT cp.id_category, COUNT(DISTINCT cp.id_product) AS n FROM `' . _DB_PREFIX_ . 'category_product` cp
             INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON (ps.id_product = cp.id_product AND ps.id_shop = ' . $shop . " AND ps.active = 1 AND ps.visibility IN ('both', 'catalog'))
             GROUP BY cp.id_category"
        ) as $row) {
            $counts[(int) $row['id_category']] = (int) $row['n'];
        }
        $home = (int) Configuration::get('PS_HOME_CATEGORY');
        $products = self::url('products');
        $out = array();
        foreach ((array) $rows as $row) {
            $id = (int) $row['id_category'];
            $out[] = array(
                'id' => $id,
                'name' => (string) $row['name'],
                'slug' => (string) $row['link_rewrite'],
                'count' => isset($counts[$id]) ? $counts[$id] : 0,
                'parent' => ((int) $row['id_parent'] && (int) $row['id_parent'] !== $home) ? (int) $row['id_parent'] : null,
                'url' => $context->link->getCategoryLink($id),
                'feed' => $products . self::sep($products) . 'category=' . rawurlencode((string) $row['link_rewrite']),
                'description' => self::text($row['description']),
            );
        }

        return array('categories' => $out);
    }

    /** OpenAPI 3.1 description of the product API (same paths as the WooCommerce plugin). */
    public static function openapi()
    {
        $product = array(
            'type' => 'object',
            'properties' => array(
                'id' => array('type' => 'integer'),
                'sku' => array('type' => array('string', 'null')),
                'gtin' => array('type' => array('string', 'null')),
                'name' => array('type' => 'string'),
                'url' => array('type' => 'string', 'format' => 'uri'),
                'currency' => array('type' => 'string'),
                'price' => array('type' => array('number', 'null')),
                'availability' => array('type' => 'string', 'enum' => array('InStock', 'OutOfStock', 'OnBackOrder')),
                'images' => array('type' => 'array', 'items' => array('type' => 'string', 'format' => 'uri')),
            ),
        );
        $param = function ($name, $type, $in = 'query') {
            return array('name' => $name, 'in' => $in, 'schema' => array('type' => $type));
        };
        $friendly = (bool) Configuration::get('PS_REWRITING_SETTINGS');
        $base = $friendly ? rtrim(self::url('products'), '/') : self::url('products');

        $spec = array(
            'openapi' => '3.1.0',
            'info' => array(
                'title' => Configuration::get('PS_SHOP_NAME') . ' — Agent Shop API',
                'description' => 'Machine-readable catalog for AI shopping agents.',
                'version' => Welcomat::VERSION,
            ),
        );
        if ($friendly) {
            // Paths are relative to .../agent-shop/v1.
            $spec['servers'] = array(array('url' => substr($base, 0, -strlen('/products'))));
            $spec['paths'] = array(
                '/products' => array('get' => array(
                    'operationId' => 'listProducts',
                    'summary' => 'List and search products.',
                    'parameters' => array($param('search', 'string'), $param('category', 'string'), $param('in_stock', 'boolean'),
                        $param('min_price', 'number'), $param('max_price', 'number'), $param('per_page', 'integer'), $param('page', 'integer')),
                    'responses' => array('200' => array('description' => 'A page of products.')),
                )),
                '/products/{id}' => array('get' => array(
                    'operationId' => 'getProduct',
                    'summary' => 'Get a single product by ID.',
                    'parameters' => array(array('name' => 'id', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer'))),
                    'responses' => array(
                        '200' => array('description' => 'A product.', 'content' => array('application/json' => array('schema' => array('$ref' => '#/components/schemas/Product')))),
                        '404' => array('description' => 'Not found.'),
                    ),
                )),
                '/categories' => array('get' => array(
                    'operationId' => 'listCategories', 'summary' => 'List product categories.',
                    'responses' => array('200' => array('description' => 'Categories.')),
                )),
            );
        } else {
            // Without friendly URLs every call goes through the module controller with ?what=.
            $spec['servers'] = array(array('url' => Context::getContext()->shop->getBaseURL(true) . 'index.php'));
            $fixed = array(array('name' => 'fc', 'in' => 'query', 'required' => true, 'schema' => array('const' => 'module')),
                array('name' => 'module', 'in' => 'query', 'required' => true, 'schema' => array('const' => 'welcomat')),
                array('name' => 'controller', 'in' => 'query', 'required' => true, 'schema' => array('const' => 'serve')),
                array('name' => 'what', 'in' => 'query', 'required' => true, 'schema' => array('enum' => array('products', 'product', 'categories'))));
            $spec['paths'] = array('/' => array('get' => array(
                'operationId' => 'call',
                'summary' => 'what=products lists and searches products (search, category, in_stock, min_price, max_price, per_page, page); what=product&id= returns one product; what=categories lists categories.',
                'parameters' => array_merge($fixed, array($param('id', 'integer'), $param('search', 'string'), $param('category', 'string'), $param('in_stock', 'boolean'),
                    $param('min_price', 'number'), $param('max_price', 'number'), $param('per_page', 'integer'), $param('page', 'integer'))),
                'responses' => array('200' => array('description' => 'JSON.')),
            )));
        }
        $spec['components'] = array('schemas' => array('Product' => $product));

        return $spec;
    }

    /** Plain text from shop HTML. */
    public static function text($html)
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8')));
    }
}
