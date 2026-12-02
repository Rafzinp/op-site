<?php /** @var array $page; @var string $html; @var bool $draft */ ?>
<main id="main">
<?php if ($draft): ?><div class="pad"><p class="cp-draft" role="status">Draft preview. Only you can see this page: visitors get "not found" until you publish it.</p></div><?php endif ?>
<div class="pad" style="padding-top:28px"><span class="mono"><a href="/">Home</a> / <?= e($page['title']) ?></span><h1 class="t" style="margin-top:14px"><?= e($page['title']) ?></h1></div>
<div class="pad cp-body"><?= $html ?></div>
</main>
