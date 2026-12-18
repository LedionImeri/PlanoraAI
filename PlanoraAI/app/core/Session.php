<?php
declare(strict_types=1);

/**
 * Hardened PHP session handling.
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        session_name(config('app.session_name'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => base_path() . '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        // Idle timeout.
        $now = time();
        $last = $_SESSION['_last_activity'] ?? $now;
        if (isset($_SESSION['user_id']) && ($now - $last) > (int) config('app.session_lifetime')) {
            self::destroy();
            session_start();
            $_SESSION['_flash'][] = ['type' => 'info', 'message' => 'Your session expired. Please sign in again.'];
        }
        $_SESSION['_last_activity'] = $now;

        // Bind the session to the browser to make stolen cookies less useful.
        $fp = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        if (isset($_SESSION['user_id'], $_SESSION['_fp']) && !hash_equals($_SESSION['_fp'], $fp)) {
            self::destroy();
            session_start();
        }
        $_SESSION['_fp'] = $fp;
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'],
            'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?? 'Lax',
        ]);
        session_destroy();
    }
}
