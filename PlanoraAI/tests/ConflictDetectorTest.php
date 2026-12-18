<?php
// Unit tests: ConflictDetector (scheduling conflict detection).

$ev = static fn(int $id, string $s, string $e, int $allDay = 0) => ['id' => $id, 'title' => "E$id", 'start_at' => "2026-12-18 $s:00", 'end_at' => "2026-12-18 $e:00", 'all_day' => $allDay];

T::test('overlapping blocks are detected', function () {
    T::true(ConflictDetector::overlaps('2026-12-18 10:00', '2026-12-18 12:00', '2026-12-18 11:00', '2026-12-18 13:00'));
});

T::test('touching blocks (10–11 and 11–12) do not conflict', function () {
    T::true(!ConflictDetector::overlaps('2026-12-18 10:00', '2026-12-18 11:00', '2026-12-18 11:00', '2026-12-18 12:00'));
});

T::test('a block contained inside another conflicts', function () {
    T::true(ConflictDetector::overlaps('2026-12-18 09:00', '2026-12-18 17:00', '2026-12-18 12:00', '2026-12-18 12:30'));
});

T::test('conflictsWith ignores all-day events and the edited event itself', function () use ($ev) {
    $existing = [$ev(1, '10:00', '11:00'), $ev(2, '00:00', '23:59', 1), $ev(3, '10:30', '11:30')];
    $c = ConflictDetector::conflictsWith('2026-12-18 10:15:00', '2026-12-18 10:45:00', $existing, 3);
    T::eq([1], array_column($c, 'id'));
});

T::test('findAll returns every overlapping pair with overlap minutes', function () use ($ev) {
    $pairs = ConflictDetector::findAll([$ev(1, '09:00', '10:00'), $ev(2, '09:30', '11:00'), $ev(3, '10:30', '12:00'), $ev(4, '13:00', '14:00')]);
    T::eq(2, count($pairs));
    T::eq([1, 2], [$pairs[0]['a']['id'], $pairs[0]['b']['id']]);
    T::eq(30, $pairs[0]['overlap_minutes']);
    T::eq([2, 3], [$pairs[1]['a']['id'], $pairs[1]['b']['id']]);
});

T::test('findAll on an empty or conflict-free list returns nothing', function () use ($ev) {
    T::eq([], ConflictDetector::findAll([]));
    T::eq([], ConflictDetector::findAll([$ev(1, '09:00', '10:00'), $ev(2, '10:00', '11:00')]));
});
