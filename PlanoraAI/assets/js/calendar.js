/* =====================================================================
   Calendar: month / week / day views, event CRUD, conflict detection.
   ===================================================================== */
(function () {
  'use strict';
  var P = window.Planora;
  var boot = JSON.parse(document.getElementById('calBoot').textContent);
  var el = document.getElementById('calendar');
  var HOUR = 48;                       // px per hour in week/day view
  var params = new URLSearchParams(location.search);

  var state = {
    view: params.get('view') || (window.innerWidth < 700 ? 'day' : 'week'),
    date: P.parse(params.get('date') || boot.today),
    events: [], deadlines: [], conflicts: []
  };
  if (['day', 'week', 'month'].indexOf(state.view) < 0) state.view = 'week';

  var DOW = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  var addDays = function (d, n) { var x = new Date(d); x.setDate(x.getDate() + n); return x; };
  var startOfWeek = function (d) { var x = new Date(d.getFullYear(), d.getMonth(), d.getDate()); var wd = (x.getDay() + 6) % 7; return addDays(x, -wd); };
  var sameDay = function (a, b) { return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate(); };
  var minutesOf = function (hm) { var p = hm.split(':'); return +p[0] * 60 + +p[1]; };

  function range() {
    var d = state.date;
    if (state.view === 'day') return [new Date(d.getFullYear(), d.getMonth(), d.getDate()), new Date(d.getFullYear(), d.getMonth(), d.getDate())];
    if (state.view === 'week') { var s = startOfWeek(d); return [s, addDays(s, 6)]; }
    var first = new Date(d.getFullYear(), d.getMonth(), 1);
    var gridStart = startOfWeek(first);
    return [gridStart, addDays(gridStart, 41)];
  }

  function title() {
    var d = state.date, opts;
    if (state.view === 'month') return d.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    if (state.view === 'day') return d.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    var r = range();
    opts = { day: 'numeric', month: 'short' };
    return r[0].toLocaleDateString(undefined, opts) + ' – ' + r[1].toLocaleDateString(undefined, opts) + ', ' + r[1].getFullYear();
  }

  function syncUrl() {
    var q = new URLSearchParams({ view: state.view, date: P.ymd(state.date) });
    history.replaceState(null, '', location.pathname + '?' + q.toString());
  }

  function load() {
    var r = range();
    document.querySelector('[data-cal-title]').textContent = title();
    document.querySelectorAll('[data-cal-view]').forEach(function (b) { b.classList.toggle('active', b.dataset.calView === state.view); });
    syncUrl();
    return P.api('api/events.php?start=' + P.ymd(r[0]) + '&end=' + P.ymd(r[1])).then(function (d) {
      state.events = d.events; state.deadlines = d.deadlines; state.conflicts = d.conflicts.map(Number);
      render();
    }).catch(function (e) { el.innerHTML = '<div class="empty-sm">' + P.esc(e.message) + '</div>'; });
  }

  function render() {
    if (state.view === 'month') renderMonth(); else renderTimeGrid(state.view === 'day' ? 1 : 7);
    renderConflictPanel();
  }

  function eventsOnDay(day) {
    var s = new Date(day.getFullYear(), day.getMonth(), day.getDate()), e = addDays(s, 1);
    return state.events.filter(function (ev) { return P.parse(ev.start_at) < e && P.parse(ev.end_at) > s; });
  }
  function deadlinesOnDay(day) {
    return state.deadlines.filter(function (t) { return sameDay(P.parse(t.due_date), day); });
  }

  /* ---------- month ---------- */
  function renderMonth() {
    var r = range(), month = state.date.getMonth(), today = P.parse(boot.today), html = '<div class="month-grid">';
    DOW.forEach(function (d) { html += '<div class="month-dow">' + d + '</div>'; });
    for (var i = 0; i < 42; i++) {
      var day = addDays(r[0], i);
      var evs = eventsOnDay(day), dls = deadlinesOnDay(day), items = [];
      evs.forEach(function (ev) {
        var conflict = state.conflicts.indexOf(+ev.id) >= 0;
        items.push('<div class="cal-chip' + (conflict ? ' conflict' : '') + '" style="--c:' + P.esc(ev.color) + '" data-event-id="' + ev.id + '" title="' + P.esc(ev.title) + '">' +
          (+ev.all_day ? '' : '<span class="t">' + P.hm(P.parse(ev.start_at)) + '</span>') + P.esc(ev.title) + (conflict ? ' ⚠' : '') + '</div>');
      });
      dls.forEach(function (t) {
        items.push('<div class="cal-chip deadline' + (t.status === 'completed' ? ' done' : '') + '" style="--c:var(--p-' + P.esc(t.priority) + ')" data-task-open="' + t.id + '" title="Deadline: ' + P.esc(t.title) + '">' + P.esc(t.title) + '</div>');
      });
      var more = items.length > 3 ? '<div class="cal-more">+' + (items.length - 3) + ' more</div>' : '';
      html += '<div class="month-cell' + (day.getMonth() !== month ? ' other' : '') + (sameDay(day, today) ? ' today' : '') + '" data-day="' + P.ymd(day) + '">' +
        '<span class="day-num" data-goto-day="' + P.ymd(day) + '">' + day.getDate() + '</span>' + items.slice(0, 3).join('') + more + '</div>';
    }
    el.innerHTML = html + '</div>';
  }

  /* ---------- week / day ---------- */
  function layoutLanes(evs) {
    // Assign side-by-side lanes to overlapping events.
    evs = evs.slice().sort(function (a, b) { return P.parse(a.start_at) - P.parse(b.start_at); });
    var groups = [], cur = [], curEnd = 0;
    evs.forEach(function (ev) {
      var s = P.parse(ev.start_at).getTime(), e = P.parse(ev.end_at).getTime();
      if (cur.length && s >= curEnd) { groups.push(cur); cur = []; curEnd = 0; }
      cur.push(ev); curEnd = Math.max(curEnd, e);
    });
    if (cur.length) groups.push(cur);
    groups.forEach(function (g) {
      var lanes = [];
      g.forEach(function (ev) {
        var s = P.parse(ev.start_at).getTime();
        for (var i = 0; i < lanes.length; i++) { if (lanes[i] <= s) break; }
        lanes[i] = P.parse(ev.end_at).getTime();
        ev._lane = i;
      });
      g.forEach(function (ev) { ev._lanes = lanes.length; });
    });
    return evs;
  }

  function renderTimeGrid(days) {
    var r = range(), today = P.parse(boot.today), cols = '56px repeat(' + days + ', minmax(0, 1fr))';
    var head = '<div class="week-head" style="grid-template-columns:' + cols + '"><div></div>';
    var allDay = '<div class="week-allday" style="grid-template-columns:' + cols + '"><div>all-day</div>';
    var body = '<div class="week-body" style="grid-template-columns:' + cols + '"><div class="time-col">';
    for (var h = 0; h < 24; h++) body += '<div>' + (h === 0 ? '' : P.pad(h) + ':00') + '</div>';
    body += '</div>';
    var ws = minutesOf(boot.workStart), we = minutesOf(boot.workEnd);

    for (var i = 0; i < days; i++) {
      var day = addDays(r[0], i), isToday = sameDay(day, today);
      head += '<div class="' + (isToday ? 'today' : '') + '">' + day.toLocaleDateString(undefined, { weekday: 'short' }) + '<span class="wd-num" data-goto-day="' + P.ymd(day) + '" style="cursor:pointer">' + day.getDate() + '</span></div>';

      var dayStart = new Date(day.getFullYear(), day.getMonth(), day.getDate());
      var evs = eventsOnDay(day), timed = [], adHtml = '';
      evs.forEach(function (ev) { if (+ev.all_day) adHtml += '<div class="cal-chip" style="--c:' + P.esc(ev.color) + '" data-event-id="' + ev.id + '">' + P.esc(ev.title) + '</div>'; else timed.push(ev); });
      deadlinesOnDay(day).forEach(function (t) {
        adHtml += '<div class="cal-chip deadline' + (t.status === 'completed' ? ' done' : '') + '" style="--c:var(--p-' + P.esc(t.priority) + ')" data-task-open="' + t.id + '">' + P.esc(t.title) + ' <span class="t">' + P.hm(P.parse(t.due_date)) + '</span></div>';
      });
      allDay += '<div>' + adHtml + '</div>';

      var col = '<div class="day-col' + (isToday ? ' today' : '') + '" data-day="' + P.ymd(day) + '" style="height:' + (24 * HOUR) + 'px">';
      if (we > ws) col += '<div class="work" style="top:' + (ws / 60 * HOUR) + 'px;height:' + ((we - ws) / 60 * HOUR) + 'px"></div>';
      layoutLanes(timed).forEach(function (ev) {
        var s = P.parse(ev.start_at), e = P.parse(ev.end_at);
        var startMin = Math.max(0, (s - dayStart) / 60000), endMin = Math.min(1440, (e - dayStart) / 60000);
        var top = startMin / 60 * HOUR, height = Math.max(20, (endMin - startMin) / 60 * HOUR - 2);
        var w = 100 / ev._lanes, conflict = state.conflicts.indexOf(+ev.id) >= 0;
        col += '<div class="slot-ev' + (conflict ? ' conflict' : '') + '" data-event-id="' + ev.id + '" style="--c:' + P.esc(ev.color) + ';top:' + top + 'px;height:' + height + 'px;left:calc(' + (ev._lane * w) + '% + 3px);width:calc(' + w + '% - 6px);right:auto" title="' + P.esc(ev.title) + '">' +
          '<strong>' + (ev.source === 'ai' ? '✦ ' : '') + P.esc(ev.title) + (conflict ? ' ⚠' : '') + '</strong><span>' + P.hm(s) + ' – ' + P.hm(e) + '</span>' +
          (ev.task_title && height > 50 ? '<span style="display:block">↳ ' + P.esc(ev.task_title) + '</span>' : '') + '</div>';
      });
      if (isToday) {
        var now = new Date(), nm = now.getHours() * 60 + now.getMinutes();
        col += '<div class="now-line" style="top:' + (nm / 60 * HOUR) + 'px"></div>';
      }
      body += col + '</div>';
    }
    el.innerHTML = '<div class="week-wrap">' + head + '</div>' + allDay + '</div>' + body + '</div></div>';
    var wrap = el.querySelector('.week-wrap');
    wrap.scrollTop = Math.max(0, (ws / 60 - 1) * HOUR);
  }

  function renderConflictPanel() {
    var panel = document.getElementById('conflictPanel');
    var list = panel.querySelector('[data-conflict-list]');
    var evs = state.events.filter(function (e) { return state.conflicts.indexOf(+e.id) >= 0; });
    panel.hidden = !evs.length;
    list.innerHTML = evs.map(function (ev) {
      return '<li><button type="button" class="agenda-item" style="width:100%;text-align:left;cursor:pointer" data-event-id="' + ev.id + '"><span class="agenda-bar" style="background:var(--danger)"></span>' +
        '<span class="agenda-title">' + P.esc(ev.title) + '<br><small class="muted">' + P.esc(P.fmtDateTime(ev.start_at)) + ' – ' + P.hm(P.parse(ev.end_at)) + '</small></span></button></li>';
    }).join('');
  }

  /* ---------- navigation ---------- */
  document.addEventListener('click', function (e) {
    var nav = e.target.closest('[data-cal-nav]');
    if (nav) {
      var n = +nav.dataset.calNav, d = state.date;
      if (n === 0) state.date = P.parse(boot.today);
      else if (state.view === 'day') state.date = addDays(d, n);
      else if (state.view === 'week') state.date = addDays(d, 7 * n);
      else state.date = new Date(d.getFullYear(), d.getMonth() + n, 1);
      load(); return;
    }
    var v = e.target.closest('[data-cal-view]');
    if (v) { state.view = v.dataset.calView; load(); return; }
    var g = e.target.closest('[data-goto-day]');
    if (g) { e.stopPropagation(); state.date = P.parse(g.dataset.gotoDay); state.view = 'day'; load(); return; }
    var evEl = e.target.closest('[data-event-id]');
    if (evEl) { e.stopPropagation(); openEvent(+evEl.dataset.eventId); return; }
    if (e.target.closest('[data-task-open]')) return;   // handled by app.js
    var st = e.target.closest('[data-schedule-task]');
    if (st) { scheduleTask(+st.dataset.scheduleTask); return; }
    if (e.target.closest('[data-event-new]')) { newEvent(P.ymd(state.date), '09:00'); return; }

    var cell = e.target.closest('.month-cell');
    if (cell) { newEvent(cell.dataset.day, '09:00'); return; }
    var col = e.target.closest('.day-col');
    if (col && !e.target.closest('.slot-ev')) {
      var rect = col.getBoundingClientRect();
      var mins = Math.floor(((e.clientY - rect.top) / HOUR * 60) / 30) * 30;
      newEvent(col.dataset.day, P.pad(Math.floor(mins / 60)) + ':' + P.pad(mins % 60));
    }
  });

  /* ---------- event modal ---------- */
  var modal = document.getElementById('eventModal');
  var form = document.getElementById('eventForm');
  var f = form.elements;
  var conflictBox = form.querySelector('[data-conflicts]');
  var forceBtn = form.querySelector('[data-event-force]');

  // Task options.
  boot.tasks.forEach(function (t) {
    var o = document.createElement('option');
    o.value = t.id; o.textContent = t.title + (t.due_date ? ' (due ' + t.due_date.slice(0, 10) + ')' : '');
    f.task_id.appendChild(o);
  });

  function setColor(c) {
    f.color.value = c;
    form.querySelectorAll('[data-color]').forEach(function (b) { b.style.borderColor = b.dataset.color === c ? 'var(--text)' : 'transparent'; });
  }
  form.querySelectorAll('[data-color]').forEach(function (b) { b.addEventListener('click', function () { setColor(b.dataset.color); }); });

  function toggleAllDay() {
    form.querySelectorAll('[data-time-field]').forEach(function (x) { x.style.visibility = f.all_day.checked ? 'hidden' : 'visible'; });
  }
  f.all_day.addEventListener('change', toggleAllDay);

  // Keep end after start when the start changes.
  var lastDuration = 60;
  function readDuration() {
    var s = P.parse(f.start_date.value + ' ' + (f.start_time.value || '00:00')), e = P.parse(f.end_date.value + ' ' + (f.end_time.value || '00:00'));
    if (s && e && e > s) lastDuration = (e - s) / 60000;
  }
  f.end_time.addEventListener('change', readDuration);
  f.end_date.addEventListener('change', readDuration);
  function shiftEnd() {
    var s = P.parse(f.start_date.value + ' ' + (f.start_time.value || '00:00'));
    if (!s) return;
    var e = new Date(s.getTime() + lastDuration * 60000);
    f.end_date.value = P.ymd(e); f.end_time.value = P.hm(e);
  }
  f.start_time.addEventListener('change', shiftEnd);
  f.start_date.addEventListener('change', shiftEnd);

  function resetForm() {
    form.reset();
    P.clearErrors(form);
    conflictBox.hidden = true; forceBtn.hidden = true;
    setColor('#6366F1');
  }

  function fill(ev) {
    f.id.value = ev.id || '';
    f.title.value = ev.title || '';
    var s = P.parse(ev.start_at), e = P.parse(ev.end_at);
    f.all_day.checked = !!+ev.all_day;
    if (+ev.all_day) e = addDays(e, -1);    // stored end is exclusive
    f.start_date.value = P.ymd(s); f.start_time.value = P.hm(s);
    f.end_date.value = P.ymd(e); f.end_time.value = P.hm(e);
    f.task_id.value = ev.task_id || '';
    f.location.value = ev.location || '';
    f.description.value = ev.description || '';
    setColor((ev.color || '#6366F1').toUpperCase());
    lastDuration = Math.max(15, (P.parse(ev.end_at) - P.parse(ev.start_at)) / 60000);
    toggleAllDay();
  }

  function newEvent(day, time, extra) {
    resetForm();
    var s = P.parse(day + ' ' + time), mins = (extra && extra.minutes) || 60;
    var e = new Date(s.getTime() + mins * 60000);
    fill(Object.assign({ start_at: P.ymd(s) + ' ' + P.hm(s), end_at: P.ymd(e) + ' ' + P.hm(e), color: '#6366F1' }, extra || {}));
    document.getElementById('eventModalTitle').textContent = 'New event';
    form.querySelector('[data-event-delete]').hidden = true;
    P.openModal('eventModal');
  }

  function openEvent(id) {
    P.api('api/events.php?id=' + id).then(function (d) {
      resetForm();
      fill(d.event);
      document.getElementById('eventModalTitle').textContent = 'Edit event';
      form.querySelector('[data-event-delete]').hidden = false;
      P.openModal('eventModal');
    }).catch(function (e) { P.toast(e.message, 'error'); });
  }

  /** Pre-fill an event for a task: next free-ish slot today at work start or now. */
  function scheduleTask(taskId) {
    var t = boot.tasks.filter(function (x) { return x.id === taskId; })[0];
    if (!t) { P.toast('That task is not open any more.', 'error'); return; }
    var now = new Date(), day = P.ymd(state.view === 'month' ? now : (state.date < now ? now : state.date));
    var time = boot.workStart;
    if (day === P.ymd(now)) {
      var m = Math.ceil((now.getHours() * 60 + now.getMinutes()) / 30) * 30;
      if (m > minutesOf(boot.workStart)) time = P.pad(Math.min(23, Math.floor(m / 60))) + ':' + P.pad(m % 60);
    }
    newEvent(day, time, { title: t.title, task_id: t.id, color: '#8B5CF6', minutes: t.estimated_minutes || 60 });
  }

  function payload(force) {
    var d = P.formData(form);
    var allDay = f.all_day.checked;
    return {
      action: d.id ? 'update' : 'create', id: d.id, title: d.title, description: d.description, location: d.location,
      color: d.color, task_id: d.task_id, all_day: allDay ? 1 : 0, force: force ? 1 : 0,
      start_at: d.start_date + ' ' + (allDay ? '00:00' : (d.start_time || '00:00')),
      end_at: d.end_date + ' ' + (allDay ? '00:00' : (d.end_time || '00:00'))
    };
  }

  function save(force) {
    P.clearErrors(form);
    conflictBox.hidden = true; forceBtn.hidden = true;
    if (!f.title.value.trim()) { P.showErrors(form, { message: 'Title is required.', data: { errors: { title: 1 } } }); return; }
    var btn = form.querySelector('[type=submit]');
    P.busy(btn, true);
    P.api('api/events.php', { body: payload(force) }).then(function () {
      P.closeModal(modal);
      P.toast(f.id.value ? 'Event updated' : 'Event created');
      load();
    }).catch(function (err) {
      if (err.status === 409 && err.data.conflicts) {
        conflictBox.innerHTML = '<strong>⚠ Scheduling conflict.</strong> ' + P.esc(err.message) + '<ul>' + err.data.conflicts.map(function (c) {
          return '<li>' + P.esc(c.title) + ' · ' + P.esc(P.fmtDateTime(c.start_at)) + ' – ' + P.hm(P.parse(c.end_at)) + '</li>';
        }).join('') + '</ul>';
        conflictBox.hidden = false; forceBtn.hidden = false;
      } else {
        P.showErrors(form, err);
      }
    }).then(function () { P.busy(btn, false); });
  }

  form.addEventListener('submit', function (e) { e.preventDefault(); save(false); });
  forceBtn.addEventListener('click', function () { save(true); });
  form.querySelector('[data-event-delete]').addEventListener('click', function () {
    P.confirm('Delete this event?', 'It will be removed from your calendar.').then(function (yes) {
      if (!yes) return;
      P.api('api/events.php', { body: { action: 'delete', id: f.id.value } }).then(function () {
        P.closeModal(modal); P.toast('Event deleted'); load();
      }).catch(function (e) { P.toast(e.message, 'error'); });
    });
  });

  // Task modal changes (deadlines) should refresh the calendar, not reload the page.
  P.onTaskChange = function () { load(); };

  load().then(function () {
    if (params.get('event')) openEvent(+params.get('event'));
    if (params.get('schedule_task')) scheduleTask(+params.get('schedule_task'));
  });
})();
