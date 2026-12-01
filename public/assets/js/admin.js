/* Asks before a destructive form is sent. */
document.addEventListener('submit', function (e) {
  var message = e.target.dataset.confirm;
  if (message && !confirm(message)) e.preventDefault();
});
