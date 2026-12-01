# Dashboard Release 1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A plain PHP and MySQL version of the oslopack site where admins manage products, categories, contact details and the announcement bar, and quote requests and contact messages are stored and emailed.

**Architecture:** One front controller (`cms/public/index.php`) calls `Oslo\Http\App::handle(Request): Response`; tests call the same method with no web server. PHP templates render from MySQL through PDO. The static site at the repository root stays untouched as the GitHub preview.

**Tech Stack:** PHP 8.3+, MySQL or MariaDB, PHPMailer, PHPUnit (dev only), the existing CSS and JavaScript.

**Spec:** `docs/superpowers/specs/2026-12-01-admin-dashboard-design.md`

## Global Constraints

- PHP 8.3 or newer; no features newer than 8.3. Extensions: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` with WebP. Set Composer `config.platform.php` to `8.3.0`.
- No framework. Runtime library: PHPMailer only. Dev library: PHPUnit only.
- Only `cms/public/` is web-visible. `app/`, `templates/`, `storage/` and `config.php` stay outside the web root.
- The repository is public: no passwords, keys, customer data or uploads in git.
- Prepared statements for every query; every template value goes through `e()`; every POST checks CSRF.
- Database text is `utf8mb4`. Money is `DECIMAL(10,2)` QAR per carton; `NULL` means "Price on request". Never trust a price sent by a browser.
- Submissions are committed to the database before any email is attempted.
- English only. Public design, header, menu and request drawer keep their current look.
- Never import or render sample reviews, ratings (including "4.8 · 126 reviews"), quote history, team or supplier placeholders, or sample authors. Client logos stay hidden.
- Release 1 hides features it does not yet provide: My requests links, Save as draft, newsletter box, product rating. The reviews page shows an empty state.
- New SVG uploads are refused. Admin-only artwork is never stored under `public/`.

## Review Focus

1. An upload bigger than the host's `post_max_size` arrives as an empty POST: the visitor should read that the file is too large, not see a security-token error. (Task 2)
2. A double tap or a retry on a slow network: one request is stored and both attempts get the same reference. (Task 10)
3. Sending fails (offline or server error): the drawer keeps every item and typed detail. (Task 11)
4. A saved list holds a hidden, deleted or old-style product (`cup`, `box`): it is named and removed, and the rest can still be sent. (Task 11)
5. Search text with `%`, `_`, quotes, Arabic or emoji: matched literally, no error. (Task 6)

## File Structure

```
cms/
  composer.json  phpunit.xml  config.example.php  .gitignore
  public/        index.php  .htaccess  assets/  uploads/
  app/
    Config.php  Db.php  View.php  helpers.php
    Http/        App.php Request.php Response.php Router.php
    Security/    Session.php Csrf.php RateLimiter.php Tokens.php AdminAuth.php
    Mail/        Message.php Sender.php SmtpSender.php FileSender.php Outbox.php
    Data/        Migrator.php Settings.php Categories.php Products.php ProductQuery.php Quotes.php Messages.php Admins.php
    Uploads/     ImageStore.php ArtworkStore.php
    Service/     QuoteService.php ContactService.php
    Import/      CatalogueImporter.php
    Admin/       one controller per admin screen
    Site/        one controller per public page group
  templates/     layout.php partials/ site/ admin/ mail/
  database/      migrations/NNN_name.sql  seed/
  bin/           migrate create-admin send-mail import-content check-host backup package
  storage/       artwork/ mail/ logs/   (git-ignored)
  tests/
