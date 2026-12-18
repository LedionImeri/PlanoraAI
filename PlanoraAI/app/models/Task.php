<?php
declare(strict_types=1);

final class Task
{
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];
    public const STATUSES   = ['todo', 'in_progress', 'completed'];

    private const SELECT = 'SELECT t.*, c.name AS category_name, c.color AS category_color,
            (t.status <> \'completed\' AND t.due_date IS NOT NULL AND t.due_date < ?) AS is_overdue
        FROM tasks t LEFT JOIN categories c ON c.id = t.category_id';

    public static function find(int $userId, int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE t.id = ? AND t.user_id = ?', [now(), $id, $userId]);
    }

    /**
     * Search + filter.
     * $f keys: q, status (todo|in_progress|completed|open|overdue), priority, category_id, due (today|week|none), sort
     */
    public static function search(int $userId, array $f = []): array
    {
        $where = ['t.user_id = ?'];
        $params = [now(), $userId];

        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $where[] = '(t.title LIKE ? OR t.description LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $status = $f['status'] ?? '';
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 't.status = ?';
            $params[] = $status;
        } elseif ($status === 'open') {
            $where[] = 't.status <> \'completed\'';
        } elseif ($status === 'overdue') {
            $where[] = 't.status <> \'completed\' AND t.due_date < ?';
            $params[] = now();
        }
        if (in_array($f['priority'] ?? '', self::PRIORITIES, true)) {
            $where[] = 't.priority = ?';
            $params[] = $f['priority'];
        }
        if (!empty($f['category_id'])) {
            if ($f['category_id'] === 'none') {
                $where[] = 't.category_id IS NULL';
            } else {
                $where[] = 't.category_id = ?';
                $params[] = (int) $f['category_id'];
            }
        }
        $due = $f['due'] ?? '';
        if ($due === 'today') {
            $where[] = 'DATE(t.due_date) = ?';
            $params[] = today();
        } elseif ($due === 'week') {
            $where[] = 't.due_date BETWEEN ? AND ?';
            array_push($params, today() . ' 00:00:00', date('Y-m-d 23:59:59', strtotime('+6 days')));
        } elseif ($due === 'none') {
            $where[] = 't.due_date IS NULL';
        }

        $order = match ($f['sort'] ?? '') {
            'priority' => "FIELD(t.priority,'urgent','high','medium','low'), t.due_date IS NULL, t.due_date",
            'created'  => 't.created_at DESC',
            'title'    => 't.title',
            default    => "t.status = 'completed', t.due_date IS NULL, t.due_date, FIELD(t.priority,'urgent','high','medium','low')",
        };

        return Database::all(self::SELECT . ' WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT 500", $params);
    }

    /** Open tasks used as AI context (most relevant first). */
    public static function openForPlanning(int $userId, int $limit = 60): array
    {
        return Database::all(
            "SELECT t.id, t.title, t.description, t.priority, t.status, t.start_date, t.due_date,
                    t.estimated_minutes, c.name AS category
             FROM tasks t LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id = ? AND t.status <> 'completed'
             ORDER BY t.due_date IS NULL, t.due_date, FIELD(t.priority,'urgent','high','medium','low')
             LIMIT $limit",
            [$userId]
        );
    }

    /** Normalised, validated data from user input. Returns [data, errors]. */
    public static function validate(int $userId, array $in): array
    {
        $v = new Validator($in);
        $v->required('title')->max('title', 160)->max('description', 5000)
          ->in('priority', self::PRIORITIES)->in('status', self::STATUSES)
          ->datetime('start_date')->datetime('due_date')
          ->integer('estimated_minutes', 5, 1440)
          ->before('start_date', 'due_date', 'The deadline must be after the start date.');

        $categoryId = $v->value('category_id');
        $categoryId = ($categoryId === null || $categoryId === '') ? null : (int) $categoryId;
        if ($categoryId !== null) {
            $v->custom(Category::find($userId, $categoryId) !== null, 'category_id', 'Unknown category.');
        }

        $est = $v->value('estimated_minutes');
        return [[
            'title'             => (string) $v->value('title'),
            'description'       => ($d = (string) $v->value('description')) === '' ? null : $d,
            'priority'          => $v->value('priority') ?: 'medium',
            'status'            => $v->value('status') ?: 'todo',
            'category_id'       => $categoryId,
            'start_date'        => Validator::parseDateTime((string) $v->value('start_date')),
            'due_date'          => Validator::parseDateTime((string) $v->value('due_date')),
            'estimated_minutes' => ($est === null || $est === '') ? null : (int) $est,
        ], $v->errors()];
    }

    public static function create(int $userId, array $d): int
    {
        return Database::insert(
            'INSERT INTO tasks (user_id, category_id, title, description, priority, status, start_date, due_date, estimated_minutes, completed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $d['category_id'], $d['title'], $d['description'], $d['priority'], $d['status'],
             $d['start_date'], $d['due_date'], $d['estimated_minutes'], $d['status'] === 'completed' ? now() : null]
        );
    }

    public static function update(int $userId, int $id, array $d): void
    {
        Database::query(
            'UPDATE tasks SET category_id = ?, title = ?, description = ?, priority = ?, status = ?,
                    start_date = ?, due_date = ?, estimated_minutes = ?,
                    completed_at = CASE WHEN ? = \'completed\' THEN COALESCE(completed_at, ?) ELSE NULL END
             WHERE id = ? AND user_id = ?',
            [$d['category_id'], $d['title'], $d['description'], $d['priority'], $d['status'],
             $d['start_date'], $d['due_date'], $d['estimated_minutes'], $d['status'], now(), $id, $userId]
        );
    }

    public static function setStatus(int $userId, int $id, string $status): void
    {
        Database::query(
            'UPDATE tasks SET status = ?, completed_at = CASE WHEN ? = \'completed\' THEN ? ELSE NULL END WHERE id = ? AND user_id = ?',
            [$status, $status, now(), $id, $userId]
        );
    }

    public static function setPriority(int $userId, int $id, string $priority): void
    {
        Database::query('UPDATE tasks SET priority = ? WHERE id = ? AND user_id = ?', [$priority, $id, $userId]);
    }

    public static function delete(int $userId, int $id): void
    {
        Database::query('DELETE FROM tasks WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** Task ids that belong to the user (for validating AI output). */
    public static function ownedIds(int $userId): array
    {
        return array_map('intval', array_column(Database::all('SELECT id FROM tasks WHERE user_id = ?', [$userId]), 'id'));
    }
}
