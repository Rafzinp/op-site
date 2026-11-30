/* Shared header behaviour: announcement dismiss, full-screen menu, search panel.
   Load BEFORE request-drawer.js so a panel closes before the drawer handles the same click.
   Without JavaScript the header links still work (search goes to search.html). */
(function () {
  var script = document.currentScript;
  var ROOT = new URL('../../', script.src);
  var url = function (p) { return new URL(p, ROOT).href; };
  var header = document.querySelector('.oh');
  if (!header) return;

  /* ---------- announcement bar ---------- */
  var note = document.querySelector('.oh-note'), NOTE_KEY = 'oslopack-note-closed';
  if (note) {
    try { if (sessionStorage.getItem(NOTE_KEY)) note.hidden = true; } catch (e) {}
    var nx = note.querySelector('.oh-x');
    if (nx) nx.addEventListener('click', function () {
      note.hidden = true;
      try { sessionStorage.setItem(NOTE_KEY, '1'); } catch (e) {}
    });
  }

  /* ---------- shared panel behaviour ---------- */
  var icon = function (d, s) { return '<svg width="' + (s || 22) + '" height="' + (s || 22) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; };
  var I = { x: '<path d="M6 6l12 12M18 6 6 18"/>', next: '<path d="m9 6 6 6-6 6"/>', back: '<path d="m15 6-6 6 6 6"/>', arrow: '<path d="M4 12h16m-6-6 6 6-6 6"/>', search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>', user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/>' };
  var FOCUSABLE = 'a[href],button:not([disabled]),input,select,textarea';
  var scrim = document.createElement('div'); scrim.className = 'oh-scrim';
  document.body.appendChild(scrim);
  var current = null, opener = null, inerted = [], lockPad = '';

  function makePanel(cls, label, html) {
    var el = document.createElement('div');
    el.className = 'oh-panel ' + cls;
    el.id = cls;
    el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); el.setAttribute('aria-label', label);
    el.innerHTML = html;
    document.body.appendChild(el);
    el.addEventListener('click', function (e) { if (e.target.closest('[data-oh-close]')) close(); });
    return el;
  }
  function open(panel, from, focusEl) {
    if (current) return;
    current = panel; opener = from;
    var w = document.documentElement.clientWidth;
    document.body.style.overflow = 'hidden';
    var gap = document.documentElement.clientWidth - w;
    lockPad = document.body.style.paddingRight;
    if (gap > 0) document.body.style.paddingRight = gap + 'px';
    inerted = [].filter.call(document.body.children, function (el) { return el !== panel && el !== scrim && el.tagName !== 'SCRIPT' && !el.inert; });
    inerted.forEach(function (el) { el.inert = true; });
    panel.classList.add('on'); scrim.classList.add('on');
    if (from) from.setAttribute('aria-expanded', 'true');
    focusEl.focus({ preventScroll: true });
  }
  function close() {
    if (!current) return;
    var was = current; current = null;
    was.classList.remove('on'); scrim.classList.remove('on');
    document.body.style.overflow = ''; document.body.style.paddingRight = lockPad;
    inerted.forEach(function (el) { el.inert = false; }); inerted = [];
    if (opener) { opener.setAttribute('aria-expanded', 'false'); opener.focus({ preventScroll: true }); }
    opener = null;
  }
  scrim.addEventListener('click', close);
  document.addEventListener('keydown', function (e) {
    if (!current) return;
    if (e.key === 'Escape') { e.preventDefault(); return close(); }
    if (e.key !== 'Tab') return;
    var f = [].filter.call(current.querySelectorAll(FOCUSABLE), function (el) { return el.offsetParent !== null; });
    var a = document.activeElement, first = f[0], last = f[f.length - 1];
    if (e.shiftKey && (a === first || !current.contains(a))) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && (a === last || !current.contains(a))) { e.preventDefault(); first.focus(); }
  });

  /* ---------- menu ---------- */
  /* second level, keyed by the top-level link's href in the header nav */
  var SUB = {
    'products.html': [['All products', 'products.html'], ['Eco bagasse', 'category-eco-bagasse.html'], ['Kraft products', 'products.html'], ['Paper cups', 'products.html'], ['Microwavable', 'products.html'], ['Aluminium', 'products.html']],
    'industries.html': [['All industries', 'industries.html'], ['Cafés & Coffee', 'industries/cafes.html'], ['Takeaway & Restaurants', 'industries/restaurants.html'], ['Hotels & Caterers', 'industries/hotels.html']],
    'about.html': [['About us', 'about.html'], ['Our brands', 'brands.html'], ['Reviews', 'reviews.html']],
    'blog.html': [['Blog', 'blog.html'], ['FAQs', 'faqs.html'], ['Shipping policy', 'shipping-policy.html']]
  };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var here = location.pathname;
  var top = [].map.call(header.querySelectorAll('.oh-nav a'), function (a) {
    var name = (a.getAttribute('aria-label') || a.textContent).trim();
    var key = Object.keys(SUB).filter(function (k) { return url(k) === a.href; })[0];
    return { name: name, href: a.href, sub: key ? SUB[key] : null, on: a.classList.contains('on') };
  });
  var link = function (name, href) {
    var cur = new URL(href).pathname === here ? ' aria-current="page"' : '';
    return '<li><a href="' + href + '"' + cur + '>' + esc(name) + '</a></li>';
  };
  var views = '<div class="oh-view" data-view="root"><nav aria-label="Menu"><ul class="oh-list">' +
    top.map(function (t, i) {
      if (!t.sub) return link(t.name, t.href);
      return '<li><button type="button" data-oh-sub="' + i + '"' + (t.on ? ' aria-current="page"' : '') + '><span>' + esc(t.name) + '</span>' + icon(I.next, 18) + '</button></li>';
    }).join('') + '</ul></nav>' +
    '<a class="oh-promo" href="' + url('request-for-quote.html') + '"><img src="' + url('assets/img/doop/UxehFNMs44.webp') + '" alt=""><span><em>Custom printing</em>Custom printed cups and bags, from 500 pieces</span>' + icon(I.arrow, 18) + '</a>' +
    '<a class="oh-mine" href="' + url('quotes-history.html') + '">' + icon(I.user, 20) + 'My requests</a>' +
    '<div class="oh-visit"><strong>Talk to our team</strong>Shop B28, Retaj Building, Salwa Road, Doha, Qatar<div><a href="tel:+97470188064">+974 7018 8064</a><a href="https://wa.me/97470188064">WhatsApp</a><a href="' + url('contact.html') + '">Contact page</a></div></div></div>' +
    top.map(function (t, i) {
      if (!t.sub) return '';
      return '<div class="oh-view" data-view="' + i + '" hidden><h2>' + esc(t.name) + '</h2><ul class="oh-list">' + t.sub.map(function (s) { return link(s[0], url(s[1])); }).join('') + '</ul></div>';
    }).join('');
  var menu = makePanel('oh-menu', 'Menu',
    '<div class="oh-menu-top"><button type="button" class="oh-x" data-oh-close aria-label="Close menu">' + icon(I.x) + '</button><button type="button" class="oh-back" hidden>' + icon(I.back, 16) + 'Back</button></div><div class="oh-body">' + views + '</div>');
  var back = menu.querySelector('.oh-back'), body = menu.querySelector('.oh-body'), lastSub = null;
  function show(view) {
    [].forEach.call(menu.querySelectorAll('.oh-view'), function (v) { v.hidden = v.getAttribute('data-view') !== view; });
    back.hidden = view === 'root';
    body.scrollTop = 0;
  }
  menu.addEventListener('click', function (e) {
    var s = e.target.closest('[data-oh-sub]');
    if (s) { lastSub = s; show(s.getAttribute('data-oh-sub')); back.focus(); }
  });
  back.addEventListener('click', function () { show('root'); if (lastSub) lastSub.focus(); });
  var burger = header.querySelector('[data-oh-menu]');
  if (burger) {
    burger.setAttribute('aria-controls', menu.id);
    burger.addEventListener('click', function () { show('root'); open(menu, burger, menu.querySelector('[data-oh-close]')); });
  }
  /* the burger disappears above 1000px, so the menu must not stay open there */
  var wide = matchMedia('(min-width:1001px)');
  var onWide = function () { if (wide.matches && current === menu) close(); };
  if (wide.addEventListener) wide.addEventListener('change', onWide); else wide.addListener(onWide);

  /* ---------- search ---------- */
  var trigger = header.querySelector('[data-oh-search]');
  if (!trigger || /\/search\.html$/.test(here)) return; /* search.html already is the search screen */
  var PRODUCTS = [
    ['Brown ripple wall hot coffee cup', 'Kraft · 4 oz, 8 oz', 'QAR 165', 's42i_1wWn0', 'cup'],
    ['Black ripple wall hot coffee cup', 'Paper · 4 oz, 8 oz', 'QAR 172', 'OuKY4kor4N', 'cup'],
    ['Kraft lunch box', 'Kraft · 500 ml to 2100 ml', 'QAR 196', 'YwEEE2h7Sj', 'box'],
    ['Kraft deli box (KDB)', 'Kraft · 650 ml to 1800 ml', 'QAR 96', '_bXvhZgME-', 'box']
  ];
  var CATS = [['Paper cups', 9], ['Kraft products', 8], ['Eco bagasse', 3], ['Wrap & paper bags', 4]];
  var CHIPS = ['Coffee cup', 'Lunch box', 'Deli box', 'Kraft'];
  var search = makePanel('oh-search', 'Search products',
    '<div class="oh-sbar">' + icon(I.search, 20) + '<input type="search" placeholder="Search cups, boxes, bags…" aria-label="Search products" autocomplete="off" enterkeyhint="search"><button type="button" class="oh-x" data-oh-close aria-label="Close search">' + icon(I.x, 20) + '</button></div>' +
    '<div class="oh-body"><div class="oh-idle"><span class="oh-label">Popular searches</span><div class="oh-chips">' + CHIPS.map(function (c) { return '<button type="button" class="oh-chip">' + c + '</button>'; }).join('') + '</div>' +
    '<div class="oh-cats"><span class="oh-label">Categories</span>' + CATS.map(function (c) { return '<a href="' + url(c[0] === 'Eco bagasse' ? 'category-eco-bagasse.html' : 'products.html') + '"><span>' + esc(c[0]) + '</span><em>' + c[1] + '</em></a>'; }).join('') + '</div></div>' +
    '<div class="oh-res" hidden><span class="oh-label" role="status" aria-live="polite"></span>' + PRODUCTS.map(function (p) {
      return '<div class="oh-row"><a class="oh-thumb" href="' + url('product.html') + '" tabindex="-1" aria-hidden="true"><img src="' + url('assets/img/doop/' + p[3] + '.webp') + '" alt="" loading="lazy"></a><a href="' + url('product.html') + '"><h3>' + esc(p[0]) + '</h3><p>' + p[1] + '</p></a><b>' + p[2] + '</b><button type="button" data-add="' + p[4] + '">+ Add to request</button></div>';
    }).join('') + '<p class="oh-empty" hidden>No results. Try a different word.</p></div>' +
    '<a class="oh-all" href="' + url('products.html') + '">Browse all products</a></div>');
  var input = search.querySelector('input'), idle = search.querySelector('.oh-idle'), res = search.querySelector('.oh-res');
  var rows = [].slice.call(res.querySelectorAll('.oh-row')), count = res.querySelector('.oh-label'), empty = res.querySelector('.oh-empty');
  var texts = PRODUCTS.map(function (p) { return (p[0] + ' ' + p[1]).toLowerCase(); });
  function run() {
    var words = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean), n = 0;
    idle.hidden = words.length > 0; res.hidden = !words.length;
    rows.forEach(function (r, i) {
      var on = words.every(function (w) { return texts[i].indexOf(w) > -1; });
      r.hidden = !on; if (on) n++;
    });
    empty.hidden = n > 0;
    count.textContent = words.length ? 'Products · ' + n + ' result' + (n === 1 ? '' : 's') : '';
  }
  input.addEventListener('input', run);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && input.value.trim()) location.href = url('search.html') + '?q=' + encodeURIComponent(input.value.trim());
  });
  search.addEventListener('click', function (e) {
    var c = e.target.closest('.oh-chip');
    if (c) { input.value = c.textContent; run(); input.focus(); }
  });
  trigger.setAttribute('aria-haspopup', 'dialog');
  trigger.setAttribute('aria-expanded', 'false');
  trigger.addEventListener('click', function (e) {
    if (e.metaKey || e.ctrlKey || e.shiftKey) return;
    e.preventDefault();
    input.value = ''; run();
    open(search, trigger, input);
  });
  /* adding from the results hands over to the request drawer */
  document.addEventListener('click', function (e) {
    if (current === search && search.contains(e.target) && e.target.closest('[data-add]')) close();
  }, true);
})();
