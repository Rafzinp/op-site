<?php /** @var list<array<string,mixed>> $rows */ ?>
<p><small>The pages of your website. Edit how each one appears in search and in link previews. The score counts the search-readiness checks on each page's SEO screen.</small></p>
<div class="scroll"><table><thead><tr><th>Page</th><th>Template</th><th>Search</th><th>SEO score</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><strong><?= e($r['label']) ?></strong><br><small><?= e($r['view']) ?></small></td>
<td><?= e($r['template']) ?></td>
<td><?= $r['indexable'] ? 'Indexed' : 'Hidden from Google' ?></td>
<td><span class="pill <?= $r['score'] === $r['of'] ? 'good' : ($r['score'] < 3 ? 'bad' : '') ?>"><?= (int) $r['score'] ?>/<?= (int) $r['of'] ?></span></td>
<td style="white-space:nowrap"><a href="/admin/seo/edit?path=<?= e(rawurlencode($r['path'])) ?>">SEO</a> · <a href="/admin/schema/edit?path=<?= e(rawurlencode($r['path'])) ?>">Schema</a> · <a href="<?= e($r['view']) ?>" target="_blank" rel="noopener">View</a></td>
</tr><?php endforeach ?>
</tbody></table></div>
