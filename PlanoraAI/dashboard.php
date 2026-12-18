<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$user = Auth::requireLogin();
$uid = (int) $user['id'];

$stats    = StatsService::overview($uid);
$perDay   = StatsService::completedPerDay($uid, 7);
$byCat    = StatsService::byCategory($uid);
$byPrio   = StatsService::byPriority($uid);
$todayAg  = StatsService::today($uid);
$upcoming = StatsService::upcoming($uid, 8);
$load     = StatsService::weekLoad($uid);
$focus    = array_slice(Task::search($uid, ['status' => 'open', 'sort' => 'priority']), 0, 6);
$conflicts = ConflictDetector::forUser($uid, today() . ' 00:00:00', date('Y-m-d 00:00:00', strtotime('+8 days')));
$maxDay = max(1, max(array_column($perDay, 'count')));
$maxLoad = max(8, max(array_column($load, 'hours')));

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$trend = $stats['completed_7d'] - $stats['completed_prev_7d'];

$pageTitle = 'Dashboard';
$active = 'dashboard';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="section-head">
  <div>
    <h2><?= e($greeting) ?>, <?= e(explode(' ', $user['name'])[0]) ?></h2>
    <p><?= e(date('l, j F Y')) ?> · <?= $stats['due_today'] ?> task<?= $stats['due_today'] === 1 ? '' : 's' ?> due today<?= $stats['overdue'] ? ' · <span class="trend-down">' . $stats['overdue'] . ' overdue</span>' : '' ?></p>
  </div>
  <span class="spacer"></span>
  <a class="btn btn-ai" href="<?= e(url('assistant.php?tab=planner')) ?>"><?= icon('sparkles', 16) ?> Plan my day with AI</a>
</div>

<div class="stats">
  <div class="card stat">
    <div class="stat-top">Total tasks <span class="stat-icon tone-accent"><?= icon('layers', 16) ?></span></div>
    <div class="stat-value" data-stat="total"><?= $stats['total'] ?></div>
    <div class="stat-foot"><?= $stats['in_progress'] ?> in progress</div>
  </div>
  <div class="card stat">
    <div class="stat-top">Completed <span class="stat-icon tone-success"><?= icon('check', 16) ?></span></div>
    <div class="stat-value" data-stat="completed"><?= $stats['completed'] ?></div>
    <div class="stat-foot">
      <?php if ($trend > 0): ?><span class="trend-up">↑ <?= $trend ?></span> vs previous 7 days
      <?php elseif ($trend < 0): ?><span class="trend-down">↓ <?= abs($trend) ?></span> vs previous 7 days
      <?php else: ?><?= $stats['completed_7d'] ?> in the last 7 days<?php endif; ?>
    </div>
  </div>
  <div class="card stat">
    <div class="stat-top">Pending <span class="stat-icon tone-info"><?= icon('clock', 16) ?></span></div>
    <div class="stat-value" data-stat="pending"><?= $stats['pending'] ?></div>
    <div class="stat-foot"><?= $stats['due_today'] ?> due today</div>
  </div>
  <div class="card stat">
    <div class="stat-top">Overdue <span class="stat-icon tone-danger"><?= icon('alert', 16) ?></span></div>
    <div class="stat-value" data-stat="overdue"><?= $stats['overdue'] ?></div>
    <div class="stat-foot"><?php if ($stats['overdue']): ?><a href="<?= e(url('tasks.php?status=overdue')) ?>">Review overdue →</a><?php else: ?>Nothing overdue 🎉<?php endif; ?></div>
  </div>
</div>

<?php if ($conflicts): ?>
<div class="alert alert-warning">
  <strong><?= count($conflicts) ?> scheduling conflict<?= count($conflicts) > 1 ? 's' : '' ?> this week.</strong>
  “<?= e($conflicts[0]['a']['title']) ?>” overlaps “<?= e($conflicts[0]['b']['title']) ?>” on <?= e(fmt_datetime($conflicts[0]['b']['start_at'])) ?>.
  <a href="<?= e(url('calendar.php?view=week&date=' . substr($conflicts[0]['b']['start_at'], 0, 10))) ?>">Open calendar</a> ·
  <a href="<?= e(url('assistant.php?tab=insights&run=conflicts')) ?>">Ask Grok to resolve</a>
