<?php
/**
 * Profile API (small actions used from JavaScript).
 *   POST {action:theme, theme:light|dark|system}
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$userId = Api::boot();
Api::requireMethod('POST');
$in = Api::input();

if (($in['action'] ?? '') === 'theme') {
    $theme = (string) ($in['theme'] ?? '');
    if (!in_array($theme, ['light', 'dark', 'system'], true)) {
        Api::error('Invalid theme.', 422);
    }
    User::setTheme($userId, $theme);
    Api::ok(['theme' => $theme]);
}

Api::error('Unknown action.', 400);
