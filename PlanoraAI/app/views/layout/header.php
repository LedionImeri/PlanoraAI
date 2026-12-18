<?php
/**
 * App shell (top). Expects: $pageTitle, $active (nav key). Optional: $pageScripts (array).
 */
$user = Auth::user();
NotificationService::sync((int) $user['id']);
$unread = Notification::unreadCount((int) $user['id']);
$nav = [
    'dashboard'     => ['Dashboard', 'dashboard.php', 'dashboard'],
    'tasks'         => ['Tasks', 'tasks.php', 'tasks'],
    'calendar'      => ['Calendar', 'calendar.php', 'calendar'],
    'assistant'     => ['AI Assistant', 'assistant.php', 'sparkles'],
];
$nav2 = [
    'categories'    => ['Categories', 'categories.php', 'tag'],
    'notifications' => ['Notifications', 'notifications.php', 'bell'],
    'profile'       => ['Profile & settings', 'profile.php', 'user'],
];
?><!DOCTYPE html>
<html lang="en" data-theme-pref="<?= e($user['theme']) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<meta name="base-url" content="<?= e(base_path()) ?>">
<title><?= e($pageTitle) ?> · Planora AI</title>
<link rel="icon" href="<?= e(asset('img/logo.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="app" id="app">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('dashboard.php')) ?>">
      <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="28" height="28">
      <span>Planora <b>AI</b></span>
    </a>
    <nav class="nav">
      <div class="nav-label">Workspace</div>
      <?php foreach ($nav as $key => [$label, $href, $ic]): ?>
        <a href="<?= e(url($href)) ?>" class="nav-item<?= $active === $key ? ' active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
          <?= icon($ic) ?><span><?= e($label) ?></span>
          <?php if ($key === 'assistant'): ?><span class="nav-badge">Grok</span><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <div class="nav-label">Manage</div>
      <?php foreach ($nav2 as $key => [$label, $href, $ic]): ?>
        <a href="<?= e(url($href)) ?>" class="nav-item<?= $active === $key ? ' active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
          <?= icon($ic) ?><span><?= e($label) ?></span>
          <?php if ($key === 'notifications' && $unread > 0): ?><span class="nav-count" data-unread-count><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
      <button type="button" class="nav-item theme-toggle" data-theme-toggle>
        <span class="theme-icon-dark"><?= icon('moon') ?></span><span class="theme-icon-light"><?= icon('sun') ?></span>
        <span data-theme-label>Dark mode</span>
      </button>
      <div class="user-card">
        <div class="avatar"><?= e(initials($user['name'])) ?></div>
        <div class="user-meta">
          <strong><?= e($user['name']) ?></strong>
          <small><?= e($user['email']) ?></small>
        </div>
        <form method="post" action="<?= e(url('logout.php')) ?>">
          <?= csrf_field() ?>
          <button class="icon-btn" title="Sign out" aria-label="Sign out"><?= icon('logout') ?></button>
        </form>
      </div>
    </div>
  </aside>
  <div class="sidebar-backdrop" data-sidebar-close></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn mobile-only" data-sidebar-open aria-label="Open menu"><?= icon('menu', 20) ?></button>
      <h1 class="page-title"><?= e($pageTitle) ?></h1>
      <form class="top-search" action="<?= e(url('tasks.php')) ?>" method="get" role="search">
        <?= icon('search', 16) ?>
        <input type="search" name="q" placeholder="Search tasks…" aria-label="Search tasks" value="<?= e($_GET['q'] ?? '') ?>">
        <kbd>/</kbd>
      </form>
      <div class="topbar-actions">
        <div class="dropdown" data-dropdown>
          <button class="icon-btn" data-dropdown-toggle data-notif-toggle aria-label="Notifications">
            <?= icon('bell', 19) ?>
            <span class="dot<?= $unread ? '' : ' hidden' ?>" data-unread-dot></span>
          </button>
          <div class="dropdown-menu notif-menu" data-notif-menu>
            <div class="dropdown-head">
              <strong>Notifications</strong>
              <button class="link-btn" data-notif-readall>Mark all read</button>
            </div>
            <div class="notif-list" data-notif-list><div class="empty-sm">Loading…</div></div>
            <a class="dropdown-foot" href="<?= e(url('notifications.php')) ?>">View all</a>
          </div>
        </div>
        <button class="btn btn-primary" data-task-new><?= icon('plus', 16) ?><span class="hide-sm">New task</span></button>
      </div>
    </header>
    <main class="content" id="content">
<?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>" data-autohide><?= e($f['message']) ?></div>
<?php endforeach; ?>
