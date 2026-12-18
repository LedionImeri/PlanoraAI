<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$user = Auth::requireLogin();
$uid = (int) $user['id'];

$openTasks = array_map(static fn($t) => [
    'id' => (int) $t['id'], 'title' => $t['title'], 'priority' => $t['priority'],
    'due_date' => $t['due_date'], 'estimated_minutes' => $t['estimated_minutes'] ? (int) $t['estimated_minutes'] : null,
], Task::search($uid, ['status' => 'open', 'sort' => 'priority']));

// Open tasks that have no calendar block yet (for the "To schedule" panel).
$scheduledIds = array_map('intval', array_column(Database::all(
    'SELECT DISTINCT task_id FROM events WHERE user_id = ? AND task_id IS NOT NULL AND end_at >= ?', [$uid, now()]
), 'task_id'));
$unscheduled = array_values(array_filter($openTasks, static fn($t) => !in_array($t['id'], $scheduledIds, true)));

$boot = [
    'tasks'      => $openTasks,
    'workStart'  => substr($user['work_start'], 0, 5),
    'workEnd'    => substr($user['work_end'], 0, 5),
    'today'      => today(),
];

$pageTitle = 'Calendar';
$active = 'calendar';
require APP_ROOT . '/app/views/layout/header.php';
?>
<script type="application/json" id="calBoot"><?= json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<div class="cal-toolbar">
  <div class="cal-title" data-cal-title>Calendar</div>
  <div class="segmented" role="group" aria-label="Navigate">
    <button type="button" data-cal-nav="-1" aria-label="Previous"><?= icon('chevron-left', 16) ?></button>
    <button type="button" data-cal-nav="0">Today</button>
    <button type="button" data-cal-nav="1" aria-label="Next"><?= icon('chevron-right', 16) ?></button>
  </div>
  <span class="spacer"></span>
  <div class="segmented" role="tablist" aria-label="View">
    <button type="button" data-cal-view="day">Day</button>
    <button type="button" data-cal-view="week">Week</button>
    <button type="button" data-cal-view="month">Month</button>
  </div>
  <button class="btn btn-primary" data-event-new><?= icon('plus', 16) ?> New event</button>
</div>

<div class="cal-layout">
  <section class="card cal" id="calendar" aria-live="polite"><div class="empty-sm">Loading calendar…</div></section>

  <aside class="cal-side">
    <section class="card" id="conflictPanel" hidden>
      <div class="card-head"><h2 style="color:var(--danger)">Conflicts in view</h2></div>
      <div class="card-body"><ul class="agenda" data-conflict-list></ul>
        <a class="btn btn-secondary btn-sm btn-block mt-2" href="<?= e(url('assistant.php?tab=insights&run=conflicts')) ?>"><?= icon('sparkles', 14) ?> Ask Grok to resolve</a>
      </div>
    </section>
    <section class="card">
      <div class="card-head"><div><h2>To schedule</h2><span class="sub">Open tasks without a time block</span></div></div>
      <div class="card-body">
        <?php if (!$unscheduled): ?>
          <p class="muted" style="margin:0">Every open task has a time block. 👌</p>
        <?php else: ?>
          <ul class="agenda">
            <?php foreach (array_slice($unscheduled, 0, 10) as $t): ?>
              <li><button type="button" class="agenda-item" style="width:100%;text-align:left;cursor:pointer" data-schedule-task="<?= $t['id'] ?>">
                <span class="agenda-bar" style="background:var(--p-<?= e($t['priority']) ?>)"></span>
                <span class="agenda-title"><?= e($t['title']) ?><br><small class="muted"><?= $t['due_date'] ? 'Due ' . e(fmt_datetime($t['due_date'])) : 'No deadline' ?><?= $t['estimated_minutes'] ? ' · ' . $t['estimated_minutes'] . ' min' : '' ?></small></span>
                <?= icon('plus', 15) ?>
              </button></li>
            <?php endforeach; ?>
          </ul>
          <a class="btn btn-ai btn-sm btn-block mt-2" href="<?= e(url('assistant.php?tab=planner')) ?>"><?= icon('sparkles', 14) ?> Let Grok schedule them</a>
        <?php endif; ?>
      </div>
    </section>
    <section class="card card-pad">
      <h2 style="font-size:14px;margin-bottom:8px">Legend</h2>
      <div class="legend-row"><span class="cal-chip" style="--c:#6366F1;flex:1">Event</span></div>
      <div class="legend-row"><span class="cal-chip" style="--c:#8B5CF6;flex:1">AI-planned block</span></div>
      <div class="legend-row"><span class="cal-chip deadline" style="--c:#EF4444;flex:1">Task deadline</span></div>
      <p class="hint mt-1" style="margin-bottom:0">Working hours: <?= e(substr($user['work_start'], 0, 5)) ?>–<?= e(substr($user['work_end'], 0, 5)) ?> (change in Profile).</p>
    </section>
  </aside>
</div>

<!-- Event modal -->
<div class="modal" id="eventModal" role="dialog" aria-modal="true" aria-labelledby="eventModalTitle" hidden>
  <div class="modal-card">
    <form id="eventForm" novalidate>
      <div class="modal-head">
        <h2 id="eventModalTitle">New event</h2>
        <button type="button" class="icon-btn" data-modal-close aria-label="Close"><?= icon('x') ?></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id">
        <div class="field"><input class="input input-lg" name="title" placeholder="Event title" maxlength="160" required autocomplete="off"></div>
        <label class="checkbox" style="margin-bottom:12px"><input type="checkbox" name="all_day"> All-day event</label>
        <div class="grid-2">
          <label class="field"><span>Start date</span><input class="input" type="date" name="start_date" required></label>
          <label class="field" data-time-field><span>Start time</span><input class="input" type="time" name="start_time" step="300"></label>
          <label class="field"><span>End date</span><input class="input" type="date" name="end_date" required></label>
          <label class="field" data-time-field><span>End time</span><input class="input" type="time" name="end_time" step="300"></label>
        </div>
        <label class="field"><span>Linked task (assign this time to a task)</span>
          <select class="input" name="task_id"><option value="">None</option></select>
        </label>
        <div class="grid-2">
          <label class="field"><span>Location</span><input class="input" name="location" maxlength="160" placeholder="Optional"></label>
          <label class="field"><span>Colour</span>
            <div style="display:flex;gap:6px;align-items:center" data-swatches>
              <?php foreach (['#6366F1', '#8B5CF6', '#0EA5E9', '#10B981', '#F59E0B', '#EF4444', '#EC4899', '#64748B'] as $c): ?>
                <button type="button" class="cat-dot" style="width:22px;height:22px;border-radius:7px;border:2px solid transparent;background:<?= $c ?>" data-color="<?= $c ?>" aria-label="Colour <?= $c ?>"></button>
              <?php endforeach; ?>
              <input type="hidden" name="color" value="#6366F1">
            </div>
          </label>
        </div>
        <label class="field"><span>Notes</span><textarea class="input" name="description" rows="2" maxlength="2000"></textarea></label>
        <div class="conflict-box" data-conflicts hidden></div>
        <div class="form-error" data-form-error hidden></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-danger-ghost" data-event-delete hidden><?= icon('trash', 16) ?> Delete</button>
        <span class="spacer"></span>
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button type="button" class="btn btn-secondary" data-event-force hidden>Save anyway</button>
        <button type="submit" class="btn btn-primary">Save event</button>
      </div>
    </form>
  </div>
</div>
<?php
$pageScripts = ['calendar.js'];
require APP_ROOT . '/app/views/layout/footer.php';
