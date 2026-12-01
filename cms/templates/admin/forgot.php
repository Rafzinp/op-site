<?php if ($sent): ?><p class="flash">If that address has an account, we have sent it a reset link.</p><p><a href="/admin/login">Back to sign in</a></p>
<?php else: ?><form method="post" action="/admin/forgot" class="card"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'attrs' => 'required']) ?><button>Send reset link</button></form><?php endif ?>
