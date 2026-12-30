<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Ship With Customer Account observer: My Shipping Accounts link
 * in My Account, and snapshotting the chosen carrier account onto the
 * order (staff-only comment) when checkout creates it. No core edits.
 */
class zcObserverZenxShipAccount extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_FOOTER_END', 'NOTIFY_CHECKOUT_PROCESS_AFTER_ORDER_CREATE',
            'NOTIFY_HEADER_START_ZENX_CHECKOUT', 'NOTIFY_HEADER_START_CHECKOUT_SHIPPING',
            'NOTIFY_HEADER_START_CHECKOUT_CONFIRMATION', 'NOTIFY_CHECKOUT_PROCESS_BEGIN',
            'NOTIFY_SHIPPING_EXCLUDE_FROM_CHEAPEST', 'NOTIFY_ORDER_CART_BEGINS']);
    }
    public function update(&$class, $eventID, $paramsArray = [], &$param2 = null)
    {
        if (!class_exists('ZenxShipAccountManager')) {
            require_once __DIR__ . '/../ZenxShipAccountManager.php';
        }
        if ($eventID === 'NOTIFY_SHIPPING_EXCLUDE_FROM_CHEAPEST') {
            // Stock checkout: $0 here is billed to the customer's
            // carrier account, not free shipping, so this module is
            // never the auto-selected cheapest method. The customer
            // must pick parcel or freight on purpose.
            if ((string)$paramsArray === 'zenxshipacct') {
                $param2 = true;
            }
            return;
        }
        if ($eventID === 'NOTIFY_ORDER_CART_BEGINS') {
            // Order totals / summary / stored order: short label only.
            ZenxShipAccountManager::normalizeSessionShippingTitle();
            return;
        }
        if ($eventID === 'NOTIFY_CHECKOUT_PROCESS_AFTER_ORDER_CREATE') {
            ZenxShipAccountManager::captureOrder((int)$paramsArray);
            unset($_SESSION['zenx_shipacct_explicit']);
            return;
        }
        if ($eventID === 'NOTIFY_HEADER_START_ZENX_CHECKOUT'
            || $eventID === 'NOTIFY_HEADER_START_CHECKOUT_SHIPPING'
            || $eventID === 'NOTIFY_HEADER_START_CHECKOUT_CONFIRMATION') {
            // Keep a checkout-typed account across AJAX totals refreshes.
            ZenxShipAccountManager::captureCheckoutEntry();
            // Opt-in only: clear a stale auto-selected session choice.
            ZenxShipAccountManager::guardExplicitChoice();
            ZenxShipAccountManager::normalizeSessionShippingTitle();
            return;
        }
        if ($eventID === 'NOTIFY_CHECKOUT_PROCESS_BEGIN') {
            // Block an order that chose "enter my account" without the account.
            $entry = ZenxShipAccountManager::captureCheckoutEntry();
            $shippingId = (string)($_POST['shipping'] ?? ($_SESSION['shipping']['id'] ?? ''));
            if (preg_match('/^zenxshipacct_enter(parcel|freight)$/', $shippingId, $m)) {
                $entry['ship_type'] = $m[1];
                $errors = ZenxShipAccountManager::validate($entry);
                if ($errors) {
                    global $messageStack;
                    if (isset($messageStack) && is_object($messageStack)) {
                        $messageStack->add_session('checkout', 'Please enter your '
                            . ($m[1] === 'freight' ? 'freight' : 'parcel')
                            . ' shipping account before placing the order: '
                            . implode(' ', $errors), 'error');
                    }
                    zen_redirect(zen_href_link(
                        defined('FILENAME_ZENX_CHECKOUT') ? FILENAME_ZENX_CHECKOUT : 'checkout_shipping',
                        '', 'SSL'));
                }
            }
            return;
        }
        global $current_page_base;
        if (!ZenxShipAccountManager::enabled()) return;
        $page = $current_page_base ?? '';
        $checkoutPages = ['zenx_checkout', 'checkout', 'checkout_shipping',
            'checkout_payment', 'checkout_confirmation'];
        if (in_array($page, $checkoutPages, true)) {
            // Install placement from the page footer too: one-page
            // checkouts insert refreshed shipping HTML with innerHTML,
            // so an inline script in that fragment may never run.
            echo ZenxShipAccountManager::checkoutPanelPlacementScript();
            return;
        }
        $accountPages = ['account', 'account_history', 'account_history_info', 'account_edit', 'address_book'];
        if (!in_array($page, $accountPages, true) || empty($_SESSION['customer_id'])) return;
        $url = html_entity_decode(zen_href_link('zenx_ship_accounts'), ENT_QUOTES, 'UTF-8');
        ?>
<script>
(function(){
  var url = <?php echo json_encode($url); ?>;
  function addLink(){
    if (document.querySelector('a[href*="main_page=zenx_ship_accounts"]')) return;
    var list = document.querySelector('#myAccountGen, #accountLinksWrapper ul, .accountNav, #accountLinks, .myAccountLinks');
    var a = document.createElement('a');
    a.href = url; a.textContent = 'My Shipping Accounts';
    if (list) {
      var li = document.createElement('li');
      li.appendChild(a); list.appendChild(li);
    } else {
      var host = document.querySelector('#accountDefault, .centerColumn');
      if (host) {
        var p = document.createElement('p');
        a.style.cssText='display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:13px 26px;border:2px solid #0369a1;border-radius:8px;background:#fff;color:#0369a1;font-size:17px;font-weight:700;text-decoration:none;box-shadow:0 2px 5px rgba(0,0,0,.18)';
        p.appendChild(a); host.insertBefore(p, host.firstChild);
      }
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', addLink);
  else addLink();
})();
</script>
        <?php
    }
}
