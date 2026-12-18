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

namespace Globkuriermodule\Common;

if (!defined('_PS_VERSION_')) {
    exit;
}
class GlobkurierApi
{
    public const API_BASE_PROD = 'https://api.globkurier.pl/v1/';
    public const API_BASE_TEST = 'https://test.api.globkurier.pl/v1/';

    private $baseApiUrl;

    /** @var string user login in globkurier.pl */
    private $login;

    /** @var string user password */
    private $password;

    /** @var string user api key */
    private $apiKey;

    /** @var int user id in globkurier.pl */
    private $clientId;

    /** @var string|null */
    private $token;

    /**
     * Currency sent as x-currency with every request (null: none, GK then prices in PLN
     * and creates orders in the account currency). Only GK's supported currencies.
     *
     * @var string|null
     */
    private $currency;

    /** Currencies GK accepts in x-currency - any other value is a 400 */
    public const CURRENCIES = ['PLN', 'EUR', 'USD', 'GBP', 'CZK', 'HUF', 'RON', 'RUB'];

    public function __construct($login = null, $password = null, $apiKey = null, $env = 1)
    {
        $this->login = $login;
        $this->password = $password;
        $this->apiKey = $apiKey;
        $this->baseApiUrl = ((int) $env === 0) ? self::API_BASE_TEST : self::API_BASE_PROD;
    }

    public function getBaseApiUrl()
    {
        return $this->baseApiUrl;
    }

    /**
     * Upper-cased currency when GK accepts it in x-currency, else null.
     *
     * @param mixed $currency
     *
     * @return string|null
     */
    public static function normalizeCurrency($currency)
    {
        $currency = strtoupper(trim((string) $currency));

        return in_array($currency, self::CURRENCIES, true) ? $currency : null;
    }

    /**
     * Sets the x-currency of the following requests; null (or an unsupported currency)
     * sends none.
     *
     * @param string|null $currency
     *
     * @return $this
     */
    public function setCurrency($currency)
    {
        $this->currency = self::normalizeCurrency($currency);

        return $this;
    }

    /**
     * @return string|null
     */
    public function getCurrency()
    {
        return $this->currency;
    }

    /**
     * Tries to log the user in and fetch an authorization token
     *
     * @throws \Exception if the server responds with a code > 299 or a token could not be obtained
     */
    public function login()
    {
        if (!$this->login || !$this->password) {
            throw new \Exception('Login and password must be set');
        }

        $url = $this->baseApiUrl . 'auth/login';
        $data = [
            'email' => $this->login,
            'password' => $this->password,
        ];

        $r = $this->sendJSONRequest($url, null, $data, 'POST');

        if (!isset($r['token'])) {
            throw new \Exception('Login failed');
        }

        $this->token = $r['token'];
        // Set clientId if available in response
        if (isset($r['clientId'])) {
            $this->clientId = $r['clientId'];
        }

        return $this;
    }

    /**
     * Checks if user is authorized by globkurier server.
     * Remeber to set login, password and apiKey first.
     * If user is authorized method will set $clientId var
     * Also receives token
     *
     * @return bool
     */
    public function isUserAuthorized()
    {
        try {
            $this->login();
        } catch (\Exception $e) {
            return false;
        }

        return true;
    }

    /**
     * Fetches and returns the link the waybill can be downloaded from
     *
     * @param $gkNumber - shipment number for which the waybill should be fetched
     *
     * @return string - the URL the waybill can be downloaded from
     */
    public function getWaybillUrl($gkNumber)
    {
        $url = $this->baseApiUrl . 'services/label/';
        $data = [
            'LOGIN' => $this->login,
            'PASSWORD' => $this->password,
            'APIKEY' => $this->apiKey,
            'GKNUMBER' => $gkNumber,
        ];
        $query = http_build_query($data);

        $r = $this->sendHttpRequest($url, $query);
        $r = json_decode($r, true);

        if ($r['status'] != true) {
            $errorMsg = $r['error'] ? $r['error'] : 'Nie udało się pobrać listu przewozowego';
            Logger::error('Błąd podczas pobierania listu przewozowego: ' . $errorMsg);

            throw new \Exception($errorMsg);
        }

        return $r['url'];
    }

