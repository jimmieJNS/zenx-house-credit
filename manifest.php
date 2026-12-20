<?php
/**
 * @license GNU General Public License v2.0
 */
return [
    'pluginVersion' => 'v1.0.3',
    'pluginName' => 'zenX House Credit',
    'pluginDescription' => 'Per-customer house credit ("on account") with a limit you set per person, hard cutoff at the limit, charge at POS / online checkout / phone-admin, payments that free credit immediately, balance/limit/available shown to staff and customer, append-only ledger and audit log. Pay down anytime; no interest or late fees by default (configurable).',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.3 2026-12-17: final rename sweep - payment selection badge path no longer hardcodes ZenxHouseCredit/v1.0.0 (glob resolves installed version). Payment module code jns_house_credit and MODULE_PAYMENT_JNS_HOUSE_CREDIT_* keys preserved. v1.0.2 2026-12-17: plugin renamed JnsHouseCredit -> ZenxHouseCredit (folder, classes, constants, functions, admin page key, CSS/JS/session/language names); installer migrates the legacy plugin registration, version history, admin page/profile access and stored set_function references, preserving configuration keys, tables, settings and all merchant data. v1.0.2 2026-12-17: database tables renamed to zenx_ prefix (installer migrates legacy table names preserving data; uninstall/purge lists zenx_ tables only). v1.0.0 2026-12-12: initial release',
    'github_repo' => 'https://github.com/jimmieJNS/zenx-house-credit',
    'pluginGroups' => [],
];
