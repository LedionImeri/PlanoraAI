/* Applies the colour theme before first paint (no flash).
   Signed-in pages carry the saved preference in data-theme-pref;
   guest pages (login/register) fall back to localStorage. */
(function () {
  var root = document.documentElement;
  var pref = root.getAttribute('data-theme-pref') || localStorage.getItem('planora-theme') || 'system';
  if (pref === 'system') {
    pref = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  root.setAttribute('data-theme', pref);
})();
