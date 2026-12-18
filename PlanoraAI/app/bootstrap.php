<?php
/**
 * Application bootstrap: loaded first by every page and API endpoint.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_START', microtime(true));

$GLOBALS['config'] = require APP_ROOT . '/app/config/config.php';

// Simple class autoloader (no Composer required).
spl_autoload_register(static function (string $class): void {
    foreach (['core', 'models', 'services'] as $dir) {
        $file = APP_ROOT . "/app/$dir/$class.php";
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

require APP_ROOT . '/app/core/helpers.php';

// Errors: always logged, only shown in development.
error_reporting(E_ALL);
ini_set('display_errors', config('app.env') === 'development' ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');

date_default_timezone_set(config('app.timezone'));

// Security headers for every response.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

Session::start();

// Apply the signed-in user's timezone.
if (Auth::check()) {
    $tz = Auth::user()['timezone'] ?? '';
    if ($tz && in_array($tz, timezone_identifiers_list(), true)) {
        date_default_timezone_set($tz);
    }
}
