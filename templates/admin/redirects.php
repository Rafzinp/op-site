<?php /** @var string $tab; @var array $redirects, $misses; @var int $missCount */ $qatar = new DateTimeZone('Asia/Qatar'); ?>
<p><small>Send visitors from an old address to a new one so no link breaks. Use a 301 when a page has moved for good, so Google moves its ranking too.</small></p>
<p class="tools"><a class="button" href="/admin/redirects/new">Add redirect</a>
<a href="/admin/redirects"<?= $tab === 'redirects' ? ' aria-current="page"' : '' ?>>Redirects (<?= count($redirects) ?>)</a>
<a href="/admin/redirects?tab=404"<?= $tab === '404' ? ' aria-current="page"' : '' ?>>404 errors (<?= (int) $missCount ?>)</a></p>
<?php if ($tab === 'redirects'): ?>
<?php if (!$redirects): ?><div class="card"><strong>No redirects yet</strong><small>Add one when you rename or remove a page.</small></div>
<?php else: ?><div class="scroll"><table><thead><tr><th>Old address</th><th>New address</th><th>Type</th><th>Used</th><th></th></tr></thead><tbody>
<?php foreach ($redirects as $r): ?><tr><td><?= e($r['from_path']) ?></td><td><?= e($r['to_url']) ?></td><td><?= (int) $r['code'] ?></td><td><?= number_format((int) $r['hits']) ?></td>
<td><form method="post" action="/admin/redirects/<?= (int) $r['id'] ?>/delete" data-confirm="Remove this redirect?"><?= csrf_field($app) ?><button class="link">Remove</button></form></td></tr>
<?php endforeach ?></tbody></table></div><?php endif ?>
<?php else: ?>
<?php if (!$misses): ?><div class="card"><strong>No missing addresses</strong><small>Addresses visitors asked for that do not exist will be listed here.</small></div>
<?php else: ?><div class="scroll"><table><thead><tr><th>Address that was not found</th><th>Visits</th><th>Last seen (Qatar time)</th><th></th></tr></thead><tbody>
<?php foreach ($misses as $m): ?><tr><td><?= e($m['path']) ?></td><td><?= number_format((int) $m['hits']) ?></td>
<td><?= e((new DateTimeImmutable($m['last_seen'], new DateTimeZone('UTC')))->setTimezone($qatar)->format('M j, Y, g:i A')) ?></td>
<td style="white-space:nowrap"><a href="/admin/redirects/new?from=<?= e(rawurlencode($m['path'])) ?>">Redirect</a>
<form method="post" action="/admin/redirects/404/dismiss" style="display:inline"><?= csrf_field($app) ?><input type="hidden" name="path" value="<?= e($m['path']) ?>"><button class="link">Ignore</button></form></td></tr>
<?php endforeach ?></tbody></table></div><?php endif ?>
<?php endif ?>
