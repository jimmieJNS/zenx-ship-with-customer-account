<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Ship With Customer Account installer (v1.1.9).
 * Creates the customer carrier-account tables, Configuration settings
 * and the Tools admin page. The checkout shipping method itself is
 * installed under Modules > Shipping. Uninstall keeps saved accounts
 * unless tables are dropped manually (customer data).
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

    /** addConfigurationGroup() arrived in Zen Cart 2.0.1 with a
     *  (string $title, array $properties) signature; the array-only form
     *  arrived in 2.1.0. On 2.0.0 insert directly (existing group with
     *  the same title is reused, matching 2.1+ behaviour). */
    private function zenxAddConfigurationGroup(array $properties): int
    {
        if (method_exists($this, 'addConfigurationGroup')) {
            $params = (new ReflectionMethod($this, 'addConfigurationGroup'))->getParameters();
            $type = !empty($params) ? $params[0]->getType() : null;
            if ($type instanceof ReflectionNamedType && $type->getName() === 'string') {
                // Zen Cart 2.0.1's addConfigurationGroup() fatals in its
                // sort_order fix-up when no sort_order is supplied, so
                // pass a placeholder and then set sort_order to the new
                // group id, matching 2.1+ behaviour.
                $placeholder = empty($properties['sort_order']);
                if ($placeholder) $properties['sort_order'] = 9999;
                $groupId = (int)$this->addConfigurationGroup(
                    (string)($properties['configuration_group_title'] ?? ''), $properties);
                if ($placeholder && $groupId > 0) {
                    global $db;
                    $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP
                        : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration_group';
                    $db->Execute("UPDATE " . $groupTable . " SET sort_order = " . $groupId
                        . " WHERE configuration_group_id = " . $groupId);
                }
                return $groupId;
            }
            return (int)$this->addConfigurationGroup($properties);
        }
        global $db;
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration_group';
        $title = (string)($properties['configuration_group_title'] ?? '');
        $exists = $db->Execute("SELECT configuration_group_id FROM " . $groupTable
            . " WHERE configuration_group_title = '" . $db->prepare_input($title) . "' LIMIT 1");
        if (!$exists->EOF) return (int)$exists->fields['configuration_group_id'];
        $data = [];
        foreach (['configuration_group_title', 'configuration_group_description',
                  'sort_order', 'visible'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform($groupTable, $data);
        $insertId = (int)$db->insert_ID();
        if (empty($data['sort_order']) && $insertId > 0) {
            $db->Execute("UPDATE " . $groupTable . " SET sort_order = " . $insertId
                . " WHERE configuration_group_id = " . $insertId);
        }
        return $insertId;
    }

    private function createTables(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_ship_accounts (
            account_id INT NOT NULL AUTO_INCREMENT,
            customers_id INT NOT NULL DEFAULT 0,
            ship_type VARCHAR(16) NOT NULL DEFAULT 'parcel',
            carrier VARCHAR(32) NOT NULL DEFAULT '',
            account_number VARCHAR(64) NOT NULL DEFAULT '',
            account_name VARCHAR(128) NOT NULL DEFAULT '',
            street VARCHAR(128) NOT NULL DEFAULT '',
            suburb VARCHAR(64) NOT NULL DEFAULT '',
            city VARCHAR(64) NOT NULL DEFAULT '',
            state VARCHAR(64) NOT NULL DEFAULT '',
            postcode VARCHAR(16) NOT NULL DEFAULT '',
            country VARCHAR(64) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'active',
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            date_added DATETIME DEFAULT NULL,
            last_modified DATETIME DEFAULT NULL,
            PRIMARY KEY (account_id),
            KEY idx_customers (customers_id),
            KEY idx_status (status)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_ship_account_orders (
            id INT NOT NULL AUTO_INCREMENT,
            orders_id INT NOT NULL DEFAULT 0,
            customers_id INT NOT NULL DEFAULT 0,
            account_id INT NOT NULL DEFAULT 0,
            ship_type VARCHAR(16) NOT NULL DEFAULT 'parcel',
            ship_option VARCHAR(48) NOT NULL DEFAULT '',
            carrier VARCHAR(32) NOT NULL DEFAULT '',
            account_number VARCHAR(64) NOT NULL DEFAULT '',
            account_name VARCHAR(128) NOT NULL DEFAULT '',
            street VARCHAR(128) NOT NULL DEFAULT '',
            suburb VARCHAR(64) NOT NULL DEFAULT '',
            city VARCHAR(64) NOT NULL DEFAULT '',
            state VARCHAR(64) NOT NULL DEFAULT '',
            postcode VARCHAR(16) NOT NULL DEFAULT '',
            country VARCHAR(64) NOT NULL DEFAULT '',
            date_added DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (orders_id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        // v1.1.1: carrier service requested on the order snapshot.
        $r = $db->Execute("SHOW COLUMNS FROM " . $p . "zenx_ship_account_orders LIKE 'ship_option'");
        if ($r->EOF) {
            $db->Execute("ALTER TABLE " . $p . "zenx_ship_account_orders"
                . " ADD COLUMN ship_option VARCHAR(48) NOT NULL DEFAULT '' AFTER ship_type");
        }
        // v1.1.0: parcel vs freight (LTL) account type on existing tables.
        foreach (['zenx_ship_accounts', 'zenx_ship_account_orders'] as $table) {
            $r = $db->Execute("SHOW COLUMNS FROM " . $p . $table . " LIKE 'ship_type'");
            if ($r->EOF) {
                $db->Execute("ALTER TABLE " . $p . $table
                    . " ADD COLUMN ship_type VARCHAR(16) NOT NULL DEFAULT 'parcel' AFTER customers_id");
            }
        }
    }
    private function installSettings(): void
    {
        $groupId = $this->zenxAddConfigurationGroup([
            'configuration_group_title' => 'zenX Ship With Customer Account',
            'configuration_group_description' => 'Ship on the customer carrier account settings',
            'visible' => 1,
        ]);
        $bool = "zen_cfg_select_option(['true', 'false'], ";
        $settings = [
            'ZENX_SHIPACCT_ENABLED' => ['Ship With Customer Account Enabled', 'true', 'Enable saved customer carrier accounts and the checkout choice.', $bool],
            'ZENX_SHIPACCT_CARRIERS' => ['Carriers Offered', 'UPS,FedEx,DHL', 'Comma-separated carriers customers can save an account for.', null],
            'ZENX_SHIPACCT_CHECKOUT_TITLE' => ['Checkout Method Title', 'Ship on my account', 'Heading shown above the saved-account choices at checkout.', null],
            'ZENX_SHIPACCT_SUMMARY_TITLE' => ['Order Summary Title', "Ships with customer's account", 'Short label shown under the subtotal in the order summary, on the confirmation and on the stored order when this method is chosen. The checkout radio choices keep their parcel/freight wording. Blank = the default wording.', null],
            'ZENX_SHIPACCT_HANDLING_FEE' => ['Handling Fee', '0', 'Optional fee charged at checkout when shipping on the customer account. 0 = no shipping charge.', null],
            'ZENX_SHIPACCT_REQUIRE_APPROVAL' => ['Require Staff Approval', 'false', 'New customer accounts stay pending (hidden at checkout) until staff approve them under Tools > zenX Ship With Customer Account.', $bool],
            'ZENX_SHIPACCT_SHOW_WITHOUT_ACCOUNT' => ['Show Method Without Saved Account', 'false', 'Show the method at checkout to logged-in customers with no saved account, with a note to add one under My Account.', $bool],
            'ZENX_SHIPACCT_MAX_ACCOUNTS' => ['Max Accounts Per Customer', '5', 'How many carrier accounts one customer can save.', null],
            'ZENX_SHIPACCT_MIN_ACCOUNT_LENGTH' => ['Minimum Account Number Length', '6', 'Shorter account numbers are rejected as typos.', null],
            'ZENX_SHIPACCT_CHECKOUT_ENTRY' => ['Checkout Account Entry', 'true', 'Let customers type a parcel or freight (LTL) account right at checkout instead of saving it first under My Account. They can tick Save for next time.', $bool],
            'ZENX_SHIPACCT_FREIGHT_CARRIERS' => ['Freight Carriers Offered', 'FedEx Freight,XPO,Old Dominion,Estes,Southeastern Freight Lines,Roadrunner,ABF,Saia,TForce Freight,R+L Carriers,WWEX', 'Comma-separated freight (LTL) carriers customers can enter an account for. An Other carrier choice with a free-text name is always added.', null],
            'ZENX_SHIPACCT_SERVICE_OPTIONS' => ['Parcel Carrier Service Options', "UPS: UPS Ground; UPS 3 Day Select; UPS 2 Day Air; UPS Next Day Air Saver; UPS Next Day Air; UPS Next Day Air Early\nUPS International: UPS Worldwide Expedited; UPS Worldwide Saver; UPS Worldwide Express\nFedEx: FedEx Ground; FedEx Express Saver; FedEx 2Day; FedEx Standard Overnight; FedEx Priority Overnight\nFedEx International: FedEx International Economy; FedEx International Priority\nDHL: DHL Express\nDHL International: DHL Express Worldwide\nOther: Standard; Expedited; Overnight", 'Parcel service choices customers can request on their own parcel account, one carrier per line as Carrier: option; option. Add International after the carrier for international services. Blank = no service choice offered.', 'zen_cfg_textarea('],
            'ZENX_SHIPACCT_FREIGHT_SERVICE_OPTIONS' => ['Freight Carrier Service Options', "FedEx Freight: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nXPO: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nOld Dominion: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nEstes: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nSoutheastern Freight Lines: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nRoadrunner: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nABF: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nSaia: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nTForce Freight: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nR+L Carriers: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nWWEX: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL\nOther: Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL", 'Freight (LTL) service choices customers can request on their own freight account, one carrier per line as Carrier: option; option. Shown only when a freight account is chosen at checkout. Blank = no freight service choice offered.', 'zen_cfg_textarea('],
            'ZENX_SHIPACCT_ZONE' => ['Shipping Zone', '0', 'If a zone is selected, only offer shipping on the customer account for deliveries in that zone. 0 = all zones.', 'zen_cfg_pull_down_zone_classes('],
            'ZENX_SHIPACCT_ESTIMATE_NOTE' => ['Show Note in Shipping Estimate', 'true', 'Show a note row in the cart shipping estimate saying ship on my account is chosen at checkout, where the customer enters their account details on the next page. The note is display-only - no selectable method and no price in the estimate.', $bool],
            'ZENX_SHIPACCT_ESTIMATE_NOTE_TEXT' => ['Shipping Estimate Note Text', '', 'Wording for the estimate note row, shown after the checkout method title. Blank = the default wording about choosing parcel or freight and entering account details at checkout.', null],
            'ZENX_SHIPACCT_GUEST_ENTRY' => ['Allow Guest Checkout Entry', 'false', 'Also offer checkout account entry to guest checkout. Saved accounts still need a store account. Leave off unless you want guests shipping on their own account.', $bool],
        ];
        $sort = 1;
        foreach ($settings as $key => [$title, $default, $description, $setFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => $description,
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ];
            if ($setFunction !== null) $properties['set_function'] = $setFunction;
            if ($key === 'ZENX_SHIPACCT_ZONE') $properties['use_function'] = 'zen_get_zone_class_title';
            $this->zenxAddConfigurationKey($key, $properties);
        }
    }

    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('zenxShipAccounts')) {
                zen_register_admin_page('zenxShipAccounts', 'BOX_ZENX_SHIP_ACCOUNTS', 'FILENAME_ZENX_SHIP_ACCOUNTS', '', 'tools', 'Y', 33);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('zenxShipAccounts','BOX_ZENX_SHIP_ACCOUNTS','FILENAME_ZENX_SHIP_ACCOUNTS','','tools','Y',33)");
        }
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'zenxShipAccounts')");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (2, 'zenxShipAccounts')");
    }

    protected function executeInstall()
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['zenxShipAccounts']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'zenxShipAccounts'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'zenxShipAccounts'");
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP : $p . 'configuration_group';
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'ZENX_SHIPACCT_%'");
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'MODULE_SHIPPING_ZENXSHIPACCT_%'");
        $db->Execute("DELETE FROM " . $groupTable . " WHERE configuration_group_title = 'zenX Ship With Customer Account'");
        // Saved customer accounts/orders snapshots are kept on uninstall.
        parent::executeUninstall();
    }
}
