<?php
if (!defined('FILENAME_ZENX_HOUSE_CREDIT')) define('FILENAME_ZENX_HOUSE_CREDIT', 'zenx_house_credit');
// Legacy alias for cross-plugin/template references (dual-read).
if (!defined('FILENAME_JNS_HOUSE_CREDIT')) define('FILENAME_JNS_HOUSE_CREDIT', 'zenx_house_credit');
// Payment module code and MODULE_PAYMENT_JNS_HOUSE_CREDIT_* configuration keys are preserved; zenX-named aliases dual-read them.
foreach (['STATUS','ORDER_STATUS_ID','SORT_ORDER'] as $zenxHcKey) { if (!defined('MODULE_PAYMENT_ZENX_HOUSE_CREDIT_' . $zenxHcKey) && defined('MODULE_PAYMENT_JNS_HOUSE_CREDIT_' . $zenxHcKey)) define('MODULE_PAYMENT_ZENX_HOUSE_CREDIT_' . $zenxHcKey, constant('MODULE_PAYMENT_JNS_HOUSE_CREDIT_' . $zenxHcKey)); }
