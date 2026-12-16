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
class AdminGlobkurierPlaceOrderController extends ModuleAdminController
{
    private $link;

    public function __construct()
    {
        $this->table = 'configuration';
        $this->display = 'view';
        $this->bootstrap = true;
        $this->meta_title = 'Zamawianie przesyłki globkurier';
        parent::__construct();
        $this->path = $this->path ? $this->path : _MODULE_DIR_ . $this->module->name;
        $this->link = new Link();
    }

    // @Override
    public function renderView()
    {
        $c = new Globkuriermodule\Common\Config();
        $gkApiEnv = isset($c->gkApiEnv) ? (int) $c->gkApiEnv : 1;
        $api = new Globkuriermodule\Common\GlobkurierApi($c->login, $c->password, $c->apiKey, $gkApiEnv);
        $moduleApiUrl = $this->link->getAdminLink('AdminGlobkurierPlaceOrder');
        $country_name = '';
        $sender_country_iso = $c->defaultCountryCode ? $c->defaultCountryCode : 'PL';

        if (!$api->isUserAuthorized()) {
            return $this->displayAuthFail();
        }

        $this->context->controller->addJqueryUI('ui.datepicker');
        // Angular removed; Vue/jQuery app will be added later.
        // Cache-busted with filemtime so browsers always pick up JS edits
        // immediately instead of serving a stale cached copy.
        $newParcelJsFile = _PS_MODULE_DIR_ . 'globkuriermodule/views/js/newParcelApp.jquery.js';
        $this->context->controller->addJS(
            $this->path . '/views/js/newParcelApp.jquery.js?v=' . (@filemtime($newParcelJsFile) ?: 1)
        );
        // $this->module is typed as Module; narrow it so static analysis sees the method
        if ($this->module instanceof Globkuriermodule) {
            $this->module->addTradeDocumentsAssets($this->context->controller);
        }

        if (!empty($c->defaultCountryCode)) {
            $sender_country_id = Country::getByIso($c->defaultCountryCode);
            $country_name = new Country($sender_country_id);
        }

        $lang = new Language((int) $this->context->cookie->id_lang);

        // Billing currency of the GK account: the form quotes in it (x-currency), so the
        // order is created and invoiced in the currency it was priced in
        $accountProfile = Globkuriermodule\Common\AccountCurrency::getProfile($api);
        $currencyPrecisions = Globkuriermodule\Common\AccountCurrency::getPrecisions(
            Globkuriermodule\Common\AccountCurrency::getCurrencies($api)
        );

        $tmgrAll = new Globkuriermodule\Template\TemplateManager();
        $allTemplatesArr = [];
        foreach ($tmgrAll->getAll() as $tmpl) {
            $allTemplatesArr[] = $tmpl->toArray();
        }

        $this->context->smarty->assign([
            'orderId' => Tools::getValue('order_id'),
            'moduleApiUrl' => $moduleApiUrl,
            'config' => $c,
            'token' => $api->getToken(),
            'globClientId' => $api->getClientId(),
            'gkApiBaseUrl' => $api->getBaseApiUrl(),
            'gkApiEnvIsTest' => ($gkApiEnv === 0),
            'service' => 'PICKUP',
            'iso_code' => $lang->iso_code,
            'sender_country_iso' => $sender_country_iso,
            // HEX flags neutralize <, >, ', ", & so this is safe to output as-is inside
            // a script tag in the template, without disabling Smarty's escaping there.
            'gk_all_templates_json' => json_encode($allTemplatesArr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
            'gkTradeDocsI18nTpl' => _PS_MODULE_DIR_ . 'globkuriermodule/views/templates/admin/trade_documents_i18n.tpl',
            'gkTradeDocsUrl' => $this->link->getAdminLink('AdminGlobkurierHistory'),
            'gkAccountCurrency' => $accountProfile ? $accountProfile['currency'] : '',
            'gkCurrencyPrecisionsJson' => json_encode($currencyPrecisions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
        ]);

        if (Tools::getValue('order_id')) {
            $order = new Order(Tools::getValue('order_id'));
            $customer = new Customer($order->id_customer);

            if (Tools::getValue('invoice_address')) {
                $adress = new Address($order->id_address_invoice);
            } else {
                $adress = new Address($order->id_address_delivery);
            }

            // Carrier chosen in the PrestaShop order
            $prestaCarrierId = !empty($order->id_carrier) ? (int) $order->id_carrier : null;
            $prestaCarrierName = null;
            $carrierLimits = ['max_weight' => 0, 'max_width' => 0, 'max_height' => 0, 'max_depth' => 0];
            if ($prestaCarrierId) {
                try {
                    if (class_exists('Carrier')) {
                        $carrier = new Carrier($prestaCarrierId);
                        if (Validate::isLoadedObject($carrier)) {
                            // PS creates a new record on every carrier edit — look up
                            // the current (non-deleted) version via id_reference
                            $currentId = (int) Db::getInstance()->getValue(
                                'SELECT id_carrier FROM ' . _DB_PREFIX_ . 'carrier
                                 WHERE id_reference = ' . (int) $carrier->id_reference . '
                                 AND deleted = 0
                                 ORDER BY id_carrier DESC'
                            );
                            if ($currentId && $currentId !== $prestaCarrierId) {
                                $current = new Carrier($currentId);
                                if (Validate::isLoadedObject($current)) {
                                    $carrier = $current;
                                }
                            }
                            if ($carrier->name !== '') {
                                $prestaCarrierName = $carrier->name;
                            }
                            $carrierLimits = [
                                'max_weight' => (float) $carrier->max_weight,
                                'max_width' => (float) $carrier->max_width,
                                'max_height' => (float) $carrier->max_height,
                                'max_depth' => (float) $carrier->max_depth,
                            ];
                        }
                    }
                } catch (Throwable $e) {
                    $prestaCarrierName = null;
                }
            }

            $country = new Country($adress->id_country);
            $receiver_country_iso = $country->iso_code ? $country->iso_code : 'PL';
            // State/province ISO code (e.g. "BC", "NY") - matched to GK's own state id in JS,
            // since GK uses different ids than PrestaShop
            $receiverStateIso = '';
            if ((int) $adress->id_state > 0) {
                $state = new State((int) $adress->id_state);
                $receiverStateIso = Validate::isLoadedObject($state) ? (string) $state->iso_code : '';
            }

            $tpm = new Globkuriermodule\TerminalPickup\TerminalPickupManager();

            $codeTerminal = null;
            $splitedAddress = null;
            $terminalPickup = $tpm->getByCartId($order->id_cart);
            $terminalType = null;
            if ($terminalPickup && is_array($terminalPickup)) {
                $codeTerminal = isset($terminalPickup['code']) ? $terminalPickup['code'] : null;
                $terminalType = isset($terminalPickup['type']) ? $terminalPickup['type'] : null;
            }
            if ($splitter = $this->getSplittedAddres($adress)) {
                $splitedAddress = [
                    'street' => $splitter->getStreet(),
                    'houseNumber' => $splitter->getHouseNumber(),
                    'apartmentNumber' => $splitter->getApartmentNumber(),
                ];
            }

            // Pick a template: first by PS carrier, then fall back to default
            $tmgr = new Globkuriermodule\Template\TemplateManager();
            $selectedTemplate = null;
            if ($prestaCarrierId) {
                $selectedTemplate = $tmgr->getByCarrierId($prestaCarrierId);
            }
            if (!$selectedTemplate) {
                $selectedTemplate = $tmgr->getDefault();
            }

            $orderProductsWeight = 0;
            $catalogProductsWeight = 0;
            $customsProducts = [];

            try {
                foreach ($order->getProducts() as $product) {
                    $orderProductsWeight += (float) $product['product_weight'] * (int) $product['product_quantity'];
                }
            } catch (Exception $e) {
            }
            if ($orderProductsWeight <= 0) {
                try {
                    foreach ($order->getProducts() as $product) {
                        $p = new Product((int) $product['product_id']);
                        $weight = Validate::isLoadedObject($p) ? (float) $p->weight : 0;
                        if (!empty($product['product_attribute_id'])) {
                            $combination = new Combination((int) $product['product_attribute_id']);
                            if (Validate::isLoadedObject($combination)) {
                                $weight += (float) $combination->weight;
                            }
                        }
                        $catalogProductsWeight += $weight * (int) $product['product_quantity'];
                    }
                } catch (Exception $e) {
                }
            }

            // Pre-fill the customs commodities list from the order's own line items
            // (name/quantity/unit price/weight), so the merchant only has to fill in
            // what PrestaShop doesn't know (composition, purpose, HS code) instead of
            // retyping every product from scratch.
            try {
                foreach ($order->getProducts() as $product) {
                    $unitWeight = (float) $product['product_weight'];
                    if ($unitWeight <= 0) {
                        $p = new Product((int) $product['product_id']);
                        $unitWeight = Validate::isLoadedObject($p) ? (float) $p->weight : 0;
                        if (!empty($product['product_attribute_id'])) {
                            $combination = new Combination((int) $product['product_attribute_id']);
                            if (Validate::isLoadedObject($combination)) {
                                $unitWeight += (float) $combination->weight;
                            }
                        }
                    }
                    // Rounded to GK's declaration precision (2 decimals for values,
                    // 3 for weights) - PS stores prices with 6 decimals, which would
                    // otherwise fail the Number{precision} check on every imported row.
                    $customsProducts[] = [
                        'name' => $product['product_name'],
                        'quantity' => (int) $product['product_quantity'],
                        'unitValue' => round((float) $product['product_price'], 2),
                        'unitWeight' => round($unitWeight, 3),
                    ];
                }
            } catch (Exception $e) {
            }

            $this->context->smarty->assign([
                'adress' => $adress,
                'splitedAddress' => $splitedAddress,
                'country' => $country,
                'customer' => $customer,
                'terminalCode' => $codeTerminal,
                'terminalType' => $terminalType,
                'receiver_country_iso' => $receiver_country_iso,
                'receiver_state_iso' => $receiverStateIso,
                'presta_carrier_id' => $prestaCarrierId,
                'presta_carrier_name' => $prestaCarrierName,
                'carrier_limits' => $carrierLimits,
                'order_products_weight' => $orderProductsWeight,
                'catalog_products_weight' => $catalogProductsWeight,
                'effective_products_weight' => max($orderProductsWeight, $catalogProductsWeight),
                'gk_order_products_json' => json_encode($customsProducts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
                'gk_customs_currencies_json' => json_encode($this->getCustomsCurrencies($order), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
                'selected_template' => $selectedTemplate ? $selectedTemplate->toArray() : null,
                'default_payment_type' => Globkuriermodule\Common\Config::normalizeLegacyPaymentType($c->defaultPaymentType),
            ]);
        } else {
            // No order — use the default template (if any)
            $tmgr = new Globkuriermodule\Template\TemplateManager();
            $selectedTemplate = $tmgr->getDefault();

            $this->context->smarty->assign([
                'adress' => [],
                'splitedAddress' => null,
                'country' => $country_name,
                'customer' => [],
                'terminalCode' => null,
                'terminalType' => null,
                'receiver_country_iso' => 'PL',
                'receiver_state_iso' => '',
                'presta_carrier_id' => null,
                'presta_carrier_name' => null,
                'carrier_limits' => ['max_weight' => 0, 'max_width' => 0, 'max_height' => 0, 'max_depth' => 0],
                'order_products_weight' => 0,
                'catalog_products_weight' => 0,
                'effective_products_weight' => 0,
                'gk_order_products_json' => '[]',
                'gk_customs_currencies_json' => json_encode($this->getCustomsCurrencies(null), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
                'selected_template' => $selectedTemplate ? $selectedTemplate->toArray() : null,
                'default_payment_type' => Globkuriermodule\Common\Config::normalizeLegacyPaymentType($c->defaultPaymentType),
            ]);
        }

        $urlRedirect = $_SERVER['HTTP_REFERER'];
        if (strpos($urlRedirect, 'view') === false) {
            $urlRedirect = $this->context->link->getAdminLink('AdminGlobkurierHistory');
        }

        $this->context->smarty->assign([
            'urlRedirect' => $urlRedirect,
        ]);

        return $this->module->display($this->path, 'views/templates/admin/new_parcel_page.tpl');
    }

    /**
     * Currencies for the customs declaration, in order of preference: the order's,
     * the shop's default, PLN. Each with the rate converting the order's item values
     * into it (null when PrestaShop cannot convert, e.g. PLN not installed) - the
     * declaration takes the first one GlobKurier offers (/customs/config).
     *
     * @return array<int, array{iso: string, rate: float|null}>
     */
    private function getCustomsCurrencies($order)
    {
        $orderCurrency = null;
        if ($order && Validate::isLoadedObject($order)) {
            $currency = new Currency((int) $order->id_currency);
            $orderCurrency = Validate::isLoadedObject($currency) ? $currency : null;
        }
        $defaultCurrency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
        $plnId = (int) Currency::getIdByIsoCode('PLN');
        $candidates = [
            $orderCurrency,
            Validate::isLoadedObject($defaultCurrency) ? $defaultCurrency : null,
            $plnId ? new Currency($plnId) : null,
        ];

        $result = [];
        foreach ($candidates as $candidate) {
            if (!$candidate || isset($result[$candidate->iso_code])) {
                continue;
            }
            $rate = null;
            if (!$orderCurrency || (int) $candidate->id === (int) $orderCurrency->id) {
                $rate = 1.0;
            } else {
                try {
                    $rate = round((float) Tools::convertPriceFull(1, $orderCurrency, $candidate), 6);
                } catch (Exception $e) {
                    $rate = null;
                }
            }
            $result[$candidate->iso_code] = ['iso' => (string) $candidate->iso_code, 'rate' => $rate ?: null];
        }
        if (!isset($result['PLN'])) {
            // GlobKurier's base currency, even when the shop doesn't have it installed
            $result['PLN'] = ['iso' => 'PLN', 'rate' => $orderCurrency && $orderCurrency->iso_code !== 'PLN' ? null : 1.0];
        }

        return array_values($result);
    }

    /**
     * Tries to split the street number/apartment number out of the address.
     * Also considers the address2 field, since some shops split the address
     * across two fields.
     *
     * @param Address $address - the address instance
     *
     * @return AddressSplitter\AddressSplitter|null null if the split failed
     */
    private function getSplittedAddres(Address $address)
    {
        $splitter = new AddressSplitter\AddressSplitter();
        if (!empty($address->address2) && $splitter->split($address->address1 . ' ' . $address->address2)) {
            return $splitter;
        }

        $splitter = new AddressSplitter\AddressSplitter();
        if ($splitter->split($address->address1)) {
            return $splitter;
        }

        return null;
    }

    // page informing the user they must log in first
    private function displayAuthFail()
    {
        $this->context->smarty->assign([
            'configureUrl' => $this->link->getAdminLink('AdminModules') . '&configure=' . $this->module->name,
        ]);

        if (version_compare(_PS_VERSION_, '1.6.0', '>=') === true) {
            return $this->module->display($this->path, 'views/templates/admin/auth_fail_v16.tpl');
        }

        return $this->module->display($this->path, 'views/templates/admin/auth_fail_v15.tpl');
    }

    // @Override
    public function postProcess()
    {
        return parent::postProcess();
    }

    /**
     * Skeleton method for logging shipment order XML requests
     * example URL: index.php?controller=AdminGlobkurierPlaceOrder&ajax=1&action=logXml
     *
     * @return bool the returned value is not significant
     */
    public function displayAjaxLogXml()
    {
        // $xml ends up holding the full contents of the file
        $xml = Tools::getValue('xmlRequest', null);

        $data = [
            'success' => Globkuriermodule\Common\Logger::xmlRequest($xml),
            'xml' => $xml,
        ];

        header('Content-Type: application/json');
        echo json_encode($data);

        return true;
    }

    /**
     * Skeleton method for retrieving shipment order logs
     * example URL: index.php?controller=AdminGlobkurierPlaceOrder&ajax=1&action=getLogs
     *
     * @return bool the returned value is not significant
     */
    public function displayAjaxGetLogs()
    {
        $logs = Globkuriermodule\Common\Logger::getLogs();
        $string = '';
        foreach ($logs as $log) {
            $string = $string . $log['id'] . ';' . $log['data'] . ';' . $log['type'] . ';' . $log['content'] . '\n';
        }

        header('Content-Type: application/csv');
        header('Content-Disposition: attachment; filename=log-globkurier.csv');
        header('Content-Length: ' . strlen($string));

        echo $string;

        return true;
    }

    /**
     * Skeleton method for logging server responses
     * example URL: index.php?controller=AdminGlobkurierPlaceOrder&ajax=1&action=logServerResponse
     *
     * @return bool the returned value is not significant
     */
    public function displayAjaxLogServerResponse()
    {
        // $content ends up holding the full contents of the file
        $content = Tools::getValue('serverResponse', null);

        $data = [
            'success' => Globkuriermodule\Common\Logger::serverResponse($content),
        ];

        header('Content-Type: application/json');
        echo json_encode($data);

        return true;
    }

    /**
     * Skeleton method for saving new courier orders to the database
     * example URL: index.php?controller=AdminGlobkurierPlaceOrder&ajax=1&action=addNewGlobOrder
     *
     * @return bool the returned value is not significant
     */
    public function displayAjaxAddNewGlobOrder()
    {
        // $data ends up holding the full contents of the file
        $data = Tools::getValue('data', null);
        $decode = json_decode($data, true);

        $order = new Globkuriermodule\Order\OrderModel();
        $order->gkId = $decode['gkId'];
        $order->hash = isset($decode['hash']) ? $decode['hash'] : '';
        $order->orderId = $decode['orderId'];
        $order->crateDate = $decode['crateDate'];
        $order->receiver = $decode['receiver'];
        $order->content = $decode['content'];
        $order->weight = $decode['weight'];
        $order->carrier = $decode['carrier'];
        $order->comments = $decode['comments'];
        $order->cod = $decode['cod'];
        $order->payment = $decode['payment'];
        $order->hasCustoms = !empty($decode['hasCustoms']);

        $om = new Globkuriermodule\Order\OrderManager();
        $success = $om->create($order);

        $trackingNumber = null;
        if ($success && !empty($order->hash)) {
            try {
                $c = new Globkuriermodule\Common\Config();
                $gkApiEnv = isset($c->gkApiEnv) ? (int) $c->gkApiEnv : 1;
                $api = new Globkuriermodule\Common\GlobkurierApi($c->login, $c->password, $c->apiKey, $gkApiEnv);
                $api->login();
                $response = $api->getOrder($order->hash, $order->gkId);
                $tn = isset($response['trackingNumber']) ? $response['trackingNumber'] : null;
                if ($tn !== null) {
                    $om->updateTrackingNumber($order->gkId, $tn);
                    $trackingNumber = $tn;
                }
            } catch (Exception $e) {
                // tracking not available yet — JS polling will fill it in
            }
        }

        $d = [
            'success' => $success,
            'trackingNumber' => $trackingNumber,
        ];

        header('Content-Type: application/json');
        echo json_encode($d);

        return true;
    }

    /**
     * Saves the shipment tracking number fetched by JS from /v1/order/tracking
     * example URL: index.php?controller=AdminGlobkurierPlaceOrder&ajax=1&action=saveTrackingNumber
     */
    public function displayAjaxSaveTrackingNumber()
    {
        $gkId = Tools::getValue('gkId');
        $trackingNumber = Tools::getValue('trackingNumber');
        $success = false;
        if ($gkId && $trackingNumber) {
            $om = new Globkuriermodule\Order\OrderManager();
            $success = $om->updateTrackingNumber($gkId, $trackingNumber);
        }
        header('Content-Type: application/json');
        echo json_encode(['success' => $success]);

        return true;
    }

    /**
     * Fresh billing currency of the GK account (no cache, logs in again on 401), checked
     * right before POST /order: an order is only created in the currency it was quoted in.
     */
    public function displayAjaxAccountCurrency()
    {
        $c = new Globkuriermodule\Common\Config();
        $gkApiEnv = isset($c->gkApiEnv) ? (int) $c->gkApiEnv : 1;
        $api = new Globkuriermodule\Common\GlobkurierApi($c->login, $c->password, $c->apiKey, $gkApiEnv);
        $currency = Globkuriermodule\Common\AccountCurrency::getCurrency($api, true);

        header('Content-Type: application/json');
        echo json_encode(['success' => $currency !== null, 'currency' => $currency]);

        return true;
    }
}
