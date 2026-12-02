<?php /** @var string $name, $label; optional $type, $value, $errors, $hint, $attrs */
$type ??= 'text'; $value ??= ''; $error = $errors[$name] ?? null; ?>
<label class="field"><span><?= e($label) ?></span>
<?php if ($type === 'textarea'): ?><textarea name="<?= e($name) ?>" rows="<?= (int) ($rows ?? 4) ?>" <?= $attrs ?? '' ?>><?= e($value) ?></textarea>
<?php else: ?><input type="<?= e($type) ?>" name="<?= e($name) ?>"<?= $type === 'password' || $type === 'file' ? '' : ' value="' . e($value) . '"' ?> <?= $attrs ?? '' ?>><?php endif ?>
<?php if (!empty($count)): ?><small data-count-for="<?= e($name) ?>" data-min="<?= (int) $count[0] ?>" data-max="<?= (int) $count[1] ?>"></small><?php endif ?>
<?php if (!empty($hint)): ?><small><?= e($hint) ?></small><?php endif ?>
<?php if ($error): ?><em class="err"><?= e($error) ?></em><?php endif ?></label>
