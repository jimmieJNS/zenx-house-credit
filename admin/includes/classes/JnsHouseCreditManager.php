<?php
/**
 * zenX House Credit — per-customer trade credit ("on account").
 * Money = integer cents. Ledger is append-only; voids are reversing entries.
 * @license GNU General Public License v2.0
 */
class JnsHouseCreditManager
{
    public static function now(): string { return (new DateTime('now'))->format('Y-m-d H:i:s'); }
    public static function cents($v): int { $v = str_replace([',','$',' '], '', trim((string)$v)); if ($v===''||!is_numeric($v)) return 0; return (int)round(((float)$v)*100); }
    public static function money(int $c): string { return ($c<0?'-$':'$') . number_format(abs($c)/100, 2); }
    public static function esc($s): string { global $db; return $db->prepare_input((string)$s); }
    private static function q(string $sql) { global $db; return $db->Execute($sql); }
    private static function rows(string $sql): array { $r=self::q($sql); $o=[]; while(!$r->EOF){$o[]=$r->fields;$r->MoveNext();} return $o; }
    private static function one(string $sql) { $r=self::rows($sql); return $r[0] ?? null; }


    /** On a DB_PREFIX store, adopt an unprefixed table left by a pre-fix build. */
    private static function adoptLegacyTables(array $names): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? DB_PREFIX : '';
        if ($prefix === '') return;
        foreach ($names as $name) {
            $like = str_replace('_', '\\_', $name);
            $prefixed = $db->Execute("SHOW TABLES LIKE '" . str_replace('_', '\\_', $prefix . $name) . "'");
            if (!$prefixed->EOF) continue;
            $legacy = $db->Execute("SHOW TABLES LIKE '" . $like . "'");
            if (!$legacy->EOF) {
                $db->Execute("RENAME TABLE `" . $name . "` TO `" . $prefix . $name . "`");
            }
        }
    }

    public static function ensureSchema(): void
    {
        self::adoptLegacyTables(['jns_house_credit_accounts','jns_house_credit_ledger','jns_house_credit_audit','jns_house_credit_settings']);
        $t = [
        "CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "jns_house_credit_accounts (account_id INT AUTO_INCREMENT PRIMARY KEY, customers_id INT NOT NULL, credit_limit_cents BIGINT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'active', terms_days INT NOT NULL DEFAULT 30, notes TEXT, date_added DATETIME NULL, last_modified DATETIME NULL, UNIQUE KEY uq_customer (customers_id), KEY idx_status (status)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "jns_house_credit_ledger (entry_id INT AUTO_INCREMENT PRIMARY KEY, account_id INT NOT NULL, customers_id INT NOT NULL, entry_type VARCHAR(20) NOT NULL, amount_cents BIGINT NOT NULL, order_id INT NULL, channel VARCHAR(20) NOT NULL DEFAULT 'admin', memo VARCHAR(255) DEFAULT '', void_of INT NULL, created_by VARCHAR(100) DEFAULT '', date_added DATETIME NULL, KEY idx_account (account_id), KEY idx_customer (customers_id), KEY idx_order (order_id)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "jns_house_credit_audit (audit_id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL DEFAULT 0, admin_name VARCHAR(100) DEFAULT '', action VARCHAR(50) NOT NULL, entity_type VARCHAR(50) DEFAULT '', entity_id INT NOT NULL DEFAULT 0, detail TEXT, created_at DATETIME NULL, KEY idx_created (created_at)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "jns_house_credit_settings (setting_key VARCHAR(120) PRIMARY KEY, setting_value TEXT) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4",
        ];
        foreach ($t as $sql) self::q($sql);
        $seeds = [
            'interest_rate_bp' => '0',          // 0 = no interest (default)
            'late_fee_cents' => '0',            // 0 = no late fee (default)
            'statement_cycle_days' => '30',     // informational; pay down anytime
            'pay_down_anytime' => '1',
            'allowed_profiles' => '1',
            'near_limit_email_enabled' => '1',       // email customer when a charge crosses the threshold
            'near_limit_threshold_percent' => '80',  // % of limit that counts as near the limit
            'near_limit_email_store_copy' => '0',    // 1 = also copy the store email address
        ];
        foreach ($seeds as $k=>$v) self::q("INSERT IGNORE INTO " . DB_PREFIX . "jns_house_credit_settings (setting_key, setting_value) VALUES ('".self::esc($k)."','".self::esc($v)."')");
    }

    /** Order status name for house-account orders. */
    public const ORDER_STATUS_NAME = 'On Account';

    /** Existing 'On Account' orders_status_id, or 0 if not created yet (read-only). */
    public static function orderStatusId(): int
    {
        $r = self::one("SELECT orders_status_id FROM " . TABLE_ORDERS_STATUS . " WHERE orders_status_name='" . self::esc(self::ORDER_STATUS_NAME) . "' ORDER BY language_id LIMIT 1");
        return $r ? (int)$r['orders_status_id'] : 0;
    }

    /**
     * Create the 'On Account' order status if missing (one row per language,
     * same id) and return its id. Idempotent: an existing status is reused,
     * never duplicated. Because POS/admin status dropdowns read the
     * orders_status table, the new status appears there automatically.
     */
    public static function ensureOrderStatus(): int
    {
        $id = self::orderStatusId();
        if ($id > 0) return $id;
        $r = self::one("SELECT COALESCE(MAX(orders_status_id),0) AS max_id FROM " . TABLE_ORDERS_STATUS);
        $id = (int)($r['max_id'] ?? 0) + 1;
        $langs = self::rows("SELECT languages_id FROM " . TABLE_LANGUAGES . " ORDER BY languages_id");
        if (!$langs) $langs = [['languages_id' => 1]];
        // orders_status_color_code is not present on every Zen Cart build.
        $hasColor = (bool)self::one("SHOW COLUMNS FROM " . TABLE_ORDERS_STATUS . " LIKE 'orders_status_color_code'");
        foreach ($langs as $lang) {
            if ($hasColor) {
                self::q("INSERT IGNORE INTO " . TABLE_ORDERS_STATUS . " (orders_status_id, language_id, orders_status_name, orders_status_color_code, sort_order) VALUES ($id, " . (int)$lang['languages_id'] . ", '" . self::esc(self::ORDER_STATUS_NAME) . "', NULL, 0)");
            } else {
                self::q("INSERT IGNORE INTO " . TABLE_ORDERS_STATUS . " (orders_status_id, language_id, orders_status_name, sort_order) VALUES ($id, " . (int)$lang['languages_id'] . ", '" . self::esc(self::ORDER_STATUS_NAME) . "', 0)");
            }
        }
        return self::orderStatusId();
    }

    public static function setting(string $k, string $default=''): string
    {
        $r = self::one("SELECT setting_value FROM " . DB_PREFIX . "jns_house_credit_settings WHERE setting_key='".self::esc($k)."'");
        return $r ? (string)$r['setting_value'] : $default;
    }
    public static function setSetting(string $k, string $v): void
    {
        self::q("INSERT INTO " . DB_PREFIX . "jns_house_credit_settings (setting_key, setting_value) VALUES ('".self::esc($k)."','".self::esc($v)."') ON DUPLICATE KEY UPDATE setting_value='".self::esc($v)."'");
    }

    public static function audit(string $action, string $entityType='', int $entityId=0, $detail=null): void
    {
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        $adminName = (string)($_SESSION['admin_name'] ?? '');
        $d = is_array($detail) ? json_encode($detail) : (string)($detail ?? '');
        self::q("INSERT INTO " . DB_PREFIX . "jns_house_credit_audit (admin_id, admin_name, action, entity_type, entity_id, detail, created_at) VALUES ($adminId, '".self::esc($adminName)."', '".self::esc($action)."', '".self::esc($entityType)."', $entityId, '".self::esc($d)."', '".self::now()."')");
    }

    public static function accountForCustomer(int $customersId)
    {
        if ($customersId <= 0) return null;
        return self::one("SELECT * FROM " . DB_PREFIX . "jns_house_credit_accounts WHERE customers_id=$customersId");
    }

    /** Balance owed in cents (charges +, payments -). */
    public static function balanceCents(int $accountId): int
    {
        $r = self::one("SELECT COALESCE(SUM(amount_cents),0) AS bal FROM " . DB_PREFIX . "jns_house_credit_ledger WHERE account_id=$accountId");
        return (int)($r['bal'] ?? 0);
    }

    /** ['account'=>row|null,'limit'=>cents,'balance'=>cents,'available'=>cents,'active'=>bool] */
    public static function summary(int $customersId): array
    {
        $acct = self::accountForCustomer($customersId);
        if (!$acct) return ['account'=>null,'limit'=>0,'balance'=>0,'available'=>0,'active'=>false];
        $limit = (int)$acct['credit_limit_cents'];
        $bal = self::balanceCents((int)$acct['account_id']);
        return ['account'=>$acct,'limit'=>$limit,'balance'=>$bal,'available'=>max(0,$limit-$bal),'active'=>($acct['status']==='active')];
    }

    /** Hard cutoff check. Returns [bool ok, string reason]. */
    public static function canCharge(int $customersId, int $amountCents): array
    {
        if ($amountCents <= 0) return [false, 'Amount must be more than $0.00.'];
        $s = self::summary($customersId);
        if (!$s['account']) return [false, 'No house credit account for this customer.'];
        if (!$s['active']) return [false, 'House credit account is frozen.'];
        if ($s['balance'] + $amountCents > $s['limit']) {
            return [false, 'Over credit limit: balance '.self::money($s['balance']).' + '.self::money($amountCents).' exceeds limit '.self::money($s['limit']).' (available '.self::money($s['available']).').'];
        }
        return [true, ''];
    }

    /**
     * Post a charge. Enforces hard cutoff. Idempotent per order_id.
     * Returns [entry_id, error]. channel: pos|online|phone|admin
     */
    public static function charge(int $customersId, int $amountCents, string $channel='admin', ?int $orderId=null, string $memo='', string $createdBy=''): array
    {
        if ($orderId) {
            $existing = self::one("SELECT entry_id FROM " . DB_PREFIX . "jns_house_credit_ledger WHERE order_id=$orderId AND entry_type='charge'");
            if ($existing) return [(int)$existing['entry_id'], ''];
        }
        [$ok, $reason] = self::canCharge($customersId, $amountCents);
        if (!$ok) { self::audit('charge_declined','customer',$customersId,['amount_cents'=>$amountCents,'channel'=>$channel,'order_id'=>$orderId,'reason'=>$reason]); return [0, $reason]; }
        $acct = self::accountForCustomer($customersId);
        $accountId = (int)$acct['account_id'];
        $balanceBefore = self::balanceCents($accountId);
        self::q("INSERT INTO " . DB_PREFIX . "jns_house_credit_ledger (account_id, customers_id, entry_type, amount_cents, order_id, channel, memo, created_by, date_added) VALUES ($accountId, $customersId, 'charge', $amountCents, ".($orderId?(int)$orderId:'NULL').", '".self::esc($channel)."', '".self::esc($memo)."', '".self::esc($createdBy)."', '".self::now()."')");
        global $db; $id = (int)$db->insert_ID();
        self::audit('charge','ledger',$id,['customers_id'=>$customersId,'amount_cents'=>$amountCents,'channel'=>$channel,'order_id'=>$orderId]);
        // Near-limit reminder: fires once when this charge crosses the
        // threshold (default 80% of limit). Because it compares the balance
        // before vs after, it naturally re-arms after a payment, void, or
        // limit increase brings the balance back below the threshold, and
        // duplicate-order charges return early above so they never re-send.
        // A mail problem must never fail or reverse the charge.
        try {
            self::maybeSendNearLimitEmail($customersId, (int)$acct['credit_limit_cents'], $balanceBefore, $balanceBefore + $amountCents, $channel, $orderId);
        } catch (\Throwable $e) {
            try { self::audit('near_limit_email_failed','customer',$customersId,['reason'=>substr($e->getMessage(),0,200)]); } catch (\Throwable $ignored) {}
        }
        return [$id, ''];
    }

    /**
     * Email the customer once when a charge crosses the near-limit
     * threshold (default 80% of their limit). Settings:
     * near_limit_email_enabled (1/0), near_limit_threshold_percent,
     * near_limit_email_store_copy (1/0). Result is audit-logged as
     * near_limit_email_sent / near_limit_email_failed.
     */
    private static function maybeSendNearLimitEmail(int $customersId, int $limitCents, int $balanceBefore, int $balanceAfter, string $channel, ?int $orderId): void
    {
        if (self::setting('near_limit_email_enabled', '1') === '0') return;
        if ($limitCents <= 0) return;
        $thresholdPct = (int)self::setting('near_limit_threshold_percent', '80');
        if ($thresholdPct < 1) $thresholdPct = 80;
        if ($thresholdPct > 100) $thresholdPct = 100;
        $thresholdCents = (int)ceil($limitCents * $thresholdPct / 100);
        if ($balanceBefore >= $thresholdCents || $balanceAfter < $thresholdCents) return;

        $detail = ['customers_id'=>$customersId,'balance_cents'=>$balanceAfter,'limit_cents'=>$limitCents,
                   'available_cents'=>max(0,$limitCents-$balanceAfter),'threshold_percent'=>$thresholdPct,
                   'channel'=>$channel,'order_id'=>$orderId];
        $cust = self::one("SELECT customers_firstname, customers_lastname, customers_email_address FROM " . TABLE_CUSTOMERS . " WHERE customers_id=$customersId");
        $email = trim((string)($cust['customers_email_address'] ?? ''));
        $name = $cust ? trim($cust['customers_firstname'] . ' ' . $cust['customers_lastname']) : '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::audit('near_limit_email_failed','customer',$customersId,$detail + ['reason'=>'no_valid_customer_email']);
            return;
        }
        $storeName = defined('STORE_NAME') && STORE_NAME !== '' ? STORE_NAME : 'House Credit';
        $from = defined('EMAIL_FROM') ? trim((string)EMAIL_FROM) : '';
        if ($from === '' || !function_exists('zen_mail')) {
            self::audit('near_limit_email_failed','customer',$customersId,$detail + ['reason'=>'store_email_not_configured']);
            return;
        }
        $first = trim((string)($cust['customers_firstname'] ?? ''));
        $subject = "House Credit: you're near your credit limit";
        $lines = [
            'Hello' . ($first !== '' ? ' ' . $first : '') . ',',
            '',
            'A quick heads-up on your House Credit account at ' . $storeName . ': you are getting close to your credit limit.',
            '',
            'Balance owed: ' . self::money($balanceAfter),
            'Credit limit: ' . self::money($limitCents),
            'Still available: ' . self::money(max(0, $limitCents - $balanceAfter)),
            '',
            'Once the balance reaches the limit, new House Credit charges will be declined until a payment brings the balance down. You can pay down your balance anytime — just contact us and we will apply the payment right away.',
            '',
            'Thank you,',
            $storeName,
        ];
        $text = implode("\n", $lines) . "\n";
        $html = ['EMAIL_MESSAGE_HTML' => '<p>' . implode('</p><p>', array_map(function ($l) {
            return $l === '' ? '' : htmlspecialchars($l, ENT_QUOTES, 'UTF-8');
        }, array_filter($lines, function ($l) { return $l !== ''; }))) . '</p>'];
        $sent = zen_mail($name, $email, $subject, $text, $storeName, $from, $html, 'house_credit_near_limit');
        self::audit($sent ? 'near_limit_email_sent' : 'near_limit_email_failed','customer',$customersId,
            $sent ? $detail : $detail + ['reason'=>'zen_mail_returned_false']);
        if ($sent && self::setting('near_limit_email_store_copy', '0') === '1' && strcasecmp($from, $email) !== 0) {
            zen_mail($storeName, $from, '[Copy] ' . $subject, $text, $storeName, $from, $html, 'house_credit_near_limit_copy');
        }
    }

    /** Record a payment (frees credit immediately). Returns [entry_id, error]. */
    public static function payment(int $customersId, int $amountCents, string $channel='admin', string $memo='', string $createdBy=''): array
    {
        if ($amountCents <= 0) return [0, 'Amount must be more than $0.00.'];
        $acct = self::accountForCustomer($customersId);
        if (!$acct) return [0, 'No house credit account for this customer.'];
        $accountId = (int)$acct['account_id'];
        self::q("INSERT INTO " . DB_PREFIX . "jns_house_credit_ledger (account_id, customers_id, entry_type, amount_cents, channel, memo, created_by, date_added) VALUES ($accountId, $customersId, 'payment', ".(-$amountCents).", '".self::esc($channel)."', '".self::esc($memo)."', '".self::esc($createdBy)."', '".self::now()."')");
        global $db; $id = (int)$db->insert_ID();
        self::audit('payment','ledger',$id,['customers_id'=>$customersId,'amount_cents'=>$amountCents,'channel'=>$channel]);
        return [$id, ''];
    }

    /** Void an entry with a reversing entry. Reason required. */
    public static function voidEntry(int $entryId, string $reason, string $createdBy=''): array
    {
        if (trim($reason)==='') return [0,'A reason is required to void.'];
        $e = self::one("SELECT * FROM " . DB_PREFIX . "jns_house_credit_ledger WHERE entry_id=$entryId");
        if (!$e) return [0,'Entry not found.'];
        if ($e['entry_type']==='void') return [0,'Cannot void a void entry.'];
        $already = self::one("SELECT entry_id FROM " . DB_PREFIX . "jns_house_credit_ledger WHERE void_of=$entryId");
        if ($already) return [0,'Entry already voided.'];
        $rev = -(int)$e['amount_cents'];
        self::q("INSERT INTO " . DB_PREFIX . "jns_house_credit_ledger (account_id, customers_id, entry_type, amount_cents, order_id, channel, memo, void_of, created_by, date_added) VALUES (".(int)$e['account_id'].", ".(int)$e['customers_id'].", 'void', $rev, ".($e['order_id']?(int)$e['order_id']:'NULL').", 'admin', '".self::esc('Void: '.$reason)."', $entryId, '".self::esc($createdBy)."', '".self::now()."')");
        global $db; $id = (int)$db->insert_ID();
        self::audit('void','ledger',$id,['void_of'=>$entryId,'reason'=>$reason]);
        return [$id,''];
    }

    public static function upsertAccount(int $customersId, int $limitCents, string $status='active', int $termsDays=30, string $notes=''): array
    {
        if ($customersId<=0) return [0,'Pick a customer.'];
        if ($limitCents<0) return [0,'Limit cannot be negative.'];
        $status = in_array($status,['active','frozen'],true) ? $status : 'active';
        $existing = self::accountForCustomer($customersId);
        if ($existing) {
            self::q("UPDATE " . DB_PREFIX . "jns_house_credit_accounts SET credit_limit_cents=$limitCents, status='$status', terms_days=$termsDays, notes='".self::esc($notes)."', last_modified='".self::now()."' WHERE account_id=".(int)$existing['account_id']);
            self::audit('account_update','account',(int)$existing['account_id'],['customers_id'=>$customersId,'limit_cents'=>$limitCents,'status'=>$status]);
            return [(int)$existing['account_id'],''];
        }
        self::q("INSERT INTO " . DB_PREFIX . "jns_house_credit_accounts (customers_id, credit_limit_cents, status, terms_days, notes, date_added, last_modified) VALUES ($customersId, $limitCents, '$status', $termsDays, '".self::esc($notes)."', '".self::now()."', '".self::now()."')");
        global $db; $id=(int)$db->insert_ID();
        self::audit('account_create','account',$id,['customers_id'=>$customersId,'limit_cents'=>$limitCents,'status'=>$status]);
        return [$id,''];
    }

    public static function accountsWithBalances(): array
    {
        return self::rows("SELECT a.*, c.customers_firstname, c.customers_lastname, c.customers_email_address, COALESCE((SELECT SUM(l.amount_cents) FROM " . DB_PREFIX . "jns_house_credit_ledger l WHERE l.account_id=a.account_id),0) AS balance_cents FROM " . DB_PREFIX . "jns_house_credit_accounts a LEFT JOIN " . TABLE_CUSTOMERS . " c ON c.customers_id=a.customers_id ORDER BY c.customers_lastname, c.customers_firstname");
    }

    public static function ledger(int $accountId, int $limit=200): array
    {
        return self::rows("SELECT * FROM " . DB_PREFIX . "jns_house_credit_ledger WHERE account_id=$accountId ORDER BY entry_id DESC LIMIT ".max(1,$limit));
    }

    public static function auditRows(int $limit=200): array
    {
        return self::rows("SELECT * FROM " . DB_PREFIX . "jns_house_credit_audit ORDER BY audit_id DESC LIMIT ".max(1,$limit));
    }

    public static function customerName(int $customersId): string
    {
        $r = self::one("SELECT customers_firstname, customers_lastname FROM " . TABLE_CUSTOMERS . " WHERE customers_id=$customersId");
        return $r ? trim($r['customers_firstname'].' '.$r['customers_lastname']) : ('Customer #'.$customersId);
    }
}
