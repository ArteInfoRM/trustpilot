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

require_once dirname(__FILE__) . '/../../trustpilot.php';

class TrustpilotTabController extends AdminController
{
    /** @var Trustpilot */
    public $module;

    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
        $this->module = Module::getInstanceByName('trustpilot');
        $this->lang = (!isset($this->context->cookie) || !is_object($this->context->cookie)) ?
            (int)Configuration::get('PS_LANG_DEFAULT') : (int)$this->context->cookie->id_lang;
    }

    /** Render the same settings as the module manager. */
    public function renderList()
    {
        return $this->module->getContent();
    }

    /** Use the employee session and the native admin token for privileged commands. */
    public function ajaxProcessTrustpilot()
    {
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->module || !$this->module->active
            || !Validate::isLoadedObject($this->context->employee) || !$this->checkToken()
            || !$this->access('edit')) {
            header('HTTP/1.1 403 Forbidden');
            exit;
        }
        $raw = Tools::getValue('settings');
        if (is_string($raw) && strlen($raw) <= 2097152 && false !== ($decoded = base64_decode($raw, true))) {
            parse_str($decoded, $query);
            if (isset($query['action']) && is_string($query['action'])) {
                $result = $this->runTrustpilotCommand($query);
                if ($result !== false) {
                    exit(json_encode($result));
                }
            }
        }
        header('HTTP/1.1 400 Bad Request');
        exit;
    }

    /** Dispatch a supported command in the current back-office shop scope. */
    protected function runTrustpilotCommand(array $query)
    {
        $scope = Shop::getContext();
        $config = TrustpilotConfig::getInstance();
        $orders = new TrustpilotPastOrders($this->context, $scope);
        switch ($query['action']) {
            case 'reload_trustpilot_settings':
                return ['pluginVersion' => $config->version, 'basis' => 'plugin'];
            case 'get_category_product_info':
                if (!isset($query['products']) || !is_string($query['products'])) {
                    return false;
                }

                return ['categoryProductsData' => $this->module->updateProductList($query['products'])];
            case 'save_changes':
                return $this->saveTrustpilotSettings($query, $scope);
            case 'sync_past_orders':
                if (!isset($query['sync']) || !is_string($query['sync'])
                    || !preg_match('/^[1-9][0-9]{0,3}$/D', $query['sync'])) {
                    return false;
                }
                $orders->sync((int) $query['sync']);
                break;
            case 'resync_past_orders':
                $orders->resync();
                break;
            case 'show_past_orders_initial':
                if (!isset($query['showPastOrdersInitial'])
                    || !in_array($query['showPastOrdersInitial'], ['true', 'false', '1', '0'], true)) {
                    return false;
                }
                $config->setConfigValues('show_past_orders_initial', $query['showPastOrdersInitial'], $scope);
                break;
            case 'is_past_orders_synced':
                break;
            case 'check_product_skus':
                if (!isset($query['skuSelector']) || !is_string($query['skuSelector'])
                    || !$this->isProductSelector($query['skuSelector'])) {
                    return false;
                }
                $products = new TrustpilotProducts($this->context);

                return ['skuScannerResults' => $products->checkSkus($query['skuSelector'])];
            default:
                return false;
        }
        $info = $orders->getPastOrdersInfo();
        $info['basis'] = 'plugin';

        return $info;
    }

    /** Restrict product fields to the choices offered by the integration. */
    private function isProductSelector($value)
    {
        $loader = new TrustpilotViewLoader($this->context);

        return is_string($value) && in_array($value, json_decode($loader->getProductIdentificationOptions(), true), true);
    }

    /** Accept one JSON setting at a time and keep the shop scope server-side. */
    private function saveTrustpilotSettings(array $query, $scope)
    {
        $fields = ['settings' => 'master_settings', 'customTrustboxes' => 'custom_trustboxes', 'pageUrls' => 'page_urls'];
        $values = array_intersect_key($query, $fields);
        if (count($values) !== 1 || !is_string(current($values))) {
            return false;
        }
        $field = key($values);
        $data = json_decode(current($values), false, 32);
        if (!is_object($data) && !is_array($data)) {
            return false;
        }
        if ($field === 'settings') {
            if (!isset($data->general->key, $data->general->mappedInvitationTrigger, $data->trustbox->trustboxes)
                || !is_string($data->general->key) || !preg_match('/^[a-zA-Z0-9_-]{0,64}$/D', $data->general->key)
                || !is_array($data->general->mappedInvitationTrigger) || !is_array($data->trustbox->trustboxes)) {
                return false;
            }
            foreach (['skuSelector', 'mpnSelector', 'gtinSelector'] as $selector) {
                if (isset($data->{$selector}) && !$this->isProductSelector($data->{$selector})) {
                    return false;
                }
            }
            if (!isset($data->pastOrderStatuses) || !is_array($data->pastOrderStatuses)) {
                return false;
            }
            foreach ($data->pastOrderStatuses as $status) {
                if ((!is_int($status) && !is_string($status)) || !Validate::isUnsignedId($status) || !(int) $status) {
                    return false;
                }
            }
            foreach ($data->general->mappedInvitationTrigger as $trigger) {
                if ($trigger !== __TRUSTPILOTORDERCONFIRMED__ && ((!is_int($trigger) && !is_string($trigger))
                    || !Validate::isUnsignedId($trigger) || !(int) $trigger)) {
                    return false;
                }
            }
        }
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return $json && TrustpilotConfig::getInstance()->setConfigValues($fields[$field], $json, $scope)
            ? ['saved' => true] : false;
    }
}
