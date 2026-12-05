/* Starts the outside tools switched on in the admin (Tag Manager, Microsoft Clarity, Meta Pixel). The IDs are read from a JSON block in the page. */
(function () {
  var block = document.getElementById('oslo-integrations');
  if (!block) return;
  var c;
  try { c = JSON.parse(block.textContent); } catch (e) { return; }
  function load(src) {
    var s = document.createElement('script');
    s.async = true;
    s.src = src;
    document.head.appendChild(s);
  }
  if (c.gtm) {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
    load('https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(c.gtm));
  }
  if (c.clarity) {
    window.clarity = window.clarity || function () { (window.clarity.q = window.clarity.q || []).push(arguments); };
    load('https://www.clarity.ms/tag/' + encodeURIComponent(c.clarity));
  }
  if (c.pixel) {
    var f = window;
    if (!f.fbq) {
      var n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
      if (!f._fbq) f._fbq = n;
      n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
      load('https://connect.facebook.net/en_US/fbevents.js');
    }
    f.fbq('init', c.pixel);
    f.fbq('track', 'PageView');
  }
})();
