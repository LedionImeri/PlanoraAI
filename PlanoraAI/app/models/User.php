<?php
declare(strict_types=1);

final class User
{
    private const PUBLIC_COLUMNS = 'id, name, email, timezone, work_start, work_end, theme, bio, last_login_at, created_at, updated_at';

    public static function find(int $id): ?array
    {
        return Database::one('SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE id = ?', [$id]);
    }

    public static function findByEmailWithHash(string $email): ?array
    {
        return Database::one('SELECT id, password_hash FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    public static function emailExists(string $email, ?int $exceptId = null): bool
    {
        return (bool) Database::value(
            'SELECT 1 FROM users WHERE email = ? AND id <> ?',
            [mb_strtolower(trim($email)), $exceptId ?? 0]
        );
    }

    public static function create(string $name, string $email, string $password, string $timezone): int
    {
        return Database::transaction(static function () use ($name, $email, $password, $timezone) {
            $id = Database::insert(
                'INSERT INTO users (name, email, password_hash, timezone) VALUES (?, ?, ?, ?)',
                [trim($name), mb_strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT), $timezone]
            );
            Category::createDefaults($id);
            return $id;
        });
    }

    public static function updateProfile(int $id, array $d): void
    {
        Database::query(
            'UPDATE users SET name = ?, email = ?, timezone = ?, work_start = ?, work_end = ?, theme = ?, bio = ? WHERE id = ?',
            [trim($d['name']), mb_strtolower(trim($d['email'])), $d['timezone'], $d['work_start'], $d['work_end'], $d['theme'], $d['bio'] ?: null, $id]
        );
    }

    public static function setTheme(int $id, string $theme): void
    {
        Database::query('UPDATE users SET theme = ? WHERE id = ?', [$theme, $id]);
    }

    public static function verifyPassword(int $id, string $password): bool
    {
        $hash = Database::value('SELECT password_hash FROM users WHERE id = ?', [$id]);
        return is_string($hash) && password_verify($password, $hash);
    }

    public static function updatePassword(int $id, string $password): void
    {
        Database::query('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public static function delete(int $id): void
    {
        Database::query('DELETE FROM users WHERE id = ?', [$id]);   // children cascade
    }
}
