<form method="post" action="/admin/<?= e($screen) ?>" class="card"><?= csrf_field($app) ?>
<?php if (!empty($note)): ?><p><small><?= e($note) ?></small></p><?php endif ?>
<?php foreach ($fields as $name => [$label, $rule]): $field = str_replace('.', '_', $name); ?>
<?= $view->render('admin/_field', ['name' => $field, 'label' => $label, 'value' => $values[$name] ?? '', 'errors' => $errors]) ?>
<?php endforeach ?>
<button>Save</button></form>
