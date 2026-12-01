/* Chips that show which one was chosen. */
document.querySelectorAll('#f .pill').forEach(function (b) {
  b.addEventListener('click', function () {
    document.querySelectorAll('#f .pill').forEach(function (x) { x.classList.remove('on'); });
    b.classList.add('on');
  });
});
