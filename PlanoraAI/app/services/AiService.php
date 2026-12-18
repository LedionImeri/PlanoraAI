<?php
declare(strict_types=1);

/**
 * All AI features of Planora. Every feature sends the user's REAL tasks,
 * events and working hours to Grok as context, validates the answer and
 * logs the request in ai_requests.
 */
final class AiService
{
    private GrokClient $grok;

    public function __construct(private int $userId, ?GrokClient $client = null)
    {
        $this->grok = $client ?? new GrokClient();
        $this->nowLabel = date("Y-m-d H:i (l)");
    }

    // ------------------------------------------------------------------
    // 7. Chatbot
    // ------------------------------------------------------------------

    /** @return array{conversation_id:int, message:array, title:string} */
    public function chat(?int $conversationId, string $text): array
    {
        $text = trim($text);
        if ($conversationId) {
            $conv = Conversation::find($this->userId, $conversationId);
            if (!$conv) {
                throw new GrokException('Conversation not found', 404, 'Conversation not found.');
            }
        } else {
            $title = mb_strimwidth(preg_replace('/\s+/', ' ', $text), 0, 60, '…');
            $conversationId = Conversation::create($this->userId, $title);
            $conv = Conversation::find($this->userId, $conversationId);
        }

        $history = Conversation::history($conversationId, 16);
        Conversation::addMessage($conversationId, 'user', $text);

        $messages = [['role' => 'system', 'content' => $this->chatSystemPrompt()]];
        foreach ($history as $m) {
            $messages[] = ['role' => $m['role'], 'content' => $m['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $text];

        $res = $this->call('chat', $messages, ['temperature' => 0.6, 'max_tokens' => 1800]);
        $id = Conversation::addMessage($conversationId, 'assistant', $res['content'], $res['model'], $res['usage']);

        return [
            'conversation_id' => $conversationId,
            'title'           => $conv['title'],
            'message'         => ['id' => $id, 'role' => 'assistant', 'content' => $res['content'], 'model' => $res['model'], 'created_at' => now()],
        ];
    }

    private function chatSystemPrompt(): string
    {
        $from = today() . ' 00:00:00';
        $to = date('Y-m-d 00:00:00', strtotime('+8 days'));
        return "You are Planora, the AI planning assistant inside the Planora AI web app (powered by Grok).\n"
            . "Help the user plan their time, prioritise tasks and stay productive. Be concise, practical and friendly.\n"
            . "Use Markdown (short paragraphs, bullet lists, **bold**). Refer to tasks by their exact titles.\n"
            . "Base every answer on the user's real data below. If something is not in the data, say so instead of inventing it.\n"
            . "You cannot modify data yourself; tell the user which page to use (Tasks, Calendar, or the AI Planner tab to generate and apply schedules).\n\n"
            . $this->contextBlock($from, $to);
    }

    // ------------------------------------------------------------------
    // 1 + 2. Daily schedule and weekly plan
    // ------------------------------------------------------------------

    public function generateSchedule(string $type, string $startDate, string $notes = ''): array
    {
        $type = $type === 'weekly' ? 'weekly' : 'daily';
        $days = $type === 'weekly' ? 7 : 1;
        $endDate = date('Y-m-d', strtotime("$startDate +" . ($days - 1) . ' days'));
        $from = "$startDate 00:00:00";
        $to = date('Y-m-d 00:00:00', strtotime("$endDate +1 day"));
        $user = Auth::user() ?? User::find($this->userId);

        $schema = '{"title": string, "summary": string (2-4 sentences), '
            . '"blocks": [{"date": "YYYY-MM-DD", "start": "HH:MM", "end": "HH:MM", "task_id": number|null, "title": string, "notes": string}], '
            . '"unscheduled": [{"task_id": number, "reason": string}], "tips": [string]}';

        $rules = "Rules:\n"
            . "- Only schedule between " . substr($user['work_start'], 0, 5) . " and " . substr($user['work_end'], 0, 5) . " on dates $startDate to $endDate.\n"
            . "- Never overlap the existing calendar events listed in the context; plan around them.\n"
            . "- Never schedule anything before the current time ($this->nowLabel).\n"
            . "- Use task_id from the context for task work blocks; use null for breaks, lunch or review blocks.\n"
            . "- Respect deadlines (urgent/overdue first), priorities and estimated_minutes (default 60 if missing). Split long tasks into blocks of 25–120 minutes.\n"
            . "- Include short breaks and a lunch break when the day is long. Do not exceed the available time; list tasks that do not fit under unscheduled.\n"
            . ($type === 'weekly' ? "- Spread work across the week, keep some buffer each day, and front-load tasks whose deadlines fall in this week.\n" : '')
            . "- Reply with JSON only, matching this schema: $schema";

        $messages = [
            ['role' => 'system', 'content' => "You are an expert productivity planner. You build realistic, conflict-free schedules.\n$rules"],
            ['role' => 'user', 'content' => "Create my " . ($type === 'weekly' ? "weekly plan starting $startDate" : "daily schedule for $startDate") . ".\n"
                . ($notes !== '' ? "My extra instructions: " . mb_substr($notes, 0, 1000) . "\n" : '')
                . "\n" . $this->contextBlock($from, $to)],
        ];

        $res = $this->call($type . '_schedule', $messages, ['json' => true, 'temperature' => 0.3]);
        $data = self::decodeJson($res['content']);

        [$items, $warnings] = $this->sanitizeBlocks($data['blocks'] ?? [], $startDate, $endDate, $from, $to);
        if (!$items) {
            throw new GrokException('No valid blocks', 0, 'Grok could not produce a valid schedule for that period. Add some open tasks or change the date and try again.');
        }

        $taskTitles = array_column(Task::openForPlanning($this->userId, 200), 'title', 'id');
        $unscheduled = [];
        foreach ((array) ($data['unscheduled'] ?? []) as $u) {
            $tid = (int) ($u['task_id'] ?? 0);
            if (isset($taskTitles[$tid])) {
                $unscheduled[] = '“' . $taskTitles[$tid] . '”: ' . mb_substr((string) ($u['reason'] ?? ''), 0, 200);
            }
        }
        $tips = array_slice(array_map(static fn($t) => mb_substr((string) $t, 0, 300), (array) ($data['tips'] ?? [])), 0, 6);
        $tipsText = implode("\n", array_merge($tips, $unscheduled ? array_merge(['Not scheduled:'], $unscheduled) : [], $warnings));

        $id = Schedule::create($this->userId, [
            'type'       => $type,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'title'      => mb_substr((string) ($data['title'] ?? ($type === 'weekly' ? 'Weekly plan' : 'Daily schedule')), 0, 160),
            'summary'    => mb_substr((string) ($data['summary'] ?? ''), 0, 2000),
            'tips'       => $tipsText,
            'model'      => $res['model'],
        ], $items);

        return Schedule::find($this->userId, $id);
    }

    /** Validate AI blocks: dates in range, sane times, owned tasks, no clashes with events. */
    private function sanitizeBlocks(array $blocks, string $startDate, string $endDate, string $from, string $to): array
    {
        $owned = array_flip(Task::ownedIds($this->userId));
        $events = Event::between($this->userId, $from, $to);
        $items = [];
        $warnings = [];
        $nowTs = time();
        foreach (array_slice($blocks, 0, 120) as $b) {
            $date = (string) ($b['date'] ?? $startDate);
            $start = Validator::parseDateTime($date . ' ' . ($b['start'] ?? ''));
            $end = Validator::parseDateTime($date . ' ' . ($b['end'] ?? ''));
            if (!$start || !$end || $date < $startDate || $date > $endDate || $end <= $start) {
                continue;
            }
            if (strtotime($end) <= $nowTs) {
                continue;   // in the past
            }
            $taskId = isset($b['task_id']) && is_numeric($b['task_id']) && isset($owned[(int) $b['task_id']]) ? (int) $b['task_id'] : null;
            $title = trim((string) ($b['title'] ?? '')) ?: 'Focus block';
            $clash = ConflictDetector::conflictsWith($start, $end, $events);
            if ($clash) {
                $warnings[] = 'Skipped “' . $title . '” (' . substr($start, 11, 5) . ') because it overlapped “' . $clash[0]['title'] . '”.';
                continue;
            }
            foreach ($items as $it) {
                if (ConflictDetector::overlaps($start, $end, $it['start_at'], $it['end_at'])) {
                    $warnings[] = 'Skipped overlapping block “' . $title . '” at ' . substr($start, 11, 5) . '.';
                    continue 2;
                }
            }
            $items[] = [
                'task_id'  => $taskId,
                'title'    => mb_substr($title, 0, 160),
                'start_at' => $start,
                'end_at'   => $end,
                'notes'    => mb_substr(trim((string) ($b['notes'] ?? '')), 0, 255) ?: null,
            ];
        }
        usort($items, static fn($a, $b) => strcmp($a['start_at'], $b['start_at']));
        return [$items, $warnings];
    }

    // ------------------------------------------------------------------
    // 3–6. Insights
    // ------------------------------------------------------------------

    public const INSIGHTS = ['priorities', 'time', 'conflicts', 'productivity'];

    public function insight(string $type): array
    {
        if (!in_array($type, self::INSIGHTS, true)) {
            throw new InvalidArgumentException('Unknown insight type');
        }
        $from = today() . ' 00:00:00';
        $to = date('Y-m-d 00:00:00', strtotime('+14 days'));
        $context = $this->contextBlock($from, $to, $type === 'productivity');

        [$task, $schema] = match ($type) {
            'priorities' => [
                'Analyse the priorities of my open tasks. Rank them by what I should do first, considering deadlines, current priority, estimated effort and dependencies implied by titles. Suggest a better priority where the current one looks wrong.',
                '{"summary": string, "tasks": [{"task_id": number, "rank": number, "current_priority": "low|medium|high|urgent", "suggested_priority": "low|medium|high|urgent", "reason": string}]}',
            ],
            'time' => [
                'Recommend how I should allocate my working time over the next 7 days across my open tasks. Give minutes per task and the best time of day for each, based on my working hours, deadlines and existing events.',
                '{"summary": string, "available_hours": number, "required_hours": number, "allocations": [{"task_id": number, "recommended_minutes": number, "best_time": string, "day": "YYYY-MM-DD", "reason": string}], "category_split": [{"category": string, "percent": number}]}',
            ],
            'conflicts' => [
                'Review my calendar and deadlines for the next 14 days. The "detected_conflicts" list contains overlapping events found by the system. Explain each conflict and how to resolve it, and identify other risks: deadlines without enough scheduled time, overloaded days, tasks due before their start date.',
                '{"summary": string, "resolutions": [{"conflict": string, "suggestion": string}], "risks": [{"title": string, "detail": string, "severity": "low|medium|high"}]}',
            ],
            'productivity' => [
                'Analyse my productivity statistics and task habits. Give a score from 0 to 100, what I do well, and concrete improvements I can apply this week.',
                '{"score": number, "summary": string, "strengths": [string], "improvements": [{"title": string, "detail": string}], "habits": [string]}',
            ],
        };

        $messages = [
            ['role' => 'system', 'content' => "You are an expert productivity coach inside the Planora AI app. Use only the user's real data. Refer to tasks by task_id. Reply with JSON only, matching this schema: $schema"],
            ['role' => 'user', 'content' => $task . "\n\n" . $context],
        ];
        $res = $this->call('insight_' . $type, $messages, ['json' => true, 'temperature' => 0.3]);
        $data = self::decodeJson($res['content']);

        // Attach real task titles and drop task ids that are not the user's.
        $titles = array_column(Database::all('SELECT id, title FROM tasks WHERE user_id = ?', [$this->userId]), 'title', 'id');
        foreach (['tasks', 'allocations'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $data[$key] = array_values(array_filter(array_map(static function ($r) use ($titles) {
                    $id = (int) ($r['task_id'] ?? 0);
                    return isset($titles[$id]) ? ['task_id' => $id, 'title' => $titles[$id]] + $r : null;
                }, $data[$key])));
            }
        }
        if ($type === 'conflicts') {
            $data['detected'] = array_map(static fn($p) => [
                'a' => $p['a']['title'], 'b' => $p['b']['title'], 'start' => $p['b']['start_at'], 'overlap_minutes' => $p['overlap_minutes'],
            ], ConflictDetector::forUser($this->userId, $from, $to));
        }
        return ['type' => $type, 'model' => $res['model'], 'generated_at' => now(), 'data' => $data];
    }

    // ------------------------------------------------------------------
    // Shared plumbing
    // ------------------------------------------------------------------

    private string $nowLabel = '';

    /** Compact JSON context with the user's real data. */
    private function contextBlock(string $from, string $to, bool $withStats = true): string
    {
        $user = Auth::user() ?? User::find($this->userId);
        $tasks = array_map(static fn($t) => array_filter([
            'task_id'   => (int) $t['id'],
            'title'     => $t['title'],
            'priority'  => $t['priority'],
            'status'    => $t['status'],
            'category'  => $t['category'],
            'start'     => $t['start_date'] ? substr($t['start_date'], 0, 16) : null,
            'deadline'  => $t['due_date'] ? substr($t['due_date'], 0, 16) : null,
            'overdue'   => $t['due_date'] && $t['due_date'] < now() ? true : null,
            'estimated_minutes' => $t['estimated_minutes'] ? (int) $t['estimated_minutes'] : null,
            'notes'     => $t['description'] ? mb_strimwidth($t['description'], 0, 160, '…') : null,
        ], static fn($v) => $v !== null), Task::openForPlanning($this->userId, 60));

        $events = array_map(static fn($e) => array_filter([
            'title' => $e['title'],
            'start' => substr($e['start_at'], 0, 16),
            'end'   => substr($e['end_at'], 0, 16),
            'all_day' => $e['all_day'] ? true : null,
            'task_id' => $e['task_id'] ? (int) $e['task_id'] : null,
        ], static fn($v) => $v !== null), array_slice(Event::between($this->userId, $from, $to), 0, 120));

        $ctx = [
            'now'           => $this->nowLabel,
            'user'          => ['name' => $user['name'], 'timezone' => $user['timezone'], 'working_hours' => substr($user['work_start'], 0, 5) . '-' . substr($user['work_end'], 0, 5)],
            'open_tasks'    => $tasks,
            'calendar_events' => ['range' => substr($from, 0, 10) . ' to ' . date('Y-m-d', strtotime($to) - 1), 'items' => $events],
            'detected_conflicts' => array_map(static fn($p) => $p['a']['title'] . ' overlaps ' . $p['b']['title'] . ' on ' . substr($p['b']['start_at'], 0, 16) . ' (' . $p['overlap_minutes'] . ' min)', ConflictDetector::forUser($this->userId, $from, $to)),
        ];
        if ($withStats) {
            $ctx['stats'] = StatsService::overview($this->userId);
            $ctx['completed_per_day_last_14'] = array_column(StatsService::completedPerDay($this->userId, 14), 'count', 'date');
            $ctx['by_category'] = StatsService::byCategory($this->userId);
        }
        return "USER DATA (JSON):\n" . json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Run a Grok call with rate limiting and request logging. */
    private function call(string $feature, array $messages, array $options = []): array
    {
        if (!GrokClient::isConfigured()) {
            throw new GrokException('Missing API key', 0, 'The Grok API key is not configured. Add it to app/config/config.local.php (see README).');
        }
        $limit = (int) config('grok.rate_limit_per_hour');
        $used = (int) Database::value('SELECT COUNT(*) FROM ai_requests WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [$this->userId]);
        if ($limit > 0 && $used >= $limit) {
            throw new GrokException('App rate limit', 429, "You reached the limit of $limit AI requests per hour. Please try again later.");
        }

        $t0 = microtime(true);
        try {
            $res = $this->grok->chat($messages, $options);
            $this->log($feature, $res['model'], true, 200, (int) round((microtime(true) - $t0) * 1000), (int) ($res['usage']['total_tokens'] ?? 0), null);
            return $res;
        } catch (GrokException $e) {
            $this->log($feature, $this->grok->model(), false, $e->httpStatus ?: null, (int) round((microtime(true) - $t0) * 1000), null, mb_substr($e->getMessage(), 0, 255));
            app_log('error', 'Grok request failed', ['feature' => $feature, 'status' => $e->httpStatus, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function log(string $feature, ?string $model, bool $ok, ?int $status, int $ms, ?int $tokens, ?string $error): void
    {
        Database::query(
            'INSERT INTO ai_requests (user_id, feature, model, success, http_status, duration_ms, total_tokens, error) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->userId, $feature, $model, $ok ? 1 : 0, $status, $ms, $tokens, $error]
        );
    }

    /** Parse a JSON object from a model reply (tolerates ```json fences). */
    public static function decodeJson(string $content): array
    {
        $s = trim($content);
        $s = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $s);
        $data = json_decode($s, true);
        if (!is_array($data)) {
            $a = strpos($s, '{');
            $b = strrpos($s, '}');
            if ($a !== false && $b !== false && $b > $a) {
                $data = json_decode(substr($s, $a, $b - $a + 1), true);
            }
        }
        if (!is_array($data)) {
            throw new GrokException('Invalid JSON from model', 0, 'Grok returned an answer in an unexpected format. Please try again.');
        }
        return $data;
    }

    /** Usage figures for the profile page. */
    public static function usage(int $userId): array
    {
        return Database::one(
            'SELECT COUNT(*) AS requests, COALESCE(SUM(success), 0) AS successful, COALESCE(SUM(total_tokens), 0) AS tokens,
                    COALESCE(ROUND(AVG(CASE WHEN success = 1 THEN duration_ms END)), 0) AS avg_ms
             FROM ai_requests WHERE user_id = ?',
            [$userId]
        ) ?? [];
    }
}
