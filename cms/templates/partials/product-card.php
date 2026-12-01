<?php
/** @var array $p product row with sizes; @var string $style grid|home|mini|row|side */
$url = '/product/' . rawurlencode($p['slug']);
$priceText = $p['price_qar'] === null ? 'Price on request' : null;
$price = $p['price_qar'] === null ? '' : money($p['price_qar']);
$actions = function () use ($p) { ?>
<button class="ca fav ghost" type="button" data-wish="<?= e($p['slug']) ?>" aria-pressed="false" aria-label="Add to favourites: <?= e($p['name']) ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg></button><button class="ca cart" type="button" data-quick-add="<?= e($p['slug']) ?>" aria-label="Add to cart: <?= e($p['name']) ?>"><svg class="pl" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4.5 8h15l-1.2 12.5H5.7L4.5 8Z"/><path d="M8.5 8V6.5a3.5 3.5 0 0 1 7 0V8"/></svg><svg class="ck" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12l5 5 9-10"/></svg><span class="vh lb">Add to cart</span></button>
<?php };
$priceLine = $priceText !== null ? '<b>' . e($priceText) . '</b>' : 'From <b>QAR ' . e($price) . '</b> / carton';
?>
<?php if ($style === 'grid'): ?>
<div class="pd"><div class="tile" style="aspect-ratio:1/1"><a class="cl" href="<?= e($url) ?>" tabindex="-1" aria-hidden="true"><img loading="lazy" decoding="async" alt="<?= e($p['name']) ?>" src="<?= e($p['image_path']) ?>"></a><?php if ($p['badge']): ?><span class="bg"><?= e($p['badge']) ?></span><?php endif ?><?php $actions() ?></div><div class="vr"><?php foreach ($p['sizes'] as $size): ?><span><?= e($size) ?></span><?php endforeach ?></div><a href="<?= e($url) ?>"><h4><?= e($p['name']) ?></h4></a><div class="pf"><p><?= $priceLine ?></p></div></div>
<?php elseif ($style === 'home'): ?>
<div class="np"><div class="ct sq"><a class="cl" href="<?= e($url) ?>" tabindex="-1" aria-hidden="true"><img loading="lazy" decoding="async" alt="<?= e($p['name']) ?>" src="<?= e($p['image_path']) ?>"></a><?php $actions() ?></div><a class="nt" href="<?= e($url) ?>"><div class="tg"><?php foreach (array_slice($p['sizes'], 0, 3) as $size): ?><i><?= e($size) ?></i><?php endforeach ?></div><h4><?= e($p['name']) ?></h4></a><div class="pf"><p><?= $priceLine ?></p></div></div>
<?php elseif ($style === 'mini'): ?>
<a href="<?= e($url) ?>" class="pt"><div class="tile" style="aspect-ratio:1/1"><img loading="lazy" decoding="async" alt="<?= e($p['name']) ?>" src="<?= e($p['image_path']) ?>"></div><h4><?= e($p['name']) ?></h4><p><?= $priceLine ?></p></a>
<?php elseif ($style === 'row'): ?>
<div class="rs"><a href="<?= e($url) ?>" class="t"><img loading="lazy" alt="" src="<?= e($p['image_path']) ?>"></a><a href="<?= e($url) ?>"><h4><?= e($p['name']) ?></h4><p><?= e(implode(', ', $p['sizes'])) ?></p></a><b><?= $priceText !== null ? 'On request' : 'QAR ' . e($price) ?></b><button class="add" data-add="<?= e($p['slug']) ?>">+ Add to request</button></div>
<?php else: ?>
<a href="<?= e($url) ?>" class="pr"><div class="tile"><img alt="" src="<?= e($p['image_path']) ?>"></div><div><h4><?= e($p['name']) ?></h4><p><?= e(implode(', ', $p['sizes'])) ?></p></div></a>
<?php endif ?>
