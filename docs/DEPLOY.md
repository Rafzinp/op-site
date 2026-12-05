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

The two folders must sit next to each other. If the web root already exists, copy the **contents** of the package's `public_html/` into it. If your host's web root has another name, keep that name, put `oslopack-app/` next to it, and set `app.public` in `config.php` to the web root's path.

### The web root's `.htaccess`
Hosts often write their own settings into this file, such as the PHP version chosen in cPanel or caching rules. **Keep any lines your host added.** Before uploading, download the existing `.htaccess`. Put the package's block, from `# BEGIN oslopack` to `# END oslopack`, into it and leave everything outside the markers as it was. When updating, replace only that block. Afterwards, check that the PHP version is still 8.3 or newer; if the whole site fails after an upload, re-select the PHP version in the host's panel.

## First installation
1. Upload and unzip so that `oslopack-app/` and `public_html/` are side by side. Check that `oslopack-app` cannot be opened in a browser.
2. Create a database and a database user.
3. Copy `oslopack-app/config.example.php` to `oslopack-app/config.php` and fill it in:
   - `db.*`: from your host.
   - `app.url`: `https://your-domain` with no slash at the end.
   - `app.key`: 40 or more random characters. Keep it private. Use a password manager's generator, or run this and copy the result:
     ```bash
     php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'
     ```
     Without any command line, generate it in a password manager on your computer. The same applies to the setup token.
   - `mail.driver`: `smtp`, plus the host, port, user, password, encryption (`tls` for 587, `ssl` for 465) and `from` address.
4. Make `oslopack-app/storage` and `public_html/uploads` writable by PHP.
5. Set up, one of:
   - **With SSH:** first go into the private folder (`cd ~/oslopack-app`, adjusting the path), then:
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
- [ ] The host still runs PHP 8.3 or newer after the upload.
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
3. Upload the new package over the old folders, **except the web root's `.htaccess`**: replace only the block between the oslopack markers. The package contains none of your config, stored files or uploads (only `uploads/.htaccess`). Check afterwards that `oslopack-app/storage` is still writable by PHP.
4. With SSH, run `php bin/migrate` from `oslopack-app`. Without SSH there is no browser migration after the first admin exists: add a one-off cron job like this, then remove it once it has run:
   ```
   * * * * * php /home/USER/oslopack-app/bin/migrate
   ```

## Rollback
Replace the whole of `oslopack-app` with your saved copy, **except** `config.php` and `storage/`, so that files added by the new version are removed too (this includes `app`, `templates`, `database`, `bin` and `vendor`). Put back the saved web root files, including its `.htaccess`, and keep `uploads/`. If the update ran database migrations, also restore the database backup taken in step 1; migrations are not reversed automatically.

## Backup and restore
`bin/backup` writes `db-*.sql` and `files-*.tar.gz` to `storage/backups` (14 sets kept). It needs `mysqldump` and `tar`; if the host lacks them, use the host's backup tool. To restore: load the SQL file into an empty database, then unpack the archive so that `artwork/` goes into `storage/` and `uploads/` into `public_html/`.

## Troubleshooting
- **"The site is temporarily unavailable"**: `config.php` is incomplete or the database cannot be reached. The reason is in the host's PHP error log.
- **Every page is an error 500**: check that `mod_rewrite` and `.htaccess` are allowed.
- **Errors inside the site**: see `oslopack-app/storage/logs/app.log`.
- **Mail not arriving**: the dashboard shows failed emails and has a Retry button. Requests and messages are stored even when mail fails.
