# oslopack CMS (Release 1)

Plain PHP and MySQL/MariaDB. Manages products, categories, contact details and the announcement bar, and stores and emails quote requests and contact messages. The static site at the repository root is separate and unchanged.

## Requirements
PHP 8.3 or newer with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `dom`, `gd` (with WebP); MySQL or MariaDB; HTTPS; `upload_max_filesize` 20M or more and `post_max_size` 22M or more. Check with `php bin/check-host`.

## Local development
```bash
composer install
cp config.example.php config.php   # then edit it
php bin/migrate
php bin/import-content ..
php bin/create-admin "Your name" you@example.com
php -d upload_max_filesize=25M -d post_max_size=26M -S localhost:8090 -t public public/index.php
```
Tests need an empty database named `oslo_test` (set `OSLO_TEST_DSN` in `phpunit.xml` for your socket or host): `vendor/bin/phpunit`.

## Prices to choose
Five products show different prices on the old pages. They import hidden. Put your choice in `database/seed/price-choices.json`, for example `{"kraft-lunch-box": 210, "bagasse-burger-box": null}` (`null` means "Price on request"), and run `bin/import-content` again, or edit them in the admin.

## Deploying to shared hosting
1. On your computer run `npm install` in the repository root, then `cms/bin/package`. Upload `build/oslopack-r1.zip`.
2. Unzip **outside** the web root, for example `~/oslopack/`. Point the domain's document root to `~/oslopack/public`. If the host cannot do that, stop and ask for a review: `app`, `templates`, `storage` and `config.php` must not be web-visible.
3. Create a database. Copy `config.example.php` to `config.php`; set the database, `app.url` (https, no trailing slash), a random `app.key` of 40+ characters, and the SMTP settings with `mail.driver` set to `smtp`.
4. Run `php bin/check-host` and `php bin/migrate`.
5. Import: copy the old static pages to a temporary private folder and run `php bin/import-content /path/to/it`.
6. First admin: `php bin/create-admin "Name" email`. Without SSH, set a random `app.setup_token` (16+ characters), open `/admin/setup?key=THE_TOKEN`, then empty the token.
7. Cron: `*/5 * * * * php ~/oslopack/bin/send-mail` and `0 2 * * * php ~/oslopack/bin/backup`.

`bin/migrate` and `bin/import-content` need command-line PHP (SSH or a one-off cron job). A host with neither needs another way to run them.

Email is sent after the visitor has the reply, with short timeouts. Set up cron anyway: without it, anything that fails or is left over waits until another request or an admin opening the dashboard triggers sending. Backups need `mysqldump` and `tar`; if the host lacks them, use its own backup tool. Copy backups off the server.

## Restore
Create an empty database, load `db-*.sql` into it, then unpack `files-*.tar.gz`: `artwork/` goes into `storage/`, `uploads/` into `public/`.

## Not in Release 1
My requests, reviews, editing other pages, blog, newsletter and saved drafts come in Releases 2 and 3. Those features are hidden.

## Not yet tested
Real SMTP delivery, Apache `.htaccess` rules, the host's upload limits and a physical phone.
