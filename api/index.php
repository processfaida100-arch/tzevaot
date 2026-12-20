<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$pages = [
    '/' => '/index.php',
    '/index.php' => '/index.php',
    '/login.php' => '/login.php',
    '/logout.php' => '/logout.php',
    '/welcome.php' => '/welcome.php',
    '/dashboard.php' => '/dashboard.php',
    '/academy/' => '/academy/index.php',
    '/academy/index.php' => '/academy/index.php',
    '/music-library/categories.php' => '/music-library/categories.php',
    '/music-library/compositions.php' => '/music-library/compositions.php',
    '/music-library/music-files.php' => '/music-library/music-files.php',
    '/music-library/search.php' => '/music-library/search.php',
    '/music-library/serve-file.php' => '/music-library/serve-file.php',
    '/admin/' => '/admin/index.php',
    '/admin/index.php' => '/admin/index.php',
    '/admin/login.php' => '/admin/login.php',
    '/admin/logout.php' => '/admin/logout.php',
];

if (isset($pages[$path])) {
    $script = $pages[$path];
    $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = $script;
    chdir(dirname($root . $script));
    require $root . $script;
    return;
}

$assetTypes = [
    'css' => 'text/css; charset=utf-8',
    'js' => 'text/javascript; charset=utf-8',
    'webp' => 'image/webp',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'svg' => 'image/svg+xml',
];
if ($path === '/style.css' || (is_string($path) && preg_match('~^/(assets|language|public-assets)/[a-zA-Z0-9._-]+$~D', $path))) {
    $type = $assetTypes[pathinfo($path, PATHINFO_EXTENSION)] ?? null;
    if ($type && is_file($root . $path)) {
        header('Content-Type: ' . $type);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=3600');
        readfile($root . $path);
        return;
    }
}

http_response_code(404);
echo 'Page not found';
