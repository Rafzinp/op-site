<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title><?= e($title) ?> | oslopack admin</title>
<script src="/assets/js/admin-theme.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@200;300;400;500;600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/admin.css"></head><body>
<?php if ($user):
    // the longest menu address that matches the page being shown is the current one
    $current = '';
    foreach ($menu as $items) { foreach ($items as $href => $_) { if (($path === $href || ($href !== '/admin' && str_starts_with($path, $href . '/'))) && strlen($href) > strlen($current)) { $current = $href; } } }
?>
<div class="app">
  <aside class="side" id="side">
    <div class="side-top"><a href="/admin" class="brand"><img src="/assets/img/oslopack-logo.svg" alt="oslopack" width="120" height="30"></a><span class="badge">Admin</span></div>
    <nav class="side-nav" aria-label="Admin">
    <?php foreach ($menu as $group => $items): ?>
      <p class="group"><?= e($group) ?></p>
      <?php foreach ($items as $href => [$label, $icon]): ?><a href="<?= e($href) ?>"<?= $href === $current ? ' aria-current="page"' : '' ?>><?= admin_icon($icon) ?><span><?= e($label) ?></span></a><?php endforeach ?>
    <?php endforeach ?>
    </nav>
    <a class="side-foot" href="/" target="_blank" rel="noopener"><?= admin_icon('external') ?><span>View site</span></a>
  </aside>
  <div class="scrim" data-nav-close hidden></div>
  <div class="col">
    <header class="bar">
      <button type="button" class="icon-btn nav-toggle" data-nav-toggle aria-label="Menu" aria-controls="side" aria-expanded="false"><?= admin_icon('menu') ?></button>
      <span class="grow"></span>
      <button type="button" class="icon-btn" data-theme-toggle aria-label="Switch between light and dark"><span class="when-light"><?= admin_icon('moon') ?></span><span class="when-dark"><?= admin_icon('sun') ?></span></button>
      <form method="post" action="/admin/logout" class="chip"><?= csrf_field($app) ?><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span><span class="who"><b><?= e($user['name']) ?></b><small><?= e($user['role_name'] ?? 'Administrator') ?></small></span><button class="link">Sign out</button></form>
    </header>
    <main><h1><?= e($title) ?></h1>
<?php else: ?>
<main class="narrow"><a href="/" class="logo"><img src="/assets/img/oslopack-logo.svg" alt="oslopack" width="140" height="35"></a><h1><?= e($title) ?></h1>
<?php endif ?>
<?php if ($flash): ?><p class="flash" role="status"><?= e($flash) ?></p><?php endif ?>
<?= $content ?>
</main>
<?php if ($user): ?></div></div><?php endif ?>
<script src="/assets/js/admin.js"></script>
</body></html>
