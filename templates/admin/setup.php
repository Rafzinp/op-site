<h2>1. Server check</h2>
<div class="scroll"><table><tbody><?php foreach ($checks as $c): ?><tr><td><?= $c['ok'] ? 'OK' : '<b class="err">Fix</b>' ?></td><td><?= e($c['label']) ?><?php if ($c['detail'] !== ''): ?> <small>(<?= e($c['detail']) ?>)</small><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<h2>2. Database</h2>
<?php if ($pending): ?><form method="post" action="/admin/setup/database"><?= csrf_field($app) ?><input type="hidden" name="key" value="<?= e($key) ?>"><button>Prepare the database</button></form>
<?php else: ?><p>The database is ready.</p>
<?php if ($canImport): ?><h2>3. Catalogue</h2><p><?= (int) $products ?> products so far. Importing adds what is missing and never overwrites your edits.</p>
<form method="post" action="/admin/setup/import" style="margin-top:10px"><?= csrf_field($app) ?><input type="hidden" name="key" value="<?= e($key) ?>"><button>Import the current catalogue</button></form><?php endif ?>
<h2>4. First admin</h2><p>Setup closes as soon as this account exists.</p>
<form method="post" action="/admin/setup" class="card" style="margin-top:10px"><?= csrf_field($app) ?><input type="hidden" name="key" value="<?= e($key) ?>">
<?= $view->render('admin/_field', ['name' => 'name', 'label' => 'Name', 'value' => $values['name'], 'errors' => $errors]) ?>
<?= $view->render('admin/_field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $values['email'], 'errors' => $errors]) ?>
<?= $view->render('admin/_field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'hint' => 'At least 12 characters.', 'errors' => $errors]) ?>
<button>Create admin</button></form>
<?php endif ?>
