/* Shared header: mobile menu dialog, and the search row that hides while scrolling down. */
(function () {
  var head = document.querySelector('.hd');
  if (!head) return;

  var button = head.querySelector('.hd-mb');
  var menu = document.getElementById('hd-menu');
  if (button && menu && menu.showModal) {
    var close = function () { if (menu.open) menu.close(); };
    button.addEventListener('click', function () {
      menu.showModal(); // native focus containment, Escape and inert background
      button.setAttribute('aria-expanded', 'true');
    });
    menu.addEventListener('close', function () { button.setAttribute('aria-expanded', 'false'); });
    menu.addEventListener('click', function (e) {
      // a click on the dialog element itself is a click on the backdrop
      if (e.target === menu || e.target.closest('.hd-x, a[href]')) close();
    });
    var desktop = matchMedia('(min-width:1100px)');
    if (desktop.addEventListener) desktop.addEventListener('change', function (e) { if (e.matches) close(); });
    addEventListener('pagehide', close); // never restore an open menu from the back/forward cache
  }

  // desktop dropdowns: mouse over, click or tap the arrow; Escape or leaving closes
  [].forEach.call(head.querySelectorAll('.hd-dd'), function (drop) {
    var toggle = drop.querySelector('button'), hovered = 0;
    var set = function (open) { drop.classList.toggle('open', open); toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); };
    document.documentElement.classList.add('dd-js');
    drop.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') { hovered = Date.now(); set(true); } });
    drop.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') set(false); });
    toggle.addEventListener('click', function () { set(!drop.classList.contains('open') || Date.now() - hovered < 400); });
    drop.addEventListener('keydown', function (e) { if (e.key === 'Escape' && drop.classList.contains('open')) { e.preventDefault(); set(false); toggle.focus(); } });
    drop.addEventListener('focusout', function (e) { if (e.relatedTarget && !drop.contains(e.relatedTarget)) set(false); });
    document.addEventListener('pointerdown', function (e) { if (!drop.contains(e.target)) set(false); });
    addEventListener('pagehide', function () { set(false); });
  });

  var search = head.querySelector('.hd-s');

  // desktop: the search button opens a field in place; pages with their own search field just focus it
  var find = head.querySelector('a.hd-ib[href="/search.html"]');
  var field = search ? search.querySelector('input') : document.querySelector('.sb input[type=search]');
  if (find && field) {
    var shut = function () { head.classList.remove('find'); if (search) find.setAttribute('aria-expanded', 'false'); };
    if (search) find.setAttribute('aria-expanded', 'false');
    find.addEventListener('click', function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; // opening in a new tab still works
      e.preventDefault();
      if (head.classList.contains('find')) return shut();
      if (search) { head.classList.add('find'); find.setAttribute('aria-expanded', 'true'); }
      field.focus();
    });
    if (search) {
      search.addEventListener('keydown', function (e) { if (e.key === 'Escape' && head.classList.contains('find')) { e.preventDefault(); shut(); find.focus(); } });
      document.addEventListener('pointerdown', function (e) { if (!search.contains(e.target) && !find.contains(e.target)) shut(); });
      addEventListener('pagehide', shut);
    }
  }

  if (!search) return;
  var last = scrollY, queued = false;
  function update() {
    var y = scrollY;
    queued = false;
    if (y < 120 || y < last - 8) head.classList.remove('min');
    else if (y > last + 8 && !search.contains(document.activeElement)) head.classList.add('min');
    else return; // keep accumulating small movements
    last = y;
  }
  addEventListener('scroll', function () {
    if (!queued) { queued = true; requestAnimationFrame(update); }
  }, { passive: true });
  head.addEventListener('focusin', function () { head.classList.remove('min'); });
})();
