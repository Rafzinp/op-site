<?php /** @var list<array<string,mixed>> $users, $roles; @var array $me, $errors, $values; @var int $filter */
$qatar = new DateTimeZone('Asia/Qatar'); ?>
<?php if (!empty($errors['form'])): ?><p class="err" role="alert"><?= e($errors['form']) ?></p><?php endif ?>
<form method="get" action="/admin/users" class="tools"><select name="role" aria-label="Role"><option value="">All roles</option><?php foreach ($roles as $r): ?><option value="<?= (int) $r['id'] ?>"<?= $filter === $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach ?></select><button>Filter</button>
</form>
<div class="scroll"><table><thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last sign-in (Qatar time)</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; $locked = $u['is_admin'] && empty($me['is_admin']); ?><tr><td><strong><?= e($u['name']) ?></strong><?= $self ? ' <span class="pill">You</span>' : '' ?><br><small><?= e($u['email']) ?></small></td>
<td><?php if ($self || $locked): ?><?= e($u['role_name']) ?><?php else: ?><form method="post" action="/admin/users/<?= (int) $u['id'] ?>/role" style="display:flex;gap:6px;align-items:center"><?= csrf_field($app) ?>
<select name="role" aria-label="Role of <?= e($u['name']) ?>"><?php foreach ($roles as $r): if ($r['is_admin'] && empty($me['is_admin'])) { continue; } ?><option value="<?= (int) $r['id'] ?>"<?= (int) $u['role_id'] === $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach ?></select><button class="link">Change</button></form><?php endif ?></td>
<td><?= !$u['active'] ? 'Disabled' : ($u['has_password'] ? 'Active' : 'Invited') ?></td>
<td><?= $u['last_login_at'] ? e((new DateTimeImmutable($u['last_login_at'], new DateTimeZone('UTC')))->setTimezone($qatar)->format('M j, Y, g:i A')) : 'Never' ?></td>
<td><?php if (!$self && !$locked): ?><form method="post" action="/admin/users/<?= (int) $u['id'] ?>/active"><?= csrf_field($app) ?>
<input type="hidden" name="active" value="<?= $u['active'] ? '0' : '1' ?>"><button class="link"><?= $u['active'] ? 'Disable' : 'Enable' ?></button></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<h2>Invite someone</h2>
<form method="post" action="/admin/users/invite" class="card"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'name', 'label' => 'Name', 'value' => $values['name'], 'errors' => $errors]) ?>
<?= $view->render('admin/_field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $values['email'], 'errors' => $errors]) ?>
<label class="field"><span>Role</span><select name="role"><option value="">Choose a role</option><?php foreach ($roles as $r): if ($r['is_admin'] && empty($me['is_admin'])) { continue; } ?><option value="<?= (int) $r['id'] ?>"<?= (string) $values['role'] === (string) $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach ?></select><?php if (!empty($errors['role'])): ?><em class="err"><?= e($errors['role']) ?></em><?php endif ?></label>
<button>Send invitation</button></form>
