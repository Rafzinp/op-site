New quote request <?= $q['reference'] ?> (<?= $q['source'] ?>)

Name: <?= $q['name'] ?>

Company: <?= $q['company'] ?>

Phone / WhatsApp: <?= $q['phone'] ?>

Email: <?= $q['email'] ?: 'not given' ?>

Delivery area: <?= $q['area'] ?>

Needed by: <?= $q['needed_by'] ?: 'not given' ?>

LPO: <?= $q['lpo'] ?: 'not given' ?>

Custom printing: <?= $q['custom_printing'] ? 'yes' : 'no' ?>

Artwork: <?= $q['artwork_name'] ?: 'none' ?>


Items:
<?php foreach ($items as $i): ?>- <?= $i['quantity'] ?> × <?= $i['name'] ?><?= $i['size'] ? ", {$i['size']}" : '' ?><?= $i['option'] ? ", {$i['option']}" : '' ?> (<?= $i['unit_price'] === null ? 'price on request' : 'QAR ' . money($i['unit_price']) . ' per carton' ?>)
<?php endforeach ?>
Estimate: QAR <?= money($q['estimate_qar']) ?><?= $q['has_unpriced'] ? ' plus items priced on request' : '' ?>


Note:
<?= $q['note'] ?>


Open it: <?= $adminUrl ?>
