<?php /** @var list<array<string,mixed>> $roles; @var array $capabilities, $errors */
$groups = [];
foreach ($capabilities as $key => [$label, $group]) { $groups[$group][$key] = $label; } ?>
<p><small>Choose what each role may do. Administrators always have everything. A change applies to the people with that role straight away, with no need to sign in again.</small></p>
<form method="post" action="/admin/roles"><?= csrf_field($app) ?>
<div class="scroll"><table><thead><tr><th>What the role may do</th>
<?php foreach ($roles as $r): ?><th style="min-width:130px"><?php if ($r['is_admin']): ?><?= e($r['name']) ?><?php else: ?><input type="text" name="name[<?= (int) $r['id'] ?>]" value="<?= e($r['name']) ?>" aria-label="Role name" maxlength="40"><?php endif ?><br><small><?= (int) $r['users'] ?> <?= $r['users'] === 1 ? 'person' : 'people' ?></small><?php if (!empty($errors[$r['id']])): ?><br><em class="err"><?= e($errors[$r['id']]) ?></em><?php endif ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach ($groups as $group => $items): ?><tr><td colspan="<?= count($roles) + 1 ?>" class="mono"><?= e($group) ?></td></tr>
<?php foreach ($items as $key => $label): ?><tr><td><?= e($label) ?><br><small><?= e($key) ?></small></td>
<?php foreach ($roles as $r): ?><td><?php if ($r['is_admin']): ?><input type="checkbox" checked disabled aria-label="<?= e($r['name'] . ': ' . $label) ?> (always)"><?php else: ?><input type="checkbox" name="caps[<?= (int) $r['id'] ?>][]" value="<?= e($key) ?>"<?= in_array($key, $r['caps'], true) ? ' checked' : '' ?> aria-label="<?= e($r['name'] . ': ' . $label) ?>"><?php endif ?></td><?php endforeach ?></tr>
<?php endforeach ?><?php endforeach ?></tbody></table></div>
<p style="margin-top:16px"><button>Save changes</button></p></form>
<h2>Add a role</h2>
<form method="post" action="/admin/roles/new" class="card"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'name', 'label' => 'Role name', 'value' => '', 'errors' => ['name' => $errors['new'] ?? null], 'attrs' => 'maxlength="40"']) ?>
<button>Add role</button></form>
<?php $deletable = array_filter($roles, static fn ($r) => !$r['is_admin'] && $r['users'] === 0); if ($deletable): ?>
<h2>Delete a role</h2><p><small>Only a role that nobody has can be deleted.</small></p>
<div class="tools"><?php foreach ($deletable as $r): ?><form method="post" action="/admin/roles/<?= (int) $r['id'] ?>/delete" data-confirm="Delete the role <?= e($r['name']) ?>?"><?= csrf_field($app) ?><button class="danger">Delete <?= e($r['name']) ?></button></form><?php endforeach ?></div>
<?php endif ?>
