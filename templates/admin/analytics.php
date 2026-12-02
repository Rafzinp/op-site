<?php
/** @var int $days; @var bool $ready; @var ?array $report; @var ?string $error */
$qatar = new DateTimeZone('Asia/Qatar');
$n = static fn ($v): string => number_format((float) $v);
if (!$ready): ?>
<div class="card"><strong>Connect Google Analytics</strong>
<p>Create a Google service account, add its email as a viewer, then paste the key and the property ID.</p>
<a class="button" href="/admin/google">Open Google connection</a></div>
<?php return; endif;
?>
<div class="tools">
<?php foreach (\Oslo\Google\Analytics::RANGES as $r): ?><a href="/admin/analytics?days=<?= $r ?>"<?= $r === $days ? ' aria-current="page"' : '' ?>><?= $r ?> days</a><?php endforeach ?>
<form method="post" action="/admin/analytics/refresh" class="tools" style="margin:0"><?= csrf_field($app) ?><input type="hidden" name="days" value="<?= $days ?>"><button>Refresh from Google</button></form></div>
<?php if ($error): ?>
<div class="card" role="alert"><strong>Google Analytics could not be read</strong><p><?= e($error) ?></p><a href="/admin/google">Check the Google connection</a></div>
<?php return; endif;
$d = $report['data']; $t = $d['totals'];
$minutes = (int) floor($t['duration'] / 60); $seconds = (int) round($t['duration'] - $minutes * 60);
?>
<p><small>Visitors and page views from Google Analytics 4 for the last <?= $days ?> days. Updated <?= e((new DateTimeImmutable('@' . $report['fetched_at']))->setTimezone($qatar)->format('M j, g:i A')) ?> Qatar time<?= $report['cached'] ? ' (saved copy, refreshed hourly)' : '' ?>.</small></p>
<div class="stats">
<div class="card" style="gap:2px"><small>Visitors</small><b style="font-size:32px;font-weight:300"><?= $n($t['users']) ?></b></div>
<div class="card" style="gap:2px"><small>Sessions</small><b style="font-size:32px;font-weight:300"><?= $n($t['sessions']) ?></b></div>
<div class="card" style="gap:2px"><small>Page views</small><b style="font-size:32px;font-weight:300"><?= $n($t['views']) ?></b></div>
<div class="card" style="gap:2px"><small>Engaged sessions</small><b style="font-size:32px;font-weight:300"><?= e(number_format($t['engagement'] * 100, 1)) ?>%</b></div>
<div class="card" style="gap:2px"><small>Average session</small><b style="font-size:32px;font-weight:300"><?= $minutes ?>:<?= str_pad((string) $seconds, 2, '0', STR_PAD_LEFT) ?></b></div>
</div>
<?php if (count($d['daily']) > 1):
    $w = 760; $h = 220; $padL = 40; $padB = 24; $padT = 10; $count = count($d['daily']);
    $max = max(1, ...array_map(static fn ($x) => max($x['users'], $x['views']), $d['daily']));
    $x = static fn (int $i): float => $padL + ($w - $padL - 8) * $i / max(1, $count - 1);
    $y = static fn (int $v): float => $padT + ($h - $padT - $padB) * (1 - $v / $max);
    $line = static function (string $key) use ($d, $x, $y): string { $p = []; foreach ($d['daily'] as $i => $row) { $p[] = round($x($i), 1) . ',' . round($y($row[$key]), 1); } return implode(' ', $p); };
    $label = static fn (string $date): string => (new DateTimeImmutable($date))->format('M j');
?>
<h2>Visitors and page views by day</h2>
<div class="card" style="max-width:none">
<svg viewBox="0 0 <?= $w ?> <?= $h ?>" role="img" aria-label="Line chart of visitors and page views per day. Peak <?= $n($max) ?>." style="width:100%;height:auto">
<line x1="<?= $padL ?>" y1="<?= $y(0) ?>" x2="<?= $w - 8 ?>" y2="<?= $y(0) ?>" stroke="#e4e8ee"/>
<line x1="<?= $padL ?>" y1="<?= $y((int) ($max / 2)) ?>" x2="<?= $w - 8 ?>" y2="<?= $y((int) ($max / 2)) ?>" stroke="#e4e8ee"/>
<text x="4" y="<?= $y($max) + 4 ?>" font-size="11" fill="#5b6472"><?= $n($max) ?></text>
<text x="4" y="<?= $y(0) + 4 ?>" font-size="11" fill="#5b6472">0</text>
<polyline points="<?= e($line('views')) ?>" fill="none" stroke="#254a8c" stroke-width="2" stroke-linejoin="round"/>
<polyline points="<?= e($line('users')) ?>" fill="none" stroke="#101b3c" stroke-width="2" stroke-linejoin="round" stroke-dasharray="5 4"/>
<text x="<?= $padL ?>" y="<?= $h - 6 ?>" font-size="11" fill="#5b6472"><?= e($label($d['daily'][0]['date'])) ?></text>
<text x="<?= $w - 8 ?>" y="<?= $h - 6 ?>" font-size="11" fill="#5b6472" text-anchor="end"><?= e($label($d['daily'][$count - 1]['date'])) ?></text>
</svg>
<small><span style="color:#254a8c">&#9632;</span> Page views &nbsp; <span style="color:#101b3c">&#9632;</span> Visitors (dashed)</small></div>
<?php endif ?>
<?php foreach ([['Top pages', 'Page', 'Views', $d['pages']], ['Where visitors come from', 'Channel', 'Sessions', $d['channels']], ['Countries', 'Country', 'Visitors', $d['countries']]] as [$title, $head, $unit, $rows]): ?>
<h2><?= e($title) ?></h2>
<?php if (!$rows): ?><p><small>No data for this period yet.</small></p><?php else: ?>
<div class="scroll"><table><thead><tr><th><?= e($head) ?></th><th style="text-align:right"><?= e($unit) ?></th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= e($row['label']) ?></td><td style="text-align:right"><?= $n($row['value']) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
<?php endforeach ?>
