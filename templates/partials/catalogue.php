<?php
/** @var \Oslo\Data\ProductQuery $query; @var array $result; @var array $facets */
$active = $query->category !== null || $query->materials || $query->types;
$link = static fn (array $params): string => '/products.html' . ($params ? '?' . http_build_query($params) : '');
?>
<form class="pad cat-form" method="get" action="/products.html">
<div class="cat-bar"><div class="sx-box page-search"><input type="search" name="q" value="<?= e($query->q) ?>" placeholder="Search products" aria-label="Search products" autocomplete="off"></div>
<span class="mono" role="status"><?= (int) $result['total'] ?> product<?= $result['total'] === 1 ? '' : 's' ?></span>
<label class="cat-sort">Sort by <select name="sort"><?php foreach (\Oslo\Data\ProductQuery::SORTS as $key => [$label]): ?><option value="<?= e($key) ?>"<?= $query->sort === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label></div>
<div class="cat-layout">
<details class="filters"<?= $active ? ' open' : '' ?>><summary>Filters</summary>
<?php if ($facets['categories']): ?><fieldset><legend>Category</legend><label><input type="radio" name="category" value=""<?= $query->category === null ? ' checked' : '' ?>><span>All products</span></label>
<?php foreach ($facets['categories'] as $c): ?><label><input type="radio" name="category" value="<?= e($c['slug']) ?>"<?= $query->category === $c['slug'] ? ' checked' : '' ?>><span><?= e($c['name']) ?></span><em><?= (int) $c['n'] ?></em></label><?php endforeach ?></fieldset><?php endif ?>
<?php foreach (['materials' => ['Material', 'material', $query->materials], 'types' => ['Type', 'type', $query->types]] as $group => [$legend, $param, $chosen]): if (!$facets[$group]) { continue; } ?>
<fieldset><legend><?= e($legend) ?></legend><?php foreach ($facets[$group] as $f): ?><label><input type="checkbox" name="<?= e($param) ?>[]" value="<?= (int) $f['id'] ?>"<?= in_array((int) $f['id'], $chosen, true) ? ' checked' : '' ?>><span><?= e($f['name']) ?></span><em><?= (int) $f['n'] ?></em></label><?php endforeach ?></fieldset>
<?php endforeach ?>
<button class="btn b-d" type="submit">Apply</button><?php if ($active || $query->q !== ''): ?> <a href="/products.html">Clear all</a><?php endif ?>
</details>
<div id="results">
<?php if (!$result['items']): ?><p class="cat-empty">No products match. <a href="/products.html">Show all products</a>.</p><?php endif ?>
<div class="g g-p" style="display:grid;--cols:repeat(3,1fr);gap:36px 20px"><?php foreach ($result['items'] as $p) { echo $view->render('partials/product-card', ['p' => $p, 'style' => 'grid']); } ?></div>
<?php if ($result['hasMore']): ?><p class="cat-more"><a class="btn b-o" id="load-more" href="<?= e($link($query->params(['page' => $query->page + 1]))) ?>">Load more products</a></p><?php endif ?>
</div></div></form>
