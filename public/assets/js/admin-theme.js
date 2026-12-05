/* Runs before the page is drawn so a saved dark choice does not flash light. */
try {
  var saved = localStorage.getItem('oslo-admin-theme');
  var dark = saved ? saved === 'dark' : window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
} catch (e) {}
