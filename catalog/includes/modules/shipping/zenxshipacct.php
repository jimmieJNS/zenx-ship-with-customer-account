<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Ship With Customer Account shipping method.
 * Offers the logged-in customer's saved carrier accounts (UPS/FedEx/DHL
 * by default) at checkout for no shipping charge (optional handling
 * fee); the carrier bills the customer's account instead.
 */
class zenxshipacct extends base
{
    public $code = 'zenxshipacct';
    public $title;
    public $description;
    public $icon = '';
    public $enabled = false;
    public $sort_order;
    public $tax_class = 0;
    public $tax_basis = 'Shipping';
    public $quotes = [];
    protected $_check;

    public function __construct()
    {
        $this->title = defined('MODULE_SHIPPING_ZENXSHIPACCT_TEXT_TITLE')
            ? MODULE_SHIPPING_ZENXSHIPACCT_TEXT_TITLE : 'Ship on my account';
        $this->description = defined('MODULE_SHIPPING_ZENXSHIPACCT_TEXT_DESCRIPTION')
            ? MODULE_SHIPPING_ZENXSHIPACCT_TEXT_DESCRIPTION : '';
        $this->sort_order = defined('MODULE_SHIPPING_ZENXSHIPACCT_SORT_ORDER')
            ? MODULE_SHIPPING_ZENXSHIPACCT_SORT_ORDER : null;
        if ($this->sort_order === null) return;
        $this->enabled = defined('MODULE_SHIPPING_ZENXSHIPACCT_STATUS')
            && MODULE_SHIPPING_ZENXSHIPACCT_STATUS === 'True';
        if ($this->enabled) $this->update_status();
    }

    public function update_status()
    {
        // Optional shipping-zone restriction (0 = all zones).
        $zoneId = defined('ZENX_SHIPACCT_ZONE') ? (int)ZENX_SHIPACCT_ZONE : 0;
        if ($this->enabled && $zoneId > 0) {
            global $order, $db;
            if (isset($order->delivery['country']['id'])) {
                $check = $db->Execute("SELECT zone_id FROM " . TABLE_ZONES_TO_GEO_ZONES
                    . " WHERE geo_zone_id = " . $zoneId
                    . " AND zone_country_id = " . (int)$order->delivery['country']['id']
                    . " ORDER BY zone_id");
                $inZone = false;
                while (!$check->EOF) {
                    if ((int)$check->fields['zone_id'] < 1
                        || (int)$check->fields['zone_id'] === (int)($order->delivery['zone_id'] ?? 0)) {
                        $inZone = true;
                        break;
                    }
                    $check->MoveNext();
                }
                if (!$inZone) $this->enabled = false;
            }
        }
        // Logged-in customers, plus guests only when guest checkout
        // entry is turned on in the plugin settings.
        if (empty($_SESSION['customer_id'])) {
            if (!class_exists('ZenxShipAccountManager')) {
                $manager = __DIR__ . '/../../classes/ZenxShipAccountManager.php';
                if (is_file($manager)) require_once $manager;
            }
            if (!class_exists('ZenxShipAccountManager')
                || !ZenxShipAccountManager::guestEntryAllowed()) {
                $this->enabled = false;
            }
        }
    }

    public function quote($method = ''): array
    {
        if (!class_exists('ZenxShipAccountManager')) {
            $manager = __DIR__ . '/../../classes/ZenxShipAccountManager.php';
            if (is_file($manager)) require_once $manager;
        }
        $quote = class_exists('ZenxShipAccountManager')
            ? ZenxShipAccountManager::checkoutQuote() : null;
        if ($quote === null) {
            $this->quotes = [];
            return $this->quotes;
        }
        if ($method !== '' && !empty($quote['methods'])) {
            $quote['methods'] = array_values(array_filter(
                $quote['methods'],
                static fn($m) => $m['id'] === $method
            ));
            if (!$quote['methods']) {
                $this->quotes = [];
                return $this->quotes;
            }
        }
        $this->quotes = $quote;
        return $this->quotes;
    }

    public function check()
    {
        global $db;
        if (!isset($this->_check)) {
            $r = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = 'MODULE_SHIPPING_ZENXSHIPACCT_STATUS' LIMIT 1");
            $this->_check = $r->EOF ? 0 : 1;
        }
        return $this->_check;
    }

    public function install(): void
    {
        global $db;
        $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
            . " (configuration_title, configuration_key, configuration_value, configuration_description,"
            . " configuration_group_id, sort_order, set_function, date_added) VALUES"
            . " ('Enable Ship With Customer Account','MODULE_SHIPPING_ZENXSHIPACCT_STATUS','True',"
            . " 'Let logged-in customers ship on their own saved carrier account (My Account > My Shipping Accounts) with no shipping charge at checkout.',"
            . " 6,0,'zen_cfg_select_option(array(\\'True\\', \\'False\\'), ',NOW())");
        $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
            . " (configuration_title, configuration_key, configuration_value, configuration_description,"
            . " configuration_group_id, sort_order, date_added) VALUES"
            . " ('Sort Order','MODULE_SHIPPING_ZENXSHIPACCT_SORT_ORDER','900','Sort order of display. Default 900 puts Ship on my account at the end of the shipping choices.',6,0,NOW())");
    }

    public function remove(): void
    {
        global $db;
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key IN ('MODULE_SHIPPING_ZENXSHIPACCT_STATUS',"
            . " 'MODULE_SHIPPING_ZENXSHIPACCT_SORT_ORDER')");
    }

    public function keys(): array
    {
        return ['MODULE_SHIPPING_ZENXSHIPACCT_STATUS', 'MODULE_SHIPPING_ZENXSHIPACCT_SORT_ORDER'];
    }
}
