<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Ship With Customer Account manager.
 * Customers save their own carrier (UPS/FedEx/DHL by default) shipping
 * account; checkout then offers "ship on my account" at no shipping
 * charge (optional handling fee) and the chosen account is snapshotted
 * onto the order for staff to bill the carrier account.
 */
class ZenxShipAccountManager
{
    public static function cfg(string $key, string $default = ''): string
    {
        $const = 'ZENX_SHIPACCT_' . $key;
        return defined($const) ? (string)constant($const) : $default;
    }
    public static function enabled(): bool
    {
        return self::cfg('ENABLED', 'true') === 'true';
    }
    /**
     * Short label for the order summary / totals / stored order.
     * The checkout radio choices stay descriptive ("Enter my parcel
     * account in the form below..."), but under the subtotal it just
     * says the order ships with the customer's account.
     */
    public static function summaryTitle(): string
    {
        $title = trim(self::cfg('SUMMARY_TITLE', ''));
        return $title !== '' ? $title : "Ships with customer's account";
    }
    /**
     * Replace the long radio-choice wording in the session shipping
     * title with the short summary label. Called when the order
     * object builds (NOTIFY_ORDER_CART_BEGINS, before it reads the
     * session title into shipping_method) and at checkout headers,
     * so one-page-checkout totals, stock confirmation, the stored
     * order and emails all carry the short label while the radio
     * choices themselves keep their parcel/freight wording.
     */
    public static function normalizeSessionShippingTitle(): void
    {
        $id = (string)($_SESSION['shipping']['id'] ?? '');
        if (strpos($id, 'zenxshipacct_') === 0) {
            $_SESSION['shipping']['title'] = self::summaryTitle();
        }
    }
    public static function e($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
    public static function prefix(): string
    {
        return defined('DB_PREFIX') ? (string)DB_PREFIX : '';
    }
    public static function accountsTable(): string { return self::prefix() . 'zenx_ship_accounts'; }
    public static function ordersTable(): string { return self::prefix() . 'zenx_ship_account_orders'; }
    public static function tableExists(string $table): bool
    {
        global $db;
        $r = $db->Execute("SHOW TABLES LIKE '" . $db->prepare_input($table) . "'");
        return !$r->EOF;
    }
    public static function carriers(): array
    {
        $list = array_filter(array_map('trim', explode(',', self::cfg('CARRIERS', 'UPS,FedEx,DHL'))));
        return $list ? array_values($list) : ['UPS', 'FedEx', 'DHL'];
    }
    public static function freightCarriers(): array
    {
        $default = 'FedEx Freight,XPO,Old Dominion,Estes,Southeastern Freight Lines,Roadrunner,ABF,Saia,TForce Freight,R+L Carriers,WWEX';
        $list = array_filter(array_map('trim', explode(',', self::cfg('FREIGHT_CARRIERS', $default))));
        return $list ? array_values($list) : array_map('trim', explode(',', $default));
    }
    public static function shipType($v): string
    {
        return strtolower(trim((string)$v)) === 'freight' ? 'freight' : 'parcel';
    }
    public static function shipTypeLabel($v): string
    {
        return self::shipType($v) === 'freight' ? 'Freight (LTL)' : 'Parcel';
    }
    public static function carriersFor(string $type): array
    {
        return self::shipType($type) === 'freight' ? self::freightCarriers() : self::carriers();
    }
    public static function checkoutEntryEnabled(): bool
    {
        return self::cfg('CHECKOUT_ENTRY', 'true') === 'true';
    }
    public static function guestEntryAllowed(): bool
    {
        return self::checkoutEntryEnabled() && self::cfg('GUEST_ENTRY', 'false') === 'true';
    }
    private static $columnCache = [];
    public static function hasColumn(string $table, string $column): bool
    {
        global $db;
        $key = $table . '.' . $column;
        if (!isset(self::$columnCache[$key])) {
            if (!self::tableExists($table)) {
                self::$columnCache[$key] = false;
            } else {
                $r = $db->Execute("SHOW COLUMNS FROM " . $table . " LIKE '" . $db->prepare_input($column) . "'");
                self::$columnCache[$key] = !$r->EOF;
            }
        }
        return self::$columnCache[$key];
    }
    /** Carrier as stored: an "Other" choice uses the free-text name. */
    public static function carrierName(array $in): string
    {
        $carrier = trim((string)($in['carrier'] ?? ''));
        if (strcasecmp($carrier, 'Other') === 0) {
            $other = trim((string)($in['carrier_other'] ?? ''));
            return $other !== '' ? substr($other, 0, 32) : '';
        }
        return substr($carrier, 0, 32);
    }
    public static function mask(string $number): string
    {
        $n = preg_replace('/[^A-Za-z0-9]/', '', $number);
        if (strlen($n) <= 4) return '****';
        return str_repeat('*', max(2, strlen($n) - 4)) . substr($n, -4);
    }
    public static function normalizeNumber(string $number): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $number));
    }
    /** @return string[] validation errors (empty = valid) */
    public static function validate(array $in): array
    {
        $errors = [];
        $type = self::shipType($in['ship_type'] ?? 'parcel');
        $carrier = self::carrierName($in);
        if ($carrier === '' || (!in_array($carrier, self::carriersFor($type), true)
            && strcasecmp(trim((string)($in['carrier'] ?? '')), 'Other') !== 0)) {
            $errors[] = 'Please choose a ' . ($type === 'freight' ? 'freight' : 'parcel') . ' carrier.';
        }
        if (strlen(trim((string)($in['account_name'] ?? ''))) < 2) {
            $errors[] = 'Please enter the name on the shipping account.';
        }
        if (strlen(trim((string)($in['street'] ?? ''))) < 5) {
            $errors[] = 'Please enter the billing street address for the account.';
        }
        if (strlen(trim((string)($in['city'] ?? ''))) < 2) {
            $errors[] = 'Please enter the billing city for the account.';
        }
        if (strlen(trim((string)($in['postcode'] ?? ''))) < 3) {
            $errors[] = 'Please enter the billing postal code for the account.';
        }
        $min = max(4, (int)self::cfg('MIN_ACCOUNT_LENGTH', '6'));
        if (strlen(self::normalizeNumber((string)($in['account_number'] ?? ''))) < $min) {
            $errors[] = 'The account number looks too short (at least ' . $min . ' characters).';
        }
        return $errors;
    }
    public static function accountsForCustomer(int $customerId, bool $usableOnly = false): array
    {
        global $db;
        if ($customerId <= 0 || !self::tableExists(self::accountsTable())) return [];
        $sql = "SELECT * FROM " . self::accountsTable()
            . " WHERE customers_id = " . $customerId
            . ($usableOnly ? " AND status = 'active'" : '')
            . " ORDER BY is_default DESC, carrier, account_id";
        $r = $db->Execute($sql);
        $rows = [];
        while (!$r->EOF) { $rows[] = $r->fields; $r->MoveNext(); }
        return $rows;
    }
    public static function getAccount(int $accountId, int $customerId = 0): ?array
    {
        global $db;
        if ($accountId <= 0 || !self::tableExists(self::accountsTable())) return null;
        $sql = "SELECT * FROM " . self::accountsTable() . " WHERE account_id = " . $accountId;
        if ($customerId > 0) $sql .= " AND customers_id = " . $customerId;
        $r = $db->Execute($sql . " LIMIT 1");
        return $r->EOF ? null : $r->fields;
    }
    public static function saveAccount(int $customerId, array $in, int $accountId = 0): array
    {
        global $db;
        $errors = self::validate($in);
        if ($errors) return ['ok' => false, 'errors' => $errors];
        $existing = $accountId > 0 ? self::getAccount($accountId, $customerId) : null;
        if ($accountId > 0 && !$existing) return ['ok' => false, 'errors' => ['That account was not found.']];
        if (!$existing) {
            $max = max(1, (int)self::cfg('MAX_ACCOUNTS', '5'));
            if (count(self::accountsForCustomer($customerId)) >= $max) {
                return ['ok' => false, 'errors' => ['You can save up to ' . $max . ' shipping accounts. Delete one first.']];
            }
        }
        $status = $existing ? (string)$existing['status']
            : (self::cfg('REQUIRE_APPROVAL', 'false') === 'true' ? 'pending' : 'active');
        $isDefault = !empty($in['is_default']) ? 1 : 0;
        if (!$existing && count(self::accountsForCustomer($customerId)) === 0) $isDefault = 1;
        $data = [
            'customers_id' => $customerId,
            'carrier' => self::carrierName($in),
            'account_number' => self::normalizeNumber((string)$in['account_number']),
            'account_name' => substr(trim((string)$in['account_name']), 0, 128),
            'street' => substr(trim((string)$in['street']), 0, 128),
            'suburb' => substr(trim((string)($in['suburb'] ?? '')), 0, 64),
            'city' => substr(trim((string)$in['city']), 0, 64),
            'state' => substr(trim((string)($in['state'] ?? '')), 0, 64),
            'postcode' => substr(trim((string)$in['postcode']), 0, 16),
            'country' => substr(trim((string)($in['country'] ?? '')), 0, 64),
            'status' => $status,
            'is_default' => $isDefault,
            'last_modified' => 'now()',
        ];
        if (self::hasColumn(self::accountsTable(), 'ship_type')) {
            $data['ship_type'] = self::shipType($in['ship_type'] ?? 'parcel');
        }
        if ($isDefault) {
            $db->Execute("UPDATE " . self::accountsTable() . " SET is_default = 0 WHERE customers_id = " . $customerId);
        }
        if ($existing) {
            zen_db_perform(self::accountsTable(), $data, 'update', 'account_id = ' . (int)$existing['account_id']);
            $id = (int)$existing['account_id'];
        } else {
            $data['date_added'] = 'now()';
            zen_db_perform(self::accountsTable(), $data);
            $id = (int)$db->insert_ID();
        }
        return ['ok' => true, 'account_id' => $id, 'status' => $status];
    }
    public static function deleteAccount(int $customerId, int $accountId): bool
    {
        global $db;
        $acct = self::getAccount($accountId, $customerId);
        if (!$acct) return false;
        $db->Execute("DELETE FROM " . self::accountsTable() . " WHERE account_id = " . $accountId
            . " AND customers_id = " . $customerId);
        if (!empty($acct['is_default'])) {
            $rest = self::accountsForCustomer($customerId);
            if ($rest) {
                $db->Execute("UPDATE " . self::accountsTable() . " SET is_default = 1 WHERE account_id = "
                    . (int)$rest[0]['account_id']);
            }
        }
        return true;
    }
    public static function handlingFee(): float
    {
        return max(0.0, (float)self::cfg('HANDLING_FEE', '0'));
    }
    /**
     * Split a combined carrier/service checkout value. The customer
     * chooses carrier and service in ONE dropdown ("UPS|UPS Ground",
     * or "UPS|" for no service preference), so there is no second
     * Carrier dropdown in the account-entry form to choose again.
     * Plain values from an older cached checkout page still parse as
     * a service with no carrier attached.
     *
     * @return array{0:string,1:string} [carrier, service]
     */
    private static function parseServiceChoiceValue(string $value): array
    {
        $value = trim($value);
        if (!str_contains($value, '|')) return ['', substr($value, 0, 48)];
        [$carrier, $service] = explode('|', $value, 2);
        return [substr(trim($carrier), 0, 32), substr(trim($service), 0, 48)];
    }
    /** Entry typed at checkout, kept in session across AJAX refreshes. */
    public static function captureCheckoutEntry(): array
    {
        if (isset($_POST['zenx_shipacct_entry_account_number'])
            || isset($_POST['zenx_shipacct_entry_carrier'])) {
            $entry = [];
            foreach (['ship_type','carrier','carrier_other','account_number','account_name',
                      'street','suburb','city','state','postcode','country'] as $k) {
                $entry[$k] = trim((string)($_POST['zenx_shipacct_entry_' . $k] ?? ''));
            }
            $entry['ship_type'] = self::shipType($entry['ship_type']);
            $entry['save_account'] = !empty($_POST['zenx_shipacct_entry_save']) ? 1 : 0;
            $_SESSION['zenx_shipacct_entry'] = $entry;
        }
        self::captureServiceChoice();
        return is_array($_SESSION['zenx_shipacct_entry'] ?? null)
            ? $_SESSION['zenx_shipacct_entry'] : [];
    }

    /** Checkout entry form, rendered inside the shipping quote (html_input). */
    public static function entryFormHtml(): string
    {
        $entry = self::captureCheckoutEntry();
        $type = self::shipType($entry['ship_type'] ?? 'parcel');
        $e = static fn($v) => self::e($v);
        $val = static fn($k) => $e($entry[$k] ?? '');
        $isOtherCarrier = strcasecmp((string)($entry['carrier'] ?? ''), 'Other') === 0;
        $loggedIn = !empty($_SESSION['customer_id']);
        $saveChecked = !empty($entry['save_account']) ? ' checked' : '';
        $field = static function ($label, $name, $value, $required = false) use ($e) {
            return '<label style="display:block;margin:0 0 8px;font-weight:600">' . $e($label)
                . ($required ? ' *' : '')
                . '<input type="text" name="zenx_shipacct_entry_' . $name . '" value="' . $value
                . '" autocomplete="off" style="display:block;width:100%;max-width:460px;margin-top:3px;'
                . 'padding:8px 10px;border:1px solid #999;border-radius:6px;font-weight:400"></label>';
        };
        $html = '<div class="zenx-shipacct-entry" style="border:1px solid #b9c9dc;border-radius:10px;'
            . 'padding:12px 14px;margin:8px 0;background:rgba(127,150,180,.08)">'
            . '<strong>Your shipping account</strong> — fill in the account to bill. '
            . 'Carrier and service are chosen in the one dropdown above, so there is '
            . 'no need to choose the carrier again here. '
            . 'We charge no shipping — '
            . 'the carrier bills your account. Make sure it accepts third-party billing; '
            . 'we will contact you before shipping if it does not.'
            // Parcel/freight and carrier already come from the choices
            // above; keep them as hidden fields only, never as a
            // second set of controls for the customer to repeat.
            . '<input type="hidden" name="zenx_shipacct_entry_ship_type" value="' . $e($type) . '">'
            . '<input type="hidden" name="zenx_shipacct_entry_carrier" value="'
            . $e($entry['carrier'] ?? '') . '">'
            . '<label class="zenx-shipacct-other-carrier" style="display:'
            . ($isOtherCarrier ? 'block' : 'none')
            . ';margin:10px 0 8px;font-weight:600">Other carrier name *'
            . '<input type="text" name="zenx_shipacct_entry_carrier_other" value="'
            . $val('carrier_other') . '" autocomplete="off" style="display:block;width:100%;'
            . 'max-width:460px;margin-top:3px;padding:8px 10px;border:1px solid #999;'
            . 'border-radius:6px;font-weight:400"></label>'
            . $field('Account number', 'account_number', $val('account_number'), true)
            . $field('Name on account', 'account_name', $val('account_name'), true)
            . $field('Billing street address', 'street', $val('street'), true)
            . $field('Address line 2', 'suburb', $val('suburb'))
            . $field('City', 'city', $val('city'), true)
            . $field('State / Province', 'state', $val('state'))
            . $field('Postal code', 'postcode', $val('postcode'), true)
            . $field('Country', 'country', $val('country'));
        if ($loggedIn) {
            $html .= '<label style="display:block;margin:4px 0 2px"><input type="checkbox" '
                . 'name="zenx_shipacct_entry_save" value="1"' . $saveChecked
                . '> Save this account for next time</label>';
        }
        $html .= '<div class="zenx-shipacct-entry-error" role="alert" style="color:#b00020;font-weight:600"></div>'
            . '</div>'
            . '<script>(function(){if(window.__zenxShipAcctEntry)return;window.__zenxShipAcctEntry=1;'
            . 'function panel(){return document.querySelector(".zenx-shipacct-entry");}'
            . 'function sync(){var p=panel();if(!p)return;'
            . 'var sel=document.querySelector(\'input[name="shipping"]:checked\');'
            . 'var v=sel?sel.value:"";var enter=v.indexOf("zenxshipacct_enter")===0;'
            . 'var disp=enter?"":"none";if(p.style.display!==disp)p.style.display=disp;'
            . 'if(enter){var t=v.indexOf("freight")>-1?"freight":"parcel";'
            . 'var typeEl=p.querySelector(\'input[name="zenx_shipacct_entry_ship_type"]\');'
            . 'if(typeEl&&typeEl.value!==t)typeEl.value=t;'
            . 'var carrierEl=p.querySelector(\'input[name="zenx_shipacct_entry_carrier"]\');'
            . 'var otherWrap=p.querySelector(".zenx-shipacct-other-carrier");'
            . 'if(otherWrap){var od=carrierEl&&carrierEl.value==="Other"?"block":"none";'
            . 'if(otherWrap.style.display!==od)otherWrap.style.display=od;}}}'
            . 'document.addEventListener("change",function(ev){'
            . 'if(ev.target.name==="shipping"||ev.target.name==="zenx_shipacct_service")sync();});'
            . 'document.addEventListener("submit",function(ev){'
            . 'var sel=document.querySelector(\'input[name="shipping"]:checked\');'
            . 'if(!sel||sel.value.indexOf("zenxshipacct_enter")!==0)return;'
            . 'var p=panel();if(!p)return;var missing=[];'
            . '[["zenx_shipacct_entry_carrier","carrier and service (dropdown above)"],["zenx_shipacct_entry_account_number","account number"],'
            . '["zenx_shipacct_entry_account_name","name on account"],["zenx_shipacct_entry_street","billing street"],'
            . '["zenx_shipacct_entry_city","city"],["zenx_shipacct_entry_postcode","postal code"]]'
            . '.forEach(function(f){var el=p.querySelector(\'[name="\'+f[0]+\'"]\');'
            . 'if(!el||!el.value.trim())missing.push(f[1]);});'
            . 'var carrier=p.querySelector(\'[name="zenx_shipacct_entry_carrier"]\');'
            . 'var other=p.querySelector(\'[name="zenx_shipacct_entry_carrier_other"]\');'
            . 'if(carrier&&carrier.value==="Other"&&other&&!other.value.trim())missing.push("other carrier name");'
            . 'if(missing.length){ev.preventDefault();'
            . 'var err=p.querySelector(".zenx-shipacct-entry-error");'
            . 'if(err)err.textContent="Please enter your shipping account: "+missing.join(", ")+".";'
            . 'p.scrollIntoView({behavior:"smooth",block:"center"});}});'
            . 'var queued=false;function queue(){if(queued)return;queued=true;setTimeout(function(){queued=false;sync();},0);}'
            . 'var mo=new MutationObserver(queue);'
            . 'mo.observe(document.body,{childList:true,subtree:true});sync();})();</script>';
        return $html;
    }

    /**
     * Keep the account-entry/service panels below this module's radio
     * choices. Some one-page checkouts render a module's html_input
     * before its methods, which would put the form above the
     * "enter my account in the form below" choices. The observer also
     * reapplies the order after AJAX shipping-section refreshes.
     */
    public static function checkoutPanelPlacementScript(): string
    {
        // Placement plus panel visibility, installed from the page
        // footer so it runs even when the shipping section first
        // arrives (or is refreshed) as an AJAX fragment whose inline
        // scripts never execute. The account panel stays closed
        // until the customer picks a Ship-on-my-account choice, and
        // reopens whenever that choice is the checked one. DOM
        // writes happen only on an actual change and observer
        // callbacks are coalesced (the v1.1.3 endless-loop lesson).
        return '<script>(function(){if(window.__zenxShipAcctPlacement)return;'
            . 'window.__zenxShipAcctPlacement=1;'
            . 'function place(){var p=document.querySelector('
            . '".zenx-shipacct-entry,.zenx-shipacct-service");if(!p)return;'
            . 'var box=p.closest(".zenx-opc-shipping-html-input,.shipping-additional-inputs")||p;'
            . 'var inputs=Array.prototype.filter.call('
            . 'document.querySelectorAll(\'input[name="shipping"]\'),function(i){'
            . 'return i.value.indexOf("zenxshipacct_")===0;});'
            . 'if(!inputs.length)return;var row=inputs[inputs.length-1];'
            . 'while(row.parentNode&&!row.parentNode.contains(box))row=row.parentNode;'
            . 'if(!row.parentNode||box.contains(row))return;'
            . 'if(box.parentNode===row.parentNode&&'
            . '(box.compareDocumentPosition(row)&Node.DOCUMENT_POSITION_PRECEDING))return;'
            . 'row.parentNode.insertBefore(box,row.nextSibling);}'
            . 'function syncPanels(){var sel=document.querySelector(\'input[name="shipping"]:checked\');'
            . 'var v=sel?sel.value:"";var enter=v.indexOf("zenxshipacct_enter")===0;'
            . 'var entry=document.querySelector(".zenx-shipacct-entry");'
            . 'if(entry){var d=enter?"":"none";'
            . 'if(entry.style.display!==d)entry.style.display=d;}'
            . 'var svc=document.querySelector(".zenx-shipacct-service");'
            . 'if(svc){var show=enter;'
            . 'if(!show&&v.indexOf("zenxshipacct_acct")===0){'
            . 'var map={};try{map=JSON.parse(svc.getAttribute("data-zenx-saved-accounts")||"{}");}catch(e){}'
            . 'var a=map[v.replace("zenxshipacct_acct","")];'
            . 'var t=a&&a.type==="freight"?"freight":"parcel";'
            . 'show=svc.getAttribute("data-zenx-has-"+t+"-services")==="1";}'
            . 'var d2=show?"":"none";if(svc.style.display!==d2)svc.style.display=d2;}}'
            // One dropdown carries carrier + service; copy its carrier
            // into the entry form hidden field (no second Carrier
            // dropdown). Runs from the footer so AJAX fragments whose
            // inline scripts never execute still stay in sync.
            . 'function syncCombined(){var sel=document.querySelector(\'input[name="shipping"]:checked\');'
            . 'var v=sel?sel.value:"";if(v.indexOf("zenxshipacct_enter")!==0)return;'
            . 'var entry=document.querySelector(".zenx-shipacct-entry");if(!entry)return;'
            . 'var t=v.indexOf("freight")>-1?"freight":"parcel";'
            . 'var typeEl=entry.querySelector(\'input[name="zenx_shipacct_entry_ship_type"]\');'
            . 'if(typeEl&&typeEl.value!==t)typeEl.value=t;'
            . 'var svc=document.querySelector(\'select[name="zenx_shipacct_service"]\');'
            . 'var opt=svc&&svc.selectedIndex>=0?svc.options[svc.selectedIndex]:null;'
            . 'var carrier="";'
            . 'if(opt&&opt.getAttribute("data-zenx-service-type")===t'
            . '&&opt.getAttribute("data-zenx-entry-allowed")!=="0")'
            . 'carrier=opt.getAttribute("data-zenx-service-carrier")||"";'
            . 'var carrierEl=entry.querySelector(\'input[name="zenx_shipacct_entry_carrier"]\');'
            . 'if(carrierEl&&carrierEl.value!==carrier)carrierEl.value=carrier;'
            . 'var otherWrap=entry.querySelector(".zenx-shipacct-other-carrier");'
            . 'if(otherWrap){var od=carrier==="Other"?"block":"none";'
            . 'if(otherWrap.style.display!==od)otherWrap.style.display=od;}}'
            . 'function run(){place();syncPanels();syncCombined();}'
            . 'var queued=false;function queue(){if(queued)return;queued=true;'
            . 'setTimeout(function(){queued=false;run();},0);}'
            . 'new MutationObserver(queue).observe(document.body,{childList:true,subtree:true});'
            . 'document.addEventListener("change",function(ev){'
            . 'if(ev.target.name==="shipping"||ev.target.name==="zenx_shipacct_service")queue();});'
            . 'document.addEventListener("click",function(ev){'
            . 'if(ev.target.name==="shipping")queue();});'
            . 'run();})();</script>';
    }

    /**
     * Ship-on-my-account is opt-in only. Remember an explicit pick
     * posted at checkout; a session selection with no matching
     * explicit pick (e.g. auto-selected as "cheapest" before
     * v1.1.5, because the charge is $0) is cleared so checkout
     * defaults to a real shipping method and the account panel
     * stays closed until the customer chooses parcel or freight.
     */
    public static function guardExplicitChoice(): void
    {
        if (isset($_POST['shipping']) && is_string($_POST['shipping'])
            && $_POST['shipping'] !== '') {
            if (strpos($_POST['shipping'], 'zenxshipacct_') === 0) {
                $_SESSION['zenx_shipacct_explicit'] = $_POST['shipping'];
            } else {
                unset($_SESSION['zenx_shipacct_explicit']);
            }
            return;
        }
        $sessionId = (string)($_SESSION['shipping']['id'] ?? '');
        if (strpos($sessionId, 'zenxshipacct_') === 0
            && (string)($_SESSION['zenx_shipacct_explicit'] ?? '') !== $sessionId) {
            unset($_SESSION['shipping']);
        }
    }

    /**
     * True when shipping is being quoted for the cart shipping
     * estimator (shopping-cart page, popup estimator, or an estimator
     * sidebox on any page) rather than for checkout. Ship on my
     * account is checkout-only: the estimator has no account-entry
     * form, so its $0 parcel/freight rows there only confuse (the
     * charge is billed to the customer's carrier account, not free).
     */
    public static function isShippingEstimatorContext(): bool
    {
        global $current_page_base;
        $page = strtolower((string)($current_page_base ?? ($_GET['main_page'] ?? '')));
        if (in_array($page, ['shopping_cart', 'popup_shipping_estimator',
            'shipping_estimator'], true)) {
            return true;
        }
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (isset($frame['file'])
                && basename((string)$frame['file']) === 'shipping_estimator.php') {
                return true;
            }
        }
        return false;
    }

    /**
     * Display-only note for the cart shipping estimate: ship on my
     * account is chosen at checkout (the estimate has no account-entry
     * form), so the estimate shows one note row - no selectable method,
     * no $0 price - telling the customer they make the selection and
     * enter their account details on the next page. Rendered through
     * the quote 'error' slot, which estimator templates print as a
     * plain colspan row with no radio and no cost, so it can never be
     * picked or win the cheapest default in the estimate.
     */
    public static function estimateNoteQuote(): ?array
    {
        if (!self::enabled()) return null;
        if (self::cfg('ESTIMATE_NOTE', 'true') !== 'true') return null;
        $customerId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : 0;
        if ($customerId <= 0 && !self::guestEntryAllowed()) return null;
        if (!self::checkoutEntryEnabled()
            && self::cfg('SHOW_WITHOUT_ACCOUNT', 'false') !== 'true'
            && !($customerId > 0 && self::accountsForCustomer($customerId, true))) {
            // Nothing would be offered at checkout either - no note.
            return null;
        }
        $note = trim(self::cfg('ESTIMATE_NOTE_TEXT', ''));
        if ($note === '') {
            $note = 'available at checkout — on the next page you can choose '
                . 'parcel or freight (LTL) and enter your shipping account '
                . 'details (or pick a saved account). Shipping is billed to '
                . 'your carrier account, not charged here.';
        }
        return [
            'id' => 'zenxshipacct',
            'module' => self::cfg('CHECKOUT_TITLE', 'Ship on my account'),
            'methods' => [],
            'error' => $note,
        ];
    }

    /** Shipping-module quote array, or null when not offered. */
    public static function checkoutQuote(): ?array
    {
        if (self::isShippingEstimatorContext()) {
            // Estimate: note row only (see estimateNoteQuote) - never
            // the selectable $0 parcel/freight rows, there is no
            // account-entry form here to fill in.
            // Drop a stale estimator selection of this module (from
            // before v1.1.6) so the estimate does not keep a $0
            // ship-on-my-account total with no row to show for it.
            if (isset($_SESSION['cart_sid'])
                && strpos((string)$_SESSION['cart_sid'], 'zenxshipacct_') === 0) {
                unset($_SESSION['cart_sid']);
            }
            return self::estimateNoteQuote();
        }
        if (!self::enabled()) return null;
        $customerId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : 0;
        if ($customerId <= 0 && !self::guestEntryAllowed()) return null;
        $accounts = $customerId > 0 ? self::accountsForCustomer($customerId, true) : [];
        $title = self::cfg('CHECKOUT_TITLE', 'Ship on my account');
        $methods = [];
        foreach ($accounts as $a) {
            $methods[] = [
                'id' => 'acct' . (int)$a['account_id'],
                'title' => self::shipTypeLabel($a['ship_type'] ?? 'parcel') . ' — ' . $a['carrier']
                    . ' account ' . self::mask((string)$a['account_number'])
                    . ' (' . $a['account_name'] . ') — billed to your account',
                'cost' => self::handlingFee(),
                '_zenx_summary_title' => self::summaryTitle(),
                // Never the auto-selected "cheapest" default: $0 here
                // means billed to the customer's carrier account, not
                // free shipping. The customer must pick it on purpose;
                // the account panel stays closed until they do.
                // _zenx_pickup_only is the flag zenX One Page Checkout
                // already honours to keep a method out of its
                // cheapest-default pool (same treatment as pickup).
                '_zenx_no_cheapest_default' => true,
                '_zenx_pickup_only' => true,
            ];
        }
        if (self::checkoutEntryEnabled()) {
            $methods[] = [
                'id' => 'enterparcel',
                'title' => 'Enter my <strong>parcel</strong> account in the form below — billed to my account',
                'cost' => self::handlingFee(),
                '_zenx_summary_title' => self::summaryTitle(),
                '_zenx_no_cheapest_default' => true,
                '_zenx_pickup_only' => true,
            ];
            $methods[] = [
                'id' => 'enterfreight',
                'title' => 'Enter my <strong>freight (LTL)</strong> account in the form below — billed to my account',
                'cost' => self::handlingFee(),
                '_zenx_summary_title' => self::summaryTitle(),
                '_zenx_no_cheapest_default' => true,
                '_zenx_pickup_only' => true,
            ];
        }
        if (!$methods) {
            if (self::cfg('SHOW_WITHOUT_ACCOUNT', 'false') !== 'true') return null;
            return [
                'id' => 'zenxshipacct',
                'module' => $title,
                'methods' => [],
                'error' => 'Add your carrier account under My Account > My Shipping Accounts first, then choose it here. Shipping would be billed to your account, not charged by us.',
            ];
        }
        $quote = ['id' => 'zenxshipacct', 'module' => $title, 'methods' => $methods];
        $htmlInput = self::serviceFormHtml($accounts);
        if (self::checkoutEntryEnabled()) {
            $htmlInput .= self::entryFormHtml();
        }
        if ($htmlInput !== '') {
            $quote['html_input'] = $htmlInput . self::checkoutPanelPlacementScript();
        }
        return $quote;
    }

    /** Snapshot the chosen account onto a just-created order. */
    public static function captureOrder(int $orderId): void
    {
        global $db;
        if ($orderId <= 0 || !self::enabled()) return;
        $shippingId = (string)($_SESSION['shipping']['id'] ?? '');
        $customerId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : 0;
        $acct = null;
        $enteredAtCheckout = false;
        if (preg_match('/^zenxshipacct_acct(\d+)$/', $shippingId, $m)) {
            $acct = self::getAccount((int)$m[1], $customerId);
            if (!$acct || $acct['status'] !== 'active') return;
        } elseif (preg_match('/^zenxshipacct_enter(parcel|freight)$/', $shippingId, $m)) {
            $enteredAtCheckout = true;
            $entry = self::captureCheckoutEntry();
            $entry['ship_type'] = $m[1];
            $acct = $entry + [
                'account_id' => 0,
                'carrier' => self::carrierName($entry),
                'account_number' => self::normalizeNumber((string)($entry['account_number'] ?? '')),
            ];
            // Save for next time when asked (logged-in, valid, not a duplicate).
            if ($customerId > 0 && !empty($entry['save_account'])
                && !self::validate($entry)) {
                $duplicate = null;
                foreach (self::accountsForCustomer($customerId) as $saved) {
                    if (self::normalizeNumber((string)$saved['account_number']) === $acct['account_number']
                        && strcasecmp((string)$saved['carrier'], (string)$acct['carrier']) === 0) {
                        $duplicate = $saved;
                        break;
                    }
                }
                if ($duplicate) {
                    $acct['account_id'] = (int)$duplicate['account_id'];
                } else {
                    $saved = self::saveAccount($customerId, $entry);
                    if (!empty($saved['ok'])) $acct['account_id'] = (int)$saved['account_id'];
                }
            }
        } else {
            return;
        }
        $shipType = self::shipType($acct['ship_type'] ?? 'parcel');
        if (self::tableExists(self::ordersTable())) {
            $exists = $db->Execute("SELECT id FROM " . self::ordersTable()
                . " WHERE orders_id = " . $orderId . " LIMIT 1");
            if ($exists->EOF) {
                $data = [
                    'orders_id' => $orderId,
                    'customers_id' => $customerId,
                    'account_id' => (int)($acct['account_id'] ?? 0),
                    'carrier' => substr((string)($acct['carrier'] ?? ''), 0, 32),
                    'account_number' => substr((string)($acct['account_number'] ?? ''), 0, 64),
                    'account_name' => substr((string)($acct['account_name'] ?? ''), 0, 128),
                    'street' => substr((string)($acct['street'] ?? ''), 0, 128),
                    'suburb' => substr((string)($acct['suburb'] ?? ''), 0, 64),
                    'city' => substr((string)($acct['city'] ?? ''), 0, 64),
                    'state' => substr((string)($acct['state'] ?? ''), 0, 64),
                    'postcode' => substr((string)($acct['postcode'] ?? ''), 0, 16),
                    'country' => substr((string)($acct['country'] ?? ''), 0, 64),
                    'date_added' => 'now()',
                ];
                if (self::hasColumn(self::ordersTable(), 'ship_type')) {
                    $data['ship_type'] = $shipType;
                }
                if (self::hasColumn(self::ordersTable(), 'ship_option')) {
                    $data['ship_option'] = self::validService(
                        (string)($acct['carrier'] ?? ''), self::captureServiceChoice(), $shipType);
                }
                zen_db_perform(self::ordersTable(), $data);
            }
        }
        // Staff-only order comment with the full account to bill.
        $historyTable = defined('TABLE_ORDERS_STATUS_HISTORY')
            ? TABLE_ORDERS_STATUS_HISTORY : self::prefix() . 'orders_status_history';
        $ordersTable = defined('TABLE_ORDERS') ? TABLE_ORDERS : self::prefix() . 'orders';
        $status = $db->Execute("SELECT orders_status FROM " . $ordersTable
            . " WHERE orders_id = " . $orderId . " LIMIT 1");
        $service = self::validService((string)($acct['carrier'] ?? ''), self::captureServiceChoice(), $shipType);
        $comment = 'SHIP ON CUSTOMER ACCOUNT (' . strtoupper(self::shipTypeLabel($shipType)) . '): '
            . ($acct['carrier'] ?? '') . ' account '
            . ($acct['account_number'] ?? '') . ', ' . ($acct['account_name'] ?? '') . ', '
            . trim(($acct['street'] ?? '') . ' ' . ($acct['suburb'] ?? '')) . ', '
            . trim(($acct['city'] ?? '') . ' ' . ($acct['state'] ?? '') . ' '
                . ($acct['postcode'] ?? '') . ' ' . ($acct['country'] ?? ''))
            . ($service !== '' ? '. Service requested: ' . $service : '')
            . ($enteredAtCheckout ? '. Entered by the customer at checkout' : '')
            . '. No shipping was charged at checkout — bill this carrier account. '
            . 'Verify the account before shipping; if it is invalid, contact the customer.';
        zen_db_perform($historyTable, [
            'orders_id' => $orderId,
            'orders_status_id' => $status->EOF ? 1 : (int)$status->fields['orders_status'],
            'date_added' => 'now()',
            'customer_notified' => 0,
            'comments' => $comment,
        ]);
        unset($_SESSION['zenx_shipacct_entry'], $_SESSION['zenx_shipacct_service']);
    }

