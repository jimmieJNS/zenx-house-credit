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
