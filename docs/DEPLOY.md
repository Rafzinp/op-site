# Deploying oslopack

## What the host must provide
PHP 8.3 or newer with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `dom` and `gd` (with WebP); MySQL or MariaDB; Apache or LiteSpeed with `.htaccess` and `mod_rewrite`; HTTPS; `upload_max_filesize` at least 20M and `post_max_size` at least 22M; an SMTP mailbox. Cron is strongly recommended.

## The package
Build it on your computer, in the project folder:

```bash
npm install
```

```bash
bin/package
```

`build/oslopack.zip` holds two folders:

| Folder | What it is | Where it goes |
|---|---|---|
| `oslopack-app/` | Private: code, libraries, config, storage | **Outside** the web root, next to `public_html` |
| `public_html/` | The web root | The domain's web root |

The two folders must sit next to each other. If the web root already exists, copy the **contents** of the package's `public_html/` into it, keeping the name `public_html`. If your host's web root has another name, ask before deploying: `config.php` and `index.php` expect `public_html`.

## First installation
1. Upload and unzip so that `oslopack-app/` and `public_html/` are side by side. Check that `oslopack-app` cannot be opened in a browser.
2. Create a database and a database user.
3. Copy `oslopack-app/config.example.php` to `oslopack-app/config.php` and fill it in:
   - `db.*`: from your host.
   - `app.url`: `https://your-domain` with no slash at the end.
   - `app.key`: 40 or more random characters. Keep it private.
   - `mail.driver`: `smtp`, plus the host, port, user, password, encryption (`tls` for 587, `ssl` for 465) and `from` address.
4. Make `oslopack-app/storage` and `public_html/uploads` writable by PHP.
5. Set up, one of:
   - **With SSH:**
     ```bash
     php bin/check-host
     ```
     ```bash
     php bin/migrate
     ```
     ```bash
     php bin/import-content
     ```
     ```bash
     php bin/create-admin "Your Name" you@your-domain
     ```
   - **Without SSH:** set `app.setup_token` to 16 or more random characters and open `https://your-domain/admin/setup?key=THE_TOKEN`. Run the steps in order: server check, database, catalogue, first admin. The setup page shows the web server's real PHP limits. Then set `setup_token` back to `''`.
6. Cron:
   ```
   */5 * * * * php /home/USER/oslopack-app/bin/send-mail
   0 2 * * * php /home/USER/oslopack-app/bin/backup
   ```
   Without cron, mail that fails or is left over waits until another request or an admin opening the dashboard.

## Go-live checklist
- [ ] `https://your-domain/config.php` and `/oslopack-app/config.php` show "Page not found" or are refused.
- [ ] `http://` redirects to `https://`.
- [ ] Admin sign-in works, and a password reset email arrives.
- [ ] A test quote (with an artwork file near 20 MB) and a test contact message arrive by email and show in the admin.
- [ ] Prices are set for the hidden products.
- [ ] Contact details and the announcement bar are correct.
- [ ] Checked on a real iPhone and Android phone.
- [ ] A backup ran, and you have copied it off the server.
- [ ] The privacy policy describes the stored requests and messages.
- [ ] Behind a CDN or proxy: confirm the server sees visitors' own addresses, or all visitors share the send limits.

## Updating
**Never overwrite or delete** `oslopack-app/config.php`, `oslopack-app/storage/` or `public_html/uploads/`.
1. Run `bin/backup` and copy the result off the server.
2. Keep a copy of the current `oslopack-app` and `public_html` for rollback.
3. Upload the new package over the old folders. The package contains none of your config, stored files or uploads (only an empty `uploads/.htaccess`).
4. With SSH, run `php bin/migrate`. Without SSH there is no browser migration after the first admin exists: use a one-off cron job running `bin/migrate`.

## Rollback
Put the previous `app`, `templates`, `database`, `vendor` and web files back. If the update ran database migrations, also restore the database backup taken in step 1; migrations are not reversed automatically.

## Backup and restore
`bin/backup` writes `db-*.sql` and `files-*.tar.gz` to `storage/backups` (14 sets kept). It needs `mysqldump` and `tar`; if the host lacks them, use the host's backup tool. To restore: load the SQL file into an empty database, then unpack the archive so that `artwork/` goes into `storage/` and `uploads/` into `public_html/`.

## Troubleshooting
- **"The site is temporarily unavailable"**: `config.php` is incomplete or the database cannot be reached. The reason is in the host's PHP error log.
- **Every page is an error 500**: check that `mod_rewrite` and `.htaccess` are allowed.
- **Errors inside the site**: see `oslopack-app/storage/logs/app.log`.
- **Mail not arriving**: the dashboard shows failed emails and has a Retry button. Requests and messages are stored even when mail fails.
