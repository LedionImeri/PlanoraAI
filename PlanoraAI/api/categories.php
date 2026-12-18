<?php
/**
 * Categories API
 *   GET                         → list with task counts
 *   POST {action:create|update|delete, id, name, color}
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$userId = Api::boot();

if (Api::method() === 'GET') {
    Api::ok(['categories' => Category::allForUser($userId)]);
}

Api::requireMethod('POST');
$in = Api::input();
$action = (string) ($in['action'] ?? '');
$id = (int) ($in['id'] ?? 0);

if (in_array($action, ['update', 'delete'], true) && !Category::find($userId, $id)) {
    Api::error('Category not found.', 404);
}

if ($action === 'create' || $action === 'update') {
    $v = new Validator($in);
    $v->required('name')->max('name', 60)->required('color', 'Colour')->color('color');
    if (!$v->fails() && Category::nameTaken($userId, (string) $v->value('name'), $id)) {
        $v->custom(false, 'name', 'You already have a category with this name.');
    }
    if ($v->fails()) {
        Api::validation($v->errors());
    }
    if ($action === 'create') {
        $id = Category::create($userId, (string) $v->value('name'), (string) $v->value('color'));
        Api::ok(['category' => Category::find($userId, $id)], 201);
    }
    Category::update($userId, $id, (string) $v->value('name'), (string) $v->value('color'));
    Api::ok(['category' => Category::find($userId, $id)]);
}

if ($action === 'delete') {
    Category::delete($userId, $id);   // tasks keep existing (category_id → NULL)
    Api::ok();
}

Api::error('Unknown action.', 400);
