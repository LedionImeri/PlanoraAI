<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$user = Auth::requireLogin();
$uid = (int) $user['id'];

$filters = [
    'q'           => trim((string) ($_GET['q'] ?? '')),
    'status'      => (string) ($_GET['status'] ?? (isset($_GET['q']) ? 'all' : 'open')),
    'priority'    => (string) ($_GET['priority'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
    'due'         => (string) ($_GET['due'] ?? ''),
    'sort'        => (string) ($_GET['sort'] ?? ''),
];
if ($filters['status'] === 'all') {
    $filters['status'] = '';
}
$tasks = Task::search($uid, $filters);
$categories = Category::allForUser($uid);
$stats = StatsService::overview($uid);

// Group by deadline when using the default sort.
$groups = [];
if ($filters['sort'] === '') {
    $todayEnd = today() . ' 23:59:59';
    $weekEnd = date('Y-m-d 23:59:59', strtotime('+6 days'));
    foreach ($tasks as $t) {
        $key = match (true) {
            $t['status'] === 'completed' => 'Completed',
            (int) $t['is_overdue'] === 1 => 'Overdue',
            $t['due_date'] === null      => 'No deadline',
            $t['due_date'] <= $todayEnd  => 'Today',
            $t['due_date'] <= $weekEnd   => 'Next 7 days',
            default                      => 'Later',
        };
        $groups[$key][] = $t;
    }
    $order = ['Overdue', 'Today', 'Next 7 days', 'Later', 'No deadline', 'Completed'];
    $groups = array_replace(array_intersect_key(array_flip($order), $groups), $groups);
} else {
    $groups = ['' => $tasks];
}

$statusChips = [
    'open' => ['Open', $stats['pending']], 'in_progress' => ['In progress', $stats['in_progress']],
    'overdue' => ['Overdue', $stats['overdue']], 'completed' => ['Completed', $stats['completed']], 'all' => ['All', $stats['total']],
];
$currentStatus = (string) ($_GET['status'] ?? (isset($_GET['q']) ? 'all' : 'open'));
$qs = static function (array $change) use ($filters, $currentStatus): string {
    $p = array_filter(array_merge($filters, ['status' => $currentStatus], $change), static fn($v) => $v !== '' && $v !== null);
    return url('tasks.php' . ($p ? '?' . http_build_query($p) : ''));
};
$hasFilters = $filters['q'] !== '' || $filters['priority'] !== '' || $filters['category_id'] !== '' || $filters['due'] !== '';

$pageTitle = 'Tasks';
$active = 'tasks';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="section-head">
  <div>
    <h2>Tasks</h2>
    <p><?= count($tasks) ?> task<?= count($tasks) === 1 ? '' : 's' ?> shown<?= $filters['q'] !== '' ? ' for “' . e($filters['q']) . '”' : '' ?></p>
  </div>
  <span class="spacer"></span>
  <a class="btn btn-secondary" href="<?= e(url('assistant.php?tab=insights&run=priorities')) ?>"><?= icon('sparkles', 16) ?> Analyse priorities</a>
  <button class="btn btn-primary" data-task-new><?= icon('plus', 16) ?> New task</button>
</div>

<div class="chip-row" style="margin-bottom:14px">
  <?php foreach ($statusChips as $key => [$label, $count]): ?>
    <a class="chip<?= $currentStatus === $key ? ' active' : '' ?>" href="<?= e($qs(['status' => $key])) ?>"><?= e($label) ?> <span class="count"><?= (int) $count ?></span></a>
  <?php endforeach; ?>
</div>

<form class="toolbar" method="get" id="filterForm">
  <input type="hidden" name="status" value="<?= e($currentStatus) ?>">
  <input class="input search-input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search title or description…" aria-label="Search">
  <select class="input" name="priority" aria-label="Priority" data-autosubmit>
    <option value="">All priorities</option>
    <?php foreach (Task::PRIORITIES as $p): ?><option value="<?= $p ?>"<?= $filters['priority'] === $p ? ' selected' : '' ?>><?= priority_label($p) ?></option><?php endforeach; ?>
  </select>
  <select class="input" name="category_id" aria-label="Category" data-autosubmit>
    <option value="">All categories</option>
    <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $filters['category_id'] === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    <option value="none"<?= $filters['category_id'] === 'none' ? ' selected' : '' ?>>Uncategorised</option>
  </select>
  <select class="input" name="due" aria-label="Deadline" data-autosubmit>
    <option value="">Any deadline</option>
    <option value="today"<?= $filters['due'] === 'today' ? ' selected' : '' ?>>Due today</option>
    <option value="week"<?= $filters['due'] === 'week' ? ' selected' : '' ?>>Due in 7 days</option>
    <option value="none"<?= $filters['due'] === 'none' ? ' selected' : '' ?>>No deadline</option>
  </select>
  <select class="input" name="sort" aria-label="Sort" data-autosubmit>
    <option value="">Sort: deadline</option>
    <option value="priority"<?= $filters['sort'] === 'priority' ? ' selected' : '' ?>>Sort: priority</option>
    <option value="created"<?= $filters['sort'] === 'created' ? ' selected' : '' ?>>Sort: newest</option>
    <option value="title"<?= $filters['sort'] === 'title' ? ' selected' : '' ?>>Sort: title</option>
  </select>
  <button class="btn btn-secondary"><?= icon('filter', 15) ?> Apply</button>
  <?php if ($hasFilters): ?><a class="btn btn-ghost" href="<?= e(url('tasks.php?status=' . urlencode($currentStatus))) ?>">Clear</a><?php endif; ?>
</form>

<section class="card" style="overflow:hidden">
  <?php if (!$tasks): ?>
    <div class="empty">
      <div class="empty-icon"><?= icon($hasFilters ? 'search' : 'tasks', 22) ?></div>
      <?php if ($hasFilters || $currentStatus !== 'open'): ?>
        <h3>No tasks match</h3><p>Try different filters or clear the search.</p>
      <?php else: ?>
        <h3>No open tasks</h3><p>Add your first task with a deadline, priority and time estimate. Grok uses these to plan your days.</p>
        <button class="btn btn-primary" data-task-new><?= icon('plus', 16) ?> New task</button>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php foreach ($groups as $label => $list): ?>
      <?php if ($label !== ''): ?><div class="group-label"><?= e($label) ?> <span class="count">· <?= count($list) ?></span></div><?php endif; ?>
      <ul class="task-list">
        <?php foreach ($list as $t): require APP_ROOT . '/app/views/partials/task_row.php'; endforeach; ?>
      </ul>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
<?php
$pageScripts = ['tasks.js'];
require APP_ROOT . '/app/views/layout/footer.php';
