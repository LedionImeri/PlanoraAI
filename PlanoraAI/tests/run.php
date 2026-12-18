<?php
/**
 * Planora AI test runner (no Composer / PHPUnit needed).
 *
 *   C:\xampp\php\php.exe tests\run.php
 *
 * Unit tests cover pure logic. Integration tests use the real planora_ai
 * database with a temporary user that is deleted afterwards.
 */
declare(strict_types=1);

$_SESSION = [];
require dirname(__DIR__) . '/app/bootstrap.php';

final class T
{
    public static int $pass = 0;
    public static array $fail = [];
    private static string $current = '';

    public static function test(string $name, callable $fn): void
    {
        self::$current = $name;
        try {
            $fn();
            echo "  \033[32m✔\033[0m $name\n";
        } catch (Throwable $e) {
            self::$fail[] = "$name: " . $e->getMessage();
            echo "  \033[31m✘ $name\033[0m\n    → " . $e->getMessage() . "\n";
        }
    }

    public static function eq(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
        self::$pass++;
    }

    public static function true(bool $cond, string $msg = 'condition is false'): void
    {
        self::eq(true, $cond, $msg);
    }

    public static function throws(callable $fn, string $class): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            self::true($e instanceof $class, 'expected ' . $class . ', got ' . get_class($e));
            return;
        }
        throw new RuntimeException("expected $class to be thrown");
    }
}

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    echo "\n" . basename($file, '.php') . "\n";
    require $file;
}

$failed = count(T::$fail);
echo "\n" . str_repeat('─', 50) . "\n";
echo $failed ? "\033[31m" : "\033[32m";
echo T::$pass . " assertions passed, $failed test(s) failed\033[0m\n";
exit($failed ? 1 : 0);
