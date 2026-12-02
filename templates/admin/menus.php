<?php /** @var string $menu; @var array $info; @var array $rows, $errors */
$rows = array_values($rows);
for ($i = 0; $i < 3; $i++) { $rows[] = ['label' => '', 'url' => '', 'level' => 0]; }
$row = static function (array $r, array $errors, ?int $n) use ($info): string {
    ob_start(); ?>
<div class="menu-row" draggable="true"><span class="grip" aria-hidden="true">⋮⋮</span>
<input type="text" name="label[]" value="<?= e($r['label']) ?>" placeholder="Label" aria-label="Label" maxlength="80">
<input type="text" name="url[]" value="<?= e($r['url']) ?>" placeholder="/page or https://…" aria-label="Address" maxlength="300" autocomplete="off" spellcheck="false">
<select name="level[]" aria-label="Level"><option value="0">Top level</option><?php if ($info[2]): ?><option value="1"<?= $r['level'] === 1 ? ' selected' : '' ?>>Sub-item</option><?php endif ?></select>
<button type="button" class="icon-btn sm" data-move="up" aria-label="Move up">↑</button><button type="button" class="icon-btn sm" data-move="down" aria-label="Move down">↓</button><button type="button" class="icon-btn sm" data-remove aria-label="Remove this link">×</button>
<?php if ($n !== null && isset($errors[$n])): ?><em class="err row-err"><?= e($errors[$n]) ?></em><?php endif ?></div>
<?php return (string) ob_get_clean(); };
?>
<nav class="tabs" aria-label="Menus"><?php foreach (\Oslo\Data\Menus::MENUS as $key => $m): ?><a href="/admin/menus?menu=<?= e($key) ?>"<?= $key === $menu ? ' aria-current="true"' : '' ?>><?= e($m[0]) ?></a><?php endforeach ?></nav>
<p><small><?= e($info[1]) ?> Link to any page of the site, including the ones you add under Pages. Change the order with the arrows or by dragging. To remove a link, use × or clear both of its boxes.</small></p>
<?php if (!empty($errors['form'])): ?><p class="err" role="alert"><?= e($errors['form']) ?></p><?php endif ?>
<form method="post" action="/admin/menus" class="card" style="max-width:none"><?= csrf_field($app) ?><input type="hidden" name="menu" value="<?= e($menu) ?>">
<div class="menu-rows" data-menu-rows>
<?php foreach ($rows as $n => $r) { echo $row($r, $errors, $n); } ?>
</div>
<template data-menu-template><?= $row(['label' => '', 'url' => '', 'level' => 0], [], null) ?></template>
<div class="tools"><button type="button" class="button" data-add-row>+ Add link</button><button>Save menu</button></div></form>
<form method="post" action="/admin/menus/reset" style="margin-top:16px" data-confirm="Put the default links back for this menu? Your changes to it will be lost."><?= csrf_field($app) ?><input type="hidden" name="menu" value="<?= e($menu) ?>"><button class="danger">Restore the default links</button></form>
