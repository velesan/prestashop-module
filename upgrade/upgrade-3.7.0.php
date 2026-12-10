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
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Upgrade script 3.6.x → 3.7.0
 *
 * Changes:
 *  1. gk_terminal_pickup: `type` widened to 130 chars (now holds carrierName|serviceCode,
 *     e.g. "Globkurier Crossborder|PACKETA_POINT"), `code` to 64, new nullable `source`
 *     (list / search / map - where the customer picked the point). Idempotent.
 *  2. The 6 fixed pickup carriers (*Enabled / *Carrier) are migrated to the pickupCarriers
 *     list (PS carrier -> GK carrierName + serviceCode). Migrated rows keep their old cart
 *     type ('inpost', 'ruch', ...), so carts and orders saved before the upgrade read the
 *     same. Runs only once: an existing pickupCarriers list is never overwritten.
 *  3. The local pickup point dumps (PACZKOMAT.json, PACZKA_W_RUCHU.json) are deleted:
 *     points are now always fetched from the GK API.
 */
function upgrade_module_3_7_0($module)
{
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'gk_terminal_pickup';

    if ($db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
        if (!$db->execute(
            'ALTER TABLE `' . $table . '`
             MODIFY `type` VARCHAR(130) NOT NULL,
             MODIFY `code` VARCHAR(64) NOT NULL'
        )) {
            return false;
        }
        if (!$db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'source\'')) {
            if (!$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `source` VARCHAR(8) NULL DEFAULT NULL')) {
                return false;
            }
        }
    }

    $config = new Globkuriermodule\Common\Config();
    if (!is_array($config->pickupCarriers)) {
        $config->pickupCarriers = Globkuriermodule\Pickup\PickupCarriers::fromLegacyConfig($config);
        if (!$config->update(false)) {
            return false;
        }
    }

    foreach (['PACZKOMAT.json', 'PACZKA_W_RUCHU.json'] as $file) {
        $path = _PS_MODULE_DIR_ . $module->name . '/' . $file;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    $module->clearAllCaches();

    return true;
}