```

Run every command from `cms/`. Work on a new branch `cms-release-1` from `origin/main`; add the spec and this plan in the first commit. Do not push without the user asking.

---

### Task 1: Foundation, migrations and test harness

**Files:** Create `composer.json`, `phpunit.xml`, `config.example.php`, `.gitignore`, `public/index.php`, `public/.htaccess`, `app/{Config,Db,View,helpers}.php`, `app/Http/{App,Request,Response,Router}.php`, `app/Data/Migrator.php`, `bin/migrate`, `bin/check-host`, `tests/TestCase.php`. Test: `tests/FoundationTest.php`.

**Interfaces — Produces:**
- `Oslo\Config::fromArray(array): self`, `load(string $path): self`, `get(string $key, mixed $default = null): mixed` (dot keys: `db.dsn`, `db.user`, `db.password`, `app.url`, `app.storage`, `app.public`, `mail.*`)
- `Oslo\Db::connect(Config): PDO` (exceptions on, native prepares, utf8mb4)
- `Oslo\Data\Migrator::run(PDO $db, string $dir): array` — applied file names, in order, once each
- `new Request(string $method, string $path, array $query = [], array $post = [], array $files = [], array $server = [])`; `Response{int $status; array $headers; string $body}`
- `Router::get|post(string $pattern, callable $handler)`; patterns use `{slug}`
- `App::__construct(Config, PDO, Session)`, `App::handle(Request): Response`
- `View::render(string $template, array $data = []): string`; `e(string|int|float|null $v): string`
- `Oslo\Tests\TestCase`: fresh schema from env `OSLO_TEST_DSN`; `$this->db`, `$this->app`, `get(string $path, array $query = []): Response`, `post(string $path, array $data, array $files = [], bool $csrf = true): Response`

- [ ] **Step 1:** Check tools. `composer --version` (if missing: `brew install composer`). Start MariaDB, create databases `oslo_dev` and `oslo_test` with a local-only user. Put the password only in the ignored `config.php`.
- [ ] **Step 2: Failing tests**

```php
public function test_unknown_path_is_404_with_plain_message(): void {
    $r = $this->get('/nope');
    $this->assertSame(404, $r->status);
    $this->assertStringNotContainsString('Stack trace', $r->body);
}
public function test_migrations_run_once(): void {
    $this->assertSame([], Migrator::run($this->db, __DIR__.'/../database/migrations'));
}
public function test_escape(): void {
    $this->assertSame('&lt;a b=&quot;1&quot;&gt;&#039;', e('<a b="1">\''));
}
public function test_handler_exception_is_500_and_logged_not_shown(): void { /* route that throws 'secret-detail'; assert 500, body lacks it, log contains it */ }
```

- [ ] **Step 3:** `vendor/bin/phpunit` → FAIL (classes missing).
- [ ] **Step 4:** Implement the interfaces. `.htaccess`: send non-files to `index.php`, force HTTPS except on localhost, `Options -Indexes`, deny script execution in `uploads/`. `bin/check-host` prints PHP version, each required extension, WebP support, `upload_max_filesize`, `post_max_size`, and exits 1 if any requirement fails (uploads need ≥ 20M, post ≥ 22M).
- [ ] **Step 5:** `vendor/bin/phpunit` → PASS. `php bin/check-host` → reports this machine.
- [ ] **Step 6:** Commit `feat(cms): foundation, migrations and tests`.

### Task 2: Security primitives

**Files:** Create `app/Security/{Session,Csrf,RateLimiter,Tokens}.php`, `database/migrations/001_security.sql` (`rate_limits`, `tokens`). Modify `app/Http/App.php`. Test: `tests/SecurityTest.php`.

**Interfaces — Produces:**
- `interface Session { get(string): mixed; set(string, mixed): void; remove(string): void; regenerate(): void; }` with `NativeSession` (Secure, HttpOnly, SameSite=Lax) and `ArraySession`
- `Csrf::token(Session): string`; `Csrf::check(Session, ?string): bool` (field `_csrf` or header `X-CSRF-Token`)
- `RateLimiter::hit(string $bucket, string $key, int $max, int $windowSeconds, ?DateTimeImmutable $now = null): bool` — false when over; keys stored hashed
- `Tokens::issue(string $purpose, int $subjectId, int $ttlSeconds, ?DateTimeImmutable $now = null): string`; `consume(string $purpose, string $token, ?DateTimeImmutable $now = null): ?int`; `peek(...)` same signature, does not consume

- [ ] **Step 1: Failing tests**

```php
public function test_post_without_csrf_is_419(): void   { $this->assertSame(419, $this->post('/contact.html', [], [], csrf: false)->status); }
public function test_oversized_post_says_file_too_large(): void {
    $r = $this->app->handle(new Request('POST', '/api/quote', server: ['CONTENT_LENGTH' => '99000000']));
    $this->assertSame(413, $r->status);
    $this->assertStringContainsString('too large', $r->body);
}
public function test_token_is_single_use_expires_and_is_stored_hashed(): void { /* consume twice => id then null; ttl 60 at now+61 => null; no row equals raw token; wrong purpose => null */ }
public function test_sixth_hit_in_window_is_refused_then_allowed_later(): void { /* max 5, 600s; 6th false; at +601 true */ }
```

- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement. The size check runs before CSRF. Tokens: 32 random bytes, SHA-256 stored, consumed with a single conditional `UPDATE`. Add headers on all responses: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`.
- [ ] **Step 4:** Run → PASS. **Step 5:** Commit `feat(cms): sessions, CSRF, rate limits, tokens`.

