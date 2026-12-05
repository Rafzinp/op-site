# oslopack admin dashboard: design

Date: 2026-12-01 · Status: waiting for approval · No code written yet

## Intent
Let the oslopack team edit what the website shows and receive what visitors send, without editing HTML. Today the forms send nothing and every change means editing files.

**Success:** an admin can change a product price once and see it everywhere; every submitted request is stored, even if email fails; the public pages keep their current design.

## Scope
The approved website audit is the full scope (no reference spec). Nothing is built unless the website shows or uses it.

**Not building:** blog tags, password accounts for customers, payment or checkout, stock, shipping-rate rules, languages, job applications, analytics settings, redirects manager, schema or social-preview fields, popups, wishlist administration, media library, newsletter campaign sending.

**Failure, even if it works:** invented content presented as real; an admin field that changes nothing on the site; a lost enquiry; a public page that looks or behaves worse than today.

## Constraints
- Shared PHP hosting with MySQL or MariaDB. The public site moves there; GitHub keeps the code.
- English only. The current responsive design, header, menu and request drawer stay.
- The repository is public: no passwords, keys, customer data or uploads in git.

## Approaches
| Approach | Trade-off | Result |
|---|---|---|
| Laravel with Filament | Ready-made admin screens and sign-in; needs more from the host | Not chosen |
| **Plain PHP and MySQL** | Runs with few host requirements and no framework; we write and test the admin, sign-in and security code ourselves | **Chosen by you** |
| Static pages plus a PHP data service | Less template work; content depends on JavaScript | Not chosen |

## How it works
PHP builds each page from the database when it is requested, so a saved change is live at once. No page cache in the first release.

- **PHP:** 8.3 or newer, with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` (with WebP). This Mac has PHP 8.5 and those extensions, so code must avoid features newer than 8.3.
- **Libraries:** PHPMailer for SMTP; PHPUnit for tests only. Composer is needed on the development machine (not installed here yet), not on the host: the release package includes the libraries.
- **No framework.** A single entry file, a small route list, PHP template files and PDO.

```
cms/
  public/      only web-visible folder: index.php, .htaccess, assets, public images
  app/         Http (routes, request checks) · Admin · Site · Data (one class per table group) · Mail · Security
  templates/   layout, header, footer, one file per page type, admin screens
  database/    numbered SQL migrations, content import
  storage/     private: artwork, logs (never web-visible)
  bin/         migrate, create-admin, send-mail, backup
  tests/
