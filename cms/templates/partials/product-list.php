<?php
/** Cards for a fixed list of slugs; anything not published is skipped. The lists become editable in Release 2. */
foreach ((new \Oslo\Data\Products($app->db))->bySlugs($slugs) as $p) {
    echo $view->render('partials/product-card', ['p' => $p, 'style' => $style]);
}
