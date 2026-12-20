<?php
require_once __DIR__ . '/library-init.php';

date_default_timezone_set('Africa/Dar_es_Salaam');
$pageTitle = 'My Compositions';
$adminName = $_SESSION['admin'] ?? 'Administrator';
$adminId = $libraryAdminId;

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$difficultyOptions = [
    'not_specified' => 'Not specified',
    'beginner' => 'Beginner',
    'intermediate' => 'Intermediate',
    'advanced' => 'Advanced',
];
$statusOptions = [
    'draft' => 'Draft',
    'published' => 'Published',
    'archived' => 'Archived',
];

if (empty($_SESSION['compositions_csrf'])) {
    $_SESSION['compositions_csrf'] = bin2hex(random_bytes(32));
}
if (!isset($_SESSION['compositions_flash'])) {
    $_SESSION['compositions_flash'] = null;
}
$flash = $_SESSION['compositions_flash'];
unset($_SESSION['compositions_flash']);

/** Add an audit-log record without interrupting the main operation if logging fails. */
function writeCompositionActivity(mysqli $conn, int $adminId, string $action, string $description, int $compositionId): void
{
    try {
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $relatedTable = 'compositions';
        $stmt = $conn->prepare(
            'INSERT INTO activity_logs
             (admin_id, action_type, description, related_table, related_record_id, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('isssis', $adminId, $action, $description, $relatedTable, $compositionId, $ipAddress);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('Composition activity log error: ' . $e->getMessage());
    }
}

// Load any existing composition selected for editing.
$editComposition = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId && $editId > 0) {
    $stmt = $conn->prepare(
        'SELECT composition_id, category_id, title, composer_name, description,
                key_signature, time_signature, primary_instrument,
                difficulty_level, publication_status
         FROM compositions
         WHERE composition_id = ?
         LIMIT 1'
    );
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editComposition = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$editComposition) {
        $flash = ['type' => 'error', 'message' => 'The selected composition could not be found.'];
    }
}

