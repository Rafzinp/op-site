/* Wishlist page: builds the grid from the products the visitor saved with the hearts.
   Ids live under oslopack-wishlist; name, price and image under oslopack-wish-defs
   (written by request-drawer.js from the product cards). */
(function () {
  var KEY = 'oslopack-wishlist', DEFS = 'oslopack-wish-defs';
  var grid = document.querySelector('.wg'), tpl = document.getElementById('wish-card');
  var empty = document.querySelector('.wish-empty'), count = document.getElementById('n'), all = document.getElementById('wish-all');
  if (!grid || !tpl || !empty) return;
  var read = function (k, fallback) { try { return JSON.parse(localStorage.getItem(k)) || fallback; } catch (e) { return fallback; } };
  var ids = read(KEY, []), defs = read(DEFS, {});
  if (!Array.isArray(ids)) ids = [];

  function refresh() {
    var n = grid.children.length;
    count.textContent = n ? n + ' saved item' + (n === 1 ? '' : 's') : '';
    grid.hidden = !n; grid.style.display = n ? 'grid' : 'none';
    all.hidden = !n; empty.hidden = !!n;
  }

  ids.forEach(function (id) {
    var d = defs[id];
    if (!d || typeof d.name !== 'string' || !/^assets\/[\w\-./]+$/.test(d.img)) return;
    var card = tpl.content.firstElementChild.cloneNode(true);
    var img = card.querySelector('img'), fav = card.querySelector('.fav'), add = card.querySelector('[data-quick-add]');
    img.src = d.img; img.alt = d.name;
    fav.setAttribute('data-wish', id); fav.setAttribute('aria-label', 'Remove from wishlist: ' + d.name);
    add.setAttribute('data-quick-add', id); add.setAttribute('aria-label', 'Add to cart: ' + d.name);
    add.setAttribute('data-name', d.name); add.setAttribute('data-price', d.price); add.setAttribute('data-img', d.img);
    add.setAttribute('data-sizes', (d.sizes || []).join('|'));
    card.querySelector('h4').textContent = d.name;
    card.querySelector('.pf b').textContent = 'QAR ' + Number(d.price).toLocaleString('en-US');
    grid.appendChild(card);
  });
  refresh();

  var timers = new WeakMap();
  grid.addEventListener('click', function (e) {
    var fav = e.target.closest('.fav'), add = e.target.closest('[data-quick-add]');
    if (fav) {
      e.preventDefault();
      var id = fav.getAttribute('data-wish');
      try { localStorage.setItem(KEY, JSON.stringify(read(KEY, []).filter(function (x) { return x !== id; }))); } catch (err) {}
      fav.closest('.pd').remove(); refresh();
    } else if (add) {
      e.preventDefault();
      var api = window.opRequest, label = add.querySelector('.lb');
      if (!api || !api.quickAdd) return;
      api.quickAdd(add.getAttribute('data-quick-add'), { name: add.dataset.name, price: add.dataset.price, img: add.dataset.img, sizes: (add.dataset.sizes || '').split('|').filter(Boolean) }, add);
      add.classList.add('added'); label.textContent = 'Added to cart';
      clearTimeout(timers.get(add));
      timers.set(add, setTimeout(function () { add.classList.remove('added'); label.textContent = 'Add to cart'; }, 1800));
    }
  });
  /* the drawer's saved-items view adds only what is not in the request yet */
  all.addEventListener('click', function () { if (window.opRequest && window.opRequest.open) window.opRequest.open('wish', all); });
  /* removing a saved item inside the drawer updates this page too */
  new MutationObserver(function () {
    var saved = read(KEY, []), changed = false;
    [].slice.call(grid.children).forEach(function (card) {
      if (saved.indexOf(card.querySelector('.fav').getAttribute('data-wish')) < 0) { card.remove(); changed = true; }
    });
    if (changed) refresh();
  }).observe(document.querySelector('.rq') || document.body, { childList: true, subtree: true });
})();
