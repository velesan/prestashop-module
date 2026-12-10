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

namespace Globkuriermodule\Pickup;

use Globkuriermodule\Common\Config;
use Globkuriermodule\Common\GlobkurierApi;
use Globkuriermodule\Common\Logger;
use Globkuriermodule\Common\ServerErrorException;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Server-side proxy for GET /v1/points used by the checkout widget.
 *
 * Calls go out with the shop's own x-auth-token (never exposed to the browser): without a
 * token GK applies a 60 requests/min limit per IP. The token is reused for 12 h (GK tokens
 * live 24 h), and an expired token is treated by GK as a guest without an error, so it is
 * renewed well before that. Results are cached for 1 h per search.
 */
class PointsService
{
    /** Nearest-point search radii in km: start small, widen only when needed */
    public const NEAREST_STEPS = [1, 2, 10];

    /** Points shown in the checkout list before the map */
    public const NEAREST_MIN = 5;

    private const CACHE_TTL = 3600;
    private const TOKEN_TTL = 43200;
    private const TOKEN_KEY = 'GLOBKURIER_POINTS_TOKEN';
    private const LOGIN_FAILED_KEY = 'GLOBKURIER_POINTS_LOGIN_FAILED';
    private const LOGIN_RETRY_AFTER = 600;
    private const MAX_POINTS = 300;

    /** @var Config */
    private $config;

    /** @var GlobkurierApi */
    private $api;

    public function __construct(Config $config)
    {
        $this->config = $config;
        $env = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
        $this->api = new GlobkurierApi($config->login, $config->password, $config->apiKey, $env);
    }

    /**
     * Nearest points around a post code: 1 km, then 2 km when fewer than 5 were found,
     * then 10 km only when there are still none (small towns), so the list is never empty
     * just because of a small radius.
     *
     * @param array $row pickup carrier row (PickupCarriers)
     * @param int $countryId GK country id
     * @param string $postCode
     * @param bool $cod
     *
     * @return array ['points' => array, 'distance' => int]
     */
    public function nearest(array $row, int $countryId, string $postCode, bool $cod): array
    {
        $points = [];
        $distance = self::NEAREST_STEPS[0];
        foreach (self::NEAREST_STEPS as $i => $step) {
            $distance = $step;
            $points = $this->search($row, $countryId, ['postCode' => $postCode, 'distance' => $step], $cod);
            $isLast = $i === count(self::NEAREST_STEPS) - 1;
            if ($isLast) {
                break;
            }
            // 2 km is the normal ceiling; 10 km is only a fallback for an empty list
            $nextIsFallback = self::NEAREST_STEPS[$i + 1] > 2;
            if ($nextIsFallback ? count($points) > 0 : count($points) >= self::NEAREST_MIN) {
                break;
            }
        }

        return ['points' => $points, 'distance' => $distance];
    }

    /**
     * One GET /v1/points call (cached).
     *
     * @param array $row pickup carrier row
     * @param int $countryId GK country id
     * @param array $criteria one of: postCode+distance, latitude+longitude+distance, filter
     * @param bool $cod only points accepting cash on delivery
     *
     * @return array normalized points, nearest first
     */
    public function search(array $row, int $countryId, array $criteria, bool $cod): array
    {
        $query = [
            'carrierName' => $row['carrierName'],
            'countryId' => $countryId,
            // Checkout picks where the customer collects the parcel
            'addressType' => 'receiver',
        ];
        // serviceCode picks Packeta's network for "Globkurier Crossborder"; for other
        // carriers it doesn't narrow the list
        if ($row['serviceCode'] !== '') {
            $query['serviceCode'] = $row['serviceCode'];
        }
        if (!empty($criteria['filter'])) {
            $query['filter'] = (string) $criteria['filter'];
        } elseif (isset($criteria['latitude'], $criteria['longitude'])) {
            // Rounded to ~1 km so map pans in the same area share a cache entry
            $query['latitude'] = round((float) $criteria['latitude'], 2);
            $query['longitude'] = round((float) $criteria['longitude'], 2);
        } elseif (!empty($criteria['postCode'])) {
            // GK geocodes an Irish Eircode only without the space; other countries don't mind
            $query['postCode'] = (string) preg_replace('/\s+/', '', (string) $criteria['postCode']);
        }
        // GK accepts an integer 1-50 (km) only; a fraction or any other value is a 400
        $query['distance'] = max(1, min(50, (int) (isset($criteria['distance']) ? $criteria['distance'] : 2)));
        if ($cod) {
            $query['isCashOnDeliveryAddonSelected'] = 'true';
        }

        $cacheFile = $this->getCacheFile($query);
        if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < self::CACHE_TTL) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $raw = $this->requestPoints($query);
        if ($raw === null) {
            return [];
        }