</div>
<?php endif; ?>

<div class="dash-grid">
  <div class="dash-col">
    <section class="card">
      <div class="card-head">
        <h2>Today's schedule</h2><span class="spacer"></span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('calendar.php?view=day')) ?>">Open day view</a>
      </div>
      <div class="card-body">
        <?php if (!$todayAg['events'] && !$todayAg['tasks']): ?>
          <div class="empty" style="padding:28px 10px">
            <div class="empty-icon"><?= icon('calendar', 22) ?></div>
            <h3>Your day is clear</h3>
            <p>Add events in the calendar or let Grok build a schedule from your tasks.</p>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('calendar.php?view=day')) ?>"><?= icon('plus', 14) ?> Add event</a>
          </div>
        <?php else: ?>
          <ul class="agenda">
            <?php foreach ($todayAg['events'] as $ev): ?>
              <li><a class="agenda-item" href="<?= e(url('calendar.php?view=day&event=' . $ev['id'])) ?>">
                <span class="agenda-bar" style="background:<?= e($ev['color']) ?>"></span>
                <span class="agenda-time"><?= $ev['all_day'] ? 'All day' : e(fmt_time($ev['start_at']) . ' – ' . fmt_time($ev['end_at'])) ?></span>
                <span class="agenda-title"><?= e($ev['title']) ?></span>
                <?php if ($ev['source'] === 'ai'): ?><span class="badge badge-accent">AI</span><?php endif; ?>
                <?php if ($ev['task_title']): ?><span class="badge hide-md"><?= icon('tasks', 12) ?> Task</span><?php endif; ?>
              </a></li>
            <?php endforeach; ?>
            <?php foreach ($todayAg['tasks'] as $t): ?>
              <li><a class="agenda-item" href="#" data-task-open="<?= (int) $t['id'] ?>">
                <span class="agenda-bar" style="background:<?= e($t['category_color'] ?: '#94A3B8') ?>"></span>
                <span class="agenda-time">Due <?= e(fmt_time($t['due_date'])) ?></span>
                <span class="agenda-title"><?= e($t['title']) ?></span>
                <span class="badge badge-dot prio-<?= e($t['priority']) ?>"><?= e(priority_label($t['priority'])) ?></span>
              </a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head">
        <h2>Focus tasks</h2><span class="muted small">Open tasks by priority</span><span class="spacer"></span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('tasks.php')) ?>">All tasks</a>
      </div>
      <div class="card-body" style="padding:8px 0 4px">
        <?php if (!$focus): ?>
          <div class="empty" style="padding:28px 10px">
            <div class="empty-icon"><?= icon('tasks', 22) ?></div>
            <h3>No open tasks</h3>
            <p>Create a task with a deadline and priority to get started.</p>
            <button class="btn btn-primary btn-sm" data-task-new><?= icon('plus', 14) ?> New task</button>
          </div>
        <?php else: ?>
          <ul class="task-list">
            <?php foreach ($focus as $t): require APP_ROOT . '/app/views/partials/task_row.php'; endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Productivity</h2><span class="muted small">Tasks completed, last 7 days</span></div>
      <div class="card-body">
        <div class="bars">
          <?php foreach ($perDay as $d): ?>
            <div class="bar-col<?= $d['date'] === today() ? ' today' : '' ?>" title="<?= e($d['count'] . ' completed on ' . $d['date']) ?>">
              <span class="bar-val"><?= $d['count'] ?></span>
              <div class="bar<?= $d['count'] ? '' : ' zero' ?>" style="height:<?= $d['count'] ? max(6, round($d['count'] / $maxDay * 100)) : 2 ?>%"></div>
              <span class="bar-label"><?= e($d['label']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  </div>

  <div class="dash-col">
    <section class="card card-pad" style="display:flex;gap:18px;align-items:center">
      <div class="ring" style="--p:<?= $stats['completion_rate'] ?>"><div><div><strong><?= $stats['completion_rate'] ?>%</strong><small>complete</small></div></div></div>
      <div style="flex:1;min-width:0">
        <h2 style="font-size:14px;margin-bottom:8px">Overall progress</h2>
        <div class="kv"><span>Completed</span><strong><?= $stats['completed'] ?> / <?= $stats['total'] ?></strong></div>
        <div class="kv"><span>On-time rate</span><strong><?= $stats['on_time_rate'] === null ? '—' : $stats['on_time_rate'] . '%' ?></strong></div>
        <div class="kv"><span>Done this week</span><strong><?= $stats['completed_7d'] ?></strong></div>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Upcoming</h2><span class="muted small">Next 7 days</span></div>
      <div class="card-body">
        <?php if (!$upcoming): ?>
          <p class="muted" style="margin:0">No upcoming events or deadlines.</p>
        <?php else: ?>
          <ul class="agenda">
            <?php foreach ($upcoming as $u): ?>
              <li><a class="agenda-item" <?= $u['kind'] === 'deadline' ? 'href="#" data-task-open="' . $u['id'] . '"' : 'href="' . e(url('calendar.php?view=day&date=' . substr($u['at'], 0, 10))) . '"' ?>>
                <span class="agenda-bar" style="background:<?= e($u['color']) ?>"></span>
                <span class="agenda-time"><?= e(date('D j M', strtotime($u['at']))) ?><br><?= $u['kind'] === 'event' && !$u['all_day'] ? e(fmt_time($u['at'])) : ($u['kind'] === 'deadline' ? 'Deadline' : 'All day') ?></span>
                <span class="agenda-title"><?= e($u['title']) ?></span>
                <?php if ($u['kind'] === 'deadline'): ?><span class="prio-<?= e($u['priority']) ?>"><?= icon('flag', 14) ?></span><?php endif; ?>
              </a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Scheduled hours</h2><span class="muted small">Calendar load, next 7 days</span></div>
      <div class="card-body">
        <div class="bars" style="height:110px">
          <?php foreach ($load as $d): ?>
            <div class="bar-col<?= $d['date'] === today() ? ' today' : '' ?>" title="<?= e($d['hours'] . ' h on ' . $d['date']) ?>">
              <span class="bar-val"><?= $d['hours'] ?>h</span>
              <div class="bar<?= $d['hours'] ? '' : ' zero' ?>" style="height:<?= $d['hours'] ? max(6, round($d['hours'] / $maxLoad * 100)) : 2 ?>%;<?= $d['hours'] > 8 ? 'background:var(--danger)' : '' ?>"></div>
              <span class="bar-label"><?= e($d['label']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>By category</h2></div>
      <div class="card-body">
        <?php if (!$byCat): ?><p class="muted" style="margin:0">No tasks yet.</p><?php endif; ?>
        <?php foreach ($byCat as $c): $pct = $c['total'] ? round($c['completed'] / $c['total'] * 100) : 0; ?>
          <div class="legend-row">
            <span class="name"><span class="cat-dot" style="background:<?= e($c['color']) ?>"></span><?= e($c['name']) ?></span>
            <div class="progress"><span style="width:<?= $pct ?>%;background:<?= e($c['color']) ?>"></span></div>
            <span class="val"><?= (int) $c['completed'] ?>/<?= (int) $c['total'] ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Open by priority</h2></div>
      <div class="card-body">
        <?php $maxP = max(1, max($byPrio)); foreach (array_reverse($byPrio, true) as $p => $n): ?>
          <div class="legend-row">
            <span class="name"><span class="cat-dot" style="background:var(--p-<?= $p ?>)"></span><?= priority_label($p) ?></span>
            <div class="progress"><span style="width:<?= round($n / $maxP * 100) ?>%;background:var(--p-<?= $p ?>)"></span></div>
            <span class="val"><?= $n ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
</div>
<?php
$pageScripts = ['dashboard.js'];
require APP_ROOT . '/app/views/layout/footer.php';
