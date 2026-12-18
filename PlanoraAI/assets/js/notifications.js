/* Notifications page. */
(function () {
  var P = window.Planora;
  var data = document.getElementById('notifData');
  var box = document.getElementById('notifPage');
  if (data && box) box.innerHTML = JSON.parse(data.textContent).map(P.renderNotification).join('');

  document.addEventListener('click', function (e) {
    if (e.target.closest('.content [data-notif-readall]')) setTimeout(function () { location.reload(); }, 300);
    if (e.target.closest('[data-notif-clear]')) {
      P.api('api/notifications.php', { body: { action: 'clear_read' } }).then(function () { location.reload(); })
        .catch(function (er) { P.toast(er.message, 'error'); });
    }
  });
})();