### Task 3: Email outbox

**Files:** Create `app/Mail/{Message,Sender,SmtpSender,FileSender,Outbox}.php`, `database/migrations/002_outbox.sql`, `bin/send-mail`. Test: `tests/OutboxTest.php`.

**Interfaces — Produces:**
- `new Message(string $to, string $subject, string $text, ?string $replyTo = null)`; `interface Sender { send(Message): void; }`
- `Outbox::queue(Message): int`; `flush(Sender, int $limit = 20): array{sent:int, failed:int}`; `failedCount(): int`

- [ ] **Step 1: Failing tests:** `test_queued_mail_is_sent_once` (two flushes, one send); `test_failure_keeps_message_and_retries_up_to_5` (throwing sender; after 5 flushes status `failed`, `failedCount() === 1`, no 6th attempt); `test_claimed_row_is_not_sent_by_a_second_flush`; `test_newline_in_recipient_or_subject_is_rejected` (`InvalidArgumentException`).
- [ ] **Step 2:** FAIL. **Step 3:** Implement. Claim each row by conditional `UPDATE ... SET status='sending'`; reclaim rows stuck over 10 minutes. `FileSender` writes to `storage/mail/` and is the default when `mail.driver` is `file`.
- [ ] **Step 4:** PASS. **Step 5:** Commit `feat(cms): email outbox`.

### Task 4: Admin sign-in and users

**Files:** Create `app/Security/AdminAuth.php`, `app/Data/Admins.php`, `app/Admin/{Auth,Users}Controller.php`, `templates/admin/{layout,login,forgot,set-password,users,setup}.php`, `public/assets/css/admin.css`, `database/migrations/003_admins.sql`, `bin/create-admin`. Test: `tests/AdminAuthTest.php`.

**Interfaces — Produces:** `AdminAuth::attempt(string $email, string $password, string $ip): bool`; `user(): ?array`; `logout(): void`. Every `/admin` route except login, forgot, set-password and setup requires `user()`. `TestCase::actingAsAdmin(): array`.

Rules: password ≥ 12 characters; 5 failed sign-ins per 15 minutes per email+IP; reset link 60 minutes, invite 72 hours, 3 link requests per hour per email; one Admin role; an admin can invite and disable, cannot disable themself or the last active admin. `/admin/setup` works only with `app.setup_token` from config and only while no admin exists. Menu shows only items that exist in this release.

- [ ] **Step 1: Failing tests:** signed-out `GET /admin` → 302 to `/admin/login`; correct password signs in and regenerates the session ID; wrong password and unknown email give identical body; 6th attempt refused even with the right password; disabled admin is signed out on the next request; forgot-password reply is identical for unknown email and queues nothing; reset token works once; cannot disable self or last admin; setup is 404 once an admin exists or with a wrong token.
- [ ] **Step 2:** FAIL. **Step 3:** Implement with `password_hash`/`password_verify` (run a dummy verify for unknown emails). Set-password page: GET uses `Tokens::peek`, POST uses `consume`.
- [ ] **Step 4:** PASS. **Step 5:** Commit `feat(cms): admin sign-in and users`.

### Task 5: Settings, shared layout and fixed pages

**Files:** Create `app/Data/Settings.php`, `app/Admin/SettingsController.php`, `app/Site/PageController.php`, `templates/layout.php`, `templates/partials/{header,footer}.php`, `templates/site/*.php`, `database/migrations/004_settings.sql`. Copy used files from root `assets/` to `public/assets/`. Test: `tests/LayoutTest.php`.

