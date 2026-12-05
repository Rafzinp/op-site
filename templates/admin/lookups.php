<?php if ($error): ?><p class="err" role="alert"><?= e($error) ?></p><?php endif ?>
<p>These fill the Material and Type filters on the Products page.</p>
<?php foreach ($lists as $table => $list): ?><h2><?= e($list['label']) ?>s</h2>
<div class="scroll"><table><tbody><?php foreach ($list['rows'] as $row): ?><tr><td><?= e($row['name']) ?></td><td><form method="post" action="/admin/lookups/<?= e($table) ?>/<?= (int) $row['id'] ?>/delete" data-confirm="Delete this entry?"><?= csrf_field($app) ?><button class="link">Delete</button></form></td></tr><?php endforeach ?></tbody></table></div>
<form method="post" action="/admin/lookups/<?= e($table) ?>" class="tools" style="margin-top:10px"><?= csrf_field($app) ?><input name="name" aria-label="New <?= e(strtolower($list['label'])) ?>" required maxlength="80"><button>Add <?= e(strtolower($list['label'])) ?></button></form>
<?php endforeach ?>