config.php     on the server only, outside the web root, not in git
```
`app`, `templates`, `storage` and the config sit outside the web root. If the host cannot do that, we stop and review before deploying. The current static files stay at the repository root as the GitHub preview until the new site goes live.

**Addresses:** existing fixed pages keep their names (`/products.html`, `/about.html`). Items become `/product/<slug>`, `/blog/<slug>`, `/category/<slug>`; industries keep `/industries/<slug>.html`. Old single-item addresses redirect.

**One header and footer.** The homepage footer and the other pages' footer are merged into one template.

## Data
| Group | Tables |
|---|---|
| Catalogue | products, product_sizes, product_options (lid), product_specs, product_related, categories, materials, types |
| Content | pages, page_sections, posts, post_blocks, post_products, blog_categories, faqs, faq_placements, industries (and their cards, reasons, steps, products), brands (and chips, products), certifications, client_logos, team_members, suppliers |
| Inbox | quote_requests, quote_items, contact_messages, reviews, subscribers |
| System | settings, nav_links, seo_meta, admin_users, tokens, customer_sessions, rate_limits, email_outbox |

- **One price per product**, in QAR per carton, or "Price on request". Sizes and lids do not change the price, as today.
- **Quote items keep a copy** of name, options, quantity and unit price, so later edits do not change old requests. The server calculates estimates; prices sent by the browser are ignored.
- **Page sections have fixed fields** matching the template. No page builder and no free HTML. Blog bodies are blocks (heading, paragraph, quick rule); policies are heading and text. This avoids accepting raw HTML.
- Products and posts can be **Published or Hidden**. Items used by an old request are hidden, not deleted.

## Public features
**Catalogue.** Search, category, material and type filters, sort (latest, price low to high, high to low) and Load more run on the server through the address bar, so they work without JavaScript; JavaScript only makes them smoother. The drawer reads product data from the server instead of its built-in list.

**Quote requests.** The quote form and the drawer save to one inbox with a server-issued reference. Artwork: PDF, AI or PNG up to 20 MB. Status: Pending, Quoted, Approved, Delivered. The admin enters the quoted total. A request needs at least one item or a note. "Price on request" items are left out of the estimate and marked, as the drawer does today. Contact messages are marked read or unread, which drives the dashboard count.

**Email sign-in (My requests).** The customer enters an email and gets a link that works once and expires after 15 minutes. The link opens a "Sign in" button, so email scanners do not use it up. The page replies the same way whether or not the address is known. They see only requests with their email: status, totals, View, and Reorder (copies items at current prices into the request list).

**Save as draft.** Saves the form to that email address and sends a sign-in link to reopen it. Drafts do not appear in the admin inbox. Artwork is attached when the request is sent, not stored in drafts.

**Drawer email (my proposal, please check).** The drawer asks for name and phone only, so its requests could never appear in My requests. I propose an **optional** email field, with the note "Add your email to track this request". Without it, only the team sees the request.

**Reviews.** Rating, name, role and area, business type, text, optional photo, and consent to publish. Nothing shows until approved. The admin can approve or reject, not rewrite the customer's words. Rating and counts use approved reviews only. A review sent from a product page also counts on that product. Empty state until the first one.

**Newsletter.** Sign-up, confirmation by email, unsubscribe link, CSV export (protected against spreadsheet formula injection).

**Other.** Social links, team, suppliers, clients and catalogue button are hidden while empty. Careers is an editable page with an email to apply.

## Admin
Menu as approved: Overview, Content, Collections, Inbox, Appearance, SEO, Administration. Server-rendered at `/admin`, usable on a phone. Each list has search where it is long, and each editor shows only the fields its page displays. Deleting asks for confirmation. Images are uploaded inside the editor.

## Security and reliability
- Admin passwords stored with `password_hash`; reset and invite links are single-use and expiring; only hashes of tokens are stored. The first admin is created by a command, or by a one-time setup page that disables itself if the host has no SSH.
- Secure, HttpOnly, SameSite cookies; new session ID at sign-in; CSRF token on every change; all output escaped; prepared statements for all queries.
- Sign-in, forms and link requests are rate-limited. Forms use a hidden trap field and a timing check, with no CAPTCHA.
- Uploads: type checked from file content, size limits, random names. Artwork is private and downloads only for signed-in admins. Public images are re-encoded to WebP. New SVG uploads are refused because SVG can carry scripts; existing logos are imported as files.
- **Submissions are saved before any email is sent.** Failed emails stay in a queue and retry by cron; without cron, on the next admin visit. The dashboard shows failures.
- Errors are logged privately and visitors see a plain message. HTTPS only.
- Daily database and upload backup through the host or cron, with one restore tested before launch. The privacy policy needs updating to describe the stored data; how long to keep it is your decision before launch.

## Content migration
An import script copies the current page text, products and images into the database. **Not imported:** sample reviews and ratings, sample quote history, team and supplier placeholders, sample authors. Client logos are imported hidden until you confirm permission. Where one product has different prices, the script lists them and you choose.

## Releases
| Release | Contents | Done when |
|---|---|---|
| 1 (P1) | Foundation, admin sign-in and users, emails, products and categories, search and filters, quote and contact inboxes, contact details and announcement bar | A product edit appears everywhere; a request and a message arrive and email correctly |
| 2 (P2) | My requests, reviews, home, industries, brands, blog, FAQs, category pages, menus and footer, settings, SEO | Each listed page is editable |
| 3 (P3) | Newsletter, drafts, certifications, logos, team, suppliers, About, policies, careers, social links, catalogue PDF | Every audit row works |

I recommend going live **after Release 3**, testing on a private staging address along the way. An earlier launch is possible, but unfinished pages would keep fixed text and unfinished features would have to be hidden. Each release gets its own implementation plan and pull request.

## Testing
- PHPUnit for prices and estimates, sign-in links, permissions, rate limits, upload checks and review totals.
- End-to-end checks against a local MariaDB: each form, the email queue (captured locally, nothing sent to real addresses), each admin editor.
- Security checks: signed-out access to admin and artwork, one customer reading another's request, missing CSRF token, script text in every input.
- The earlier layout checks (13 widths) on every public and admin page, then a real iPhone and Android phone.

## Left to the builder
Class and column names, admin visual styling (reusing the site's colours and type), validation wording and test layout.

## Needed from you
Hosting details (PHP and database versions, document-root control, SSH or FTP, cron, SMTP, upload limit, domain, HTTPS), real products and prices, other real content, and permission for client logos. Development can start before these; deployment cannot.
