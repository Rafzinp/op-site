/* Phone behaviour shared across pages. Without JavaScript the footer stays fully open. */
(function () {
  var phone = matchMedia('(max-width:640px)');

  /* footer: link columns (a heading and a list) collapse on phones */
  var grid = document.querySelector('.fg,.yk-fg');
  if (grid) {
    var cols = [].filter.call(grid.children, function (c) { return c.querySelector(':scope>h5') && c.querySelector(':scope>ul'); });
    var apply = function () {
      grid.classList.toggle('m-acc', phone.matches);
      cols.forEach(function (col, i) {
        var h = col.querySelector(':scope>h5'), list = col.querySelector(':scope>ul'), btn = h.querySelector('button');
        col.classList.toggle('m-col', phone.matches);
        if (phone.matches && !btn) {
          if (!list.id) list.id = 'm-foot-' + i;
          btn = document.createElement('button');
          btn.type = 'button'; btn.textContent = h.textContent;
          btn.setAttribute('aria-expanded', 'false'); btn.setAttribute('aria-controls', list.id);
          btn.addEventListener('click', function () {
            list.hidden = !list.hidden;
            this.setAttribute('aria-expanded', String(!list.hidden));
          });
          h.textContent = ''; h.appendChild(btn);
          list.hidden = true;
        } else if (!phone.matches && btn) {
          h.textContent = btn.textContent;
          list.hidden = false;
        }
      });
    };
    apply();
    if (phone.addEventListener) phone.addEventListener('change', apply); else phone.addListener(apply);
  }

  /* WhatsApp button: on phones it shows only while scrolling back up, so it does not sit on content */
  var wa = document.querySelector('.wa,.yk-wa');
  if (wa) {
    var last = scrollY, queued = false;
    wa.classList.add('m-away');
    addEventListener('scroll', function () {
      if (queued) return;
      queued = true;
      requestAnimationFrame(function () {
        var y = scrollY;
        if (y < 200) wa.classList.add('m-away');
        else if (Math.abs(y - last) > 6) wa.classList.toggle('m-away', y > last);
        last = y; queued = false;
      });
    }, { passive: true });
  }
})();
