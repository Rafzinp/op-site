<?php if ($error): ?><p class="err" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="/admin/login" class="card"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $email, 'attrs' => 'required autocomplete="username"']) ?>
<?= $view->render('admin/_field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'attrs' => 'required autocomplete="current-password"']) ?>
<button>Sign in</button> <a href="/admin/forgot">Forgot your password?</a></form>
