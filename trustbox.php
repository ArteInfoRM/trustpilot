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

include_once __DIR__ . '/orders.php';

class TrustpilotTrustbox
{
    public $orders;

    protected static $instance;

    protected $products;

    public static function getInstance($context)
    {
        // If the single instance hasn't been set, set it now.
        if (null == self::$instance) {
            self::$instance = new self($context);
        }

        return self::$instance;
    }

    public function __construct($context)
    {
        $this->orders = new TrustpilotOrders($context);
    }

    public function isPage($page_name)
    {
        $controller_name = Tools::getValue('controller');

        return $controller_name == $page_name;
    }

    public function setProducts($productIds, $langId)
    {
        $this->products = $this->loadCategoryProductData($productIds, $langId);
    }

    public function loadTrustboxes($settings, $langId)
    {
        if (!$settings instanceof stdClass) {
            return (object) ['trustboxes' => []];
        }
        if (!empty($settings->trustboxes) && is_array($settings->trustboxes)) {
            $currentUrl = $this->getCurrentUrl();
            $includeSku = $this->isPage('product');
            $loadedTrustboxes = $this->loadPageTrustboxes($settings, $currentUrl, $langId, $includeSku);

            if ($this->isPage('product')) {
                $loadedTrustboxes = array_merge(
                    (array) $this->loadPageTrustboxes(
                        $settings,
                        'product',
                        $langId,
                        true
                    ),
                    (array) $loadedTrustboxes
                );
            }
            if ($this->isPage('category')) {
                $loadedTrustboxes = array_merge(
                    (array) $this->loadPageTrustboxes($settings, 'category', $langId),
                    (array) $loadedTrustboxes
                );
                if ($this->repeatData($loadedTrustboxes)) {
                    $settings->categoryProductsData = $this->products;
                }
            }
            if ($this->isPage('index')) {
                $loadedTrustboxes = array_merge(
                    (array) $this->loadPageTrustboxes($settings, 'landing', $langId),
                    (array) $loadedTrustboxes
                );
            }
            if (count($loadedTrustboxes) > 0) {
                $settings->trustboxes = $loadedTrustboxes;

                return $settings;
            }
        }
        $settings->trustboxes = [];

        return $settings;
    }

    private function repeatData($trustBoxes)
    {
        foreach ($trustBoxes as $trustbox) {
            if (property_exists($trustbox, 'repeat') && $trustbox->repeat) {
                return true;
            }
        }

        return false;
    }

    public function loadCategoryProductData($productIds, $langId)
    {
        $config = TrustpilotConfig::getInstance();
        $skuSelector = $config->getFromMasterSettings('skuSelector');
        $productList = [];
        $ids = is_string($productIds) ? json_decode($productIds) : null;
        if (!is_array($ids) || count($ids) > 500) {
            return [];
        }
        foreach ($ids as $id) {
            if ((!is_string($id) && !is_int($id)) || !Validate::isUnsignedId($id) || !(int) $id) {
                return [];
            }
        }
        foreach (array_unique($ids) as $productId) {
            try {
                $customer = Context::getContext()->customer;
                $variationSkus = $variationIds = [];
                $product = new Product((int) $productId, false, (int) $langId);
                if (!Validate::isLoadedObject($product) || !$product->active || !$product->isAssociatedToShop()
                    || !$product->checkAccess($customer instanceof Customer ? (int) $customer->id : 0)) {
                    continue;
                }

                $id = $product->id;
                $sku = $this->orders->getAttribute($product, null, 'skuSelector', $langId);

                $combinations = $product->getAttributeCombinations($langId);
                foreach ($combinations as $combination) {
                    array_push($variationIds, $combination['id_product_attribute']);
                    $filledSkuSelector = $skuSelector != 'none' && $skuSelector != '';
                    $variationSku = $filledSkuSelector && array_key_exists($skuSelector, $combination)
                        ? $combination[$skuSelector]
                        : '';
                    if (isset($variationSku) && $variationSku != '') {
                        array_push($variationSkus, $variationSku);
                    }
                }
                array_push($productList, [
                    'sku' => $sku,
                    'id' => $id,
                    'variationIds' => $variationIds,
                    'variationSkus' => $variationSkus,
                    'productUrl' => $product->getLink() ?: '',
                    'name' => $product->name,
                ]);
            } catch (Exception $e) {
                $message = 'Problems getting product details';
                Logger::addLog($message . ' Error: ' . $e->getMessage(), 2);
                Trustpilot::reportError($e, $message);
            } catch (Throwable $e) {
                $message = 'Problems getting product details';
                Logger::addLog($message . ' Error: ' . $e->getMessage(), 2);
                Trustpilot::reportError($e, $message);
            }
        }

        return $productList;
    }

