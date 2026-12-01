(function () {
  var last = null;
  try { last = JSON.parse(sessionStorage.getItem('oslopack-last') || 'null'); } catch (e) {}
  var box = document.getElementById('ty-summary');
  if (!box || !last || typeof last.reference !== 'string') return;
  var el = function (tag, text) { var n = document.createElement(tag); n.textContent = text; return n; };
  if (last.emailed) { var copy = document.querySelector('[data-copy]'); if (copy) copy.textContent = 'A copy is on its way to your email. '; }
  box.appendChild(el('h3', 'Request ' + last.reference));
  var list = el('ul', '');
  (Array.isArray(last.lines) ? last.lines : []).forEach(function (l) { list.appendChild(el('li', l.quantity + ' × ' + l.name)); });
  box.appendChild(list);
  box.hidden = false;
})();
