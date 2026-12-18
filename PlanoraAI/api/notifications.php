<?php
/**
 * Notifications API
 *   GET  ?limit=8&unread=1 → list + unread count
 *   POST {action:read|read_all|delete|clear_read, id}
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$userId = Api::boot();

if (Api::method() === 'GET') {
    NotificationService::sync($userId);
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
    Api::ok([
        'notifications' => Notification::recent($userId, $limit, !empty($_GET['unread'])),
        'unread'        => Notification::unreadCount($userId),
    ]);
}

Api::requireMethod('POST');
$in = Api::input();
$id = (int) ($in['id'] ?? 0);

match ((string) ($in['action'] ?? '')) {
    'read'       => Notification::markRead($userId, $id),
    'read_all'   => Notification::markAllRead($userId),
    'delete'     => Notification::delete($userId, $id),
    'clear_read' => Notification::clearRead($userId),
    default      => Api::error('Unknown action.', 400),
};
Api::ok(['unread' => Notification::unreadCount($userId)]);
