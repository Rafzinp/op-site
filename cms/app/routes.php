<?php
/** @var \Oslo\Http\App $this */

use Oslo\Admin;

Admin\AuthController::routes($this);
Admin\UsersController::routes($this);
Admin\SettingsController::routes($this);
Admin\CategoriesController::routes($this);
Admin\ProductsController::routes($this);
\Oslo\Site\PageController::routes($this);
\Oslo\Site\CatalogueController::routes($this);
\Oslo\Site\QuoteController::routes($this);
\Oslo\Site\ContactController::routes($this);
$this->router->get('/admin', fn ($app) => Admin\Page::render($app, 'dashboard', [], 'Dashboard'));
