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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * PrestaShop carrier -> GlobKurier carrierName + serviceCode bindings for pickup points.
 *
 * One mechanism for every carrier with pickup points, in every country: the checkout
 * widget searches GET /v1/points by the bound carrierName + serviceCode. A row is keyed by
 * the carrier's id_reference, which survives carrier edits (PS creates a new id_carrier on
 * every save), so no remapping is needed in hookActionUpdateCarrier.
 *
 * Row: ['reference' => int, 'carrierName' => string, 'serviceCode' => string,
 *       'cod' => bool, 'type' => string]
 * 'type' is what gk_terminal_pickup.type stores for the cart: carrierName|serviceCode for
 * new rows, the old key ('inpost', 'ruch', ...) for rows migrated from the 6 fixed carriers,
 * so the order form keeps reading carts saved before the upgrade the same way.
 */
class PickupCarriers
{
    /** Old fixed carriers: config prefix => GK carrierName, cart type, COD */
    public const LEGACY = [
        'inPost' => ['carrierName' => 'inPost-Paczkomaty', 'type' => 'inpost', 'cod' => false],
        'inPostCOD' => ['carrierName' => 'inPost-Paczkomaty', 'type' => 'inpost', 'cod' => true],
        'paczkaRuch' => ['carrierName' => 'ORLEN Paczka', 'type' => 'ruch', 'cod' => false],
        'pocztex48owp' => ['carrierName' => 'Poczta Polska', 'type' => 'pocztex48owp', 'cod' => false],
        'dhlparcel' => ['carrierName' => 'DHL', 'type' => 'dhlparcel', 'cod' => false],
        'dpdpickup' => ['carrierName' => 'DPD', 'type' => 'dpdpickup', 'cod' => false],
    ];

    // carrierName|serviceCode must fit gk_terminal_pickup.type (130)
    private const MAX_NAME_LENGTH = 64;

    /**
     * Configured rows. Before the 3.7.0 upgrade has run (pickupCarriers still null),
     * they are derived from the old fixed-carrier settings on the fly.
     *
     * @param Config $config
     *
     * @return array<int, array>
     */
    public static function getRows(Config $config): array
    {
        if (!is_array($config->pickupCarriers)) {
            return self::fromLegacyConfig($config);
        }

        return self::sanitize($config->pickupCarriers);
    }

    /**
     * Current id_carrier => row, for active carriers only.
     *
     * @param Config $config
     *
     * @return array<int, array>
     */
    public static function getCarrierMap(Config $config): array
    {
        $map = [];
        foreach (self::getRows($config) as $row) {
            $carrier = \Carrier::getCarrierByReference((int) $row['reference']);
            if (!$carrier || !\Validate::isLoadedObject($carrier) || $carrier->deleted) {
                continue;
            }
            $map[(int) $carrier->id] = $row;
        }

        return $map;
    }

    /**
     * Row bound to the given (current) carrier id, or null.
     *
     * @param Config $config
     * @param int $carrierId
     *
     * @return array|null
     */
    public static function getRowForCarrier(Config $config, int $carrierId): ?array
    {
        $carrier = new \Carrier($carrierId);
        if (!\Validate::isLoadedObject($carrier)) {
            return null;
        }
        foreach (self::getRows($config) as $row) {
            if ((int) $row['reference'] === (int) $carrier->id_reference) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Builds rows from the old fixed-carrier settings (*Enabled / *Carrier).
     *
     * @param Config $config
     *
     * @return array<int, array>
     */
    public static function fromLegacyConfig(Config $config): array
    {
        $rows = [];
        $seen = [];
        foreach (self::LEGACY as $prefix => $legacy) {
            $enabled = $prefix . 'Enabled';
            $carrierProp = $prefix . 'Carrier';
            if (!property_exists($config, $enabled) || !property_exists($config, $carrierProp)) {
                continue;
            }
            if (!$config->$enabled || !(int) $config->$carrierProp) {
                continue;
            }
            $carrier = new \Carrier((int) $config->$carrierProp);
            if (!\Validate::isLoadedObject($carrier)) {
                continue;
            }
            $reference = (int) $carrier->id_reference;
            if (isset($seen[$reference])) {
                continue;
            }
            $seen[$reference] = true;
            $rows[] = [
                'reference' => $reference,
                'carrierName' => $legacy['carrierName'],
                'serviceCode' => '',
                'cod' => $legacy['cod'],
                'type' => $legacy['type'],
            ];
        }

        return $rows;
    }

    /**
     * JSON of the pickup carrier list as posted by the config page.
     *
     * @param mixed $posted Tools::getValue('config_pickupCarriers')
     *
     * @return string
     */
    public static function decodePosted($posted): string
    {
        $posted = trim((string) $posted);

        // The config page URL-encodes the JSON (see configApp.jquery.js); plain JSON is
        // still accepted from a page loaded before the update
        return strpos($posted, '%') === 0 ? rawurldecode($posted) : $posted;
    }

    /**
     * Validates rows coming from the config form (JSON) or storage. Drops invalid rows
     * and duplicate carriers (first one wins).
     *
     * @param mixed $rows array or JSON string
     *
     * @return array<int, array>
     */
    public static function sanitize($rows): array
    {
        if (is_string($rows)) {
            $rows = json_decode($rows, true);
        }
        if (!is_array($rows)) {
            return [];
        }

        $clean = [];
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $reference = isset($row['reference']) ? (int) $row['reference'] : 0;
            $carrierName = isset($row['carrierName']) ? trim((string) $row['carrierName']) : '';
            $serviceCode = isset($row['serviceCode']) ? trim((string) $row['serviceCode']) : '';
            if ($reference <= 0 || $carrierName === '' || isset($seen[$reference])) {
                continue;
            }
            if (\Tools::strlen($carrierName) > self::MAX_NAME_LENGTH || \Tools::strlen($serviceCode) > self::MAX_NAME_LENGTH) {
                continue;
            }
            $seen[$reference] = true;

            // A migrated row keeps its old type only while it still points at the same GK
            // carrier; re-bound to another carrier it becomes a regular row
            $type = isset($row['type']) ? trim((string) $row['type']) : '';
            if (!self::isLegacyType($type, $carrierName)) {
                $type = self::buildType($carrierName, $serviceCode);
            }

            $clean[] = [
                'reference' => $reference,
                'carrierName' => $carrierName,
                'serviceCode' => $serviceCode,
                'cod' => !empty($row['cod']) && $row['cod'] !== 'false',
                'type' => $type,
            ];
        }

        return $clean;
    }

    /**
     * @param string $carrierName
     * @param string $serviceCode
     *
     * @return string value stored in gk_terminal_pickup.type
     */
    public static function buildType(string $carrierName, string $serviceCode): string
    {
        return $carrierName . '|' . $serviceCode;
    }

    /**
     * @param string $type
     * @param string|null $carrierName when given, the old type must also belong to it
     *
     * @return bool
     */
    public static function isLegacyType(string $type, ?string $carrierName = null): bool
    {
        foreach (self::LEGACY as $legacy) {
            if ($legacy['type'] === $type && ($carrierName === null || $legacy['carrierName'] === $carrierName)) {
                return true;
            }
        }

        return false;
    }
}
