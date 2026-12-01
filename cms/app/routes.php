<?php
/** @var \Oslo\Http\App $this */

use Oslo\Admin;

Admin\AuthController::routes($this);
Admin\UsersController::routes($this);
$this->router->get('/admin', fn ($app) => Admin\Page::render($app, 'dashboard', [], 'Dashboard'));
