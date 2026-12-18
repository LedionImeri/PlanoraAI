/* =====================================================================
   Planora AI – shared front-end code (vanilla JS)
   - api(): fetch wrapper that sends the CSRF token
   - toasts, modals, confirm dialog
   - theme toggle, mobile sidebar, notifications dropdown
   - global task modal (create / edit / delete)
   ===================================================================== */
(function () {
  'use strict';

  var CSRF = document.querySelector('meta[name="csrf-token"]').content;
  var BASE = document.querySelector('meta[name="base-url"]').content;

  var Planora = window.Planora = {};

  Planora.url = function (path) { return BASE + '/' + String(path).replace(/^\//, ''); };

  /** JSON request helper. Rejects with an Error whose .data holds the JSON body. */
  Planora.api = function (path, options) {
    options = options || {};
    var init = {
      method: options.method || (options.body ? 'POST' : 'GET'),
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': CSRF },
      credentials: 'same-origin'
    };
    if (options.body) {
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(options.body);
    }
    return fetch(Planora.url(path), init).then(function (res) {
      return res.json().catch(function () { return { ok: false, error: 'Unexpected server response (' + res.status + ').' }; })
        .then(function (data) {
          if (res.status === 401) { window.location.href = Planora.url('login.php'); }
          if (!res.ok || data.ok === false) {
            var err = new Error(data.error || 'Request failed.');
            err.status = res.status; err.data = data;
            throw err;
          }
          return data;
        });
    }, function () {
      throw new Error('Network error. Check your connection.');
    });
  };

  /** Escape text for safe insertion into HTML. */
  Planora.esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };

  Planora.toast = function (message, type) {
    var box = document.getElementById('toasts');
    var t = document.createElement('div');
    t.className = 'toast' + (type === 'error' ? ' error' : '');
    t.textContent = message;
    box.appendChild(t);
    setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 220); }, type === 'error' ? 5200 : 2800);
  };

  /* ---------- date helpers ---------- */
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  Planora.pad = pad;
  Planora.ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
  Planora.hm = function (d) { return pad(d.getHours()) + ':' + pad(d.getMinutes()); };
  /** "2026-12-17 09:30:00" → Date (local). */
  Planora.parse = function (s) {
    if (!s) return null;
    var m = String(s).match(/(\d{4})-(\d{2})-(\d{2})[ T]?(\d{2})?:?(\d{2})?/);
    return m ? new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0)) : null;
  };
  Planora.toInput = function (s) { return s ? String(s).replace(' ', 'T').slice(0, 16) : ''; };
  Planora.fmtDateTime = function (s) {
    var d = Planora.parse(s); if (!d) return '';
    return d.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' }) + ' · ' + Planora.hm(d);
  };
  Planora.relative = function (s) {
    var d = Planora.parse(s); if (!d) return '';
    var diff = (d - new Date()) / 1000, abs = Math.abs(diff), units = [[86400, 'day'], [3600, 'hour'], [60, 'minute']];
    for (var i = 0; i < units.length; i++) {
      if (abs >= units[i][0]) {
        var n = Math.floor(abs / units[i][0]), l = n + ' ' + units[i][1] + (n > 1 ? 's' : '');
        return diff >= 0 ? 'in ' + l : l + ' ago';
      }
    }
    return 'just now';
  };

  /* ---------- modals ---------- */
  var lastFocus = null;
  Planora.openModal = function (id) {
    var m = document.getElementById(id);
    lastFocus = document.activeElement;
    m.hidden = false;
    document.body.style.overflow = 'hidden';
    var f = m.querySelector('input:not([type=hidden]), textarea, select, button');
    if (f) setTimeout(function () { f.focus(); }, 30);
  };
  Planora.closeModal = function (id) {
    var m = typeof id === 'string' ? document.getElementById(id) : id;
    if (!m) return;
    m.hidden = true;
    if (!document.querySelector('.modal:not([hidden])')) document.body.style.overflow = '';
    if (lastFocus) lastFocus.focus();
  };
  document.addEventListener('click', function (e) {
    var close = e.target.closest('[data-modal-close]');
    if (close) Planora.closeModal(close.closest('.modal'));
    if (e.target.classList && e.target.classList.contains('modal')) Planora.closeModal(e.target);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var open = document.querySelectorAll('.modal:not([hidden])');
      if (open.length) Planora.closeModal(open[open.length - 1]);
      document.querySelectorAll('.dropdown.open').forEach(function (d) { d.classList.remove('open'); });
    }
    if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) {
      var s = document.querySelector('.top-search input');
      if (s && s.offsetParent) { e.preventDefault(); s.focus(); }
    }
  });

  /** Promise-based confirm dialog. */
  Planora.confirm = function (title, text, okLabel) {
    return new Promise(function (resolve) {
      var m = document.getElementById('confirmModal');
      m.querySelector('[data-confirm-title]').textContent = title;
      m.querySelector('[data-confirm-text]').textContent = text || '';
      var ok = m.querySelector('[data-confirm-ok]');
      ok.textContent = okLabel || 'Delete';
      var done = function (v) {
        ok.removeEventListener('click', onOk);
        m.removeEventListener('click', onCancel);
        Planora.closeModal(m);
        resolve(v);
      };
      var onOk = function () { done(true); };
      var onCancel = function (e) { if (e.target.closest('[data-modal-close]') || e.target === m) done(false); };
      ok.addEventListener('click', onOk);
      m.addEventListener('click', onCancel);
      Planora.openModal('confirmModal');
    });
  };

  /** Show server-side validation errors next to inputs. */
  Planora.showErrors = function (form, err) {
    form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    var box = form.querySelector('[data-form-error]');
    var errors = (err.data && err.data.errors) || {};
    Object.keys(errors).forEach(function (k) {
      var el = form.querySelector('[name="' + k + '"]');
      if (el) el.classList.add('is-invalid');
    });
    if (box) { box.textContent = err.message; box.hidden = false; }
    else Planora.toast(err.message, 'error');
  };
  Planora.clearErrors = function (form) {
    form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    var box = form.querySelector('[data-form-error]');
    if (box) { box.hidden = true; box.textContent = ''; }
  };
  Planora.formData = function (form) {
    var out = {};
    new FormData(form).forEach(function (v, k) { out[k] = typeof v === 'string' ? v.trim() : v; });
    form.querySelectorAll('input[type=checkbox][name]').forEach(function (c) { out[c.name] = c.checked ? 1 : 0; });
    return out;
  };
  Planora.busy = function (btn, on) {
    if (!btn) return;
    btn.disabled = !!on;
    btn.classList.toggle('loading', !!on);
  };

  /* ---------- theme ---------- */
  var root = document.documentElement;
  function syncThemeLabel() {
    var l = document.querySelector('[data-theme-label]');
    if (l) l.textContent = root.getAttribute('data-theme') === 'dark' ? 'Light mode' : 'Dark mode';
  }
  syncThemeLabel();
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-theme-toggle]')) return;
    var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    root.setAttribute('data-theme-pref', next);
    syncThemeLabel();
    Planora.api('api/profile.php', { body: { action: 'theme', theme: next } }).catch(function () {});
  });

  /* ---------- sidebar (mobile) ---------- */
  var app = document.getElementById('app');
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-sidebar-open]')) app.classList.add('sidebar-open');
    if (e.target.closest('[data-sidebar-close]')) app.classList.remove('sidebar-open');
  });

  /* ---------- dropdowns ---------- */
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-dropdown-toggle]');
    document.querySelectorAll('.dropdown.open').forEach(function (d) {
      if (!d.contains(e.target)) d.classList.remove('open');
    });
    if (toggle) {
      var dd = toggle.closest('[data-dropdown]');
      dd.classList.toggle('open');
      if (dd.classList.contains('open') && toggle.hasAttribute('data-notif-toggle')) loadNotifications();
    }
  });

  /* ---------- notifications ---------- */
  var NOTIF_ICON = {
    overdue: ['alert', 'tone-danger'], due_soon: ['clock', 'tone-warning'], event_soon: ['calendar', 'tone-info'],
    ai: ['sparkles', 'tone-accent'], system: ['bell', 'tone-accent']
  };
  var ICONS = {
    alert: '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    sparkles: '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/>',
    bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>'
  };
  Planora.icon = function (name, size) {
    size = size || 16;
    return '<svg class="icon" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (ICONS[name] || ICONS.bell) + '</svg>';
  };
  Planora.renderNotification = function (n) {
    var ic = NOTIF_ICON[n.type] || NOTIF_ICON.system;
    return '<a class="notif' + (+n.is_read ? '' : ' unread') + '" href="' + Planora.esc(n.link ? Planora.url(n.link) : '#') + '" data-notif-id="' + n.id + '">' +
      '<span class="notif-icon ' + ic[1] + '">' + Planora.icon(ic[0]) + '</span>' +
      '<span class="notif-body"><strong>' + Planora.esc(n.title) + '</strong><p>' + Planora.esc(n.message) + '</p><small>' + Planora.esc(Planora.relative(n.created_at)) + '</small></span></a>';
  };
  function updateUnread(count) {
    var dot = document.querySelector('[data-unread-dot]');
    if (dot) dot.classList.toggle('hidden', !count);
    document.querySelectorAll('[data-unread-count]').forEach(function (el) {
      el.textContent = count > 99 ? '99+' : count;
      el.hidden = !count;
    });
  }
  Planora.updateUnread = updateUnread;
  function loadNotifications() {
    var list = document.querySelector('[data-notif-list]');
    Planora.api('api/notifications.php?limit=8').then(function (d) {
      list.innerHTML = d.notifications.length ? d.notifications.map(Planora.renderNotification).join('') : '<div class="empty-sm">You are all caught up ✨</div>';
      updateUnread(d.unread);
    }).catch(function (e) { list.innerHTML = '<div class="empty-sm">' + Planora.esc(e.message) + '</div>'; });
  }
  document.addEventListener('click', function (e) {
    var n = e.target.closest('[data-notif-id]');
    if (n) {
      // Mark as read before following the link.
      e.preventDefault();
      var href = n.getAttribute('href');
      Planora.api('api/notifications.php', { body: { action: 'read', id: +n.dataset.notifId } })
        .catch(function () {}).then(function () { if (href && href !== '#') window.location.href = href; else n.classList.remove('unread'); });
    }
    if (e.target.closest('[data-notif-readall]')) {
      Planora.api('api/notifications.php', { body: { action: 'read_all' } }).then(function () {
        document.querySelectorAll('.notif.unread').forEach(function (el) { el.classList.remove('unread'); });
        updateUnread(0);
      });
    }
  });

  /* ---------- global task modal ---------- */
  var taskModal = document.getElementById('taskModal');
  var taskForm = document.getElementById('taskForm');

  /** Open the task modal. task = existing task object, or defaults for a new one. */
  Planora.openTask = function (task) {
    task = task || {};
    taskForm.reset();
    Planora.clearErrors(taskForm);
    var isEdit = !!task.id;
    document.getElementById('taskModalTitle').textContent = isEdit ? 'Edit task' : 'New task';
    var f = taskForm.elements;
    f.id.value = task.id || '';
    f.title.value = task.title || '';
    f.description.value = task.description || '';
    f.priority.value = task.priority || 'medium';
    f.status.value = task.status || 'todo';
    f.category_id.value = task.category_id || '';
    f.estimated_minutes.value = task.estimated_minutes || '';
    f.start_date.value = Planora.toInput(task.start_date);
    f.due_date.value = Planora.toInput(task.due_date);
    taskModal.querySelector('[data-task-delete]').hidden = !isEdit;
    var sch = taskModal.querySelector('[data-task-schedule]');
    sch.hidden = !isEdit;
    if (isEdit) sch.href = Planora.url('calendar.php?schedule_task=' + task.id);
    Planora.openModal('taskModal');
  };

  Planora.loadTask = function (id) {
    return Planora.api('api/tasks.php?id=' + encodeURIComponent(id)).then(function (d) { Planora.openTask(d.task); })
      .catch(function (e) { Planora.toast(e.message, 'error'); });
  };

  /** Called after any task change; pages can override for live refresh. */
  Planora.onTaskChange = function () { window.location.reload(); };

  taskForm.addEventListener('submit', function (e) {
    e.preventDefault();
    Planora.clearErrors(taskForm);
    var data = Planora.formData(taskForm);
    if (!data.title) { Planora.showErrors(taskForm, { message: 'Title is required.', data: { errors: { title: 1 } } }); return; }
    var btn = taskForm.querySelector('[type=submit]');
    Planora.busy(btn, true);
    data.action = data.id ? 'update' : 'create';
    Planora.api('api/tasks.php', { body: data }).then(function (d) {
      Planora.closeModal(taskModal);
      Planora.toast(data.id ? 'Task updated' : 'Task created');
      Planora.onTaskChange(d.task, data.action);
    }).catch(function (err) { Planora.showErrors(taskForm, err); })
      .then(function () { Planora.busy(btn, false); });
  });

  taskModal.querySelector('[data-task-delete]').addEventListener('click', function () {
    var id = taskForm.elements.id.value;
    Planora.confirm('Delete this task?', 'This cannot be undone. Linked calendar events will be kept.').then(function (yes) {
      if (!yes) return;
      Planora.api('api/tasks.php', { body: { action: 'delete', id: id } }).then(function () {
        Planora.closeModal(taskModal);
        Planora.toast('Task deleted');
        Planora.onTaskChange(null, 'delete');
      }).catch(function (e) { Planora.toast(e.message, 'error'); });
    });
  });

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-task-new]')) {
      var b = e.target.closest('[data-task-new]');
      Planora.openTask({ due_date: b.dataset.due || '', category_id: b.dataset.category || '' });
    }
    var open = e.target.closest('[data-task-open]');
    if (open) { e.preventDefault(); Planora.loadTask(open.dataset.taskOpen); }
  });

  /** Toggle completion from a checkbox button. */
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-task-check]');
    if (!c) return;
    var done = !c.classList.contains('done');
    c.classList.toggle('done', done);
    var row = c.closest('.task-row');
    if (row) row.classList.toggle('completed', done);
    Planora.api('api/tasks.php', { body: { action: 'status', id: c.dataset.taskCheck, status: done ? 'completed' : 'todo' } })
      .then(function () { Planora.toast(done ? 'Task completed 🎉' : 'Task reopened'); if (Planora.onTaskStatus) Planora.onTaskStatus(); })
      .catch(function (err) { c.classList.toggle('done', !done); if (row) row.classList.toggle('completed', !done); Planora.toast(err.message, 'error'); });
  });

  // Auto-hide flash messages.
  document.querySelectorAll('[data-autohide]').forEach(function (el) {
    setTimeout(function () { el.style.transition = 'opacity .3s'; el.style.opacity = '0'; setTimeout(function () { el.remove(); }, 320); }, 5000);
  });

  // Deep link: ?open=<taskId> opens the task modal.
  var params = new URLSearchParams(window.location.search);
  if (params.get('open')) Planora.loadTask(params.get('open'));
})();
