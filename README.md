# zenX House Credit

Per-customer house credit ("on account") for Zen Cart 2.2.x, encapsulated plugin.

- Credit limit set per person by the store owner
- Charge to account at POS, online checkout, and phone/admin orders
- **Hard cutoff at the limit** — checkout declines over-limit charges, so staff never has to be the bad guy
- Payments recorded in admin free credit immediately; pay down anytime
- Balance / limit / available shown at checkout, in admin, and on the customer's House Account page
- Append-only ledger (voids are reversing entries, reason required) and full audit log
- No interest and no late fees by default; both configurable in Settings
- House-account orders are set to a dedicated **On Account** order status automatically (created on install; also selectable in POS/admin status dropdowns)
- Money in integer cents

## Install
Copy `JnsHouseCredit/v1.0.0/` into `zc_plugins/`, install in Admin > Modules > Plugin Manager,
then install the **Charge to House Account** payment module in Admin > Modules > Payment.
The payment module starts **OFF** — turn it on when you are ready to take house-account charges.
Manage accounts in Admin > Tools > House Credit.

## License
Licensed under the **GNU General Public License v2.0**. See [LICENSE](LICENSE).

- Near-limit email: customer is emailed once when a charge crosses 80% of their limit (configurable threshold/on-off/store copy in Settings), re-armed after paydown.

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
