<?php
/**
 * @license GNU General Public License v2.0
 */
return [
    'pluginVersion' => 'v1.0.0',
    'pluginName' => 'zenX House Credit',
    'pluginDescription' => 'Per-customer house credit ("on account") with a limit you set per person, hard cutoff at the limit, charge at POS / online checkout / phone-admin, payments that free credit immediately, balance/limit/available shown to staff and customer, append-only ledger and audit log. Pay down anytime; no interest or late fees by default (configurable).',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.0 2026-12-12: initial release; 2026-12-14 vanilla-stock fix (still v1.0.0, never published): integer pluginId, DB_PREFIX/core-table constants with legacy-table adoption where the plugin owns tables, guarded optional dependencies, complete Install/Upgrade/Uninstall/Purge/External-services documentation',
    'github_repo' => 'https://github.com/jimmieJNS/zenx-house-credit',
    'pluginGroups' => [],
];
