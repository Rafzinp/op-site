<?php
/** One line chart. @var string $title, $color; @var list<string> $dates (Y-m-d); @var list<int|float> $values */
$w = 760; $h = 180; $padL = 44; $padB = 24; $padT = 10; $count = count($values);
if ($count < 2) { return; }
$max = max(1, ...$values);
$x = static fn (int $i): float => $padL + ($w - $padL - 8) * $i / max(1, $count - 1);
$y = static fn (float $v) => $padT + ($h - $padT - $padB) * (1 - $v / $max);
$points = [];
foreach ($values as $i => $v) { $points[] = round($x($i), 1) . ',' . round($y($v), 1); }
$label = static fn (string $d): string => (new DateTimeImmutable($d))->format('M j');
?>
<div class="card" style="max-width:none;gap:6px"><strong><?= e($title) ?></strong>
<svg viewBox="0 0 <?= $w ?> <?= $h ?>" role="img" aria-label="<?= e($title) ?> per day, from <?= e($label($dates[0])) ?> to <?= e($label($dates[$count - 1])) ?>. Peak <?= number_format($max) ?>." style="width:100%;height:auto">
<line x1="<?= $padL ?>" y1="<?= $y(0) ?>" x2="<?= $w - 8 ?>" y2="<?= $y(0) ?>" stroke="#e4e8ee"/>
<line x1="<?= $padL ?>" y1="<?= $y($max / 2) ?>" x2="<?= $w - 8 ?>" y2="<?= $y($max / 2) ?>" stroke="#e4e8ee"/>
<text x="4" y="<?= $y($max) + 4 ?>" font-size="11" fill="#5b6472"><?= number_format($max) ?></text>
<text x="4" y="<?= $y(0) + 4 ?>" font-size="11" fill="#5b6472">0</text>
<polyline points="<?= e(implode(' ', $points)) ?>" fill="none" stroke="<?= e($color) ?>" stroke-width="2" stroke-linejoin="round"/>
<text x="<?= $padL ?>" y="<?= $h - 6 ?>" font-size="11" fill="#5b6472"><?= e($label($dates[0])) ?></text>
<text x="<?= $w - 8 ?>" y="<?= $h - 6 ?>" font-size="11" fill="#5b6472" text-anchor="end"><?= e($label($dates[$count - 1])) ?></text>
</svg></div>
