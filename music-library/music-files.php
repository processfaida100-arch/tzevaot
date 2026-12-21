<?php
require_once __DIR__ . '/library-init.php';

date_default_timezone_set('Africa/Dar_es_Salaam');
$pageTitle = 'Music Files';
$adminName = $_SESSION['admin'] ?? 'Administrator';
$adminId = $libraryAdminId;

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$formatBytes = static function (int $bytes): string {
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1024 * 1024) return number_format($bytes / 1024, 1) . ' KB';
    if ($bytes < 1024 * 1024 * 1024) return number_format($bytes / (1024 * 1024), 1) . ' MB';
    return number_format($bytes / (1024 * 1024 * 1024), 2) . ' GB';
};

$xamppRoot = dirname(__DIR__, 3);
$privateStorageRoot = $xamppRoot . DIRECTORY_SEPARATOR . 'private_storage' . DIRECTORY_SEPARATOR . 'TZEVAOT';
$cloudStorage = tzevaot_is_postgres($conn);
$allowedFormats = [
    'pdf' => ['type' => 'sheet_pdf', 'folder' => 'music-sheets', 'max' => 25 * 1024 * 1024, 'label' => 'PDF'],
    'mid' => ['type' => 'midi', 'folder' => 'midi', 'max' => 15 * 1024 * 1024, 'label' => 'MIDI'],
    'midi' => ['type' => 'midi', 'folder' => 'midi', 'max' => 15 * 1024 * 1024, 'label' => 'MIDI'],
];

if (getenv('VERCEL') === '1') {
    foreach ($allowedFormats as &$format) {
        $format['max'] = 4 * 1024 * 1024;
    }
    unset($format);
}

if (empty($_SESSION['music_files_csrf'])) {
    $_SESSION['music_files_csrf'] = bin2hex(random_bytes(32));
}
$flash = $_SESSION['music_files_flash'] ?? null;
unset($_SESSION['music_files_flash']);

function writeMusicFilesActivity(PDO $conn, int $adminId, string $action, string $description, int $fileId): void
{
    try {
        $relatedTable = 'music_files';
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $stmt = $conn->prepare(
            'INSERT INTO activity_logs
             (admin_id, action_type, description, related_table, related_record_id, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$adminId, $action, $description, $relatedTable, $fileId, $ipAddress]);
        $stmt->closeCursor();
    } catch (Throwable $e) {
        error_log('Music files activity log error: ' . $e->getMessage());
    }
}

function musicFilesUploadError(int $error): string
{
    return match ($error) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The selected file exceeds the upload limit configured in PHP. Check upload_max_filesize and post_max_size in php.ini.',
        UPLOAD_ERR_PARTIAL => 'The file upload was interrupted. Please try again.',
        UPLOAD_ERR_NO_FILE => 'No file was selected.',
        UPLOAD_ERR_NO_TMP_DIR => 'The PHP temporary upload folder is unavailable.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
        UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.',
        default => 'The file upload failed. Please try again.',
    };
}

function musicFilesValidateSignature(string $path, string $extension): bool
{
    $handle = @fopen($path, 'rb');
    if (!$handle) return false;
    $header = (string) fread($handle, 16);
    fclose($handle);

    return match ($extension) {
        'pdf' => str_starts_with($header, '%PDF-'),
        'mid', 'midi' => str_starts_with($header, 'MThd'),
        default => false,
    };
}

function musicFilesSafeName(string $name): string
{
    $name = str_replace('\\', '/', $name);
    $name = basename($name);
    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
    return trim($name);
}

