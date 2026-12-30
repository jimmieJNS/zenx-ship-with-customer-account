<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Ship With Customer Account — My Shipping Accounts template. */
$e = static fn($v) => ZenxShipAccountManager::e($v);
$edit = $zenxShipEdit ?? [];
$val = static fn($k) => $e($edit[$k] ?? '');
?>
<div class="centerColumn zenx-shipacct-page">
<h1>My Shipping Accounts</h1>
<p>Save your own parcel (UPS, FedEx or DHL) or freight (LTL) account and choose
<strong><?php echo $e(ZenxShipAccountManager::cfg('CHECKOUT_TITLE', 'Ship on my account')); ?></strong>
at checkout. We will not charge you for shipping — the carrier bills your account directly.
Please make sure the account is valid and set up to accept third-party billing; if it is not,
we will contact you before your order ships.</p>
<?php if (!empty($zenxShipError)) { ?><div class="alert alert-danger" role="alert"><?php echo $e($zenxShipError); ?></div><?php } ?>
<?php if (!empty($zenxShipNotice)) { ?><div class="alert alert-success" role="alert"><?php echo $e($zenxShipNotice); ?></div><?php } ?>

<?php if ($zenxShipAccounts) { ?>
<table class="table">
<thead><tr><th>Type</th><th>Carrier</th><th>Account</th><th>Name on account</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($zenxShipAccounts as $a) { ?>
<tr>
  <td><?php echo $e(ZenxShipAccountManager::shipTypeLabel($a['ship_type'] ?? 'parcel')); ?></td>
  <td><?php echo $e($a['carrier']); ?><?php echo !empty($a['is_default']) ? ' (default)' : ''; ?></td>
  <td><?php echo $e(ZenxShipAccountManager::mask((string)$a['account_number'])); ?></td>
  <td><?php echo $e($a['account_name']); ?></td>
  <td><?php echo $e(ucfirst((string)$a['status'])); ?></td>
  <td>
    <a href="<?php echo $e(zen_href_link('zenx_ship_accounts', 'edit=' . (int)$a['account_id'], 'SSL')); ?>">Edit</a>
    <form method="post" style="display:inline" onsubmit="return confirm('Delete this shipping account?');">
      <?php echo zen_draw_hidden_field('action', 'delete'); ?>
      <?php echo zen_draw_hidden_field('account_id', (int)$a['account_id']); ?>
      <?php echo zen_draw_hidden_field('securityToken', $_SESSION['securityToken'] ?? ''); ?>
      <button type="submit" class="btn btn-link" style="padding:0">Delete</button>
    </form>
  </td>
</tr>
<?php } ?>
</tbody></table>
<?php } else { ?>
<p>You have no shipping accounts saved yet.</p>
<?php } ?>

<h2><?php echo !empty($edit['account_id']) ? 'Edit shipping account' : 'Add a shipping account'; ?></h2>
<?php echo zen_draw_form('zenx_ship_account', zen_href_link('zenx_ship_accounts', '', 'SSL'), 'post'); ?>
<?php echo zen_draw_hidden_field('action', 'save'); ?>
<?php echo zen_draw_hidden_field('account_id', (int)($edit['account_id'] ?? 0)); ?>
<?php echo zen_draw_hidden_field('securityToken', $_SESSION['securityToken'] ?? ''); ?>
<?php $editType = ZenxShipAccountManager::shipType($edit['ship_type'] ?? 'parcel'); ?>
<div class="form-group"><label>Account type *</label>
  <label style="margin-right:18px"><input type="radio" name="ship_type" value="parcel"<?php echo $editType === 'parcel' ? ' checked' : ''; ?>> Parcel (boxes)</label>
  <label><input type="radio" name="ship_type" value="freight"<?php echo $editType === 'freight' ? ' checked' : ''; ?>> Freight (LTL pallet)</label></div>
<div class="form-group"><label>Carrier *</label>
  <select name="carrier" class="form-control" required>
    <option value="">Please choose</option>
    <?php foreach (['parcel', 'freight'] as $t) { foreach (ZenxShipAccountManager::carriersFor($t) as $carrier) { ?>
    <option value="<?php echo $e($carrier); ?>" data-zenx-ship-type="<?php echo $t; ?>"<?php echo (($edit['carrier'] ?? '') === $carrier && $editType === $t) ? ' selected' : ''; ?>><?php echo $e($carrier); ?></option>
    <?php } } ?>
    <option value="Other"<?php echo strcasecmp((string)($edit['carrier'] ?? ''), 'Other') === 0 ? ' selected' : ''; ?>>Other carrier</option>
  </select></div>
<div class="form-group"><label>Other carrier name (only if Other)</label>
  <input type="text" name="carrier_other" class="form-control" value="<?php echo $val('carrier_other'); ?>"></div>
<script>
(function(){
  var form=document.querySelector('form[name="zenx_ship_account"]'); if(!form) return;
  function filter(){
    var t=form.querySelector('input[name="ship_type"]:checked');
    var type=t?t.value:'parcel';
    var sel=form.querySelector('select[name="carrier"]');
    Array.prototype.forEach.call(sel.options,function(o){
      var ot=o.getAttribute('data-zenx-ship-type');
      o.hidden=!!(ot&&ot!==type);
      if(o.hidden&&o.selected)sel.value='';
    });
  }
  form.addEventListener('change',function(ev){if(ev.target.name==='ship_type')filter();});
  filter();
})();
</script>
<div class="form-group"><label>Account number *</label>
  <input type="text" name="account_number" class="form-control" required autocomplete="off"
         value="<?php echo $val('account_number'); ?>"></div>
<div class="form-group"><label>Name on account *</label>
  <input type="text" name="account_name" class="form-control" required value="<?php echo $val('account_name'); ?>"></div>
<div class="form-group"><label>Billing street address *</label>
  <input type="text" name="street" class="form-control" required value="<?php echo $val('street'); ?>"></div>
<div class="form-group"><label>Address line 2</label>
  <input type="text" name="suburb" class="form-control" value="<?php echo $val('suburb'); ?>"></div>
<div class="form-group"><label>City *</label>
  <input type="text" name="city" class="form-control" required value="<?php echo $val('city'); ?>"></div>
<div class="form-group"><label>State / Province</label>
  <input type="text" name="state" class="form-control" value="<?php echo $val('state'); ?>"></div>
<div class="form-group"><label>Postal code *</label>
  <input type="text" name="postcode" class="form-control" required value="<?php echo $val('postcode'); ?>"></div>
<div class="form-group"><label>Country</label>
  <input type="text" name="country" class="form-control" value="<?php echo $val('country'); ?>"></div>
<div class="checkbox"><label>
  <input type="checkbox" name="is_default" value="1"<?php echo !empty($edit['is_default']) ? ' checked' : ''; ?>>
  Make this my default shipping account</label></div>
<button type="submit" class="btn btn-primary">Save shipping account</button>
<?php if (!empty($edit['account_id'])) { ?>
<a href="<?php echo $e(zen_href_link('zenx_ship_accounts', '', 'SSL')); ?>" class="btn btn-default">Cancel</a>
<?php } ?>
</form>
</div>