    /**
     * Fetches the list of countries
     *
     * @return array list of countries
     */
    public function getCountries()
    {
        $url = $this->baseApiUrl . 'countries';
        $r = $this->sendJSONRequest($url);

        return $r ? $r : [];
    }

    /**
     * Send http reqest to given url and returns response
     *
     * @param $url
     * @param $data
     *
     * @return bool|string
     */
    private function sendHttpRequest($url, $data = '')
    {
        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
        $result = curl_exec($curl);
        curl_close($curl);

        return $result;
    }

    private function sendJSONRequest($url, $token = null, $data = [], $method = null)
    {
        $headers = [];
        if (is_array($data) && count($data) && $method == null) {
            $method = 'POST';
        }

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);

        if ($method != 'GET' && $method != null) {
            curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        }

        if (is_array($data) && count($data)) {
            $jsonData = json_encode($data);
            curl_setopt($curl, CURLOPT_POSTFIELDS, $jsonData);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($jsonData);
        }

        if ($token) {
            $headers[] = 'x-auth-token: ' . $token;
        }
        if ($this->currency) {
            $headers[] = 'x-currency: ' . $this->currency;
        }

        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        $result = curl_exec($curl);
        $resInfo = curl_getinfo($curl);
        usleep(40000);
        curl_close($curl);
        $r = json_decode($result, true);

        if ((int) $resInfo['http_code'] > 299) {
            throw new ServerErrorException('HTTP code means error', $data, $r ? $r : [], (int) $resInfo['http_code']);
        }

