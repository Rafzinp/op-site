<?php if (!empty($errors['form'])): ?><p class="err" role="alert"><?= e($errors['form']) ?></p><?php endif ?>
<div class="scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): ?><tr><td><?= e($u['name']) ?></td><td><?= e($u['email']) ?></td>
<td><?= !$u['active'] ? 'Disabled' : ($u['has_password'] ? 'Active' : 'Invited') ?></td>
<td><?php if ((int) $u['id'] !== (int) $me['id']): ?><form method="post" action="/admin/users/<?= (int) $u['id'] ?>/active"><?= csrf_field($app) ?>
<input type="hidden" name="active" value="<?= $u['active'] ? '0' : '1' ?>"><button class="link"><?= $u['active'] ? 'Disable' : 'Enable' ?></button></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<h2>Invite someone</h2>
<form method="post" action="/admin/users/invite" class="card"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'name', 'label' => 'Name', 'value' => $values['name'], 'errors' => $errors]) ?>
<?= $view->render('admin/_field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $values['email'], 'errors' => $errors]) ?>
<button>Send invitation</button></form>
