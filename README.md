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
Copy `ZenxHouseCredit/v1.0.3/` into `zc_plugins/`, install in Admin > Modules > Plugin Manager,
then install the **Charge to House Account** payment module in Admin > Modules > Payment.
The payment module starts **OFF** — turn it on when you are ready to take house-account charges.
Manage accounts in Admin > Tools > zenX House Credit.

## License
Licensed under the **GNU General Public License v2.0**. See [LICENSE](LICENSE).

## Rename note (v1.0.2)

This plugin was renamed from `JnsHouseCredit` to `ZenxHouseCredit` in v1.0.2: folder, classes, constants, functions, admin page key, CSS/JS/session and language names now use the zenX name. Install v1.0.2 from the Plugin Manager (install or upgrade); the installer migrates the legacy plugin registration, version history, admin page/profile access and any stored set_function references. After verifying, delete the old `JnsHouseCredit` folder. The payment module code (`jns_house_credit`), its `MODULE_PAYMENT_JNS_HOUSE_CREDIT_*` configuration keys, tables, accounts and ledger are preserved untouched (zenX-named alias constants dual-read the settings). The account page is `index.php?main_page=zenx_house_credit`; the legacy `jns_house_credit` page still works. Legacy admin page key `toolsJnsHouseCredit` is migrated to `toolsZenxHouseCredit`.
