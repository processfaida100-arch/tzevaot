<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
check();
$name = (string) ($_SESSION['admin'] ?? '');
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', time() - 3600, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
session_destroy();
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Goodbye | TZEVAOT Music Academy</title>
<noscript><meta http-equiv="refresh" content="4;url=index.php"></noscript>
<script>
try {
    const key = 'tzevaot-language:' + new URL('./', location.href).pathname;
    if (localStorage.getItem(key) === 'sw') {
        document.documentElement.lang = 'sw';
        document.title = 'Kwaheri | TZEVAOT Music Academy';
    }
} catch {}
document.addEventListener('DOMContentLoaded', () => {
    window.setTimeout(() => location.replace('index.php'), 4000);
});
</script>
<link rel="stylesheet" href="assets/theme.css"></head>
<body class="tz-status"><main>
<img src="assets/logo.webp" alt="TZEVAOT Music Academy">
<h1><span class="en">Goodbye</span><span class="sw">Kwaheri</span><?= $name !== '' ? ', ' . e($name) : '' ?>!</h1>
<p><span class="en">Thank you for your good work at TZEVAOT Music Academy today.</span><span class="sw">Asante kwa kazi nzuri uliyofanya leo katika TZEVAOT Music Academy.</span></p>
<a href="index.php"><span class="en">Go to Public View</span><span class="sw">Nenda kwenye Public View</span></a>
</main></body></html>
