<?php /** @var array $entries, $overrides */ ?>
<p><small>Search engines show the title and description below in their results. Leave a page unchanged to keep the automatic text. Aim for a title of about 50 to 60 characters and a description of about 120 to 160.</small></p>
<p class="tools"><a class="button" href="/sitemap.xml" target="_blank" rel="noopener">View sitemap</a> <a class="button" href="/robots.txt" target="_blank" rel="noopener">View robots.txt</a></p>
<div class="scroll"><table>
<thead><tr><th>Page</th><th>Title</th><th>Description</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($entries as $path => $entry):
    $o = $overrides[$path] ?? null;
    $title = $o && $o['title'] !== '' ? $o['title'] : $entry['title'];
    $desc = $o && $o['description'] !== '' ? $o['description'] : $entry['description'];
    $hidden = ($o['noindex'] ?? false) || $entry['noindex'];
    $notes = [];
    if (mb_strlen($title) > 60) { $notes[] = 'Title long'; }
    if (mb_strlen($desc) < 70) { $notes[] = 'Description short'; }
    if (mb_strlen($desc) > 160) { $notes[] = 'Description long'; }
?>
<tr>
<td><strong><?= e($entry['label']) ?></strong><br><small><?= e($entry['kind']) ?> · <?= e($path) ?></small></td>
<td><?= e($title) ?><br><small><?= mb_strlen($title) ?> characters<?= $o && $o['title'] !== '' ? ' · edited' : '' ?></small></td>
<td><?= e(mb_strimwidth($desc, 0, 90, '…')) ?><br><small><?= mb_strlen($desc) ?> characters<?= $o && $o['description'] !== '' ? ' · edited' : '' ?></small></td>
<td><?= $hidden ? 'Hidden from Google' : 'Indexed' ?><?php foreach ($notes as $n): ?><br><small><?= e($n) ?></small><?php endforeach ?></td>
<td><a href="/admin/seo/edit?path=<?= e(rawurlencode($path)) ?>">Edit</a></td>
</tr>
<?php endforeach ?>
</tbody></table></div>