function musicFilesEnsurePrivateDirectory(string $directory): string
{
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('The private storage folder could not be created. Check XAMPP folder permissions.');
    }

    $resolvedDirectory = realpath($directory);
    if ($resolvedDirectory === false) {
        throw new RuntimeException('The private storage folder could not be accessed.');
    }

    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot !== false) {
        $publicPrefix = rtrim(str_replace('\\', '/', strtolower($documentRoot)), '/') . '/';
        $privatePath = rtrim(str_replace('\\', '/', strtolower($resolvedDirectory)), '/') . '/';
        if (strpos($privatePath, $publicPrefix) === 0) {
            throw new RuntimeException('Original files must be stored outside the public website folder. Upload stopped for security.');
        }
    }

    return $resolvedDirectory;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['music_files_csrf'], $postedToken)) {
        $_SESSION['music_files_flash'] = ['type' => 'error', 'message' => 'Your request could not be verified. Refresh the page and try again.'];
        header('Location: music-files.php?type=' . (($_GET['type'] ?? '') === 'pdf' ? 'pdf' : 'all'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'upload_files') {
            $compositionId = filter_var($_POST['composition_id'] ?? null, FILTER_VALIDATE_INT);
            if ($compositionId === false || $compositionId === null || $compositionId < 1) {
                throw new RuntimeException('Select the composition that these files belong to.');
            }

            $compositionStmt = $conn->prepare(
                "SELECT composition_id, title
                 FROM compositions
                 WHERE composition_id = ? AND publication_status <> 'archived'
                 LIMIT 1"
            );
            $compositionStmt->execute([$compositionId]);
            $composition = $compositionStmt->fetch();
            $compositionStmt->closeCursor();

            if (!$composition) {
                throw new RuntimeException('The selected composition was not found or is archived. Restore it before attaching files.');
            }

            // Collect files from the two separate upload controls.
            // The PDF field accepts .pdf only. The MIDI field accepts .mid/.midi only.
            // Audio formats are intentionally not accepted by either field.
            $uploadItems = [];
            $uploadGroups = [
                ['field' => 'pdf_uploads', 'group' => 'pdf'],
                ['field' => 'midi_uploads', 'group' => 'midi'],
            ];

            foreach ($uploadGroups as $uploadGroup) {
                $fieldName = $uploadGroup['field'];
                if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
                    continue;
                }

                $groupFiles = $_FILES[$fieldName];
                $groupNames = $groupFiles['name'] ?? [];
                if (!is_array($groupNames)) {
                    continue;
                }

                foreach ($groupNames as $index => $unusedName) {
                    $uploadError = (int) ($groupFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE);
                    if ($uploadError === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    $uploadItems[] = [
                        'name' => (string) ($groupFiles['name'][$index] ?? ''),
                        'error' => $uploadError,
                        'tmp_name' => (string) ($groupFiles['tmp_name'][$index] ?? ''),
                        'expected_group' => $uploadGroup['group'],
                    ];
                }
            }

            $uploadCount = count($uploadItems);
            if ($uploadCount < 1) {
                throw new RuntimeException('Choose at least one file. The PDF field accepts .pdf files only; the MIDI field accepts .mid and .midi files only.');
            }
            if ($uploadCount > 15) {
                throw new RuntimeException('You can upload a maximum of 15 files in one batch across both upload fields.');
            }

            if (!class_exists('finfo')) {
                throw new RuntimeException('PHP Fileinfo is required. Enable the Fileinfo extension in XAMPP.');
            }

            $uploadedNames = [];
            $failedFiles = [];
            $finfo = new finfo(FILEINFO_MIME_TYPE);

            foreach ($uploadItems as $uploadItem) {
                $clientName = musicFilesSafeName((string) ($uploadItem['name'] ?? ''));
                $uploadError = (int) ($uploadItem['error'] ?? UPLOAD_ERR_NO_FILE);

                try {
                    if ($uploadError !== UPLOAD_ERR_OK) {
                        throw new RuntimeException(musicFilesUploadError($uploadError));
                    }

                    $temporaryPath = (string) ($uploadItem['tmp_name'] ?? '');
                    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
                        throw new RuntimeException('The uploaded file could not be verified.');
                    }

                    if ($clientName === '' || strlen($clientName) > 255) {
                        throw new RuntimeException('The filename must be between 1 and 255 characters.');
                    }

                    $extension = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
                    if (!isset($allowedFormats[$extension])) {
                        throw new RuntimeException('Unsupported format. Accepted formats are .pdf in the PDF field and .mid/.midi in the MIDI field. Audio formats are not accepted here.');
                    }

                    $expectedGroup = (string) ($uploadItem['expected_group'] ?? '');
                    if ($expectedGroup === 'pdf' && $extension !== 'pdf') {
                        throw new RuntimeException('This upload field accepts PDF files only (.pdf).');
                    }
                    if ($expectedGroup === 'midi' && !in_array($extension, ['mid', 'midi'], true)) {
                        throw new RuntimeException('This upload field accepts MIDI files only (.mid, .midi). PDF and audio files are not accepted here.');
                    }

                    $format = $allowedFormats[$extension];
                    $fileSize = filesize($temporaryPath);
                    if ($fileSize === false || $fileSize < 8) {
                        throw new RuntimeException('The selected file is empty or invalid.');
                    }
                    if ($fileSize > $format['max']) {
                        throw new RuntimeException($format['label'] . ' file exceeds the ' . (int) ($format['max'] / (1024 * 1024)) . ' MB application limit.');
                    }

                    if (!musicFilesValidateSignature($temporaryPath, $extension)) {
                        throw new RuntimeException('The file content does not match its .' . $extension . ' extension. The upload was rejected.');
                    }

                    $mimeType = $finfo->file($temporaryPath) ?: 'application/octet-stream';
                    $checksum = hash_file('sha256', $temporaryPath);
                    if ($checksum === false) {
                        throw new RuntimeException('The file could not be verified.');
                    }

                    $storageFolder = $format['folder'];
                    $storedFilename = bin2hex(random_bytes(20)) . '.' . $extension;
                    $relativeStoragePath = $storageFolder . '/' . $storedFilename;
                    $absoluteStoragePath = null;
                    $content = null;

                    if ($cloudStorage) {
                        $data = file_get_contents($temporaryPath);
                        if ($data === false) {
                            throw new RuntimeException('The uploaded file could not be read.');
                        }
                        $content = base64_encode($data);
                    } else {
                        $directory = musicFilesEnsurePrivateDirectory(
                            $privateStorageRoot . DIRECTORY_SEPARATOR . $storageFolder
                        );
                        $absoluteStoragePath = $directory . DIRECTORY_SEPARATOR . $storedFilename;
                        if (!move_uploaded_file($temporaryPath, $absoluteStoragePath)) {
                            throw new RuntimeException('The uploaded file could not be moved into private storage.');
                        }
                    }

                    try {
                        $fileType = $format['type'];
                        $columns = $cloudStorage ? ', file_content' : '';
                        $value = $cloudStorage ? ", decode(?, 'base64')" : '';
                        $returning = $cloudStorage ? ' RETURNING music_file_id' : '';
                        $stmt = $conn->prepare("INSERT INTO music_files
                             (composition_id, file_type, original_filename, storage_path, mime_type,
                              file_size_bytes, checksum_sha256, is_public, is_active, uploaded_by$columns)
                             VALUES (?, ?, ?, ?, ?, ?, ?, 0, 1, ?$value)$returning");
                        $parameters = [$compositionId,
                            $fileType,
                            $clientName,
                            $relativeStoragePath,
                            $mimeType,
                            $fileSize,
                            $checksum,
                            $adminId];
                        if ($cloudStorage) $parameters[] = $content;
                        $stmt->execute($parameters);
                        $newFileId = (int) (tzevaot_is_postgres($conn) ? $stmt->fetchColumn() : $conn->lastInsertId());
                        $stmt->closeCursor();
                    } catch (Throwable $e) {
                        if ($absoluteStoragePath !== null && is_file($absoluteStoragePath)) @unlink($absoluteStoragePath);
                        throw $e;
                    }

                    writeMusicFilesActivity(
                        $conn,
                        $adminId,
                        'music_file_uploaded',
                        'Uploaded ' . strtoupper($extension) . ' file "' . $clientName . '" for composition: ' . $composition['title'],
                        $newFileId
                    );
                    $uploadedNames[] = $clientName;

                } catch (Throwable $fileError) {
                    $message = $fileError instanceof RuntimeException && !($fileError instanceof PDOException)
                        ? $fileError->getMessage()
                        : 'The server could not save this file. Please contact the administrator if the problem continues.';
                    $failedFiles[] = ($clientName !== '' ? $clientName . ': ' : '') . $message;
                    error_log('Music file upload failure: ' . $fileError->getMessage());
                }
            }

            if (count($uploadedNames) > 0 && count($failedFiles) === 0) {
                $_SESSION['music_files_flash'] = [
                    'type' => 'success',
                    'message' => count($uploadedNames) . ' file(s) uploaded and linked to "' . $composition['title'] . '" successfully. Originals remain private.',
                ];
            } elseif (count($uploadedNames) > 0) {
                $_SESSION['music_files_flash'] = [
                    'type' => 'warning',
                    'message' => count($uploadedNames) . ' file(s) uploaded. Some files were not accepted: ' . implode(' | ', array_slice($failedFiles, 0, 3)),
                ];
            } else {
                $_SESSION['music_files_flash'] = [
                    'type' => 'error',
                    'message' => 'No files were uploaded. ' . implode(' | ', array_slice($failedFiles, 0, 3)),
                ];
            }

            header('Location: music-files.php?type=' . (($_GET['type'] ?? '') === 'pdf' ? 'pdf' : 'all') . '&composition_id=' . (int) $compositionId . '#upload-form');
            exit;

        } elseif ($action === 'toggle_status') {
            $musicFileId = filter_var($_POST['music_file_id'] ?? null, FILTER_VALIDATE_INT);
            if ($musicFileId === false || $musicFileId === null || $musicFileId < 1) {
                throw new RuntimeException('Select a valid music file record.');
            }

            $fileStmt = $conn->prepare(
                'SELECT original_filename, file_type, is_active
                 FROM music_files WHERE music_file_id = ? LIMIT 1'
            );
            $fileStmt->execute([$musicFileId]);
            $fileRecord = $fileStmt->fetch();
            $fileStmt->closeCursor();

            if (!$fileRecord) {
                throw new RuntimeException('The selected file record could not be found.');
            }

            $newStatus = (int) $fileRecord['is_active'] === 1 ? 0 : 1;
            $updateStmt = $conn->prepare('UPDATE music_files SET is_active = ? WHERE music_file_id = ?');
            $updateStmt->execute([$newStatus, $musicFileId]);
            $updateStmt->closeCursor();

            $label = $newStatus === 1 ? 'activated' : 'deactivated';
            writeMusicFilesActivity(
                $conn,
                $adminId,
                'music_file_status_changed',
                ucfirst($label) . ' file: ' . $fileRecord['original_filename'],
                $musicFileId
            );
            $_SESSION['music_files_flash'] = [
                'type' => 'success',
                'message' => 'File record ' . $label . ' successfully. The original file has not been deleted.',
            ];
            header('Location: music-files.php?type=' . (($_GET['type'] ?? '') === 'pdf' ? 'pdf' : 'all'));
            exit;
        } else {
            throw new RuntimeException('Unknown music file action.');
        }
    } catch (PDOException $e) {
        error_log('Music files database error: ' . $e->getMessage());
        $_SESSION['music_files_flash'] = ['type' => 'error', 'message' => 'The operation could not be completed. Check the selected composition and database.'];
    } catch (RuntimeException $e) {
        $_SESSION['music_files_flash'] = ['type' => 'error', 'message' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log('Music files module error: ' . $e->getMessage());
        $_SESSION['music_files_flash'] = ['type' => 'error', 'message' => 'An unexpected error stopped the operation. Check the PHP error log.'];
    }

    header('Location: music-files.php?type=' . (($_GET['type'] ?? '') === 'pdf' ? 'pdf' : 'all'));
    exit;
}

// Live summary counts from the existing music_files table.
$summaryResult = $conn->query(
    "SELECT COUNT(*) AS total_files,
            COUNT(CASE WHEN file_type = 'sheet_pdf' THEN 1 END) AS pdf_files,
            COUNT(CASE WHEN file_type = 'midi' THEN 1 END) AS midi_files,
            COUNT(CASE WHEN is_active = 1 THEN 1 END) AS active_files,
            COUNT(CASE WHEN is_active = 0 THEN 1 END) AS inactive_files
     FROM music_files
     WHERE file_type IN ('sheet_pdf','midi','audio')"
);
$summary = $summaryResult->fetch();

$compositionResult = $conn->query(
    "SELECT c.composition_id, c.title, c.composer_name, c.publication_status,
            mc.category_name
     FROM compositions c
     LEFT JOIN music_categories mc ON mc.category_id = c.category_id
     WHERE c.publication_status <> 'archived'
     ORDER BY c.title ASC, c.composition_id ASC"
);
$compositionRows = $compositionResult->fetchAll();

$selectedCompositionId = filter_input(INPUT_GET, 'composition_id', FILTER_VALIDATE_INT);
$selectedCompositionId = ($selectedCompositionId && $selectedCompositionId > 0) ? (int) $selectedCompositionId : 0;

$typeFilter = (string) ($_GET['type'] ?? 'all');
$validFilters = ['all', 'pdf', 'midi', 'media', 'audio']; // legacy sidebar aliases remain supported
if (!in_array($typeFilter, $validFilters, true)) $typeFilter = 'all';
$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'active', 'inactive'], true)) $statusFilter = 'all';

