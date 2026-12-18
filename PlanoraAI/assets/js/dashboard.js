/* Dashboard: refresh after completing a task so statistics stay accurate. */
(function () {
  Planora.onTaskStatus = function () { setTimeout(function () { window.location.reload(); }, 700); };
})();
