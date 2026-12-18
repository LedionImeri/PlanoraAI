<?php
declare(strict_types=1);

/**
 * CSRF protection (synchronizer token pattern).
 * Forms send the token in the "_csrf" field; fetch() calls send it in the
 * "X-CSRF-Token" header.
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function check(?string $token): bool
    {
        return is_string($token) && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $token);
    }

    /** Token from the current request (form field or header). */
    public static function fromRequest(): ?string
    {
        return $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    }

    /** For HTML form posts: stop with 419 on a bad token. */
    public static function verifyForm(): void
    {
        if (!self::check(self::fromRequest())) {
            http_response_code(419);
            flash('error', 'Your form expired. Please try again.');
            // Back to the same page (path only, so no open redirect).
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: url('');
            header('Location: ' . $path);
            exit;
        }
    }
}
