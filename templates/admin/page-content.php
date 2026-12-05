<?php /** @var string $path, $label; @var array $page, $v, $errors, $checks */
$field = fn (string $name, string $label, array $more = []) => $view->render('admin/_field', $more + ['name' => $name, 'label' => $label, 'value' => (string) ($v[$name] ?? ''), 'errors' => $errors]);
$view_url = \Oslo\Site\Seo::canonicalPath($path); ?>
<p><small>The design of this page stays as it is. Text you add here appears on the page: the intro right at the top, and the extra content at the bottom, above the footer.</small></p>
<form method="post" action="/admin/page-content" class="card" style="max-width:860px"><?= csrf_field($app) ?><input type="hidden" name="path" value="<?= e($path) ?>">
<strong><?= e($label) ?></strong><small><?= e($view_url) ?> · <?= e($page['template']) ?> template</small>
<?php $help = 'Separate paragraphs with a blank line. ## Heading, ### Smaller heading, - bullet, 1. numbered, **bold**, *italic*, [link text](/page or https://…), ![description](/uploads/… from the Media library). Anything else is shown as plain text.'; ?>
<?= $field('intro', 'Intro (top of the page)', ['type' => 'textarea', 'rows' => 7, 'hint' => 'Leave empty to show nothing. ' . $help]) ?>
<?= $field('extra', 'Extra content (bottom of the page)', ['type' => 'textarea', 'rows' => 9, 'hint' => 'Leave empty to show nothing.']) ?>
<h2 style="margin:8px 0 0">Search appearance</h2>
<?= $field('title', 'Search title', ['hint' => 'Leave empty to use: ' . $page['title'], 'count' => [30, 60], 'attrs' => 'maxlength="70"']) ?>
<?= $field('description', 'Search description', ['type' => 'textarea', 'hint' => 'Leave empty to use: ' . $page['description'], 'count' => [120, 160], 'attrs' => 'maxlength="300"']) ?>
<?= $field('image', 'Link-preview image', ['hint' => 'Shown when the page is shared. Leave empty to use the default image.']) ?>
<label class="checks"><input type="checkbox" name="noindex" value="1"<?= !empty($v['noindex']) ? ' checked' : '' ?>> Hide this page from Google and other search engines</label>
<strong>Search readiness <?= count(array_filter(array_column($checks, 1))) ?>/<?= count($checks) ?></strong>
<?= $view->render('admin/_checklist', ['checks' => $checks]) ?>
<div class="tools"><button>Save</button><button formaction="/admin/preview/page-content" formtarget="_blank">Preview</button></div></form>
<p style="margin-top:16px"><a href="/admin/pages">Back to Pages</a> · <a href="/admin/sections?path=<?= e(rawurlencode($path)) ?>">Sections</a> · <a href="<?= e($view_url) ?>" target="_blank" rel="noopener">View on the website</a> · <a href="/admin/schema/edit?path=<?= e(rawurlencode($path)) ?>">Schema</a></p>
