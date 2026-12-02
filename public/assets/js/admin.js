/* Asks before a destructive form is sent. */
document.addEventListener('submit', function (e) {
  var message = e.target.dataset.confirm;
  if (message && !confirm(message)) e.preventDefault();
});

/* Light and dark theme. */
document.addEventListener('click', function (e) {
  var toggle = e.target.closest('[data-theme-toggle]');
  if (!toggle) return;
  var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', next);
  try { localStorage.setItem('oslo-admin-theme', next); } catch (err) {}
});

/* Menu drawer on small screens. */
(function () {
  var toggle = document.querySelector('[data-nav-toggle]');
  var scrim = document.querySelector('.scrim');
  if (!toggle) return;
  function set(open) {
    document.body.classList.toggle('nav-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (scrim) scrim.hidden = !open;
  }
  toggle.addEventListener('click', function () { set(!document.body.classList.contains('nav-open')); });
  document.addEventListener('click', function (e) { if (e.target.closest('[data-nav-close]')) set(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') set(false); });
})();

/* Live character counts: <small data-count-for="field" data-min="30" data-max="60"> */
document.querySelectorAll('[data-count-for]').forEach(function (el) {
  var input = document.querySelector('[name="' + el.dataset.countFor + '"]');
  if (!input) return;
  var min = +el.dataset.min || 0, max = +el.dataset.max || 1e9;
  function update() {
    var n = input.value.length;
    el.textContent = n + ' characters' + (n && (n < min || n > max) ? ' · aim for ' + min + ' to ' + max : '');
    el.classList.toggle('warn', n > 0 && (n < min || n > max));
  }
  input.addEventListener('input', update);
  update();
});

/* Select all rows in a list. */
document.addEventListener('change', function (e) {
  if (!e.target.matches('[data-select-all]')) return;
  document.querySelectorAll('[data-row-select]').forEach(function (box) { box.checked = e.target.checked; });
});

/* Live search-result preview: <div data-serp data-default-title data-default-description> beside the meta_title and meta_description fields. */
(function () {
  var box = document.querySelector('[data-serp]');
  if (!box) return;
  var title = document.querySelector('[name="meta_title"]'), desc = document.querySelector('[name="meta_description"]');
  var name = document.querySelector('[name="name"]'), shortDesc = document.querySelector('[name="short_description"]');
  function update() {
    var t = (title && title.value) || (name && name.value ? name.value + ' | oslopack' : box.dataset.defaultTitle);
    var d = (desc && desc.value) || (shortDesc && shortDesc.value ? shortDesc.value.slice(0, 160) : box.dataset.defaultDescription);
    box.querySelector('[data-serp-title]').textContent = t || 'Product name | oslopack';
    box.querySelector('[data-serp-description]').textContent = d || 'Add a short description or a search description.';
  }
  [title, desc, name, shortDesc].forEach(function (el) { if (el) el.addEventListener('input', update); });
  update();
})();

/* Select a field's text when it is focused, so an address is easy to copy. */
document.addEventListener('focusin', function (e) {
  if (e.target.matches && e.target.matches('[data-select]')) e.target.select();
});

/* Drag files onto a form with data-dropzone to upload them. */
document.querySelectorAll('[data-dropzone]').forEach(function (zone) {
  var input = zone.querySelector('input[type=file]');
  ['dragenter', 'dragover'].forEach(function (name) {
    zone.addEventListener(name, function (e) { e.preventDefault(); zone.classList.add('over'); });
  });
  ['dragleave', 'drop'].forEach(function (name) {
    zone.addEventListener(name, function (e) { e.preventDefault(); zone.classList.remove('over'); });
  });
  zone.addEventListener('drop', function (e) {
    if (!input || !e.dataTransfer || !e.dataTransfer.files.length) return;
    input.files = e.dataTransfer.files;
    zone.submit();
  });
});

/* Menu editor: add, remove, move and drag rows. Rows with both boxes empty are ignored on save. */
(function () {
  var list = document.querySelector('[data-menu-rows]');
  if (!list) return;
  function blank(row) { row.querySelectorAll('input[type=text]').forEach(function (i) { i.value = ''; }); }
  document.addEventListener('click', function (e) {
    var row = e.target.closest('.menu-row');
    if (e.target.closest('[data-add-row]')) {
      var tpl = document.querySelector('[data-menu-template]');
      list.appendChild(tpl.content.firstElementChild.cloneNode(true));
      list.lastElementChild.querySelector('input').focus();
    } else if (row && e.target.closest('[data-remove]')) {
      row.remove();
    } else if (row && e.target.closest('[data-move]')) {
      var up = e.target.closest('[data-move]').dataset.move === 'up';
      var other = up ? row.previousElementSibling : row.nextElementSibling;
      if (other) list.insertBefore(row, up ? other : other.nextElementSibling);
      e.target.closest('[data-move]').focus();
    }
  });
  var dragging = null;
  list.addEventListener('dragstart', function (e) {
    dragging = e.target.closest('.menu-row');
    if (dragging) { dragging.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); }
  });
  list.addEventListener('dragend', function () { if (dragging) dragging.classList.remove('dragging'); dragging = null; });
  list.addEventListener('dragover', function (e) {
    if (!dragging) return;
    e.preventDefault();
    var after = Array.prototype.find.call(list.children, function (child) {
      if (child === dragging) return false;
      var box = child.getBoundingClientRect();
      return e.clientY < box.top + box.height / 2;
    });
    list.insertBefore(dragging, after || null);
  });
})();
