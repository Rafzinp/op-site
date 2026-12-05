<?php /** @var array $l */
$icons = [
    'facebook' => '<path class="f" d="M14 8.5V7c0-.8.4-1 1-1h1.5V3H14c-2.5 0-3.5 1.6-3.5 3.8v1.7H8V12h2.5v9H14v-9h2.3l.5-3.5z"/>',
    'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle class="f" cx="17.3" cy="6.7" r="1"/>',
    'linkedin' => '<path class="f" d="M4.5 9h3.2v11H4.5zM6.1 3.6a1.9 1.9 0 1 1 0 3.8 1.9 1.9 0 0 1 0-3.8zM10 9h3v1.6c.5-.9 1.6-1.9 3.4-1.9 2.8 0 3.6 1.8 3.6 4.4V20h-3.2v-6c0-1.4-.3-2.4-1.7-2.4s-1.9 1.2-1.9 2.6V20H10z"/>',
    'youtube' => '<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path class="f" d="m10 9 5 3-5 3z"/>',
    'x' => '<path d="M4 4h4.5L20 20h-4.5zM4 20l6.8-6.8M20 4l-6.8 6.8"/>',
    'custom' => '<path d="M10 14a4 4 0 0 0 6 .4l2.5-2.5a4 4 0 0 0-5.7-5.7L11.5 7.5M14 10a4 4 0 0 0-6-.4l-2.5 2.5a4 4 0 0 0 5.7 5.7l1.3-1.3"/>',
];
if ($l['icon_path'] !== ''): ?><img src="<?= e($l['icon_path']) ?>" alt="" width="20" height="20"><?php else: ?><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><?= $icons[$l['platform']] ?? $icons['custom'] ?></svg><?php endif ?>
