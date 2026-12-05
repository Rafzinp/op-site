<?php /** @var array $rows, $modes, $counts; @var string $tab, $q */ ?>
<p><small>Structured data (JSON-LD) helps Google understand your pages and show rich results.</small></p>
<p class="tools"><a class="button" href="/admin/schema/settings">Schema settings</a>
<a href="/admin/schema"<?= $tab === 'pages' ? ' aria-current="page"' : '' ?>>Pages (<?= (int) $counts['pages'] ?>)</a>
<a href="/admin/schema?tab=products"<?= $tab === 'products' ? ' aria-current="page"' : '' ?>>Products (<?= (int) $counts['products'] ?>)</a></p>
<form method="get" action="/admin/schema" class="tools"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by title…" aria-label="Search by title"><button>Search</button></form>
<div class="scroll"><table><thead><tr><th>Title</th><th>Schema</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $path => $entry): $mode = $modes[$path]['schema_mode'] ?? 'auto'; ?>
<tr><td><strong><?= e($entry['label']) ?></strong><br><small><?= e($path) ?></small></td><td><?= e(\Oslo\Admin\SchemaController::MODES[$mode][0]) ?></td>
<td><a href="/admin/schema/edit?path=<?= e(rawurlencode($path)) ?>">Edit</a></td></tr>
<?php endforeach ?>
<?php if (!$rows): ?><tr><td colspan="3"><small>Nothing matches.</small></td></tr><?php endif ?>
</tbody></table></div>
