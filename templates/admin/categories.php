<?php if ($error): ?><p class="err" role="alert"><?= e($error) ?></p><?php endif ?>
<p class="tools"><a class="button" href="/admin/categories/new">New category</a></p>
<div class="scroll"><table><thead><tr><th></th><th>Name</th><th>Products</th><th>Order</th></tr></thead><tbody>
<?php foreach ($categories as $c): ?><tr><td><img src="<?= e($c['image_path']) ?>" alt=""></td><td><a href="/admin/categories/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a></td><td><?= (int) $c['products'] ?></td><td><?= (int) $c['sort'] ?></td></tr>
<?php endforeach ?></tbody></table></div>
