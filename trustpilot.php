<?php

/**
 * Trustpilot Module
 * Modified by Arte e Informatica in 2026. See THIRD-PARTY-NOTICES.md.
 *
 *  @author    Trustpilot
 *  @copyright Trustpilot
 *  @license   https://opensource.org/licenses/OSL-3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

if (!defined('TP_PATH_ROOT')) {
    define('TP_PATH_ROOT', dirname(__FILE__));
}

define('__ORDERCONFIRMEDSTATE__', '2');
define('__TRUSTPILOTORDERCONFIRMED__', 'trustpilotOrderConfirmed');
define('__SHIPPEDSTATE__', '4');
define('__DELIVEREDSTATE__', '5');
define('__ACCEPTED__', 202);
define('__ASSETS_JS_DIR__', __PS_BASE_URI__ . 'modules/trustpilot/views/js');

include_once TP_PATH_ROOT . '/orders.php';
include_once TP_PATH_ROOT . '/config.php';
include_once TP_PATH_ROOT . '/pastOrders.php';
include_once TP_PATH_ROOT . '/products.php';
include_once TP_PATH_ROOT . '/trustbox.php';
include_once TP_PATH_ROOT . '/viewLoader.php';
include_once TP_PATH_ROOT . '/apiClients/TrustpilotHttpClient.php';
include_once TP_PATH_ROOT . '/pluginStatus.php';

class Trustpilot extends Module
{
    public $httpClient;

    private $trustpilotPluginStatus;

    /** @var bool[] Order history events already processed in this request. */
    private $processedHistory = [];

    public function __construct()
    {
        $this->name = 'trustpilot';
        $this->version = '2.50.881';
        $this->tab = 'checkout';
        $this->author = 'Trustpilot';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.5',
            'max' => _PS_VERSION_,
        ];
        if (_PS_VERSION_ <= '1.7') {
            $this->ps_versions_compliancy['max'] = '1.7';
        }
        $this->bootstrap = true;

        $this->httpClient = new TrustpilotHttpClient(TrustpilotConfig::getInstance()->apiUrl);
        $this->trustpilotPluginStatus = new TrustpilotPluginStatus();

        parent::__construct();
        $this->displayName = $this->l('Trustpilot reviews');
        $this->description = $this->l('The Trustpilot Review extension makes it simple and easy for merchants to collect reviews from their customers to power their marketing efforts, increase sales conversion, build their online reputation and draw business insights.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall?');
    }

    /** Create the menu entry or migrate the existing one without changing its ID. */
    public function installTab()
    {
        $id = (int) Tab::getIdFromClassName('TrustpilotTab');
        $tab = new Tab($id ?: null);
        if ($id && $tab->module !== $this->name) {
            return false;
        }
        if (!$id) {
            $tab->active = true;
            $tab->class_name = 'TrustpilotTab';
            $tab->module = $this->name;
            $tab->name = [];
        }
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = 'Trustpilot';
        }
        $tab->id_parent = version_compare(_PS_VERSION_, '1.7', '<') ? 0
            : (int) Tab::getIdFromClassName('AdminParentModulesSf');
        if (!$tab->id_parent && version_compare(_PS_VERSION_, '1.7', '>=')) {
            $tab->id_parent = (int) Tab::getIdFromClassName('AdminParentModules');
        }

        return (bool) $tab->save();
    }

    public function hookDisplayBackOfficeHeader($params)
    {
        $this->context->controller->addCSS($this->_path . 'views/css/menuTabIcon.min.css');
    }

    public function uninstallTabs()
    {
        $moduleTabs = Tab::getCollectionFromModule($this->name);
        if (!empty($moduleTabs)) {
            foreach ($moduleTabs as $moduleTab) {
                $moduleTab->delete();
            }
        }

        return true;
    }

    /** Return the product information required by category widgets. */
    public function updateProductList($products)
    {
        $trustbox = TrustpilotTrustbox::getInstance($this->context);

        return $trustbox->loadCategoryProductData($products, $this->getLanguageId());
    }

    public function install()
    {
        return parent::install() && $this->installTab() && $this->registerHooks();
    }

    public function uninstall()
    {
        $this->uninstallTabs();
        $config = TrustpilotConfig::getInstance();

        return $config->deleteConfigValues()
            && parent::uninstall();
    }

    public function getContent()
    {
        $helper = new TrustpilotViewLoader($this->context);
        $this->context->smarty->assign(
            $helper->getValues()
        );

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'trustpilot/views/templates/admin/admin.tpl');
    }

    public function hookDisplayHeader($params)
    {
        if (!$this->active) {
            Logger::addLog('Trustpilot module: Skipping trustpilot script rendering. Module is not active', 2);

            return;
        }

        $config = TrustpilotConfig::getInstance();
        $trustbox = TrustpilotTrustbox::getInstance($this->context);
        $trustbox_settings = $config->getFromMasterSettings('trustbox');
        $this->context->smarty->assign(
            [
                'script_url' => $config->script_url,
                'key' => $config->getFromMasterSettings('general')->key,
                'widget_script_url' => $config->widget_script_url,
                'preview_script_url' => $config->preview_script_url,
                'preview_css_url' => $config->preview_css_url,
                'integration_app_url' => $this->getDomainName($config->integration_app_url),
                'register_js_dir' => __ASSETS_JS_DIR__ . '/tp_register.min.js',
                'trustbox_js_dir' => __ASSETS_JS_DIR__ . '/tp_trustbox.min.js?v=' . rawurlencode($this->version),
                'preview_js_dir' => __ASSETS_JS_DIR__ . '/tp_preview.min.js',
                'trustpilot_ajax_url' => $this->context->link->getModuleLink('trustpilot', 'trustpilotajax'),
                'trustbox_settings' => $trustbox->loadTrustboxes($trustbox_settings, $this->getLanguageId()),
            ]
        );

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'trustpilot/views/templates/hook/head.tpl');
    }

    public function hookDisplayBeforeBodyClosingTag($params)
    {
        if (!$this->active) {
            Logger::addLog('Trustpilot module: Skipping trustpilot script rendering. Module is not active', 2);

            return;
        }

        $config = TrustpilotConfig::getInstance();
        $trustbox = TrustpilotTrustbox::getInstance($this->context);
        $trustbox_settings = $config->getFromMasterSettings('trustbox');
        $this->context->smarty->assign(
            [
                'trustbox_settings' => $trustbox->loadTrustboxes($trustbox_settings, $this->getLanguageId()),
            ]
        );

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'trustpilot/views/templates/hook/bottom.tpl');
    }

    public function hookDisplayFooter($params)
    {
        return $this->hookDisplayBeforeBodyClosingTag($params);
    }

    public function hookDisplayOrderConfirmation($params)
    {
        if (!$this->active) {
            Logger::addLog('Trustpilot module: Skipping invitation sending. Module is not active', 2);

            return;
        }

        if (!$this->isModuleConfigured()) {
            Logger::addLog('Trustpilot module: Skipping invitation sending. Trustpilot module is not configured.', 2);

            return;
        }

        $host = parse_url(_PS_BASE_URL_, PHP_URL_HOST);
        $code = $this->trustpilotPluginStatus->checkPluginStatus($host);
        if ($code > 250 && $code < 254) {
            Logger::addLog(
                'Trustpilot module: Skipping invitation sending from confirmation page. Trustpilot module is disabled.'
            );

            return;
        }

        $orders = new TrustpilotOrders($this->context);
        $invitation = $orders->getInvitation($params, 'displayOrderConfirmation');
        $mapped_invitation_trigger
            = TrustpilotConfig::getInstance()->getFromMasterSettings('general')->mappedInvitationTrigger;
        if (!in_array(__TRUSTPILOTORDERCONFIRMED__, $mapped_invitation_trigger)) {
            $invitation['payloadType'] = 'OrderStatusUpdate';
        }

        try {
            $order = isset($params['order']) ? $params['order'] : $params['objOrder'];
            $currency = new CurrencyCore($order->id_currency);
            $invitation['totalCost'] = $order->total_paid;
            $invitation['currency'] = $currency->iso_code;
        } catch (Exception $e) {
            $message = 'Unable to get order total cost';
            Logger::addLog($message . ' Error: ' . $e->getMessage(), 2);
            $this->logError($e, $message);
        } catch (Throwable $e) {
            $message = 'Unable to get order total cost';
            Logger::addLog($message . ' Error: ' . $e->getMessage(), 2);
            $this->logError($e, $message);
        }

        $this->context->smarty->assign(
            [
                'invitation' => $invitation,
                'invite_js_dir' => __ASSETS_JS_DIR__ . '/tp_invite.min.js',
            ]
        );

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'trustpilot/views/templates/hook/confirmation.tpl');
    }

    /** Legacy fallback for shops without the persisted order history hook. */
    public function hookPostUpdateOrderStatus($params)
    {
        if (version_compare(_PS_VERSION_, '1.7', '<')) {
            $this->sendBackendInvitation($params, 'postUpdateOrderStatus');
        }
    }

    /** Dispatch only the persisted transition on modern shops. */
    public function hookActionOrderHistoryAddAfter($params)
    {
        if (empty($params['order_history']) || version_compare(_PS_VERSION_, '1.7', '<')) {
            return;
        }
        $history = $params['order_history'];
        if (!($history instanceof OrderHistory) || !Validate::isLoadedObject($history)
            || !Validate::isUnsignedId($history->id_order) || !$history->id_order
            || !Validate::isUnsignedId($history->id_order_state) || !$history->id_order_state
            || isset($this->processedHistory[(int) $history->id])) {
            return;
        }
        $state = new OrderState((int) $history->id_order_state, (int) $this->getLanguageId());
        if (!Validate::isLoadedObject($state)) {
            return;
        }
        $this->processedHistory[(int) $history->id] = true;
        $this->sendBackendInvitation([
            'newOrderStatus' => $state,
            'id_order' => (int) $history->id_order,
        ], 'actionOrderHistoryAddAfter');
    }

    public function sendBackendInvitation($params, $hook)
    {
        try {
            if (!$this->active) {
                Logger::addLog('Trustpilot module: Skipping invitation sending. Module is not active', 2);

                return;
            }

            if (!$this->isModuleConfigured()) {
                Logger::addLog(
                    'Trustpilot module: Skipping invitation sending. Trustpilot module is not configured.',
                    2
                );

                return;
            }

            $host = parse_url(_PS_BASE_URL_, PHP_URL_HOST);
            $code = $this->trustpilotPluginStatus->checkPluginStatus($host);
            if ($code > 250 && $code < 254) {
                Logger::addLog(
                    'Trustpilot module: Skipping invitation sending from backend. Trustpilot module is disabled.'
                );

                return;
            }

            $config = TrustpilotConfig::getInstance();
            $key = $config->getFromMasterSettings('general')->key;
            $orders = new TrustpilotOrders($this->context);
            $invitation = $orders->getInvitation($params, $hook, false);
            if (in_array(
                (string) $params['newOrderStatus']->id,
                $config->getFromMasterSettings('general')->mappedInvitationTrigger
            )) {
                $response = $this->httpClient->postInvitation($key, $invitation);
                if ($response['code'] == __ACCEPTED__) { // request to send products & skus
                    $invitation = $orders->getInvitation($params, $hook);
                    $response = $this->httpClient->postInvitation($key, $invitation);
                }
                $orders->handleSingleResponse($response, $invitation);
            } else {
                $invitation['payloadType'] = 'OrderStatusUpdate';
                $this->httpClient->postInvitation($key, $invitation);
            }
        } catch (Exception $e) {
            $message = 'Trustpilot module: Unable to process order status change event';
            Logger::addLog($message . ' Error: ' . $e->getMessage(), 3);
            $this->logError($e, $message);
        } catch (Throwable $e) {
            $message = 'Trustpilot module: Unable to process order status change event';
            Logger::addLog($message . ' Error: ' . $e->getMessage(), 3);
            $this->logError($e, $message);
        }
    }

    public function hookFilterProductSearch($params)
    {
        if (empty($params['searchVariables']['products']) || !is_array($params['searchVariables']['products'])) {
            return;
        }
        $products = $params['searchVariables']['products'];
        $productIds = array_map(function ($item) {
            return isset($item['id_product']) ? (int) $item['id_product'] : 0;
        }, $products);

        $trustbox = TrustpilotTrustbox::getInstance($this->context);
        $trustbox->setProducts(json_encode($productIds), $this->getLanguageId());
    }

    private function registerHooks()
    {
        $common_hooks = [
            'displayOrderConfirmation',
            'displayHeader',
            version_compare(_PS_VERSION_, '1.7', '<') ? 'postUpdateOrderStatus' : 'actionOrderHistoryAddAfter',
            'displayBackOfficeHeader',
        ];
        $hooks_v17 = ['displayBeforeBodyClosingTag', 'filterProductSearch']; // v1.7 +
        $hooks_v16 = ['displayFooter'];                                      // v1.6 and older
        $hooks = array_merge($common_hooks, version_compare(_PS_VERSION_, '1.7', '<') ? $hooks_v16 : $hooks_v17);
        foreach ($hooks as $hook) {
            if ($hook !== 'actionOrderHistoryAddAfter' && !Hook::getIdByName($hook)) {
                Logger::addLog('Trustpilot module: ' . $hook . ' hook was not found', 2);

                return false;
            }
            if (!$this->registerHook($hook)) {
                Logger::addLog('Trustpilot module: Failed to register ' . $hook . ' hook', 2);

                return false;
            }
        }

        return true;
    }

    private function isModuleConfigured()
    {
        return $this->isValidLength(TrustpilotConfig::getInstance()->getFromMasterSettings('general')->key, 64);
    }

    private function isValidLength($value, $maxlength = 254)
    {
        return is_string($value) && $value !== '' && strlen($value) <= $maxlength;
    }

    private function getDomainName($base_url)
    {
        $protocol = (!empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off'
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443))
            || Tools::usingSecureMode() ? 'https:' : 'http:';
        $domainName = $protocol . $base_url;

        return $domainName;
    }

    private function getLanguageId()
    {
        return !empty($this->context->language->id)
            ? (int) $this->context->language->id
            : (int) Configuration::get('PS_LANG_DEFAULT');
    }

    /** Forward diagnostics only when the module instance is available. */
    public static function reportError($exception, $description)
    {
        $module = Module::getInstanceByName('trustpilot');
        if ($module instanceof self) {
            $module->logError($exception, $description);
        }
    }

    public function logError($e, $description, $optional = [])
    {
        try {
            $log = [
                'error' => get_class($e),
                'description' => $description,
                'platform' => 'PrestaShop',
                'version' => $this->version,
                'method' => $this->getMethodName($e),
                'variables' => [],
            ];
            $this->httpClient->postLog($log);
        } catch (Exception $ex) {
            $exception = 'Trustpilot module: Unable to log error. Error: ' . $ex->getMessage();
            Logger::addLog($exception, 3);
        } catch (Throwable $ex) {
            $exception = 'Trustpilot module: Unable to log error. Error: ' . $ex->getMessage();
            Logger::addLog($exception, 3);
        }
    }

    private function getMethodName($e)
    {
        $trace = $e->getTrace();
        if (array_key_exists(0, $trace)) {
            $firstNode = $trace[0];
            if (array_key_exists('function', $firstNode)) {
                return $firstNode['function'];
            }
        }

        return '';
    }
}
