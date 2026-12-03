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
 * Welcomat settings: Configuration keys with defaults.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class WelcomatSettings
{
    const PREFIX = 'WELCOMAT_';

    /**
     * Defaults, mirroring the WooCommerce plugin (Welcomat_Settings::defaults()).
     *
     * @return array
     */
    public static function defaults()
    {
        return array(
            'LLMS' => 1,            // serve /llms.txt
            'API' => 1,             // serve the manifest and the product API
            'FEED' => 1,            // serve /agent-shop-feed.xml
            'FEED_MAX' => 500,      // products in the feed
            'JSONLD' => 1,          // Product JSON-LD on product pages
            'ROBOTS' => 1,          // add the AI-agent policy to robots.txt
            'BLOCK_TRAINING' => 0,  // disallow AI training crawlers in robots.txt
            'ANALYTICS' => 1,       // record AI traffic
            'AGENTS' => "GPTBot\nOAI-SearchBot\nChatGPT-User\nClaudeBot\nClaude-SearchBot\nClaude-User\nPerplexityBot\nPerplexity-User\nGoogle-Extended\nApplebot-Extended",
        );
    }

    public static function installDefaults()
    {
        foreach (self::defaults() as $key => $value) {
            if (false === Configuration::get(self::PREFIX . $key)) {
                Configuration::updateValue(self::PREFIX . $key, $value);
            }
        }

        return true;
    }

    public static function uninstall()
    {
        foreach (array_keys(self::defaults()) as $key) {
            Configuration::deleteByName(self::PREFIX . $key);
        }
        Configuration::deleteByName(self::PREFIX . 'PRUNED');

        return true;
    }

    /**
     * A setting for the current shop context, falling back to its default.
     *
     * @param string $key Key without prefix.
     *
     * @return mixed
     */
    public static function get($key)
    {
        $value = Configuration::get(self::PREFIX . $key);
        if (false === $value || null === $value) {
            $defaults = self::defaults();

            return isset($defaults[$key]) ? $defaults[$key] : null;
        }

        return $value;
    }

    public static function on($key)
    {
        return (bool) (int) self::get($key);
    }

    /**
     * Agents named in the robots.txt policy. The wildcard is left out on purpose: PrestaShop
     * writes its own "User-agent: *" group, and a second one would change its meaning.
     *
     * @return string[]
     */
    public static function agents()
    {
        $list = preg_split('/[\r\n,]+/', (string) self::get('AGENTS'));
        $out = array();
        foreach ($list as $agent) {
            $agent = trim($agent);
            if ('' !== $agent && '*' !== $agent && preg_match('/^[A-Za-z0-9._\-]{1,40}$/', $agent)) {
                $out[] = $agent;
            }
        }

        return array_values(array_unique($out));
    }
}
