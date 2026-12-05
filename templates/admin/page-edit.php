<?php /** @var array $p, $errors, $checks */
$field = fn (string $name, string $label, array $more = []) => $view->render('admin/_field', $more + ['name' => $name, 'label' => $label, 'value' => (string) ($p[$name] ?? ''), 'errors' => $errors]); ?>
<form method="post" class="card" style="max-width:860px" action="/admin/pages/<?= $p['id'] ? (int) $p['id'] : 'new' ?>"><?= csrf_field($app) ?>
<?= $field('title', 'Title') ?>
<?= $field('slug', 'Web address', ['hint' => $p['id'] ? 'The page is /' . ($p['slug'] ?: '…') . '.html. If you change it, the old address redirects to the new one.' : 'Leave empty to make it from the title. The page will be at /address.html. Lowercase letters, numbers and hyphens.', 'attrs' => 'autocomplete="off" spellcheck="false"']) ?>
<?= $field('content', 'Content', ['type' => 'textarea', 'rows' => 16, 'hint' => 'Separate paragraphs with a blank line. ## Heading, ### Smaller heading, - bullet, 1. numbered, **bold**, *italic*, [link text](/page or https://…), ![picture description](/uploads/… from the Media library). Anything else is shown as plain text.']) ?>
<label class="checks"><input type="checkbox" name="published" value="1"<?= $p['published'] ? ' checked' : '' ?>> Published (untick to keep it as a draft that only you can preview)</label>
<h2 style="margin:8px 0 0">Search appearance</h2>
<?= $field('meta_title', 'Search title', ['hint' => 'Leave empty to use the title followed by "| oslopack".', 'count' => [30, 60], 'attrs' => 'maxlength="70"']) ?>
<?= $field('meta_description', 'Search description', ['type' => 'textarea', 'hint' => 'Leave empty to use the start of the content.', 'count' => [120, 160], 'attrs' => 'maxlength="300"']) ?>
<strong>Search readiness <?= count(array_filter(array_column($checks, 1))) ?>/<?= count($checks) ?></strong>
<?= $view->render('admin/_checklist', ['checks' => $checks]) ?>
<?php if ($p['id']): ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><?php endif ?>
<div class="tools"><button>Save page</button><button formaction="/admin/preview/page" formtarget="_blank">Preview</button></div></form>
<?php if ($p['id']): ?><p style="margin-top:16px"><a href="/admin/pages">Back to Pages</a> · <a href="/admin/sections?path=<?= e(rawurlencode("/{$p['slug']}.html")) ?>">Sections</a> · <a href="/<?= e($p['slug']) ?>.html" target="_blank" rel="noopener"><?= $p['published'] ? 'View on the website' : 'Preview' ?></a></p>
<?php if ($p['deleted_at'] === null): ?><form method="post" action="/admin/pages/<?= (int) $p['id'] ?>/trash" style="margin-top:8px"><?= csrf_field($app) ?><button class="danger">Move to trash</button></form><?php endif ?>
<?php else: ?><p style="margin-top:16px"><a href="/admin/pages">Back to Pages</a></p><?php endif ?>
