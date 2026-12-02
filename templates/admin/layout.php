<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title><?= e($title) ?> | oslopack admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@200;300;400;500;600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/admin.css"></head><body>
<?php if ($user): ?>
<header class="bar"><a href="/admin" class="brand"><img src="/assets/img/oslopack-logo.svg" alt="oslopack" width="120" height="30"><span class="mono">Admin</span></a>
  <form method="post" action="/admin/logout"><?= csrf_field($app) ?><span><?= e($user['name']) ?></span> <button class="link">Sign out</button></form></header>
<div class="shell">
  <nav class="side" aria-label="Admin">
  <?php foreach ($menu as $group => $items): ?>
    <p><?= e($group) ?></p>
    <?php foreach ($items as $href => $label): ?><a href="<?= e($href) ?>"<?= $label === $title ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach ?>
  <?php endforeach ?>
  </nav>
  <main><h1><?= e($title) ?></h1>
<?php else: ?>
<main class="narrow"><a href="/" class="logo"><img src="/assets/img/oslopack-logo.svg" alt="oslopack" width="140" height="35"></a><h1><?= e($title) ?></h1>
<?php endif ?>
<?php if ($flash): ?><p class="flash" role="status"><?= e($flash) ?></p><?php endif ?>
<?= $content ?>
</main>
<?php if ($user): ?></div><?php endif ?>
<script src="/assets/js/admin.js"></script>
</body></html>
