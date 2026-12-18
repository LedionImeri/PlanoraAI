<?php
// Integration tests against the real planora_ai database.
// Two temporary users are created and removed at the end (ON DELETE CASCADE).

$suffix = bin2hex(random_bytes(4));
$alice = User::create('Test Alice', "alice.$suffix@planora.test", 'Secret123', 'Europe/Tirane');
$bob   = User::create('Test Bob', "bob.$suffix@planora.test", 'Secret123', 'Europe/Tirane');

try {
    T::test('registration hashes the password and creates 5 default categories', function () use ($alice, $suffix) {
        $row = User::findByEmailWithHash("alice.$suffix@planora.test");
        T::true($row['password_hash'] !== 'Secret123' && password_verify('Secret123', $row['password_hash']));
        T::eq(5, count(Category::allForUser($alice)));
    });

    T::test('duplicate email is detected (case-insensitive)', function () use ($suffix) {
        T::true(User::emailExists("ALICE.$suffix@planora.test"));
    });

    T::test('task create / read / update / complete / delete', function () use ($alice) {
        [$data, $errors] = Task::validate($alice, ['title' => 'Write report', 'priority' => 'high', 'due_date' => '2030-01-10T12:00', 'estimated_minutes' => '90']);
        T::eq([], $errors);
        $id = Task::create($alice, $data);
        $t = Task::find($alice, $id);
        T::eq('Write report', $t['title']);
        T::eq('2030-01-10 12:00:00', $t['due_date']);

        $data['title'] = 'Write final report';
        Task::update($alice, $id, $data);
        T::eq('Write final report', Task::find($alice, $id)['title']);

        Task::setStatus($alice, $id, 'completed');
        T::true(Task::find($alice, $id)['completed_at'] !== null, 'completed_at set');
        Task::setStatus($alice, $id, 'todo');
        T::eq(null, Task::find($alice, $id)['completed_at'], 'completed_at cleared');

        Task::delete($alice, $id);
        T::eq(null, Task::find($alice, $id));
    });

    T::test('task validation rejects another user\'s category', function () use ($alice, $bob) {
        $bobCat = (int) Category::allForUser($bob)[0]['id'];
        [, $errors] = Task::validate($alice, ['title' => 'x', 'category_id' => (string) $bobCat]);
        T::true(isset($errors['category_id']));
    });

    T::test('authorization: a user cannot read, update or delete another user\'s task', function () use ($alice, $bob) {
        [$data] = Task::validate($alice, ['title' => 'Private task']);
        $id = Task::create($alice, $data);
        T::eq(null, Task::find($bob, $id), 'read');
        $data['title'] = 'Hacked';
        Task::update($bob, $id, $data);
        Task::delete($bob, $id);
        T::eq('Private task', Task::find($alice, $id)['title'], 'update/delete had no effect');
    });

    T::test('search and filters (status, priority, overdue, text)', function () use ($alice) {
        foreach ([['Alpha study', 'low', '2000-01-01T10:00'], ['Beta work', 'urgent', '2030-01-01T10:00'], ['Gamma 100% done', 'medium', null]] as [$title, $p, $due]) {
            [$d] = Task::validate($alice, ['title' => $title, 'priority' => $p, 'due_date' => $due]);
            Task::create($alice, $d);
        }
        T::eq(1, count(Task::search($alice, ['q' => 'beta'])));
        T::eq(1, count(Task::search($alice, ['priority' => 'urgent'])));
        T::eq(['Alpha study'], array_column(Task::search($alice, ['status' => 'overdue']), 'title'));
        T::eq(1, count(Task::search($alice, ['q' => '100%'])), 'LIKE wildcards are escaped');
        T::eq(2, count(Task::search($alice, ['due' => 'none'])), 'no deadline (Private task + Gamma)');
    });

    T::test('dashboard statistics are computed from real rows', function () use ($alice) {
        $s = StatsService::overview($alice);
        T::eq(4, $s['total']);           // Private task + 3 from the search test
        T::eq(1, $s['overdue']);
        T::eq(0, $s['completed']);
        T::eq(7, count(StatsService::completedPerDay($alice, 7)));
    });

    T::test('events: create, range query and conflict detection', function () use ($alice) {
        $base = ['task_id' => null, 'description' => null, 'location' => null, 'all_day' => 0, 'color' => '#6366F1'];
        $e1 = Event::create($alice, $base + ['title' => 'Lecture', 'start_at' => '2030-02-01 10:00:00', 'end_at' => '2030-02-01 12:00:00']);
        Event::create($alice, $base + ['title' => 'Lab', 'start_at' => '2030-02-01 12:00:00', 'end_at' => '2030-02-01 13:00:00']);
        T::eq(2, count(Event::between($alice, '2030-02-01 00:00:00', '2030-02-02 00:00:00')));
        $clash = ConflictDetector::forCandidate($alice, '2030-02-01 11:00:00', '2030-02-01 11:30:00');
        T::eq([$e1], array_map('intval', array_column($clash, 'id')));
        T::eq([], ConflictDetector::forUser($alice, '2030-02-01 00:00:00', '2030-02-02 00:00:00'));
    });

    T::test('all-day event validation normalises the end to the next midnight', function () use ($alice) {
        [$d, $errors] = Event::validate($alice, ['title' => 'Holiday', 'start_at' => '2030-03-01 00:00', 'end_at' => '2030-03-01 00:00', 'all_day' => 1, 'color' => '#10B981']);
        T::eq([], $errors);
        T::eq('2030-03-02 00:00:00', $d['end_at']);
    });

    T::test('AI schedule is stored with blocks and applied to the calendar', function () use ($alice) {
        $sid = Schedule::create($alice, ['type' => 'daily', 'start_date' => '2030-04-01', 'end_date' => '2030-04-01', 'title' => 'Plan', 'summary' => 's', 'tips' => null, 'model' => 'test'],
            [['task_id' => null, 'title' => 'Focus', 'start_at' => '2030-04-01 09:00:00', 'end_at' => '2030-04-01 10:00:00', 'notes' => null]]);
        $res = Schedule::apply($alice, $sid);
        T::eq(1, $res['created']);
        T::eq('applied', Schedule::find($alice, $sid)['status']);
        T::eq(0, Schedule::apply($alice, $sid)['created'], 'applying twice adds nothing');
        T::eq(1, count(Event::between($alice, '2030-04-01 00:00:00', '2030-04-02 00:00:00')));
    });

    T::test('notifications are de-duplicated', function () use ($alice) {
        Notification::push($alice, 'system', 'Hi', 'Once', null, 'k1');
        Notification::push($alice, 'system', 'Hi', 'Once', null, 'k1');
        T::eq(1, Notification::unreadCount($alice));
        Notification::markAllRead($alice);
        T::eq(0, Notification::unreadCount($alice));
    });

    T::test('conversations belong to one user', function () use ($alice, $bob) {
        $cid = Conversation::create($alice, 'Chat');
        Conversation::addMessage($cid, 'user', 'Hello');
        T::eq(1, count(Conversation::messages($cid)));
        T::eq(null, Conversation::find($bob, $cid));
    });
} finally {
    User::delete($alice);
    User::delete($bob);
}

T::test('deleting a user cascades to all their data', function () use ($alice) {
    T::eq(0, (int) Database::value('SELECT COUNT(*) FROM tasks WHERE user_id = ?', [$alice]));
    T::eq(0, (int) Database::value('SELECT COUNT(*) FROM categories WHERE user_id = ?', [$alice]));
    T::eq(0, (int) Database::value('SELECT COUNT(*) FROM ai_conversations WHERE user_id = ?', [$alice]));
});
