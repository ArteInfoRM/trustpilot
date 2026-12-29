<?php

/**
 * Trustpilot compatibility changes.
 *
 * @author    Arte e Informatica
 * @copyright 2026 Arte e Informatica
 * @license   https://opensource.org/licenses/OSL-3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/** Preserve settings and replace overlapping status callbacks. */
function upgrade_module_2_50_881($module)
{
    if (!$module->installTab()) {
        return false;
    }
    if (version_compare(_PS_VERSION_, '1.7', '<')) {
        return true;
    }
    if (!$module->registerHook('actionOrderHistoryAddAfter')) {
        return false;
    }
    // Resolve physical IDs because the old module could create an alias as a separate hook.
    foreach (['postUpdateOrderStatus', 'actionOrderStatusPostUpdate'] as $name) {
        $id = (int) Hook::getIdByName($name, false);
        if ($id && !$module->unregisterHook($id)) {
            return false;
        }
    }

    return true;
}
