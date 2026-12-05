<?php /** @var string $q; @var array $result; @var array $facets */ ?>
<main id="main"><div class="pad search-page">
<h1 class="t">Search products</h1>
<form class="sb" method="get" action="/search.html" role="search"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search products" aria-label="Search products" autocomplete="off"><button class="btn b-d">Search</button></form>
<div class="sg g g-wide" style="display:grid;--cols:230px 1fr;gap:44px;margin-top:28px">
<div><?php if ($facets['categories']): ?><span class="mono">Categories</span><div style="margin-top:8px"><?php foreach ($facets['categories'] as $c): ?><a class="cr" href="/products.html?category=<?= e(rawurlencode($c['slug'])) ?>"><span><?= e($c['name']) ?></span><em><?= (int) $c['n'] ?></em></a><?php endforeach ?></div><?php endif ?></div>
<div><span class="mono" role="status">Products · <?= (int) $result['total'] ?> result<?= $result['total'] === 1 ? '' : 's' ?></span>
<div id="rl" style="margin-top:10px"><?php foreach ($result['items'] as $p) { echo $view->render('partials/product-card', ['p' => $p, 'style' => 'row']); } ?></div>
<?php if (!$result['items']): ?><p style="padding:18px 0;color:var(--muted)">No results. Try a different word, or <a href="/products.html" style="text-decoration:underline">browse all products</a>.</p><?php endif ?>
<?php if ($result['hasMore']): ?><p style="margin-top:18px"><a class="btn b-o" href="/products.html?<?= e(http_build_query(['q' => $q])) ?>">See all <?= (int) $result['total'] ?> results</a></p><?php endif ?>
</div></div></div></main>
