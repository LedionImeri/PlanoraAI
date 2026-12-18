<?php
/**
 * Tasks API
 *   GET  ?id=5                    → one task
 *   GET  ?q=&status=&priority=…   → filtered list
 *   POST {action:create|update|status|priority|delete, …}
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$userId = Api::boot();

if (Api::method() === 'GET') {
    if (isset($_GET['id'])) {
        $task = Task::find($userId, (int) $_GET['id']);
        $task ? Api::ok(['task' => $task]) : Api::error('Task not found.', 404);
    }
    Api::ok(['tasks' => Task::search($userId, $_GET)]);
}

Api::requireMethod('POST');
$in = Api::input();
$action = (string) ($in['action'] ?? '');
$id = (int) ($in['id'] ?? 0);

// Every action on an existing task must target one of the user's own tasks.
if ($action !== 'create' && !Task::find($userId, $id)) {
    Api::error('Task not found.', 404);
}

switch ($action) {
    case 'create':
        [$data, $errors] = Task::validate($userId, $in);
        if ($errors) {
            Api::validation($errors);
        }
        $newId = Task::create($userId, $data);
        Api::ok(['task' => Task::find($userId, $newId)], 201);

    case 'update':
        [$data, $errors] = Task::validate($userId, $in);
        if ($errors) {
            Api::validation($errors);
        }
        Task::update($userId, $id, $data);
        Api::ok(['task' => Task::find($userId, $id)]);

    case 'status':
        $status = (string) ($in['status'] ?? '');
        if (!in_array($status, Task::STATUSES, true)) {
            Api::error('Invalid status.', 422);
        }
        Task::setStatus($userId, $id, $status);
        Api::ok(['task' => Task::find($userId, $id), 'stats' => StatsService::overview($userId)]);

    case 'priority':
        $priority = (string) ($in['priority'] ?? '');
        if (!in_array($priority, Task::PRIORITIES, true)) {
            Api::error('Invalid priority.', 422);
        }
        Task::setPriority($userId, $id, $priority);
        Api::ok(['task' => Task::find($userId, $id)]);

    case 'delete':
        Task::delete($userId, $id);
        Api::ok();

    default:
        Api::error('Unknown action.', 400);
}
