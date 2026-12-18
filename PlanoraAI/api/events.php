<?php
/**
 * Calendar API
 *   GET  ?start=YYYY-MM-DD&end=YYYY-MM-DD → events + task deadlines + conflicts in range
 *   GET  ?id=5                            → one event
 *   POST {action:create|update|move|delete|check, …}
 *        create/update/move return 409 with the clashing events unless force=1.
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$userId = Api::boot();

if (Api::method() === 'GET') {
    if (isset($_GET['id'])) {
        $ev = Event::find($userId, (int) $_GET['id']);
        $ev ? Api::ok(['event' => $ev]) : Api::error('Event not found.', 404);
    }
    $v = new Validator($_GET);
    $v->required('start')->date('start')->required('end')->date('end');
    if ($v->fails()) {
        Api::validation($v->errors());
    }
    $start = $_GET['start'] . ' 00:00:00';
    $end = date('Y-m-d 00:00:00', strtotime($_GET['end'] . ' +1 day'));
    if ((strtotime($end) - strtotime($start)) > 62 * 86400) {
        Api::error('Range too large (max 62 days).', 422);
    }

    $events = Event::between($userId, $start, $end);
    $deadlines = Database::all(
        'SELECT t.id, t.title, t.due_date, t.priority, t.status, COALESCE(c.color, \'#94A3B8\') AS color
         FROM tasks t LEFT JOIN categories c ON c.id = t.category_id
         WHERE t.user_id = ? AND t.due_date >= ? AND t.due_date < ? ORDER BY t.due_date',
        [$userId, $start, $end]
    );
    $conflictIds = [];
    foreach (ConflictDetector::findAll($events) as $pair) {
        $conflictIds[(int) $pair['a']['id']] = true;
        $conflictIds[(int) $pair['b']['id']] = true;
    }
    Api::ok(['events' => $events, 'deadlines' => $deadlines, 'conflicts' => array_keys($conflictIds)]);
}

Api::requireMethod('POST');
$in = Api::input();
$action = (string) ($in['action'] ?? '');
$id = (int) ($in['id'] ?? 0);
$force = !empty($in['force']);

if (in_array($action, ['update', 'move', 'delete'], true) && !Event::find($userId, $id)) {
    Api::error('Event not found.', 404);
}

/** Stop with 409 if the block clashes with other events (unless forced). */
$guardConflicts = static function (string $start, string $end, ?int $ignore, bool $allDay) use ($userId, $force): void {
    if ($force || $allDay) {
        return;
    }
    $clashes = ConflictDetector::forCandidate($userId, $start, $end, $ignore);
    if ($clashes) {
        Api::error('This time overlaps with ' . count($clashes) . ' other event' . (count($clashes) > 1 ? 's' : '') . '.', 409, [
            'conflicts' => array_map(static fn($c) => ['id' => (int) $c['id'], 'title' => $c['title'], 'start_at' => $c['start_at'], 'end_at' => $c['end_at']], $clashes),
        ]);
    }
};

switch ($action) {
    case 'create':
    case 'update':
        [$data, $errors] = Event::validate($userId, $in);
        if ($errors) {
            Api::validation($errors);
        }
        $guardConflicts($data['start_at'], $data['end_at'], $action === 'update' ? $id : null, (bool) $data['all_day']);
        if ($action === 'create') {
            $id = Event::create($userId, $data);
            Api::ok(['event' => Event::find($userId, $id)], 201);
        }
        Event::update($userId, $id, $data);
        Api::ok(['event' => Event::find($userId, $id)]);

    case 'move':
        $start = Validator::parseDateTime((string) ($in['start_at'] ?? ''));
        $end = Validator::parseDateTime((string) ($in['end_at'] ?? ''));
        if (!$start || !$end || $end <= $start) {
            Api::error('Invalid time range.', 422);
        }
        $guardConflicts($start, $end, $id, false);
        Event::move($userId, $id, $start, $end);
        Api::ok(['event' => Event::find($userId, $id)]);

    case 'check':
        $start = Validator::parseDateTime((string) ($in['start_at'] ?? ''));
        $end = Validator::parseDateTime((string) ($in['end_at'] ?? ''));
        if (!$start || !$end || $end <= $start) {
            Api::error('Invalid time range.', 422);
        }
        Api::ok(['conflicts' => ConflictDetector::forCandidate($userId, $start, $end, $id ?: null)]);

    case 'delete':
        Event::delete($userId, $id);
        Api::ok();

    default:
        Api::error('Unknown action.', 400);
}
