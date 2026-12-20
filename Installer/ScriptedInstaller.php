<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;
class ScriptedInstaller extends ScriptedInstallBase
{

    /** Rename legacy (pre-zenx_) tables to zenx_ names, preserving data.
     *  Runs on install/upgrade before schema creation. If both legacy and
     *  zenx_ tables exist, nothing is renamed or dropped. */
    private function zenxRenameLegacyTables(): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $map = ['jns_house_credit_settings' => 'zenx_house_credit_settings'];
        $exists = function (string $t) use ($db): bool {
            $r = $db->Execute("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . zen_db_input($t) . "'");
            return (int)$r->fields['c'] > 0;
        };
        foreach ($map as $legacy => $new) {
            foreach (array_unique([$prefix . $legacy, $legacy]) as $from) {
                $to = $prefix . $new;
                if ($from !== $to && $exists($from) && !$exists($to) && !$exists($new)) {
                    $db->Execute("RENAME TABLE `" . $from . "` TO `" . $to . "`");
                    break;
                }
            }
        }
    }

    /**
     * Rename migration: releases before v1.0.2 shipped under the legacy
     * plugin folder/identity JnsHouseCredit; this release ships as ZenxHouseCredit.
     * Configuration keys, tables, settings and merchant data are
     * preserved untouched. This removes the legacy plugin registration,
     * moves version history and admin-profile access to the new
     * identity, deregisters the legacy admin page(s), and rewrites any
     * stored set_function/use_function strings that named legacy
     * classes/functions. The legacy strings in this one method are the
     * only place the old identity remains, solely to find and migrate
     * it. After installing v1.0.2 the old plugin folder can be deleted.
     */
    private function migrateRenamedPlugin(): void
    {
        global $db;
        $legacyKey = 'JnsHouseCredit';
        $legacyPages = ['toolsJnsHouseCredit'];
        $newPage = 'toolsZenxHouseCredit';
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $exists = static function (string $table) use ($db): bool {
            $row = $db->Execute("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . zen_db_input($table) . "' LIMIT 1");
            return !$row->EOF;
        };
        $versionsTable = defined('TABLE_PLUGIN_CONTROL_VERSIONS') ? TABLE_PLUGIN_CONTROL_VERSIONS : $prefix . 'plugin_control_versions';
        if ($exists($versionsTable)) {
            $db->Execute("INSERT IGNORE INTO " . $versionsTable . " (unique_key, version, author, zc_versions, infs) SELECT 'ZenxHouseCredit', version, 'zenX', zc_versions, infs FROM " . $versionsTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
            $db->Execute("DELETE FROM " . $versionsTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
        }
        $pluginTable = defined('TABLE_PLUGIN_CONTROL') ? TABLE_PLUGIN_CONTROL : $prefix . 'plugin_control';
        if ($exists($pluginTable)) {
            $db->Execute("DELETE FROM " . $pluginTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES') ? TABLE_ADMIN_PAGES_TO_PROFILES : $prefix . 'admin_pages_to_profiles';
        foreach ($legacyPages as $legacyPage) {
            if ($newPage !== null && $exists($profilesTable)) {
                $db->Execute("INSERT IGNORE INTO " . $profilesTable . " (profile_id, page_key) SELECT profile_id, '" . zen_db_input($newPage) . "' FROM " . $profilesTable . " WHERE page_key = '" . zen_db_input($legacyPage) . "'");
                $db->Execute("DELETE FROM " . $profilesTable . " WHERE page_key = '" . zen_db_input($legacyPage) . "'");
            }
        }
        if ($legacyPages !== [] && function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages($legacyPages);
        }
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $prefix . 'configuration';
        if ($exists($configTable)) {
            $rows = $db->Execute("SELECT configuration_id, set_function, use_function FROM " . $configTable . " WHERE set_function LIKE '%jns%' OR set_function LIKE '%Jns%' OR use_function LIKE '%jns%' OR use_function LIKE '%Jns%'");
            $map = ['JnsHouseCredit' => 'ZenxHouseCredit', 'jns_lac_' => 'zenx_lac_'];
            while (!$rows->EOF) {
                $set = str_replace(array_keys($map), array_values($map), (string)($rows->fields['set_function'] ?? ''));
                $use = str_replace(array_keys($map), array_values($map), (string)($rows->fields['use_function'] ?? ''));
                if ($set !== (string)($rows->fields['set_function'] ?? '') || $use !== (string)($rows->fields['use_function'] ?? '')) {
                    $db->Execute("UPDATE " . $configTable . " SET set_function = '" . zen_db_input($set) . "', use_function = '" . zen_db_input($use) . "' WHERE configuration_id = " . (int)$rows->fields['configuration_id']);
                }
                $rows->MoveNext();
            }
        }
    }

    protected function executeInstall()
    {
        $this->migrateRenamedPlugin();
        $this->zenxRenameLegacyTables();
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/admin/includes/classes/ZenxHouseCreditManager.php';
        ZenxHouseCreditManager::ensureSchema();
        // 'On Account' order status: house-account orders land on it
        // automatically, and it shows in admin/POS status dropdowns
        // (they read the orders_status table). If the payment module is
        // already installed with Set Order Status left at default (0),
        // point it at the new status; a deliberate choice is left alone.
        $onAccountId = ZenxHouseCreditManager::ensureOrderStatus();
        if ($onAccountId > 0) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='" . (int)$onAccountId . "' WHERE configuration_key='MODULE_PAYMENT_JNS_HOUSE_CREDIT_ORDER_STATUS_ID' AND (configuration_value='0' OR configuration_value='')");
        }
        zen_deregister_admin_pages(['toolsZenxHouseCredit']);
        zen_register_admin_page('toolsZenxHouseCredit', 'BOX_TOOLS_ZENX_HOUSE_CREDIT', 'FILENAME_ZENX_HOUSE_CREDIT', '', 'customers', 'Y', 30);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key) VALUES (1, 'toolsZenxHouseCredit')");
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->migrateRenamedPlugin();
        $this->zenxRenameLegacyTables();
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/admin/includes/classes/ZenxHouseCreditManager.php';
        ZenxHouseCreditManager::ensureSchema();
        zen_deregister_admin_pages(['toolsZenxHouseCredit']);
        zen_register_admin_page('toolsZenxHouseCredit', 'BOX_TOOLS_ZENX_HOUSE_CREDIT', 'FILENAME_ZENX_HOUSE_CREDIT', '', 'customers', 'Y', 30);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key) VALUES (1, 'toolsZenxHouseCredit')");
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        // Keep all credit data (accounts, ledger, audit) on uninstall.
        zen_deregister_admin_pages(['toolsZenxHouseCredit', 'toolsJnsHouseCredit']);
        global $db;
        $db->Execute("DELETE FROM " . TABLE_ADMIN_PAGES_TO_PROFILES . " WHERE page_key IN ('toolsZenxHouseCredit', 'toolsJnsHouseCredit')");
        parent::executeUninstall();
    }
}
