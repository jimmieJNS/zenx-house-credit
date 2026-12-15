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
        // Pre-release builds used payment module code jns_house_credit;
        // the code is now jnshousecredit (no underscores). Migrate its
        // configuration keys and installed-modules entry, preserving values.
        foreach (['STATUS', 'SORT_ORDER', 'ORDER_STATUS_ID'] as $suffix) {
            $db->Execute("UPDATE IGNORE " . TABLE_CONFIGURATION
                . " SET configuration_key='MODULE_PAYMENT_JNSHOUSECREDIT_" . $suffix . "'"
                . " WHERE configuration_key='MODULE_PAYMENT_JNS_HOUSE_CREDIT_" . $suffix . "'");
            $db->Execute("DELETE FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key='MODULE_PAYMENT_JNS_HOUSE_CREDIT_" . $suffix . "'");
        }
        $installed = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key='MODULE_PAYMENT_INSTALLED' LIMIT 1");
        if (!$installed->EOF && strpos((string)$installed->fields['configuration_value'], 'jns_house_credit.php') !== false) {
            $value = str_replace('jns_house_credit.php', 'jnshousecredit.php',
                (string)$installed->fields['configuration_value']);
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='"
                . $db->prepare_input($value) . "' WHERE configuration_key='MODULE_PAYMENT_INSTALLED'");
        }
        // 'On Account' order status: house-account orders land on it
        // automatically, and it shows in admin/POS status dropdowns
        // (they read the orders_status table). If the payment module is
        // already installed with Set Order Status left at default (0),
        // point it at the new status; a deliberate choice is left alone.
        $onAccountId = JnsHouseCreditManager::ensureOrderStatus();
        if ($onAccountId > 0) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='" . (int)$onAccountId . "' WHERE configuration_key='MODULE_PAYMENT_JNSHOUSECREDIT_ORDER_STATUS_ID' AND (configuration_value='0' OR configuration_value='')");
        }
        zen_deregister_admin_pages(['toolsJnsHouseCredit']);
        zen_register_admin_page('toolsJnsHouseCredit', 'BOX_TOOLS_JNS_HOUSE_CREDIT', 'FILENAME_JNS_HOUSE_CREDIT', '', 'tools', 'Y', 22);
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
