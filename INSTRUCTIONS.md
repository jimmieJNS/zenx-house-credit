# zenX House Credit — Instructions

## Set up a customer
Admin > Tools > House Credit > search for the customer (type name, email, phone, or customer ID and click the match), set their credit limit (per person —
one might be $200, another $500), terms days, Save. Status Active lets them charge;
Frozen stops all new charges.

## Turn on charging
Admin > Modules > Payment > **Charge to House Account** > Install, then set Enable to True.
It starts OFF on purpose. Only customers with an active house account ever see it at checkout.

## How charging works
- **Online:** customer picks "Charge to House Account" at checkout. Balance/limit/available show there.
- **POS / register:** pull the customer up; Charge to House Account appears in the
  Place Order Payment Method dropdown only for customers with an active account,
  with balance/limit/available shown. Over-limit orders decline in place — no order
  is created. (A POS that hard-codes its payment list needs that one option added
  locally, gated on an active account; the cutoff itself is enforced by this module.)
- **Phone/admin:** place the order through the front end for the customer, or use
  Tools > House Credit > Open account > Manual charge.
- **Hard cutoff:** if balance + order total would pass the limit, checkout declines with the
  numbers shown. No override. Pay the balance down or raise the limit first.

## Payments
Tools > House Credit > Open account > Record payment. Credit frees immediately.
Customers may pay down anytime — there is no required statement cycle.

## Interest / late fees
Default: none. Settings tab can store an interest rate and late fee for your records;
v1.0.0 does not auto-charge them.

## Customer view
Signed-in customers can see balance/limit/available and their ledger at
`index.php?main_page=jns_house_credit`.

## Voids and audit
Voiding a ledger entry needs a reason and posts a reversing entry — nothing is deleted.
Every create/change/charge/payment/void/decline is in the Audit Log tab.

## Order status: On Account
Installing creates an **On Account** order status. Orders paid with
Charge to House Account are set to **On Account** automatically (online,
POS, and phone/admin front-end orders) instead of Processing/Completed,
so staff can see at a glance which orders are still owed on account.
On Account also appears in the POS Place Order **Order Status** dropdown
(and admin order-status lists) if you ever need to set it by hand.
When the customer pays the balance down, move the order to Completed
(or your normal paid status) as usual. The payment module's
**Set Order Status** setting defaults to On Account — change it there
only if you want house-account orders to land on a different status.

## Near-limit email reminder
When a charge first pushes a customer to **80% of their limit** (online, POS,
phone, or manual charge), they automatically get an email showing balance owed,
credit limit, and amount still available, with a note that charges decline at
the limit until they pay down. It sends **once per crossing** — not on every
charge after that — and re-arms after a payment brings them back below 80%.
Change the percentage, turn it off, or add a store copy under
Tools > House Credit > Settings. Every send/failure is in the Audit Log
(`near_limit_email_sent` / `near_limit_email_failed`); a mail problem never
blocks or reverses a charge.

## Install

1. Back up your store files and database first, and test on a copy of your store if you can.
2. Unzip the package and upload the `JnsHouseCredit` folder into your Zen Cart `zc_plugins/` directory so the plugin files sit at exactly `zc_plugins/JnsHouseCredit/v1.0.0/` (with `manifest.php` inside that `v1.0.0` folder). Do not copy its `admin/` or `catalog/` files into your store's core folders — this is an encapsulated plugin and no core files are edited.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find **zenX House Credit**, and click **Install**.
4. If your admin profile does not see the new menu item, go to **Admin > Admins > Admin Profiles**, edit your profile, and tick the new page (the Superuser profile is granted automatically).
5. Then go to **Modules > Payment**, install **Charge to House Account** (module code `jnshousecredit`), and set **Enable** to True when you are ready — it starts OFF. Only customers you give an active house account (Tools > House Credit) ever see it at checkout.

## Upgrade

1. Back up files and database.
2. Replace the contents of `zc_plugins/JnsHouseCredit/v1.0.0/` with the new package's `v1.0.0` contents (or, for a future version, upload the new version folder beside the old one, e.g. `zc_plugins/JnsHouseCredit/v1.1.0/`).
3. In **Modules > Plugin Manager**, run **Upgrade** if offered, otherwise **Install** again. The installer is idempotent: existing tables, settings and data are kept, and only missing pieces are created.
- Pre-release builds used payment module code `jns_house_credit`. This build renames it to `jnshousecredit` (no underscores): the installer migrates the `MODULE_PAYMENT_JNS_HOUSE_CREDIT_*` configuration keys to `MODULE_PAYMENT_JNSHOUSECREDIT_*` and updates the installed-modules list, preserving your values. After upgrading, check **Modules > Payment > Charge to House Account** is still enabled, and if your POS hard-codes its payment-method list, update that entry to the new code. Historical orders keep the old code in their payment record; that is only a label on past orders.
- On a store with a `DB_PREFIX`, unprefixed house-credit tables left by a pre-fix build are adopted (renamed to the prefixed names) automatically, so balances and ledgers carry over.

## Uninstall

In **Modules > Plugin Manager**, select **zenX House Credit** and click **Uninstall**, then delete the `zc_plugins/JnsHouseCredit/` folder if Plugin Manager leaves it behind. Uninstalling removes the admin page registration only. It deliberately keeps all credit data (below), the **On Account** order status, and — until you remove it separately in **Modules > Payment** — the Charge to House Account payment module and its settings. Remove that payment module first if you want charging to stop immediately.

## Purge / data retention

Retained after uninstall: tables `prefix_jns_house_credit_accounts`, `prefix_jns_house_credit_ledger`, `prefix_jns_house_credit_audit` and `prefix_jns_house_credit_settings` (accounts, append-only ledger, audit log, settings); the **On Account** row in `prefix_orders_status` (orders may be sitting on that status); and, unless removed in Modules > Payment, configuration keys `MODULE_PAYMENT_JNSHOUSECREDIT_STATUS`, `MODULE_PAYMENT_JNSHOUSECREDIT_SORT_ORDER` and `MODULE_PAYMENT_JNSHOUSECREDIT_ORDER_STATUS_ID`. Reinstalling picks all of this up again.

To purge completely (only when no customer owes a balance you still need to track): remove the payment module in Modules > Payment, uninstall the plugin, then run:

```sql
DROP TABLE IF EXISTS prefix_jns_house_credit_accounts, prefix_jns_house_credit_ledger, prefix_jns_house_credit_audit, prefix_jns_house_credit_settings;
DELETE FROM prefix_configuration WHERE configuration_key LIKE 'MODULE\_PAYMENT\_JNSHOUSECREDIT\_%' OR configuration_key LIKE 'MODULE\_PAYMENT\_JNS\_HOUSE\_CREDIT\_%';
```

Leave the **On Account** order status in place unless you have first moved every order off it in admin; deleting a status that orders still use leaves those orders with an unknown status. In the SQL below, replace `prefix_` with your store's actual `DB_PREFIX` value from `includes/configure.php` (on many stores it is empty, in which case delete `prefix_` entirely). Take a database backup before running any purge SQL; purging is permanent and cannot be undone by reinstalling.

## External services

No external service is contacted and no data is sent to any third party. The only outbound communication is email through your own store's mail setup (`zen_mail`): when a charge first crosses the near-limit threshold (80% by default, configurable in Tools > House Credit > Settings), the customer is emailed their balance/limit/available, with an optional copy to the store address. Turn that off in Settings if you do not want it. Charging itself is internal bookkeeping — no card gateway is contacted.
