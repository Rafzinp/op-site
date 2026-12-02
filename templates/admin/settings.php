<?php /** @var string $screen, $action; @var ?string $note; @var array $fields, $values, $errors, $tabs; @var bool $hasPassword */ ?>
<?php if ($tabs): ?>
<nav class="tabs" aria-label="Settings sections">
<?php foreach ($tabs as $key => $label): ?><a href="/admin/settings/<?= e($key) ?>"<?= $key === $screen ? ' aria-current="true"' : '' ?>><?= e($label) ?></a><?php endforeach ?>
<a href="/admin/google">Google</a><a href="/admin/schema/settings">Schema</a>
</nav>
<?php endif ?>
<?php if (!empty($note)): ?><p><small><?= e($note) ?></small></p><?php endif ?>
<form method="post" action="<?= e($action) ?>" class="card"><?= csrf_field($app) ?>
<?php foreach ($fields as $name => $def):
    $label = $def[0]; $extra = $def[2] ?? []; $type = $extra['type'] ?? 'text'; $field = str_replace('.', '_', $name); $value = (string) ($values[$name] ?? ''); ?>
<?php if ($def[1] === 'toggle'): ?>
<div class="field"><label class="checks"><input type="checkbox" name="<?= e($field) ?>" value="1"<?= $value === '1' ? ' checked' : '' ?>> <strong><?= e($label) ?></strong></label><?php if (!empty($extra['hint'])): ?><small><?= e($extra['hint']) ?></small><?php endif ?></div>
<?php elseif ($type === 'select'): ?>
<label class="field"><span><?= e($label) ?></span><select name="<?= e($field) ?>"><?php foreach ($extra['options'] as $k => $text): ?><option value="<?= e($k) ?>"<?= $value === (string) $k ? ' selected' : '' ?>><?= e($text) ?></option><?php endforeach ?></select><?php if (!empty($errors[$field])): ?><em class="err"><?= e($errors[$field]) ?></em><?php endif ?></label>
<?php elseif ($type === 'secret'): ?>
<?= $view->render('admin/_field', ['name' => $field, 'label' => $label, 'type' => 'password', 'errors' => $errors, 'hint' => $hasPassword ? 'A password is saved. Type here only to replace it.' : 'Stored encrypted and never shown again.', 'attrs' => 'autocomplete="new-password"']) ?>
<?php else: ?>
<?= $view->render('admin/_field', ['name' => $field, 'label' => $label, 'type' => $type === 'textarea' ? 'textarea' : 'text', 'value' => $value, 'errors' => $errors, 'hint' => $extra['hint'] ?? null, 'rows' => $extra['rows'] ?? 4,
    'attrs' => !empty($extra['mono']) ? 'spellcheck="false" style="font-family:\'DM Mono\',monospace;font-size:13px"' : '']) ?>
<?php endif ?>
<?php endforeach ?>
<button>Save</button></form>
<?php if ($screen === 'email'): ?>
<form method="post" action="/admin/settings/email/test" style="margin-top:16px"><?= csrf_field($app) ?><button>Send a test email to me</button> <small>Uses the saved settings.</small></form>
<?php endif ?>
