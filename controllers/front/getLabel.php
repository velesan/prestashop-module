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
class GlobkuriermoduleGetLabelModuleFrontController extends ModuleFrontController
{
    public function init()
    {
        $this->page_name = 'getlabel';
        parent::init();

        $return = [];
        $rawHash = isset($_REQUEST['hash']) ? $_REQUEST['hash'] : '';
        $hash = preg_match('/^[a-zA-Z0-9_-]{1,128}$/', $rawHash) ? $rawHash : '';
        $ajax = isset($_REQUEST['ajax']) ? (int) $_REQUEST['ajax'] : 0;
        if (empty($hash)) {
            // Missing or malformed hash: without this the front controller would go on to
            // render a page with no template (Smarty fatal error)
            if ($ajax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'errors' => htmlspecialchars($this->getGkErrorMessage(null), ENT_QUOTES, 'UTF-8'),
                    'status' => false,
                ]);
                exit;
            }
            $this->renderLabelError($this->getGkErrorMessage(null));
        }
        if (!empty($hash)) {
            $c = new Globkuriermodule\Common\Config();
            $gkApiEnv = isset($c->gkApiEnv) ? (int) $c->gkApiEnv : 1;
            $api = new Globkuriermodule\Common\GlobkurierApi($c->login, $c->password, $c->apiKey, $gkApiEnv);
            $api->login();
            $token = $api->getToken();
            $request = $api->getLabel($token, $hash, $this->context->language->iso_code);
            // Only a 2xx non-JSON body is a label. GK answers an error with JSON (e.g. 404
            // "the order was cancelled, the label can no longer be downloaded"); a proxy
            // error page (502/503 HTML) must not be saved as the label file either
            $httpCode = (int) $api->lastLabelHttpCode;
            if (!is_string($request) || trim($request) === '' || $httpCode < 200 || $httpCode >= 300
                || is_array(json_decode($request, true))) {
                $message = $this->getGkErrorMessage($request);
                if ($ajax) {
                    $return['errors'] = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
                    $return['status'] = false;
                    header('Content-Type: application/json');
                    echo json_encode($return);
                    exit;
                }
                $this->renderLabelError($message);
            }
            if ($ajax) {
                $return['status'] = true;
                echo json_encode($return);
                exit;
            }
            // basename() on top of the already-whitelisted $hash is redundant in practice
            // (the regex above only allows [a-zA-Z0-9_-]) but makes the path-traversal
            // mitigation unambiguous to static analyzers scanning this sink.
            $dir = __DIR__ . '/../../files/' . basename($hash) . '.pdf';
            file_put_contents($dir, $request);
            $size = filesize($dir);
            header('Content-Type: application/pdf');
            header('Content-Length: ' . $size);
            header('Content-Disposition: attachment; filename="' . basename($hash . '.pdf') . '"');
            ob_end_flush();
            @readfile($dir);
            exit;
        }
    }

    /**
     * GK's own message from an error answer of order/labels ({"fields": {...}} or
     * {"message": ...}), or the generic "label not available" text.
     *
     * @param mixed $response raw GK answer
     *
     * @return string plain text (not escaped)
     */
    private function getGkErrorMessage($response)
    {
        $messages = [];
        $body = is_string($response) ? json_decode($response, true) : null;
        if (is_array($body)) {
            if (!empty($body['fields']) && is_array($body['fields'])) {
                foreach ($body['fields'] as $field) {
                    if (is_string($field) && $field !== '') {
                        $messages[] = $field;
                    }
                }
            } elseif (!empty($body['message']) && is_string($body['message'])) {
                $messages[] = $body['message'];
            }
        }

        return $messages
            ? implode(' ', $messages)
            : $this->module->l('Package label file is not available for this shipment.', 'getLabel');
    }

    /**
     * Readable page for a label opened in a new tab (instead of raw JSON).
     *
     * @param string $message plain text
     */
    private function renderLabelError($message)
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'
            . htmlspecialchars($this->module->l('Label not available', 'getLabel'), ENT_QUOTES, 'UTF-8')
            . '</title></head><body style="font-family:sans-serif;padding:40px;color:#333;">'
            . '<h3>' . htmlspecialchars($this->module->l('Label not available', 'getLabel'), ENT_QUOTES, 'UTF-8') . '</h3>'
            . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
            . '</body></html>';
        exit;
    }
}
