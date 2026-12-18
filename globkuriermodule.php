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

use Globkuriermodule\Common\Config;
use Globkuriermodule\Common\ModuleTabs;

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once 'src/globkurier.loader.php';

class Globkuriermodule extends Module
{
    protected $config_form = false;

    protected $link;

    private $payments = [
        1 => 'Przelew bankowy',
        2 => 'Płatność online',
        3 => 'Konto pre-paid',
        4 => 'Faktura zbiorcza (przelew bankowy - odroczony termin płatności)',
        5 => 'Płatność gotówką',
        6 => 'Płatność gotówką przy doręczeniu',
        7 => '-',
        8 => 'Bon',
        9 => 'Konto pre-paid (faktura zbiorcza)',
    ];

    public function __construct()
    {
        $this->name = 'globkuriermodule';
        $this->tab = 'shipping_logistics';
        $this->version = '3.8.0';
        $this->author = 'GlobKurier.pl';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->module_key = '82d29cc1292216aeeb640e446d32c5ea';

        parent::__construct();

        $this->displayName = $this->l('Globkurier integration');
        $this->description = $this->l('Official Globkurier integrationmodule for sending parcels');
        $this->ps_versions_compliancy = ['min' => '1.7.7.0', 'max' => _PS_VERSION_];
        $this->link = new Link();
    }

    /**
     * Don't forget to create update methods if needed:
     * http://doc.prestashop.com/display/PS16/Enabling+the+Auto-Update
     */
    public function install()
    {
        Configuration::updateValue('GLOBKURIER2_LIVE_MODE', false);
        require_once __DIR__ . '/sql/install.php';
        ModuleTabs::install();

        $result = parent::install()
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayBackOfficeHeader')
            && $this->registerHook('displayAdminAfterHeader')
            && $this->registerHook('displayCarrierList')
            && $this->registerHook('displayAfterCarrier')
            && $this->registerHook('displayCarrierExtraContent')
            && $this->registerHook('displayAdminOrderMainBottom')
            && $this->registerHook('actionUpdateCarrier')
            && $this->registerHook('actionAdminOrdersTrackingNumberUpdate');

        // Fresh install and "Reset" (BO Modules list) both call install() - without
        // this, newly registered hooks and compiled admin templates can stay stale
        // the same way they did on the 3.4.0 upgrade path (see clearAllCaches()).
        $this->clearAllCaches();

        return $result;
    }

