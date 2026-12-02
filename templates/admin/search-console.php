<?php
/** @var int $days; @var bool $ready; @var string $site; @var ?array $report; @var ?string $error */
$qatar = new DateTimeZone('Asia/Qatar');
$n = static fn ($v): string => number_format((float) $v);
if (!$ready): ?>
<div class="card"><strong>Connect Google Search Console</strong>
<p>Create a Google service account, add its email as a user in Search Console, then paste the key and your Search Console property.</p>
<a class="button" href="/admin/google">Open Google connection</a></div>
<?php return; endif; ?>
<div class="tools">
<?php foreach (\Oslo\Google\SearchConsole::RANGES as $r): ?><a href="/admin/search-console?days=<?= $r ?>"<?= $r === $days ? ' aria-current="page"' : '' ?>><?= $r ?> days</a><?php endforeach ?>
<form method="post" action="/admin/search-console/refresh" class="tools" style="margin:0"><?= csrf_field($app) ?><input type="hidden" name="days" value="<?= $days ?>"><button>Refresh from Google</button></form></div>
<?php if ($error): ?>
<div class="card" role="alert"><strong>Search Console could not be read</strong><p><?= e($error) ?></p><a href="/admin/google">Check the Google connection</a></div>
<?php return; endif;
$d = $report['data']; $t = $d['totals'];
$range = static fn (string $date): string => (new DateTimeImmutable($date))->format('M j');
?>
<p><small>How <?= e($site) ?> appears in Google Search, <?= e($range($d['from'])) ?> to <?= e($range($d['to'])) ?>. Search Console data is about two days behind. Updated <?= e((new DateTimeImmutable('@' . $report['fetched_at']))->setTimezone($qatar)->format('M j, g:i A')) ?> Qatar time<?= $report['cached'] ? ' (saved copy, refreshed hourly)' : '' ?>.</small></p>
<div class="stats">
<div class="card" style="gap:2px"><small>Clicks</small><b style="font-size:32px;font-weight:300"><?= $n($t['clicks']) ?></b></div>
<div class="card" style="gap:2px"><small>Impressions</small><b style="font-size:32px;font-weight:300"><?= $n($t['impressions']) ?></b></div>
<div class="card" style="gap:2px"><small>Average click rate</small><b style="font-size:32px;font-weight:300"><?= e(number_format($t['ctr'] * 100, 1)) ?>%</b></div>
<div class="card" style="gap:2px"><small>Average position</small><b style="font-size:32px;font-weight:300"><?= e(number_format($t['position'], 1)) ?></b></div>
</div>
<?php if (count($d['daily']) > 1):
    $dates = array_column($d['daily'], 'date'); ?>
<h2>Clicks and impressions by day</h2>
<div style="display:grid;gap:14px">
<?= $view->render('admin/_line', ['title' => 'Clicks', 'color' => 'var(--link)', 'dates' => $dates, 'values' => array_column($d['daily'], 'clicks')]) ?>
<?= $view->render('admin/_line', ['title' => 'Impressions', 'color' => 'var(--ink)', 'dates' => $dates, 'values' => array_column($d['daily'], 'impressions')]) ?>
</div>
<?php endif ?>
<?php foreach ([['Top search queries', 'Query', $d['queries'], false], ['Top pages', 'Page', $d['pages'], false], ['Countries', 'Country', $d['countries'], true]] as [$title, $head, $rows, $upper]): ?>
<h2><?= e($title) ?></h2>
<?php if (!$rows): ?><p><small>No data for this period yet.</small></p><?php else: ?>
<div class="scroll"><table><thead><tr><th><?= e($head) ?></th><th style="text-align:right">Clicks</th><th style="text-align:right">Impressions</th><th style="text-align:right">Click rate</th><th style="text-align:right">Position</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td style="overflow-wrap:anywhere"><?= e($upper ? strtoupper($row['label']) : $row['label']) ?></td><td style="text-align:right"><?= $n($row['clicks']) ?></td><td style="text-align:right"><?= $n($row['impressions']) ?></td><td style="text-align:right"><?= e(number_format($row['ctr'] * 100, 1)) ?>%</td><td style="text-align:right"><?= e(number_format($row['position'], 1)) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
<?php endforeach ?>
