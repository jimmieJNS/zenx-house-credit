<div class="centerColumn" id="zenxHouseCredit">
<h1>House Credit</h1>
<?php if (!$hc_summary['account']) { ?>
<p>You do not have a house credit account. Please ask us about opening one.</p>
<?php } else { ?>
<p><strong>Balance owed:</strong> <?php echo ZenxHouseCreditManager::money($hc_summary['balance']); ?><br>
<strong>Credit limit:</strong> <?php echo ZenxHouseCreditManager::money($hc_summary['limit']); ?><br>
<strong>Available credit:</strong> <?php echo ZenxHouseCreditManager::money($hc_summary['available']); ?>
<?php if (!$hc_summary['active']) { ?><br><strong>Status:</strong> Frozen — please contact us.<?php } ?></p>
<?php if ($hc_ledger) { ?>
<table class="table">
<tr><th>Date</th><th>Type</th><th>Memo</th><th>Amount</th></tr>
<?php foreach ($hc_ledger as $e) { ?>
<tr>
<td><?php echo htmlspecialchars(substr((string)$e['date_added'],0,10), ENT_QUOTES, 'UTF-8'); ?></td>
<td><?php echo htmlspecialchars(ucfirst((string)$e['entry_type']), ENT_QUOTES, 'UTF-8'); ?></td>
<td><?php echo htmlspecialchars((string)$e['memo'], ENT_QUOTES, 'UTF-8'); ?></td>
<td><?php echo ZenxHouseCreditManager::money((int)$e['amount_cents']); ?></td>
</tr>
<?php } ?>
</table>
<?php } ?>
<?php } ?>
</div>
