<?php /** @var list<array{0: string, 1: bool}> $checks */ ?>
<ul class="checklist"><?php foreach ($checks as [$label, $ok]): ?><li class="<?= $ok ? 'ok' : '' ?>"><span class="mark" aria-hidden="true"><?= $ok ? '&#10003;' : '' ?></span><span><?= e($label) ?><span class="sr-only"><?= $ok ? ' (done)' : ' (to do)' ?></span></span></li><?php endforeach ?></ul>
