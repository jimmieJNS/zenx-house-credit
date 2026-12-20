# zenX House Credit — Instructions

## Set up a customer
Admin > Tools > zenX House Credit > search for the customer (type name, email, phone, or customer ID and click the match), set their credit limit (per person —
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
  Tools > zenX House Credit > Open account > Manual charge.
- **Hard cutoff:** if balance + order total would pass the limit, checkout declines with the
  numbers shown. No override. Pay the balance down or raise the limit first.

## Payments
Tools > zenX House Credit > Open account > Record payment. Credit frees immediately.
Customers may pay down anytime — there is no required statement cycle.

## Interest / late fees
Default: none. Settings tab can store an interest rate and late fee for your records;
v1.0.0 does not auto-charge them.

## Customer view
Signed-in customers can see balance/limit/available and their ledger at
`index.php?main_page=zenx_house_credit`.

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

## Rename note (v1.0.2)

This plugin was renamed from `JnsHouseCredit` to `ZenxHouseCredit` in v1.0.2: folder, classes, constants, functions, admin page key, CSS/JS/session and language names now use the zenX name. Install v1.0.3 from the Plugin Manager (install or upgrade); the installer migrates the legacy plugin registration, version history, admin page/profile access and any stored set_function references. After verifying, delete the old `JnsHouseCredit` folder. The payment module code (`jns_house_credit`), its `MODULE_PAYMENT_JNS_HOUSE_CREDIT_*` configuration keys, tables, accounts and ledger are preserved untouched (zenX-named alias constants dual-read the settings). The account page is `index.php?main_page=zenx_house_credit`; the legacy `jns_house_credit` page still works. Legacy admin page key `toolsJnsHouseCredit` is migrated to `toolsZenxHouseCredit`.
