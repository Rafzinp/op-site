<form method="post" enctype="multipart/form-data" class="card" action="/admin/categories/<?= $category['id'] ? (int) $category['id'] : 'new' ?>"><?= csrf_field($app) ?>
<?= $view->render('admin/_field', ['name' => 'name', 'label' => 'Name', 'value' => $category['name'], 'errors' => $errors]) ?>
<?php if ($category['image_path']): ?><img src="<?= e($category['image_path']) ?>" alt="Current image" width="96" height="96" style="object-fit:contain"><?php endif ?>
<?= $view->render('admin/_field', ['name' => 'image', 'label' => 'Tile image', 'type' => 'file', 'errors' => $errors, 'hint' => 'JPG, PNG or WebP, up to 8 MB.', 'attrs' => 'accept="image/jpeg,image/png,image/webp"']) ?>
<?= $view->render('admin/_field', ['name' => 'sort', 'label' => 'Order', 'type' => 'number', 'value' => (string) $category['sort']]) ?>
<button>Save</button></form>
<?php if ($category['id']): ?><form method="post" action="/admin/categories/<?= (int) $category['id'] ?>/delete" data-confirm="Delete this category?" style="margin-top:16px"><?= csrf_field($app) ?><button class="danger">Delete category</button></form><?php endif ?>
