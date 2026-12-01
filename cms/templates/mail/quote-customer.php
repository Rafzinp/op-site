Hello <?= $q['name'] ?>,

We received your request <?= $q['reference'] ?>. Our team will check it and reply with prices and a delivery date.

<?php foreach ($items as $i): ?>- <?= $i['quantity'] ?> × <?= $i['name'] ?><?= $i['size'] ? ", {$i['size']}" : '' ?><?= $i['option'] ? ", {$i['option']}" : '' ?>

<?php endforeach ?>

No payment is taken at this stage.

oslopack
