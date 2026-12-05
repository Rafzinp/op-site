/* Catalogue pages: filters, load more, wishlist, add buttons and the product page. Works with cards added later. */
(function () {
  var KEY = 'oslopack-wishlist';
  var saved = function () { try { var r = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(r) ? r.filter(function (x) { return typeof x === 'string'; }) : []; } catch (e) { return []; } };
  var store = function (a) { try { localStorage.setItem(KEY, JSON.stringify(a)); } catch (e) {} };
  var paint = function (root) { var on = saved(); root.querySelectorAll('[data-wish]').forEach(function (b) { b.setAttribute('aria-pressed', on.indexOf(b.getAttribute('data-wish')) > -1 ? 'true' : 'false'); }); };
  var api = function () { return window.opRequest || {}; };
  paint(document);

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-wish]');
    if (b) {
      e.preventDefault(); e.stopPropagation();
      var id = b.getAttribute('data-wish'), on = b.getAttribute('aria-pressed') !== 'true', list = saved().filter(function (x) { return x !== id; });
      if (on) list.push(id);
      store(list); b.setAttribute('aria-pressed', on ? 'true' : 'false');
      if (!on && document.getElementById('wl-grid')) wishlist();
      return;
    }
    var q = e.target.closest('[data-quick-add]');
    if (q && api().quickAdd) {
      e.preventDefault(); e.stopPropagation();
      api().quickAdd(q.getAttribute('data-quick-add'), null, q);
      q.classList.add('added'); setTimeout(function () { q.classList.remove('added'); }, 1800);
      return;
    }
    var all = e.target.closest('[data-add-all],[data-add-wishlist]');
    if (all && api().addMany) { e.preventDefault(); api().addMany(all.hasAttribute('data-add-wishlist') ? saved() : all.getAttribute('data-add-all').split(','), all); }
  });

  /* products page */
  var form = document.querySelector('.cat-form');
  if (form) {
    var wide = matchMedia('(min-width:1001px)'), filters = form.querySelector('.filters');
    if (wide.matches) filters.open = true;
    form.addEventListener('change', function (e) { if (e.target.name === 'sort' || (wide.matches && e.target.closest('.filters'))) form.submit(); });
    form.addEventListener('click', function (e) {
      var more = e.target.closest('#load-more');
      if (!more || !window.fetch) return;
      e.preventDefault(); more.setAttribute('aria-busy', 'true');
      fetch(more.href).then(function (r) { if (!r.ok) throw 0; return r.text(); }).then(function (html) {
        var next = new DOMParser().parseFromString(html, 'text/html').getElementById('results'), now = document.getElementById('results');
        var count = now.querySelectorAll('.pd').length;
        now.replaceWith(next); paint(next);
        var first = next.querySelectorAll('.pd')[count]; if (first) first.querySelector('h4').parentNode.focus({ preventScroll: true });
        history.replaceState(null, '', more.href);
      }).catch(function () { location.href = more.href; });
    });
  }

  /* product page: choices, quantity and estimate */
  var box = document.querySelector('[data-product]');
  if (box) {
    var qty = 1, price = box.getAttribute('data-price'), out = box.querySelector('[data-qty]'), est = box.querySelector('[data-estimate]');
    box.addEventListener('click', function (e) {
      var step = e.target.closest('[data-step]'), pill = e.target.closest('[data-group] .pill');
      if (step) { qty = Math.min(10000, Math.max(1, qty + Number(step.getAttribute('data-step')))); out.textContent = qty; if (est) est.textContent = (qty * Number(price)).toLocaleString('en-US', { maximumFractionDigits: 2 }); }
      if (pill) pill.parentNode.querySelectorAll('.pill').forEach(function (p) { var on = p === pill; p.classList.toggle('on', on); p.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      if (e.target.closest('[data-product-add]') && api().add) {
        var pick = function (name) { var p = box.querySelector('[data-group="' + name + '"] .pill.on'); return p ? p.textContent : ''; };
        api().add(box.getAttribute('data-product'), qty, { size: pick('size'), option: pick('option') }, e.target.closest('button'));
      }
    });
  }

  /* wishlist page: drawn from the slugs saved in this browser */
  function wishlist() {
    var grid = document.getElementById('wl-grid'), empty = document.getElementById('wl-empty'), all = document.querySelector('[data-add-wishlist]'), count = document.getElementById('n');
    var ids = saved().slice(0, 50);
    var show = function (items) {
      grid.textContent = '';
      items.forEach(function (p) {
        var el = function (tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; };
        var card = el('div', 'pd'), tile = el('div', 'tile'), link = el('a', 'cl'), img = el('img'), name = el('a'), pf = el('div', 'pf');
        tile.style.aspectRatio = '1/1'; link.href = name.href = '/product/' + encodeURIComponent(p.slug); img.src = p.image; img.alt = p.name;
        link.appendChild(img); tile.appendChild(link);
        var fav = el('button', 'ca fav ghost', '♥'); fav.type = 'button'; fav.setAttribute('data-wish', p.slug); fav.setAttribute('aria-pressed', 'true'); fav.setAttribute('aria-label', 'Remove from wishlist: ' + p.name);
        var add = el('button', 'ca cart', '+'); add.type = 'button'; add.setAttribute('data-quick-add', p.slug); add.setAttribute('aria-label', 'Add to cart: ' + p.name);
        tile.appendChild(fav); tile.appendChild(add); name.appendChild(el('h4', '', p.name));
        pf.appendChild(el('p', '', p.price === null ? 'Price on request' : 'From QAR ' + p.price.toLocaleString('en-US') + ' / carton'));
        card.appendChild(tile); card.appendChild(name); card.appendChild(pf); grid.appendChild(card);
      });
      empty.hidden = items.length > 0; all.hidden = !items.length; count.textContent = items.length + ' saved item' + (items.length === 1 ? '' : 's');
    };
    if (!ids.length) return show([]);
    fetch('/api/products?slugs=' + encodeURIComponent(ids.join(','))).then(function (r) { if (!r.ok) throw 0; return r.json(); })
      .then(function (d) { show(d.products); }).catch(function () { count.textContent = 'Could not load your wishlist. Reload to try again.'; });
  }
  if (document.getElementById('wl-grid')) wishlist();
})();
