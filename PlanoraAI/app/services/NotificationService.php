<?php
declare(strict_types=1);

/**
 * Creates reminder notifications from the user's tasks and events.
 * Runs on page loads (throttled to once a minute per session), so no cron job
 * is needed on XAMPP. Dedupe keys stop the same reminder being created twice.
 */
final class NotificationService
{
    public static function sync(int $userId, bool $force = false): void
    {
        $last = $_SESSION['_notif_sync'] ?? 0;
        if (!$force && time() - $last < 60) {
            return;
        }
        $_SESSION['_notif_sync'] = time();
        $now = now();

        // Overdue tasks.
        $overdue = Database::all(
            "SELECT id, title, due_date FROM tasks WHERE user_id = ? AND status <> 'completed' AND due_date < ? LIMIT 50",
            [$userId, $now]
        );
        foreach ($overdue as $t) {
            Notification::push($userId, 'overdue', 'Task overdue', '"' . $t['title'] . '" was due ' . fmt_datetime($t['due_date']) . '.', 'tasks.php?open=' . $t['id'], 'overdue:' . $t['id'] . ':' . $t['due_date']);
        }

        // Due within 24 hours.
        $soon = Database::all(
            "SELECT id, title, due_date FROM tasks WHERE user_id = ? AND status <> 'completed' AND due_date >= ? AND due_date < ? LIMIT 50",
            [$userId, $now, date('Y-m-d H:i:s', strtotime('+24 hours'))]
        );
        foreach ($soon as $t) {
            Notification::push($userId, 'due_soon', 'Deadline approaching', '"' . $t['title'] . '" is due ' . relative_time($t['due_date']) . '.', 'tasks.php?open=' . $t['id'], 'due_soon:' . $t['id'] . ':' . $t['due_date']);
        }

        // Events starting in the next 60 minutes.
        $events = Database::all(
            'SELECT id, title, start_at FROM events WHERE user_id = ? AND all_day = 0 AND start_at >= ? AND start_at < ? LIMIT 20',
            [$userId, $now, date('Y-m-d H:i:s', strtotime('+60 minutes'))]
        );
        foreach ($events as $e) {
            Notification::push($userId, 'event_soon', 'Starting soon', '"' . $e['title'] . '" starts at ' . fmt_time($e['start_at']) . '.', 'calendar.php?date=' . substr($e['start_at'], 0, 10) . '&view=day', 'event_soon:' . $e['id'] . ':' . $e['start_at']);
        }
    }
}
