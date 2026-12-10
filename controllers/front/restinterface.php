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
class GlobkuriermoduleRestinterfaceModuleFrontController extends ModuleFrontController
{
    /* @var bool authentication token */
    private $tokenAuth = false;

    /* @var integer cart number obtained during authentication */
    private $id_cart;

    /* @var string path to the module folder */
    public $path;

    /* @var bool override */
    public $ssl = true;

    // @Override
    public function init()
    {
        $this->page_name = 'restinterface';
        $this->path = _MODULE_DIR_ . $this->module->name;
        parent::init();

        $this->authorize();
    }

    // @Override
    public function postProcess()
    {
        parent::postProcess();
        if ($this->tokenAuth !== true) {
            http_response_code(403);
            exit;
        }
        if (!$method = Tools::getValue('action')) {
            http_response_code(400);
            exit;
        }
        $method = 'displayAjax' . Tools::ucfirst($method);
        if (!method_exists($this, $method)) {
            http_response_code(404);
            exit;
        }
    }

    /**
     * Saves the InPost pickup point
     *
     * @return bool not significant
     */
    public function displayAjaxSaveInPostPoint()
    {
        $responseData = ['success' => true,
            'message' => '',
        ];

        $point = Tools::getValue('point');
        if (!$point) {
            $responseData = ['success' => false,
                'message' => 'Nie podano punktu odbioru',
            ];
        } else {
            $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
            $terminalPickup->setInpostPickup($this->id_cart, $point);
        }

        header('Content-Type: application/json');
        echo json_encode($responseData);

        return true;
    }

    /**
     * Saves the Paczka w Ruchu pickup point
     *
     * @return bool not significant
     */
    public function displayAjaxSavePaczkaRuchPoint()
    {
        $responseData = ['success' => true,
            'message' => '',
        ];

        $point = Tools::getValue('point');
        if (!$point) {
            $responseData = ['success' => false,
                'message' => 'Nie podano punktu odbioru',
            ];
        } else {
            $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
            $terminalPickup->setRuchPickup($this->id_cart, $point);
        }

        header('Content-Type: application/json');
        echo json_encode($responseData);

        return true;
    }

    /**
     * Saves the Pocztex 48 OWP pickup point
     *
     * @return bool not significant
     */
    public function displayAjaxSavePocztex48owpPoint()
    {
        $responseData = ['success' => true, 'message' => ''];
        $point = Tools::getValue('point');
        if (!$point) {
            $responseData = ['success' => false,
                'message' => 'Nie podano punktu odbioru',
            ];
        } else {
            $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
            $terminalPickup->setPocztex48owpPickup($this->id_cart, $point);
        }
        header('Content-Type: application/json');
        echo json_encode($responseData);

        return true;
    }

    /**
     * Saves the DHL Parcel pickup point
     *
     * @return bool not significant
     */
    public function displayAjaxSaveDhlParcelPoint()
    {
        $responseData = ['success' => true,
            'message' => '',
        ];
        $point = Tools::getValue('point');
        if (!$point) {
            $responseData = ['success' => false,
                'message' => 'Nie podano punktu odbioru',
            ];
        } else {
            $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
            $terminalPickup->setDhlParcelPickup($this->id_cart, $point);
        }
        header('Content-Type: application/json');
        echo json_encode($responseData);

        return true;
    }

    /**
     * Saves the DPD Pickup pickup point
     *
     * @return bool not significant
     */
    public function displayAjaxSaveDpdPickupPoint()
    {
        $responseData = ['success' => true,
            'message' => '',
        ];
        $point = Tools::getValue('point');
        if (!$point) {
            $responseData = ['success' => false,
                'message' => 'Nie podano punktu odbioru',
            ];
        } else {
            $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
            $terminalPickup->setDpdPickupPickup($this->id_cart, $point);
        }
        header('Content-Type: application/json');
        echo json_encode($responseData);

        return true;
    }

    /**
     * Pickup points for the checkout widget, fetched server-side with the shop's GK token.
     * The carrier is identified by its PS id only: carrierName + serviceCode come from the
     * module's own configuration, never from the browser.
     *
     * Params: id_carrier, country_iso, and one of
     *   mode=nearest + postcode   - nearest points (1 km, 2 km, then 10 km if still empty)
     *   filter (min. 3 chars)     - text search: post code, city, street, point id
     *   latitude + longitude      - map view, with distance 1-10 (km)
     */
    public function displayAjaxPoints()
    {
        $config = new Globkuriermodule\Common\Config();
        $row = Globkuriermodule\Pickup\PickupCarriers::getRowForCarrier($config, (int) Tools::getValue('id_carrier'));
        if (!$row) {
            $this->sendJson(['success' => false, 'message' => 'Unknown carrier', 'points' => []]);

            return true;
        }

        $countryIso = Tools::strtoupper((string) Tools::getValue('country_iso'));
        try {
            /** @var Globkuriermodule $module */
            $module = $this->module;
            $countries = $module->getGkCountriesMap($config);
        } catch (Exception $e) {
            // GK /countries down while the countries cache is expired: JSON, not a 500
            Globkuriermodule\Common\Logger::error('GK countries: ' . $e->getMessage());
            $this->sendJson(['success' => false, 'points' => []]);

            return true;
        }
        if (!preg_match('/^[A-Z]{2}$/', $countryIso) || empty($countries[$countryIso])) {
            // Without countryId GK searches in Poland
            $this->sendJson(['success' => false, 'message' => 'Unknown country', 'points' => []]);

            return true;
        }
        $countryId = (int) $countries[$countryIso];

        $service = new Globkuriermodule\Pickup\PointsService($config);
        $cod = (bool) $row['cod'];
        $filter = trim((string) Tools::getValue('filter'));
        $distance = null;

        if (Tools::getValue('mode') === 'nearest') {
            $postCode = trim((string) Tools::getValue('postcode'));
            if ($postCode === '') {
                $this->sendJson(['success' => true, 'points' => []]);

                return true;
            }
            $result = $service->nearest($row, $countryId, Tools::substr($postCode, 0, 16), $cod);
            $points = $result['points'];
            $distance = $result['distance'];
        } elseif (Tools::strlen($filter) >= 3) {
            $points = $service->search($row, $countryId, ['filter' => Tools::substr($filter, 0, 64)], $cod);
        } elseif (Tools::getValue('latitude') !== false && Tools::getValue('longitude') !== false) {
            $distance = max(1, min(10, (int) Tools::getValue('distance')));
            $points = $service->search($row, $countryId, [
                'latitude' => (float) Tools::getValue('latitude'),
                'longitude' => (float) Tools::getValue('longitude'),
                'distance' => $distance,
            ], $cod);
        } else {
            $this->sendJson(['success' => false, 'message' => 'Missing search criteria', 'points' => []]);

            return true;
        }

        $this->sendJson(['success' => true, 'points' => $points, 'distance' => $distance]);

        return true;
    }

