<?php /** @var array $rows, $counts, $categories; @var int $total, $pages, $page, $category; @var string $status, $q */
$qs = static function (array $over = []) use ($status, $q, $category): string {
    $query = http_build_query(array_filter($over + ['status' => $status === 'all' ? '' : $status, 'q' => $q, 'category' => $category ?: '', 'page' => ''], static fn ($v) => $v !== '' && $v !== null));
    return '/admin/products' . ($query !== '' ? '?' . $query : '');
}; ?>
<p><small>The catalogue shown on the Products pages. Drafts and the trash never appear on the website.</small></p>
<p class="tools"><a class="button" href="/admin/products/new"><?= admin_icon('plus') ?> New product</a><a class="button" href="/admin/products/export">Export CSV</a>
<?php foreach (\Oslo\Data\Products::STATUSES as $key => $label): ?><a href="<?= e($qs(['status' => $key === 'all' ? '' : $key, 'page' => ''])) ?>"<?= $status === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> (<?= (int) $counts[$key] ?>)</a><?php endforeach ?></p>
<form class="tools" method="get" action="/admin/products">
<?php if ($status !== 'all'): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
<input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or SKU" aria-label="Search products">
<select name="category" aria-label="Category"><option value="">All categories</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $category === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach ?></select>
<button>Filter</button></form>
<form method="post" action="/admin/products/bulk"><?= csrf_field($app) ?><input type="hidden" name="status" value="<?= e($status) ?>">
<div class="tools"><select name="action" aria-label="Bulk action"><option value="">Bulk action…</option>
<?php if ($status === 'trash'): ?><option value="restore">Restore as drafts</option><option value="delete">Delete for good</option>
<?php else: ?><option value="publish">Publish</option><option value="unpublish">Move to drafts</option><option value="trash">Move to trash</option><?php endif ?></select><button>Apply</button></div>
<div class="scroll"><table><thead><tr><th><input type="checkbox" data-select-all aria-label="Select all products"></th><th>Product</th><th>SKU</th><th>Category</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $p): $id = (int) $p['id']; ?>
<tr><td><input type="checkbox" name="ids[]" value="<?= $id ?>" data-row-select aria-label="Select <?= e($p['name']) ?>"></td>
<td><div style="display:flex;gap:12px;align-items:center"><img src="<?= e($p['image_path']) ?>" alt="" loading="lazy"><span><a href="/admin/products/<?= $id ?>"><?= e($p['name']) ?></a><?php if ($p['badge']): ?> <span class="pill"><?= e($p['badge']) ?></span><?php endif ?><?php if ($p['show_latest']): ?> <span class="pill">Latest</span><?php endif ?></span></div></td>
<td><?= e($p['sku'] ?? '') ?></td><td><?= e($p['category_name'] ?? '') ?></td>
<td><?= $p['deleted_at'] !== null ? 'In trash' : ($p['published'] ? 'Published' : 'Draft') ?></td>
<td style="white-space:nowrap"><?= e(substr($p['updated_at'], 0, 10)) ?></td>
<td style="white-space:nowrap">
<?php if ($p['deleted_at'] === null): ?><a href="/admin/products/<?= $id ?>">Edit</a><?php if ($p['published']): ?> · <a href="/product/<?= e($p['slug']) ?>" target="_blank" rel="noopener">View</a><?php endif ?>
 · <button class="link" formaction="/admin/products/<?= $id ?>/duplicate">Copy</button> · <button class="link" formaction="/admin/products/<?= $id ?>/trash">Trash</button>
<?php else: ?><button class="link" formaction="/admin/products/<?= $id ?>/restore">Restore</button><?php endif ?></td></tr>
<?php endforeach ?><?php if (!$rows): ?><tr><td colspan="7">No products found.</td></tr><?php endif ?></tbody></table></div></form>
<p class="tools"><small><?= $total ? (($page - 1) * \Oslo\Data\Products::PER_PAGE_ADMIN + 1) . '–' . min($total, $page * \Oslo\Data\Products::PER_PAGE_ADMIN) . ' of ' . $total : '0 products' ?></small>
<?php if ($page > 1): ?><a href="<?= e($qs(['page' => $page - 1])) ?>">Previous</a><?php endif ?><?php if ($page < $pages): ?><a href="<?= e($qs(['page' => $page + 1])) ?>">Next</a><?php endif ?></p>
