<?php $field = fn (string $name, string $label, array $more = []) => $view->render('admin/_field', $more + ['name' => $name, 'label' => $label, 'value' => is_array($p[$name] ?? null) ? '' : (string) ($p[$name] ?? ''), 'errors' => $errors]);
$select = function (string $name, string $label, array $rows) use ($p, $errors) { ?>
<label class="field"><span><?= e($label) ?></span><select name="<?= e($name) ?>"><option value="">None</option><?php foreach ($rows as $row): ?><option value="<?= (int) $row['id'] ?>"<?= (string) $p[$name] === (string) $row['id'] ? ' selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach ?></select><?php if (isset($errors[$name])): ?><em class="err"><?= e($errors[$name]) ?></em><?php endif ?></label>
<?php }; ?>
<form method="post" enctype="multipart/form-data" class="card" action="/admin/products/<?= $p['id'] ? (int) $p['id'] : 'new' ?>"><?= csrf_field($app) ?>
<?= $field('name', 'Name') ?>
<?= $field('slug', 'Web address', ['hint' => $p['id'] ? 'The page is /product/' . ($p['slug'] ?: '…') . '. If you change it, the old address redirects to the new one.' : 'Leave empty to make it from the name. Lowercase letters, numbers and hyphens.', 'attrs' => 'autocomplete="off" spellcheck="false"']) ?>
<div class="two"><?= $field('subtitle', 'Subtitle', ['hint' => 'Shown under the name on the product page.']) ?><?= $field('brand', 'Brand') ?></div>
<div class="two"><?php $select('category_id', 'Category', $categories); $select('material_id', 'Material', $materials) ?></div>
<fieldset><legend>Types</legend><div class="checks"><?php foreach ($types as $t): ?><label><input type="checkbox" name="types[]" value="<?= (int) $t['id'] ?>"<?= in_array((int) $t['id'], $p['types'], true) ? ' checked' : '' ?>><?= e($t['name']) ?></label><?php endforeach ?><?php if (!$types): ?><small>Add types under Materials &amp; types.</small><?php endif ?></div></fieldset>
<?php if ($p['image_path']): ?><img src="<?= e($p['image_path']) ?>" alt="Current image" width="120" height="120" style="object-fit:contain"><?php endif ?>
<?php if ($p['gallery']): ?><fieldset><legend>Extra images (untick to remove)</legend><div class="checks"><?php foreach ($p['gallery'] as $g): ?><label><input type="checkbox" name="keep_gallery[]" value="<?= e($g) ?>" checked><img src="<?= e($g) ?>" alt="" width="64" height="64" style="object-fit:contain"></label><?php endforeach ?></div></fieldset><?php endif ?>
<?= $field('gallery[]', 'Add extra images', ['type' => 'file', 'errors' => ['gallery[]' => $errors['gallery'] ?? null], 'hint' => 'Up to 8 in total. JPG, PNG or WebP, up to 8 MB each.', 'attrs' => 'multiple accept="image/jpeg,image/png,image/webp"']) ?>
<?= $field('image', 'Main image', ['type' => 'file', 'hint' => 'JPG, PNG or WebP, up to 8 MB.', 'attrs' => 'accept="image/jpeg,image/png,image/webp"']) ?>
<div class="two"><?= $field('price', 'Price per carton (QAR)', ['hint' => 'Blank shows "Price on request".', 'attrs' => 'inputmode="decimal"']) ?><?= $field('pack_quantity', 'Pieces per carton', ['attrs' => 'inputmode="numeric"']) ?></div>
<div class="two"><?= $field('badge', 'Badge', ['hint' => 'For example New or Compostable.']) ?><?= $field('sku', 'SKU') ?></div>
<?= $field('short_description', 'Short description', ['type' => 'textarea', 'hint' => 'Best at 40 to 60 words: it also becomes the search description when you leave that empty.']) ?>
<?= $field('about_note', 'About this item (short note)', ['hint' => 'Shown in a grey box under the description.']) ?>
<div class="two"><?= $field('sizes', 'Sizes', ['type' => 'textarea', 'hint' => 'One per line.']) ?><?= $field('options', 'Lid options', ['type' => 'textarea', 'hint' => 'One per line.']) ?></div>
<?= $field('specs', 'Specifications', ['type' => 'textarea', 'hint' => 'One per line, as "Label: value".']) ?>
<?= $field('highlights', 'Highlights', ['type' => 'textarea', 'hint' => 'One short point per line, shown as a bullet list.']) ?>
<?= $field('description', 'Description', ['type' => 'textarea', 'rows' => 8, 'hint' => 'Longer text for the product page. Blank lines start a new paragraph.']) ?>
<?= $field('faqs', 'Questions and answers', ['type' => 'textarea', 'rows' => 8, 'hint' => 'Question on one line, answer on the next lines, a blank line between questions. Shown on the page and sent to Google as FAQ data.']) ?>
<label class="field"><span>Related products</span><select name="related[]" multiple size="6"><?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>"<?= in_array((int) $o['id'], $p['related'], true) ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach ?></select></label>
<div class="checks"><label><input type="checkbox" name="published" value="1"<?= $p['published'] ? ' checked' : '' ?>> Published (untick to keep it as a draft)</label>
<label><input type="checkbox" name="show_latest" value="1"<?= $p['show_latest'] ? ' checked' : '' ?>> Show in the latest products on the home page</label></div>
<h2 style="margin:8px 0 0">Search appearance</h2>
<div class="serp" data-serp data-default-title="<?= e($p['name'] !== '' ? $p['name'] . \Oslo\Site\Seo::SUFFIX : '') ?>" data-default-description="<?= e(mb_substr($p['short_description'], 0, 160)) ?>">
<span class="serp-url">oslopack.com › product › <?= e($p['slug'] ?: '…') ?></span><span class="serp-title" data-serp-title></span><span class="serp-desc" data-serp-description></span></div>
<?= $field('meta_title', 'Search title', ['hint' => 'Leave empty to use the name followed by "| oslopack".', 'count' => [30, 60], 'attrs' => 'maxlength="70"']) ?>
<?= $field('meta_description', 'Search description', ['type' => 'textarea', 'hint' => 'Leave empty to use the start of the short description.', 'count' => [120, 160], 'attrs' => 'maxlength="300"']) ?>
<strong>Search readiness <?= count(array_filter(array_column($checks, 1))) ?>/<?= count($checks) ?></strong>
<?= $view->render('admin/_checklist', ['checks' => $checks]) ?>
<button>Save product</button></form>
<?php if ($p['id']): ?><form method="post" action="/admin/products/<?= (int) $p['id'] ?>/delete" data-confirm="Delete this product for good? This cannot be undone. To keep it, use Trash on the products list instead." style="margin-top:16px"><?= csrf_field($app) ?><button class="danger">Delete product for good</button></form><?php endif ?>
