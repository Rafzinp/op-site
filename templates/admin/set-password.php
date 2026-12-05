<form method="post" action="/admin/set-password" class="card"><?= csrf_field($app) ?><input type="hidden" name="token" value="<?= e($token) ?>">
<?= $view->render('admin/_field', ['name' => 'password', 'label' => 'New password', 'type' => 'password', 'hint' => 'At least 12 characters.', 'errors' => ['password' => $error], 'attrs' => 'required minlength="12" autocomplete="new-password"']) ?>
<button>Save password</button></form>
