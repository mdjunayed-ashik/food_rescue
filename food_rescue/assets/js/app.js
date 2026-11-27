/* assets/js/app.js - light / dark mode switch (the choice is remembered in the browser) */
(function () {
  var root = document.documentElement;
  function current() { return root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light'; }
  function apply(theme) {
    root.setAttribute('data-bs-theme', theme);
    try { localStorage.setItem('fr-theme', theme); } catch (e) {}
    if (window.frChartTheme) { window.frChartTheme(true); }   // re-colour the charts
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('#themeToggle') : null;
    if (btn) { apply(current() === 'dark' ? 'light' : 'dark'); }
  });
})();
