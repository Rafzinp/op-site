<?php /** @var array $links */ ?>
<p><small>Links that are on show as icons in the website header and footer, in this order, and are sent to search engines as your official profiles. In the header they sit in the top bar on a computer and in the menu on a phone.</small></p>
<p class="tools"><a class="button" href="/admin/social/new">New link</a></p>
<?php if (!$links): ?><p>No links yet.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Icon</th><th>Name</th><th>Address</th><th>Shown in</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($links as $l): $base = '/admin/social/' . (int) $l['id']; ?><tr><td><span class="soc-i"><?= $view->render('partials/social-icon', ['l' => $l]) ?></span></td>
<td><a href="<?= e($base) ?>"><?= e($l['label']) ?></a></td><td><?= e($l['url']) ?></td>
<td><?= e(implode(', ', array_filter([$l['in_header'] ? 'Header' : '', $l['in_footer'] ? 'Footer' : ''])) ?: 'Nowhere') ?></td><td><?= $l['enabled'] ? 'On' : 'Off' ?></td>
<td><div class="tools soc-actions"><?php foreach (['up' => '↑', 'down' => '↓', 'toggle' => $l['enabled'] ? 'Turn off' : 'Turn on', 'delete' => 'Delete'] as $action => $text): ?>
<form method="post" action="<?= e("$base/$action") ?>"<?= $action === 'delete' ? ' data-confirm="Delete this link?"' : '' ?>><?= csrf_field($app) ?><button class="<?= $action === 'delete' ? 'danger' : (in_array($action, ['up', 'down'], true) ? 'icon-btn sm' : 'link') ?>"<?= $action === 'up' ? ' aria-label="Move up"' : ($action === 'down' ? ' aria-label="Move down"' : '') ?>><?= e($text) ?></button></form>
<?php endforeach ?></div></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>
