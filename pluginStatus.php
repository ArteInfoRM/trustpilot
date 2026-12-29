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

include_once TP_PATH_ROOT . '/config.php';

if (!defined('TP_PATH_ROOT')) {
    define('TP_PATH_ROOT', dirname(__FILE__));
}

class TrustpilotPluginStatus
{
    const SUCCESSFUL_STATUS = 200;

    public static function checkPluginStatus($host)
    {
        $config = TrustpilotConfig::getInstance();
        $plugin_status = json_decode($config->getConfigValues('plugin_status'));

        if ($plugin_status && in_array($host, $plugin_status->blockedDomains)) {
            return $plugin_status->pluginStatus;
        } else {
            return self::SUCCESSFUL_STATUS;
        }
    }

    public static function setPluginStatus($status, $blockedDomains)
    {
        $config = TrustpilotConfig::getInstance();
        $plugin_status = [
            'pluginStatus' => $status,
            'blockedDomains' => $blockedDomains ?: [],
        ];
        $config->setConfigValues('plugin_status', json_encode($plugin_status));
        $isSucces = ((int) $status === self::SUCCESSFUL_STATUS);
        Logger::addLog('Plugin status changed to ' . ($isSucces ? 'enabled': 'disabled'), 2);
    }
}
