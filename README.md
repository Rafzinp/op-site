# oslopack-site

Static HTML build of the oslopack website design (from the Doop canvas). No framework: plain HTML, CSS and a little JavaScript. The source runs as it is; a small build step makes a minified copy for deployment.

## Run it

Open `index.html` in a browser, or serve the folder so paths behave like production:

```bash
python3 -m http.server 8080
# then open http://localhost:8080
```

## Build for deployment

```bash
npm install
```

```bash
npm run build
```

This writes a minified copy to `dist/` (ignored by git). The `v2/` design draft is not included. Deploy `dist/`, and keep editing the source files. Only assets that a page, stylesheet or script names by file name are copied, so write file names out in full instead of building them from pieces in JavaScript. Preview the result with `npm run serve:dist` at http://localhost:8081.

## Admin and PHP site

`cms/` holds a PHP and MySQL version of this site with an admin dashboard. See [cms/README.md](cms/README.md). The static pages here remain the GitHub Pages preview.

## Pages

| File | Page |
|---|---|
| `index.html` | Home, with the sub-brands section (Oslo Pack, Safe Pack, Oslo Fresh, Oslo Soft) |
| `product.html` | Product detail (Paper cup 8 oz) |
| `blog.html`, `blog-article.html` | Blog index and sample article |
| `request-for-quote.html`, `thank-you.html`, `quotes-history.html` | Quote pages |
| `wishlist.html`, `reviews.html` | Account and social proof |
| `about.html`, `contact.html`, `faqs.html` | Company and help |
| `shipping-policy.html`, `refund-policy.html`, `privacy-policy.html`, `terms.html` | Policies |

## Add to request (no payment)

Product cards, the product page and the blog article have an **Add to request** button that opens a right-side drawer:

1. Product and quantity (options, stepper, quick picks, live estimate)
2. Review and send (edit quantities, contact name, WhatsApp, delivery area, note)
3. Sent (reference number and next steps)

Wire it to any button with `data-add="cup|box|bag|bagasse"`. Any element with `data-open-request` opens the review step, and `data-request-count` shows the item count.

The drawer keeps the request in `localStorage` only. **Nothing is sent anywhere yet.** To go live, post the items and contact details to your backend or support inbox inside the `send` case of `assets/js/request-drawer.js`.

## Structure

```
assets/css/header.css    shared announcement bar, header, search row, mobile menu
assets/js/header.js      menu open/close, hide-on-scroll search row
assets/css/home.css      homepage styles
assets/js/home.js        homepage motion, marquee, wishlist hearts, quick add
assets/css/chrome.css    tokens, buttons, footer and responsive grids for the other pages
assets/css/drawer.css    request drawer
assets/js/site.js        click-through for [data-href] cards
assets/js/request-drawer.js
assets/img/              logo, product photos, brand logos
scripts/build.mjs        minified build into dist/
```

## Responsive layouts

Outside the homepage, give a grid the `g` class and set its desktop columns with `style="--cols:1fr 1fr"`. Below 1000px it becomes one column unless it also has a modifier: `g-t2` (two, then one on phones), `g-m` (unchanged until 700px), `g-p` (product cards: three, then two), `g-2` or `g-3` (fixed count), `g-4` (unchanged). The rules are in `assets/css/chrome.css`.

## Header

The header markup is repeated in every page (there are no HTML includes), so a navigation change must be made in each file. Below 1100px it shows the menu button, logo, request list and a search row; the menu is a native `<dialog>`. `search.html` leaves the search row out because it has its own field.

## Notes

- `search.html` filters only its few static sample products. Real search needs product data.
- Copy, prices, authors, reviews and quote numbers are placeholders from the design.
- `request-for-quote.html` is the static design of the full quote form.
