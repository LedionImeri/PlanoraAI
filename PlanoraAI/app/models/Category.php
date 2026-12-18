<?php
declare(strict_types=1);

final class Category
{
    public const DEFAULTS = [
        ['Work', '#6366F1'], ['Study', '#0EA5E9'], ['Personal', '#10B981'],
        ['Health', '#F43F5E'], ['Other', '#64748B'],
    ];

    public static function createDefaults(int $userId): void
    {
        foreach (self::DEFAULTS as [$name, $color]) {
            Database::query('INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)', [$userId, $name, $color]);
        }
    }

    /** Categories with task counts. */
    public static function allForUser(int $userId): array
    {
        return Database::all(
            'SELECT c.id, c.name, c.color, c.created_at,
                    COUNT(t.id) AS task_count,
                    SUM(t.status = \'completed\') AS completed_count
             FROM categories c
             LEFT JOIN tasks t ON t.category_id = c.id
             WHERE c.user_id = ?
             GROUP BY c.id
             ORDER BY c.name',
            [$userId]
        );
    }

    public static function find(int $userId, int $id): ?array
    {
        return Database::one('SELECT * FROM categories WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function nameTaken(int $userId, string $name, int $exceptId = 0): bool
    {
        return (bool) Database::value('SELECT 1 FROM categories WHERE user_id = ? AND name = ? AND id <> ?', [$userId, trim($name), $exceptId]);
    }

    public static function create(int $userId, string $name, string $color): int
    {
        return Database::insert('INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)', [$userId, trim($name), strtoupper($color)]);
    }

    public static function update(int $userId, int $id, string $name, string $color): void
    {
        Database::query('UPDATE categories SET name = ?, color = ? WHERE id = ? AND user_id = ?', [trim($name), strtoupper($color), $id, $userId]);
    }

    public static function delete(int $userId, int $id): void
    {
        Database::query('DELETE FROM categories WHERE id = ? AND user_id = ?', [$id, $userId]);
    }
}
