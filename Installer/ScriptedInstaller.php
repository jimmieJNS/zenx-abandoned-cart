<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Abandoned Cart installer. Idempotent. Fresh installs start with
 * automatic sending OFF and unapproved; a dry run must be reviewed and
 * approved in Customers > zenX Abandoned Cart before anything can send.
 * Legacy JNS_ABANDONED_CART_* values (delay/interval/max/subject) are
 * carried into the new settings when present. Uninstall removes the menu
 * and settings; reminder/opt-out/history tables are kept (purge SQL in
 * README) so a reinstall does not re-email people or lose opt-outs.
 */
class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys)
     *  arrived in Zen Cart 2.0.1; on 2.0.0 do the same work directly. */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $exists = $db->Execute("SELECT configuration_id FROM " . $configTable
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform($configTable, $data);
    }

    private function zenxDeleteConfigurationKeys(array $keys): void
    {
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
            return;
        }
        if (empty($keys)) return;
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $list = implode("','", array_map(static fn ($v) => $db->prepare_input((string)$v), $keys));
        $db->Execute("DELETE FROM " . $configTable
            . " WHERE configuration_key IN ('" . $list . "')");
    }
    protected function executeInstall()
    {
        global $db;
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAbandonedCartManager.php';
        $manager = new JnsAbandonedCartManager();
        $manager->ensureSchema();

        $legacy = [
            'DELAY_DAYS' => 'JNS_ABANDONED_CART_DELAY_DAYS',
            'INTERVAL2_DAYS' => 'JNS_ABANDONED_CART_INTERVAL_DAYS',
            'MAX_REMINDERS' => 'JNS_ABANDONED_CART_MAX_REMINDERS',
            'MAX_AGE_DAYS' => 'JNS_ABANDONED_CART_MAX_AGE_DAYS',
            'MAX_PER_RUN' => 'JNS_ABANDONED_CART_MAX_PER_RUN',
            'SUBJECT1' => 'JNS_ABANDONED_CART_SUBJECT',
        ];
        $groupId = $manager->configGroupId();
        $sort = 10;
        foreach (JnsAbandonedCartManager::settingDefs() as $short => [$title, $default]) {
            $key = JnsAbandonedCartManager::PREFIX . $short;
            $existing = $manager->rawConfig($key);
            if ($existing !== null) { $sort++; continue; }
            $value = $default;
            if (isset($legacy[$short])) {
                $old = $manager->rawConfig($legacy[$short]);
                if ($old !== null && $old !== '') $value = $old;
            }
            if ($short === 'SENDER_NAME') $value = (string)$manager->rawConfig('STORE_NAME', 'Store');
            if ($short === 'SENDER_EMAIL') $value = (string)($manager->rawConfig('EMAIL_FROM') ?: $manager->rawConfig('STORE_OWNER_EMAIL_ADDRESS', ''));
            if ($short === 'REPLY_TO') $value = (string)($manager->rawConfig('EMAIL_FROM') ?: $manager->rawConfig('STORE_OWNER_EMAIL_ADDRESS', ''));
            if ($short === 'STORE_ADDRESS') $value = trim(strip_tags((string)$manager->rawConfig('STORE_NAME_ADDRESS', '')));
            if ($short === 'SECRET') $value = bin2hex(random_bytes(32));
            if ($short === 'ENABLED' || $short === 'APPROVED') $value = '0';
            $this->zenxAddConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $value,
                'configuration_description' => 'Managed in Customers > zenX Abandoned Cart.',
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ]);
        }
        // Secret must exist even on upgrade paths where the row was blank.
        if (trim((string)$manager->rawConfig(JnsAbandonedCartManager::PREFIX . 'SECRET', '')) === '') {
            $manager->saveSetting('SECRET', bin2hex(random_bytes(32)));
        }
        zen_deregister_admin_pages(['customersJnsAbandonedCart']);
        zen_register_admin_page('customersJnsAbandonedCart', 'BOX_CUSTOMERS_JNS_ABANDONED_CART',
            'FILENAME_JNS_ABANDONED_CART', '', 'customers', 'Y', 93);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'customersJnsAbandonedCart')");
        parent::executeInstall();
        return true;
    }

    protected function executeUpgrade($oldVersion = null)
    {
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
        return true;
    }
    /** Remove this plugin's Configuration section once its keys are
     *  gone. Only deletes the group row when no configuration rows
     *  remain in it, so a shared group (e.g. the common "zenX"
     *  group) survives while another plugin still uses it. */
    private function zenxDeleteEmptyConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        $db->Execute("DELETE FROM " . $groupTable
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'"
            . " AND NOT EXISTS (SELECT 1 FROM " . $configTable
            . " WHERE " . $configTable . ".configuration_group_id = "
            . $groupTable . ".configuration_group_id)");
    }

    /** Hide this plugin's Configuration section on uninstall while
     *  keeping its setting values for a reinstall (documented in
     *  README/INSTRUCTIONS, with purge SQL there). */
    private function zenxHideConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $db->Execute("UPDATE " . $groupTable . " SET visible = 0"
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'");
    }



    protected function executeUninstall()
    {
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAbandonedCartManager.php';
        zen_deregister_admin_pages(['customersJnsAbandonedCart']);
        $keys = [];
        foreach (array_keys(JnsAbandonedCartManager::settingDefs()) as $short) {
            $keys[] = JnsAbandonedCartManager::PREFIX . $short;
        }
        $this->zenxDeleteConfigurationKeys($keys);
        $this->zenxDeleteEmptyConfigurationGroup('zenX Abandoned Cart');
        parent::executeUninstall();
        return true;
    }
}
