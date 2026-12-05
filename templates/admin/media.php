<?php /** @var array $rows, $counts; @var int $total, $pages, $page; @var string $kind, $q */
$qs = static function (array $over = []) use ($kind, $q): string {
    $query = http_build_query(array_filter($over + ['kind' => $kind === 'all' ? '' : $kind, 'q' => $q, 'page' => ''], static fn ($v) => $v !== '' && $v !== null));
    return '/admin/media' . ($query !== '' ? '?' . $query : '');
};
$size = static fn (int $b): string => $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB'; ?>
<p><small>Images and documents used across the site. Images are resized and saved as WebP. Documents can be PDF, Word, Excel, PowerPoint, CSV or text, up to 15 MB.</small></p>
<form method="post" action="/admin/media" enctype="multipart/form-data" class="card dropzone" data-dropzone style="max-width:none"><?= csrf_field($app) ?>
<strong>Upload files</strong><small>Drag files here, or choose them.</small>
<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,.pdf,.docx,.xlsx,.pptx,.csv,.txt" aria-label="Choose files to upload"><button>Upload</button></form>
<p class="tools" style="margin-top:20px">
<?php foreach (\Oslo\Data\Media::KINDS as $key => $label): ?><a href="<?= e($qs(['kind' => $key === 'all' ? '' : $key, 'page' => ''])) ?>"<?= $kind === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> (<?= (int) $counts[$key === 'all' ? 'all' : $key] ?>)</a><?php endforeach ?></p>
<form class="tools" method="get" action="/admin/media"><?php if ($kind !== 'all'): ?><input type="hidden" name="kind" value="<?= e($kind) ?>"><?php endif ?>
<input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by file name" aria-label="Search files"><button>Search</button></form>
<?php if (!$rows): ?><div class="card"><strong>No files</strong><small>Upload images and documents here.</small></div>
<?php else: ?>
<div class="media-grid">
<?php foreach ($rows as $m): ?>
<div class="card media-item">
<?php if ($m['kind'] === 'image'): ?><a href="<?= e($m['path']) ?>" target="_blank" rel="noopener"><img src="<?= e($m['path']) ?>" alt="" loading="lazy"></a>
<?php else: ?><a class="doc" href="<?= e($m['path']) ?>" target="_blank" rel="noopener"><?= admin_icon('pages') ?><span><?= e(strtoupper(pathinfo($m['path'], PATHINFO_EXTENSION))) ?></span></a><?php endif ?>
<strong title="<?= e($m['name']) ?>"><?= e($m['name']) ?></strong>
<small><?= e($size((int) $m['size'])) ?><?= $m['width'] ? ' · ' . (int) $m['width'] . '×' . (int) $m['height'] : '' ?> · <?= e(substr($m['created_at'], 0, 10)) ?></small>
<input type="text" readonly value="<?= e($m['path']) ?>" aria-label="File address" data-select>
<form method="post" action="/admin/media/<?= (int) $m['id'] ?>/delete" data-confirm="Delete this file? Pages that show it will lose it."><?= csrf_field($app) ?><button class="link">Delete</button></form>
</div>
<?php endforeach ?>
</div>
<p class="tools"><small><?= (($page - 1) * \Oslo\Data\Media::PER_PAGE + 1) ?>–<?= min($total, $page * \Oslo\Data\Media::PER_PAGE) ?> of <?= (int) $total ?></small>
<?php if ($page > 1): ?><a href="<?= e($qs(['page' => $page - 1])) ?>">Previous</a><?php endif ?><?php if ($page < $pages): ?><a href="<?= e($qs(['page' => $page + 1])) ?>">Next</a><?php endif ?></p>
<?php endif ?>
