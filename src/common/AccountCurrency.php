<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

namespace Globkuriermodule\Common;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Billing currency of the shop's GlobKurier account - the currency shipments are quoted in
 * (x-currency) and created and invoiced in.
 *
 * Read from GK (GET /user/profile), never stored in the database: the merchant can change
 * it in the GK panel at any time. A file cache (max. 60 s, per API environment and login)
 * spares the shipment form a profile call on every page; order creation reads it fresh.
 */
class AccountCurrency
{
    private const PROFILE_TTL = 60;
    private const CURRENCIES_TTL = 86400;

    /** Precision of GK's currencies, when GET /currencies does not answer */
    public const DEFAULT_PRECISIONS = [
        'PLN' => 2,
        'EUR' => 2,
        'USD' => 2,
        'GBP' => 2,
        'CZK' => 0,
        'HUF' => 0,
        'RON' => 2,
        'RUB' => 2,
    ];

    /**
     * Account profile: ['currency' => string, 'subAccount' => bool], or null when GK does
     * not answer. Cached up to 60 s; when GK fails, the last known profile is returned
     * (a stale currency beats none: without x-currency GK quotes in PLN). $fresh skips
     * the cache and that fallback - for order creation and the currency setting.
     *
     * @param GlobkurierApi $api
     * @param bool $fresh
     *
     * @return array|null
     */
    public static function getProfile(GlobkurierApi $api, $fresh = false)
    {
        $file = self::getCacheFile($api, 'profile');
        $cached = self::readCache($file);
        $cachedProfile = $cached && isset($cached['profile']['currency']) ? $cached['profile'] : null;
        if (!$fresh && $cachedProfile && time() - (int) $cached['time'] < self::PROFILE_TTL) {
            return $cachedProfile;
        }

        $profile = self::fetchProfile($api);
        if ($profile) {
            self::writeCache($file, ['time' => time(), 'profile' => $profile]);

            return $profile;
        }

        return $fresh ? null : $cachedProfile;
    }

    /**
     * Account currency, see getProfile().
     *
     * @param GlobkurierApi $api
     * @param bool $fresh
     *
     * @return string|null
     */
    public static function getCurrency(GlobkurierApi $api, $fresh = false)
    {
        $profile = self::getProfile($api, $fresh);

        return $profile ? $profile['currency'] : null;
    }

