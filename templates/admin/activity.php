<?php /** @var array $rows; @var int $page, $pages, $total */ $qatar = new DateTimeZone('Asia/Qatar'); ?>
<p><small>Who changed what, and when. Times are Qatar time. Entries older than a year are removed.</small></p>
<?php if (!$rows): ?><div class="card"><strong>Nothing yet</strong><small>Sign-ins and changes made in the admin will appear here.</small></div>
<?php else: ?><div class="scroll"><table><thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td style="white-space:nowrap"><?= e((new DateTimeImmutable($r['created_at'], new DateTimeZone('UTC')))->setTimezone($qatar)->format('M j, Y, g:i A')) ?></td>
<td><?= e($r['admin_name'] ?: '—') ?></td><td><?= e($r['action'] . ' ' . $r['subject']) ?></td><td><?= e($r['details']) ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="tools"><small><?= (($page - 1) * \Oslo\Data\Activity::PER_PAGE) + 1 ?>–<?= min($total, $page * \Oslo\Data\Activity::PER_PAGE) ?> of <?= (int) $total ?></small>
<?php if ($page > 1): ?><a href="/admin/activity?page=<?= $page - 1 ?>">Newer</a><?php endif ?>
<?php if ($page < $pages): ?><a href="/admin/activity?page=<?= $page + 1 ?>">Older</a><?php endif ?></p>
<?php endif ?>
