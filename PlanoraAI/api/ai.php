<?php
/**
 * Grok AI API (the browser never sees the xAI key; all calls go through here).
 *
 *   GET  ?action=status                 → is the key configured, model, usage
 *   GET  ?action=conversations          → chat list
 *   GET  ?action=messages&id=5          → messages of a conversation
 *   GET  ?action=schedules              → saved AI plans
 *   GET  ?action=schedule&id=5          → one plan with blocks
 *   POST {action:chat, message, conversation_id?}
 *   POST {action:rename_conversation|delete_conversation, id, title?}
 *   POST {action:generate_schedule, type:daily|weekly, date, notes?}
 *   POST {action:apply_schedule|delete_schedule, id}
 *   POST {action:insight, type:priorities|time|conflicts|productivity}
 *   POST {action:test}                  → live connectivity test
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$userId = Api::boot();
@set_time_limit(180);

/** Convert AI exceptions into clean JSON errors. */
$run = static function (callable $fn): never {
    try {
        Api::ok($fn());
    } catch (GrokException $e) {
        $status = match (true) {
            !GrokClient::isConfigured()                                      => 503,
            $e->httpStatus === 429                                           => 429,
            $e->httpStatus === 404 && $e->userMessage === 'Conversation not found.' => 404,
            default                                                          => 502,
        };
        Api::error($e->userMessage, $status, ['retry_after' => $e->retryAfter]);
    }
};

if (Api::method() === 'GET') {
    $action = (string) ($_GET['action'] ?? '');
    $id = (int) ($_GET['id'] ?? 0);
    switch ($action) {
        case 'status':
            Api::ok(['configured' => GrokClient::isConfigured(), 'model' => (new GrokClient())->model(), 'usage' => AiService::usage($userId)]);
        case 'conversations':
            Api::ok(['conversations' => Conversation::list($userId)]);
        case 'messages':
            $conv = Conversation::find($userId, $id);
            $conv ? Api::ok(['conversation' => $conv, 'messages' => Conversation::messages($id)]) : Api::error('Conversation not found.', 404);
        case 'schedules':
            Api::ok(['schedules' => Schedule::recent($userId)]);
        case 'schedule':
            $s = Schedule::find($userId, $id);
            $s ? Api::ok(['schedule' => $s]) : Api::error('Schedule not found.', 404);
        default:
            Api::error('Unknown action.', 400);
    }
}

Api::requireMethod('POST');
$in = Api::input();
$action = (string) ($in['action'] ?? '');
$id = (int) ($in['id'] ?? 0);
$ai = new AiService($userId);
// AI calls can take many seconds: release the session lock so other pages stay responsive.
session_write_close();

switch ($action) {
    case 'chat':
        $message = trim((string) ($in['message'] ?? ''));
        if ($message === '' || mb_strlen($message) > 4000) {
            Api::error('Write a message (max 4000 characters).', 422);
        }
        $cid = !empty($in['conversation_id']) ? (int) $in['conversation_id'] : null;
        $run(fn() => $ai->chat($cid, $message));

    case 'rename_conversation':
        if (!Conversation::find($userId, $id)) {
            Api::error('Conversation not found.', 404);
        }
        $title = trim((string) ($in['title'] ?? ''));
        if ($title === '') {
            Api::error('Title is required.', 422);
        }
        Conversation::rename($userId, $id, $title);
        Api::ok();

    case 'delete_conversation':
        if (!Conversation::find($userId, $id)) {
            Api::error('Conversation not found.', 404);
        }
        Conversation::delete($userId, $id);
        Api::ok();

    case 'generate_schedule':
        $v = new Validator($in);
        $v->required('date')->date('date')->in('type', ['daily', 'weekly'])->max('notes', 1000);
        if ($v->fails()) {
            Api::validation($v->errors());
        }
        $type = (string) ($in['type'] ?? 'daily');
        $date = (string) $in['date'];
        $lastDay = $type === 'weekly' ? date('Y-m-d', strtotime("$date +6 days")) : $date;
        if ($lastDay < today()) {
            Api::error('Choose today or a future date.', 422);
        }
        $run(fn() => ['schedule' => $ai->generateSchedule($type, $date, (string) ($in['notes'] ?? ''))]);

    case 'apply_schedule':
        if (!Schedule::find($userId, $id)) {
            Api::error('Schedule not found.', 404);
        }
        $result = Schedule::apply($userId, $id);
        Notification::push($userId, 'ai', 'AI plan added to calendar', $result['created'] . ' time blocks were added to your calendar.', 'calendar.php', null);
        Api::ok($result + ['schedule' => Schedule::find($userId, $id)]);

    case 'delete_schedule':
        if (!Schedule::find($userId, $id)) {
            Api::error('Schedule not found.', 404);
        }
        Schedule::delete($userId, $id);
        Api::ok();

    case 'insight':
        $type = (string) ($in['type'] ?? '');
        if (!in_array($type, AiService::INSIGHTS, true)) {
            Api::error('Unknown insight type.', 422);
        }
        $run(fn() => ['insight' => $ai->insight($type)]);

    case 'test':
        $run(function () use ($ai) {
            $client = new GrokClient();
            $res = $client->chat([['role' => 'user', 'content' => 'Reply with exactly: Planora AI connection OK']], ['max_tokens' => 20, 'temperature' => 0]);
            return ['reply' => trim($res['content']), 'model' => $res['model'], 'duration_ms' => $res['duration_ms']];
        });

    default:
        Api::error('Unknown action.', 400);
}
