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
