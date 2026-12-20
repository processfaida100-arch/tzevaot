<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
auth();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Welcome | TZEVAOT Music Academy</title>
<script>
try {
  const key = 'tzevaot-language:' + new URL('./', location.href).pathname;
  if (localStorage.getItem(key) === 'sw') {
    document.documentElement.lang = 'sw';
    document.title = 'Karibu | TZEVAOT Music Academy';
  }
} catch {}
</script>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;min-height:100svh;display:grid;place-items:center;padding:24px;background:#0b2c41;color:white;font-family:"Segoe UI",Arial,sans-serif}
main{text-align:center;max-width:100%}
img{width:72px;height:72px;object-fit:contain;border-radius:12px}
h1{margin:22px 0 30px;font-size:clamp(1.8rem,5vw,3.4rem);line-height:1.16;overflow-wrap:anywhere}
a{display:inline-block;background:#ffb348;color:#102c41;border-radius:8px;padding:13px 23px;text-decoration:none;font-weight:650}
a:focus-visible{outline:3px solid white;outline-offset:5px}
html[lang=en] .sw,html[lang=sw] .en{display:none}
main{width:min(100%,42rem);padding:clamp(16px,5vw,48px);border:1px solid #ffffff30;border-radius:12px;background:#14283a}h1{font-size:clamp(1.65rem,4vw,2.75rem)}a{min-height:44px} @media(max-width:360px){body{padding:12px}main{padding:18px 12px}}
</style>
</head>
<body><main>
<img src="assets/logo.webp" alt="TZEVAOT Music Academy">
<h1><span class="en">Welcome, </span><span class="sw">Karibu, </span><?=e($_SESSION['admin'])?>!</h1>
<a href="dashboard.php"><span class="en">Enter Dashboard</span><span class="sw">Ingia kwenye Dashboard</span></a>
</main></body></html>
