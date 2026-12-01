<p>Signed in as <b><?= e($me['email']) ?></b>. You are signed out after 60 minutes without activity, and after 12 hours in any case.</p>
<h2>Change password</h2>
<form method="post" action="/admin/account/password" class="card"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'current', 'label' => 'Current password', 'type' => 'password', 'errors' => $errors, 'attrs' => 'required autocomplete="current-password"']) ?>
<?= $view->render('admin/_field', ['name' => 'password', 'label' => 'New password', 'type' => 'password', 'errors' => $errors, 'hint' => 'At least 12 characters.', 'attrs' => 'required minlength="12" autocomplete="new-password"']) ?>
<button>Change password</button></form>
<h2>Other devices</h2>
<form method="post" action="/admin/account/signout-others" class="card" data-confirm="Sign out every other device?"><?= csrf_field($app) ?>
<label class="field"><span>Current password</span><input type="password" name="current" required autocomplete="current-password"><?php if (isset($errors['others'])): ?><em class="err"><?= e($errors['others']) ?></em><?php endif ?></label>
<button>Sign out other devices</button></form>
