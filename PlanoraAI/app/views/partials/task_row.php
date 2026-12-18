<?php
/** One task row. Expects $t (task array from Task::search/find). */
$done = $t['status'] === 'completed';
$overdue = (int) ($t['is_overdue'] ?? 0) === 1;
?>
<li class="task-row<?= $done ? ' completed' : '' ?>" data-id="<?= (int) $t['id'] ?>">
  <button class="check<?= $done ? ' done' : '' ?>" data-task-check="<?= (int) $t['id'] ?>" aria-label="<?= $done ? 'Mark as not done' : 'Mark as done' ?>" title="<?= $done ? 'Mark as not done' : 'Mark as done' ?>"><?= icon('check') ?></button>
  <div class="task-main" data-task-open="<?= (int) $t['id'] ?>">
    <div class="task-title"><?= e($t['title']) ?></div>
    <?php if (!empty($t['description'])): ?><div class="task-desc"><?= e(mb_strimwidth($t['description'], 0, 140, '…')) ?></div><?php endif; ?>
  </div>
  <span class="hide-md">
    <?php if (!empty($t['category_name'])): ?>
      <span class="badge"><span class="cat-dot" style="background:<?= e($t['category_color']) ?>"></span><?= e($t['category_name']) ?></span>
    <?php endif; ?>
  </span>
  <span class="badge badge-dot prio-<?= e($t['priority']) ?> hide-md"><?= e(priority_label($t['priority'])) ?></span>
  <span class="task-meta<?= $overdue ? ' overdue' : '' ?>" title="<?= e($t['due_date'] ? 'Deadline ' . $t['due_date'] : 'No deadline') ?>">
    <?php if ($t['due_date']): ?><?= icon('clock', 13) ?><?= e($overdue ? 'Overdue · ' . date('j M', strtotime($t['due_date'])) : fmt_datetime($t['due_date'])) ?>
    <?php elseif ($t['status'] === 'in_progress'): ?><span class="badge badge-info">In progress</span>
    <?php else: ?><span class="muted">No deadline</span><?php endif; ?>
  </span>
  <span class="task-actions hide-md">
    <a class="icon-btn icon-btn-sm" href="<?= e(url('calendar.php?schedule_task=' . (int) $t['id'])) ?>" title="Schedule on calendar" aria-label="Schedule on calendar"><?= icon('calendar', 15) ?></a>
    <button class="icon-btn icon-btn-sm" data-task-open="<?= (int) $t['id'] ?>" title="Edit" aria-label="Edit task"><?= icon('edit', 15) ?></button>
  </span>
</li>
