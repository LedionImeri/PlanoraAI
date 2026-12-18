/* Tasks page: auto-submit filters, refresh after status changes. */
(function () {
  var form = document.getElementById('filterForm');
  if (form) {
    form.querySelectorAll('[data-autosubmit]').forEach(function (el) {
      el.addEventListener('change', function () { form.submit(); });
    });
  }
  // When viewing "open" tasks, completed ones should disappear after a moment.
  Planora.onTaskStatus = function () { setTimeout(function () { window.location.reload(); }, 900); };
})();
