<?php
declare(strict_types=1);

final class Event
{
    public static function find(int $userId, int $id): ?array
    {
        return Database::one(
            'SELECT e.*, t.title AS task_title FROM events e LEFT JOIN tasks t ON t.id = e.task_id
             WHERE e.id = ? AND e.user_id = ?',
            [$id, $userId]
        );
    }

    /** Events overlapping [start, end). */
    public static function between(int $userId, string $start, string $end): array
    {
        return Database::all(
            'SELECT e.*, t.title AS task_title, t.status AS task_status
             FROM events e LEFT JOIN tasks t ON t.id = e.task_id
             WHERE e.user_id = ? AND e.start_at < ? AND e.end_at > ?
             ORDER BY e.start_at',
            [$userId, $end, $start]
        );
    }

    public static function validate(int $userId, array $in): array
    {
        $allDay = !empty($in['all_day']) && $in['all_day'] !== '0' && $in['all_day'] !== 'false';
        $v = new Validator($in);
        $v->required('title')->max('title', 160)->max('description', 2000)->max('location', 160)
          ->required('start_at', 'Start')->datetime('start_at')
          ->required('end_at', 'End')->datetime('end_at')
          ->color('color');
        if ($allDay) {
            $s = Validator::parseDateTime((string) $v->value('start_at'));
            $en = Validator::parseDateTime((string) $v->value('end_at'));
            $v->custom(!$s || !$en || substr($en, 0, 10) >= substr($s, 0, 10), 'end_at', 'The end date cannot be before the start date.');
        } else {
            $v->before('start_at', 'end_at', 'The end time must be after the start time.');
        }

        $taskId = $v->value('task_id');
        $taskId = ($taskId === null || $taskId === '') ? null : (int) $taskId;
        if ($taskId !== null) {
            $v->custom(Task::find($userId, $taskId) !== null, 'task_id', 'Unknown task.');
        }
        $start = Validator::parseDateTime((string) $v->value('start_at'));
        $end   = Validator::parseDateTime((string) $v->value('end_at'));
        if ($allDay && $start) {
            $start = substr($start, 0, 10) . ' 00:00:00';
            $endDay = $end ? substr($end, 0, 10) : substr($start, 0, 10);
            $end = date('Y-m-d 00:00:00', strtotime($endDay . ' +1 day'));
        }

        return [[
            'title'       => (string) $v->value('title'),
            'description' => ($d = (string) $v->value('description')) === '' ? null : $d,
            'location'    => ($l = (string) $v->value('location')) === '' ? null : $l,
            'start_at'    => $start,
            'end_at'      => $end,
            'all_day'     => $allDay ? 1 : 0,
            'color'       => strtoupper((string) ($v->value('color') ?: '#6366F1')),
            'task_id'     => $taskId,
        ], $v->errors()];
    }

    public static function create(int $userId, array $d, string $source = 'manual'): int
    {
        return Database::insert(
            'INSERT INTO events (user_id, task_id, title, description, location, start_at, end_at, all_day, color, source)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $d['task_id'], $d['title'], $d['description'], $d['location'], $d['start_at'], $d['end_at'], $d['all_day'], $d['color'], $source]
        );
    }

    public static function update(int $userId, int $id, array $d): void
    {
        Database::query(
            'UPDATE events SET task_id = ?, title = ?, description = ?, location = ?, start_at = ?, end_at = ?, all_day = ?, color = ?
             WHERE id = ? AND user_id = ?',
            [$d['task_id'], $d['title'], $d['description'], $d['location'], $d['start_at'], $d['end_at'], $d['all_day'], $d['color'], $id, $userId]
        );
    }

    public static function move(int $userId, int $id, string $start, string $end): void
    {
        Database::query('UPDATE events SET start_at = ?, end_at = ? WHERE id = ? AND user_id = ?', [$start, $end, $id, $userId]);
    }

    public static function delete(int $userId, int $id): void
    {
        Database::query('DELETE FROM events WHERE id = ? AND user_id = ?', [$id, $userId]);
    }
}
