<?php
/**
 * Main configuration. Do NOT put secrets here: this file is committed to Git.
 * Secrets (Grok API key, DB password) go in app/config/config.local.php,
 * which is ignored by Git. Copy config.local.example.php to create it.
 */
declare(strict_types=1);

$config = [
    'app' => [
        'name'     => 'Planora AI',
        'env'      => 'development',          // 'production' hides error details
        'timezone' => 'Europe/Tirane',        // default for new users / guests
        'session_name'     => 'planora_sid',
        'session_lifetime' => 7200,           // seconds of inactivity before logout
    ],
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'planora_ai',
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
    'grok' => [
        'api_key'  => '',                     // set in config.local.php or env XAI_API_KEY
        'base_url' => 'https://api.x.ai/v1',
        'model'    => 'grok-4.3',             // any model listed at docs.x.ai/developers/models
        // Tried in order if the configured model is unavailable for the key.
        'fallback_models' => ['grok-4.7', 'grok-4.6', 'grok-4.5', 'grok-4.20-0309-non-reasoning'],
        'timeout'  => 90,                     // seconds
        'temperature' => 0.4,
        'max_tokens'  => 4000,
        'rate_limit_per_hour' => 60,          // app-side limit per user
        'verify_ssl' => true,
        'ca_bundle'  => '',                   // optional path to cacert.pem if cURL cannot verify SSL
    ],
    'security' => [
        'login_max_attempts'   => 5,          // failed attempts…
        'login_window_minutes' => 15,         // …within this window lock the login
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $overrides = require $local;
    if (is_array($overrides)) {
        $config = array_replace_recursive($config, $overrides);
    }
}

// Environment variables win over files (useful on servers / CI).
if (getenv('XAI_API_KEY')) {
    $config['grok']['api_key'] = getenv('XAI_API_KEY');
}
if (getenv('PLANORA_DB_PASSWORD') !== false) {
    $config['db']['password'] = getenv('PLANORA_DB_PASSWORD');
}

return $config;
