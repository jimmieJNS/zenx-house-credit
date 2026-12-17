<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;
class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/admin/includes/classes/JnsHouseCreditManager.php';
        JnsHouseCreditManager::ensureSchema();
        // 'On Account' order status: house-account orders land on it
        // automatically, and it shows in admin/POS status dropdowns
        // (they read the orders_status table). If the payment module is
        // already installed with Set Order Status left at default (0),
        // point it at the new status; a deliberate choice is left alone.
        $onAccountId = JnsHouseCreditManager::ensureOrderStatus();
        if ($onAccountId > 0) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='" . (int)$onAccountId . "' WHERE configuration_key='MODULE_PAYMENT_JNS_HOUSE_CREDIT_ORDER_STATUS_ID' AND (configuration_value='0' OR configuration_value='')");
        }
        zen_deregister_admin_pages(['toolsJnsHouseCredit']);
        zen_register_admin_page('toolsJnsHouseCredit', 'BOX_TOOLS_JNS_HOUSE_CREDIT', 'FILENAME_JNS_HOUSE_CREDIT', '', 'customers', 'Y', 30);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key) VALUES (1, 'toolsJnsHouseCredit')");
        parent::executeInstall();
    }
    protected function executeUninstall()
    {
        // Keep all credit data (accounts, ledger, audit) on uninstall.
        zen_deregister_admin_pages(['toolsJnsHouseCredit']);
        parent::executeUninstall();
    }
}