// Process create, update and archive actions using POST/Redirect/GET.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($postedToken) || !hash_equals($_SESSION['compositions_csrf'], $postedToken)) {
        $_SESSION['compositions_flash'] = ['type' => 'error', 'message' => 'Your session request could not be verified. Refresh the page and try again.'];
        header('Location: compositions.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save') {
            $compositionId = (int) ($_POST['composition_id'] ?? 0);
            $title = trim((string) ($_POST['title'] ?? ''));
            $composerName = trim((string) ($_POST['composer_name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $keySignature = trim((string) ($_POST['key_signature'] ?? ''));
            $timeSignature = trim((string) ($_POST['time_signature'] ?? ''));
            $primaryInstrument = trim((string) ($_POST['primary_instrument'] ?? ''));
            $difficulty = (string) ($_POST['difficulty_level'] ?? 'not_specified');
            $publicationStatus = (string) ($_POST['publication_status'] ?? 'draft');
            $categoryInput = trim((string) ($_POST['category_id'] ?? ''));

            if ($title === '' || mb_strlen($title) > 220) {
                throw new RuntimeException('Enter a composition title of up to 220 characters.');
            }
            if (mb_strlen($composerName) > 160) {
                throw new RuntimeException('Composer name must not exceed 160 characters.');
            }
            if (mb_strlen($description) > 12000) {
                throw new RuntimeException('The description is too long.');
            }
            if (mb_strlen($keySignature) > 40 || mb_strlen($timeSignature) > 20 || mb_strlen($primaryInstrument) > 100) {
                throw new RuntimeException('One or more music details exceed the allowed length.');
            }
            if (!array_key_exists($difficulty, $difficultyOptions)) {
                throw new RuntimeException('Choose a valid difficulty level.');
            }
            if (!array_key_exists($publicationStatus, $statusOptions)) {
                throw new RuntimeException('Choose a valid library status.');
            }

            $categoryId = null;
            if ($categoryInput !== '') {
                $categoryId = filter_var($categoryInput, FILTER_VALIDATE_INT);
                if ($categoryId === false || $categoryId < 1) {
                    throw new RuntimeException('Choose a valid category.');
                }
                $categoryStmt = $conn->prepare('SELECT is_active FROM music_categories WHERE category_id = ? LIMIT 1');
                $categoryStmt->bind_param('i', $categoryId);
                $categoryStmt->execute();
                $categoryRow = $categoryStmt->get_result()->fetch_assoc();
                $categoryStmt->close();

                if (!$categoryRow) {
                    throw new RuntimeException('The selected category could not be found.');
                }
                if ((int) $categoryRow['is_active'] !== 1) {
                    // An existing composition may remain assigned to its current inactive category,
                    // but a new assignment to an inactive category is not allowed.
                    $existingCategoryId = null;
                    if ($compositionId > 0) {
                        $existingStmt = $conn->prepare('SELECT category_id FROM compositions WHERE composition_id = ? LIMIT 1');
                        $existingStmt->bind_param('i', $compositionId);
                        $existingStmt->execute();
                        $existingRow = $existingStmt->get_result()->fetch_assoc();
                        $existingStmt->close();
                        $existingCategoryId = $existingRow ? (int) $existingRow['category_id'] : null;
                    }
                    if ($existingCategoryId !== (int) $categoryId) {
                        throw new RuntimeException('This category is inactive. Activate it before assigning new compositions.');
                    }
                }
            }

            $composerValue = $composerName === '' ? null : $composerName;
            $descriptionValue = $description === '' ? null : $description;
            $keyValue = $keySignature === '' ? null : $keySignature;
            $timeValue = $timeSignature === '' ? null : $timeSignature;
            $instrumentValue = $primaryInstrument === '' ? null : $primaryInstrument;

            if ($compositionId > 0) {
                $stmt = $conn->prepare(
                    'UPDATE compositions
                     SET category_id = ?, title = ?, composer_name = ?, description = ?,
                         key_signature = ?, time_signature = ?, primary_instrument = ?,
                         difficulty_level = ?, publication_status = ?
                     WHERE composition_id = ?'
                );
                $stmt->bind_param(
                    'issssssssi',
                    $categoryId,
                    $title,
                    $composerValue,
                    $descriptionValue,
                    $keyValue,
                    $timeValue,
                    $instrumentValue,
                    $difficulty,
                    $publicationStatus,
                    $compositionId
                );
                $stmt->execute();
                $stmt->close();

                writeCompositionActivity($conn, $adminId, 'composition_updated', 'Updated composition: ' . $title, $compositionId);
                $_SESSION['compositions_flash'] = ['type' => 'success', 'message' => 'Composition updated successfully.'];
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO compositions
                     (category_id, title, composer_name, description, key_signature,
                      time_signature, primary_instrument, difficulty_level,
                      publication_status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'issssssssi',
                    $categoryId,
                    $title,
                    $composerValue,
                    $descriptionValue,
                    $keyValue,
                    $timeValue,
                    $instrumentValue,
                    $difficulty,
                    $publicationStatus,
                    $adminId
                );
                $stmt->execute();
                $newCompositionId = (int) $stmt->insert_id;
                $stmt->close();

                writeCompositionActivity($conn, $adminId, 'composition_created', 'Created composition: ' . $title, $newCompositionId);
                $_SESSION['compositions_flash'] = ['type' => 'success', 'message' => 'Composition created successfully.'];
            }
        } elseif ($action === 'archive') {
            $compositionId = (int) ($_POST['composition_id'] ?? 0);
            if ($compositionId < 1) {
                throw new RuntimeException('Select a valid composition to archive.');
            }

            $stmt = $conn->prepare(
                "UPDATE compositions SET publication_status = 'archived' WHERE composition_id = ?"
            );
            $stmt->bind_param('i', $compositionId);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();

            if ($changed < 0) {
                throw new RuntimeException('The composition could not be archived.');
            }
            $titleStmt = $conn->prepare('SELECT title FROM compositions WHERE composition_id = ? LIMIT 1');
            $titleStmt->bind_param('i', $compositionId);
            $titleStmt->execute();
            $titleRow = $titleStmt->get_result()->fetch_assoc();
            $titleStmt->close();
            if (!$titleRow) {
                throw new RuntimeException('The selected composition could not be found.');
            }

            writeCompositionActivity($conn, $adminId, 'composition_archived', 'Archived composition: ' . $titleRow['title'], $compositionId);
            $_SESSION['compositions_flash'] = ['type' => 'success', 'message' => 'Composition archived successfully.'];
        } elseif ($action === 'restore') {
            $compositionId = (int) ($_POST['composition_id'] ?? 0);
            if ($compositionId < 1) {
                throw new RuntimeException('Select a valid composition to restore.');
            }

            $stmt = $conn->prepare(
                "UPDATE compositions SET publication_status = 'draft' WHERE composition_id = ? AND publication_status = 'archived'"
            );
            $stmt->bind_param('i', $compositionId);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();

            if ($changed < 1) {
                throw new RuntimeException('The archived composition was not found or could not be restored.');
            }
            $titleStmt = $conn->prepare('SELECT title FROM compositions WHERE composition_id = ? LIMIT 1');
            $titleStmt->bind_param('i', $compositionId);
            $titleStmt->execute();
            $titleRow = $titleStmt->get_result()->fetch_assoc();
            $titleStmt->close();
            $title = $titleRow['title'] ?? 'composition';
            writeCompositionActivity($conn, $adminId, 'composition_restored', 'Restored composition to draft: ' . $title, $compositionId);
            $_SESSION['compositions_flash'] = ['type' => 'success', 'message' => 'Composition restored to Draft successfully.'];
        } else {
            throw new RuntimeException('Unknown composition action.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Music composition operation error: ' . $e->getMessage());
        $_SESSION['compositions_flash'] = ['type' => 'error', 'message' => 'The composition could not be saved. Please check the information and try again.'];
    } catch (RuntimeException $e) {
        $_SESSION['compositions_flash'] = ['type' => 'error', 'message' => $e->getMessage()];
    }

    header('Location: compositions.php');
    exit;
}

// Summary cards.
$summaryResult = $conn->query(
    "SELECT COUNT(*) AS total_compositions,
            COALESCE(SUM(publication_status = 'draft'), 0) AS draft_compositions,
            COALESCE(SUM(publication_status = 'published'), 0) AS published_compositions,
            COALESCE(SUM(publication_status = 'archived'), 0) AS archived_compositions
     FROM compositions"
);
$summary = $summaryResult->fetch_assoc();

// Load categories for the form. Active categories are offered for new assignments.
$categoryResult = $conn->query(
    'SELECT category_id, category_name, is_active
     FROM music_categories
     ORDER BY is_active DESC, sort_order ASC, category_name ASC'
);
$categoryRows = $categoryResult->fetch_all(MYSQLI_ASSOC);

// Search by title or composer name. Show the newest 100 matching records.
$search = trim((string) ($_GET['q'] ?? ''));
if ($search !== '') {
    $like = '%' . $search . '%';
    $stmt = $conn->prepare(
        "SELECT c.composition_id, c.title, c.composer_name, c.description,
                c.key_signature, c.time_signature, c.primary_instrument,
                c.difficulty_level, c.publication_status, c.created_at,
                mc.category_name,
                (SELECT COUNT(*) FROM music_files mf
                 WHERE mf.composition_id = c.composition_id
                   AND mf.file_type = 'sheet_pdf' AND mf.is_active = 1) AS pdf_count,
                (SELECT COUNT(*) FROM music_files mf
                 WHERE mf.composition_id = c.composition_id
                   AND mf.file_type IN ('audio','midi') AND mf.is_active = 1) AS media_count
         FROM compositions c
         LEFT JOIN music_categories mc ON mc.category_id = c.category_id
         WHERE c.title LIKE ? OR c.composer_name LIKE ?
         ORDER BY c.updated_at DESC, c.composition_id DESC
         LIMIT 100"
    );
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    $compositionRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $result = $conn->query(
        "SELECT c.composition_id, c.title, c.composer_name, c.description,
                c.key_signature, c.time_signature, c.primary_instrument,
                c.difficulty_level, c.publication_status, c.created_at,
                mc.category_name,
                (SELECT COUNT(*) FROM music_files mf
                 WHERE mf.composition_id = c.composition_id
                   AND mf.file_type = 'sheet_pdf' AND mf.is_active = 1) AS pdf_count,
                (SELECT COUNT(*) FROM music_files mf
                 WHERE mf.composition_id = c.composition_id
                   AND mf.file_type IN ('audio','midi') AND mf.is_active = 1) AS media_count
         FROM compositions c
         LEFT JOIN music_categories mc ON mc.category_id = c.category_id
         ORDER BY c.updated_at DESC, c.composition_id DESC
         LIMIT 100"
    );
    $compositionRows = $result->fetch_all(MYSQLI_ASSOC);
}

$totalListed = count($compositionRows);


$editing = is_array($editComposition);
$formValues = $editing ? $editComposition : [
    'composition_id' => 0,
    'category_id' => '',
    'title' => '',
    'composer_name' => '',
    'description' => '',
    'key_signature' => '',
    'time_signature' => '',
    'primary_instrument' => '',
    'difficulty_level' => 'not_specified',
    'publication_status' => 'draft',
];
$showForm = $editing || isset($_GET['new']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $escape($pageTitle) ?> | TZEVAOT Music Academy</title>
    <link rel="stylesheet" href="../assets/library.css">
<link rel="stylesheet" href="../assets/admin-sidebar.css"></head>
<body class="compositions-page">
<div class="app-shell">
    <?php require __DIR__ . "/library-nav.php"; ?>

    <main class="main-content">
        <div class="compositions-content">
            <div class="breadcrumb"><a href="../dashboard.php">Dashboard</a> / Music Library / My Compositions</div>
            <div class="page-heading">
                <div>
                    <h2>My Compositions</h2>
                    <p>Catalogue Matthias's original music works and organise each composition in the library.</p>
                </div>
                <div class="heading-actions">
                    <a class="btn btn-light" href="../dashboard.php">← Dashboard</a>
                    <a class="btn btn-gold" href="compositions.php?new=1#composition-form">＋ Add Composition</a>
                </div>
            </div>

            <?php if (is_array($flash) && !empty($flash['message'])): ?>
                <div class="notice <?= $escape($flash['type'] ?? 'success') ?>" role="status"><?= $escape($flash['message']) ?></div>
            <?php endif; ?>

            <section class="composition-stats" aria-label="Composition summary">
                <article class="composition-stat"><div class="stat-icon">♫</div><div><span>Total Compositions</span><strong><?= number_format((int) $summary['total_compositions']) ?></strong></div></article>
                <article class="composition-stat"><div class="stat-icon">✎</div><div><span>Draft</span><strong><?= number_format((int) $summary['draft_compositions']) ?></strong></div></article>
                <article class="composition-stat"><div class="stat-icon">✓</div><div><span>Published</span><strong><?= number_format((int) $summary['published_compositions']) ?></strong></div></article>
                <article class="composition-stat"><div class="stat-icon">▣</div><div><span>Archived</span><strong><?= number_format((int) $summary['archived_compositions']) ?></strong></div></article>
            </section>

            <div class="composition-layout <?= $showForm ? 'form-open' : '' ?>">
                <?php if ($showForm): ?>
                <section class="composition-card" id="composition-form">
                    <div class="composition-card-head">
                        <h3><?= $editing ? 'Edit Composition' : 'Add New Composition' ?></h3>
                        <a class="close-form" href="compositions.php" aria-label="Close form">×</a>
                    </div>
                    <div class="composition-card-body">
                        <form method="POST" action="compositions.php">
                            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['compositions_csrf']) ?>">
                            <input type="hidden" name="action" value="save">
                            <input type="hidden" name="composition_id" value="<?= (int) $formValues['composition_id'] ?>">

                            <div class="form-field">
                                <label for="title">Composition Title <span class="required">*</span></label>
                                <input id="title" name="title" type="text" maxlength="220" value="<?= $escape($formValues['title']) ?>" required>
                            </div>
                            <div class="form-field">
                                <label for="composer_name">Composer</label>
                                <input id="composer_name" name="composer_name" type="text" maxlength="160" value="<?= $escape($formValues['composer_name']) ?>" placeholder="e.g. Matthias Msafiri">
                            </div>
                            <div class="form-field">
                                <label for="category_id">Category</label>
                                <select id="category_id" name="category_id">
                                    <option value="">Uncategorised</option>
                                    <?php foreach ($categoryRows as $category): ?>
                                        <?php
                                            $categoryValue = (string) $category['category_id'];
                                            $selectedCategory = (string) ($formValues['category_id'] ?? '') === $categoryValue;
                                            $inactiveLabel = ((int) $category['is_active'] === 1) ? '' : ' (Inactive — current assignments only)';
                                        ?>
                                        <?php if ((int) $category['is_active'] === 1 || $selectedCategory): ?>
                                            <option value="<?= (int) $category['category_id'] ?>" <?= $selectedCategory ? 'selected' : '' ?>><?= $escape($category['category_name'] . $inactiveLabel) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="form-field">
                                    <label for="key_signature">Key Signature</label>
                                    <input id="key_signature" name="key_signature" type="text" maxlength="40" value="<?= $escape($formValues['key_signature']) ?>" placeholder="e.g. G Major">
                                </div>
                                <div class="form-field">
                                    <label for="time_signature">Time Signature</label>
                                    <input id="time_signature" name="time_signature" type="text" maxlength="20" value="<?= $escape($formValues['time_signature']) ?>" placeholder="e.g. 4/4">
                                </div>
                            </div>
                            <div class="form-field">
                                <label for="primary_instrument">Primary Instrument</label>
                                <input id="primary_instrument" name="primary_instrument" type="text" maxlength="100" value="<?= $escape($formValues['primary_instrument']) ?>" placeholder="e.g. Piano, Violin, Choir">
                            </div>
                            <div class="form-row">
                                <div class="form-field">
                                    <label for="difficulty_level">Difficulty</label>
                                    <select id="difficulty_level" name="difficulty_level">
                                        <?php foreach ($difficultyOptions as $value => $label): ?>
                                            <option value="<?= $escape($value) ?>" <?= $formValues['difficulty_level'] === $value ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="publication_status">Library Status</label>
                                    <select id="publication_status" name="publication_status">
                                        <?php foreach ($statusOptions as $value => $label): ?>
                                            <option value="<?= $escape($value) ?>" <?= $formValues['publication_status'] === $value ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-field">
                                <label for="description">Description / Notes</label>
                                <textarea id="description" name="description" maxlength="12000" placeholder="Write a short description, background or performance notes..."><?= $escape($formValues['description']) ?></textarea>
                            </div>
                            <p class="form-hint">This form records composition details only. PDF, MIDI and supported audio files can all be attached together in Music Files. Choosing Published records the library status; the public store is not enabled by this action alone.</p>
                            <div class="form-actions">
                                <button class="btn btn-gold" type="submit"><?= $editing ? 'Save Changes' : 'Create Composition' ?></button>
                                <a class="btn btn-light" href="compositions.php">Cancel</a>
                            </div>
                        </form>
                    </div>
                </section>
                <?php endif; ?>

                <section class="composition-card list-card">
                    <div class="composition-card-head list-head">
                        <h3 id="compositions-list-title">All Compositions <span class="table-count"><?= number_format((int) $summary['total_compositions']) ?></span></h3>
                        <form class="search-form" method="GET" action="compositions.php">
                            <input type="search" name="q" value="<?= $escape($search) ?>" placeholder="Search title or composer..." aria-label="Search compositions">
                            <button type="submit">Search</button>
                            <?php if ($search !== ''): ?><a href="compositions.php" class="clear-search">Clear</a><?php endif; ?>
                        </form>
                    </div>
                    <div class="table-wrap" role="region" aria-labelledby="compositions-list-title" tabindex="0">
                        <?php if ($totalListed > 0): ?>
                        <table class="compositions-table" role="table">
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col" role="columnheader">Composition</th>
                                    <th scope="col" role="columnheader">Category</th>
                                    <th scope="col" role="columnheader">Music Details</th>
                                    <th scope="col" role="columnheader">Files</th>
                                    <th scope="col" role="columnheader">Status</th>
                                    <th scope="col" role="columnheader">Actions</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                            <?php foreach ($compositionRows as $composition): ?>
                                <?php
                                    $status = (string) $composition['publication_status'];
                                    $statusClass = in_array($status, ['draft', 'published', 'archived'], true) ? $status : 'draft';
                                    $details = [];
                                    if (!empty($composition['key_signature'])) $details[] = 'Key: ' . $composition['key_signature'];
                                    if (!empty($composition['time_signature'])) $details[] = 'Time: ' . $composition['time_signature'];
                                    if (!empty($composition['primary_instrument'])) $details[] = $composition['primary_instrument'];
                                ?>
                                <tr role="row">
                                    <td role="cell"><span class="composition-cell-label" aria-hidden="true">Composition</span>
                                        <div class="composition-name"><?= $escape($composition['title']) ?></div>
                                        <div class="composition-subline"><?= $escape($composition['composer_name'] ?: 'Composer not specified') ?></div>
                                        <?php if (!empty($composition['description'])): ?><div class="composition-description"><?= $escape(mb_strimwidth((string) $composition['description'], 0, 110, '…')) ?></div><?php endif; ?>
                                    </td>
                                    <td role="cell"><span class="composition-cell-label" aria-hidden="true">Category</span><?= $escape($composition['category_name'] ?? 'Uncategorised') ?></td>
                                    <td role="cell"><span class="composition-cell-label" aria-hidden="true">Music details</span><?= $escape($details ? implode(' · ', $details) : '—') ?><small class="detail-subline"><?= $escape($difficultyOptions[$composition['difficulty_level']] ?? 'Not specified') ?></small></td>
                                    <td role="cell"><span class="composition-cell-label" aria-hidden="true">Files</span><span class="count-pill"><?= (int) $composition['pdf_count'] ?> PDF</span><span class="count-pill media-pill"><?= (int) $composition['media_count'] ?> Media</span></td>
                                    <td role="cell"><span class="composition-cell-label" aria-hidden="true">Status</span><span class="status-pill <?= $statusClass ?>"><?= $escape(ucfirst($status)) ?></span></td>
                                    <td role="cell"><span class="composition-cell-label" aria-hidden="true">Actions</span>
                                        <div class="row-actions">
                                            <a class="action-link" href="compositions.php?edit=<?= (int) $composition['composition_id'] ?>#composition-form">Edit</a>
                                            <a class="action-link" href="music-files.php?composition_id=<?= (int) $composition['composition_id'] ?>#upload-form">Manage Files</a>
                                            <?php if ($status !== 'archived'): ?>
                                                <form method="POST" action="compositions.php" onsubmit="return confirm('Archive this composition? The record and its files will be kept.');">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['compositions_csrf']) ?>">
                                                    <input type="hidden" name="action" value="archive">
                                                    <input type="hidden" name="composition_id" value="<?= (int) $composition['composition_id'] ?>">
                                                    <button class="action-link archive-action" type="submit">Archive</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" action="compositions.php" onsubmit="return confirm('Restore this composition to Draft?');">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['compositions_csrf']) ?>">
                                                    <input type="hidden" name="action" value="restore">
                                                    <input type="hidden" name="composition_id" value="<?= (int) $composition['composition_id'] ?>">
                                                    <button class="action-link restore-action" type="submit">Restore</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-icon">♫</div>
                                <strong><?= $search !== '' ? 'No matching compositions found' : 'No compositions have been added yet' ?></strong>
                                <p><?= $search !== '' ? 'Try another title or composer name.' : 'Start building the music catalogue by adding the first composition.' ?></p>
                                <?php if ($search === ''): ?><a class="btn btn-gold" href="compositions.php?new=1#composition-form">＋ Add First Composition</a><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="table-footer">Showing <?= $totalListed ?> most recent matching record<?= $totalListed === 1 ? '' : 's' ?> (maximum 100 per view).</div>
                </section>
            </div>
        </div>
    <footer>Designed &amp; Developed by Process Faida Technology &amp; Digital Solutions.</footer>
</main>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

</body>
</html>