$where = ["mf.file_type IN ('sheet_pdf','midi','audio')"];
$params = [];
if ($typeFilter === 'pdf') {
    $where[] = "mf.file_type = 'sheet_pdf'";
} elseif ($typeFilter === 'midi') {
    $where[] = "mf.file_type = 'midi'";
} elseif (in_array($typeFilter, ['audio', 'media'], true)) {
    // Preserve older audio records and the existing Audio / MIDI navigation
    // for future work. New uploads on this page accept only PDF and MIDI.
    $where[] = "mf.file_type IN ('midi','audio')";
}
if ($statusFilter === 'active') $where[] = 'mf.is_active = 1';
if ($statusFilter === 'inactive') $where[] = 'mf.is_active = 0';
if ($search !== '') {
    $where[] = '(mf.original_filename LIKE ? OR c.title LIKE ? OR c.composer_name LIKE ? OR mc.category_name LIKE ?)';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
}

$sql = "SELECT mf.music_file_id, mf.composition_id, mf.file_type, mf.original_filename,
               mf.storage_path, mf.mime_type, mf.file_size_bytes, mf.is_public,
               mf.is_active, mf.created_at, c.title AS composition_title,
               c.composer_name, mc.category_name
        FROM music_files mf
        INNER JOIN compositions c ON c.composition_id = mf.composition_id
        LEFT JOIN music_categories mc ON mc.category_id = c.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY mf.created_at DESC, mf.music_file_id DESC
        LIMIT 150";
