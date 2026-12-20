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
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;min-height:100svh;display:grid;place-items:center;padding:24px;background:#0b2c41;color:white;font-family:"Segoe UI",Arial,sans-serif}
main{text-align:center;max-width:40rem}
img{width:72px;height:72px;object-fit:contain;border-radius:12px}
h1{margin:22px 0 12px;font-size:clamp(2rem,5vw,3.4rem);line-height:1.15;overflow-wrap:anywhere}
p{margin:0 auto 22px;color:#edf5f8;line-height:1.6;font-size:1.05rem}
a{display:inline-block;padding:9px;color:#ffca83;text-underline-offset:4px;font-size:.92rem}
a:focus-visible{outline:2px solid white;outline-offset:3px}
html[lang=en] .sw,html[lang=sw] .en{display:none}
main{width:min(100%,42rem);padding:clamp(16px,5vw,48px);border:1px solid #ffffff30;border-radius:12px;background:#14283a}h1{font-size:clamp(1.65rem,4vw,2.75rem)}a{min-height:44px} @media(max-width:360px){body{padding:12px}main{padding:18px 12px}}
</style></head>
<body><main>
<img src="assets/logo.webp" alt="TZEVAOT Music Academy">
<h1><span class="en">Goodbye</span><span class="sw">Kwaheri</span><?= $name !== '' ? ', ' . e($name) : '' ?>!</h1>
<p><span class="en">Thank you for your good work at TZEVAOT Music Academy today.</span><span class="sw">Asante kwa kazi nzuri uliyofanya leo katika TZEVAOT Music Academy.</span></p>
<a href="index.php"><span class="en">Go to Public View</span><span class="sw">Nenda kwenye Public View</span></a>
</main></body></html>