        return $r;
    }

    /**
     * Gets the value of login.
     *
     * @return string
     */
    public function getLogin()
    {
        return $this->login;
    }

    /**
     * Sets the value of login.
     *
     * @param $login - the login
     *
     * @return self
     */
    public function setLogin($login)
    {
        $this->login = $login;

        return $this;
    }

    /**
     * Gets the value of password.
     *
     * @return string
     */
    public function getPassword()
    {
        return $this->password;
    }

    /**
     * Sets the value of password.
     *
     * @param $password - the password
     *
     * @return self
     */
    public function setPassword($password)
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Gets the value of apiKey.
     *
     * @return string
     */
    public function getApiKey()
    {
        return $this->apiKey;
    }

    /**
     * Sets the value of apiKey.
     *
     * @param $apiKey - the api key
     *
     * @return self
     */
    public function setApiKey($apiKey)
    {
        $this->apiKey = $apiKey;

        return $this;
    }

    /**
     * Gets the value of apiKey.
     *
     * @return int|null
     */
    public function getClientId()
    {
        if (!$this->clientId) {
            $this->isUserAuthorized();
        }

        return $this->clientId;
    }

    /**
     * @return mixed
     */
    public function getToken()
    {
        return $this->token;
    }

    /**
     * Reuses a token obtained earlier (GK tokens are valid for 24 h), so request()
     * doesn't log in again on every call. request() still logs in again on 401/403.
     *
     * @param string|null $token
     *
     * @return $this
     */
    public function setToken($token)
    {
        $this->token = $token ?: null;

        return $this;
    }

    /**
     * Fetches the list of shipment templates from the GlobKurier API.
     * GET /v1/order/productTemplate
     *
     * @param int $limit
     * @param int $offset
     *
     * @return array
     */
    public function getTemplates($limit = 100, $offset = 0)
    {
        $url = $this->baseApiUrl . 'order/productTemplate?limit=' . (int) $limit . '&offset=' . (int) $offset;
        $result = $this->sendJSONRequest($url, $this->token, [], 'GET');
        if (is_array($result) && isset($result['results'])) {
            return $result['results'];
        }

        return [];
    }

    /**
     * Fetches account stats, including the pre-paid balance: prepaidBalance.values[] (one
     * entry per currency, the x-currency one first) or, from older GK, value/currency.
     *
     * @return array
     */
    public function getUserStats()
    {
        $url = $this->baseApiUrl . 'user/stats';

        return $this->sendJSONRequest($url, $this->token, [], 'GET');
    }

    /**
     * GET /user/profile - currency (the account's billing currency, whatever x-currency
     * says) and role(s); logs in again on 401/403.
     *
     * @return array see request()
     *
     * @throws \Exception when the login itself fails or the request cannot be sent
     */
    public function getProfile()
    {
        return $this->request('GET', 'user/profile');
    }

    /**
     * GET /currencies (public): {currencies: [{currency, name, precision}]}.
     *
     * @return array see request()
     *
     * @throws \Exception when the request cannot be sent
     */
    public function getCurrencies()
    {
        return $this->requestAsGuest('GET', 'currencies');
    }

    /**
     * PATCH /user/currency - changes the billing currency of the WHOLE GK account (GK
     * panel and every integration) to the one sent in x-currency.
     *
     * @param string $currency
     *
     * @return array see request()
     *
     * @throws \Exception when the login itself fails or the request cannot be sent
     */
    public function setAccountCurrency($currency)
    {
        $previous = $this->currency;
        $this->currency = self::normalizeCurrency($currency);
        if (!$this->currency) {
            $this->currency = $previous;

            throw new \Exception('Unsupported currency');
        }
        try {
            return $this->request('PATCH', 'user/currency');
        } finally {
            $this->currency = $previous;
        }
    }

    /**
     * Fetches order data from the GlobKurier API — including the trackingNumber from the carrier.
     *
     * @param string $hash order hash
     * @param string|null $number GK order number (optional, e.g. "GK260522105311")
     *
     * @return array order data
     */
    public function getOrder($hash, $number = null)
    {
        $params = ['hash' => $hash];
        if ($number) {
            $params['number'] = $number;
        }
        $url = $this->baseApiUrl . 'order?' . http_build_query($params);

        return $this->sendJSONRequest($url, $this->token, [], 'GET');
    }

    /**
     * GET /order/tradeDocument/manifest — uploaded documents plus the document types
     * this carrier/route accepts (typeList) and requires (typeRequiredGroups).
     *
     * @param string $hash GK order hash
     * @param string $lang accept-language for GK messages
     *
     * @return array see request()
     */
    public function getTradeDocumentManifest($hash, $lang = 'pl')
    {
        return $this->request('GET', 'order/tradeDocument/manifest', ['hash' => $hash], null, $lang);
    }

    /**
     * POST /order/tradeDocument — GK answers 201 with an empty body.
     *
     * @param string $hash GK order hash
     * @param string $content base64-encoded PDF
     * @param string $name file name (^[A-Za-z0-9_.\-() ]+$, ends with .pdf)
     * @param string $description document description (max 256 chars)
     * @param string $type one of the manifest typeList values
     * @param string $lang accept-language for GK messages
     *
     * @return array see request()
     */
    public function uploadTradeDocument($hash, $content, $name, $description, $type, $lang = 'pl')
    {
        return $this->request('POST', 'order/tradeDocument', [], [
            'hash' => $hash,
            'content' => $content,
            'name' => $name,
            'description' => $description,
            'type' => $type,
        ], $lang);
    }

    /**
     * GET /order/tradeDocument — raw PDF bytes in the response body.
     *
     * @return array see request()
     */
    public function downloadTradeDocument($hash, $name, $lang = 'pl')
    {
        return $this->request('GET', 'order/tradeDocument', ['hash' => $hash, 'name' => $name], null, $lang);
    }

    /**
     * DELETE /order/tradeDocument — GK answers 204 (no body); rejected once synced.
     *
     * @return array see request()
     */
    public function deleteTradeDocument($hash, $name, $lang = 'pl')
    {
        return $this->request('DELETE', 'order/tradeDocument', ['hash' => $hash, 'name' => $name], null, $lang);
    }

    /**
     * POST /order/tradeDocument/sync — sends unsynced documents to the carrier
     * (only accepted while the shipment is IN_PROGRESS or IN_TRANSIT).
     *
     * @return array see request()
     */
    public function syncTradeDocuments($hash, $lang = 'pl')
    {
        return $this->request('POST', 'order/tradeDocument/sync', [], ['hash' => $hash], $lang);
    }

    /**
     * Low-level authorized call that never throws on HTTP errors, so callers can
     * handle GK's 201/204/4xx codes themselves. Logs in when there is no token yet
     * and retries once with a fresh token on 401/403 (tokens can be briefly
     * rejected when several requests start at the same time).
     *
     * @param string $method HTTP method
     * @param string $path path relative to the API base, e.g. "order/tradeDocument"
     * @param array $query query string parameters
     * @param array|null $body JSON body
     * @param string $lang accept-language for GK messages
     *
     * @return array ['code' => int, 'body' => string, 'json' => mixed, 'contentType' => string]
     *
     * @throws \Exception when the login itself fails or the request cannot be sent
     */
    public function request($method, $path, array $query = [], $body = null, $lang = 'pl')
    {
        if (!$this->token) {
            $this->login();
        }

        $response = $this->sendRawRequest($method, $path, $query, $body, $lang);
        if (in_array($response['code'], [401, 403], true) && $this->login && $this->password) {
            $this->login();
            $response = $this->sendRawRequest($method, $path, $query, $body, $lang);
        }

        return $response;
    }

    /**
     * Same as request(), without logging in: for public endpoints (points, carriers,
     * countries) when the account's credentials are missing or rejected. GK then applies
     * its guest rate limit (per IP).
     *
     * @return array ['code' => int, 'body' => string, 'json' => mixed, 'contentType' => string]
     *
     * @throws \Exception when the request cannot be sent
     */
    public function requestAsGuest(string $method, string $path, array $query = [], string $lang = 'pl'): array
    {
        $token = $this->token;
        $this->token = null;
        try {
            return $this->sendRawRequest($method, $path, $query, null, $lang);
        } finally {
            $this->token = $token;
        }
    }

    private function sendRawRequest($method, $path, array $query, $body, $lang)
    {
        $url = $this->baseApiUrl . $path . ($query ? ('?' . http_build_query($query)) : '');
        $headers = ['accept-language: ' . ($lang === 'pl' ? 'pl' : 'en')];
        if ($this->token) {
            $headers[] = 'x-auth-token: ' . $this->token;
        }
        if ($this->currency) {
            $headers[] = 'x-currency: ' . $this->currency;
        }

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($curl, CURLOPT_TIMEOUT, 60);
        if ($body !== null) {
            $jsonData = json_encode($body);
            curl_setopt($curl, CURLOPT_POSTFIELDS, $jsonData);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($jsonData);
        }
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $result = curl_exec($curl);
        if ($result === false) {
            $error = curl_error($curl) . ' (' . curl_errno($curl) . ')';
            curl_close($curl);
            Logger::error('GK request ' . $method . ' ' . $path . ' failed: ' . $error);

            throw new \Exception('GlobKurier API request failed: ' . $error);
        }
        $info = curl_getinfo($curl);
        curl_close($curl);

        return [
            'code' => (int) $info['http_code'],
            'body' => (string) $result,
            'json' => json_decode($result, true),
            'contentType' => isset($info['content_type']) ? (string) $info['content_type'] : '',
        ];
    }

    /**
     * HTTP status of the last getLabel() call (0 when the request failed).
     *
     * @var int
     */
    public $lastLabelHttpCode = 0;

    public function getLabel($token, $hash, $lang = null)
    {
        $curl = curl_init();
        $headers = ['x-auth-token: ' . $token];
        if ($lang !== null) {
            // Language of GK's error messages (e.g. "the order was cancelled")
            $headers[] = 'accept-language: ' . ($lang === 'pl' ? 'pl' : 'en');
        }

        curl_setopt_array($curl, [
            CURLOPT_URL => $this->baseApiUrl . 'order/labels?orderHashes[0]=' . $hash,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => $headers,
        ]);

        $response = curl_exec($curl);
        $this->lastLabelHttpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        curl_close($curl);

        return $response;
    }
}
