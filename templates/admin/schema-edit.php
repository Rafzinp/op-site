<?php /** @var string $path, $auto; @var array $entry, $values, $errors */ ?>
<p><small><?= e($entry['kind']) ?> · <?= e($path) ?> · Choose what search engines read on this page.</small></p>
<form method="post" action="/admin/schema/edit" class="card"><?= csrf_field($app) ?>
<input type="hidden" name="path" value="<?= e($path) ?>">
<fieldset><legend>Schema mode</legend><div class="checks" style="display:grid;gap:8px">
<?php foreach (\Oslo\Admin\SchemaController::MODES as $key => [$label, $hint]): ?>
<label><input type="radio" name="mode" value="<?= e($key) ?>"<?= $values['mode'] === $key ? ' checked' : '' ?>> <span><strong><?= e($label) ?></strong> <small>· <?= e($hint) ?></small></span></label>
<?php endforeach ?></div></fieldset>
<?= $view->render('admin/_field', ['name' => 'custom', 'label' => 'Custom JSON-LD (used only when the mode is Custom)', 'type' => 'textarea', 'value' => $values['custom'], 'errors' => $errors, 'hint' => 'One object or a list. Every object needs an "@type", for example LocalBusiness. It must be valid JSON.', 'rows' => 10, 'attrs' => 'spellcheck="false" style="font-family:\'DM Mono\',monospace;font-size:13px"']) ?>
<button>Save</button></form>
<h2>Automatic output</h2>
<?php if ($auto === '' || $auto === '[]'): ?><p><small>The automatic schema writes nothing for this page.</small></p>
<?php else: ?><pre class="card" style="overflow:auto;font:13px/1.5 'DM Mono',monospace;max-width:none;white-space:pre"><?= e($auto) ?></pre><?php endif ?>
<p><a href="/admin/schema">Back to Schema</a></p>
