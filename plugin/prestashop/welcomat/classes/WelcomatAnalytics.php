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
 * AI traffic analytics. Port of Welcomat_Analytics from the WooCommerce plugin.
 *
 * Records requests that come from known AI agents (by User-Agent) or are referred by AI
 * assistants (by Referer), in a rolling 30-day window: which agents came, which pages they
 * read, which pages assistants cite, and what agents searched for (storefront search and the
 * agent product API), with which agent searched for what and which searches found nothing.
 * People's requests and searches are never recorded.
 *
 * Counters live in one table, one row per shop, day, metric and key, so a busy day cannot
 * outgrow a Configuration value; each metric keeps at most KEYS_PER_DAY keys per day, so
 * a bot sending endless unique search terms cannot fill the table either.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class WelcomatAnalytics
{
    const TABLE = 'welcomat_traffic';
    const DAYS = 30;
    const KEYS_PER_DAY = 200;

    /** User-Agent substring => canonical agent label (same list as the WooCommerce plugin). */
    private static $agents = array(
        'GPTBot' => 'GPTBot',
        'OAI-SearchBot' => 'OAI-SearchBot',
        'ChatGPT-User' => 'ChatGPT-User',
        'ClaudeBot' => 'ClaudeBot',
        'Claude-SearchBot' => 'Claude-SearchBot',
        'Claude-User' => 'Claude-User',
        'anthropic-ai' => 'anthropic-ai',
        'PerplexityBot' => 'PerplexityBot',
        'Perplexity-User' => 'Perplexity-User',
        'Google-Extended' => 'Google-Extended',
        'Applebot-Extended' => 'Applebot-Extended',
        'Amazonbot' => 'Amazonbot',
        'Meta-ExternalAgent' => 'Meta-ExternalAgent',
        'Bytespider' => 'Bytespider',
        'CCBot' => 'CCBot',
    );

    /** Referer host substring => AI assistant label. */
    private static $referrers = array(
        'chatgpt.com' => 'ChatGPT',
        'chat.openai.com' => 'ChatGPT',
        'perplexity.ai' => 'Perplexity',
        'gemini.google.com' => 'Gemini',
        'claude.ai' => 'Claude',
        'copilot.microsoft.com' => 'Copilot',
    );

    /** @var string The AI agent behind the current request, if any (set by record()). */
    private static $agent = '';

    /** @var array Searches already counted in this request (term => found), so two hooks do not count one search twice. */
    private static $noted = array();

    /** Whether the current request comes from an AI agent (known once record() has run). */
    public static function isAgent()
    {
        return '' !== self::$agent;
    }

    public static function table()
    {
        return _DB_PREFIX_ . self::TABLE;
    }

    public static function createTable()
    {
        return Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . self::table() . '` (
                `id_shop` INT UNSIGNED NOT NULL,
                `day` DATE NOT NULL,
                `metric` VARCHAR(16) NOT NULL,
                `k` VARCHAR(191) NOT NULL,
                `n` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_shop`, `day`, `metric`, `k`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
        );
    }

    public static function dropTable()
    {
        return Db::getInstance()->execute('DROP TABLE IF EXISTS `' . self::table() . '`');
    }

    /**
     * Record the current front-office request if it is AI-originated. Called from actionDispatcher,
     * before the controller runs, so a search hook or the API later in the same request knows the agent.
     */
    public static function record()
    {
        self::$agent = '';
        if (!WelcomatSettings::on('ANALYTICS')) {
            return;
        }
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        $ref = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
        $agent = self::match($ua, self::$agents);
        $source = '' !== $ref ? self::match((string) parse_url($ref, PHP_URL_HOST), self::$referrers) : '';
        self::$agent = $agent;
        if ('' === $agent && '' === $source) {
            return;
        }

        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
        $path = self::normPath((string) parse_url($uri, PHP_URL_PATH));

        self::bump('total', '');
        if ('' !== $agent) {
            self::bump('agents', $agent);
            self::bump('pages', $path); // which pages agents actually read
            $status = WelcomatBotVerify::status($agent, Tools::getRemoteAddr());
            if ('verified' === $status || 'spoofed' === $status) {
                self::bump($status, '');
            }
        }
        if ('' !== $source) {
            self::bump('referrals', $source);
            self::bump('cited', $path); // a person landed here from an AI citation
        }
        self::prune();
    }

    /**
     * Count what an AI agent searched for. Called by the storefront search hook and by the product
     * API; does nothing for people or when analytics are off.
     *
     * @param string   $term  The search as typed.
     * @param int|null $found How many products it found, or null when unknown.
     */
    public static function noteSearch($term, $found)
    {
        if ('' === self::$agent) {
            return;
        }
        $term = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $term)));
        $term = function_exists('mb_strtolower') ? mb_substr(mb_strtolower($term, 'UTF-8'), 0, 60, 'UTF-8') : strtolower(substr($term, 0, 60));
        if ('' === $term) {
            return;
        }
        if (array_key_exists($term, self::$noted)) {
            // Counted already (the search page and the search hook both report it); only the result count may be new.
            if (0 === $found && 0 !== self::$noted[$term]) {
                self::bump('misses', $term);
            }
            self::$noted[$term] = null === $found ? self::$noted[$term] : $found;

            return;
        }
        self::$noted[$term] = $found;
        self::bump('searches', $term);
        self::bump('searchers', self::$agent);
        self::bump('pairs', self::$agent . "\t" . $term); // who searched for what
        if (0 === $found) {
            self::bump('misses', $term); // demand the catalogue does not meet
        }
    }

    /**
     * Aggregated summary for the rolling window, in the same shape as the WooCommerce plugin's.
     *
     * @return array
     */
    public static function summary()
    {
        $out = array(
            'total' => 0, 'verified' => 0, 'spoofed' => 0,
            'agents' => array(), 'referrals' => array(), 'pages' => array(), 'cited' => array(),
            'searches' => array(), 'searchers' => array(), 'pairs' => array(), 'misses' => array(),
        );
        $rows = Db::getInstance()->executeS(
            'SELECT `metric`, `k`, SUM(`n`) AS n FROM `' . self::table() . '`
             WHERE `id_shop` = ' . (int) Context::getContext()->shop->id . " AND `day` >= '" . pSQL(self::cutoff()) . "'
             GROUP BY `metric`, `k` ORDER BY n DESC"
        );
        foreach ((array) $rows as $row) {
            $metric = $row['metric'];
            if (in_array($metric, array('total', 'verified', 'spoofed'), true)) {
                $out[$metric] = (int) $row['n'];
            } elseif (isset($out[$metric]) && is_array($out[$metric])) {
                $out[$metric][$row['k']] = (int) $row['n'];
            }
        }

        return $out;
    }

    /**
     * The window as CSV (metric, key, count). Cells that a spreadsheet would read as a formula
     * are prefixed with an apostrophe: search terms come from outside.
     *
     * @return string
     */
    public static function csv()
    {
        $s = self::summary();
        $out = "metric,key,count\n";
        foreach (array('total', 'verified', 'spoofed') as $metric) {
            $out .= 'summary,' . $metric . ',' . (int) $s[$metric] . "\n";
        }
        foreach (array('agents', 'referrals', 'pages', 'cited', 'searches', 'searchers', 'pairs', 'misses') as $metric) {
            foreach ($s[$metric] as $key => $n) {
                $key = (string) $key;
                if ('' !== $key && false !== strpos('=+-@', $key[0])) {
                    $key = "'" . $key;
                }
                $out .= $metric . ',"' . str_replace('"', '""', $key) . '",' . (int) $n . "\n";
            }
        }

        return $out;
    }

    private static function match($haystack, array $map)
    {
        foreach ($map as $needle => $label) {
            if (false !== stripos($haystack, $needle)) {
                return $label;
            }
        }

        return '';
    }

    private static function normPath($path)
    {
        return substr('/' . ltrim($path, '/'), 0, 100);
    }

    private static function cutoff()
    {
        return gmdate('Y-m-d', time() - self::DAYS * 86400);
    }

    /**
     * Add one to a counter for today. A key that is not there yet is only created while the metric
     * has fewer than KEYS_PER_DAY keys today.
     */
    private static function bump($metric, $key)
    {
        $db = Db::getInstance();
        $shop = (int) Context::getContext()->shop->id;
        $day = gmdate('Y-m-d');
        $key = function_exists('mb_substr') ? mb_substr((string) $key, 0, 191, 'UTF-8') : substr((string) $key, 0, 191);
        $where = '`id_shop` = ' . $shop . " AND `day` = '" . $day . "' AND `metric` = '" . pSQL($metric) . "'";

        $db->execute('UPDATE `' . self::table() . '` SET `n` = `n` + 1 WHERE ' . $where . " AND `k` = '" . pSQL($key) . "'");
        if ($db->Affected_Rows() > 0) {
            return;
        }
        $keys = (int) $db->getValue('SELECT COUNT(*) FROM `' . self::table() . '` WHERE ' . $where);
        if ($keys >= self::KEYS_PER_DAY) {
            return;
        }
        $db->execute(
            'INSERT INTO `' . self::table() . '` (`id_shop`, `day`, `metric`, `k`, `n`) VALUES (' . $shop . ", '" . $day . "', '" . pSQL($metric) . "', '" . pSQL($key) . "', 1)
             ON DUPLICATE KEY UPDATE `n` = `n` + 1"
        );
    }

    /** Drop days older than the window, at most once a day. */
    private static function prune()
    {
        $today = gmdate('Y-m-d');
        if (Configuration::getGlobalValue('WELCOMAT_PRUNED') === $today) {
            return;
        }
        Db::getInstance()->execute('DELETE FROM `' . self::table() . "` WHERE `day` < '" . pSQL(self::cutoff()) . "'");
        Configuration::updateGlobalValue('WELCOMAT_PRUNED', $today);
    }
}
