/* Profile page: confirm before deleting the account. */
(function () {
  var form = document.querySelector('[data-delete-account]');
  if (!form) return;
  var confirmed = false;
  form.addEventListener('submit', function (e) {
    if (confirmed) return;
    e.preventDefault();
    window.Planora.confirm('Delete your account?', 'All your data will be permanently removed.', 'Delete account').then(function (yes) {
      if (yes) { confirmed = true; form.submit(); }
    });
  });
})();