        $points = [];
        foreach (array_slice($raw, 0, self::MAX_POINTS) as $point) {
            if (is_array($point) && isset($point['id'])) {
                $points[] = self::normalize($point);
            }
        }

        @file_put_contents($cacheFile, json_encode($points));
        self::sweepCache();

        return $points;
    }

    /**
     * GK carriers that deliver to pickup points and support point search
     * (integration.points and POINT in deliveryTypes), for the config page. Cached 24 h.
     *
     * @return array<int, array{carrierName: string, logo: string, serviceCodes: string[]}>
     */
    public function getPointCarriers(): array
    {
        $cacheFile = $this->getCacheFile(['carriers' => 1]);
        if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < 86400) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && $cached) {
                return $cached;
            }
        }

        try {
            $response = $this->send('carriers', []);
        } catch (\Exception $e) {
            Logger::error('GK carriers: ' . $e->getMessage());

            return [];
        }
        $carriers = isset($response['json']['carriers']) && is_array($response['json']['carriers'])
            ? $response['json']['carriers']
            : [];

        $result = [];
        foreach ($carriers as $carrier) {
            $deliveryTypes = isset($carrier['deliveryTypes']) && is_array($carrier['deliveryTypes']) ? $carrier['deliveryTypes'] : [];
            if (empty($carrier['integration']['points']) || !in_array('POINT', $deliveryTypes, true) || empty($carrier['carrierName'])) {
                continue;
            }
            // serviceCodes come per zone ({domestic: [...], international: [...]}), null
            // meaning "no service variant"; flattened and deduplicated
            $codes = [];
            foreach (isset($carrier['serviceCodes']) && is_array($carrier['serviceCodes']) ? $carrier['serviceCodes'] : [] as $zoneCodes) {
                foreach (is_array($zoneCodes) ? $zoneCodes : [] as $code) {
                    if ($code !== null && $code !== '') {
                        $codes[(string) $code] = true;
                    }
                }
            }
            $result[] = [
                'carrierName' => (string) $carrier['carrierName'],
                'logo' => isset($carrier['logo']) ? (string) $carrier['logo'] : '',
                'serviceCodes' => array_keys($codes),
            ];
        }

        if ($result) {
            @file_put_contents($cacheFile, json_encode($result));
        }

        return $result;
    }

    /**
     * @param array $query
     *
     * @return array|null raw GK points, null on error
     */
    private function requestPoints(array $query): ?array
    {
        try {
            $response = $this->send('points', $query);
        } catch (\Exception $e) {
            Logger::error('GK points: ' . $e->getMessage());

            return null;
        }

        if ($response['code'] === 429) {
            Logger::error('GK points: rate limited (429) for ' . json_encode($query));

            return null;
        }
        if ($response['code'] < 200 || $response['code'] > 299 || !is_array($response['json'])) {
            Logger::error('GK points: HTTP ' . $response['code'] . ' for ' . json_encode($query) . ': ' . \Tools::substr($response['body'], 0, 300));

            return null;
        }

        return $response['json'];
    }

    /**
     * @param array $point raw GK point
     *
     * @return array
     */
    private static function normalize(array $point): array
    {
        return [
            'id' => (string) $point['id'],
            'type' => isset($point['type']) ? (string) $point['type'] : '',
            'name' => isset($point['name']) ? (string) $point['name'] : '',
            'address' => isset($point['address']) ? (string) $point['address'] : '',
            'city' => isset($point['city']) ? (string) $point['city'] : '',
            'postCode' => isset($point['postCode']) ? (string) $point['postCode'] : '',
            'openingHours' => isset($point['openingHours']) ? (string) $point['openingHours'] : '',
            'cod' => !empty($point['cashOnDeliveryAvailable']),
            'latitude' => isset($point['latitude']) ? (float) $point['latitude'] : null,
            'longitude' => isset($point['longitude']) ? (float) $point['longitude'] : null,
            'distance' => isset($point['distanceInMeters']) ? (int) $point['distanceInMeters'] : null,
        ];
    }

    /**
     * GET with the shop's token; as a guest when the account has no credentials or GK
     * rejects them (wrong password, logged out), so checkout keeps working. A failed login
     * is remembered for 10 minutes instead of being retried on every search.
     *
     * @throws \Exception when the request cannot be sent
     */
    private function send(string $path, array $query): array
    {
        $loginBlocked = (int) \Configuration::get(self::LOGIN_FAILED_KEY) > time() - self::LOGIN_RETRY_AFTER;
        if ($this->config->login && $this->config->password && !$loginBlocked) {
            try {
                $this->api->setToken($this->getCachedToken());
                $response = $this->api->request('GET', $path, $query);
                // request() logs in again on 401/403 - keep whatever token it ended up with
                $this->storeToken($this->api->getToken());

                return $response;
            } catch (ServerErrorException $e) {
                // Only rejected credentials block logging in; a GK outage or rate limit (5xx,
                // 429) on auth/login is retried with the next search
                if (in_array($e->getCode(), [400, 401, 403], true)) {
                    \Configuration::updateValue(self::LOGIN_FAILED_KEY, time());
                    Logger::error('GK points: login to the GlobKurier account failed, searching as a guest. Log in again on the module configuration page.');
                } else {
                    Logger::error('GK points: GlobKurier login unavailable (HTTP ' . $e->getCode() . '), searching as a guest this time.');
                }
            }
        }

        return $this->api->requestAsGuest('GET', $path, $query);
    }

    /**
     * @return string|null
     */
    private function getCachedToken(): ?string
    {
        $stored = json_decode((string) \Configuration::get(self::TOKEN_KEY), true);
        if (!is_array($stored) || empty($stored['token']) || empty($stored['time'])) {
            return null;
        }
        // Bound to the account and API environment it was issued for
        if (!isset($stored['owner']) || $stored['owner'] !== $this->getTokenOwner()) {
            return null;
        }
        if (time() - (int) $stored['time'] > self::TOKEN_TTL) {
            return null;
        }

        return (string) $stored['token'];
    }

    /**
     * @param string|null $token
     */
    private function storeToken(?string $token): void
    {
        if (!$token || $token === $this->getCachedToken()) {
            return;
        }
        \Configuration::updateValue(self::TOKEN_KEY, json_encode([
            'token' => $token,
            'time' => time(),
            'owner' => $this->getTokenOwner(),
        ]));
    }

    /**
     * @return string
     */
    private function getTokenOwner(): string
    {
        return md5($this->api->getBaseApiUrl() . '|' . $this->config->login);
    }

    /**
     * @param array $query
     *
     * @return string
     */
    private function getCacheFile(array $query): string
    {
        $dir = self::getCacheDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        ksort($query);

        return $dir . md5($this->api->getBaseApiUrl() . '?' . http_build_query($query)) . '.json';
    }

    /**
     * @return string the points cache folder
     */
    private static function getCacheDir(): string
    {
        return _PS_CACHE_DIR_ . 'globkuriermodule_points/';
    }

    /**
     * Every search writes its own file, so expired ones are removed now and then (about
     * once per 100 writes) to keep the folder from growing without limit. Files younger
     * than a day stay: the carriers list is cached that long.
     */
    private static function sweepCache(): void
    {
        if (mt_rand(1, 100) !== 1) {
            return;
        }
        foreach (glob(self::getCacheDir() . '*.json') ?: [] as $file) {
            if (time() - (int) @filemtime($file) > 86400) {
                @unlink($file);
            }
        }
    }

    /**
     * Removes the points cache folder (uninstall).
     */
    public static function clearCache(): void
    {
        $dir = self::getCacheDir();
        foreach (glob($dir . '*.json') ?: [] as $file) {
            @unlink($file);
        }
        if (is_dir($dir)) {
            @rmdir($dir);
        }
    }

    /**
     * Removes the token on uninstall / account change.
     */
    public static function forgetToken(): void
    {
        \Configuration::deleteByName(self::TOKEN_KEY);
        \Configuration::deleteByName(self::LOGIN_FAILED_KEY);
    }
}