**Interfaces — Produces:** `Settings::get(string $key): string`; `Settings::save(array $values): void`. Keys: `contact.phone_1`, `contact.phone_2`, `contact.mobile_1`, `contact.mobile_2`, `contact.whatsapp`, `contact.email`, `contact.address`, `contact.po_box`, `announce.delivery_line`, `announce.deal_text`, `announce.deal_url`, `notify.email`. `View::page(string $template, array $data, array $meta): string` wraps the layout (adds `<meta name="csrf-token">`).

Admin screens: Appearance → Header & announcement (`announce.*`); Administration → Business settings (`contact.*`, `notify.email`). Seed values are copied from the current pages.

- [ ] **Step 1: Failing tests:** saving `contact.mobile_2` changes header, menu, footer and contact page; `deal_url` accepts a relative path or `https://` and rejects `javascript:alert(1)`; script text in a setting renders escaped; every fixed page returns 200 at its current `.html` path; no response contains `126 reviews`, `Layla A.`, `OP-20481`, `Client logo`, `Founder / Managing Director` or `Save as draft`; `/quotes-history.html` is 404.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Build templates from the root HTML. Merge the two footers into `partials/footer.php` (homepage wording; `.yk-footer` markup). Keep each page's own styles with it. WhatsApp links use `contact.whatsapp`.
- [ ] **Step 4:** PASS, then run `php -S localhost:8090 -t public` and compare each page with the static original at 375 and 1280px. **Step 5:** Commit `feat(cms): settings, layout and fixed pages`.

### Task 6: Catalogue data and search

**Files:** Create `app/Data/{Categories,Products,ProductQuery}.php`, `database/migrations/005_catalogue.sql`. Test: `tests/CatalogueTest.php`.

Tables: `categories(id, slug UNIQUE, name, image_path, sort)`; `materials(id, name UNIQUE, sort)`; `types(id, name UNIQUE, sort)`; `products(id, slug UNIQUE, name, sku NULL, category_id NULL, material_id NULL, short_description, price_qar NULL, pack_quantity NULL, badge NULL, image_path, published, created_at, updated_at)`; `product_types`, `product_sizes(label, sort)`, `product_options(label, sort)`, `product_specs(label, value, sort)`, `product_related(related_id, sort)`.

**Interfaces — Produces:**
- `new ProductQuery(string $q = '', ?string $category = null, array $materials = [], array $types = [], string $sort = 'latest', int $page = 1)`; `ProductQuery::fromArray(array $get): self`; `PER_PAGE = 12`
- `Products::search(ProductQuery): array{items:array, total:int, hasMore:bool}` (items cumulative up to `page * 12`, published only)
- `Products::findPublished(string $slug): ?array` (with sizes, options, specs, related); `bySlugs(array $slugs): array` (published only, keyed by slug); `save(?int $id, array $data): int`
- `Categories::all(): array`; `save(?int $id, array $data): int`; `delete(int $id): void` (throws `DomainException` if products use it)

- [ ] **Step 1: Failing tests:** every search word must match name, SKU, category, material or a size; hidden products never appear; filters combine (category AND any selected material AND any selected type); `price_asc` and `price_desc` both put unpriced products last; `latest` is newest first; page 2 of 15 items returns 15 with `hasMore` false; invalid sort or page falls back to defaults; duplicate names get `-2` slugs; and

