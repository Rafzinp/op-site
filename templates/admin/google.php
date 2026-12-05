<?php /** @var string $email, $property, $site; @var array $errors */ ?>
<div class="card" style="margin-bottom:20px">
<h2 style="margin:0">Connect Google Analytics and Search Console</h2>
<ol style="padding-left:20px;display:grid;gap:6px">
<li>In Google Cloud, create a <strong>service account</strong> and turn on the <strong>Google Analytics Data API</strong> and the <strong>Google Search Console API</strong> for that project.</li>
<li>Create a <strong>JSON key</strong> for the service account and download the file.</li>
<li>In Google Analytics, open Admin &rarr; Property access management and add the service account's email as a <strong>Viewer</strong>. In Search Console, open Settings &rarr; Users and permissions and add the same email as a user.</li>
<li>Paste the contents of the JSON file below, then your numeric Analytics <strong>property ID</strong> (Admin &rarr; Property details) and your <strong>Search Console property</strong>. You can fill in just one of them.</li>
</ol>
<small>The key is stored encrypted and is never shown again. The service account can only read your reports.</small>
</div>
<form method="post" action="/admin/google" class="card"><?= csrf_field($app) ?>
<?php if ($email !== ''): ?><p><strong>Key saved</strong> for <?= e($email) ?>. Paste a new file below only if you want to replace it.</p><?php endif ?>
<?= $view->render('admin/_field', ['name' => 'key', 'label' => $email !== '' ? 'Replace the service account key (JSON)' : 'Service account key (JSON)', 'type' => 'textarea', 'value' => '', 'errors' => $errors, 'rows' => 8, 'attrs' => 'autocomplete="off" spellcheck="false" style="font-family:\'DM Mono\',monospace;font-size:13px" placeholder="{ &quot;type&quot;: &quot;service_account&quot;, … }"']) ?>
<?= $view->render('admin/_field', ['name' => 'property', 'label' => 'Analytics property ID', 'value' => $property, 'errors' => $errors, 'hint' => 'Digits only, for example 412345678. This is not the G- measurement ID.', 'attrs' => 'inputmode="numeric" autocomplete="off"']) ?>
<?= $view->render('admin/_field', ['name' => 'site', 'label' => 'Search Console property', 'value' => $site, 'errors' => $errors, 'hint' => 'Exactly as Search Console lists it: https://www.example.com/ or sc-domain:example.com', 'attrs' => 'autocomplete="off" spellcheck="false"']) ?>
<button>Save and test</button></form>
<?php if ($email !== ''): ?>
<form method="post" action="/admin/google/disconnect" style="margin-top:16px" data-confirm="Remove the saved Google key? The Analytics screen will stop showing numbers."><?= csrf_field($app) ?><button class="danger">Remove the key</button></form>
<?php endif ?>
