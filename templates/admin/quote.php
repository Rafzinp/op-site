<dl><?php foreach (['Name' => $quote['name'], 'Company' => $quote['company'], 'Phone / WhatsApp' => $quote['phone'], 'Email' => $quote['email'] ?: 'not given',
    'Delivery area' => $quote['area'], 'Needed by' => $quote['needed_by'], 'LPO number' => $quote['lpo'], 'Custom printing' => $quote['custom_printing'] ? 'Yes' : 'No',
    'Sent from' => $quote['source'], 'Received (UTC)' => $quote['created_at'], 'Note' => $quote['note']] as $label => $value): ?><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd><?php endforeach ?>
<?php if ($quote['artwork_path']): ?><dt>Artwork</dt><dd><a href="/admin/quotes/<?= (int) $quote['id'] ?>/artwork">Download <?= e($quote['artwork_name']) ?></a><br><small>Files from the public can be unsafe. Scan before opening.</small></dd><?php endif ?></dl>
<h2>Items</h2><div class="scroll"><table><thead><tr><th>Product</th><th>Size</th><th>Lid</th><th>Cartons</th><th>QAR per carton</th></tr></thead><tbody>
<?php foreach ($quote['items'] as $i): ?><tr><td><?= e($i['name']) ?></td><td><?= e($i['size']) ?></td><td><?= e($i['lid']) ?></td><td><?= (int) $i['quantity'] ?></td><td><?= $i['unit_price'] === null ? 'On request' : e(money($i['unit_price'])) ?></td></tr><?php endforeach ?></tbody></table></div>
<p style="margin-top:10px">Estimate: <b>QAR <?= e(money($quote['estimate_qar'])) ?></b><?= $quote['has_unpriced'] ? ' plus items priced on request' : '' ?></p>
<h2>Update</h2><form method="post" action="/admin/quotes/<?= (int) $quote['id'] ?>" class="card"><?= csrf_field($app) ?>
<label class="field"><span>Status</span><select name="status"><?php foreach (\Oslo\Data\Quotes::STATUSES as $s_): ?><option<?= $quote['status'] === $s_ ? ' selected' : '' ?>><?= e($s_) ?></option><?php endforeach ?></select><?php if (isset($errors['status'])): ?><em class="err"><?= e($errors['status']) ?></em><?php endif ?></label>
<?= $view->render('admin/_field', ['name' => 'quoted_total', 'label' => 'Quoted total (QAR)', 'value' => (string) $quote['quoted_total'], 'errors' => $errors, 'attrs' => 'inputmode="decimal"']) ?>
<button>Save</button></form>
<form method="post" action="/admin/quotes/<?= (int) $quote['id'] ?>/delete" data-confirm="Delete this request and its artwork? This cannot be undone." style="margin-top:16px"><?= csrf_field($app) ?><button class="danger">Delete request</button></form>
