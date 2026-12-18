<?php
declare(strict_types=1);

/**
 * Authentication: registration, login (with throttling), logout, guards.
 */
final class Auth
{
    private static ?array $user = null;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function user(): ?array
    {
        if (self::$user === null && self::id() !== null) {
            self::$user = User::find(self::id());
            if (self::$user === null) {           // account deleted meanwhile
                unset($_SESSION['user_id']);
            }
        }
        return self::$user;
    }

    public static function refresh(): void
    {
        self::$user = null;
    }

    /** Guard for pages: redirect guests to the login page. */
    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            flash('info', 'Please sign in to continue.');
            redirect('login.php');
        }
        return $user;
    }

    public static function requireGuest(): void
    {
        if (self::check()) {
            redirect('dashboard.php');
        }
    }

    /**
     * @return array{ok:bool, error?:string}
     */
    public static function attempt(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        if (self::isLockedOut($email)) {
            $mins = (int) config('security.login_window_minutes');
            return ['ok' => false, 'error' => "Too many failed attempts. Try again in $mins minutes."];
        }

        $row = User::findByEmailWithHash($email);
        // Always run password_verify to keep response time similar for unknown emails.
        $hash = $row['password_hash'] ?? '$2y$12$rTzjDDBD3RQfFZ20zZ95xukBm.JL4CXyQHOVVJsUfgsGQJQWKrgj2';
        $valid = password_verify($password, $hash) && $row !== null;

        self::recordAttempt($email, $valid);
        if (!$valid) {
            return ['ok' => false, 'error' => 'Incorrect email or password.'];
        }

        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            User::updatePassword((int) $row['id'], $password);
        }
        self::login((int) $row['id']);
        return ['ok' => true];
    }

    public static function login(int $userId): void
    {
        Session::regenerate();                 // prevent session fixation
        $_SESSION['user_id'] = $userId;
        $_SESSION['_last_activity'] = time();
        unset($_SESSION['_csrf']);             // fresh CSRF token for the new session
        Database::query('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $userId]);
        self::$user = null;
    }

    public static function logout(): void
    {
        self::$user = null;
        Session::destroy();
    }

    private static function isLockedOut(string $email): bool
    {
        $max = (int) config('security.login_max_attempts');
        $win = (int) config('security.login_window_minutes');
        $row = Database::one(
            'SELECT SUM(email = ?) AS by_email, SUM(ip_address = ?) AS by_ip
             FROM login_attempts
             WHERE success = 0 AND created_at > (NOW() - INTERVAL ? MINUTE)',
            [$email, client_ip(), $win]
        );
        // Per account limit, plus a looser per-IP limit against password spraying.
        return (int) ($row['by_email'] ?? 0) >= $max || (int) ($row['by_ip'] ?? 0) >= $max * 4;
    }

    private static function recordAttempt(string $email, bool $success): void
    {
        Database::query('INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?)', [$email, client_ip(), $success ? 1 : 0]);
        if ($success) {
            // A successful login clears earlier failures for this email.
            Database::query('DELETE FROM login_attempts WHERE email = ? AND success = 0', [$email]);
        }
    }
}
