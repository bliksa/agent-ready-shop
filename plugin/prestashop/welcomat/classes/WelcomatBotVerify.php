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
 * Verified-bot detection: is a request that claims to be GPTBot (etc.) really coming from
 * its operator's published IP ranges? Port of Welcomat_Bot_Verify from the WooCommerce plugin.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class WelcomatBotVerify
{
    /** Agents whose operators publish their IP ranges as JSON ({prefixes:[{ipv4Prefix|ipv6Prefix}]}). */
    private static $sources = array(
        'GPTBot' => 'https://openai.com/gptbot.json',
        'OAI-SearchBot' => 'https://openai.com/searchbot.json',
        'ChatGPT-User' => 'https://openai.com/chatgpt-user.json',
        'PerplexityBot' => 'https://www.perplexity.ai/perplexitybot.json',
        'Google-Extended' => 'https://developers.google.com/static/search/apis/ipranges/googlebot.json',
    );

    /** @var array Per-request memo of label|ip => status. */
    private static $memo = array();

    /**
     * @param string $label Agent label.
     * @param string $ip    Client IP.
     *
     * @return string verified | spoofed | unknown
     */
    public static function status($label, $ip)
    {
        if (empty(self::$sources[$label]) || !$ip) {
            return 'unknown';
        }
        $key = $label . '|' . $ip;
        if (isset(self::$memo[$key])) {
            return self::$memo[$key];
        }
        $ranges = self::ranges($label);
        $status = 'unknown';
        if ($ranges) {
            $status = 'spoofed';
            foreach ($ranges as $cidr) {
                if (self::inRange($ip, $cidr)) {
                    $status = 'verified';
                    break;
                }
            }
        }

        return self::$memo[$key] = $status;
    }

    /**
     * The operator's ranges, cached in Configuration for a day (two hours after a failed fetch,
     * so a flaky source is not hammered on every bot request).
     *
     * @param string $label
     *
     * @return string[]
     */
    private static function ranges($label)
    {
        $name = 'WELCOMAT_RANGES_' . strtoupper(substr(md5($label), 0, 10));
        $cached = json_decode((string) Configuration::getGlobalValue($name), true);
        if (is_array($cached) && isset($cached['t'], $cached['r']) && time() - (int) $cached['t'] < ($cached['r'] ? 86400 : 7200)) {
            return (array) $cached['r'];
        }

        $out = array();
        $body = Tools::file_get_contents(self::$sources[$label], false, stream_context_create(array('http' => array('timeout' => 4))), 4);
        $data = $body ? json_decode($body, true) : null;
        if (isset($data['prefixes']) && is_array($data['prefixes'])) {
            foreach ($data['prefixes'] as $p) {
                if (!empty($p['ipv4Prefix'])) {
                    $out[] = (string) $p['ipv4Prefix'];
                } elseif (!empty($p['ipv6Prefix'])) {
                    $out[] = (string) $p['ipv6Prefix'];
                }
            }
        }
        Configuration::updateGlobalValue($name, json_encode(array('t' => time(), 'r' => $out)));

        return $out;
    }

    public static function forgetRanges()
    {
        foreach (array_keys(self::$sources) as $label) {
            Configuration::deleteByName('WELCOMAT_RANGES_' . strtoupper(substr(md5($label), 0, 10)));
        }
    }

    private static function inRange($ip, $cidr)
    {
        if (false === strpos($cidr, '/')) {
            return false;
        }

        return false !== strpos($ip, ':') ? self::inV6($ip, $cidr) : self::inV4($ip, $cidr);
    }

    private static function inV4($ip, $cidr)
    {
        list($net, $bits) = explode('/', $cidr);
        $ipl = ip2long($ip);
        $netl = ip2long($net);
        if (false === $ipl || false === $netl) {
            return false;
        }
        $bits = (int) $bits;
        $mask = 0 === $bits ? 0 : (-1 << (32 - $bits));

        return ($ipl & $mask) === ($netl & $mask);
    }

    private static function inV6($ip, $cidr)
    {
        list($net, $bits) = explode('/', $cidr);
        $ipb = @inet_pton($ip);
        $netb = @inet_pton($net);
        if (false === $ipb || false === $netb || 16 !== strlen($ipb) || 16 !== strlen($netb)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes && 0 !== strncmp($ipb, $netb, $bytes)) {
            return false;
        }
        if ($rem) {
            $m = (0xff << (8 - $rem)) & 0xff;

            return (ord($ipb[$bytes]) & $m) === (ord($netb[$bytes]) & $m);
        }

        return true;
    }
}
