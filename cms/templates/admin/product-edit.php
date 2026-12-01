<?php $field = fn (string $name, string $label, array $more = []) => $view->render('admin/_field', $more + ['name' => $name, 'label' => $label, 'value' => (string) ($p[$name] ?? ''), 'errors' => $errors]);
$select = function (string $name, string $label, array $rows) use ($p, $errors) { ?>
<label class="field"><span><?= e($label) ?></span><select name="<?= e($name) ?>"><option value="">None</option><?php foreach ($rows as $row): ?><option value="<?= (int) $row['id'] ?>"<?= (string) $p[$name] === (string) $row['id'] ? ' selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach ?></select><?php if (isset($errors[$name])): ?><em class="err"><?= e($errors[$name]) ?></em><?php endif ?></label>
<?php }; ?>
<form method="post" enctype="multipart/form-data" class="card" action="/admin/products/<?= $p['id'] ? (int) $p['id'] : 'new' ?>"><?= csrf_field($app) ?>
<?= $field('name', 'Name') ?>
<div class="two"><?php $select('category_id', 'Category', $categories); $select('material_id', 'Material', $materials) ?></div>
<fieldset><legend>Types</legend><div class="checks"><?php foreach ($types as $t): ?><label><input type="checkbox" name="types[]" value="<?= (int) $t['id'] ?>"<?= in_array((int) $t['id'], $p['types'], true) ? ' checked' : '' ?>><?= e($t['name']) ?></label><?php endforeach ?><?php if (!$types): ?><small>Add types under Materials &amp; types.</small><?php endif ?></div></fieldset>
<?php if ($p['image_path']): ?><img src="<?= e($p['image_path']) ?>" alt="Current image" width="120" height="120" style="object-fit:contain"><?php endif ?>
<?= $field('image', 'Image', ['type' => 'file', 'hint' => 'JPG, PNG or WebP, up to 8 MB.', 'attrs' => 'accept="image/jpeg,image/png,image/webp"']) ?>
<div class="two"><?= $field('price', 'Price per carton (QAR)', ['hint' => 'Blank shows "Price on request".', 'attrs' => 'inputmode="decimal"']) ?><?= $field('pack_quantity', 'Pieces per carton', ['attrs' => 'inputmode="numeric"']) ?></div>
<div class="two"><?= $field('badge', 'Badge', ['hint' => 'For example New or Compostable.']) ?><?= $field('sku', 'SKU') ?></div>
<?= $field('short_description', 'Short description', ['type' => 'textarea']) ?>
<div class="two"><?= $field('sizes', 'Sizes', ['type' => 'textarea', 'hint' => 'One per line.']) ?><?= $field('options', 'Lid options', ['type' => 'textarea', 'hint' => 'One per line.']) ?></div>
<?= $field('specs', 'Specifications', ['type' => 'textarea', 'hint' => 'One per line, as "Label: value".']) ?>
<label class="field"><span>Related products</span><select name="related[]" multiple size="6"><?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>"<?= in_array((int) $o['id'], $p['related'], true) ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach ?></select></label>
<label><input type="checkbox" name="published" value="1"<?= $p['published'] ? ' checked' : '' ?>> Published</label>
<button>Save product</button></form>
<?php if ($p['id']): ?><form method="post" action="/admin/products/<?= (int) $p['id'] ?>/delete" data-confirm="Delete this product? This cannot be undone." style="margin-top:16px"><?= csrf_field($app) ?><button class="danger">Delete product</button></form><?php endif ?>