```php
/** @dataProvider oddSearches */
public function test_odd_search_text_is_literal(string $q, int $expected): void {
    $this->seedProducts(['100% kraft', 'kraft_box', 'Chef\'s tray', 'كوب ورقي', 'Plain cup']);
    $this->assertSame($expected, $this->products->search(new ProductQuery(q: $q))['total']);
}
public static function oddSearches(): array { return [['%',1], ['_',1], ["chef's",1], ['كوب',1], ['☕',0], ["' OR 1=1 --",0]]; }
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement; escape `\ % _` for `LIKE`; sort values come from a fixed map, never from input.
- [ ] **Step 4:** PASS. **Step 5:** Commit `feat(cms): catalogue data and search`.

### Task 7: Admin categories, products and images

**Files:** Create `app/Uploads/ImageStore.php`, `app/Admin/{Categories,Products,Lookups}Controller.php`, `templates/admin/{categories,category-edit,products,product-edit,lookups}.php`. Test: `tests/AdminCatalogueTest.php`.

**Interfaces — Consumes:** Task 6 repositories. **Produces:** `ImageStore::store(array $file, string $folder): string` (public path under `/uploads/`).

Image rules: JPG, PNG or WebP by file content; ≤ 8 MB and ≤ 6000px per side; re-encoded to WebP, longest side ≤ 1200px, quality 82, transparency kept, random name. Product editor fields, exactly: name, category, material, types, image, badge, sizes, price (blank = on request), SKU, short description, pack quantity, lid options, specs, related products, Published. Materials and types are managed on one lookups screen under Collections → Products. Deleting asks for confirmation; products are hidden rather than deleted once a request uses them (enforced in Task 10).

- [ ] **Step 1: Failing tests:** SVG, a PHP file renamed `.jpg` and a 9 MB image are refused with a field message; a 3000px PNG becomes ≤ 1200px WebP; blank price stores `NULL`; price `-1` or `abc` is a field error and typed values stay in the form; editing without a new image keeps the old one; category in use cannot be deleted; signed-out POSTs change nothing.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS; check both editors at 375px. **Step 5:** Commit `feat(cms): manage categories and products`.

### Task 8: Import the current catalogue

**Files:** Create `app/Import/CatalogueImporter.php`, `bin/import-content`, `database/seed/price-choices.json`. Test: `tests/ImportTest.php`.

**Interfaces — Produces:** `CatalogueImporter::scan(string $siteRoot): array{products:array, categories:array, conflicts:array<string, float[]>}`; `import(array $scan, array $priceChoices): array{imported:int, hidden:string[]}`.

Read product cards with `DOMDocument`. Ignore line totals on `request-for-quote.html` and `thank-you.html`, and the sample products in `request-drawer.js`. Home grid gives the 16 categories. Run twice must not duplicate.

- [ ] **Step 1: Failing tests** against the real repository root: conflicts are exactly `brown-ripple-wall-hot-coffee-cup` (148, 165), `kraft-deli-box-kdb` (96, 240), `kraft-lunch-box` (96, 196, 210); without choices those three are imported hidden with `NULL` price and listed; with a choice they are published at it; "Price on request" cards import as `NULL`; second import adds nothing; 16 categories.
- [ ] **Step 2:** FAIL. **Step 3:** Implement; re-encode images through `ImageStore`.
- [ ] **Step 4:** PASS; `php bin/import-content ..` prints the conflicts. **Ask the user for the three prices; do not choose them.**
- [ ] **Step 5:** Commit `feat(cms): import current catalogue`.

### Task 9: Public catalogue pages

**Files:** Create `app/Site/{Catalogue,Home}Controller.php`, `templates/site/{products,product,search,home}.php`, `templates/partials/product-card.php`, `public/assets/js/catalogue.js`. Test: `tests/PublicCatalogueTest.php`.

**Interfaces — Produces:** routes `GET /products.html`, `/search.html`, `/product/{slug}`; `GET /product.html` → 301 to `/products.html`; `GET /api/products?slugs=a,b` → JSON `{products:[{slug,name,image,price,sizes,options,packQuantity}]}` (max 50 slugs, unknown ones omitted).

Every other product card in a fixed template (Eco bagasse, brands, industries, blog article) renders through `product-card.php` from a slug list held in that template until Release 2; a slug with no published product is skipped. `data-add="cup|box|bag|bagasse"` buttons change to product slugs. The wishlist stays in the browser and renders its saved slugs through `/api/products`. Add a test that fails if any file in `templates/site/` contains `QAR` followed by a digit, and one that every template slug exists after import.

Filters are a GET form (category, material, type checkboxes with counts, sort select), shown as a `<details>` panel below 1000px. Load more is a link to `?page=n+1` keeping filters; `catalogue.js` appends the new cards. Home categories and "New products" (4 latest published) come from the database. Hide the "Material" or "Type" group when empty.

- [ ] **Step 1: Failing tests:** price edited once shows on home, products, search, product page and API; hidden product is 404 and absent everywhere; filters and sort survive in the Load more link; no result shows the empty message; product page has no rating; unpriced shows "Price on request"; product name with `<script>` is escaped in HTML and attributes.
- [ ] **Step 2:** FAIL. **Step 3:** Implement from the current markup. **Step 4:** PASS; check filters with JavaScript off, then on at 320, 375, 768, 1280px. **Step 5:** Commit `feat(cms): public catalogue with search and filters`.

### Task 10: Quote requests, server side

**Files:** Create `app/Data/Quotes.php`, `app/Service/QuoteService.php`, `app/Uploads/ArtworkStore.php`, `app/Site/QuoteController.php`, `templates/mail/quote-{team,customer}.php`, `database/migrations/006_quotes.sql`. Test: `tests/QuoteTest.php`.

**Interfaces — Produces:**
- `POST /api/quote` (multipart): `source` (`form`|`drawer`), `submission_key` (UUID), `name`, `company`, `email`, `phone`, `area`, `needed_by`, `note`, `lpo`, `custom_printing`, `items` (JSON `[{slug,size,option,quantity}]`), `artwork`, `website` (hidden trap, must be empty), `started_at` (signed timestamp)
- Replies: 201 `{reference}`; 422 `{errors:{field:message}, removed:[{slug,name}]}`; 429; 413
- `ArtworkStore::store(array $file): array{path,original_name,mime,size}`; `Quotes::find(int)`, `list(?string $status, string $q)`, `setStatus(int, string)`, `setQuotedTotal(int, ?float)`
- `Products::delete(int $id): void` — add to Task 6's class and the product editor; throws `DomainException` ("Hide it instead") when any quote item uses the product

Rules: name 1–80; phone is 8 digits after an optional `+974`; email required for `form`, optional for `drawer`, valid if given; ≤ 50 items, quantity 1–10000; at least one item or a note. Reference is `OP-` + `10000 + id`. Status starts `Pending`. Estimate = Σ database price × quantity; unpriced items excluded and `has_unpriced` set. Items copy name, size, option, quantity, unit price. Artwork: `.pdf`, `.ai`, `.png`, ≤ 20 × 1024 × 1024 bytes, content type PDF, PostScript or PNG, matching the extension (`.ai` may be PDF or PostScript). 5 submissions per 10 minutes per IP; reject if sent under 3 seconds after `started_at`.

- [ ] **Step 1: Failing tests:** a browser-sent `price` is ignored; estimate and `has_unpriced` correct; form without email fails, drawer without email succeeds; no items and no note fails; each artwork rule; unknown or hidden slug returns 422 with `removed` and stores nothing; a product used by a request cannot be deleted, an unused one can; a throwing mail sender still gives 201 with the row stored; team mail goes to `notify.email`, customer mail only if email given; trap field stores nothing; and

```php
public function test_same_submission_key_returns_same_reference_once(): void {
    $a = $this->submitQuote(['submission_key' => self::KEY]);
    $b = $this->submitQuote(['submission_key' => self::KEY]);
    $this->assertSame(json_decode($a->body)->reference, json_decode($b->body)->reference);
    $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) FROM quote_requests')->fetchColumn());
    $this->assertSame(1, $this->outboxCount('quote-team'));
}
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. Unique index on `submission_key`; on a duplicate-key error return the stored reference. Insert request, items and outbox rows in one transaction; flush the outbox after commit and swallow send errors.
- [ ] **Step 4:** PASS. **Step 5:** Commit `feat(cms): store and email quote requests`.

