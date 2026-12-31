<?php

// Build app_url from the current request so the app works from localhost,
// the LAN, or a Cloudflare Tunnel URL. Only the path is taken from APP_URL.
$appUrl = $_ENV['APP_URL'] ?? 'http://localhost/risms/public';
if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $appUrl = ($isHttps ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
        . (parse_url($appUrl, PHP_URL_PATH) ?? '');
}

return [
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Asia/Manila',
    'session_name' => $_ENV['SESSION_NAME'] ?? 'risms_session',
    'app_url' => $appUrl,
    'session_lifetime' => (int)($_ENV['SESSION_LIFETIME'] ?? 1800),
    'login_max_attempts' => (int)($_ENV['LOGIN_MAX_ATTEMPTS'] ?? 5),
    'login_lockout_minutes' => (int)($_ENV['LOGIN_LOCKOUT_MINUTES'] ?? 15),
];
