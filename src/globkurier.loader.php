<?php
/**
 * 2007-2026 PrestaShop.
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2026 PrestaShop SA
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * International Registered Trademark & Property of PrestaShop SA
 */
if (!defined('_PS_VERSION_')) {
    exit;
}
require_once 'common/ServerErrorException.php';
require_once 'common/globkurier.config.php';
require_once 'common/globkurier.api.php';
require_once 'common/AccountCurrency.php';
require_once 'common/globkurier.logger.php';
require_once 'common/moduletabs.service.php';
require_once 'order/order.manager.php';
require_once 'order/order.model.php';
require_once 'terminalpickup/terminalpickup.manager.php';
require_once 'pickup/PickupCarriers.php';
require_once 'pickup/PointsService.php';
require_once 'Template/TemplateModel.php';
require_once 'Template/TemplateManager.php';

require_once 'addressspliter/AddressPart.php';
require_once 'addressspliter/AddressSplitter.php';