### Task 11: Connect the drawer and quote form

**Files:** Modify `public/assets/js/request-drawer.js`, `public/assets/js/home.js`; create `public/assets/js/quote-form.js`; modify `templates/site/{request-for-quote,thank-you}.php`. Test: `tests/browser/quote-flow.md` plus `tests/QuotePagesTest.php`.

**Interfaces — Consumes:** `/api/products`, `/api/quote`. **Produces:** `window.opRequest.items(): Array<{id,qty,sel}>`, `window.opRequest.clear()`.

Drawer changes: remove the built-in `PRODUCTS` list and card-registered definitions, and load by slug from the API; remove the client-made `OP-` number and show the server reference; replace the `setTimeout` demo send with the POST; add an optional email field labelled `Email` with the note `Add your email to track this request`. The quote form's side panel renders the saved list instead of the three sample rows. The thank-you page shows the real reference and says a copy was emailed only when an email was given; no "Track my request" link in Release 1.

- [ ] **Step 1: Failing tests:** `QuotePagesTest`: neither page contains `QAR 3,468`, `Demo form` or `Track my request`. In `quote-flow.md` write these browser scripts with expected results: (a) send from drawer and form, each appears in the database; (b) **offline or forced 500: items, name, phone, email and note are all still there, an error shows, retry succeeds with the same `submission_key`**; (c) **saved list with `cup`, a hidden product and a valid one: the first two are named and removed, the third sends**; (d) double tap sends once; (e) artwork over 20 MB shows the size message and keeps the form.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. Create `submission_key` with `crypto.randomUUID()` per list and keep it until success; disable Send while busy; clear storage only on 201.
- [ ] **Step 4:** PHPUnit PASS; run every script (a–e) in the browser at 375px, no console errors. **Step 5:** Commit `feat(cms): send requests from drawer and quote form`.

