<?php
/**
 * zenX House Credit payment module — charge to the customer's house account.
 * Shows only to logged-in customers with an active account and available credit.
 * Hard cutoff: order total over available credit is declined at confirmation.
 * Works at online checkout, POS (front-end checkout), and phone/admin orders
 * placed through the front end for the customer.
 * @license GNU General Public License v2.0
 */
class jns_house_credit
{
    public $code;
    public $title;
    public $description;
    public $enabled;
    public $sort_order;
    public $order_status;
    protected $_check;
    private $summary = null;

    function __construct()
    {
        global $order;
        $this->code = 'jns_house_credit';
        $this->title = defined('MODULE_PAYMENT_JNS_HOUSE_CREDIT_TEXT_TITLE') ? MODULE_PAYMENT_JNS_HOUSE_CREDIT_TEXT_TITLE : 'Charge to House Account';
        $this->description = defined('MODULE_PAYMENT_JNS_HOUSE_CREDIT_TEXT_DESCRIPTION') ? MODULE_PAYMENT_JNS_HOUSE_CREDIT_TEXT_DESCRIPTION : 'Charge to your house credit account.';
        $this->sort_order = defined('MODULE_PAYMENT_JNS_HOUSE_CREDIT_SORT_ORDER') ? MODULE_PAYMENT_JNS_HOUSE_CREDIT_SORT_ORDER : null;
        $this->enabled = (defined('MODULE_PAYMENT_JNS_HOUSE_CREDIT_STATUS') && MODULE_PAYMENT_JNS_HOUSE_CREDIT_STATUS == 'True');
        if (null === $this->sort_order) return false;
        if (defined('MODULE_PAYMENT_JNS_HOUSE_CREDIT_ORDER_STATUS_ID') && (int)MODULE_PAYMENT_JNS_HOUSE_CREDIT_ORDER_STATUS_ID > 0) {
            $this->order_status = MODULE_PAYMENT_JNS_HOUSE_CREDIT_ORDER_STATUS_ID;
        } elseif ($this->loadManager()) {
            // Auto-set house-account orders to 'On Account' even if the
            // Set Order Status setting was left at the default (0).
            $onAccountId = ZenxHouseCreditManager::orderStatusId();
            if ($onAccountId > 0) $this->order_status = $onAccountId;
        }
        if (is_object($order)) $this->update_status();
    }

    private function loadManager(): bool
    {
        if (!class_exists('ZenxHouseCreditManager')) {
            $f = dirname(__DIR__, 2) . '/classes/ZenxHouseCreditManager.php';
            if (is_file($f)) require_once $f;
        }
        return class_exists('ZenxHouseCreditManager');
    }

    private function customerSummary()
    {
        if ($this->summary !== null) return $this->summary;
        $this->summary = ['account'=>null,'limit'=>0,'balance'=>0,'available'=>0,'active'=>false];
        $cid = (int)($_SESSION['customer_id'] ?? 0);
        if ($cid > 0 && $this->loadManager()) {
            ZenxHouseCreditManager::ensureSchema();
            $this->summary = ZenxHouseCreditManager::summary($cid);
        }
        return $this->summary;
    }

    function update_status()
    {
        global $order;
        if (!$this->enabled) return;
        $s = $this->customerSummary();
        // Only customers with an active house account ever see this method.
        if (!$s['account'] || !$s['active']) { $this->enabled = false; return; }
        if (is_object($order) && isset($order->info['total'])) {
            $totalCents = (int)round(((float)$order->info['total']) * 100);
            if ($totalCents > $s['available']) {
                // Still show it (so staff/customer sees why), confirmation declines.
            }
        }
    }

    function javascript_validation() { return false; }

    function selection()
    {
        $s = $this->customerSummary();
        $detail = 'Balance ' . ZenxHouseCreditManager::money($s['balance'])
            . ' of ' . ZenxHouseCreditManager::money($s['limit'])
            . ' limit &middot; ' . ZenxHouseCreditManager::money($s['available']) . ' available';
        $badgeFiles = defined('DIR_FS_CATALOG') ? glob(DIR_FS_CATALOG . 'zc_plugins/ZenxHouseCredit/*/catalog/includes/templates/default/images/house-credit-badge.svg') : [];
        sort($badgeFiles);
        $badgeRel = $badgeFiles ? substr(end($badgeFiles), strlen(DIR_FS_CATALOG)) : '';
        $badgeImg = $badgeRel !== '' ? '<img src="' . $badgeRel . '" alt="House Credit" style="height:28px;width:auto;vertical-align:middle"> ' : '';
        return [
            'id' => $this->code,
            'module' => $badgeImg . $this->title,
            'fields' => [['title' => $detail, 'field' => '']],
        ];
    }

    function pre_confirmation_check() { return false; }

    function confirmation()
    {
        $s = $this->customerSummary();
        return ['title' => 'Charge to house account &middot; Balance ' . ZenxHouseCreditManager::money($s['balance'])
            . ' / Limit ' . ZenxHouseCreditManager::money($s['limit'])
            . ' / Available ' . ZenxHouseCreditManager::money($s['available'])];
    }

