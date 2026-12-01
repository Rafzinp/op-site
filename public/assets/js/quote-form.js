/* Quote page: shows the saved request list and sends the form. The list is cleared only after the server stores it. */
(function () {
  var form = document.getElementById('quote-form');
  if (!form) return;
  var panel = form.querySelector('[data-lines]'), error = form.querySelector('[data-form-error]'), button = form.querySelector('[type=submit]');
  var lines = [], removed = [], loaded = false, busy = false;
  var meta = function (n) { var m = document.querySelector('meta[name="' + n + '"]'); return m ? m.content : ''; };
  button.disabled = false;   // without this script the button stays off, so nothing is posted as a plain page form
  var el = function (tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
  var say = function (text) { error.textContent = text; error.hidden = !text; if (text) error.scrollIntoView({ block: 'nearest' }); };

  function draw() {
    panel.textContent = '';
    if (removed.length) panel.appendChild(el('p', 'form-error', 'No longer available and removed: ' + removed.join(', ')));
    if (!lines.length) {
      var p = el('p', 'mu', 'Your list is empty. '), a = el('a', '', 'Add products');
      a.href = '/products.html'; a.style.textDecoration = 'underline'; p.appendChild(a); p.appendChild(document.createTextNode(', or describe what you need in the note.'));
      panel.appendChild(p); return;
    }
    lines.forEach(function (l) {
      var row = el('div', 'ri'), tile = el('div', 'tile'), img = el('img'), body = el('div');
      img.src = l.image; img.alt = ''; tile.appendChild(img);
      body.appendChild(el('h4', '', l.name));
      body.appendChild(el('p', '', [l.quantity + (l.quantity === 1 ? ' carton' : ' cartons'), l.size, l.option].filter(Boolean).join(' · ')));
      var drop = el('button', 'ri-x', 'Remove'); drop.type = 'button'; drop.setAttribute('aria-label', 'Remove ' + l.name);
      drop.addEventListener('click', function () { window.opRequest.drop([l.slug]); refresh(); });
      row.appendChild(tile); row.appendChild(body); row.appendChild(drop); panel.appendChild(row);
    });
    panel.appendChild(el('p', 'mu', 'Prices and delivery are confirmed by our team.'));
  }
  function refresh() {
    return window.opRequest.lines().then(function (r) {
      lines = r.lines; removed = removed.concat(r.removed.filter(function (n) { return removed.indexOf(n) < 0; })); loaded = true; draw();
    }, function () { loaded = false; panel.textContent = ''; panel.appendChild(el('p', 'form-error', 'We could not load your list. Reload the page to try again; nothing has been lost.')); });
  }
  form.elements.artwork.addEventListener('change', function () { var f = this.files[0]; form.querySelector('[data-file-name]').textContent = f ? ' ' + f.name : ''; });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (busy) return;
    if (!form.checkValidity()) { form.reportValidity(); return; }
    if (!loaded) return say('Your list has not loaded yet. Reload the page and try again.');
    var file = form.elements.artwork.files[0];
    if (file && file.size > 20 * 1024 * 1024) return say('That file is too large. The limit is 20 MB.');
    var data = new FormData(form);
    var chosen = JSON.stringify(lines.map(function (l) { return { slug: l.slug, quantity: l.quantity, size: l.size, option: l.option }; }));
    var signature = JSON.stringify([chosen, ['name', 'company', 'email', 'phone', 'area', 'needed_by', 'note'].map(function (n) { return form.elements[n].value; }),
      file ? [file.name, file.size, file.lastModified] : null]);
    data.append('submission_key', window.opRequest.keyFor(signature));
    data.append('started_at', meta('form-stamp'));
    data.append('items', chosen);
    busy = true; button.disabled = true; say('');
    var label = button.textContent; button.textContent = 'Sending…';
    window.opRules.send(window.fetch.bind(window), '/', 'api/quote', { method: 'POST', body: data, headers: { Accept: 'application/json' } },
      meta('csrf-token'), function (t) { document.querySelector('meta[name="csrf-token"]').content = t; })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, data: d }; }); })
      .then(function (res) {
        if (res.status === 201) {
          try { sessionStorage.setItem('oslopack-last', JSON.stringify({ reference: res.data.reference, emailed: true, lines: lines })); } catch (x) {}
          window.opRequest.clear(); location.href = '/thank-you.html'; return 'sent';
        }
        if (res.data.removed) {
          window.opRequest.drop(res.data.removed.map(function (x) { return x.slug; }));
          removed = res.data.removed.map(function (x) { return x.name; }); refresh();
        }
        say(Object.keys(res.data.errors || {}).map(function (k) { return res.data.errors[k]; }).join(' ') || 'We could not send your request. Please try again.');
      })
      .catch(function () { say('We could not reach the server. Your details are still here; check your connection and try again.'); })
      .then(function (done) { if (done !== 'sent') { busy = false; button.disabled = false; button.textContent = label; } });
  });
  // request-drawer.js is deferred before this file, so its functions exist
  refresh();
})();
