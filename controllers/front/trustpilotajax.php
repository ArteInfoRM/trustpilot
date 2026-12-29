<?php

/**
 * Trustpilot Module
 *
 *  @author    Trustpilot
 *  @copyright Trustpilot
 *  @license   https://opensource.org/licenses/OSL-3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class TrustpilotTrustpilotAjaxModuleFrontController extends ModuleFrontController
{
    /** Only product data for public category widgets belongs on the storefront. */
    public function postProcess()
    {
        header('Content-Type: application/json');
        $raw = Tools::getValue('settings');
        if (!is_string($raw) || strlen($raw) > 32768 || false === ($decoded = base64_decode($raw, true))) {
            header('HTTP/1.1 400 Bad Request');
            exit;
        }
        parse_str($decoded, $query);
        if (!($this->module instanceof Trustpilot) || !isset($query['action'], $query['products']) || $query['action'] !== 'get_category_product_info'
            || !is_string($query['products'])) {
            header('HTTP/1.1 400 Bad Request');
            exit;
        }
        exit(json_encode(['categoryProductsData' => $this->module->updateProductList($query['products'])]));
    }
}
