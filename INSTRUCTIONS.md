# zenX Ship With Customer Account — Instructions

## Install
1. Copy `ZenxShipCustomerAccount` into `zc_plugins/` and install it under Admin > Modules > Plugin Manager.
2. Install the checkout method under Admin > Modules > Shipping > **Ship on my account**.
3. Settings: Admin > Configuration > zenX Ship With Customer Account.
4. Manage saved accounts: Admin > Tools > zenX Ship With Customer Account.

## How customers use it
- Log in, open **My Account > My Shipping Accounts**, and save a parcel or freight
  (LTL) carrier account (type, carrier, account number, name on account, billing address).
- Or skip saving: at checkout choose **Enter my parcel account** or **Enter my freight
  (LTL) account**, fill in the entry form under **Ship on my account**, and tick
  **Save this account for next time** if wanted. An incomplete entry blocks the order
  with a message instead of shipping without an account to bill.
- Each saved account also appears under **Ship on my account**, labelled Parcel or
  Freight. Choosing any of them charges no shipping (plus the optional handling fee);
  the carrier bills their account.
- In the cart **shipping estimate** there is no account form, so instead of
  selectable $0 rows it shows one note row: ship on my account is available
  at checkout, where on the next page the customer chooses parcel or freight
  and enters their account details. Turn it off or reword it under
  **Show Note in Shipping Estimate** / **Shipping Estimate Note Text**.
- **Ship on my account is opt-in only.** It starts unchecked and the account
  form stays closed until the customer picks a parcel or freight account
  choice. The $0 charge is not free shipping, so it is never auto-selected
  as the "cheapest" shipping method.

## Staff notes
- Orders billed to a customer account show a **Ship on customer account**
  panel on the admin order detail page (full account to bill) and a masked
  line in the order list sidebar — no `orders.php` or template edits needed.
- The shipping method's Sort Order defaults to 900 so **Ship on my account**
  appears at the end of the checkout shipping choices; change it under
  Modules > Shipping if you want it elsewhere.
- The full account is snapshotted on the order and added as a staff-only order comment.
  Account numbers are masked everywhere else.
- The number is **not verified with the carrier**. If it is invalid or not set up for
  third-party billing, contact the customer before shipping.
- Optional: turn on **Require Staff Approval** to approve each account before checkout use.
- Guest checkout cannot use saved accounts. **Allow Guest Checkout Entry** (off by
  default) additionally lets guests type an account at checkout.
- Carrier and service are **one dropdown** at checkout — the customer never
  picks the carrier twice. Typing an account: choose e.g. **UPS — UPS
  Ground** (or **UPS — No service preference**) in **Carrier and service on
  my account** above the form; that sets the carrier, and the form below
  only asks for the account number, name and billing address (the Other
  carrier name box appears only for Other). Choosing a saved account
  narrows the same dropdown to that account's carrier and just asks the
  service. The requested service is stored on the order and shown in the
  admin panel and staff comment. Parcel choices never show freight
  services and vice versa. Edit the lists under **Parcel Carrier Service
  Options** and **Freight Carrier Service Options** (one carrier per line,
  `Carrier: option; option`, add `International` after a parcel carrier
  for international services; blank removes that type's services, leaving
  a carrier-only dropdown for typed accounts).
- **Shipping Zone** can limit the method to one delivery zone (0 = all).
- Settings include separate parcel and freight carrier lists; an **Other carrier**
  free-text choice is always offered.
- Uninstall keeps saved accounts; drop the `zenx_ship_accounts` tables manually to remove them.


## v1.1.10 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
