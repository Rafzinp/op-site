<?php /** @var array $switches, $values, $errors */ ?>
<p><small>Switch each automatic type on or off for the whole site. To change a single page, use Schema in the menu. Name, phone, email and address come from Business settings.</small></p>
<form method="post" action="/admin/schema/settings" class="card"><?= csrf_field($app) ?>
<h2 style="margin:0">Automatic schema</h2>
<div class="checks" style="display:grid;gap:4px">
<?php foreach ($switches as $name => $label): $field = str_replace('.', '_', $name); ?>
<label><input type="checkbox" name="<?= e($field) ?>" value="1"<?= ($values[$name] ?? '1') !== '0' ? ' checked' : '' ?>> <?= e($label) ?></label>
<?php endforeach ?></div>
<h2 style="margin:8px 0 0">Organization details</h2>
<?= $view->render('admin/_field', ['name' => 'schema_legal_name', 'label' => 'Legal name', 'value' => $values['schema.legal_name'] ?? '', 'errors' => $errors]) ?>
<?= $view->render('admin/_field', ['name' => 'schema_founded', 'label' => 'Founding year', 'value' => $values['schema.founded'] ?? '', 'errors' => $errors, 'hint' => 'For example 2011']) ?>
<?= $view->render('admin/_field', ['name' => 'schema_logo', 'label' => 'Logo address', 'value' => $values['schema.logo'] ?? '', 'errors' => $errors, 'hint' => 'Leave empty to use the site logo.']) ?>
<?= $view->render('admin/_field', ['name' => 'schema_profiles', 'label' => 'Profile links (one per line)', 'type' => 'textarea', 'value' => $values['schema.profiles'] ?? '', 'errors' => $errors, 'hint' => 'For example Instagram, LinkedIn, Facebook, YouTube or a business listing.']) ?>
<button>Save</button></form>
<p><a href="/admin/schema">Back to Schema</a></p>
