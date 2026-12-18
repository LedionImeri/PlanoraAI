/* Login / register helpers: browser timezone + password strength meter. */
(function () {
  var tz = document.querySelector('[data-tz]');
  try {
    var browserTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (tz && browserTz) tz.value = browserTz;
  } catch (e) { /* keep server default */ }

  var pw = document.querySelector('[data-pw-meter]');
  if (pw) {
    var bar = pw.parentNode.querySelector('.pw-meter span');
    pw.addEventListener('input', function () {
      var v = pw.value, s = 0;
      if (v.length >= 8) s++;
      if (v.length >= 12) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v)) s++;
      var colors = ['#EF4444', '#EF4444', '#F59E0B', '#F59E0B', '#10B981', '#10B981'];
      bar.style.width = (s / 5 * 100) + '%';
      bar.style.background = colors[s];
    });
  }
})();
