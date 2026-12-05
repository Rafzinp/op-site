<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($description ?? '') ?>">
<?php if (!empty($canonical)): ?><link rel="canonical" href="<?= e($canonical) ?>">
<?php endif ?><?php if (!empty($robots)): ?><meta name="robots" content="<?= e($robots) ?>">
<?php endif ?><?php foreach ($og ?? [] as $property => $tag): ?><meta <?= str_starts_with($property, 'og:') ? 'property' : 'name' ?>="<?= e($property) ?>" content="<?= e($tag) ?>">
<?php endforeach ?><?php if (!empty($gsc)): ?><meta name="google-site-verification" content="<?= e($gsc) ?>">
<?php endif ?><?php if (!empty($bing)): ?><meta name="msvalidate.01" content="<?= e($bing) ?>">
<?php endif ?><?php foreach ($jsonld ?? [] as $block): ?><script type="application/ld+json"><?= \Oslo\Site\Seo::json($block) ?></script>
<?php endforeach ?><?php if (!empty($ga4)): ?><script async src="https://www.googletagmanager.com/gtag/js?id=<?= e(rawurlencode($ga4)) ?>"></script>
<script src="/assets/js/analytics.js" data-id="<?= e($ga4) ?>" defer></script>
<?php endif ?>
<meta name="csrf-token" content=""><?php /* filled by a script just before sending, so browsing needs no session */ ?>
<meta name="form-stamp" content="<?= e(\Oslo\Security\FormGuard::stamp($app->config)) ?>">
<link rel="icon" href="/assets/img/oslopack-logo.svg">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@200;300;400;500;600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/drawer.css">
<?php if (!$home): ?><link rel="stylesheet" href="/assets/css/chrome.css"><?php endif ?>
<link rel="stylesheet" href="/assets/css/header.css">
<?php if ($home): ?><link rel="stylesheet" href="/assets/css/home.css"><?php endif ?>
<link rel="stylesheet" href="/assets/css/footer.css">
<?php if (!$home): ?><link rel="stylesheet" href="/assets/css/catalogue.css"><?php endif ?>
<?php if (!empty($sections)): ?><link rel="stylesheet" href="/assets/css/page-sections.css">
<?php endif ?><?php if (!empty($css)): ?><link rel="stylesheet" href="<?= e($css) ?>"><?php endif ?>
<link rel="stylesheet" href="/assets/css/accordion.css">
<?php if (!empty($integrations)): ?><script type="application/json" id="oslo-integrations"><?= \Oslo\Site\Seo::json($integrations) ?></script>
<script src="/assets/js/integrations.js" defer></script>
<?php endif ?><?= $scripts_head ?? '' ?>
</head><body>
<?= $scripts_body_open ?? '' ?>
<?= $view->render('partials/header', ['search' => $search]) ?>
<?= $content ?>
<?= $view->render('partials/footer') ?>
<?= $view->render('partials/whatsapp') ?>
<?php if ($home): ?><script src="/assets/js/home.js" defer></script><?php endif ?>
<script src="/assets/js/header.js" defer></script>
<script src="/assets/js/search.js" defer></script>
<script src="/assets/js/site.js" defer></script>
<script src="/assets/js/request-rules.js" defer></script>
<script src="/assets/js/request-drawer.js" defer></script>
<?php if (!$home): ?><script src="/assets/js/motion.js" defer></script>
<script src="/assets/js/catalogue.js" defer></script><?php endif ?>
<script src="/assets/js/ui.js" defer></script>
<?php foreach (array_merge((array) ($js ?? []), (array) ($scripts ?? [])) as $script): ?><script src="<?= e($script) ?>" defer></script><?php endforeach ?>
<?= $scripts_body_close ?? '' ?>
</body></html>
