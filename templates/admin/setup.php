<form method="post" action="/admin/setup" class="card"><?= csrf_field($app) ?><input type="hidden" name="key" value="<?= e($key) ?>">
<?= $view->render('admin/_field', ['name' => 'name', 'label' => 'Name', 'value' => $values['name'], 'errors' => $errors]) ?>
<?= $view->render('admin/_field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $values['email'], 'errors' => $errors]) ?>
<?= $view->render('admin/_field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'hint' => 'At least 12 characters.', 'errors' => $errors]) ?>
<button>Create admin</button></form>
