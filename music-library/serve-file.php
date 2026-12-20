<?php
require __DIR__ . '/library-init.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(404);
    exit;
}
$isPostgres = tzevaot_is_postgres($conn);
$extra = $isPostgres ? ", encode(file_content, 'base64') AS content" : '';
$query = $conn->prepare("SELECT file_type, original_filename, storage_path$extra
    FROM music_files WHERE music_file_id = ? AND is_active = 1");
$query->execute([$id]);
$file = $query->fetch();
$data = null;
$path = false;
if ($file && $isPostgres && isset($file['content'])) {
    $data = base64_decode($file['content'], true);
} elseif ($file) {
    $root = realpath(dirname(__DIR__, 3) . '/private_storage/TZEVAOT');
    $candidate = $root ? realpath($root . '/' . $file['storage_path']) : false;
    if ($candidate && is_file($candidate) && str_starts_with($candidate, $root . DIRECTORY_SEPARATOR)) {
        $path = $candidate;
    }
}
if (!$path && !is_string($data)) {
    http_response_code(404);
    exit('File unavailable');
}

$pdf = $file['file_type'] === 'sheet_pdf';
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . ($pdf ? 'application/pdf' : 'application/octet-stream'));
header('Content-Length: ' . ($path ? filesize($path) : strlen($data)));
header('Content-Disposition: ' . ($pdf && !isset($_GET['download']) ? 'inline' : 'attachment')
    . "; filename*=UTF-8''" . rawurlencode($file['original_filename']));
if ($path) {
    readfile($path);
} else {
    echo $data;
}