### Task 12: Contact messages

**Files:** Create `app/Data/Messages.php`, `app/Service/ContactService.php`, `app/Site/ContactController.php`, `templates/mail/contact-{team,customer}.php`, `database/migrations/007_messages.sql`; modify `templates/site/contact.php`. Test: `tests/ContactTest.php`.

**Interfaces — Produces:** `POST /contact.html` (works without JavaScript; success redirects to `/contact.html?sent=1`); `Messages::list(bool $unreadOnly, string $q)`, `unreadCount(): int`, `markRead(int, bool)`, `delete(int)`.

Fields: `name`, `email`, `company`, `topic` (`Custom printing`, `Bulk pricing`, `Delivery`, `Something else`), `message` (1–4000). Same trap, timing, rate-limit and `submission_key` rules as quotes.

- [ ] **Step 1: Failing tests:** valid post stores, queues two mails and redirects; each invalid field redisplays with typed values escaped; unknown topic refused; mail failure still stores; resubmitting the same key stores once.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(cms): contact messages`.

### Task 13: Admin inboxes and dashboard

**Files:** Create `app/Admin/{Dashboard,Quotes,Messages}Controller.php`, `templates/admin/{dashboard,quotes,quote,messages,message}.php`. Test: `tests/AdminInboxTest.php`.

Dashboard: Pending requests, unread messages, failed emails (with Retry). Quotes: filter by status, search reference, name, company, email; detail; set status (`Pending`, `Quoted`, `Approved`, `Delivered`) and quoted total (blank or ≥ 0); download artwork at `/admin/quotes/{id}/artwork`; delete with confirmation (also removes artwork). Opening a message marks it read; it can be marked unread or deleted. If cron is unavailable, loading the dashboard flushes up to 5 queued emails.

- [ ] **Step 1: Failing tests:** artwork download signed out → 302 with no file bytes; signed in → `Content-Disposition: attachment`; no public URL reaches the file; invalid status or total refused; script text from a submission renders escaped in list and detail; counts match; delete needs POST with CSRF and removes the file.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(cms): quote and message inboxes`.

### Task 14: Deployment package and release checks

**Files:** Create `bin/backup`, `bin/package`, `cms/README.md`; modify root `README.md`.

- [ ] **Step 1:** `bin/package` builds `cms/build/oslopack-r1.zip` with `composer install --no-dev`, minified public CSS and JS, and no `config.php`, `storage` contents, uploads or tests. `bin/backup` dumps the database and archives `storage/artwork` and `public/uploads` to a private folder.
- [ ] **Step 2:** Unzip into the scratchpad, point it at an empty database, run `check-host`, `migrate`, `create-admin`, `import-content`; sign in and send one request and one message with the `file` mail driver.
- [ ] **Step 3:** Restore a backup into a second database and confirm row counts and one artwork file.
- [ ] **Step 4:** Full `vendor/bin/phpunit`; layout check of every public and admin page at the 13 widths (320, 360, 375, 414, 600, 768, 1000, 1001, 1024, 1099, 1100, 1280, 1440); `git ls-files` shows no secrets, uploads or customer data.
- [ ] **Step 5:** Document hosting setup, cron line (`bin/send-mail` every 5 minutes, `bin/backup` daily), SMTP settings and the no-SSH setup page. State what is untested until real hosting exists: SMTP delivery, `.htaccess`, upload limits, a real phone.
- [ ] **Step 6:** Commit `docs(cms): deployment and release checks`.
