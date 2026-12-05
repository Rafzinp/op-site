<?php /** @var array $rows, $counts, $builtIn; @var int $total, $pages, $page; @var string $status, $q */
$qs = static function (array $over = []) use ($status, $q): string {
    $query = http_build_query(array_filter($over + ['status' => $status === 'all' ? '' : $status, 'q' => $q, 'page' => ''], static fn ($v) => $v !== '' && $v !== null));
    return '/admin/pages' . ($query !== '' ? '?' . $query : '');
}; ?>
<p><small>The pages of your website. Add your own pages, and see how ready each page is for search. A page you add gets its own address, appears in the sitemap and can be linked from the menus.</small></p>
<p class="tools"><a class="button" href="/admin/pages/new"><?= admin_icon('plus') ?> New page</a>
<?php foreach (\Oslo\Data\SitePages::STATUSES as $key => $label): ?><a href="<?= e($qs(['status' => $key === 'all' ? '' : $key, 'page' => ''])) ?>"<?= $status === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> (<?= (int) $counts[$key] ?>)</a><?php endforeach ?></p>
<form class="tools" method="get" action="/admin/pages"><?php if ($status !== 'all'): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
<input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by title or address" aria-label="Search pages"><button>Search</button></form>
<?php if ($rows): ?>
<h2 style="margin-top:0">Your pages</h2>
<div class="scroll"><table><thead><tr><th>Page</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int) $r['id']; ?>
<tr><td><a href="/admin/pages/<?= $id ?>"><strong><?= e($r['title']) ?></strong></a><br><small>/<?= e($r['slug']) ?>.html</small></td>
<td><?= $r['deleted_at'] !== null ? 'In trash' : ($r['published'] ? 'Published' : 'Draft') ?></td>
<td style="white-space:nowrap"><?= e(substr($r['updated_at'], 0, 10)) ?></td>
<td style="white-space:nowrap"><?php if ($r['deleted_at'] === null): ?><a href="/admin/pages/<?= $id ?>">Edit</a> · <a href="/admin/sections?path=<?= e(rawurlencode("/{$r['slug']}.html")) ?>">Sections</a> · <a href="/<?= e($r['slug']) ?>.html" target="_blank" rel="noopener"><?= $r['published'] ? 'View' : 'Preview' ?></a> · <a href="/admin/seo/edit?path=<?= e(rawurlencode("/{$r['slug']}.html")) ?>">SEO</a>
 · <form method="post" action="/admin/pages/<?= $id ?>/trash" style="display:inline"><?= csrf_field($app) ?><button class="link">Trash</button></form>
<?php else: ?><form method="post" action="/admin/pages/<?= $id ?>/restore" style="display:inline"><?= csrf_field($app) ?><button class="link">Restore</button></form>
 · <form method="post" action="/admin/pages/<?= $id ?>/delete" style="display:inline" data-confirm="Delete this page for good? This cannot be undone."><?= csrf_field($app) ?><button class="link">Delete for good</button></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="tools"><small><?= (($page - 1) * \Oslo\Data\SitePages::PER_PAGE + 1) ?>–<?= min($total, $page * \Oslo\Data\SitePages::PER_PAGE) ?> of <?= (int) $total ?></small>
<?php if ($page > 1): ?><a href="<?= e($qs(['page' => $page - 1])) ?>">Previous</a><?php endif ?><?php if ($page < $pages): ?><a href="<?= e($qs(['page' => $page + 1])) ?>">Next</a><?php endif ?></p>
<?php elseif ($status === 'all' && $q === ''): ?>
<div class="card" style="margin-bottom:8px"><strong>No pages of your own yet</strong><small>Use New page to add one, for example Certifications, Delivery areas or How quotes work.</small></div>
<?php else: ?><div class="card" style="margin-bottom:8px"><strong>Nothing here</strong><small>No pages match.</small></div><?php endif ?>
<?php if ($builtIn): ?>
<h2>Built-in pages</h2>
<p><small>These keep their design, except Home, whose blocks you can change under Sections. Edit adds text at the top and bottom of a page and sets how it appears in search.</small></p>
<div class="scroll"><table><thead><tr><th>Page</th><th>Template</th><th>Search</th><th>SEO score</th><th></th></tr></thead><tbody>
<?php foreach ($builtIn as $r): ?><tr>
<td><a href="/admin/page-content?path=<?= e(rawurlencode($r['path'])) ?>"><strong><?= e($r['label']) ?></strong></a><?= !empty($r['edited']) ? ' <span class="pill">Text added</span>' : '' ?><br><small><?= e($r['view']) ?></small></td>
<td><?= e($r['template']) ?></td>
<td><?= $r['indexable'] ? 'Indexed' : 'Hidden from Google' ?></td>
<td><span class="pill <?= $r['score'] === $r['of'] ? 'good' : ($r['score'] < 3 ? 'bad' : '') ?>"><?= (int) $r['score'] ?>/<?= (int) $r['of'] ?></span></td>
<td style="white-space:nowrap"><a href="/admin/page-content?path=<?= e(rawurlencode($r['path'])) ?>">Edit</a> · <a href="/admin/sections?path=<?= e(rawurlencode($r['path'])) ?>">Sections</a> · <a href="/admin/seo/edit?path=<?= e(rawurlencode($r['path'])) ?>">SEO</a> · <a href="/admin/schema/edit?path=<?= e(rawurlencode($r['path'])) ?>">Schema</a> · <a href="<?= e($r['view']) ?>" target="_blank" rel="noopener">View</a></td>
</tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