    /**
     * Drops the cached profile (after a currency change or a new account).
     *
     * @param GlobkurierApi $api
     */
    public static function forget(GlobkurierApi $api)
    {
        $file = self::getCacheFile($api, 'profile');
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * GK's currencies [['currency', 'name', 'precision']], cached 24 h. Falls back to the
     * last known list, then to the built-in one.
     *
     * @param GlobkurierApi $api
     *
     * @return array
     */
    public static function getCurrencies(GlobkurierApi $api)
    {
        $file = self::getCacheFile($api, 'currencies', false);
        $cached = self::readCache($file);
        if ($cached && !empty($cached['currencies']) && time() - (int) $cached['time'] < self::CURRENCIES_TTL) {
            return $cached['currencies'];
        }

        $list = [];
        try {
            $response = $api->getCurrencies();
            $rows = isset($response['json']['currencies']) && is_array($response['json']['currencies'])
                ? $response['json']['currencies']
                : [];
            foreach ($rows as $row) {
                $code = GlobkurierApi::normalizeCurrency(isset($row['currency']) ? $row['currency'] : '');
                if ($code) {
                    $list[] = [
                        'currency' => $code,
                        'name' => isset($row['name']) ? (string) $row['name'] : $code,
                        'precision' => isset($row['precision']) ? (int) $row['precision'] : 2,
                    ];
                }
            }
        } catch (\Exception $e) {
            Logger::error('GK currencies: ' . $e->getMessage());
        }

        if ($list) {
            self::writeCache($file, ['time' => time(), 'currencies' => $list]);

            return $list;
        }
        if ($cached && !empty($cached['currencies'])) {
            return $cached['currencies'];
        }

        $list = [];
        foreach (self::DEFAULT_PRECISIONS as $code => $precision) {
            $list[] = ['currency' => $code, 'name' => $code, 'precision' => $precision];
        }

        return $list;
    }

    /**
     * Currency => decimal places, for formatting amounts.
     *
     * @param array $currencies see getCurrencies()
     *
     * @return array
     */
    public static function getPrecisions(array $currencies)
    {
        $precisions = self::DEFAULT_PRECISIONS;
        foreach ($currencies as $row) {
            $precisions[$row['currency']] = (int) $row['precision'];
        }

        return $precisions;
    }

    /**
     * Pre-paid balance per currency, as GK keeps it (no conversion): currency => amount.
     * GET /user/stats with x-currency = $currency lists that currency first in
     * prepaidBalance.values[]; older GK answers prepaidBalance.value/currency.
     *
     * @param GlobkurierApi $api
     * @param string|null $currency
     *
     * @return array|null null when GK does not answer
     */
    public static function getPrepaidBalances(GlobkurierApi $api, $currency)
    {
        $previous = $api->getCurrency();
        $api->setCurrency($currency);
        try {
            $stats = $api->getUserStats();
        } catch (\Exception $e) {
            Logger::error('GK user stats: ' . $e->getMessage());

            return null;
        } finally {
            $api->setCurrency($previous);
        }

        $balance = isset($stats['prepaidBalance']) && is_array($stats['prepaidBalance']) ? $stats['prepaidBalance'] : [];
        $rows = isset($balance['values']) && is_array($balance['values']) ? $balance['values'] : [$balance];
        $balances = [];
        foreach ($rows as $row) {
            $code = is_array($row) ? GlobkurierApi::normalizeCurrency(isset($row['currency']) ? $row['currency'] : '') : null;
            if ($code && isset($row['value']) && is_numeric($row['value'])) {
                $balances[$code] = (float) $row['value'];
            }
        }

        return $balances;
    }

    /**
     * @param GlobkurierApi $api
     *
     * @return array|null
     */
    private static function fetchProfile(GlobkurierApi $api)
    {
        // One retry on a transient failure (no answer, 5xx, 429); request() itself logs
        // in again on 401/403
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            try {
                $response = $api->getProfile();
            } catch (\Exception $e) {
                Logger::error('GK profile: ' . $e->getMessage());
                continue;
            }
            if ($response['code'] >= 200 && $response['code'] < 300 && is_array($response['json'])) {
                $currency = GlobkurierApi::normalizeCurrency(
                    isset($response['json']['currency']) ? $response['json']['currency'] : ''
                );
                if (!$currency) {
                    Logger::error('GK profile: no supported currency in the profile');

                    return null;
                }

                return ['currency' => $currency, 'subAccount' => self::isSubAccount($response['json'])];
            }
            Logger::error('GK profile: HTTP ' . $response['code']);
            if ($response['code'] < 500 && $response['code'] !== 429) {
                return null;
            }
        }

        return null;
    }

    /**
     * A subaccount's role(s) contain SUB_USER: its currency is set by the main account.
     *
     * @param array $profile
     *
     * @return bool
     */
    private static function isSubAccount(array $profile)
    {
        $roles = [];
        foreach (['role', 'roles'] as $key) {
            if (isset($profile[$key])) {
                $roles = array_merge($roles, is_array($profile[$key]) ? $profile[$key] : [$profile[$key]]);
            }
        }
        foreach ($roles as $role) {
            if (is_scalar($role) && stripos((string) $role, 'SUB_USER') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param GlobkurierApi $api
     * @param string $kind
     * @param bool $perAccount false for public data (same for every account)
     *
     * @return string
     */
    private static function getCacheFile(GlobkurierApi $api, $kind, $perAccount = true)
    {
        $dir = _PS_CACHE_DIR_ . 'globkuriermodule_currency/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir . $kind . '_' . md5($api->getBaseApiUrl() . '|' . ($perAccount ? (string) $api->getLogin() : '')) . '.json';
    }

    /**
     * @param string $file
     *
     * @return array|null
     */
    private static function readCache($file)
    {
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) && isset($data['time']) ? $data : null;
    }

    /**
     * @param string $file
     * @param array $data
     */
    private static function writeCache($file, array $data)
    {
        @file_put_contents($file, json_encode($data), LOCK_EX);
    }
}
