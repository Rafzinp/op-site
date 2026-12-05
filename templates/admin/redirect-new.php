<?php /** @var array $values, $errors */ ?>
<form method="post" action="/admin/redirects/new" class="card"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'from', 'label' => 'Old address', 'value' => $values['from'], 'errors' => $errors, 'hint' => 'Only the path, for example /old-page', 'attrs' => 'placeholder="/old-page"']) ?>
<?= $view->render('admin/_field', ['name' => 'to', 'label' => 'New address', 'value' => $values['to'], 'errors' => $errors, 'hint' => 'A path like /products.html or a full https:// address', 'attrs' => 'placeholder="/new-page"']) ?>
<label class="field"><span>Type</span><select name="code"><?php foreach (\Oslo\Data\Redirects::CODES as $code => $label): ?><option value="<?= $code ?>"<?= (int) $values['code'] === $code ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
<?php if (!empty($errors['code'])): ?><em class="err"><?= e($errors['code']) ?></em><?php endif ?></label>
<button>Save</button></form>
<p><a href="/admin/redirects">Back to Redirects</a></p>
