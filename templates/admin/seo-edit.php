<?php /** @var string $path; @var array $entry, $values, $errors */ ?>
<p><small><?= e($entry['kind']) ?> · <?= e($path) ?></small></p>
<form method="post" action="/admin/seo/edit" class="card"><?= csrf_field($app) ?>
<input type="hidden" name="path" value="<?= e($path) ?>">
<?= $view->render('admin/_field', ['name' => 'title', 'label' => 'Title', 'value' => $values['title'], 'errors' => $errors, 'hint' => 'Leave empty to use: ' . $entry['title'], 'count' => [30, 60], 'attrs' => 'maxlength="70"']) ?>
<?= $view->render('admin/_field', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'value' => $values['description'], 'errors' => $errors, 'hint' => 'Leave empty to use: ' . $entry['description'], 'count' => [120, 160], 'attrs' => 'maxlength="300"']) ?>
<?= $view->render('admin/_field', ['name' => 'image', 'label' => 'Link-preview image', 'value' => $values['image'], 'errors' => $errors, 'hint' => 'Shown when the page is shared on WhatsApp, Facebook, LinkedIn or X. Leave empty to use the default image.']) ?>
<label class="checks"><input type="checkbox" name="noindex" value="1"<?= $values['noindex'] ? ' checked' : '' ?>> Hide this page from Google and other search engines</label>
<button>Save</button></form>
<h2>Search readiness <?= count(array_filter(array_column($checks, 1))) ?>/<?= count($checks) ?></h2>
<?= $view->render('admin/_checklist', ['checks' => $checks]) ?>
<p><a href="/admin/seo">Back to Page SEO</a></p>
