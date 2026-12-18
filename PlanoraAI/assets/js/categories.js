/* Categories page: create / edit / delete via api/categories.php. */
(function () {
  var P = window.Planora;
  var form = document.getElementById('catForm');

  function open(cat) {
    form.reset(); P.clearErrors(form);
    form.elements.id.value = cat ? cat.id : '';
    form.elements.name.value = cat ? cat.name : '';
    form.elements.color.value = cat ? cat.color : '#6366F1';
    document.getElementById('catModalTitle').textContent = cat ? 'Edit category' : 'New category';
    P.openModal('catModal');
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-cat-new]')) open(null);
    var ed = e.target.closest('[data-cat-edit]');
    if (ed) open(JSON.parse(ed.dataset.catEdit));
    var del = e.target.closest('[data-cat-delete]');
    if (del) {
      P.confirm('Delete “' + del.dataset.name + '”?', 'Tasks in this category are kept and become uncategorised.').then(function (yes) {
        if (!yes) return;
        P.api('api/categories.php', { body: { action: 'delete', id: +del.dataset.catDelete } })
          .then(function () { location.reload(); }).catch(function (er) { P.toast(er.message, 'error'); });
      });
    }
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var d = P.formData(form);
    d.action = d.id ? 'update' : 'create';
    var btn = form.querySelector('.btn-primary');
    P.busy(btn, true);
    P.api('api/categories.php', { body: d }).then(function () { location.reload(); })
      .catch(function (er) { P.showErrors(form, er); P.busy(btn, false); });
  });
})();
