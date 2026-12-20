<?php
/** zenX House Credit — admin. Per-customer limit, hard cutoff, ledger, audit. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/admin/includes/classes/ZenxHouseCreditManager.php';
ZenxHouseCreditManager::ensureSchema();

// Customer search (typeahead): name / email / phone / customer ID.
if (($_GET['action'] ?? '') === 'customer_search') {
    $q = trim((string)($_GET['q'] ?? ''));
    header('Content-Type: application/json; charset=utf-8');
    if (strlen($q) < 2) { echo '[]'; exit; }
    $like = '%' . str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $q) . '%';
    $likeEsc = str_replace("'", "''", $like);
    $idCond = ctype_digit($q) ? " OR customers_id = " . (int)$q : '';
    $sql = "SELECT customers_id, customers_firstname, customers_lastname, customers_email_address, customers_telephone
            FROM customers
            WHERE customers_firstname LIKE '$likeEsc' ESCAPE '\\\\'
               OR customers_lastname LIKE '$likeEsc' ESCAPE '\\\\'
               OR CONCAT(customers_firstname, ' ', customers_lastname) LIKE '$likeEsc' ESCAPE '\\\\'
               OR CONCAT(customers_lastname, ' ', customers_firstname) LIKE '$likeEsc' ESCAPE '\\\\'
               OR customers_email_address LIKE '$likeEsc' ESCAPE '\\\\'
               OR customers_telephone LIKE '$likeEsc' ESCAPE '\\\\'
               $idCond
            ORDER BY customers_lastname, customers_firstname LIMIT 20";
    $res = $db->Execute($sql);
    $out = [];
    while (!$res->EOF) {
        $out[] = [
            'id' => (int)$res->fields['customers_id'],
            'name' => trim($res->fields['customers_firstname'] . ' ' . $res->fields['customers_lastname']),
            'email' => (string)$res->fields['customers_email_address'],
            'phone' => (string)($res->fields['customers_telephone'] ?? ''),
        ];
        $res->MoveNext();
    }
    echo json_encode($out);
    exit;
}

function hc_e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function hc_token(){ global $messageStack;
    if (!isset($_POST['securityToken']) || !hash_equals((string)($_SESSION['securityToken']??''),(string)$_POST['securityToken'])) {
        $messageStack->add_session('Security token mismatch. Please try again.','error');
        zen_redirect(zen_href_link(FILENAME_ZENX_HOUSE_CREDIT));
    } }
function hc_url($view,$extra=''){ return zen_href_link(FILENAME_ZENX_HOUSE_CREDIT,'view='.$view.($extra?'&'.$extra:'')); }
$view = (string)($_GET['view'] ?? 'accounts');
$tokenField = zen_draw_hidden_field('securityToken', $_SESSION['securityToken'] ?? '');
$adminName = (string)($_SESSION['admin_name'] ?? 'admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    hc_token();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'save_account') {
        [$id,$err] = ZenxHouseCreditManager::upsertAccount((int)($_POST['customers_id']??0),
            ZenxHouseCreditManager::cents($_POST['credit_limit']??'0'),
            (string)($_POST['status']??'active'), (int)($_POST['terms_days']??30), (string)($_POST['notes']??''));
        $messageStack->add_session($err ?: 'House credit account saved.', $err ? 'error' : 'success');
        zen_redirect(hc_url('accounts'));
    }
    if ($action === 'record_payment' || $action === 'manual_charge') {
        $cid = (int)($_POST['customers_id']??0);
        $amt = ZenxHouseCreditManager::cents($_POST['amount']??'0');
        $channel = in_array($_POST['channel']??'', ['pos','online','phone','admin'], true) ? $_POST['channel'] : 'admin';
        $memo = (string)($_POST['memo']??'');
        if ($action === 'record_payment') {
            [$id,$err] = ZenxHouseCreditManager::payment($cid,$amt,$channel,$memo,$adminName);
            $msg = $err ?: 'Payment recorded — credit freed.';
        } else {
            [$id,$err] = ZenxHouseCreditManager::charge($cid,$amt,$channel,null,$memo,$adminName);
            $msg = $err ?: 'Charge recorded.';
        }
        $messageStack->add_session($msg, $err ? 'error' : 'success');
        zen_redirect(hc_url('account','customers_id='.$cid));
    }
    if ($action === 'void_entry') {
        [$id,$err] = ZenxHouseCreditManager::voidEntry((int)($_POST['entry_id']??0),(string)($_POST['reason']??''),$adminName);
        $messageStack->add_session($err ?: 'Entry voided.', $err ? 'error' : 'success');
        zen_redirect(hc_url('account','customers_id='.(int)($_POST['customers_id']??0)));
    }
    if ($action === 'save_settings') {
        ZenxHouseCreditManager::setSetting('interest_rate_bp',(string)max(0,(int)round(((float)($_POST['interest_rate']??0))*100)));
        ZenxHouseCreditManager::setSetting('late_fee_cents',(string)ZenxHouseCreditManager::cents($_POST['late_fee']??'0'));
        ZenxHouseCreditManager::setSetting('statement_cycle_days',(string)max(1,(int)($_POST['statement_cycle_days']??30)));
        ZenxHouseCreditManager::setSetting('near_limit_email_enabled', !empty($_POST['near_limit_email_enabled']) ? '1' : '0');
        ZenxHouseCreditManager::setSetting('near_limit_threshold_percent',(string)max(1,min(100,(int)($_POST['near_limit_threshold_percent']??80))));
        ZenxHouseCreditManager::setSetting('near_limit_email_store_copy', !empty($_POST['near_limit_email_store_copy']) ? '1' : '0');
        ZenxHouseCreditManager::audit('settings_update','settings',0,['interest_rate_bp'=>ZenxHouseCreditManager::setting('interest_rate_bp'),'late_fee_cents'=>ZenxHouseCreditManager::setting('late_fee_cents'),'near_limit_email_enabled'=>ZenxHouseCreditManager::setting('near_limit_email_enabled'),'near_limit_threshold_percent'=>ZenxHouseCreditManager::setting('near_limit_threshold_percent')]);
        $messageStack->add_session('Settings saved.','success');
        zen_redirect(hc_url('settings'));
    }
}

$accounts = ZenxHouseCreditManager::accountsWithBalances();
$totalOwed = 0; foreach ($accounts as $a) $totalOwed += (int)$a['balance_cents'];
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>.hc-wrap{padding:16px;max-width:1150px}.hc-wrap label{margin:0 12px 10px 0}.hc-wrap input,.hc-wrap select{padding:6px 8px;border:1px solid #ccc;border-radius:6px}.hc-wrap table{width:100%}.hc-cust-search{display:inline-block;vertical-align:top}.hc-cust-results{display:block;clear:both;min-width:340px;max-width:480px;background:#fff;color:#222;border:1px solid #999;border-radius:6px;box-shadow:0 4px 14px rgba(0,0,0,.18);margin:4px 0 8px;padding:0;list-style:none}.hc-cust-results li{padding:8px 10px;cursor:pointer;color:#222;background:#fff}.hc-cust-results li:hover,.hc-cust-results li.hc-active{background:#eef4fb}.hc-cust-results small{color:#666;display:block}.hc-cust-selected{color:#2e7d32;font-weight:bold;margin-left:6px}</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid hc-wrap">
<h1>zenX House Credit</h1>
<?php echo $messageStack->output(); ?>
<p>
<a class="btn btn-default" href="<?php echo hc_url('accounts'); ?>">Accounts</a>
<a class="btn btn-default" href="<?php echo hc_url('settings'); ?>">Settings</a>
<a class="btn btn-default" href="<?php echo hc_url('audit'); ?>">Audit Log</a>
</p>
<p>Total owed across all house accounts: <strong><?php echo ZenxHouseCreditManager::money($totalOwed); ?></strong>
&middot; Pay down anytime &middot; Interest <?php echo number_format(((int)ZenxHouseCreditManager::setting('interest_rate_bp','0'))/100,2); ?>%
&middot; Late fee <?php echo ZenxHouseCreditManager::money((int)ZenxHouseCreditManager::setting('late_fee_cents','0')); ?></p>

<?php if ($view === 'accounts') { ?>
<h2>Accounts</h2>
<table class="table table-striped">
<tr><th>Customer</th><th>Status</th><th>Limit</th><th>Balance owed</th><th>Available</th><th>Terms</th><th></th></tr>
<?php foreach ($accounts as $a) { $avail = max(0,(int)$a['credit_limit_cents']-(int)$a['balance_cents']); ?>
<tr<?php echo ((int)$a['balance_cents'] >= (int)$a['credit_limit_cents'] && (int)$a['credit_limit_cents']>0) ? ' class="danger"' : ''; ?>>
<td><?php echo hc_e(trim($a['customers_firstname'].' '.$a['customers_lastname'])); ?><br><small><?php echo hc_e($a['customers_email_address']); ?> (#<?php echo (int)$a['customers_id']; ?>)</small></td>
<td><?php echo hc_e(ucfirst($a['status'])); ?></td>
<td><?php echo ZenxHouseCreditManager::money((int)$a['credit_limit_cents']); ?></td>
<td><?php echo ZenxHouseCreditManager::money((int)$a['balance_cents']); ?></td>
<td><?php echo ZenxHouseCreditManager::money($avail); ?></td>
<td>Net <?php echo (int)$a['terms_days']; ?></td>
<td><a href="<?php echo hc_url('account','customers_id='.(int)$a['customers_id']); ?>">Open</a></td>
</tr>
<?php } ?>
<?php if (!$accounts) { ?><tr><td colspan="7">No house credit accounts yet. Add the first one below.</td></tr><?php } ?>
</table>

<h2>Add / update account</h2>
<?php echo zen_draw_form('hc_account', FILENAME_ZENX_HOUSE_CREDIT, '', 'post'); echo $tokenField; echo zen_draw_hidden_field('action','save_account'); ?>
<p><span class="hc-cust-search"><label>Customer search
<input type="text" id="hc_customer_search" placeholder="Type name, email, phone, or ID…" autocomplete="off" style="min-width:300px"></label>
<input type="hidden" name="customers_id" id="hc_customers_id" value="">
<span id="hc_customer_selected" class="hc-cust-selected"></span>
<ul id="hc_customer_results" class="hc-cust-results" style="display:none"></ul></span>
<label>Credit limit $ <input type="text" name="credit_limit" value="500.00" required></label>
<label>Status <select name="status"><option value="active">Active</option><option value="frozen">Frozen</option></select></label>
<label>Terms days <input type="number" name="terms_days" value="30" min="0"></label>
<label>Notes <input type="text" name="notes" value=""></label>
<button type="submit" class="btn btn-primary">Save account</button></p>
</form>
<p><small>The limit is per person, set by you. When balance + new charge would pass the limit, checkout declines — POS, online, and phone/admin alike.</small></p>

<?php } elseif ($view === 'account') {
    $cid = (int)($_GET['customers_id'] ?? 0);
    $s = ZenxHouseCreditManager::summary($cid);
    if (!$s['account']) { echo '<p>No house credit account for this customer.</p>'; }
    else {
        $ledger = ZenxHouseCreditManager::ledger((int)$s['account']['account_id']);
?>
<h2><?php echo hc_e(ZenxHouseCreditManager::customerName($cid)); ?> (#<?php echo $cid; ?>)</h2>
<p><strong>Balance owed:</strong> <?php echo ZenxHouseCreditManager::money($s['balance']); ?>
&middot; <strong>Limit:</strong> <?php echo ZenxHouseCreditManager::money($s['limit']); ?>
&middot; <strong>Available:</strong> <?php echo ZenxHouseCreditManager::money($s['available']); ?>
&middot; <strong>Status:</strong> <?php echo hc_e(ucfirst($s['account']['status'])); ?></p>

<h3>Record payment (frees credit)</h3>
<?php echo zen_draw_form('hc_pay', FILENAME_ZENX_HOUSE_CREDIT, '', 'post'); echo $tokenField; echo zen_draw_hidden_field('action','record_payment'); echo zen_draw_hidden_field('customers_id',$cid); ?>
<p><label>Amount $ <input type="text" name="amount" required></label>
<label>Channel <select name="channel"><option value="admin">In store / admin</option><option value="phone">Phone</option><option value="pos">POS</option></select></label>
<label>Memo <input type="text" name="memo" placeholder="Cash / check # / card"></label>
<button type="submit" class="btn btn-primary">Record payment</button></p></form>

<h3>Manual charge (phone / admin)</h3>
<?php echo zen_draw_form('hc_charge', FILENAME_ZENX_HOUSE_CREDIT, '', 'post'); echo $tokenField; echo zen_draw_hidden_field('action','manual_charge'); echo zen_draw_hidden_field('customers_id',$cid); ?>
<p><label>Amount $ <input type="text" name="amount" required></label>
<label>Channel <select name="channel"><option value="phone">Phone</option><option value="admin">Admin</option><option value="pos">POS</option></select></label>
<label>Memo <input type="text" name="memo"></label>
<button type="submit" class="btn btn-warning">Charge account</button></p></form>
<p><small>Hard cutoff applies: a charge past the limit is declined.</small></p>

<h3>Change limit / status</h3>
<?php echo zen_draw_form('hc_limit', FILENAME_ZENX_HOUSE_CREDIT, '', 'post'); echo $tokenField; echo zen_draw_hidden_field('action','save_account'); echo zen_draw_hidden_field('customers_id',$cid); ?>
<p><label>Credit limit $ <input type="text" name="credit_limit" value="<?php echo number_format($s['limit']/100,2,'.',''); ?>"></label>
<label>Status <select name="status"><option value="active"<?php echo $s['active']?' selected':''; ?>>Active</option><option value="frozen"<?php echo !$s['active']?' selected':''; ?>>Frozen</option></select></label>
<label>Terms days <input type="number" name="terms_days" value="<?php echo (int)$s['account']['terms_days']; ?>"></label>
<label>Notes <input type="text" name="notes" value="<?php echo hc_e($s['account']['notes']); ?>"></label>
<button type="submit" class="btn btn-default">Save</button></p></form>

<h3>Ledger</h3>
<table class="table table-striped">
<tr><th>Date</th><th>Type</th><th>Channel</th><th>Order</th><th>Memo</th><th>By</th><th>Amount</th><th></th></tr>
<?php foreach ($ledger as $e) { ?>
<tr>
<td><?php echo hc_e($e['date_added']); ?></td>
<td><?php echo hc_e(ucfirst($e['entry_type'])); ?></td>
<td><?php echo hc_e($e['channel']); ?></td>
<td><?php echo $e['order_id'] ? '#'.(int)$e['order_id'] : ''; ?></td>
<td><?php echo hc_e($e['memo']); ?></td>
<td><?php echo hc_e($e['created_by']); ?></td>
<td><?php echo ZenxHouseCreditManager::money((int)$e['amount_cents']); ?></td>
<td><?php if ($e['entry_type']!=='void') { ?>
<?php echo zen_draw_form('hc_void_'.$e['entry_id'], FILENAME_ZENX_HOUSE_CREDIT, '', 'post'); echo $tokenField; echo zen_draw_hidden_field('action','void_entry'); echo zen_draw_hidden_field('entry_id',(int)$e['entry_id']); echo zen_draw_hidden_field('customers_id',$cid); ?>
<input type="text" name="reason" placeholder="Void reason" required> <button type="submit" class="btn btn-xs btn-danger">Void</button></form>
<?php } ?></td>
</tr>
<?php } ?>
</table>
<?php } ?>

<?php } elseif ($view === 'settings') { ?>
<h2>Settings</h2>
<?php echo zen_draw_form('hc_settings', FILENAME_ZENX_HOUSE_CREDIT, '', 'post'); echo $tokenField; echo zen_draw_hidden_field('action','save_settings'); ?>
<p><label>Interest rate % <input type="text" name="interest_rate" value="<?php echo number_format(((int)ZenxHouseCreditManager::setting('interest_rate_bp','0'))/100,2,'.',''); ?>"></label>
<small>Default 0 — no interest. Stored for statements; interest is not auto-charged in v1.0.0.</small></p>
<p><label>Late fee $ <input type="text" name="late_fee" value="<?php echo number_format(((int)ZenxHouseCreditManager::setting('late_fee_cents','0'))/100,2,'.',''); ?>"></label>
<small>Default $0 — no late fee.</small></p>
<p><label>Statement cycle days <input type="number" name="statement_cycle_days" value="<?php echo (int)ZenxHouseCreditManager::setting('statement_cycle_days','30'); ?>"></label>
<small>Informational. Customers may pay down anytime; payments free credit immediately.</small></p>
<p><label><input type="checkbox" name="near_limit_email_enabled" value="1"<?php echo ZenxHouseCreditManager::setting('near_limit_email_enabled','1')!=='0'?' checked':''; ?>> Email customer when near their limit</label>
<label>at <input type="number" name="near_limit_threshold_percent" value="<?php echo (int)ZenxHouseCreditManager::setting('near_limit_threshold_percent','80'); ?>" min="1" max="100" style="width:70px"> % of limit</label>
<small>Sent once when a charge first crosses that percentage (online, POS, phone, or manual charge), showing balance, limit, and amount still available. It re-arms after a payment brings them back below it — no reminder on every charge.</small></p>
<p><label><input type="checkbox" name="near_limit_email_store_copy" value="1"<?php echo ZenxHouseCreditManager::setting('near_limit_email_store_copy','0')==='1'?' checked':''; ?>> Also send a copy to the store email address</label></p>
<button type="submit" class="btn btn-primary">Save settings</button></form>

<?php } elseif ($view === 'audit') { ?>
<h2>Audit Log</h2>
<table class="table table-striped">
<tr><th>When</th><th>Who</th><th>Action</th><th>Entity</th><th>Detail</th></tr>
<?php foreach (ZenxHouseCreditManager::auditRows() as $r) { ?>
<tr><td><?php echo hc_e($r['created_at']); ?></td><td><?php echo hc_e($r['admin_name']); ?></td>
<td><?php echo hc_e($r['action']); ?></td><td><?php echo hc_e($r['entity_type'].' #'.$r['entity_id']); ?></td>
<td><small><?php echo hc_e($r['detail']); ?></small></td></tr>
<?php } ?>
</table>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
<script>
(function(){
  var input=document.getElementById('hc_customer_search');
  if(!input) return;
  var hidden=document.getElementById('hc_customers_id');
  var results=document.getElementById('hc_customer_results');
  var selected=document.getElementById('hc_customer_selected');
  var timer=null, items=[], active=-1;
  function hide(){results.style.display='none';active=-1;}
  function pick(it){
    hidden.value=it.id;
    input.value=it.name+' ('+it.email+')';
    selected.textContent='✓ #'+it.id;
    hide();
  }
  function render(){
    results.innerHTML='';
    if(!items.length){
      var li=document.createElement('li'); li.textContent='No customers found'; results.appendChild(li);
    }
    items.forEach(function(it,i){
      var li=document.createElement('li');
      if(i===active) li.className='hc-active';
      var strong=document.createElement('strong'); strong.textContent=it.name+' (#'+it.id+')'; li.appendChild(strong);
      var small=document.createElement('small'); small.textContent=it.email+(it.phone?' · '+it.phone:''); li.appendChild(small);
      li.addEventListener('mousedown',function(e){e.preventDefault();pick(it);});
      results.appendChild(li);
    });
    results.style.display='block';
  }
  function onType(){
    hidden.value=''; selected.textContent='';
    var q=input.value.trim();
    clearTimeout(timer);
    if(q.length<2){hide();return;}
    results.innerHTML='<li>Searching\u2026</li>'; results.style.display='block';
    timer=setTimeout(function(){
      var url=window.location.pathname+'?cmd=zenx_house_credit&action=customer_search&q='+encodeURIComponent(q);
      fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json'}})
        .then(function(r){return r.json();})
        .then(function(data){items=Array.isArray(data)?data:[];active=items.length?0:-1;render();})
        .catch(function(){items=[];render();});
    },150);
  }
  input.addEventListener('input',onType);
  input.addEventListener('keyup',function(e){if(e.key!=='Enter'&&e.key!=='ArrowDown'&&e.key!=='ArrowUp'&&e.key!=='Escape')onType();});
  input.addEventListener('focus',function(){if(items.length)render();});
  input.addEventListener('keydown',function(e){
    if(e.key==='Enter'){e.preventDefault();if(active>=0&&items[active])pick(items[active]);return;}
    if(results.style.display==='none') return;
    if(e.key==='ArrowDown'){e.preventDefault();active=Math.min(active+1,items.length-1);render();}
    else if(e.key==='ArrowUp'){e.preventDefault();active=Math.max(active-1,0);render();}
    else if(e.key==='Escape'){hide();}
  });
  input.addEventListener('blur',function(){setTimeout(hide,150);});
  var form=input.closest('form');
  if(form) form.addEventListener('submit',function(e){
    if(!hidden.value){e.preventDefault();alert('Search for and select a customer first.');input.focus();}
  });
})();
</script>
</body>
</html>
