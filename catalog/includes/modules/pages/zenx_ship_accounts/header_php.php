<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Ship With Customer Account — My Shipping Accounts page.
 * Logged-in customers add/edit/delete their own carrier accounts.
 */
require_once dirname(__DIR__, 3) . '/classes/ZenxShipAccountManager.php';

$zenxShipError = '';
$zenxShipNotice = '';
$zenxShipEdit = null;
$customerId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : 0;

if (!ZenxShipAccountManager::enabled()) {
    zen_redirect(zen_href_link('index'));
}
if ($customerId <= 0) {
    $_SESSION['navigation']->set_snapshot();
    zen_redirect(zen_href_link('login', '', 'SSL'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'save') {
        $accountId = (int)($_POST['account_id'] ?? 0);
        $result = ZenxShipAccountManager::saveAccount($customerId, $_POST, $accountId);
        if ($result['ok']) {
            $zenxShipNotice = $result['status'] === 'pending'
                ? 'Shipping account saved. It will appear at checkout once we approve it.'
                : 'Shipping account saved. You can choose it at checkout under "'
                    . ZenxShipAccountManager::cfg('CHECKOUT_TITLE', 'Ship on my account') . '".';
        } else {
            $zenxShipError = implode(' ', $result['errors']);
            $zenxShipEdit = $_POST + ['account_id' => $accountId];
        }
    } elseif ($action === 'delete') {
        if (ZenxShipAccountManager::deleteAccount($customerId, (int)($_POST['account_id'] ?? 0))) {
            $zenxShipNotice = 'Shipping account deleted.';
        } else {
            $zenxShipError = 'That account was not found.';
        }
    }
}
if (!empty($_GET['edit'])) {
    $zenxShipEdit = ZenxShipAccountManager::getAccount((int)$_GET['edit'], $customerId) ?: $zenxShipEdit;
}
$zenxShipAccounts = ZenxShipAccountManager::accountsForCustomer($customerId);
$breadcrumb->add('My Account', zen_href_link('account', '', 'SSL'));
$breadcrumb->add('My Shipping Accounts');
