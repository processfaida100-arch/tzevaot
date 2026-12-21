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
<link rel="stylesheet" href="assets/theme.css">
</head>
<body class="tz-status"><main>
<img src="assets/logo.webp" alt="TZEVAOT Music Academy">
<h1><span class="en">Welcome, </span><span class="sw">Karibu, </span><?=e($_SESSION['admin'])?>!</h1>
<a class="status-primary" href="dashboard.php"><span class="en">Enter Dashboard</span><span class="sw">Ingia kwenye Dashboard</span></a>
</main></body></html>
