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

  var search = head.querySelector('.hd-s');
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
