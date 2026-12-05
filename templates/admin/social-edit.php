<?php /** @var array $l, $errors */
$field = fn (string $name, string $label, array $more = []) => $view->render('admin/_field', $more + ['name' => $name, 'label' => $label, 'value' => (string) ($l[$name] ?? ''), 'errors' => $errors]); ?>
<form method="post" action="/admin/social/<?= $l['id'] ? (int) $l['id'] : 'new' ?>" enctype="multipart/form-data" class="card"><?= csrf_field($app) ?>
<label class="field"><span>Platform</span><select name="platform"><?php foreach (\Oslo\Data\SocialLinks::PLATFORMS as $key => $name): ?><option value="<?= e($key) ?>"<?= $key === $l['platform'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select><?php if (!empty($errors['platform'])): ?><em class="err"><?= e($errors['platform']) ?></em><?php endif ?></label>
<?= $field('label', 'Name', ['hint' => 'Read aloud and shown on hover. Needed for a custom link; otherwise the platform name is used.', 'attrs' => 'maxlength="60"']) ?>
<?= $field('url', 'Profile address', ['hint' => 'A full https:// address.', 'attrs' => 'maxlength="300" autocomplete="off" spellcheck="false"']) ?>
<?= $view->render('admin/_field', ['name' => 'icon', 'label' => 'Own icon (optional)', 'type' => 'file', 'errors' => $errors, 'hint' => 'A square JPG, PNG or WebP picture. Without one, the platform icon is used (a chain link for custom).', 'attrs' => 'accept="image/png,image/jpeg,image/webp"']) ?>
<?php if ($l['icon_path'] !== ''): ?><label class="checks"><input type="checkbox" name="remove_icon" value="1"> <img src="<?= e($l['icon_path']) ?>" alt="" width="20" height="20"> Remove own icon</label><?php endif ?>
<?php foreach (['in_header' => 'Show in the header', 'in_footer' => 'Show in the footer', 'enabled' => 'Switched on'] as $flag => $text): ?><label class="checks"><input type="checkbox" name="<?= e($flag) ?>" value="1"<?= $l[$flag] ? ' checked' : '' ?>> <?= e($text) ?></label>
<?php endforeach ?><button>Save link</button></form>
<p style="margin-top:16px"><a href="/admin/social">Back to Social links</a></p>
