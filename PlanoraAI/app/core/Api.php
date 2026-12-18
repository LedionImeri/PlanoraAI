<?php
declare(strict_types=1);

/**
 * Helpers for JSON API endpoints in /api.
 */
final class Api
{
    /** Common setup: JSON output, auth check, CSRF check for writes, error trap. */
    public static function boot(): int
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        set_exception_handler(static function (Throwable $e): void {
            app_log('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
            $msg = config('app.env') === 'development' ? $e->getMessage() : 'Something went wrong. Please try again.';
            self::error($msg, 500);
        });

        if (!Auth::check()) {
            self::error('Your session has expired. Please sign in again.', 401);
        }
        if (self::method() !== 'GET' && !Csrf::check(Csrf::fromRequest())) {
            self::error('Security token mismatch. Refresh the page and try again.', 419);
        }
        return (int) Auth::id();
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** JSON body or form fields. */
    public static function input(): array
    {
        static $data = null;
        if ($data === null) {
            $raw = file_get_contents('php://input') ?: '';
            $json = json_decode($raw, true);
            $data = is_array($json) ? $json : $_POST;
        }
        return $data;
    }

    public static function ok(array $data = [], int $status = 200): never
    {
        http_response_code($status);
        echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, int $status = 400, array $extra = []): never
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function validation(array $errors): never
    {
        self::error(reset($errors) ?: 'Invalid input.', 422, ['errors' => $errors]);
    }

    public static function requireMethod(string ...$methods): void
    {
        if (!in_array(self::method(), $methods, true)) {
            self::error('Method not allowed.', 405);
        }
    }
}
