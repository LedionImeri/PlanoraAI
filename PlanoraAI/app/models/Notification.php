<?php
declare(strict_types=1);

final class Notification
{
    /** Insert once per dedupe key (INSERT IGNORE relies on the unique index). */
    public static function push(int $userId, string $type, string $title, string $message, ?string $link = null, ?string $dedupeKey = null): void
    {
        Database::query(
            'INSERT IGNORE INTO notifications (user_id, type, title, message, link, dedupe_key) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $type, mb_substr($title, 0, 160), mb_substr($message, 0, 255), $link, $dedupeKey]
        );
    }

    public static function recent(int $userId, int $limit = 50, bool $unreadOnly = false): array
    {
        $sql = 'SELECT id, type, title, message, link, is_read, created_at FROM notifications WHERE user_id = ?'
             . ($unreadOnly ? ' AND is_read = 0' : '') . ' ORDER BY created_at DESC, id DESC LIMIT ' . (int) $limit;
        return Database::all($sql, [$userId]);
    }

    public static function unreadCount(int $userId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
    }

    public static function markRead(int $userId, int $id): void
    {
        Database::query('UPDATE notifications SET is_read = 1, read_at = ? WHERE id = ? AND user_id = ?', [now(), $id, $userId]);
    }

    public static function markAllRead(int $userId): void
    {
        Database::query('UPDATE notifications SET is_read = 1, read_at = ? WHERE user_id = ? AND is_read = 0', [now(), $userId]);
    }

    public static function delete(int $userId, int $id): void
    {
        Database::query('DELETE FROM notifications WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function clearRead(int $userId): void
    {
        Database::query('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$userId]);
    }
}
