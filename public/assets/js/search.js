/* Search as you type: matching products listed under every product search field. Without this the forms still open the results page. */
(function (root) {
  var search = {
    // Decides what to ask and what to show: waits for a pause, and ignores replies for text that has since changed.
    feed: function (io) {
      var latest = 0, cancel = null;
      var stop = function () { latest++; if (cancel) cancel(); cancel = null; };
      return {
        stop: stop,
        type: function (value) {
          var q = value.trim(), mine;
          stop();
          if (q.length < 2) return io.show({ state: 'closed' });
          mine = latest;
          cancel = io.wait(function () {
            io.fetch(q).then(function (d) {
              if (mine === latest) io.show({ state: d.total ? 'results' : 'empty', query: q, total: d.total, products: d.products });
            }, function () {
              if (mine === latest) io.show({ state: 'error', query: q });
            });
          });
        }
      };
    },
    // The highlighted row after an arrow key; -1 is the typed text itself.
    step: function (at, count, key) {
      if (!count) return -1;
      return key === 'ArrowDown' ? (at + 2) % (count + 1) - 1 : (at + count + 1) % (count + 1) - 1;
    }
  };
  if (typeof module !== 'undefined') module.exports = search;
  if (!root.document || !root.fetch) return;

  var doc = root.document;
  var el = function (tag, cls, text) { var n = doc.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; };

  function attach(input, number) {
    var host = input.closest('.hd-s>div, .sb, .sx-box');
    if (!host) return;
    var panel = el('div', 'sx'), list = el('div', 'sx-list'), note = el('p', 'sx-note'), said = el('span', 'sx-said'), rows = [], at = -1;
    list.id = 'sx-' + number; list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', 'Matching products');
    said.setAttribute('role', 'status');
    panel.hidden = true; panel.appendChild(list); panel.appendChild(note);
    host.classList.add('sx-host'); host.appendChild(panel); host.appendChild(said);
    input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id); input.setAttribute('aria-expanded', 'false');

    var mark = function (next) {
      if (rows[at]) rows[at].setAttribute('aria-selected', 'false');
      at = next;
      if (!rows[at]) return input.removeAttribute('aria-activedescendant');
      rows[at].setAttribute('aria-selected', 'true');
      input.setAttribute('aria-activedescendant', rows[at].id);
      rows[at].scrollIntoView({ block: 'nearest' });
    };
    var open = function (yes) { panel.hidden = !yes; input.setAttribute('aria-expanded', yes ? 'true' : 'false'); if (!yes) mark(-1); };
    var row = function (href, cls) {
      var a = el('a', cls);
      a.id = list.id + '-' + rows.length; a.href = href; a.tabIndex = -1;
      a.setAttribute('role', 'option'); a.setAttribute('aria-selected', 'false');
      list.appendChild(a); rows.push(a);
      return a;
    };

    var feed = search.feed({
      wait: function (fn) { var timer = setTimeout(fn, 180); return function () { clearTimeout(timer); }; },
      fetch: function (q) { return root.fetch('/api/search?q=' + encodeURIComponent(q)).then(function (r) { if (!r.ok) throw new Error('search ' + r.status); return r.json(); }); },
      show: function (s) {
        mark(-1); list.textContent = ''; rows = [];
        if (s.state === 'closed') { said.textContent = ''; return open(false); }
        (s.products || []).forEach(function (p) {
          var a = row(p.url, 'sx-item'), img = el('img'), text = el('span', 'sx-text');
          img.src = p.image; img.alt = ''; img.width = img.height = 48;
          text.appendChild(el('span', 'sx-name', p.name));
          if (p.sizes.length) text.appendChild(el('span', 'sx-sizes', p.sizes.join(', ')));
          text.appendChild(el('span', 'sx-price', p.price));
          a.appendChild(img); a.appendChild(text);
        });
        if (s.state === 'results') row('/search.html?q=' + encodeURIComponent(s.query), 'sx-all').textContent = s.total === 1 ? 'See the result →' : 'See all ' + s.total + ' results →';
        note.textContent = s.state === 'empty' ? 'No products match “' + s.query + '”.' : s.state === 'error' ? 'Search is not responding. Press Enter to try the results page.' : '';
        note.hidden = !note.textContent;
        said.textContent = note.textContent || s.total + (s.total === 1 ? ' product found' : ' products found');
        open(true);
      }
    });
    var close = function () { feed.stop(); open(false); said.textContent = ''; };

    input.addEventListener('input', function () { feed.type(input.value); });
    input.addEventListener('focus', function () { if (input.value.trim().length > 1) feed.type(input.value); });
    input.addEventListener('keydown', function (e) {
      if (e.isComposing) return;
      if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !panel.hidden) { e.preventDefault(); mark(search.step(at, rows.length, e.key)); }
      else if (e.key === 'Enter' && !panel.hidden && rows[at]) { e.preventDefault(); root.location.href = rows[at].href; }
      else if (e.key === 'Escape' && !panel.hidden) { e.preventDefault(); e.stopPropagation(); close(); }
      else if (e.key === 'Enter') close();
    });
    // pressing inside the list must not take focus from the field, or the list would close before the click lands
    panel.addEventListener('mousedown', function (e) { e.preventDefault(); });
    host.addEventListener('focusout', function (e) { if (!host.contains(e.relatedTarget)) close(); });
    root.addEventListener('pagehide', close); // not left open in the back/forward cache
  }

  [].forEach.call(doc.querySelectorAll('input[type=search][name=q]'), attach);
})(typeof window !== 'undefined' ? window : globalThis);
