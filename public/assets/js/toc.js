/* Policy pages: mark the chosen entry in the contents list. */
(function () {
  var links = document.querySelectorAll('.toc a');
  links.forEach(function (a) {
    a.addEventListener('click', function () {
      links.forEach(function (x) { x.classList.remove('a'); });
      a.classList.add('a');
    });
  });
})();
