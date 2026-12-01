<?php /** @var array $p; @var callable-string $none */ $price = $p['price_qar'] === null ? null : (float) $p['price_qar']; ?>
<main id="main">
<div class="pad" style="padding-top:20px"><span class="mono"><a href="/products.html">Shop</a><?php if ($p['category_name']): ?> / <a href="/products.html?category=<?= e(rawurlencode($p['category_slug'])) ?>"><?= e($p['category_name']) ?></a><?php endif ?> / <?= e($p['name']) ?></span></div>
<div class="pad g g-wide" style="display:grid;--cols:1.05fr 1fr;gap:56px;margin-top:24px;align-items:start">
<div><div class="tile" style="aspect-ratio:1/1;border-radius:28px;position:relative"><?php if ($p['badge']): ?><span class="mono badge"><?= e($p['badge']) ?></span><?php endif ?><img alt="<?= e($p['name']) ?>" src="<?= e($p['image_path']) ?>" style="padding:14%"></div></div>
<div data-product="<?= e($p['slug']) ?>" data-price="<?= $price === null ? '' : e((string) $price) ?>">
<?php if ($p['category_name']): ?><span class="mono"><?= e($p['category_name']) ?></span><?php endif ?>
<h1 class="prod-title"><?= e($p['name']) ?></h1>
<?php if ($p['sku']): ?><p class="mu" style="font-size:14px;margin-top:10px">SKU <?= e($p['sku']) ?></p><?php endif ?>
<?php if ($p['short_description'] !== ''): ?><p class="mu" style="font-size:14px;line-height:1.65;margin-top:20px;max-width:470px"><?= e($p['short_description']) ?></p><?php endif ?>
<div class="prod-price"><?php if ($price === null): ?><span>Price on request</span><?php else: ?><span>QAR <?= e(money($p['price_qar'])) ?></span><small class="mu">/ carton<?php if ($p['pack_quantity']): ?> of <?= e(number_format((int) $p['pack_quantity'])) ?> · about QAR <?= e(number_format($price / (int) $p['pack_quantity'], 2)) ?> each<?php endif ?></small><?php endif ?></div>
<?php foreach (['size' => ['Size', $p['sizes']], 'option' => ['Lid', $p['options']]] as $key => [$label, $choices]): if (!$choices) { continue; } ?>
<div class="opt" style="margin-top:20px" data-group="<?= e($key) ?>"><span class="mono"><?= e($label) ?></span><div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px"><?php foreach ($choices as $i => $choice): ?><button type="button" class="pill<?= $i === 0 ? ' on' : '' ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>"><?= e($choice) ?></button><?php endforeach ?></div></div>
<?php endforeach ?>
<div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:28px;align-items:center"><div class="qty"><button type="button" data-step="-1" aria-label="Fewer cartons">−</button><b data-qty aria-live="polite">1</b><button type="button" data-step="1" aria-label="More cartons">+</button></div><button type="button" class="btn b-d add" data-product-add>+ Add to request<?php if ($price !== null): ?> · est. QAR <span data-estimate><?= e(money($p['price_qar'])) ?></span><?php endif ?></button></div>
</div></div>
<?php if ($p['specs']): ?><div class="pad g g-wide" style="display:grid;--cols:1fr 1.2fr;gap:56px;margin-top:100px"><div><h2 class="l">Specifications</h2><p class="mu" style="font-size:14px;line-height:1.65;margin-top:20px;max-width:340px">Need a different size, colour or print? <a href="/request-for-quote.html" style="text-decoration:underline">Ask our team for a custom run.</a></p></div><div style="border-top:1px solid var(--ink)"><?php foreach ($p['specs'] as $spec): ?><div class="sr"><span><?= e($spec['label']) ?></span><span><?= e($spec['value']) ?></span></div><?php endforeach ?></div></div><?php endif ?>
<?php if ($p['related']): ?><div class="pad" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-top:100px"><h2 class="l">You may also need</h2><a class="btn b-d" href="/products.html">Shop all →</a></div>
<div class="pad g g-p" style="display:grid;--cols:repeat(4,1fr);gap:20px;margin-top:28px"><?php foreach ($p['related'] as $r) { echo $view->render('partials/product-card', ['p' => $r, 'style' => 'mini']); } ?></div><?php endif ?>
</main>
