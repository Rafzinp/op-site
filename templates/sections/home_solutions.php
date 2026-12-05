<?php /** @var array $d */ ?>
<section class="pad sec sol"><h2 class="l"><?= e($d['heading']) ?></h2><div><div class="pills"><?php foreach (\Oslo\Site\Sections::lines($d['pills'], 2) as $i => [$label, $url]): ?><a<?= menu_attrs($url) ?>><?= e($label) ?></a><?php endforeach ?></div></div></section>
