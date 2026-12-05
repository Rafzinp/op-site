<?php /** @var string $path, $label; @var array $sections, $types, $errors, $images; @var bool $unsaved, $builtIn */
$home = $path === '/index.html';
$view_url = \Oslo\Site\Seo::canonicalPath($path); ?>
<p><small><strong><?= e($label) ?></strong> · <?= e($view_url) ?>. <?= $home ? 'These are the blocks of the home page.' : ($builtIn ? 'The design of this page stays as it is; your sections go above or below it.' : 'These sections follow the page text.') ?> Lists take one item per line, with parts separated by |.</small></p>
<?php if (!empty($errors['form'])): ?><p class="err" role="alert"><?= e($errors['form']) ?></p><?php elseif ($errors): ?><p class="err" role="alert">Check the marked fields. Nothing was saved.</p><?php elseif ($unsaved): ?><p class="ok" role="status">Not saved yet. Choose Save when you are done.</p><?php endif ?>
<datalist id="media-images"><?php foreach ($images as $i): ?><option value="<?= e($i['path']) ?>"><?= e($i['name']) ?></option><?php endforeach ?></datalist>
<form method="post" action="/admin/sections" style="max-width:860px"><?= csrf_field($app) ?><input type="hidden" name="path" value="<?= e($path) ?>">
<button name="do" value="save" hidden>Save</button>
<?php foreach (array_values($sections) as $n => $s): [$name, $fields] = $types[$s['type']]; $fixed = !isset(\Oslo\Site\Sections::TYPES[$s['type']]); ?>
<details class="card sec-card" style="max-width:none"<?= $unsaved || !$fixed || array_filter(array_keys($errors), static fn ($k) => (int) $k === $n && $k !== 'form') ? ' open' : '' ?>><summary><strong><?= e($name) ?></strong><?= $s['visible'] ? '' : ' (hidden)' ?></summary>
<input type="hidden" name="s[<?= $n ?>][type]" value="<?= e($s['type']) ?>">
<?php if (!empty($errors[(string) $n])): ?><em class="err"><?= e($errors[(string) $n]) ?></em><?php endif ?>
<div class="tools"><label class="checks"><input type="checkbox" name="s[<?= $n ?>][visible]" value="1"<?= $s['visible'] ? ' checked' : '' ?>> Show on the page</label>
<?php if ($builtIn && !$home): ?><label class="checks">Position <select name="s[<?= $n ?>][place]"><option value="top"<?= $s['place'] === 'top' ? ' selected' : '' ?>>Top of the page</option><option value="bottom"<?= $s['place'] === 'bottom' ? ' selected' : '' ?>>Bottom of the page</option></select></label><?php endif ?>
<button name="do" value="up:<?= $n ?>" aria-label="Move <?= e($name) ?> up">↑</button><button name="do" value="down:<?= $n ?>" aria-label="Move <?= e($name) ?> down">↓</button>
<?php if (!$fixed): ?><button class="danger" name="do" value="remove:<?= $n ?>">Remove</button><?php endif ?></div>
<?php foreach ($fields as $key => $field): $id = "s[$n][data][$key]"; $value = (string) ($s['data'][$key] ?? ''); $error = $errors["$n.$key"] ?? null; ?>
<label class="field"><span><?= e($field[0]) ?></span>
<?php if (in_array($field[1], ['multi', 'rich', 'list'], true)): ?><textarea name="<?= e($id) ?>" rows="<?= $field[1] === 'multi' ? 3 : 7 ?>"><?= e($value) ?></textarea>
<?php else: ?><input type="text" name="<?= e($id) ?>" value="<?= e($value) ?>"<?= $field[1] === 'image' ? ' list="media-images" autocomplete="off" spellcheck="false"' : '' ?>><?php endif ?>
<?php if ($field[1] === 'rich'): ?><small>Blank line between paragraphs. ## Heading, - bullet, **bold**, *italic*, [link text](/page).</small><?php elseif ($field[1] === 'image'): ?><small>Pick from the list or paste a path. Upload new pictures in the <a href="/admin/media" target="_blank">Media library</a>.</small><?php endif ?>
<?php if ($error): ?><em class="err"><?= e($error) ?></em><?php endif ?></label>
<?php endforeach ?></details>
<?php endforeach ?>
<?php if (!$sections): ?><p>No sections yet.</p><?php endif ?>
<div class="tools"><select name="add" aria-label="Kind of section"><?php foreach (\Oslo\Site\Sections::TYPES as $key => $t): ?><option value="<?= e($key) ?>"><?= e($t[0]) ?></option><?php endforeach ?></select><button name="do" value="add">+ Add section</button></div>
<div class="tools"><button name="do" value="save">Save and publish</button><button formaction="/admin/preview/sections" formtarget="_blank">Preview</button></div></form>
<p style="margin-top:16px"><a href="/admin/pages">Back to Pages</a> · <a href="<?= e($view_url) ?>" target="_blank" rel="noopener">View on the website</a></p>
<?php if ($home): ?><form method="post" action="/admin/sections" data-confirm="Put the original home page back? Your changes to its sections will be lost."><?= csrf_field($app) ?><input type="hidden" name="path" value="<?= e($path) ?>"><button class="danger" name="do" value="reset">Restore the original home page</button></form><?php endif ?>
