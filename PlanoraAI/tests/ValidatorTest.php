<?php
// Unit tests: Validator (input validation rules).

T::test('required field missing produces an error', function () {
    $v = (new Validator(['title' => '  ']))->required('title');
    T::true($v->fails());
    T::eq('Title is required.', $v->errors()['title']);
});

T::test('valid email passes, invalid email fails', function () {
    T::true(!(new Validator(['email' => 'ana@uni.edu']))->email('email')->fails());
    T::true((new Validator(['email' => 'ana@']))->email('email')->fails());
});

T::test('min / max length are enforced (multibyte safe)', function () {
    T::true((new Validator(['p' => 'abc']))->min('p', 8)->fails());
    T::true(!(new Validator(['n' => 'ëëëë']))->max('n', 4)->fails());
    T::true((new Validator(['n' => 'ëëëëë']))->max('n', 4)->fails());
});

T::test('enum values are whitelisted', function () {
    T::true(!(new Validator(['priority' => 'high']))->in('priority', Task::PRIORITIES)->fails());
    T::true((new Validator(['priority' => 'critical']))->in('priority', Task::PRIORITIES)->fails());
});

T::test('integer range validation', function () {
    T::true(!(new Validator(['m' => '60']))->integer('m', 5, 1440)->fails());
    T::true((new Validator(['m' => '2']))->integer('m', 5, 1440)->fails());
    T::true((new Validator(['m' => '1.5']))->integer('m', 5, 1440)->fails());
});

T::test('datetime parsing accepts HTML input formats', function () {
    T::eq('2026-12-18 09:30:00', Validator::parseDateTime('2026-12-18T09:30'));
    T::eq('2026-12-18 09:30:00', Validator::parseDateTime('2026-12-18 09:30'));
    T::eq('2026-12-18 00:00:00', Validator::parseDateTime('2026-12-18'));
    T::eq(null, Validator::parseDateTime('2026-02-30 10:00'));
    T::eq(null, Validator::parseDateTime('not a date'));
});

T::test('before() rejects an end that is not after the start', function () {
    $v = (new Validator(['a' => '2026-12-18 10:00', 'b' => '2026-12-18 10:00']))->before('a', 'b', 'bad');
    T::true($v->fails());
    $v = (new Validator(['a' => '2026-12-18 10:00', 'b' => '2026-12-18 11:00']))->before('a', 'b', 'bad');
    T::true(!$v->fails());
});

T::test('time and colour formats', function () {
    T::true(!(new Validator(['t' => '09:00']))->time('t')->fails());
    T::true((new Validator(['t' => '24:00']))->time('t')->fails());
    T::true(!(new Validator(['c' => '#6366F1']))->color('c')->fails());
    T::true((new Validator(['c' => 'red']))->color('c')->fails());
});