/** Default parcel carrier service choices (domestic + international). */
    public static function defaultServiceOptions(): string
    {
        return "UPS: UPS Ground; UPS 3 Day Select; UPS 2 Day Air; UPS Next Day Air Saver; UPS Next Day Air; UPS Next Day Air Early\n"
            . "UPS International: UPS Worldwide Expedited; UPS Worldwide Saver; UPS Worldwide Express\n"
            . "FedEx: FedEx Ground; FedEx Express Saver; FedEx 2Day; FedEx Standard Overnight; FedEx Priority Overnight\n"
            . "FedEx International: FedEx International Economy; FedEx International Priority\n"
            . "DHL: DHL Express\n"
            . "DHL International: DHL Express Worldwide\n"
            . "Other: Standard; Expedited; Overnight";
    }
    /** Default freight (LTL) service choices for every freight carrier. */
    public static function defaultFreightServiceOptions(): string
    {
        $lines = [];
        foreach (array_merge(self::freightCarriers(), ['Other']) as $carrier) {
            $lines[] = $carrier . ': Standard LTL; Expedited LTL; Guaranteed LTL; Economy LTL';
        }
        return implode("\n", $lines);
    }
    /**
     * Parsed service choices: [carrier => ['domestic'=>[], 'international'=>[]]].
     * Setting format, one carrier per line:  UPS: UPS Ground; UPS 2 Day Air
     * International lines add " International" after the carrier name.
     * Blank setting = no service choice offered for that ship type.
     * Options are sanitized to letters/numbers/space/dash/parentheses,
     * max 48 chars.
     */
    private static function parseServiceOptions(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            if (!str_contains($line, ':')) continue;
            [$carrier, $list] = explode(':', $line, 2);
            $carrier = trim($carrier);
            $scope = 'domestic';
            if (preg_match('/\s+international$/i', $carrier)) {
                $carrier = trim((string)preg_replace('/\s+international$/i', '', $carrier));
                $scope = 'international';
            }
            if ($carrier === '') continue;
            foreach (explode(';', $list) as $opt) {
                $opt = trim((string)preg_replace('/[^A-Za-z0-9 \-\(\)]/', '', trim($opt)));
                $opt = substr($opt, 0, 48);
                if ($opt !== '' && !in_array($opt, $out[$carrier][$scope] ?? [], true)) {
                    $out[$carrier][$scope][] = $opt;
                }
            }
        }
        return $out;
    }
    /** Parcel service choices. */
    public static function serviceOptions(): array
    {
        return self::parseServiceOptions(
            self::cfg('SERVICE_OPTIONS', self::defaultServiceOptions()));
    }
    /** Freight (LTL) service choices. */
    public static function freightServiceOptions(): array
    {
        return self::parseServiceOptions(
            self::cfg('FREIGHT_SERVICE_OPTIONS', self::defaultFreightServiceOptions()));
    }
    /** Service choices for one ship type ('parcel' or 'freight'). */
    public static function serviceOptionsForType(string $type): array
    {
        return self::shipType($type) === 'freight'
            ? self::freightServiceOptions() : self::serviceOptions();
    }
    /**
     * Valid service choice for a carrier AND ship type, or ''
     * (no preference/invalid). A parcel service can never be stored
     * on a freight order and vice versa; an unknown/Other carrier
     * may use the generic "Other" choices for its type.
     */
    public static function validService(string $carrier, string $service, string $type = 'parcel'): string
    {
        $service = trim($service);
        if ($service === '') return '';
        $all = self::serviceOptionsForType($type);
        $carrier = trim($carrier);
        $matched = null;
        foreach ($all as $name => $scopes) {
            if (strcasecmp($name, $carrier) === 0) { $matched = $scopes; break; }
        }
        if ($matched === null) {
            foreach ($all as $name => $scopes) {
                if (strcasecmp($name, 'Other') === 0) { $matched = $scopes; break; }
            }
        }
        foreach ($matched ?? [] as $options) {
            foreach ($options as $opt) {
                if (strcasecmp($opt, $service) === 0) return $opt;
            }
        }
        return '';
    }
    /**
     * Combined carrier/service panel shown with the shipping quote
     * (html_input). One dropdown does both jobs: for a typed-at-
     * checkout account the customer picks e.g. "UPS — UPS Ground"
     * (or "UPS — No service preference") and that single choice sets
     * the carrier in the entry form below — there is no second
     * Carrier dropdown to repeat it. For a saved account the same
     * dropdown narrows to that account's carrier and just asks the
     * service. Parcel choices never show freight services and vice
     * versa; a stale selection from the other type resets.
     */
    public static function serviceFormHtml(array $accounts = []): string
    {
        $byType = [
            'parcel' => self::serviceOptions(),
            'freight' => self::freightServiceOptions(),
        ];
        $hasServices = [
            'parcel' => !empty($byType['parcel']),
            'freight' => !empty($byType['freight']),
        ];
        // With no service lists at all the panel is still the carrier
        // picker for typed-at-checkout accounts; it is only unneeded
        // when checkout entry is off and only saved accounts remain.
        if (!$hasServices['parcel'] && !$hasServices['freight']
            && !self::checkoutEntryEnabled()) {
            return '';
        }
        $entry = self::captureCheckoutEntry();
        $chosen = (string)($_SESSION['zenx_shipacct_service'] ?? '');
        $e = static fn($v) => self::e($v);
        $saved = [];
        foreach ($accounts as $a) {
            $saved[(string)(int)($a['account_id'] ?? 0)] = [
                'type' => self::shipType($a['ship_type'] ?? 'parcel'),
                'carrier' => (string)($a['carrier'] ?? ''),
            ];
        }
        $shippingId = isset($_POST['shipping']) && is_string($_POST['shipping'])
            ? $_POST['shipping'] : (string)($_SESSION['shipping']['id'] ?? '');
        $contextMode = '';
        $contextType = self::shipType($entry['ship_type'] ?? 'parcel');
        $contextCarrier = trim((string)($entry['carrier'] ?? ''));
        if (preg_match('/^zenxshipacct_acct(\d+)$/', $shippingId, $m)
            && isset($saved[$m[1]])) {
            $contextMode = 'saved';
            $contextType = $saved[$m[1]]['type'];
            $contextCarrier = trim($saved[$m[1]]['carrier']);
        } elseif (preg_match('/^zenxshipacct_enter(parcel|freight)$/', $shippingId, $m)) {
            $contextMode = 'enter';
            $contextType = $m[1];
        }
        // Which combined option starts selected. A service already
        // chosen (e.g. UPS Ground picked before this merge, with the
        // old Carrier dropdown still on "Please choose") selects its
        // carrier too when it belongs to exactly one carrier.
        $selectedCarrier = '';
        $selectedService = '';
        if ($chosen !== '') {
            $matches = [];
            foreach ($byType[$contextType] as $carrier => $scopes) {
                foreach ($scopes as $options) {
                    foreach ($options as $opt) {
                        if (strcasecmp($opt, $chosen) === 0) {
                            $matches[strtolower($carrier)] = [$carrier, $opt];
                        }
                    }
                }
            }
            if ($contextCarrier !== ''
                && isset($matches[strtolower($contextCarrier)])) {
                [$selectedCarrier, $selectedService] = $matches[strtolower($contextCarrier)];
            } elseif (count($matches) === 1) {
                [$selectedCarrier, $selectedService] = array_values($matches)[0];
            }
        } elseif ($contextMode !== 'saved' && $contextCarrier !== '') {
            $selectedCarrier = $contextCarrier;
        }
        $isSelected = static function (string $carrier, string $service)
            use ($selectedCarrier, $selectedService): bool {
            return $selectedCarrier !== ''
                && strcasecmp($carrier, $selectedCarrier) === 0
                && strcasecmp($service, $selectedService) === 0;
        };
        $blankText = $contextMode === 'saved'
            ? 'No preference — choose for me'
            : 'Please choose carrier and service';
        $options = '<option value=""'
            . ($selectedCarrier === '' ? ' selected' : '') . '>'
            . $e($blankText) . '</option>';
        foreach ($byType as $type => $all) {
            // Carrier universe for this type: every carrier the entry
            // form accepts (plus Other), each with a no-preference
            // choice, plus any service-list-only carrier (usable for
            // a saved account of that carrier, hidden for entry).
            $universe = [];
            foreach (self::carriersFor($type) as $carrier) {
                $universe[strtolower($carrier)] = ['carrier' => $carrier, 'entry' => true];
            }
            foreach (array_keys($all) as $carrier) {
                $key = strtolower($carrier);
                if (!isset($universe[$key])) {
                    $universe[$key] = ['carrier' => $carrier, 'entry' => false];
                }
            }
            if (!isset($universe['other'])) {
                $universe['other'] = ['carrier' => 'Other', 'entry' => true];
            } else {
                $universe['other']['entry'] = true;
            }
            $scopesByCarrier = [];
            foreach ($all as $carrier => $scopes) {
                $scopesByCarrier[strtolower($carrier)] = $scopes;
            }
            foreach ($universe as $key => $info) {
                $carrier = $info['carrier'];
                $entryAllowed = $info['entry'] ? '1' : '0';
                $full = $carrier . ' — No service preference';
                $serviceLabel = 'No preference — choose for me';
                $options .= '<option value="' . $e($carrier . '|') . '"'
                    . ($isSelected($carrier, '') ? ' selected' : '')
                    . ' data-zenx-service-type="' . $type . '"'
                    . ' data-zenx-service-carrier="' . $e($carrier) . '"'
                    . ' data-zenx-entry-allowed="' . $entryAllowed . '"'
                    . ' data-zenx-no-preference="1"'
                    . ' data-zenx-full-label="' . $e($full) . '"'
                    . ' data-zenx-service-label="' . $e($serviceLabel) . '">'
                    . $e($contextMode === 'saved' ? $serviceLabel : $full)
                    . '</option>';
                foreach (['domestic' => '', 'international' => ' (International)'] as $scope => $suffix) {
                    foreach ($scopesByCarrier[$key][$scope] ?? [] as $opt) {
                        $full = $carrier . $suffix . ' — ' . $opt;
                        $serviceLabel = $opt . $suffix;
                        $options .= '<option value="' . $e($carrier . '|' . $opt) . '"'
                            . ($isSelected($carrier, $opt) ? ' selected' : '')
                            . ' data-zenx-service-type="' . $type . '"'
                            . ' data-zenx-service-carrier="' . $e($carrier) . '"'
                            . ' data-zenx-entry-allowed="' . $entryAllowed . '"'
                            . ' data-zenx-full-label="' . $e($full) . '"'
                            . ' data-zenx-service-label="' . $e($serviceLabel) . '">'
                            . $e($contextMode === 'saved' ? $serviceLabel : $full)
                            . '</option>';
                    }
                }
            }
        }
        $savedJson = $e((string)json_encode($saved));
        $label = $contextMode === 'saved'
            ? ($contextType === 'freight'
                ? 'Freight (LTL) service on my account'
                : 'Parcel service on my account')
            : ($hasServices[$contextType]
                ? 'Carrier and service on my account'
                : 'Carrier on my account');
        return '<div class="zenx-shipacct-service" style="margin:8px 0"'
            . ' data-zenx-saved-accounts="' . $savedJson . '"'
            . ' data-zenx-has-parcel-services="' . ($hasServices['parcel'] ? '1' : '0') . '"'
            . ' data-zenx-has-freight-services="' . ($hasServices['freight'] ? '1' : '0') . '">'
            . '<label style="font-weight:600"><span class="zenx-shipacct-service-label">'
            . $e($label) . '</span> '
            . '<select name="zenx_shipacct_service" style="padding:8px 10px;border:1px solid #999;'
            . 'border-radius:6px;font-weight:400;max-width:100%">' . $options . '</select></label>'
            . '<script>(function(){if(window.__zenxShipAcctService)return;'
            . 'window.__zenxShipAcctService=1;'
            . 'function sync(){var sel=document.querySelector(\'input[name="shipping"]:checked\');'
            . 'var p=document.querySelector(".zenx-shipacct-service");if(!p)return;'
            . 'var v=sel?sel.value:"";var enter=v.indexOf("zenxshipacct_enter")===0;'
            . 'var saved=v.indexOf("zenxshipacct_acct")===0;'
            . 'var type="parcel",carrier="";'
            . 'if(enter){type=v.indexOf("freight")>-1?"freight":"parcel";}'
            . 'else if(saved){var map={};try{map=JSON.parse(p.getAttribute("data-zenx-saved-accounts")||"{}");}catch(e){}'
            . 'var a=map[v.replace("zenxshipacct_acct","")];'
            . 'if(a){type=a.type||"parcel";carrier=a.carrier||"";}}'
            . 'var hasSvc=p.getAttribute("data-zenx-has-"+type+"-services")==="1";'
            . 'var disp=(enter||(saved&&hasSvc))?"":"none";'
            . 'if(p.style.display!==disp)p.style.display=disp;if(disp==="none")return;'
            . 'var s=p.querySelector(\'select[name="zenx_shipacct_service"]\');if(!s)return;'
            . 'var known=[];Array.prototype.forEach.call(s.options,function(o){'
            . 'if(o.getAttribute("data-zenx-service-type")===type){'
            . 'var oc=o.getAttribute("data-zenx-service-carrier")||"";'
            . 'if(oc&&oc.toLowerCase()!=="other")known.push(oc.toLowerCase());}});'
            . 'var want=saved?carrier.toLowerCase():"";'
            . 'if(want&&known.indexOf(want)===-1)want="other";'
            . 'Array.prototype.forEach.call(s.options,function(o){'
            . 'var ot=o.getAttribute("data-zenx-service-type");'
            . 'if(!ot){if(o.hidden)o.hidden=false;'
            . 'var bt=enter?"Please choose carrier and service":"No preference — choose for me";'
            . 'if(o.textContent!==bt)o.textContent=bt;return;}'
            . 'var oc=(o.getAttribute("data-zenx-service-carrier")||"").toLowerCase();'
            . 'var hid=ot!==type'
            . '||(enter&&o.getAttribute("data-zenx-entry-allowed")==="0")'
            . '||(saved&&(oc!==want||o.getAttribute("data-zenx-no-preference")==="1"));'
            . 'if(o.hidden!==hid)o.hidden=hid;'
            . 'var txt=enter?o.getAttribute("data-zenx-full-label")'
            . ':o.getAttribute("data-zenx-service-label");'
            . 'if(txt&&o.textContent!==txt)o.textContent=txt;});'
            . 'var cur=s.options[s.selectedIndex];'
            . 'if(cur&&cur.hidden)s.value="";'
            . 'var lab=p.querySelector(".zenx-shipacct-service-label");'
            . 'var labText=enter?(hasSvc?"Carrier and service on my account":"Carrier on my account")'
            . ':(type==="freight"?"Freight (LTL) service on my account":"Parcel service on my account");'
            . 'if(lab&&lab.textContent!==labText)lab.textContent=labText;'
            // The one dropdown sets the entry form carrier; the form
            // itself has no Carrier dropdown to choose a second time.
            . 'if(enter){var entry=document.querySelector(".zenx-shipacct-entry");'
            . 'if(entry){var opt=s.selectedIndex>=0?s.options[s.selectedIndex]:null;'
            . 'var chosenCarrier="";'
            . 'if(opt&&opt.getAttribute("data-zenx-service-type")===type'
            . '&&opt.getAttribute("data-zenx-entry-allowed")!=="0")'
            . 'chosenCarrier=opt.getAttribute("data-zenx-service-carrier")||"";'
            . 'var typeEl=entry.querySelector(\'input[name="zenx_shipacct_entry_ship_type"]\');'
            . 'if(typeEl&&typeEl.value!==type)typeEl.value=type;'
            . 'var carrierEl=entry.querySelector(\'input[name="zenx_shipacct_entry_carrier"]\');'
            . 'if(carrierEl&&carrierEl.value!==chosenCarrier)carrierEl.value=chosenCarrier;'
            . 'var otherWrap=entry.querySelector(".zenx-shipacct-other-carrier");'
            . 'if(otherWrap){var od=chosenCarrier==="Other"?"block":"none";'
            . 'if(otherWrap.style.display!==od)otherWrap.style.display=od;}}}}'
            . 'document.addEventListener("change",function(ev){'
            . 'if(ev.target.name==="shipping"'
            . '||ev.target.name==="zenx_shipacct_service")sync();});'
            . 'var queued=false;function queue(){if(queued)return;queued=true;setTimeout(function(){queued=false;sync();},0);}'
            . 'new MutationObserver(queue).observe(document.body,{childList:true,subtree:true});'
            . 'sync();})();</script>'
            . '</div>';
    }
    /** Remember the chosen carrier service across checkout refreshes. */
    public static function captureServiceChoice(): string
    {
        if (isset($_POST['zenx_shipacct_service'])) {
            $raw = trim((string)$_POST['zenx_shipacct_service']);
            [$carrier, $service] = self::parseServiceChoiceValue($raw);
            $_SESSION['zenx_shipacct_service'] = $service;
            $shippingId = isset($_POST['shipping']) && is_string($_POST['shipping'])
                ? $_POST['shipping'] : (string)($_SESSION['shipping']['id'] ?? '');
            if (preg_match('/^zenxshipacct_enter(parcel|freight)$/', $shippingId, $m)) {
                $entry = is_array($_SESSION['zenx_shipacct_entry'] ?? null)
                    ? $_SESSION['zenx_shipacct_entry'] : [];
                $entry['ship_type'] = $m[1];
                // Combined value (or a cleared dropdown) is the carrier
                // choice; a plain legacy service value leaves the
                // carrier captured from the old form untouched.
                if ($carrier !== '' || $raw === '') {
                    $entry['carrier'] = $carrier;
                }
                $_SESSION['zenx_shipacct_entry'] = $entry;
            }
        }
        return (string)($_SESSION['zenx_shipacct_service'] ?? '');
    }
    /** Snapshot row for an order billed to the customer's account, or null. */
    public static function orderSnapshot(int $orderId): ?array
    {
        global $db;
        if ($orderId <= 0 || !isset($db) || !is_object($db)
            || !self::tableExists(self::ordersTable())) return null;
        $r = $db->Execute("SELECT * FROM " . self::ordersTable()
            . " WHERE orders_id = " . $orderId . " ORDER BY id DESC LIMIT 1");
        return $r->EOF ? null : $r->fields;
    }
    /**
     * Admin order-page panel (readme parity: the original showed the
     * account on admin orders.php detail + list sidebar via core edits;
     * this is the encapsulated equivalent). $full shows the complete
     * account number for staff to bill; otherwise it is masked.
     */
    public static function adminOrderHtml(int $orderId, bool $full = true): string
    {
        $row = self::orderSnapshot($orderId);
        if (!$row) return '';
        $e = [self::class, 'e'];
        $type = self::shipTypeLabel($row['ship_type'] ?? 'parcel');
        $number = $full ? (string)$row['account_number']
            : self::mask((string)$row['account_number']);
        $addr = trim(trim(($row['street'] ?? '') . ' ' . ($row['suburb'] ?? ''))
            . ', ' . trim(($row['city'] ?? '') . ' ' . ($row['state'] ?? '') . ' '
            . ($row['postcode'] ?? '') . ' ' . ($row['country'] ?? '')), ', ');
        if (!$full) {
            return '<br><strong>Ship on customer account (' . $e($type) . '):</strong> '
                . $e($row['carrier']) . ' ' . $e($number)
                . ' — ' . $e($row['account_name']);
        }
        return '<div class="zenx-shipacct-order-panel" style="border:1px solid #0369a1;'
            . 'border-left:6px solid #0369a1;border-radius:6px;padding:10px 14px;margin:10px 0">'
            . '<strong>Ship on customer account (' . $e($type) . ')</strong> — no shipping '
            . 'was charged at checkout; bill this carrier account.<br>'
            . $e($row['carrier']) . ' account <strong>' . $e($number) . '</strong>'
            . (!empty($row['ship_option']) ? ' — service requested: <strong>' . $e($row['ship_option']) . '</strong>' : '')
            . ', '
            . $e($row['account_name']) . ($addr !== '' ? '<br>' . $e($addr) : '')
            . '<br><small>The account number is not verified with the carrier. '
            . 'If it is invalid or not set up for third-party billing, contact '
            . 'the customer for a correction before shipping.</small></div>';
    }
}
