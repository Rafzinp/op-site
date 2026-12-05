# oslopack

The oslopack website and admin in plain PHP with MySQL or MariaDB. No framework.

| Folder | Contents |
|---|---|
| `app/` | PHP code: HTTP, admin, public pages, data, mail, security |
| `templates/` | Page, admin and email templates |
| `public/` | The only web-visible folder (`index.php`, assets, uploads) |
| `database/` | Migrations and import choices |
| `bin/` | `migrate`, `create-admin`, `import-content`, `send-mail`, `backup`, `check-host`, `package` |
| `tests/` | PHPUnit and JavaScript tests |
| `storage/` | Private runtime files (not in git) |
| `backup/static-v1/` | The earlier static HTML site, unchanged (git tag `static-v1`) |
| `deployments/` | Local deployed copy (not in git) |
| `docs/` | [Deployment guide](docs/DEPLOY.md), design and plans |

## Develop

```bash
composer install
```

```bash
npm install
```

Copy `config.example.php` to `config.php` and edit it (for local use: `app.url` `http://localhost:8090`, `mail.driver` `file`). Then:

```bash
php bin/migrate
```

```bash
php bin/import-content backup/static-v1
```

```bash
php bin/create-admin "Your Name" you@example.com
```

```bash
php -d upload_max_filesize=25M -d post_max_size=26M -S localhost:8090 -t public public/index.php
```

Tests need an empty database named `oslo_test` (set `OSLO_TEST_DSN` in `phpunit.xml` for your socket). They erase it.

```bash
vendor/bin/phpunit
```

```bash
npm run test:js
```

## What the admin manages
Products (drafts, trash, copy, bulk actions, export), categories, materials and types; new pages of your own, sections on any page and every block of the home page, with preview before saving; text on the built-in pages; header, dropdown and footer menus, social media links and the announcement bar; quote requests and contact messages in one inbox; the media library; SEO titles, structured data and redirects; Google Analytics and Search Console; settings, outside tools and email; users, roles and an activity log. Sign in at `/admin`.

Only give the "Change site settings" permission to people you would make an administrator. It allows adding scripts to the public pages and changing the mail server that receives password reset links.

## Search
The search fields list matching products while you type (`GET /api/search`). Without JavaScript they open the results page.

## Sessions
- Browsing the public site sets no cookie. A session starts on the contact page, in the admin, or when a form is about to be sent.
- Admins are signed out after 60 minutes idle or 12 hours in total.
- Changing a password, disabling a user or "Sign out other devices" ends sessions at once.
- The cookie is HttpOnly and SameSite=Lax; on HTTPS it is Secure with the `__Host-` prefix. Session files stay in `storage/sessions`.

## Responsive layouts
Give a grid the `g` class and set its desktop columns with `style="--cols:1fr 1fr"`. Below 1000px it becomes one column unless it has a modifier: `g-t2`, `g-m`, `g-p`, `g-2`, `g-3` or `g-4`. See `public/assets/css/chrome.css`.

## Prices to choose
Five products show different prices on the old pages and import hidden. Set them in the admin, or put choices in `database/seed/price-choices.json` before the first import, for example `{"kraft-lunch-box": 210, "bagasse-burger-box": null}` (`null` means "Price on request").

## Not yet built
Customer request history ("My requests"), reviews, editing the built-in text of pages other than Home (you can add text and sections above and below them), newsletter and saved drafts.

## GitHub Pages
GitHub Pages cannot run PHP. The preview at the repository's Pages address shows the earlier static site in `backup/static-v1/`: the root `index.html` forwards there, and `404.html` forwards old addresses. It does not show the admin or anything changed in it.
