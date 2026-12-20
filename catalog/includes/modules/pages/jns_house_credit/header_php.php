<?php
/** House Credit account page — balance/limit/available + ledger for the signed-in customer. */
if (!isset($_SESSION['customer_id']) || (int)$_SESSION['customer_id'] <= 0) {
    $_SESSION['navigation']->set_snapshot();
    zen_redirect(zen_href_link(FILENAME_LOGIN, '', 'SSL'));
}
require_once dirname(__DIR__, 3) . '/classes/ZenxHouseCreditManager.php';
ZenxHouseCreditManager::ensureSchema();
$hc_summary = ZenxHouseCreditManager::summary((int)$_SESSION['customer_id']);
$hc_ledger = $hc_summary['account'] ? ZenxHouseCreditManager::ledger((int)$hc_summary['account']['account_id'], 100) : [];
$breadcrumb->add('House Credit');