    /**
     * Clears every cache layer that can otherwise serve a stale compiled template,
     * combined CSS/JS, or the hook<->module association list right after install,
     * reset or upgrade. Called from here and from upgrade/upgrade-3.4.0.php.
     */
    public function clearAllCaches()
    {
        // From PS 1.7.7+, back office pages are increasingly rendered via Symfony, so a
        // full Tools::clearAllCache() (Smarty + XML + Symfony/Sf2 + media cache) is
        // needed. Below that, the legacy Smarty-only cache is enough and cheaper - both
        // ultimately call Tools::clearCompile($smarty), which flushes compiled .tpl PHP.
        if (Tools::version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            Tools::clearAllCache();
        } else {
            Tools::clearSmartyCache();
        }

        // Hook::getHookModuleList() caches the full hook<->module association list under
        // 'hook_module_list' and reads it straight from Cache::retrieve() if present, so
        // a freshly registerHook()'d hook can stay invisible until this is cleared - even
        // though the row already exists in ps_hook_module.
        Cache::clean('*');

        // CCC (Combine, Compress and Cache) cache - combined/minified CSS & JS files
        // stored under themes/<theme>/cache/. Not touched by the calls above.
        Media::clearCache();

        // Invalidate OPcache for this file so the server loads updated PHP immediately
        // instead of serving stale bytecode.
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate(__FILE__, true);
        }
    }

    public function uninstall()
    {
        Configuration::deleteByName('GLOBKURIER2_LIVE_MODE');
        Configuration::deleteByName('GLOBKURIER_GITHUB_LATEST_VER');
        Configuration::deleteByName('GLOBKURIER_GITHUB_CACHE_TIME');
        Globkuriermodule\Pickup\PointsService::forgetToken();
        Globkuriermodule\Pickup\PointsService::clearCache();
        ModuleTabs::uninstall();
        // include(dirname(__FILE__).'/sql/uninstall.php');
        Config::purge();

        return parent::uninstall();
    }

    /**
     * Load the configuration form
     */
    public function getContent()
    {
        // AJAX handler for template operations (does not require HTML rendering)
        $ajaxAction = Tools::getValue('ajax_action');
        if ($ajaxAction) {
            $this->handleTemplateAjax($ajaxAction);

            return '';
        }

        // One-time Smarty compile-cache clear after 3.4.0 upgrade.
        // In production PS compile_check=false, so new .tpl files are never
        // picked up until the compile directory is flushed.
        if (!Configuration::get('GK_SMARTY_CLEARED_340')) {
            if (method_exists($this->context->smarty, 'clearCompiledTemplate')) {
                $this->context->smarty->clearCompiledTemplate();
            }
            Configuration::updateValue('GK_SMARTY_CLEARED_340', 1);
        }

        $config = new Config();
        if (Tools::getValue('action') == 'updateConfig' && $this->validateConfigFields()) {
            // A login attempt (password posted) is checked with GlobKurier before anything
            // is saved: wrong credentials must neither replace working ones nor end in a
            // silent return to the login form
            $loginError = $this->checkPostedCredentials($config);
            if ($loginError !== null) {
                $this->context->cookie->__set('gk_login_attempt', (string) Tools::getValue('config_login'));
                $this->context->cookie->write();
                Tools::redirectAdmin(
                    $this->context->link->getAdminLink('AdminModules')
                    . '&configure=' . $this->name
                    . '&token=' . Tools::getAdminTokenLite('AdminModules')
                    . '&gk_login_error=' . $loginError
                );
            }

            $return = $config->update();
            // New credentials or API environment: drop the checkout's cached token and
            // a remembered failed login
            Globkuriermodule\Pickup\PointsService::forgetToken();

            // Redirect (Post/Redirect/Get) instead of rendering the result of this POST
            // directly: otherwise the browser's history entry for this page IS the POST,
            // and any later reload (a normal F5, or our own AJAX logout calling
            // window.location.reload()) resubmits it - which, for the login form
            // specifically, silently logs the user back in with the same credentials
            // right after they just logged out.
            Tools::redirectAdmin(
                $this->context->link->getAdminLink('AdminModules')
                . '&configure=' . $this->name
                . '&token=' . Tools::getAdminTokenLite('AdminModules')
                . '&gk_saved=' . ($return ? '1' : '0')
            );
        }

        $loginError = Tools::getValue('gk_login_error');
        if ($loginError === 'credentials') {
            $this->context->smarty->assign([
                'error_info' => $this->l('Wrong GlobKurier e-mail or password.'),
            ]);
        } elseif ($loginError === 'connection') {
            $this->context->smarty->assign([
                'error_info' => $this->l('Could not connect to GlobKurier to check the login details. Try again in a moment.'),
            ]);
        }
        // E-mail typed in the failed attempt, shown again in the login form
        $loginAttempt = (string) $this->context->cookie->__get('gk_login_attempt');
        if ($loginAttempt !== '') {
            $this->context->cookie->__unset('gk_login_attempt');
            $this->context->cookie->write();
        }

        if (Tools::getValue('gk_saved') === '1') {
            $this->context->smarty->assign([
                'success' => $this->l('The module settings have been saved correctly.'),
            ]);
        } elseif (Tools::getValue('gk_saved') === '0') {
            $this->context->smarty->assign([
                'error_info' => $this->l('An error occurred while saving the settings. Try again.'),
            ]);
        }

        $gkApiEnv = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
        $api = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, $gkApiEnv);
        $gkIsAuthenticated = $api->isUserAuthorized();

        $this->context->smarty->assign([
            'config' => $config,
            'submited' => Tools::getValue('action') == 'updateConfig' ? true : false,
            'newParcelPageLink' => $this->link->getAdminLink('AdminGlobkurierPlaceOrder'),
            'baseurl' => $this->_path,
            'gkIsAuthenticated' => $gkIsAuthenticated,
            'gk_login_attempt' => $loginError ? $loginAttempt : '',
        ]);

        $carriers = [];
        $countries = [];
        $latestVersion = null;
        $currentPaymentId = 0;
        $gkPrepaidBalance = null;
        $gkCurrency = null;

        $gkPointCarriers = [];
        if ($gkIsAuthenticated) {
            $carriers = Carrier::getCarriers($this->context->language->id);
            $gkPointCarriers = (new Globkuriermodule\Pickup\PointsService($config))->getPointCarriers();
            $countries = $api->getCountries();
            $latestVersion = $this->getLatestGithubVersion();
            $currentPaymentId = Config::normalizeLegacyPaymentType($config->defaultPaymentType);

            // Default payment type here means how the merchant settles shipping costs
            // with GlobKurier (pre-paid balance vs. deferred collective invoice) — not
            // the per-shipment payment methods shown on the order form. So we show the
            // account's actual pre-paid balance right next to that choice, in the
            // account's billing currency (other currencies listed separately).
            $gkCurrency = $this->getCurrencySettings($api);
            $gkPrepaidBalance = $gkCurrency['balanceText'];
        }

        $gkTemplatesArr = [];
        try {
            $tm = new Globkuriermodule\Template\TemplateManager();
            foreach ($tm->getAll() as $tmpl) {
                $gkTemplatesArr[] = $tmpl->toArray();
            }
        } catch (Exception $e) {
            // Table doesn't exist yet — run upgrade via PS panel
        }

        $orderStatuses = OrderState::getOrderStates($this->context->language->id);

        $configAjaxUrl = $this->context->link->getAdminLink('AdminModules')
            . '&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');

        $this->context->smarty->assign([
            'countries' => $countries,
            'carriers' => $carriers,
            'gkApiBaseUrl' => $api->getBaseApiUrl(),
            'gkApiBaseUrlProd' => Globkuriermodule\Common\GlobkurierApi::API_BASE_PROD,
            'gkApiBaseUrlTest' => Globkuriermodule\Common\GlobkurierApi::API_BASE_TEST,
            'moduleVersion' => $this->version,
            'gk_latestVersion' => $latestVersion,
            'gk_updateAvailable' => $latestVersion && version_compare($latestVersion, $this->version, '>'),
            'gk_githubReleaseUrl' => 'https://github.com/velesan/prestashop-module/releases/latest',
            'gk_currentPaymentId' => $currentPaymentId,
            'gk_prepaidBalance' => $gkPrepaidBalance,
            'gk_currency' => $gkCurrency,
            'gk_currency_json' => $gkCurrency ? json_encode([
                'accountCurrency' => $gkCurrency['accountCurrency'],
                'balances' => $gkCurrency['balances'],
                'precisions' => $gkCurrency['precisions'],
            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) : '',
            // HEX flags neutralize <, >, ', ", & so this is safe to output as-is inside
            // a script tag in the template, without disabling Smarty's escaping there.
            'gk_templates_json' => json_encode($gkTemplatesArr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
            'gk_template_count' => count($gkTemplatesArr),
            'configAjaxUrl' => $configAjaxUrl,
            'orderStatuses' => $orderStatuses,
            'gk_pickup_carriers_json' => json_encode(
                Globkuriermodule\Pickup\PickupCarriers::getRows($config),
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
            ),
            'gk_point_carriers_json' => json_encode($gkPointCarriers, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
            'gk_ps_carriers_json' => json_encode(array_map(static function (array $carrier): array {
                return [
                    'reference' => (int) $carrier['id_reference'],
                    'name' => (string) $carrier['name'],
                    'active' => (bool) $carrier['active'],
                ];
            }, $carriers), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
        ]);
        // Load jQuery-based config page script (Angular removed).
        // Cache-busted with filemtime so browsers always pick up JS edits
        // immediately instead of serving a stale cached copy.
        $configJsFile = _PS_MODULE_DIR_ . 'globkuriermodule/views/js/configApp.jquery.js';
        $this->context->controller->addJS(
            $this->_path . '/views/js/configApp.jquery.js?v=' . (@filemtime($configJsFile) ?: $this->version)
        );
        if (version_compare(_PS_VERSION_, '1.6.0', '>=') === true) {
            return $this->display(__FILE__, 'views/templates/admin/config_page_v16.tpl');
        }

        return $this->display(__FILE__, 'views/templates/admin/config_page_v15.tpl');
    }

    /**
     * Handles AJAX requests from the config page (templates).
     * Sends JSON and terminates execution.
     *
     * @param string $action
     */
    /**
     * Headers of a direct GK call with amounts: x-currency = the account's billing currency
     * (without it GK prices in PLN).
     *
     * @param Globkuriermodule\Common\GlobkurierApi $api
     * @param string|null $token
     *
     * @return array
     */
    private function getGkMoneyHeaders($api, $token)
    {
        $headers = ['x-auth-token: ' . $token, 'accept-language: pl'];
        $currency = Globkuriermodule\Common\AccountCurrency::getCurrency($api);
        if ($currency) {
            $headers[] = 'x-currency: ' . $currency;
        }

        return $headers;
    }

    /**
     * Data of the "Billing currency" settings: account currency (fresh), GK's currencies,
     * subaccount flag and the pre-paid balance per currency.
     *
     * @param Globkuriermodule\Common\GlobkurierApi $api
     *
     * @return array
     */
    private function getCurrencySettings($api)
    {
        $profile = Globkuriermodule\Common\AccountCurrency::getProfile($api, true);
        $currencies = Globkuriermodule\Common\AccountCurrency::getCurrencies($api);
        $precisions = Globkuriermodule\Common\AccountCurrency::getPrecisions($currencies);
        $accountCurrency = $profile ? $profile['currency'] : null;
        $balances = Globkuriermodule\Common\AccountCurrency::getPrepaidBalances($api, $accountCurrency);

        $balanceText = null;
        if ($balances !== null) {
            // Older GK (one value) names its currency; a missing currency means 0
            $shownCurrency = $accountCurrency ?: (string) key($balances);
            if ($shownCurrency !== '') {
                $balanceText = $this->formatGkAmount(
                    isset($balances[$shownCurrency]) ? $balances[$shownCurrency] : 0,
                    $shownCurrency,
                    $precisions
                );
            }
        }

        return [
            'accountCurrency' => $accountCurrency,
            'subAccount' => $profile ? (bool) $profile['subAccount'] : false,
            'currencies' => $currencies,
            'precisions' => $precisions,
            'balances' => $balances === null ? null : (object) $balances,
            'balanceText' => $balanceText,
        ];
    }

    /**
     * @param float $amount
     * @param string $currency
     * @param array $precisions
     *
     * @return string
     */
    private function formatGkAmount($amount, $currency, array $precisions)
    {
        $decimals = isset($precisions[$currency]) ? (int) $precisions[$currency] : 2;

        return number_format((float) $amount, $decimals, ',', ' ') . ' ' . $currency;
    }

    /**
     * PATCH /user/currency for the whole GK account, then the fresh balance. A subaccount
     * may not change it (its main account does).
     */
    private function ajaxSetAccountCurrency()
    {
        $config = new Config();
        $gkApiEnv = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
        $api = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, $gkApiEnv);
        $currency = Globkuriermodule\Common\GlobkurierApi::normalizeCurrency(Tools::getValue('currency'));
        if (!$currency) {
            echo json_encode(['success' => false, 'error' => $this->l('Choose one of the listed currencies.')]);

            return;
        }

        $profile = Globkuriermodule\Common\AccountCurrency::getProfile($api, true);
        if (!$profile) {
            echo json_encode(['success' => false, 'error' => $this->l('We could not read your Globkurier account. Please try again in a moment.')]);

            return;
        }
        if ($profile['subAccount']) {
            echo json_encode(['success' => false, 'error' => $this->l('The billing currency is changed by the owner of the main Globkurier account.')]);

            return;
        }

        if ($profile['currency'] !== $currency) {
            $response = $api->setAccountCurrency($currency);
            if ($response['code'] < 200 || $response['code'] > 299) {
                $body = is_array($response['json']) ? $response['json'] : [];
                $message = isset($body['message']) && is_string($body['message']) ? $body['message']
                    : (isset($body['general'][0]) && is_string($body['general'][0]) ? $body['general'][0] : 'HTTP ' . $response['code']);
                Globkuriermodule\Common\Logger::error('GK currency change to ' . $currency . ': ' . $message);
                echo json_encode(['success' => false, 'error' => $this->l('Globkurier did not change the currency:') . ' ' . $message]);

                return;
            }
        }

        Globkuriermodule\Common\AccountCurrency::forget($api);
        $settings = $this->getCurrencySettings($api);
        echo json_encode([
            'success' => true,
            'accountCurrency' => $settings['accountCurrency'],
            'balances' => $settings['balances'],
        ]);
    }

    private function handleTemplateAjax($action)
    {
        header('Content-Type: application/json; charset=utf-8');

        $tm = new Globkuriermodule\Template\TemplateManager();

        try {
            switch ($action) {
                case 'getTemplates':
                    $result = [];
                    foreach ($tm->getAll() as $t) {
                        $result[] = $t->toArray();
                    }
                    echo json_encode(['success' => true, 'templates' => $result]);
                    break;

                case 'saveTemplate':
                    $name = trim((string) Tools::getValue('name', ''));
                    if ($name === '') {
                        echo json_encode(['success' => false, 'error' => 'Brak nazwy szablonu']);
                        break;
                    }
                    $id = (int) Tools::getValue('id_template', 0);
                    if ($id) {
                        $t = $tm->getById($id);
                        if (!$t) {
                            echo json_encode(['success' => false, 'error' => 'Nie znaleziono szablonu']);
                            break;
                        }
                    } else {
                        $t = new Globkuriermodule\Template\TemplateModel();
                    }
                    $len = Tools::getValue('length', '');
                    $wid = Tools::getValue('width', '');
                    $hei = Tools::getValue('height', '');
                    $wei = Tools::getValue('weight', '');
                    $car = Tools::getValue('ps_carrier_id', '');
                    $pkgList = (string) Tools::getValue('package_list', 'PARCEL');
                    $collType = (string) Tools::getValue('collection_type', '');
                    $delType = (string) Tools::getValue('delivery_type', '');
                    $t->name = $name;
                    $t->packageList = in_array($pkgList, ['PARCEL', 'DOX', 'LONG_PARCEL', 'PALLET'], true) ? $pkgList : 'PARCEL';
                    $t->collectionType = in_array($collType, ['PICKUP', 'POINT'], true) ? $collType : null;
                    $t->deliveryType = in_array($delType, ['PICKUP', 'POINT'], true) ? $delType : null;
                    $t->length = $len !== '' ? (float) $len : null;
                    $t->width = $wid !== '' ? (float) $wid : null;
                    $t->height = $hei !== '' ? (float) $hei : null;
                    $t->weight = $wei !== '' ? (float) $wei : null;
                    $t->quantity = max(1, (int) Tools::getValue('quantity', 1));
                    $cont = Tools::getValue('contents', '');
                    $t->contents = $cont !== '' ? (string) $cont : null;
                    // No UI control for this anymore — the Payments tab's global
                    // default is enough (see new_parcel_page.tpl's fallback chain).
                    // Existing templates keep whatever value they already had.
                    $t->isDefault = Tools::getValue('is_default', 0) ? 1 : 0;
                    $t->psCarrierId = $car !== '' ? (int) $car : null;
                    $sc = (string) Tools::getValue('sender_country', 'PL');
                    $rc = (string) Tools::getValue('recipient_country', 'PL');
                    $t->senderCountry = preg_match('/^[A-Z]{2}$/', $sc) ? $sc : 'PL';
                    $t->recipientCountry = preg_match('/^[A-Z]{2}$/', $rc) ? $rc : 'PL';
                    $gpid = Tools::getValue('gk_product_id', '');
                    $t->gkProductId = ($gpid !== '' && is_numeric($gpid)) ? (int) $gpid : null;
                    $addonsJson = Tools::getValue('gk_addons', '');
                    $t->gkAddons = ($addonsJson !== '') ? (string) $addonsJson : null;
                    $ok = $id ? $tm->update($t) : $tm->create($t);
                    echo json_encode(['success' => $ok, 'id_template' => $t->idTemplate]);
                    break;

                case 'deleteTemplate':
                    $id = (int) Tools::getValue('id_template', 0);
                    echo json_encode(['success' => $id ? $tm->delete($id) : false]);
                    break;

                case 'setDefaultTemplate':
                    $id = (int) Tools::getValue('id_template', 0);
                    echo json_encode(['success' => $id ? $tm->setDefault($id) : false]);
                    break;

                case 'gkLogout':
                    $config = new Config();
                    $config->login = '';
                    $config->password = '';
                    $ok = $config->update(false);
                    echo json_encode(['success' => $ok]);
                    break;

                case 'setApiEnv':
                    $envValue = Tools::getValue('config_gkApiEnv');
                    if ($envValue !== '0' && $envValue !== '1') {
                        echo json_encode(['success' => false, 'error' => 'Invalid environment value']);
                        break;
                    }
                    $config = new Config();
                    $config->gkApiEnv = $envValue;
                    $ok = $config->update(false);

                    // Country ID reference data is fetched per-environment and cached
                    // to a file with a 7-day TTL (see getGkCountriesMap()). Test and
                    // production may map ISO codes to different internal IDs, so the
                    // stale cache must not survive an environment switch.
                    $countriesMapFile = _PS_MODULE_DIR_ . 'globkuriermodule/countries_map.json';
                    if (file_exists($countriesMapFile)) {
                        @unlink($countriesMapFile);
                    }

                    $envApi = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, (int) $envValue);
                    echo json_encode([
                        'success' => $ok,
                        'env' => (int) $envValue,
                        'baseUrl' => $envApi->getBaseApiUrl(),
                    ]);
                    break;

                case 'setAccountCurrency':
                    $this->ajaxSetAccountCurrency();
                    break;

                case 'syncTemplates':
                    $config = new Config();
                    $gkApiEnvSync = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
                    $api = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, $gkApiEnvSync);
                    if (!$api->isUserAuthorized()) {
                        echo json_encode(['success' => false, 'error' => 'Błąd autoryzacji']);
                        break;
                    }
                    $isoToIdSync = $this->getGkCountriesMap($config);
                    $idToIsoSync = array_flip($isoToIdSync);
                    $list = $api->getTemplates();
                    $stats = $tm->syncFromApi($list, $idToIsoSync);
                    echo json_encode(['success' => true] + $stats);
                    break;

                case 'getProducts':
                    $config = new Config();
                    $gkApiEnvProd = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
                    $api = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, $gkApiEnvProd);
                    if (!$api->isUserAuthorized()) {
                        echo json_encode(['success' => false, 'services' => []]);
                        break;
                    }
                    $token = $api->getToken();
                    $senderIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) Tools::getValue('sender_country', 'PL')));
                    $receiverIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) Tools::getValue('recipient_country', 'PL')));
                    $isoToId = $this->getGkCountriesMap($config);
                    $senderCountryId = isset($isoToId[$senderIso]) ? $isoToId[$senderIso] : 1;
                    $receiverCountryId = isset($isoToId[$receiverIso]) ? $isoToId[$receiverIso] : 1;
                    $queryParams = [
                        'senderCountryId' => $senderCountryId,
                        'receiverCountryId' => $receiverCountryId,
                        'length' => (float) Tools::getValue('length', 0),
                        'width' => (float) Tools::getValue('width', 0),
                        'height' => (float) Tools::getValue('height', 0),
                        'weight' => (float) Tools::getValue('weight', 0),
                        'quantity' => 1,
                    ];
                    $pkgType = (string) Tools::getValue('package_list', '');
                    if (in_array($pkgType, ['PARCEL', 'DOX', 'LONG_PARCEL', 'PALLET'], true)) {
                        $queryParams['packageType'] = $pkgType;
                    }
                    $params = http_build_query($queryParams);

                    // GlobKurier expects the array-style query keys
                    // collectionTypes[]=X / deliveryTypes[]=X (see
                    // developer.globkurier.pl), which http_build_query cannot
                    // produce for a single-value array, so append them manually.
                    $collType = (string) Tools::getValue('collection_type', '');
                    if (in_array($collType, ['PICKUP', 'POINT', 'CROSSBORDER'], true)) {
                        $params .= '&collectionTypes[]=' . rawurlencode($collType);
                    }
                    $delType = (string) Tools::getValue('delivery_type', '');
                    if (in_array($delType, ['PICKUP', 'POINT', 'CROSSBORDER'], true)) {
                        $params .= '&deliveryTypes[]=' . rawurlencode($delType);
                    }
                    $ch = curl_init($api->getBaseApiUrl() . 'products?' . $params);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, $this->getGkMoneyHeaders($api, $token));
                    $resp = curl_exec($ch);
                    curl_close($ch);
                    $data = $resp ? json_decode($resp, true) : [];
                    $services = [];
                    if (!empty($data['standard']) && is_array($data['standard'])) {
                        foreach ($data['standard'] as $p) {
                            $services[] = [
                                'id' => $p['id'],
                                'name' => $p['name'],
                                'carrierName' => $p['carrierName'],
                                'carrierLogoLink' => isset($p['carrierLogoLink']) ? (string) $p['carrierLogoLink'] : '',
                                'netPrice' => isset($p['netPrice']) ? $p['netPrice'] : null,
                                'currency' => isset($p['currency']) ? (string) $p['currency'] : '',
                                'price' => isset($p['netPrice'])
                                    ? $p['netPrice'] . (isset($p['currency']) ? ' ' . $p['currency'] : '')
                                    : '',
                            ];
                        }
                    }
                    echo json_encode(['success' => true, 'services' => $services]);
                    break;

                case 'getAddons':
                    $config = new Config();
                    $gkApiEnvAddons = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
                    $api = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, $gkApiEnvAddons);
                    if (!$api->isUserAuthorized()) {
                        echo json_encode(['success' => false, 'addons' => []]);
                        break;
                    }
                    $token = $api->getToken();
                    $senderIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) Tools::getValue('sender_country', 'PL')));
                    $receiverIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) Tools::getValue('recipient_country', 'PL')));
                    $isoToId = $this->getGkCountriesMap($config);
                    $senderPostCode = $config->defaultSenderPostCode ?: '01-001';
                    $receiverPostCode = ($receiverIso === 'PL') ? '01-001' : '10000';
                    $params = http_build_query([
                        'productId' => (int) Tools::getValue('product_id', 0),
                        'senderCountryId' => isset($isoToId[$senderIso]) ? $isoToId[$senderIso] : 1,
                        'receiverCountryId' => isset($isoToId[$receiverIso]) ? $isoToId[$receiverIso] : 1,
                        'senderPostCode' => $senderPostCode,
                        'receiverPostCode' => $receiverPostCode,
                        'length' => (float) Tools::getValue('length', 1),
                        'width' => (float) Tools::getValue('width', 1),
                        'height' => (float) Tools::getValue('height', 1),
                        'weight' => (float) Tools::getValue('weight', 1),
                        'quantity' => max(1, (int) Tools::getValue('quantity', 1)),
                    ]);
                    $ch = curl_init($api->getBaseApiUrl() . 'product/addons?' . $params);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, $this->getGkMoneyHeaders($api, $token));
                    $resp = curl_exec($ch);
                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($resp === false || ($httpCode !== 0 && ($httpCode < 200 || $httpCode >= 300))) {
                        echo json_encode(['success' => false, 'error' => 'GK API HTTP ' . $httpCode, 'addons' => []]);
                        break;
                    }
                    $data = json_decode($resp, true);
                    if (!is_array($data)) {
                        echo json_encode(['success' => false, 'error' => 'GK API invalid JSON', 'addons' => []]);
                        break;
                    }
                    $rawAddons = (isset($data['addons']) && is_array($data['addons'])) ? $data['addons'] : [];
                    $addonsList = [];
                    foreach ($rawAddons as $a) {
                        $addonsList[] = [
                            'id' => $a['id'],
                            'name' => isset($a['addonName']) ? $a['addonName'] : (isset($a['name']) ? $a['name'] : ''),
                            'price' => isset($a['price']) ? $a['price'] : null,
                            'currency' => isset($a['currency']) ? (string) $a['currency'] : '',
                            'category' => isset($a['category']) ? $a['category'] : null,
                            'isRequired' => !empty($a['isRequired']),
                            'disabled' => !empty($a['disabled']),
                        ];
                    }
                    echo json_encode(['success' => true, 'addons' => $addonsList]);
                    break;

                case 'getContentList':
                    $config = new Config();
                    $gkApiEnvContent = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
                    $api = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, $gkApiEnvContent);
                    if (!$api->isUserAuthorized()) {
                        echo json_encode(['success' => false, 'contents' => [], 'allowOtherContent' => true]);
                        break;
                    }
                    // Country codes are taken from GK's own country list - the same one the
                    // editor's selects and getProducts/getAddons use (a request value only
                    // selects the entry) - and the request goes through the API client, whose
                    // host comes from the module config: nothing from the request can change
                    // where it is sent.
                    $isoToIdContent = $this->getGkCountriesMap($config);
                    try {
                        $response = $api->request('GET', 'order/content', [
                            'productId' => (int) Tools::getValue('product_id', 0),
                            'senderCountry' => $this->getTrustedCountryIso(Tools::getValue('sender_country', 'PL'), $isoToIdContent),
                            'receiverCountry' => $this->getTrustedCountryIso(Tools::getValue('recipient_country', 'PL'), $isoToIdContent),
                        ]);
                        $resp = ($response['code'] >= 200 && $response['code'] < 300) ? $response['body'] : '';
                    } catch (Exception $e) {
                        // GK unreachable: same fallback as an empty answer - the merchant
                        // can still type the content in
                        $resp = '';
                    }
                    $data = $resp ? json_decode($resp, true) : ['contents' => [], 'allowOtherContent' => true];
                    echo json_encode(
                        ['success' => true] +
                        (is_array($data) ? $data : ['contents' => [], 'allowOtherContent' => true])
                    );
                    break;

                default:
                    echo json_encode(['success' => false, 'error' => 'Nieznana akcja']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
    }

    /**
     * ISO code of a country GK supports, taken from GK's country list (never the raw
     * request value); PL for anything unknown, like getProducts/getAddons. When GK's
     * list is not available (no cache and /countries failing), the shop's own country
     * table is used instead, so a route is not silently turned into PL->PL.
     *
     * @param mixed $iso country code from the request
     * @param array $isoToId see getGkCountriesMap()
     */
    private function getTrustedCountryIso($iso, array $isoToId): string
    {
        $iso = strtoupper((string) $iso);
        foreach (array_keys($isoToId) as $known) {
            if ((string) $known === $iso) {
                return (string) $known;
            }
        }
        if (!$isoToId && preg_match('/^[A-Z]{2}$/', $iso)) {
            $idCountry = (int) Country::getByIso($iso);
            $shopIso = $idCountry ? strtoupper((string) Country::getIsoById($idCountry)) : '';
            if ($shopIso !== '') {
                return $shopIso;
            }
        }

        return 'PL';
    }

    /**
     * Checks the login details posted with the config form against GlobKurier.
     *
     * @return string|null null when no password was posted or the login succeeded,
     *                     'credentials' when GlobKurier rejected them, 'connection' when it
     *                     could not be reached
     */
    private function checkPostedCredentials(Config $config): ?string
    {
        $password = (string) Tools::getValue('config_password');
        if ($password === '') {
            return null;
        }
        $login = trim((string) Tools::getValue('config_login'));
        $env = Tools::getValue('config_gkApiEnv');
        $env = $env === false ? (isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1) : (int) $env;

        $api = new Globkuriermodule\Common\GlobkurierApi($login, $password, $config->apiKey, $env);
        try {
            $api->login();
        } catch (Globkuriermodule\Common\ServerErrorException $e) {
            // GlobKurier answered with an error: {"general": ["Wrong email or password"]}
            return 'credentials';
        } catch (Exception $e) {
            Globkuriermodule\Common\Logger::error('GK login check: ' . $e->getMessage());

            return $login === '' ? 'credentials' : 'connection';
        }

        return null;
    }

    private function validateConfigFields()
    {
        $valid = true;
        $posted = Tools::getValue('config_pickupCarriers');
        if ($posted !== false) {
            $rows = json_decode(Globkuriermodule\Pickup\PickupCarriers::decodePosted($posted), true);
            $references = [];
            foreach (is_array($rows) ? $rows : [] as $row) {
                $reference = isset($row['reference']) ? (int) $row['reference'] : 0;
                if ($reference && isset($references[$reference])) {
                    $this->context->controller->errors[] = $this->l('You cant use same carrier for two services');
                    $valid = false;
                    break;
                }
                $references[$reference] = true;
            }
        }

        return $valid;
    }

    public function hookdisplayAdminOrderMainBottom($params)
    {
        $orderM = new Globkuriermodule\Order\OrderManager();
        $gkOrder = $orderM->getByOrderId($params['id_order']);
        if (!empty($gkOrder)) {
            foreach ($gkOrder as &$item) {
                $pdf = (int) $this->checkPDFReady($item->hash);
                $item->pdf = $pdf;
                $item->payment_name = $this->payments[$item->payment];
            }
        }
        $newParcelPageLink = $this->link->getAdminLink('AdminGlobkurierPlaceOrder');
        $newParcelPageLink .= '&order_id=' . $params['id_order'];
        $this->context->smarty->assign([
            'orders' => $gkOrder,
            'moduleApiUrl' => $this->link->getAdminLink('AdminGlobkurierHistory'),
            'newParcelPageLink' => $newParcelPageLink,
            'gkTradeDocsI18nTpl' => _PS_MODULE_DIR_ . 'globkuriermodule/views/templates/admin/trade_documents_i18n.tpl',
        ]);

        if (version_compare(_PS_VERSION_, '8.0.0', '>=') === true) {
            // PrestaShop 8.x and 9.x
            return $this->display(__FILE__, 'views/templates/hooks/admin_order.tpl');
        } elseif (version_compare(_PS_VERSION_, '1.7.0', '>=') === true) {
            // PrestaShop 1.7.x
            return $this->display(__FILE__, 'views/templates/hooks/admin_order.tpl');
        } elseif (version_compare(_PS_VERSION_, '1.6.0', '>=') === true) {
            // PrestaShop 1.6.x
            return $this->display(__FILE__, 'views/templates/hooks/order_details_page_v16.tpl');
        }

        // PrestaShop 1.5.x and older
        return $this->display(__FILE__, 'views/templates/hooks/order_details_v15.tpl');
    }

    /**
     * Check if PDF label is ready for download
     * This method makes an internal API call to check the status of a parcel label
     *
     * @param string|null $hash The parcel hash identifier
     *
     * @return int Returns 1 if PDF is ready, 0 otherwise
     */
    private function checkPDFReady($hash)
    {
        // Check if hash is null or empty - prevent null access errors
        if ($hash === null || $hash === '') {
            return 0;
        }

        // Build internal API URL to check label status
        $url = 'https://tebimpro:tebimpro@' . $this->context->shop->domain . $this->context->shop->physical_uri . 'module/globkuriermodule/getLabel?hash=' . $hash . '&ajax=1';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_VERBOSE, true);
        $result = curl_exec($ch);
        curl_close($ch);

        // Check if cURL request failed
        if ($result === false) {
            return 0;
        }

        // Decode JSON response and validate structure
        $return = json_decode($result, true);
        if (!is_array($return) || !isset($return['status'])) {
            return 0;
        }

        return $return['status'];
    }

    /**
     * Kept registered for existing installs. Pickup widgets are rendered by
     * hookDisplayAfterCarrier on every supported version (PrestaShop 1.7.7+).
     *
     * @param array $params
     *
     * @return string
     */
    public function hookDisplayCarrierList($params)
    {
        return '';
    }

    /**
     * Renders all pickup widgets after the carrier list (all PS versions).
     * displayCarrierExtraContent only fires for is_module=1 carriers — our carriers are not
     * module carriers, so we use displayAfterCarrier which is called globally for all versions.
     * All widgets are rendered hidden; JS shows the one matching the selected carrier.
     *
     * @param array $params
     *
     * @return string
     */
    public function hookDisplayAfterCarrier($params): string
    {
        $config = new Config();
        $cart = $this->context->cart;
        $cartId = (int) ($cart ? $cart->id : 0);
        if (!$cartId) {
            return '';
        }

        $carrierMap = $this->buildPickupCarrierMap($config);
        if (empty($carrierMap)) {
            return '';
        }

        $address = new Address($cart->id_address_delivery);
        $terminalPickupManager = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
        $savedPickup = $terminalPickupManager->getByCartId($cartId);

        $output = '';
        foreach ($carrierMap as $carrierId => $info) {
            $output .= $this->renderPickupWidget($info, $carrierId, $cartId, $config, $address, $savedPickup ?: null, true);
        }

        return $output;
    }

    /**
     * Registered for compatibility; returns empty because displayCarrierExtraContent
     * only fires for is_module=1 carriers (not our carriers) in all supported PS versions.
     * Pickup widgets are rendered via hookDisplayAfterCarrier instead.
     *
     * @param array $params
     *
     * @return string
     */
    public function hookDisplayCarrierExtraContent(array $params = []): string
    {
        return '';
    }

    /**
     * Returns a map of configured pickup carrier IDs to their GK carrier binding.
     *
     * @param Config $config
     *
     * @return array<int, array{carrierName: string, serviceCode: string, type: string, cod: bool}>
     */
    private function buildPickupCarrierMap(Config $config): array
    {
        return Globkuriermodule\Pickup\PickupCarriers::getCarrierMap($config);
    }

    /**
     * @param array $info GK carrier binding (carrierName, serviceCode, type, cod)
     * @param int $carrierId Carrier instance ID
     * @param int $cartId Cart ID
     * @param Config $config Module config
     * @param Address $address Delivery address
     * @param array|null $savedPickup Previously saved pickup point or null
     * @param bool $hiddenMode True when rendered in displayAfterCarrier (JS controls visibility)
     */
    public function renderPickupWidget(array $info, int $carrierId, int $cartId, Config $config, Address $address, ?array $savedPickup, bool $hiddenMode)
    {
        $this->smarty->assign([
            'gk_carrier_name' => $info['carrierName'],
            'gk_service_code' => $info['serviceCode'],
            'gk_carrier_type' => $info['type'],
            'gk_carrier_id' => $carrierId,
            'gk_is_cod' => $info['cod'] ? 'true' : 'false',
            'gk_hidden_mode' => $hiddenMode,
            'cart_id' => $cartId,
            'rest_endpoint' => $this->context->link->getModuleLink($this->name, 'restinterface', [], true),
            'gk_token' => $this->encryptCartId($cartId),
            'baseurl' => 'https://' . $this->context->shop->domain . $this->context->shop->physical_uri,
            'city' => $address->city,
            'postcode' => $address->postcode,
            'country_iso' => Country::getIsoById($address->id_country) ?: 'PL',
            'saved_pickup_type' => $savedPickup ? $savedPickup['type'] : null,
            'saved_pickup_code' => $savedPickup ? $savedPickup['code'] : null,
        ]);

        return $this->display(__FILE__, 'views/templates/hooks/carrier_extra_content_17.tpl');
    }

    /**
     * Fires after admin saves a tracking number on the order page.
     * $params: ['order' => Order, 'carrier' => OrderCarrier, 'tracking_number' => string]
     * PS already wrote the number to ps_order_carrier before this hook fires.
     */
    public function hookActionAdminOrdersTrackingNumberUpdate($params)
    {
        // Future: forward tracking to GlobKurier API or trigger status change
    }

    /**
     * Keeps the old fixed-carrier settings pointing at the edited carrier (PS creates a new
     * id_carrier on every save). Only matters before the 3.7.0 upgrade: pickupCarriers rows
     * are keyed by id_reference, which doesn't change.
     *
     * @param $params - carrier parameters
     *
     * @return void
     */
    public function hookActionUpdateCarrier($params)
    {
        $id_carrier_old = (int) $params['id_carrier'];
        $id_carrier_new = (int) $params['carrier']->id;
        $config = new Config();
        if ($config->inPostCarrier == $id_carrier_old) {
            $config->inPostCarrier = $id_carrier_new;
            $config->update(false);
        }
        if ($config->paczkaRuchCarrier == $id_carrier_old) {
            $config->paczkaRuchCarrier = $id_carrier_new;
            $config->update(false);
        }
    }

    public function hookDisplayHeader($params)
    {
        $code = trim((string) $this->context->controller->php_self);
        if ($code !== 'order' && $code !== 'order-opc') {
            return;
        }

        // Same asset API on PrestaShop 1.7.7+, 8 and 9. Leaflet is no longer loaded here:
        // the checkout lists the nearest points first and inpost-front-17.js loads the map
        // library only when the customer opens the map.
        // 'version' (PS 8.1+) is appended to the file URL, so a module update changes the
        // combined CCC file name and the browser cache key; without it CCC kept serving the
        // previous module's script. PS 1.7 ignores it - there the upgrade clears the CCC cache.
        $this->context->controller->registerStylesheet(
            'module-' . $this->name . '-style',
            'modules/' . $this->name . '/views/css/front.css',
            ['media' => 'all', 'priority' => 200, 'version' => $this->version]
        );
        $this->context->controller->registerJavascript(
            'modules-globkuriermodule',
            'modules/' . $this->name . '/views/js/inpost-front-17.js',
            ['position' => 'bottom', 'priority' => 250, 'version' => $this->version]
        );
    }

    public function hookDisplayBackOfficeHeader($params)
    {
        // Without a version query string, a CDN/reverse-proxy/browser cache in front
        // of the shop can keep serving a stale back.css indefinitely after an update -
        // same cache-busting approach as configApp.jquery.js below. $check_path is
        // false because PS 1.7 Media::getCSSPath() rejects a path with a query string,
        // which silently dropped the stylesheet; the file is local and always present.
        $backCssFile = _PS_MODULE_DIR_ . 'globkuriermodule/views/css/back.css';
        $this->context->controller->addCSS(
            $this->_path . 'views/css/back.css?v=' . (@filemtime($backCssFile) ?: $this->version),
            'all',
            null,
            false
        );

        // The PS order page lists this order's GK shipments (displayAdminOrderMainBottom)
        // with a "Documents" button that needs the shared customs documents component.
        $controllerName = isset($this->context->controller->controller_name)
            ? $this->context->controller->controller_name
            : Tools::getValue('controller');
        if ($controllerName === 'AdminOrders') {
            $this->addTradeDocumentsAssets($this->context->controller);
        }
    }

    /**
     * Adds the shared customs (trade) documents component, used on the shipment
     * success screen, in the shipment history and on the PS order page.
     *
     * @param Controller $controller
     */
    public function addTradeDocumentsAssets($controller)
    {
        $jsFile = _PS_MODULE_DIR_ . 'globkuriermodule/views/js/tradeDocuments.jquery.js';
        $controller->addJS(
            $this->_path . 'views/js/tradeDocuments.jquery.js?v=' . (@filemtime($jsFile) ?: $this->version)
        );
    }

    public function hookDisplayAdminAfterHeader($params)
    {
        $latestVersion = $this->getLatestGithubVersion();
        if (!$latestVersion || version_compare($latestVersion, $this->version, '<=')) {
            return '';
        }

        $this->context->smarty->assign([
            'gk_currentVersion' => $this->version,
            'gk_latestVersion' => $latestVersion,
            'gk_githubReleaseUrl' => 'https://github.com/velesan/prestashop-module/releases/latest',
        ]);

        return $this->display(__FILE__, 'views/templates/hooks/github_update_notification.tpl');
    }

    private function getLatestGithubVersion()
    {
        $cacheTime = (int) Configuration::get('GLOBKURIER_GITHUB_CACHE_TIME');
        $cachedVersion = Configuration::get('GLOBKURIER_GITHUB_LATEST_VER');

        if ($cachedVersion && (time() - $cacheTime) < 86400) {
            return $cachedVersion;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.github.com/repos/velesan/prestashop-module/releases/latest');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // GitHub answers a moved repository with a 301; follow it
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_setopt($ch, CURLOPT_USERAGENT, 'globkuriermodule/' . $this->version);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $result = curl_exec($ch);
        curl_close($ch);

        if (!$result) {
            return $cachedVersion ?: false;
        }

        $data = json_decode($result, true);
        if (!isset($data['tag_name'])) {
            return $cachedVersion ?: false;
        }

        $version = ltrim($data['tag_name'], 'v');
        Configuration::updateValue('GLOBKURIER_GITHUB_LATEST_VER', $version);
        Configuration::updateValue('GLOBKURIER_GITHUB_CACHE_TIME', time());

        return $version;
    }

    /**
     * Encrypt cart ID for security token
     * Compatible with all PrestaShop versions
     *
     * @param int $cartId
     *
     * @return string
     */
    /**
     * Returns ISO -> GK country ID map, cached in a local JSON file for 7 days.
     * The /countries endpoint is public (no auth required).
     *
     * @param Config $config
     *
     * @return array e.g. ['PL' => 1, 'DE' => 23, ...]
     */
    public function getGkCountriesMap(Config $config)
    {
        $cacheFile = _PS_MODULE_DIR_ . 'globkuriermodule/countries_map.json';
        $ttl = 7 * 24 * 3600;

        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
            $map = json_decode(file_get_contents($cacheFile), true);
            if (is_array($map) && count($map) > 0) {
                return $map;
            }
        }

        $gkApiEnvMap = isset($config->gkApiEnv) ? (int) $config->gkApiEnv : 1;
        $api = new Globkuriermodule\Common\GlobkurierApi($config->login, $config->password, $config->apiKey, $gkApiEnvMap);
        $countries = $api->getCountries();

        $map = [];
        foreach ($countries as $c) {
            if (!empty($c['isoCode']) && isset($c['id'])) {
                $map[strtoupper($c['isoCode'])] = (int) $c['id'];
            }
        }

        if ($map) {
            @file_put_contents($cacheFile, json_encode($map));
        }

        return $map;
    }

    private function encryptCartId($cartId)
    {
        // Use hash with salt for security
        $salt = _COOKIE_KEY_ . $this->name;

        return hash('sha256', $cartId . $salt);
    }
}
