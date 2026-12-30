<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Ship With Customer Account admin observer.
 *
 * Readme parity without core edits: the original plugin required
 * hand-editing admin orders.php in two places to show the customer's
 * shipping account on the order detail page and in the order list
 * sidebar. This observer does both through stock notifiers:
 *  - NOTIFY_ADMIN_ORDERS_CONTENT_UNDER_PRODUCTS: full panel (account
 *    number unmasked, staff only) under the products table.
 *  - NOTIFY_ADMIN_ORDERS_MENU_BUTTONS: masked one-liner appended to
 *    the order list sidebar contents.
 * Orders without a customer-account snapshot are untouched.
 */
class zcObserverZenxShipAccountAdmin extends base
{
    public function __construct()
    {
        $this->attach($this, [
            'NOTIFY_ADMIN_ORDERS_CONTENT_UNDER_PRODUCTS',
            'NOTIFY_ADMIN_ORDERS_MENU_BUTTONS',
        ]);
    }

    public function update(&$class, $eventID, $paramsArray = [], &$param2 = null)
    {
        if (!class_exists('ZenxShipAccountManager')) {
            $manager = __DIR__ . '/../ZenxShipAccountManager.php';
            if (!is_file($manager)) {
                return;
            }
            require_once $manager;
        }
        if (!ZenxShipAccountManager::enabled()) {
            return;
        }
        if ($eventID === 'NOTIFY_ADMIN_ORDERS_CONTENT_UNDER_PRODUCTS') {
            $orderId = is_array($paramsArray) ? (int)($paramsArray['oID'] ?? 0) : (int)$paramsArray;
            $html = ZenxShipAccountManager::adminOrderHtml($orderId, true);
            if ($html !== '') {
                $param2 = (string)$param2 . $html;
            }
            return;
        }
        if ($eventID === 'NOTIFY_ADMIN_ORDERS_MENU_BUTTONS') {
            $orderId = 0;
            if (is_object($paramsArray) && isset($paramsArray->orders_id)) {
                $orderId = (int)$paramsArray->orders_id;
            } elseif (is_array($paramsArray) && isset($paramsArray['orders_id'])) {
                $orderId = (int)$paramsArray['orders_id'];
            }
            $html = ZenxShipAccountManager::adminOrderHtml($orderId, false);
            if ($html !== '' && is_array($param2)) {
                $param2[] = ['text' => $html];
            }
        }
    }
}
