<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$user = Auth::requireLogin();
$uid = (int) $user['id'];
NotificationService::sync($uid, true);
$filter = ($_GET['filter'] ?? '') === 'unread' ? 'unread' : 'all';
$items = Notification::recent($uid, 100, $filter === 'unread');
$unread = Notification::unreadCount($uid);

$pageTitle = 'Notifications';
$active = 'notifications';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="section-head">
  <div><h2>Notifications</h2><p>Reminders for overdue tasks, approaching deadlines and events starting soon.</p></div>
  <span class="spacer"></span>
  <button class="btn btn-secondary" data-notif-readall <?= $unread ? '' : 'disabled' ?>><?= icon('check', 16) ?> Mark all read</button>
  <button class="btn btn-ghost" data-notif-clear><?= icon('trash', 16) ?> Clear read</button>
</div>
<div class="chip-row" style="margin-bottom:14px">
  <a class="chip<?= $filter === 'all' ? ' active' : '' ?>" href="<?= e(url('notifications.php')) ?>">All</a>
  <a class="chip<?= $filter === 'unread' ? ' active' : '' ?>" href="<?= e(url('notifications.php?filter=unread')) ?>">Unread <span class="count"><?= $unread ?></span></a>
</div>
<section class="card" style="overflow:hidden">
  <?php if (!$items): ?>
    <div class="empty"><div class="empty-icon"><?= icon('bell', 22) ?></div><h3>You're all caught up</h3><p>New reminders will appear here automatically.</p></div>
  <?php else: ?>
    <div class="notif-list" style="max-height:none" id="notifPage"></div>
    <script type="application/json" id="notifData"><?= json_encode($items, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <?php endif; ?>
</section>
<?php
$pageScripts = ['notifications.js'];
require APP_ROOT . '/app/views/layout/footer.php';
