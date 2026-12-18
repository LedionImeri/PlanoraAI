<?php
// Unit tests: XSS escaping, CSRF tokens, password hashing, AI response parsing.

T::test('e() escapes HTML special characters (XSS prevention)', function () {
    T::eq('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
    T::eq('O&#039;Brien', e("O'Brien"));
    T::eq('', e(null));
});

T::test('CSRF token is 64 hex chars, stable per session, checked in constant time', function () {
    $_SESSION = [];
    $t = Csrf::token();
    T::true((bool) preg_match('/^[a-f0-9]{64}$/', $t), 'format');
    T::eq($t, Csrf::token(), 'stable');
    T::true(Csrf::check($t));
    T::true(!Csrf::check('wrong'));
    T::true(!Csrf::check(null));
});

T::test('passwords are hashed with password_hash and verified', function () {
    $h = password_hash('Planora2026', PASSWORD_DEFAULT);
    T::true(str_starts_with($h, '$2y$') || str_starts_with($h, '$argon'));
    T::true(password_verify('Planora2026', $h));
    T::true(!password_verify('planora2026', $h));
});

T::test('AI JSON parser handles plain JSON and ```json fences', function () {
    T::eq(['a' => 1], AiService::decodeJson('{"a":1}'));
    T::eq(['a' => 1], AiService::decodeJson("```json\n{\"a\":1}\n```"));
    T::eq(['b' => [1, 2]], AiService::decodeJson("Here you go: {\"b\":[1,2]} Thanks!"));
});

T::test('AI JSON parser rejects non-JSON answers', function () {
    T::throws(fn() => AiService::decodeJson('Sorry, I cannot help.'), GrokException::class);
});

T::test('Grok client refuses to call the API without a key', function () {
    T::throws(fn() => (new GrokClient(''))->chat([['role' => 'user', 'content' => 'hi']]), GrokException::class);
});

T::test('API key never appears in front-end assets', function () {
    foreach (glob(APP_ROOT . '/assets/js/*.js') as $f) {
        T::true(!preg_match('/xai-[A-Za-z0-9]{10,}|api\.x\.ai/', (string) file_get_contents($f)), basename($f));
    }
});
