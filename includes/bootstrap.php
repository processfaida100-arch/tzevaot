<?php
declare(strict_types=1);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; script-src 'self'; form-action 'self'; base-uri 'self'; frame-ancestors 'self'");
$config = require dirname(__DIR__) . '/config.php';

function db(): PDO {
    global $config;
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . $config['db_host'] . ';port=' . (int)$config['db_port'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4', $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function param(string $key, string $default = ''): string {
    return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : $default;
}
function post(string $key): string {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}
function start_admin_session(): void {
    ini_set('session.use_strict_mode', '1');
    session_name('TZEVAOT_CATALOGUE_ADMIN');
    session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax']);
    session_start();
    header('Cache-Control: no-store, private');
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function check_csrf(): void {
    if (!hash_equals(csrf(), post('csrf'))) { http_response_code(403); exit('Invalid request token. Refresh and try again.'); }
}
function admin_only(): void {
    if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
    if (time() - (int)($_SESSION['last_seen'] ?? 0) > 1800) {
        session_destroy(); header('Location: login.php'); exit;
    }
    $_SESSION['last_seen'] = time();
}
function redirect(string $url): never { header('Location: '.$url, true, 303); exit; }
function icon(string $key): string {
    $paths = [
        'music'=>'<path d="M9 18V5l12-2v13M9 18a3 3 0 1 1-3-3c1 0 2 .3 3 1m12 0a3 3 0 1 1-3-3c1 0 2 .3 3 1"/>',
        'book'=>'<path d="M12 6c-3-3-6-3-10-2v15c4-1 7-1 10 2 3-3 6-3 10-2V4c-4-1-7-1-10 2v15"/>',
        'piano'=>'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M6 4v10m4-10v10m4-10v10m4-10v10M7 14v6m5-6v6m5-6v6"/>',
        'violin'=>'<path d="m15 9 7-7M17 2l5 5M15 9c2 4 0 5-3 6 1 3-2 7-6 7a4 4 0 0 1-4-4c0-4 4-7 7-6 1-3 2-5 6-3ZM5 19 18 6"/>',
        'choir'=>'<circle cx="12" cy="6" r="3"/><circle cx="4" cy="9" r="2"/><circle cx="20" cy="9" r="2"/><path d="M6 22v-4a6 6 0 0 1 12 0v4ZM2 19v-3a4 4 0 0 1 4-4m16 7v-3a4 4 0 0 0-4-4"/>',
        'flame'=>'<path d="M12 22C3 22 2 13 8 8c0 4 2 5 2 5 0-6 5-7 5-11 5 5 8 11 6 15-1 3-4 5-9 5Z"/>',
        'cap'=>'<path d="m2 9 10-5 10 5-10 5ZM6 11v6c4 3 8 3 12 0v-6m4-2v8"/>',
        'list'=>'<path d="M8 5h13M8 12h13M8 19h13M3 5h.01M3 12h.01M3 19h.01"/>',
        'search'=>'<circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/>',
        'lock'=>'<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'phone'=>'<path d="M5 2h4l2 5-3 2c2 4 3 5 7 7l2-3 5 2v4c0 2-3 3-5 2C8 19 5 16 2 7 1 5 3 2 5 2Z"/>',
        'mail'=>'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 6 10 7L22 6"/>',
        'pin'=>'<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$key] ?? $paths['music']).'</svg>';
}