    function process_button() { return false; }

    function before_process()
    {
        global $order, $messageStack;
        $cid = (int)($_SESSION['customer_id'] ?? 0);
        $totalCents = (int)round(((float)($order->info['total'] ?? 0)) * 100);
        if (!$this->loadManager()) return false;
        ZenxHouseCreditManager::ensureSchema();
        [$ok, $reason] = ZenxHouseCreditManager::canCharge($cid, $totalCents);
        if (!$ok) {
            ZenxHouseCreditManager::audit('charge_declined', 'customer', $cid,
                ['amount_cents' => $totalCents, 'reason' => $reason, 'channel' => isset($_SESSION['POStoken']) ? 'pos' : 'online']);
            $msg = 'House account: ' . $reason . ' Please choose another payment method or pay the balance down.';
            // Ajax checkouts (e.g. a POS register) cannot follow a redirect to
            // checkout_payment; answer JSON so the decline is shown in place.
            // No order has been created at this point.
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
                && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['result_success' => false, 'result_content' => $msg]);
                exit;
            }
            $messageStack->add_session('checkout_payment', $msg, 'error');
            zen_redirect(zen_href_link(FILENAME_CHECKOUT_PAYMENT, '', 'SSL'));
        }
        return false;
    }

    function after_process()
    {
        global $order, $insert_id;
        $cid = (int)($_SESSION['customer_id'] ?? 0);
        $totalCents = (int)round(((float)($order->info['total'] ?? 0)) * 100);
        if (!$this->loadManager() || $cid <= 0 || $totalCents <= 0) return false;
        ZenxHouseCreditManager::ensureSchema();
        $channel = isset($_SESSION['POStoken']) ? 'pos' : 'online';
        ZenxHouseCreditManager::charge($cid, $totalCents, $channel, $insert_id ? (int)$insert_id : null,
            'Order #' . (int)$insert_id, $channel === 'pos' ? 'POS' : 'online checkout');
        return false;
    }

    function get_error() { return false; }

    function check()
    {
        global $db;
        if (!isset($this->_check)) {
            $check_query = $db->Execute("select configuration_value from " . TABLE_CONFIGURATION . " where configuration_key = 'MODULE_PAYMENT_JNS_HOUSE_CREDIT_STATUS'");
            $this->_check = $check_query->RecordCount();
        }
        return $this->_check;
    }

    function install()
    {
        global $db, $messageStack;
        if (defined('MODULE_PAYMENT_JNS_HOUSE_CREDIT_STATUS')) {
            $messageStack->add_session('House Credit module already installed.', 'error');
            zen_redirect(zen_href_link(FILENAME_MODULES, 'set=payment&module=jns_house_credit', 'NONSSL'));
            return 'failed';
        }
        $onAccountId = 0;
        if ($this->loadManager()) {
            ZenxHouseCreditManager::ensureSchema();
            $onAccountId = ZenxHouseCreditManager::ensureOrderStatus();
        }
        $db->Execute("insert into " . TABLE_CONFIGURATION . " (configuration_title, configuration_key, configuration_value, configuration_description, configuration_group_id, sort_order, set_function, date_added) values ('Enable House Credit', 'MODULE_PAYMENT_JNS_HOUSE_CREDIT_STATUS', 'False', 'Allow approved customers to charge to their house account? Starts OFF until you turn it on.', '6', '1', 'zen_cfg_select_option(array(\\'True\\', \\'False\\'), ', now())");
        $db->Execute("insert into " . TABLE_CONFIGURATION . " (configuration_title, configuration_key, configuration_value, configuration_description, configuration_group_id, sort_order, date_added) values ('Sort order of display.', 'MODULE_PAYMENT_JNS_HOUSE_CREDIT_SORT_ORDER', '0', 'Sort order of display. Lowest is displayed first.', '6', '0', now())");
        $db->Execute("insert into " . TABLE_CONFIGURATION . " (configuration_title, configuration_key, configuration_value, configuration_description, configuration_group_id, sort_order, set_function, use_function, date_added) values ('Set Order Status', 'MODULE_PAYMENT_JNS_HOUSE_CREDIT_ORDER_STATUS_ID', '" . (int)$onAccountId . "', 'Set the status of orders made with this payment module to this value (defaults to On Account)', '6', '0', 'zen_cfg_pull_down_order_statuses(', 'zen_get_order_status_name', now())");
    }

    function remove()
    {
        global $db;
        $db->Execute("delete from " . TABLE_CONFIGURATION . " where configuration_key in ('" . implode("', '", $this->keys()) . "')");
    }

    function keys()
    {
        return ['MODULE_PAYMENT_JNS_HOUSE_CREDIT_STATUS', 'MODULE_PAYMENT_JNS_HOUSE_CREDIT_ORDER_STATUS_ID', 'MODULE_PAYMENT_JNS_HOUSE_CREDIT_SORT_ORDER'];
    }
}