$listStmt = $conn->prepare($sql);
$listStmt->execute($params);
$fileRows = $listStmt->fetchAll();
$listStmt->closeCursor();



$selectedComposition = null;
foreach ($compositionRows as $row) {
    if ((int) $row['composition_id'] === $selectedCompositionId) {
        $selectedComposition = $row;
        break;
    }
}
if ($selectedCompositionId > 0 && !$selectedComposition) $selectedCompositionId = 0;

$typeLabels = ['sheet_pdf' => 'PDF', 'midi' => 'MIDI', 'audio' => 'Legacy Audio'];
$typeClasses = ['sheet_pdf' => 'type-pdf', 'midi' => 'type-midi', 'audio' => 'type-audio'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $escape($pageTitle) ?> | TZEVAOT Music Academy</title>
    <link rel="stylesheet" href="../assets/library.css">
<link rel="stylesheet" href="../assets/admin-sidebar.css"><link rel="stylesheet" href="../assets/theme.css"></head>
<body class="tz-workspace music-files-page">
<div class="app-shell">
    <?php require __DIR__ . "/library-nav.php"; ?>

    <main class="main-content">
        <div class="musicfiles-content">
            <div class="breadcrumb"><a href="../dashboard.php">Dashboard</a> / Music Library / Music Files</div>
            <div class="page-heading">
                <div>
                    <h2>Music Files</h2>
                    <p>Upload and manage two separate file groups linked to each composition: PDF files and MIDI files. Each field accepts its own format only.</p>
                </div>
                <div class="heading-actions">
                    <a class="btn btn-light" href="../dashboard.php">← Dashboard</a>
                    <a class="btn btn-gold" href="#upload-form">＋ Upload Files</a>
                </div>
            </div>

            <?php if (is_array($flash)): ?>
                <div class="notice <?= $escape($flash['type'] ?? 'info') ?>" role="status"><?= $escape($flash['message'] ?? '') ?></div>
            <?php endif; ?>

            <section class="musicfile-stats" aria-label="Music file overview">
                <article class="musicfile-stat"><span class="stat-icon">▤</span><div><span>Total Files</span><strong><?= number_format((int) $summary['total_files']) ?></strong></div></article>
                <article class="musicfile-stat"><span class="stat-icon pdf-icon">PDF</span><div><span>PDF Sheets</span><strong><?= number_format((int) $summary['pdf_files']) ?></strong></div></article>
                <article class="musicfile-stat"><span class="stat-icon midi-icon">♫</span><div><span>MIDI Files</span><strong><?= number_format((int) $summary['midi_files']) ?></strong></div></article>

            </section>

            <section class="musicfiles-layout">
                <section class="musicfile-card upload-card" id="upload-form">
                    <div class="musicfile-card-head"><h3>Upload Music Files</h3><span class="private-tag">Private originals</span></div>
                    <div class="musicfile-card-body">
                        <form method="POST" action="music-files.php?type=<?= $escape($typeFilter) ?>" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['music_files_csrf']) ?>">
                            <input type="hidden" name="action" value="upload_files">
                            <div class="file-form-field">
                                <label for="composition_id">Link to Composition <span class="required">*</span></label>
                                <select id="composition_id" name="composition_id" required>
                                    <option value="">Choose a composition</option>
                                    <?php foreach ($compositionRows as $composition): ?>
                                        <option value="<?= (int) $composition['composition_id'] ?>" <?= $selectedCompositionId === (int) $composition['composition_id'] ? 'selected' : '' ?>>
                                            <?= $escape($composition['title']) ?><?= !empty($composition['composer_name']) ? ' — ' . $escape($composition['composer_name']) : '' ?><?= !empty($composition['category_name']) ? ' (' . $escape($composition['category_name']) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small>Choose a composition, then select at least one PDF or MIDI file to attach to it.</small>
                            </div>

                            <div class="file-form-field upload-group upload-group-pdf">
                                <div class="upload-group-icon pdf-upload-icon" aria-hidden="true">PDF</div>
                                <div class="upload-group-content">
                                    <label for="pdf_uploads">Upload PDF music sheets</label>
                                    <input id="pdf_uploads" name="pdf_uploads[]" type="file" multiple accept=".pdf,application/pdf">
                                    <small>Select PDF music sheet files only (.pdf). You may select multiple PDF files.</small>
                                </div>
                            </div>

                            <div class="file-form-field upload-group upload-group-midi">
                                <div class="upload-group-icon midi-upload-icon" aria-hidden="true">♫<small>MIDI</small></div>
                                <div class="upload-group-content">
                                    <label for="midi_uploads">Upload MIDI files</label>
                                    <input id="midi_uploads" name="midi_uploads[]" type="file" multiple accept=".mid,.midi,audio/midi,audio/x-midi,application/x-midi">
                                    <small>Select MIDI files only (.mid, .midi). PDF and audio files must not be selected here.</small>
                                </div>
                            </div>

                            <div class="accepted-formats">
                                <strong>Accepted formats</strong>
                                <div><span>PDF</span> .pdf</div>
                                <div><span>MIDI</span> .mid, .midi</div>
                            </div>

                            <div class="upload-limits">
                                <strong>Upload limits per file</strong>
                                <?php if (getenv('VERCEL') === '1'): ?>
                                    <p>Upload up to 4 MB total per request on the hosted site.</p>
                                <?php endif; ?>
                                <span>PDF: <?= (int) ($allowedFormats['pdf']['max'] / 1048576) ?> MB</span>
                                <span>MIDI files: <?= (int) ($allowedFormats['mid']['max'] / 1048576) ?> MB</span>
                                <span>Maximum 15 files per batch.</span>
                            </div>

                            <div class="privacy-note">
                                <strong>🔒 Original files are private</strong>
                                <span>Original music files are saved outside the public website folder. Uploading here does not publish a file to the Public Music Store.</span>
                            </div>

                            <div class="file-form-actions">
                                <button class="btn btn-gold" type="submit">Upload &amp; Link to Composition</button>
                                <button class="btn btn-light" type="reset">Clear Form</button>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="musicfile-card list-card">
                    <div class="musicfile-card-head list-head">
                        <h3>All Music Files <span class="file-count"><?= number_format((int) $summary['total_files']) ?></span></h3>
                        <form class="file-search" method="GET" action="music-files.php">
                            <input type="search" name="q" value="<?= $escape($search) ?>" placeholder="Search file or composition..." aria-label="Search music files">
                            <?php if ($typeFilter !== 'all'): ?><input type="hidden" name="type" value="<?= $escape($typeFilter) ?>"><?php endif; ?>
                            <button type="submit">Search</button>
                            <?php if ($search !== '' || $typeFilter !== 'all' || $statusFilter !== 'all'): ?><a href="music-files.php" class="clear-file-search">Clear</a><?php endif; ?>
                        </form>
                    </div>
                    <div class="file-filters">
                        <a class="<?= $typeFilter === 'all' ? 'selected' : '' ?>" href="music-files.php">All</a>
                        <a class="<?= $typeFilter === 'pdf' ? 'selected' : '' ?>" href="music-files.php?type=pdf">PDF</a>
                        <a class="<?= $typeFilter === 'midi' ? 'selected' : '' ?>" href="music-files.php?type=midi">MIDI</a>

                        <span class="filter-spacer"></span>
                        <a class="<?= $statusFilter === 'all' ? 'selected' : '' ?>" href="music-files.php?type=<?= rawurlencode($typeFilter) ?>">All Status</a>
                        <a class="<?= $statusFilter === 'active' ? 'selected' : '' ?>" href="music-files.php?type=<?= rawurlencode($typeFilter) ?>&amp;status=active">Active</a>
                        <a class="<?= $statusFilter === 'inactive' ? 'selected' : '' ?>" href="music-files.php?type=<?= rawurlencode($typeFilter) ?>&amp;status=inactive">Inactive</a>
                    </div>
                    <div class="file-table-wrap">
                        <?php if (count($fileRows) > 0): ?>
                            <table class="musicfiles-table" role="table">
                                <thead role="rowgroup">
                                    <tr role="row"><th scope="col" role="columnheader">File</th><th scope="col" role="columnheader">Composition</th><th scope="col" role="columnheader">Type</th><th scope="col" role="columnheader">Size</th><th scope="col" role="columnheader">Preview</th><th scope="col" role="columnheader">Status</th><th scope="col" role="columnheader">Actions</th></tr>
                                </thead>
                                <tbody role="rowgroup">
                                <?php foreach ($fileRows as $file): ?>
                                    <?php
                                        $fileType = (string) $file['file_type'];
                                        $fileId = (int) $file['music_file_id'];
                                        $isActive = (int) $file['is_active'] === 1;
                                        $typeLabel = $typeLabels[$fileType] ?? strtoupper($fileType);
                                        $typeClass = $typeClasses[$fileType] ?? 'type-pdf';
                                        $storedExtension = strtolower(pathinfo((string) $file['storage_path'], PATHINFO_EXTENSION));
                                        $isAudioExtension = in_array($storedExtension, ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'flac'], true);
                                        $isMidiExtension = in_array($storedExtension, ['mid', 'midi'], true);
                                        $serveUrl = 'serve-file.php?id=' . $fileId;
                                    ?>
                                    <tr role="row">
                                        <td role="cell"><span class="file-cell-label" aria-hidden="true">File</span><strong class="stored-file-name"><?= $escape($file['original_filename']) ?></strong><small class="file-subline">Added <?= $escape(date('d M Y, H:i', strtotime((string) $file['created_at']))) ?></small></td>
                                        <td role="cell"><span class="file-cell-label" aria-hidden="true">Composition</span><strong class="linked-composition"><?= $escape($file['composition_title']) ?></strong><small class="file-subline"><?= $escape($file['composer_name'] ?: 'Composer not specified') ?><?= !empty($file['category_name']) ? ' · ' . $escape($file['category_name']) : '' ?></small></td>
                                        <td role="cell"><span class="file-cell-label" aria-hidden="true">Type</span><span class="file-type-badge <?= $typeClass ?>"><?= $escape($typeLabel) ?></span></td>
                                        <td role="cell"><span class="file-cell-label" aria-hidden="true">Size</span><?= $escape($formatBytes((int) $file['file_size_bytes'])) ?></td>
                                        <td role="cell"><span class="file-cell-label" aria-hidden="true">Preview</span>
                                            <?php if ($isActive && $fileType === 'sheet_pdf'): ?>
                                                <a class="file-action" href="<?= $escape($serveUrl) ?>" target="_blank" rel="noopener">View PDF</a>
                                            <?php elseif ($isActive && $isAudioExtension): ?>
                                                <audio class="audio-preview" controls preload="none" src="<?= $escape($serveUrl) ?>">Your browser does not support audio playback.</audio>
                                            <?php elseif ($isActive && $isMidiExtension): ?>
                                                <span class="preview-note">Download to open in a MIDI player</span>
                                            <?php else: ?>
                                                <span class="preview-note">Unavailable while inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td role="cell"><span class="file-cell-label" aria-hidden="true">Status</span><span class="file-status <?= $isActive ? 'active' : 'inactive' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span><small class="file-subline">Private original</small></td>
                                        <td role="cell"><span class="file-cell-label" aria-hidden="true">Actions</span>
                                            <div class="file-row-actions">
                                                <?php if ($isActive): ?>
                                                    <a class="file-action" href="<?= $escape($serveUrl . '&download=1') ?>">Download</a>
                                                <?php endif; ?>
                                                <form method="POST" action="music-files.php?type=<?= $escape($typeFilter) ?>" onsubmit="return confirm('<?= $isActive ? 'Deactivate' : 'Activate' ?> this file record? The stored original will not be deleted.');">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['music_files_csrf']) ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="music_file_id" value="<?= $fileId ?>">
                                                    <button class="file-action <?= $isActive ? 'deactivate' : 'activate' ?>" type="submit"><?= $isActive ? 'Deactivate' : 'Activate' ?></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="file-empty-state">
                                <div class="empty-music-icon">♫</div>
                                <strong><?= $search !== '' ? 'No matching music files found' : 'No music files have been uploaded yet' ?></strong>
                                <p><?= $search !== '' ? 'Try another filename, composition or category.' : 'Choose a composition, then upload PDF and/or MIDI files using their separate, format-specific fields.' ?></p>
                                <?php if ($search === '' && count($compositionRows) > 0): ?><a class="btn btn-gold" href="#upload-form">＋ Upload First Files</a><?php elseif (count($compositionRows) === 0): ?><p>Create a composition first before uploading its files.</p><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="file-table-footer">Showing <?= count($fileRows) ?> matching file record<?= count($fileRows) === 1 ? '' : 's' ?> (maximum 150 per view). Inactive records remain stored and can be reactivated.</div>
                </section>
            </section>
            <p class="musicfiles-footnote">File records are linked to compositions in the library. Original files are private and are not automatically published to the public store.</p>
        </div>
    <footer>Designed &amp; Developed by Process Faida Technology &amp; Digital Solutions.</footer>
</main>
</div>

</body>
</html>
