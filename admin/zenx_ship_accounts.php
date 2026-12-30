<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * zenX Ship With Customer Account — admin.
 * Tabs: Accounts (approve/disable/delete), Orders (accounts billed),
 * Settings & help. Staff see full account numbers here only.
 */
require('includes/application_top.php');
require_once __DIR__ . '/includes/classes/ZenxShipAccountManager.php';

$tab = (string)($_GET['tab'] ?? 'accounts');
if (!in_array($tab, ['accounts', 'orders', 'settings'], true)) $tab = 'accounts';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accountId = (int)($_POST['account_id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');
    if ($accountId > 0 && in_array($action, ['active', 'pending', 'disabled'], true)) {
        $db->Execute("UPDATE " . ZenxShipAccountManager::accountsTable()
            . " SET status = '" . $db->prepare_input($action) . "', last_modified = NOW()"
            . " WHERE account_id = " . $accountId);
        $notice = 'Account #' . $accountId . ' set to ' . $action . '.';
    } elseif ($accountId > 0 && $action === 'delete') {
        $db->Execute("DELETE FROM " . ZenxShipAccountManager::accountsTable()
            . " WHERE account_id = " . $accountId);
        $notice = 'Account #' . $accountId . ' deleted.';
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$accounts = [];
if (ZenxShipAccountManager::tableExists(ZenxShipAccountManager::accountsTable())) {
    $where = '';
    if ($search !== '') {
        $s = $db->prepare_input($search);
        $where = " WHERE a.carrier LIKE '%$s%' OR a.account_number LIKE '%$s%'"
            . " OR a.account_name LIKE '%$s%' OR c.customers_email_address LIKE '%$s%'"
            . " OR CONCAT(c.customers_firstname,' ',c.customers_lastname) LIKE '%$s%'";
    }
    $r = $db->Execute("SELECT a.*, c.customers_firstname, c.customers_lastname, c.customers_email_address"
        . " FROM " . ZenxShipAccountManager::accountsTable() . " a"
        . " LEFT JOIN " . TABLE_CUSTOMERS . " c ON c.customers_id = a.customers_id"
        . $where . " ORDER BY a.status = 'pending' DESC, a.date_added DESC LIMIT 500");
    while (!$r->EOF) { $accounts[] = $r->fields; $r->MoveNext(); }
}
$orderRows = [];
if (ZenxShipAccountManager::tableExists(ZenxShipAccountManager::ordersTable())) {
    $r = $db->Execute("SELECT * FROM " . ZenxShipAccountManager::ordersTable()
        . " ORDER BY date_added DESC LIMIT 500");
    while (!$r->EOF) { $orderRows[] = $r->fields; $r->MoveNext(); }
}
$e = static fn($v) => ZenxShipAccountManager::e($v);
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zsa-admin{color:#212529}
.zsa-admin h1{margin-bottom:4px}
.zsa-version{display:inline-block;padding:1px 9px;border-radius:10px;background:#e8eef5;color:#1b3a5c;font-size:13px;font-weight:700;vertical-align:6px;margin-left:8px}
.zsa-subtitle{color:#555;font-size:14px;margin:0 0 12px}
.zsa-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0;padding:10px;background:#fff;border:1px solid #dbe4ef;border-radius:10px}
.zsa-tabs a{display:inline-block;padding:9px 15px;border:1px solid #b9c9dc;border-radius:8px;text-decoration:none;font-size:15px;font-weight:600;color:#1b3a5c;background:#fff}
.zsa-tabs a:hover{background:#e8eef5;color:#1b3a5c;text-decoration:none}
.zsa-tabs a.on{background:#1f6f43;color:#fff;border-color:#1f6f43}
.zsa-section{border:1px solid #dbe4ef;border-radius:10px;background:#fff;color:#212529;padding:14px 16px;margin:0 0 14px}
.zsa-section>h2{font-size:18px;font-weight:700;margin:0 0 8px;color:#212529}
.zsa-note{color:#555;font-size:14px;margin:8px 0}
.zsa-search{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 12px}
.zsa-search input[type=text]{padding:8px 10px;font-size:14px;background:#fff;color:#212529;border:1px solid #999;border-radius:6px;color-scheme:light;min-width:min(420px,100%);flex:1 1 280px;max-width:520px}
.zsa-btn{display:inline-block;padding:8px 14px;border:1px solid #b9c9dc;border-radius:8px;background:#fff;color:#1b3a5c;font-weight:600;text-decoration:none;cursor:pointer;font-size:14px}
.zsa-btn:hover{background:#e8eef5;color:#1b3a5c}
.zsa-btn-danger{border-color:#d9a7a7;color:#8b1a1a}
.zsa-btn-danger:hover{background:#fde8e8;color:#8b1a1a}
.zsa-btn-sm{padding:4px 10px;font-size:13px;margin:2px 2px 2px 0}
.zsa-tablewrap{overflow-x:auto}
table.zsa{border-collapse:collapse;width:100%;margin-bottom:8px;background:#fff;color:#212529}
table.zsa th,table.zsa td{border:1px solid #ddd;padding:7px 9px;text-align:left;font-size:14px;color:#212529;vertical-align:top}
table.zsa th{background:#eef2f7;color:#212529}
table.zsa tr:nth-child(even) td{background:#f7fafc}
.zsa-status{display:inline-block;padding:1px 9px;border-radius:9px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700}
.zsa-status-pending{background:#fde8d7;color:#8a4b00}
.zsa-status-disabled{background:#fde8e8;color:#8b1a1a}
body.zenx-dark .zsa-admin{color:#e8eef6}
body.zenx-dark .zsa-version{background:#2c3846;color:#c7d5e4}
body.zenx-dark .zsa-subtitle,body.zenx-dark .zsa-note{color:#b6c2d2}
body.zenx-dark .zsa-tabs{background:#1e242e;border-color:#333c48}
body.zenx-dark .zsa-tabs a{background:#232b36;color:#e8eef6;border-color:#3a4452}
body.zenx-dark .zsa-tabs a:hover{background:#2c3846;color:#fff}
body.zenx-dark .zsa-tabs a.on{background:#1f6f43;color:#fff;border-color:#1f6f43}
body.zenx-dark .zsa-section{background:#232b36;border-color:#333c48;color:#e8eef6}
body.zenx-dark .zsa-section>h2{color:#f2f6fb}
body.zenx-dark .zsa-search input[type=text]{background:#232b36;color:#f1f5f9;border-color:#3a4452;color-scheme:dark}
body.zenx-dark .zsa-btn{background:#2c3846;color:#e6edf5;border-color:#46566b}
body.zenx-dark .zsa-btn:hover{background:#37465a;color:#fff}
body.zenx-dark .zsa-btn-danger{color:#ff9b94;border-color:#6b3a3a}
body.zenx-dark .zsa-btn-danger:hover{background:#4a2020;color:#ffb4ab}
body.zenx-dark table.zsa{background:#1e242e;color:#e8eef6}
body.zenx-dark table.zsa th{background:#2a333f;color:#f2f6fb;border-color:#333c48}
body.zenx-dark table.zsa td{color:#e8eef6;border-color:#333c48}
body.zenx-dark table.zsa tr:nth-child(even) td{background:#232b36}
body.zenx-dark .zsa-status{background:#2c3846;color:#c7d5e4}
body.zenx-dark .zsa-status-pending{background:#4a3520;color:#fbbf24}
body.zenx-dark .zsa-status-disabled{background:#4a2020;color:#ff9b94}
</style>
</head>
<body>
<?php require(DIR_WS_INCLUDES . 'header.php'); ?>
<div class="container-fluid zsa-admin">
<h1>zenX Ship With Customer Account<span class="zsa-version">v1.1.10</span></h1>
<p class="zsa-subtitle">Customers ship on their own UPS, FedEx or DHL account — approve accounts here, and see which account each order billed.</p>
<?php if ($notice !== '') { ?><div class="alert alert-success"><?php echo $e($notice); ?></div><?php } ?>
<nav class="zsa-tabs" aria-label="Ship with customer account tabs">
  <?php foreach (['accounts' => 'Customer Accounts', 'orders' => 'Orders Billed to Customer', 'settings' => 'Settings &amp; Help'] as $key => $label) { ?>
  <a class="<?php echo $tab === $key ? 'on' : ''; ?>"<?php echo $tab === $key ? ' aria-current="page"' : ''; ?>
     href="<?php echo $e(zen_href_link(FILENAME_ZENX_SHIP_ACCOUNTS, 'tab=' . $key)); ?>"><?php echo $label; ?></a>
  <?php } ?>
</nav>

<?php if ($tab === 'accounts') { ?>
<form method="get" class="zsa-search">
  <?php echo zen_draw_hidden_field('cmd', FILENAME_ZENX_SHIP_ACCOUNTS); ?>
  <?php echo zen_draw_hidden_field('tab', 'accounts'); ?>
  <input type="text" name="search" placeholder="Search carrier, account, name, email"
         value="<?php echo $e($search); ?>">
  <button type="submit" class="zsa-btn">Search</button>
</form>
<?php if (!$accounts) { ?><p class="zsa-note">No customer shipping accounts<?php echo $search !== '' ? ' match that search' : ' saved yet'; ?>.</p><?php } else { ?>
<div class="zsa-tablewrap"><table class="zsa">
<thead><tr><th>Customer</th><th>Carrier</th><th>Account number</th><th>Name / billing address</th><th>Status</th><th>Added</th><th>Actions</th></tr></thead>
<tbody>
<?php foreach ($accounts as $a) { ?>
<tr>
  <td><?php echo $e(trim($a['customers_firstname'] . ' ' . $a['customers_lastname'])); ?><br>
      <small><?php echo $e($a['customers_email_address']); ?> (#<?php echo (int)$a['customers_id']; ?>)</small></td>
  <td><?php echo $e($a['carrier']); ?><br><span class="zsa-status"><?php echo $e(ZenxShipAccountManager::shipTypeLabel($a['ship_type'] ?? 'parcel')); ?></span><?php echo !empty($a['is_default']) ? '<br><small>default</small>' : ''; ?></td>
  <td><strong><?php echo $e($a['account_number']); ?></strong></td>
  <td><?php echo $e($a['account_name']); ?><br><small><?php echo $e(trim($a['street'] . ' ' . $a['suburb'] . ', ' . $a['city'] . ' ' . $a['state'] . ' ' . $a['postcode'] . ' ' . $a['country'])); ?></small></td>
  <td><span class="zsa-status zsa-status-<?php echo $e($a['status']); ?>"><?php echo $e(ucfirst((string)$a['status'])); ?></span></td>
  <td><?php echo $e(substr((string)$a['date_added'], 0, 10)); ?></td>
  <td>
    <?php foreach (['active' => 'Approve / Activate', 'disabled' => 'Disable'] as $st => $label) {
        if ($a['status'] === $st) continue; ?>
    <form method="post" style="display:inline">
      <?php echo zen_draw_hidden_field('securityToken', $_SESSION['securityToken'] ?? ''); ?>
      <?php echo zen_draw_hidden_field('account_id', (int)$a['account_id']); ?>
      <?php echo zen_draw_hidden_field('action', $st); ?>
      <button type="submit" class="zsa-btn zsa-btn-sm"><?php echo $label; ?></button>
    </form>
    <?php } ?>
    <form method="post" style="display:inline" onsubmit="return confirm('Delete this customer shipping account?');">
      <?php echo zen_draw_hidden_field('securityToken', $_SESSION['securityToken'] ?? ''); ?>
      <?php echo zen_draw_hidden_field('account_id', (int)$a['account_id']); ?>
      <?php echo zen_draw_hidden_field('action', 'delete'); ?>
      <button type="submit" class="zsa-btn zsa-btn-sm zsa-btn-danger">Delete</button>
    </form>
  </td>
</tr>
<?php } ?>
</tbody></table></div>
<?php } ?>
<?php } elseif ($tab === 'orders') { ?>
<?php if (!$orderRows) { ?><p class="zsa-note">No orders have shipped on a customer account yet.</p><?php } else { ?>
<div class="zsa-tablewrap"><table class="zsa">
<thead><tr><th>Order</th><th>Carrier</th><th>Account to bill</th><th>Name / billing address</th><th>Date</th></tr></thead>
<tbody>
<?php foreach ($orderRows as $o) { ?>
<tr>
  <td><a href="<?php echo $e(zen_href_link(FILENAME_ORDERS, 'oID=' . (int)$o['orders_id'] . '&action=edit')); ?>">#<?php echo (int)$o['orders_id']; ?></a></td>
  <td><?php echo $e($o['carrier']); ?><br><span class="zsa-status"><?php echo $e(ZenxShipAccountManager::shipTypeLabel($o['ship_type'] ?? 'parcel')); ?></span><?php echo !empty($o['ship_option']) ? '<br><small>' . $e($o['ship_option']) . '</small>' : ''; ?></td>
  <td><strong><?php echo $e($o['account_number']); ?></strong></td>
  <td><?php echo $e($o['account_name']); ?><br><small><?php echo $e(trim($o['street'] . ' ' . $o['suburb'] . ', ' . $o['city'] . ' ' . $o['state'] . ' ' . $o['postcode'] . ' ' . $o['country'])); ?></small></td>
  <td><?php echo $e(substr((string)$o['date_added'], 0, 16)); ?></td>
</tr>
<?php } ?>
</tbody></table></div>
<?php } ?>
<?php } else { ?>
<div class="zsa-section">
<h2>Settings &amp; Help</h2>
<p>Module settings live under <strong>Configuration &gt; zenX Ship With Customer Account</strong>
(parcel/freight carriers offered, checkout account entry, guest entry, handling fee, approval required, checkout wording).
Turn the checkout method itself on/off under <strong>Modules &gt; Shipping &gt; Ship on my account</strong>.</p>
<p>How it works: a logged-in customer saves a parcel (UPS/FedEx/DHL) or freight (LTL) account under
<strong>My Account &gt; My Shipping Accounts</strong>, or types one right at checkout
(<em>Enter my parcel account</em> / <em>Enter my freight account</em>, with a save-for-next-time
tick box). At checkout each saved account appears as a
shipping choice at no shipping charge (plus the optional handling fee), and the carrier bills
their account. The full account is snapshotted on the order and added as a staff-only order
comment. Account numbers are masked everywhere except this admin page and that staff comment.</p>
<p><strong>Important:</strong> the account number is not verified with the carrier. If it is
invalid or not set up for third-party billing, contact the customer before shipping. Turn on
"Require staff approval" in settings if you want to check each account before it can be used.</p>
</div>
<?php } ?>
</div>
<?php require(DIR_WS_INCLUDES . 'footer.php'); ?>
</body>
</html>
<?php require(DIR_WS_INCLUDES . 'application_bottom.php'); ?>
