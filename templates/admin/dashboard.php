<?php /** @var int $pending, $unread, $failed, $products, $pages, $users; @var list<string> $dates; @var list<int> $counts; @var array $activity */ ?>
<p class="tools"><a class="button" href="/admin/products/new"><?= admin_icon('plus') ?> New product</a><a class="button" href="/admin/redirects/new"><?= admin_icon('redirects') ?> Add redirect</a></p>
<div class="stats">
<a href="/admin/quotes?status=Pending"><b data-pending><?= (int) $pending ?></b>Pending quote requests</a>
<a href="/admin/messages?unread=1"><b data-unread><?= (int) $unread ?></b>Unread messages</a>
<a href="/admin/products"><b><?= (int) $products ?></b>Products</a>
<a href="/admin/pages"><b><?= (int) $pages ?></b>Pages</a>
<a href="/admin/users"><b><?= (int) $users ?></b>Users</a>
<a href="/admin"><b data-failed><?= (int) $failed ?></b>Emails that failed</a>
</div>
<?php if ($failed): ?><form method="post" action="/admin/mail/retry" style="margin-top:16px"><?= csrf_field($app) ?><p class="err">Some emails could not be sent. Check the mail settings, then retry. The requests themselves are saved.</p><button style="margin-top:10px">Retry failed emails</button></form><?php endif ?>
<div class="dash">
<div>
<?= $view->render('admin/_line', ['title' => 'Enquiries, last 14 days (quote requests and messages)', 'color' => 'var(--link)', 'dates' => $dates, 'values' => $counts]) ?>
<p><small>Total in the last 14 days: <?= (int) array_sum($counts) ?></small></p>
</div>
<div class="card"><h2>Recent activity</h2>
<?php if (!$activity): ?><small>Changes made in the admin will appear here.</small>
<?php else: ?><ul class="feed"><?php foreach ($activity as $a): ?><li><span><strong><?= e($a['admin_name'] ?: 'Someone') ?></strong> <?= e(strtolower($a['action'] . ' ' . $a['subject'])) ?><?= $a['details'] !== '' ? ' · ' . e($a['details']) : '' ?></span><small><?= e(time_ago($a['created_at'])) ?></small></li><?php endforeach ?></ul>
<a href="/admin/activity">View all activity</a><?php endif ?></div>
</div>
