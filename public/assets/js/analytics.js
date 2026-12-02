/* Starts Google Analytics. The measurement ID is set in the admin and passed in data-id. */
(function () {
  var tag = document.currentScript;
  var id = tag && tag.getAttribute('data-id');
  if (!id) return;
  window.dataLayer = window.dataLayer || [];
  function gtag() { window.dataLayer.push(arguments); }
  window.gtag = gtag;
  gtag('js', new Date());
  gtag('config', id);
})();
