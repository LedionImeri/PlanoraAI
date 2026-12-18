<?php
declare(strict_types=1);

/**
 * Dashboard and productivity statistics, computed from the user's real data.
 */
final class StatsService
{
    public static function overview(int $userId): array
    {
        $now = now();
        $row = Database::one(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'completed'), 0) AS completed,
                    COALESCE(SUM(status <> 'completed'), 0) AS pending,
                    COALESCE(SUM(status = 'in_progress'), 0) AS in_progress,
                    COALESCE(SUM(status <> 'completed' AND due_date IS NOT NULL AND due_date < ?), 0) AS overdue,
                    COALESCE(SUM(status <> 'completed' AND DATE(due_date) = ?), 0) AS due_today
             FROM tasks WHERE user_id = ?",
            [$now, today(), $userId]
        );
        $row = array_map('intval', $row);
        $row['completion_rate'] = $row['total'] > 0 ? (int) round($row['completed'] / $row['total'] * 100) : 0;

        // Completed in the last 7 days vs the 7 days before.
        $thisWeek = (int) Database::value('SELECT COUNT(*) FROM tasks WHERE user_id = ? AND completed_at >= ?', [$userId, date('Y-m-d 00:00:00', strtotime('-6 days'))]);
        $lastWeek = (int) Database::value('SELECT COUNT(*) FROM tasks WHERE user_id = ? AND completed_at >= ? AND completed_at < ?', [$userId, date('Y-m-d 00:00:00', strtotime('-13 days')), date('Y-m-d 00:00:00', strtotime('-6 days'))]);
        $row['completed_7d'] = $thisWeek;
        $row['completed_prev_7d'] = $lastWeek;

        // On-time rate: completed tasks with a deadline, finished before it.
        $ot = Database::one(
            'SELECT COUNT(*) AS n, COALESCE(SUM(completed_at <= due_date), 0) AS on_time
             FROM tasks WHERE user_id = ? AND completed_at IS NOT NULL AND due_date IS NOT NULL',
            [$userId]
        );
        $row['on_time_rate'] = (int) $ot['n'] > 0 ? (int) round($ot['on_time'] / $ot['n'] * 100) : null;
        return $row;
    }

    /** Completed tasks per day for the last $days days (including today). */
    public static function completedPerDay(int $userId, int $days = 7): array
    {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $rows = Database::all(
            'SELECT DATE(completed_at) AS d, COUNT(*) AS n FROM tasks
             WHERE user_id = ? AND completed_at >= ? GROUP BY DATE(completed_at)',
            [$userId, $from . ' 00:00:00']
        );
        $map = array_column($rows, 'n', 'd');
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', strtotime("$from +$i days"));
            $out[] = ['date' => $d, 'label' => date('D', strtotime($d)), 'count' => (int) ($map[$d] ?? 0)];
        }
        return $out;
    }

    public static function byCategory(int $userId): array
    {
        return Database::all(
            "SELECT COALESCE(c.name, 'Uncategorised') AS name, COALESCE(c.color, '#94A3B8') AS color,
                    COUNT(*) AS total, SUM(t.status = 'completed') AS completed
             FROM tasks t LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id = ? GROUP BY c.id, c.name, c.color ORDER BY total DESC",
            [$userId]
        );
    }

    public static function byPriority(int $userId): array
    {
        $rows = Database::all(
            "SELECT priority, COUNT(*) AS n FROM tasks WHERE user_id = ? AND status <> 'completed' GROUP BY priority",
            [$userId]
        );
        $map = array_column($rows, 'n', 'priority');
        $out = [];
        foreach (Task::PRIORITIES as $p) {
            $out[$p] = (int) ($map[$p] ?? 0);
        }
        return $out;
    }

    /** Today's agenda: events today + open tasks due today. */
    public static function today(int $userId): array
    {
        $start = today() . ' 00:00:00';
        $end = date('Y-m-d 00:00:00', strtotime('+1 day'));
        $events = Event::between($userId, $start, $end);
        $tasks = Database::all(
            "SELECT t.id, t.title, t.priority, t.due_date, c.color AS category_color
             FROM tasks t LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id = ? AND t.status <> 'completed' AND t.due_date >= ? AND t.due_date < ?
             ORDER BY t.due_date",
            [$userId, $start, $end]
        );
        return ['events' => $events, 'tasks' => $tasks];
    }

    /** Upcoming events and deadlines in the next 7 days (after today). */
    public static function upcoming(int $userId, int $limit = 8): array
    {
        $from = date('Y-m-d 00:00:00', strtotime('+1 day'));
        $to = date('Y-m-d 00:00:00', strtotime('+8 days'));
        $items = [];
        foreach (Event::between($userId, $from, $to) as $e) {
            $items[] = ['kind' => 'event', 'id' => (int) $e['id'], 'title' => $e['title'], 'at' => $e['start_at'], 'color' => $e['color'], 'all_day' => (int) $e['all_day']];
        }
        $tasks = Database::all(
            "SELECT t.id, t.title, t.due_date, t.priority, c.color FROM tasks t LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id = ? AND t.status <> 'completed' AND t.due_date >= ? AND t.due_date < ?",
            [$userId, $from, $to]
        );
        foreach ($tasks as $t) {
            $items[] = ['kind' => 'deadline', 'id' => (int) $t['id'], 'title' => $t['title'], 'at' => $t['due_date'], 'color' => $t['color'] ?: '#94A3B8', 'priority' => $t['priority']];
        }
        usort($items, static fn($a, $b) => strcmp($a['at'], $b['at']));
        return array_slice($items, 0, $limit);
    }

    /** Hours of scheduled events per day for the next 7 days (workload). */
    public static function weekLoad(int $userId): array
    {
        $out = [];
        for ($i = 0; $i < 7; $i++) {
            $d = date('Y-m-d', strtotime("+$i days"));
            $mins = 0;
            foreach (Event::between($userId, "$d 00:00:00", date('Y-m-d 00:00:00', strtotime("$d +1 day"))) as $e) {
                if ($e['all_day']) {
                    continue;
                }
                $s = max(strtotime($e['start_at']), strtotime("$d 00:00:00"));
                $en = min(strtotime($e['end_at']), strtotime("$d 23:59:59"));
                $mins += max(0, ($en - $s) / 60);
            }
            $out[] = ['date' => $d, 'label' => date('D', strtotime($d)), 'hours' => round($mins / 60, 1)];
        }
        return $out;
    }
}