    /**
     * Saves the cart's pickup point for any configured pickup carrier.
     * Params: id_carrier, point, source (list|search|map)
     */
    public function displayAjaxSavePickupPoint()
    {
        $point = trim((string) Tools::getValue('point'));
        if ($point === '' || Tools::strlen($point) > 64) {
            $this->sendJson(['success' => false, 'message' => $this->module->l('No pickup point given', 'restinterface')]);

            return true;
        }

        $config = new Globkuriermodule\Common\Config();
        $row = Globkuriermodule\Pickup\PickupCarriers::getRowForCarrier($config, (int) Tools::getValue('id_carrier'));
        if (!$row) {
            $this->sendJson(['success' => false, 'message' => 'Unknown carrier']);

            return true;
        }

        $source = (string) Tools::getValue('source');
        if (!in_array($source, ['list', 'search', 'map'], true)) {
            $source = null;
        }

        $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
        $saved = $terminalPickup->setPickup($this->id_cart, $row['type'], $point, $source);
        $this->sendJson(['success' => $saved, 'message' => $saved ? '' : 'Save failed', 'type' => $row['type']]);

        return true;
    }

    /**
     * @param array $data
     */
    private function sendJson(array $data): void
    {
        header('Content-Type: application/json');
        echo json_encode($data);
    }

    /**
     * Removes the entry for the selected InPost pickup point
     *
     * @deprecated use displayAjaxDeletePickupPoint instead
     */
    public function displayAjaxDeleteInPostPoint()
    {
        return $this->displayAjaxDeletePickupPoint();
    }

    /**
     * Removes the entry for the selected pickup point
     *
     * @return bool
     */
    public function displayAjaxDeletePickupPoint()
    {
        $responseData = ['success' => true,
            'message' => '',
        ];
        $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
        $terminalPickup->deletePickup($this->id_cart);
        header('Content-Type: application/json');
        echo json_encode($responseData);

        return true;
    }

    /**
     * Returns the saved pickup point for the cart
     */
    public function displayAjaxGetPickupPoint()
    {
        $terminalPickup = new Globkuriermodule\TerminalPickup\TerminalPickupManager();
        $pickup = $terminalPickup->getByCartId($this->id_cart);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'pickup' => $pickup ? $pickup : null,
        ]);

        return true;
    }

    /**
     * Returns the cart's delivery address for the pickup point search. One Page Checkout
     * changes it without a page reload. With id_country (an inline address not saved to
     * the cart yet), countryIso is that country's.
     */
    public function displayAjaxGetDeliveryAddress()
    {
        $cart = new Cart((int) $this->id_cart);
        $address = null;
        if (Validate::isLoadedObject($cart) && (int) $cart->id_address_delivery) {
            $address = new Address((int) $cart->id_address_delivery);
            if (!Validate::isLoadedObject($address)) {
                $address = null;
            }
        }
        $idCountry = (int) Tools::getValue('id_country');
        if (!$idCountry && $address) {
            $idCountry = (int) $address->id_country;
        }

        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'city' => $address ? (string) $address->city : '',
            'postcode' => $address ? (string) $address->postcode : '',
            'countryIso' => $idCountry ? (string) Country::getIsoById($idCountry) : '',
        ]);

        return true;
    }

    /**
     * Checks whether the correct token was given for this cart. Protects against
     * unauthorized modification of someone else's cart
     *
     * @return bool the value that was set on $this->tokenAuth
     */
    private function authorize()
    {
        $token = Tools::getValue('token');
        $id_cart = Tools::getValue('id_cart');
        if (!$token || !$id_cart) {
            $this->tokenAuth = false;

            return false;
        }
        if ($token == $this->encryptCartId($id_cart)) {
            $this->tokenAuth = true;
            $this->id_cart = $id_cart;
        } else {
            $this->tokenAuth = false;
        }

        return $this->tokenAuth;
    }

    /**
     * Encrypt cart ID for security token
     * Compatible with all PrestaShop versions
     *
     * @param int $cartId
     *
     * @return string
     */
    private function encryptCartId($cartId)
    {
        // Use hash with salt for security
        $salt = _COOKIE_KEY_ . 'globkuriermodule';

        return hash('sha256', $cartId . $salt);
    }
}
