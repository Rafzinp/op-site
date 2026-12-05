<?php
/** @var \Oslo\Http\App $this */

use Oslo\Admin;

Admin\AuthController::routes($this);
Admin\UsersController::routes($this);
Admin\RolesController::routes($this);
Admin\AccountController::routes($this);
Admin\SettingsController::routes($this);
Admin\SeoController::routes($this);
Admin\PagesController::routes($this);
Admin\SchemaController::routes($this);
Admin\RedirectsController::routes($this);
Admin\ActivityController::routes($this);
Admin\GoogleController::routes($this);
Admin\AnalyticsController::routes($this);
Admin\SearchConsoleController::routes($this);
Admin\CategoriesController::routes($this);
Admin\ProductsController::routes($this);
\Oslo\Site\PageController::routes($this);
\Oslo\Site\SeoController::routes($this);
\Oslo\Site\CatalogueController::routes($this);
\Oslo\Site\QuoteController::routes($this);
\Oslo\Site\ContactController::routes($this);
Admin\InboxController::routes($this);
Admin\EnquiriesController::routes($this);
Admin\MediaController::routes($this);
Admin\MenusController::routes($this);
Admin\SocialController::routes($this);
Admin\SectionsController::routes($this);
