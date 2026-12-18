<?php
declare(strict_types=1);

/**
 * AI-generated daily/weekly plans and their time blocks.
 */
final class Schedule
{
    public static function create(int $userId, array $s, array $items): int
    {
        return Database::transaction(static function () use ($userId, $s, $items) {
            $id = Database::insert(
                'INSERT INTO schedules (user_id, type, start_date, end_date, title, summary, tips, model) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$userId, $s['type'], $s['start_date'], $s['end_date'], $s['title'], $s['summary'], $s['tips'], $s['model']]
            );
            foreach ($items as $it) {
                Database::query(
                    'INSERT INTO schedule_items (schedule_id, task_id, title, start_at, end_at, notes) VALUES (?, ?, ?, ?, ?, ?)',
                    [$id, $it['task_id'], $it['title'], $it['start_at'], $it['end_at'], $it['notes']]
                );
            }
            return $id;
        });
    }

    public static function find(int $userId, int $id): ?array
    {
        $s = Database::one('SELECT * FROM schedules WHERE id = ? AND user_id = ?', [$id, $userId]);
        if ($s) {
            $s['items'] = Database::all(
                'SELECT i.*, t.priority AS task_priority, t.status AS task_status
                 FROM schedule_items i LEFT JOIN tasks t ON t.id = i.task_id
                 WHERE i.schedule_id = ? ORDER BY i.start_at',
                [$id]
            );
        }
        return $s;
    }

    public static function recent(int $userId, int $limit = 20): array
    {
        return Database::all(
            'SELECT s.id, s.type, s.start_date, s.end_date, s.title, s.status, s.created_at,
                    (SELECT COUNT(*) FROM schedule_items i WHERE i.schedule_id = s.id) AS item_count
             FROM schedules s WHERE s.user_id = ? ORDER BY s.created_at DESC LIMIT ' . (int) $limit,
            [$userId]
        );
    }

    /**
     * Copy the plan's blocks into the calendar as events.
     * @return array{created:int, skipped:int}
     */
    public static function apply(int $userId, int $id): array
    {
        $s = self::find($userId, $id);
        if (!$s) {
            throw new RuntimeException('Schedule not found.');
        }
        if ($s['status'] === 'applied') {
            return ['created' => 0, 'skipped' => count($s['items'])];
        }
        return Database::transaction(static function () use ($userId, $s) {
            $created = 0;
            foreach ($s['items'] as $it) {
                $eventId = Event::create($userId, [
                    'task_id' => $it['task_id'], 'title' => $it['title'], 'description' => $it['notes'],
                    'location' => null, 'start_at' => $it['start_at'], 'end_at' => $it['end_at'],
                    'all_day' => 0, 'color' => $it['task_id'] ? '#8B5CF6' : '#64748B',
                ], 'ai');
                Database::query('UPDATE schedule_items SET event_id = ? WHERE id = ?', [$eventId, $it['id']]);
                $created++;
            }
            Database::query("UPDATE schedules SET status = 'applied', applied_at = ? WHERE id = ?", [now(), $s['id']]);
            return ['created' => $created, 'skipped' => 0];
        });
    }

    public static function delete(int $userId, int $id): void
    {
        Database::query('DELETE FROM schedules WHERE id = ? AND user_id = ?', [$id, $userId]);
    }
}