    private function loadSkus($product, $skuSelector, $langId, $includeIds)
    {
        $skus = [];
        if ($includeIds) {
            array_push($skus, TRUSTPILOT_PRODUCT_ID_PREFIX . $product->id);
        }
        $sku = $this->orders->getAttribute($product, null, 'skuSelector', $langId);
        if (isset($sku) && $sku != '') {
            array_push($skus, $sku);
        }
        $combinations = $product->getAttributeCombinations($langId);
        if (isset($combinations)) {
            foreach ($combinations as $combination) {
                if ($includeIds) {
                    array_push($skus, TRUSTPILOT_PRODUCT_ID_PREFIX . $combination['id_product_attribute']);
                }
                $filledSkuSelector = $skuSelector != 'none' && $skuSelector != '';
                $variationSku = $filledSkuSelector && array_key_exists($skuSelector, $combination)
                    ? $combination[$skuSelector]
                    : '';
                if (isset($sku) && $sku != '') {
                    array_push($skus, $sku);
                }
            }
        }

        return implode(',', array_unique($skus, SORT_STRING));
    }

    private function loadPageTrustboxes($settings, $page, $langId, $includeSku = false)
    {
        $data = [];
        $config = TrustpilotConfig::getInstance();
        $skuSelector = $config->getFromMasterSettings('skuSelector');
        foreach ($settings->trustboxes as $trustbox) {
            if (!($trustbox instanceof stdClass) || !isset($trustbox->page, $trustbox->enabled) || !is_string($trustbox->page)) {
                continue;
            }
            if ((rtrim($trustbox->page, '/') == $page || $this->checkCustomPage($trustbox->page, $page))
                && $trustbox->enabled == 'enabled') {
                if ($includeSku) {
                    $productId = $this->getProductId();
                    if (!$productId) {
                        continue;
                    }
                    $product = new Product($productId, false, (int) $langId);
                    if (!Validate::isLoadedObject($product)) {
                        continue;
                    }
                    $sku = $this->loadSkus($product, $skuSelector, $langId, true);
                    if (strlen($sku) > MAX_SKU_LENGTH) {
                        $sku = $this->loadSkus($product, $skuSelector, $langId, false);
                    }
                    $trustbox->sku = $sku;
                    $trustbox->name = $product->name;
                }
                array_push($data, $trustbox);
            }
        }

        return $data;
    }

    private function checkCustomPage($tbPage, $page)
    {
        return
            $tbPage == strtolower(base64_encode($page . '/'))
            || $tbPage == strtolower(base64_encode($page))
            || $tbPage == strtolower(base64_encode(rtrim($page, '/')))
        ;
    }

    private function getProductId()
    {
        $id = Tools::getValue('id_product');

        return (is_string($id) || is_int($id)) && Validate::isUnsignedId($id) ? (int) $id : 0;
    }

    private function getCurrentUrl()
    {
        $protocol = (!empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off'
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443))
            || Tools::usingSecureMode() ? 'https:' : 'http:';

        return $protocol . '//' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    }
}
