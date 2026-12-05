<?php /** @var array $rows, $counts; @var int $total, $pages, $page; @var string $state, $kind, $q */
$qatar = new DateTimeZone('Asia/Qatar');
$qs = static function (array $over = []) use ($state, $kind, $q): string {
    $query = http_build_query(array_filter($over + ['state' => $state === 'all' ? '' : $state, 'kind' => $kind, 'q' => $q, 'page' => ''], static fn ($v) => $v !== '' && $v !== null));
    return '/admin/enquiries' . ($query !== '' ? '?' . $query : '');
};
$back = $qs(['page' => $page > 1 ? $page : '']); ?>
<p><small>Quote requests and contact messages from the website. Open one to read it or reply.</small></p>
<p class="tools"><a class="button" href="<?= e('/admin/enquiries/export' . (string) strstr($qs(['page' => '']), '?')) ?>">Export CSV</a>
<?php foreach (\Oslo\Data\Enquiries::STATES as $key => $label): ?><a href="<?= e($qs(['state' => $key === 'all' ? '' : $key, 'page' => ''])) ?>"<?= $state === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> (<?= (int) $counts[$key] ?>)</a><?php endforeach ?></p>
<form class="tools" method="get" action="/admin/enquiries">
<?php if ($state !== 'all'): ?><input type="hidden" name="state" value="<?= e($state) ?>"><?php endif ?>
<input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email, phone or reference" aria-label="Search enquiries">
<select name="kind" aria-label="Type"><option value="">All types</option><?php foreach (\Oslo\Data\Enquiries::KINDS as $k => $label): ?><option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
<button>Filter</button></form>
<?php if (!$rows): ?><div class="card"><strong>No enquiries</strong><small>They appear here when visitors submit the quote list or the contact form.</small></div>
<?php else: ?>
<div class="scroll"><table><thead><tr><th>Type</th><th>From</th><th>Details</th><th>State</th><th>Received (Qatar time)</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $e): $id = (int) $e['id']; ?>
<tr class="<?= $e['state'] === 'new' ? 'unread' : '' ?>">
<td><span class="pill"><?= e(\Oslo\Data\Enquiries::KINDS[$e['kind']]) ?></span></td>
<td><a href="<?= e(\Oslo\Data\Enquiries::url($e['kind'], $id)) ?>"><?= e($e['ref'] ?: $e['name']) ?></a><br><small><?= e($e['ref'] ? $e['name'] . ' · ' : '') ?><?= e($e['email'] ?: $e['phone']) ?></small></td>
<td><?= e($e['detail']) ?><?= $e['amount'] !== null && (float) $e['amount'] > 0 ? '<br><small>Estimate QAR ' . e(number_format((float) $e['amount'], 2)) . '</small>' : '' ?></td>
<td><span class="pill <?= $e['state'] === 'new' ? 'bad' : ($e['state'] === 'replied' ? 'good' : '') ?>"><?= e(\Oslo\Data\Enquiries::STATES[$e['state']]) ?></span></td>
<td style="white-space:nowrap"><?= e((new DateTimeImmutable($e['created_at'], new DateTimeZone('UTC')))->setTimezone($qatar)->format('M j, Y, g:i A')) ?></td>
<td style="white-space:nowrap"><form method="post" style="display:inline"><?= csrf_field($app) ?><input type="hidden" name="back" value="<?= e($back) ?>">
<?php if ($e['kind'] === 'message' && $e['state'] !== 'replied' && $e['state'] !== 'archived'): ?><button class="link" formaction="/admin/enquiries/message/<?= $id ?>/replied">Mark replied</button> · <?php endif ?>
<?php if ($e['state'] === 'archived'): ?><button class="link" formaction="/admin/enquiries/<?= e($e['kind']) ?>/<?= $id ?>/unarchive">Unarchive</button><?php else: ?><button class="link" formaction="/admin/enquiries/<?= e($e['kind']) ?>/<?= $id ?>/archive">Archive</button><?php endif ?></form></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="tools"><small><?= (($page - 1) * \Oslo\Data\Enquiries::PER_PAGE + 1) ?>–<?= min($total, $page * \Oslo\Data\Enquiries::PER_PAGE) ?> of <?= (int) $total ?></small>
<?php if ($page > 1): ?><a href="<?= e($qs(['page' => $page - 1])) ?>">Previous</a><?php endif ?><?php if ($page < $pages): ?><a href="<?= e($qs(['page' => $page + 1])) ?>">Next</a><?php endif ?></p>
<?php endif ?>
