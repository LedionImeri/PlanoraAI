/* =====================================================================
   AI Assistant page: chat, AI planner and insights (all via api/ai.php).
   ===================================================================== */
(function () {
  'use strict';
  var P = window.Planora;
  var params = new URLSearchParams(location.search);

  /* ---------- tabs ---------- */
  function showTab(name) {
    document.querySelectorAll('[data-tab]').forEach(function (t) { t.classList.toggle('active', t.dataset.tab === name); });
    document.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== name; });
    var q = new URLSearchParams(location.search); q.set('tab', name); q.delete('run');
    history.replaceState(null, '', location.pathname + '?' + q.toString());
    if (name === 'planner' && !plannerLoaded) loadHistory();
  }
  document.querySelectorAll('[data-tab]').forEach(function (t) { t.addEventListener('click', function () { showTab(t.dataset.tab); }); });

  /* ---------- safe Markdown (escape first, then format) ---------- */
  function md(src) {
    var text = P.esc(src).replace(/\r\n/g, '\n');
    var blocks = [];
    text = text.replace(/```[a-z]*\n?([\s\S]*?)```/g, function (_, code) { blocks.push('<pre class="msg-pre"><code>' + code + '</code></pre>'); return '\u0000' + (blocks.length - 1) + '\u0000'; });
    var inline = function (s) {
      return s.replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
    };
    var out = [], list = null;
    var flush = function () { if (list) { out.push('<' + list.tag + '>' + list.items.join('') + '</' + list.tag + '>'); list = null; } };
    text.split('\n').forEach(function (line) {
      var m;
      if (/^\u0000\d+\u0000$/.test(line.trim())) { flush(); out.push(line.trim()); return; }
      if ((m = line.match(/^\s*[-*•]\s+(.*)/))) { if (!list || list.tag !== 'ul') { flush(); list = { tag: 'ul', items: [] }; } list.items.push('<li>' + inline(m[1]) + '</li>'); return; }
      if ((m = line.match(/^\s*\d+[.)]\s+(.*)/))) { if (!list || list.tag !== 'ol') { flush(); list = { tag: 'ol', items: [] }; } list.items.push('<li>' + inline(m[1]) + '</li>'); return; }
      flush();
      if ((m = line.match(/^#{1,6}\s+(.*)/))) { out.push('<h4>' + inline(m[1]) + '</h4>'); return; }
      if (line.trim() === '') { out.push(''); return; }
      out.push('<p>' + inline(line) + '</p>');
    });
    flush();
    return out.join('').replace(/\u0000(\d+)\u0000/g, function (_, i) { return blocks[+i]; });
  }

  /* =================== CHAT =================== */
  var convItems = document.querySelector('[data-conv-items]');
  var messagesEl = document.querySelector('[data-messages]');
  var welcome = document.querySelector('[data-welcome]');
  var chatForm = document.querySelector('[data-chat-form]');
  var input = chatForm.elements.message;
  var currentConv = null, sending = false;

  function loadConversations() {
    return P.api('api/ai.php?action=conversations').then(function (d) {
      if (!d.conversations.length) { convItems.innerHTML = '<div class="empty-sm">No conversations yet.</div>'; return; }
      convItems.innerHTML = d.conversations.map(function (c) {
        return '<div class="conv' + (c.id == currentConv ? ' active' : '') + '" data-conv="' + c.id + '" title="' + P.esc(c.title) + '">' +
          '<span>' + P.esc(c.title) + '</span>' +
          '<button class="icon-btn" data-conv-rename="' + c.id + '" aria-label="Rename">✎</button>' +
          '<button class="icon-btn" data-conv-delete="' + c.id + '" aria-label="Delete">×</button></div>';
      }).join('');
    }).catch(function (e) { convItems.innerHTML = '<div class="empty-sm">' + P.esc(e.message) + '</div>'; });
  }

  function msgHtml(m) {
    var isUser = m.role === 'user';
    return '<div class="msg ' + m.role + '"><div class="msg-avatar">' + (isUser ? 'You' : '✦') + '</div><div>' +
      '<div class="msg-bubble">' + (isUser ? '<p>' + P.esc(m.content).replace(/\n/g, '<br>') + '</p>' : md(m.content)) + '</div>' +
      (!isUser && m.model ? '<div class="msg-meta">' + P.esc(m.model) + '</div>' : '') + '</div></div>';
  }

  function openConversation(id) {
    currentConv = id;
    document.querySelectorAll('[data-conv]').forEach(function (c) { c.classList.toggle('active', c.dataset.conv == id); });
    messagesEl.innerHTML = '<div class="empty-sm">Loading…</div>';
    P.api('api/ai.php?action=messages&id=' + id).then(function (d) {
      messagesEl.innerHTML = d.messages.map(msgHtml).join('');
      messagesEl.scrollTop = messagesEl.scrollHeight;
    }).catch(function (e) { messagesEl.innerHTML = '<div class="empty-sm">' + P.esc(e.message) + '</div>'; });
  }

  function newConversation() {
    currentConv = null;
    document.querySelectorAll('[data-conv]').forEach(function (c) { c.classList.remove('active'); });
    messagesEl.innerHTML = '';
    messagesEl.appendChild(welcome);
    input.focus();
  }

  function send(text) {
    text = (text || '').trim();
    if (!text || sending) return;
    sending = true;
    if (welcome.parentNode) welcome.remove();
    messagesEl.insertAdjacentHTML('beforeend', msgHtml({ role: 'user', content: text }));
    messagesEl.insertAdjacentHTML('beforeend', '<div class="msg assistant" data-typing><div class="msg-avatar">✦</div><div class="msg-bubble"><span class="typing"><i></i><i></i><i></i></span></div></div>');
    messagesEl.scrollTop = messagesEl.scrollHeight;
    input.value = ''; autosize();
    var btn = chatForm.querySelector('button');
    P.busy(btn, true);
    P.api('api/ai.php', { body: { action: 'chat', message: text, conversation_id: currentConv } }).then(function (d) {
      messagesEl.querySelector('[data-typing]').remove();
      messagesEl.insertAdjacentHTML('beforeend', msgHtml(d.message));
      var isNew = !currentConv;
      currentConv = d.conversation_id;
      if (isNew) loadConversations();
    }).catch(function (e) {
      var t = messagesEl.querySelector('[data-typing]');
      if (t) t.remove();
      messagesEl.insertAdjacentHTML('beforeend', '<div class="alert alert-error" style="align-self:center">' + P.esc(e.message) + '</div>');
      input.value = text; autosize();
    }).then(function () {
      sending = false; P.busy(btn, false);
      messagesEl.scrollTop = messagesEl.scrollHeight;
      input.focus();
    });
  }

  function autosize() { input.style.height = 'auto'; input.style.height = Math.min(160, input.scrollHeight) + 'px'; }
  input.addEventListener('input', autosize);
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(input.value); } });
  chatForm.addEventListener('submit', function (e) { e.preventDefault(); send(input.value); });

  document.addEventListener('click', function (e) {
    var s = e.target.closest('[data-suggest]');
    if (s && !input.disabled) { send(s.textContent); return; }
    if (e.target.closest('[data-conv-new]')) { newConversation(); return; }
    var del = e.target.closest('[data-conv-delete]');
    if (del) {
      e.stopPropagation();
      P.confirm('Delete conversation?', 'All messages in it will be removed.').then(function (yes) {
        if (!yes) return;
        P.api('api/ai.php', { body: { action: 'delete_conversation', id: +del.dataset.convDelete } }).then(function () {
          if (currentConv == del.dataset.convDelete) newConversation();
          loadConversations();
        }).catch(function (er) { P.toast(er.message, 'error'); });
      });
      return;
    }
    var ren = e.target.closest('[data-conv-rename]');
    if (ren) {
      e.stopPropagation();
      var row = ren.closest('[data-conv]');
      var name = window.prompt('Rename conversation', row.getAttribute('title'));
      if (name && name.trim()) {
        P.api('api/ai.php', { body: { action: 'rename_conversation', id: +ren.dataset.convRename, title: name.trim() } })
          .then(loadConversations).catch(function (er) { P.toast(er.message, 'error'); });
      }
      return;
    }
    var c = e.target.closest('[data-conv]');
    if (c) openConversation(+c.dataset.conv);
  });

  /* =================== PLANNER =================== */
  var planForm = document.querySelector('[data-plan-form]');
  var planView = document.querySelector('[data-plan-view]');
  var historyEl = document.querySelector('[data-plan-history]');
  var plannerLoaded = false, currentPlan = null;

  planForm.querySelectorAll('[data-plan-type]').forEach(function (b) {
    b.addEventListener('click', function () {
      planForm.querySelectorAll('[data-plan-type]').forEach(function (x) { x.classList.toggle('active', x === b); });
      planForm.elements.type.value = b.dataset.planType;
      planForm.querySelector('[data-plan-date-label]').textContent = b.dataset.planType === 'weekly' ? 'Week starting' : 'Day';
    });
  });

  function loadHistory() {
    plannerLoaded = true;
    return P.api('api/ai.php?action=schedules').then(function (d) {
      if (!d.schedules.length) { historyEl.innerHTML = '<div class="empty-sm">No plans yet.</div>'; return; }
      historyEl.innerHTML = d.schedules.map(function (s) {
        var range = s.type === 'weekly' ? s.start_date + ' → ' + s.end_date : s.start_date;
        return '<div class="history-item' + (currentPlan == s.id ? ' active' : '') + '" data-plan-id="' + s.id + '">' +
          '<span class="stat-icon ' + (s.type === 'weekly' ? 'tone-info' : 'tone-accent') + '" style="width:28px;height:28px">' + (s.type === 'weekly' ? 'W' : 'D') + '</span>' +
          '<div class="h-main"><strong>' + P.esc(s.title) + '</strong><small>' + P.esc(range) + ' · ' + s.item_count + ' blocks</small></div>' +
          (s.status === 'applied' ? '<span class="badge badge-success">In calendar</span>' : '<span class="badge">Draft</span>') + '</div>';
      }).join('');
    }).catch(function (e) { historyEl.innerHTML = '<div class="empty-sm">' + P.esc(e.message) + '</div>'; });
  }

  function dur(a, b) {
    var m = Math.round((P.parse(b) - P.parse(a)) / 60000);
    return m >= 60 ? Math.floor(m / 60) + 'h' + (m % 60 ? ' ' + (m % 60) + 'm' : '') : m + 'm';
  }

  function renderPlan(s) {
    currentPlan = s.id;
    document.querySelectorAll('[data-plan-id]').forEach(function (x) { x.classList.toggle('active', x.dataset.planId == s.id); });
    var items = '', lastDay = '';
    s.items.forEach(function (it) {
      var day = it.start_at.slice(0, 10);
      if (s.type === 'weekly' && day !== lastDay) {
        items += '<li class="plan-day">' + P.esc(P.parse(day).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' })) + '</li>';
        lastDay = day;
      }
      var isTask = !!it.task_id;
      items += '<li class="plan-item' + (isTask ? '' : ' break') + '"><div class="plan-time">' + P.hm(P.parse(it.start_at)) + ' – ' + P.hm(P.parse(it.end_at)) + '<small>' + dur(it.start_at, it.end_at) + '</small></div>' +
        '<div><div class="plan-title">' + P.esc(it.title) +
        (isTask && it.task_priority ? ' <span class="badge badge-dot prio-' + P.esc(it.task_priority) + '">' + P.esc(it.task_priority) + '</span>' : '') +
        (isTask ? ' <a href="#" class="small" data-task-open="' + it.task_id + '">open task</a>' : '') + '</div>' +
        (it.notes ? '<div class="plan-notes">' + P.esc(it.notes) + '</div>' : '') + '</div></li>';
    });
    var tips = (s.tips || '').split('\n').filter(Boolean);
    planView.innerHTML =
      '<div class="card-head" style="flex-wrap:wrap"><div><h2 style="font-size:16px">' + P.esc(s.title) + '</h2>' +
      '<div class="muted small">' + (s.type === 'weekly' ? 'Weekly plan · ' + P.esc(s.start_date) + ' → ' + P.esc(s.end_date) : 'Daily schedule · ' + P.esc(s.start_date)) + ' · generated by ' + P.esc(s.model || 'Grok') + '</div></div>' +
      '<span class="spacer"></span>' +
      (s.status === 'applied'
        ? '<a class="btn btn-secondary btn-sm" href="' + P.url('calendar.php?view=' + (s.type === 'weekly' ? 'week' : 'day') + '&date=' + s.start_date) + '">View in calendar</a>'
        : '<button class="btn btn-primary btn-sm" data-plan-apply="' + s.id + '">' + 'Add ' + s.items.length + ' blocks to calendar</button>') +
      '<button class="icon-btn icon-btn-sm" data-plan-delete="' + s.id + '" title="Delete plan" aria-label="Delete plan">×</button></div>' +
      '<div class="card-body">' + (s.summary ? '<p>' + P.esc(s.summary) + '</p>' : '') +
      '<ul class="plan-timeline">' + items + '</ul>' +
      (tips.length ? '<h3 class="mt-3" style="margin-bottom:6px">Notes from Grok</h3><ul class="tips">' + tips.map(function (t) { return '<li>' + P.esc(t) + '</li>'; }).join('') + '</ul>' : '') +
      '</div>';
  }

  function loadPlan(id) {
    P.api('api/ai.php?action=schedule&id=' + id).then(function (d) { renderPlan(d.schedule); }).catch(function (e) { P.toast(e.message, 'error'); });
  }

  planForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = planForm.querySelector('.btn-ai');
    var data = P.formData(planForm);
    P.busy(btn, true);
    planView.innerHTML = '<div class="card-body"><div class="ai-loading"><span class="spinner"></span> Grok is planning your ' + (data.type === 'weekly' ? 'week' : 'day') + '… this can take up to a minute.</div>' +
      '<div class="skeleton" style="width:60%"></div><div class="skeleton"></div><div class="skeleton" style="width:80%"></div><div class="skeleton" style="width:70%"></div></div>';
    P.api('api/ai.php', { body: { action: 'generate_schedule', type: data.type, date: data.date, notes: data.notes } }).then(function (d) {
      renderPlan(d.schedule);
      loadHistory();
      P.toast('Plan ready. Review it, then add it to your calendar.');
    }).catch(function (err) {
      planView.innerHTML = '<div class="card-body"><div class="alert alert-error" style="margin:0">' + P.esc(err.message) + '</div></div>';
    }).then(function () { P.busy(btn, false); });
  });

  document.addEventListener('click', function (e) {
    var h = e.target.closest('[data-plan-id]');
    if (h) { loadPlan(+h.dataset.planId); return; }
    var a = e.target.closest('[data-plan-apply]');
    if (a) {
      P.busy(a, true);
      P.api('api/ai.php', { body: { action: 'apply_schedule', id: +a.dataset.planApply } }).then(function (d) {
        P.toast(d.created + ' blocks added to your calendar');
        renderPlan(d.schedule); loadHistory();
      }).catch(function (er) { P.toast(er.message, 'error'); P.busy(a, false); });
      return;
    }
    var del = e.target.closest('[data-plan-delete]');
    if (del) {
      P.confirm('Delete this plan?', 'Events already added to the calendar are kept.').then(function (yes) {
        if (!yes) return;
        P.api('api/ai.php', { body: { action: 'delete_schedule', id: +del.dataset.planDelete } }).then(function () {
          currentPlan = null;
          planView.innerHTML = '<div class="empty"><h3>Plan deleted</h3><p>Generate a new plan or pick a saved one.</p></div>';
          loadHistory();
        }).catch(function (er) { P.toast(er.message, 'error'); });
      });
    }
  });

  /* =================== INSIGHTS =================== */
  var resultEl = document.querySelector('[data-insight-result]');
  var PRIOS = ['low', 'medium', 'high', 'urgent'];
  var prioBadge = function (p) { return PRIOS.indexOf(p) >= 0 ? '<span class="badge badge-dot prio-' + p + '">' + p + '</span>' : ''; };
  var list = function (arr) { return Array.isArray(arr) ? arr : []; };

  var renderers = {
    priorities: function (d) {
      var rows = list(d.tasks).sort(function (a, b) { return (a.rank || 99) - (b.rank || 99); }).map(function (t, i) {
        var change = t.suggested_priority && t.suggested_priority !== t.current_priority && PRIOS.indexOf(t.suggested_priority) >= 0;
        return '<div class="row"><span class="rank">' + (t.rank || i + 1) + '</span><div style="flex:1;min-width:0"><strong><a href="#" data-task-open="' + t.task_id + '">' + P.esc(t.title) + '</a></strong>' +
          '<div class="muted small" style="margin-top:2px">' + P.esc(t.reason || '') + '</div></div>' +
          '<div style="display:flex;gap:6px;align-items:center;flex-shrink:0">' + prioBadge(t.current_priority) +
          (change ? ' → ' + prioBadge(t.suggested_priority) + ' <button class="btn btn-secondary btn-sm" data-apply-prio="' + t.task_id + '" data-prio="' + t.suggested_priority + '">Apply</button>' : '') + '</div></div>';
      }).join('');
      return '<p>' + P.esc(d.summary || '') + '</p>' + (rows || '<p class="muted">No open tasks to analyse.</p>');
    },
    time: function (d) {
      var head = '<div class="grid-3" style="margin-bottom:12px">' +
        '<div class="card card-pad"><div class="muted small">Available</div><div class="stat-value" style="font-size:22px">' + (+d.available_hours || 0) + ' h</div></div>' +
        '<div class="card card-pad"><div class="muted small">Required</div><div class="stat-value" style="font-size:22px">' + (+d.required_hours || 0) + ' h</div></div>' +
        '<div class="card card-pad"><div class="muted small">Balance</div><div class="stat-value" style="font-size:22px;color:' + ((+d.available_hours || 0) >= (+d.required_hours || 0) ? 'var(--success)' : 'var(--danger)') + '">' + (Math.round(((+d.available_hours || 0) - (+d.required_hours || 0)) * 10) / 10) + ' h</div></div></div>';
      var rows = list(d.allocations).map(function (a) {
        return '<div class="row"><span class="rank">' + Math.round((+a.recommended_minutes || 0) / 6) / 10 + 'h</span><div style="flex:1;min-width:0"><strong><a href="#" data-task-open="' + a.task_id + '">' + P.esc(a.title) + '</a></strong>' +
          '<div class="muted small">' + P.esc([a.day, a.best_time].filter(Boolean).join(' · ')) + '</div><div class="small" style="margin-top:2px">' + P.esc(a.reason || '') + '</div></div></div>';
      }).join('');
      var split = list(d.category_split).map(function (c) {
        return '<div class="legend-row"><span class="name">' + P.esc(c.category) + '</span><div class="progress"><span style="width:' + Math.min(100, +c.percent || 0) + '%"></span></div><span class="val">' + (+c.percent || 0) + '%</span></div>';
      }).join('');
      return '<p>' + P.esc(d.summary || '') + '</p>' + head + rows + (split ? '<h3 class="mt-3">Category split</h3>' + split : '');
    },
    conflicts: function (d) {
      var detected = list(d.detected).map(function (c) {
        return '<li>“' + P.esc(c.a) + '” overlaps “' + P.esc(c.b) + '” · ' + P.esc(P.fmtDateTime(c.start)) + ' (' + c.overlap_minutes + ' min)</li>';
      }).join('');
      var res = list(d.resolutions).map(function (r) {
        return '<div class="row"><span class="rank" style="color:var(--warning)">!</span><div><strong>' + P.esc(r.conflict) + '</strong><div class="small" style="margin-top:2px">' + P.esc(r.suggestion) + '</div></div></div>';
      }).join('');
      var risks = list(d.risks).map(function (r) {
        var tone = r.severity === 'high' ? 'badge-danger' : (r.severity === 'medium' ? 'prio-high' : '');
        return '<div class="row"><span class="badge ' + tone + '">' + P.esc(r.severity || 'info') + '</span><div><strong>' + P.esc(r.title) + '</strong><div class="small muted">' + P.esc(r.detail) + '</div></div></div>';
      }).join('');
      return '<p>' + P.esc(d.summary || '') + '</p>' +
        '<h3>Detected overlaps (next 14 days)</h3>' + (detected ? '<ul class="tips">' + detected + '</ul>' : '<p class="muted">No overlapping events found. ✅</p>') +
        (res ? '<h3 class="mt-3">How to resolve</h3>' + res : '') + (risks ? '<h3 class="mt-3">Other risks</h3>' + risks : '');
    },
    productivity: function (d) {
      return '<div style="display:flex;gap:20px;align-items:center;margin-bottom:10px"><div class="score">' + (Math.max(0, Math.min(100, +d.score || 0))) + '</div><p style="margin:0">' + P.esc(d.summary || '') + '</p></div>' +
        (list(d.strengths).length ? '<h3 class="mt-2">Strengths</h3><ul class="tips">' + list(d.strengths).map(function (s) { return '<li>' + P.esc(s) + '</li>'; }).join('') + '</ul>' : '') +
        (list(d.improvements).length ? '<h3 class="mt-3">Improvements for this week</h3>' + list(d.improvements).map(function (i, n) {
          return '<div class="row"><span class="rank">' + (n + 1) + '</span><div><strong>' + P.esc(i.title) + '</strong><div class="small" style="margin-top:2px">' + P.esc(i.detail) + '</div></div></div>';
        }).join('') : '') +
        (list(d.habits).length ? '<h3 class="mt-3">Habits to try</h3><ul class="tips">' + list(d.habits).map(function (s) { return '<li>' + P.esc(s) + '</li>'; }).join('') + '</ul>' : '');
    }
  };

  function runInsight(type) {
    document.querySelectorAll('[data-insight]').forEach(function (b) { b.classList.toggle('active', b.dataset.insight === type); });
    resultEl.innerHTML = '<div class="ai-loading"><span class="spinner"></span> Grok is analysing your data…</div><div class="skeleton" style="width:70%"></div><div class="skeleton"></div><div class="skeleton" style="width:85%"></div>';
    P.api('api/ai.php', { body: { action: 'insight', type: type } }).then(function (d) {
      var i = d.insight;
      resultEl.innerHTML = renderers[type](i.data || {}) + '<p class="hint mt-2" style="margin-bottom:0">Generated by ' + P.esc(i.model) + ' · ' + P.esc(P.fmtDateTime(i.generated_at)) + '</p>';
    }).catch(function (e) { resultEl.innerHTML = '<div class="alert alert-error" style="margin:0">' + P.esc(e.message) + '</div>'; });
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-insight]');
    if (b && !b.disabled) { runInsight(b.dataset.insight); return; }
    var ap = e.target.closest('[data-apply-prio]');
    if (ap) {
      P.api('api/tasks.php', { body: { action: 'priority', id: +ap.dataset.applyPrio, priority: ap.dataset.prio } }).then(function () {
        ap.outerHTML = '<span class="badge badge-success">Applied</span>';
        P.toast('Priority updated');
      }).catch(function (er) { P.toast(er.message, 'error'); });
    }
    var t = e.target.closest('[data-ai-test]');
    if (t) {
      t.textContent = 'Testing…';
      P.api('api/ai.php', { body: { action: 'test' } }).then(function (d) {
        P.toast('Grok replied: "' + d.reply + '" (' + d.model + ', ' + d.duration_ms + ' ms)');
        t.textContent = 'Test connection';
      }).catch(function (er) { P.toast(er.message, 'error'); t.textContent = 'Test connection'; });
    }
  });

  // Task edits from AI results should not reload the page.
  P.onTaskChange = function () {};

  /* ---------- init ---------- */
  loadConversations();
  var active = document.querySelector('.tab.active');
  if (active && active.dataset.tab === 'planner') loadHistory();
  if (params.get('run') && renderers[params.get('run')] && !document.querySelector('[data-insight]').disabled) runInsight(params.get('run'));
})();
