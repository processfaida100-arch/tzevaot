<?php
require_once __DIR__ . '/library-init.php';

date_default_timezone_set('Africa/Dar_es_Salaam');
$pageTitle = 'Music Categories';
$adminName = $_SESSION['admin'] ?? 'Administrator';
$adminId = $libraryAdminId;

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

if (empty($_SESSION['categories_csrf'])) {
    $_SESSION['categories_csrf'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['categories_flash'])) {
    $_SESSION['categories_flash'] = null;
}

$flash = $_SESSION['categories_flash'];
unset($_SESSION['categories_flash']);

/** Create a URL-safe slug and keep it unique in the music_categories table. */
function makeUniqueCategorySlug(mysqli $conn, string $name, int $excludeId = 0): string
{
    $slug = strtolower(trim($name));
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug);
        if ($converted !== false) {
            $slug = $converted;
        }
    }
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'category';
    }

    $base = substr($slug, 0, 100);
    $candidate = $base;
    $suffix = 2;

    while (true) {
        $stmt = $conn->prepare(
            'SELECT category_id FROM music_categories WHERE category_slug = ? AND category_id <> ? LIMIT 1'
        );
        $stmt->bind_param('si', $candidate, $excludeId);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$exists) {
            return $candidate;
        }

        $tail = '-' . $suffix;
        $candidate = substr($base, 0, 120 - strlen($tail)) . $tail;
        $suffix++;
    }
}

/** Write an audit record without interrupting the category operation if logging fails. */
function writeCategoryActivity(mysqli $conn, int $adminId, string $action, string $description, int $categoryId): void
{
    try {
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $stmt = $conn->prepare(
            'INSERT INTO activity_logs
             (admin_id, action_type, description, related_table, related_record_id, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $relatedTable = 'music_categories';
        $stmt->bind_param('isssis', $adminId, $action, $description, $relatedTable, $categoryId, $ipAddress);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('Category activity log error: ' . $e->getMessage());
    }
}

// Process create, update and status changes using POST/Redirect/GET.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($postedToken) || !hash_equals($_SESSION['categories_csrf'], $postedToken)) {
        $_SESSION['categories_flash'] = ['type' => 'error', 'message' => 'Your session request could not be verified. Refresh the page and try again.'];
        header('Location: categories.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save') {
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $categoryName = trim((string) ($_POST['category_name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $sortOrder = filter_var($_POST['sort_order'] ?? 0, FILTER_VALIDATE_INT);

            if ($sortOrder === false || $sortOrder < 0 || $sortOrder > 65535) {
                throw new RuntimeException('Sort order must be a whole number between 0 and 65535.');
            }
            if ($categoryName === '' || mb_strlen($categoryName) > 100) {
                throw new RuntimeException('Enter a category name of up to 100 characters.');
            }
            if (mb_strlen($description) > 6000) {
                throw new RuntimeException('The description is too long.');
            }

            $slug = makeUniqueCategorySlug($conn, $categoryName, $categoryId);
            $descriptionValue = $description === '' ? null : $description;

            if ($categoryId > 0) {
                $stmt = $conn->prepare(
                    'UPDATE music_categories
                     SET category_name = ?, category_slug = ?, description = ?, sort_order = ?
                     WHERE category_id = ?'
                );
                $stmt->bind_param('sssii', $categoryName, $slug, $descriptionValue, $sortOrder, $categoryId);
                $stmt->execute();
                $stmt->close();

                writeCategoryActivity($conn, $adminId, 'category_updated', 'Updated music category: ' . $categoryName, $categoryId);
                $_SESSION['categories_flash'] = ['type' => 'success', 'message' => 'Category updated successfully.'];
            } else {
                require_once __DIR__ . '/../includes/category-donut-colors.php';
                $donutColor = newCategoryDonutColor($conn, $categoryName);
                $stmt = $conn->prepare(
                    'INSERT INTO music_categories (category_name, category_slug, description, sort_order, donut_color)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('sssis', $categoryName, $slug, $descriptionValue, $sortOrder, $donutColor);
                $stmt->execute();
                $newId = (int) $stmt->insert_id;
                $stmt->close();

                writeCategoryActivity($conn, $adminId, 'category_created', 'Created music category: ' . $categoryName, $newId);
                $_SESSION['categories_flash'] = ['type' => 'success', 'message' => 'Category created successfully.'];
            }
        } elseif ($action === 'toggle_status') {
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            if ($categoryId < 1) {
                throw new RuntimeException('Invalid category selected.');
            }

            $stmt = $conn->prepare(
                'UPDATE music_categories SET is_active = IF(is_active = 1, 0, 1) WHERE category_id = ?'
            );
            $stmt->bind_param('i', $categoryId);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();

            if ($changed < 1) {
                throw new RuntimeException('The category was not found or its status did not change.');
            }

            $statusStmt = $conn->prepare('SELECT category_name, is_active FROM music_categories WHERE category_id = ?');
            $statusStmt->bind_param('i', $categoryId);
            $statusStmt->execute();
            $statusRow = $statusStmt->get_result()->fetch_assoc();
            $statusStmt->close();

            if ($statusRow) {
                $statusText = ((int) $statusRow['is_active'] === 1) ? 'activated' : 'deactivated';
                writeCategoryActivity($conn, $adminId, 'category_status_changed', ucfirst($statusText) . ' music category: ' . $statusRow['category_name'], $categoryId);
                $_SESSION['categories_flash'] = ['type' => 'success', 'message' => 'Category ' . $statusText . ' successfully.'];
            }
        } else {
            throw new RuntimeException('Unknown category action.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Music category operation error: ' . $e->getMessage());
        if ((int) $e->getCode() === 1062) {
            $_SESSION['categories_flash'] = ['type' => 'error', 'message' => 'A category with that name already exists. Choose a different name.'];
        } else {
            $_SESSION['categories_flash'] = ['type' => 'error', 'message' => 'The category could not be saved. Please check the information and try again.'];
        }
    } catch (RuntimeException $e) {
        $_SESSION['categories_flash'] = ['type' => 'error', 'message' => $e->getMessage()];
    }

    header('Location: categories.php');
    exit;
}

// Load selected category for editing, if requested.
$editCategory = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId && $editId > 0) {
    $stmt = $conn->prepare(
        'SELECT category_id, category_name, description, sort_order
         FROM music_categories WHERE category_id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editCategory = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$editCategory) {
        $flash = ['type' => 'error', 'message' => 'The selected category could not be found.'];
    }
}

// Summary figures and category list. Subqueries avoid duplicate counts from joins.
$summaryResult = $conn->query(
    "SELECT COUNT(*) AS total_categories,
            COALESCE(SUM(is_active = 1), 0) AS active_categories,
            COALESCE(SUM(is_active = 0), 0) AS inactive_categories
     FROM music_categories"
);
$summary = $summaryResult->fetch_assoc();

$categoriesResult = $conn->query(
    "SELECT mc.category_id, mc.category_name, mc.category_slug,
            mc.description, mc.sort_order, mc.is_active, mc.created_at,
            (SELECT COUNT(*) FROM compositions c
             WHERE c.category_id = mc.category_id) AS composition_count,
            (SELECT COUNT(*) FROM compositions c WHERE c.category_id = mc.category_id
              AND c.publication_status = 'published' AND mc.is_active = 1) AS public_count,
            (SELECT COUNT(*)
             FROM compositions c
             INNER JOIN music_files mf ON mf.composition_id = c.composition_id
             WHERE c.category_id = mc.category_id
               AND mf.file_type = 'sheet_pdf'
               AND mf.is_active = 1) AS sheet_count
     FROM music_categories mc
     ORDER BY mc.sort_order ASC, mc.category_name ASC"
);
$categoryRows = $categoriesResult->fetch_all(MYSQLI_ASSOC);


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $escape($pageTitle) ?> | TZEVAOT Music Academy</title>
    <link rel="stylesheet" href="../assets/library.css">
<link rel="stylesheet" href="../assets/admin-sidebar.css">
<link rel="stylesheet" href="../language/switch.css">
<script defer src="../language/messages.js"></script>
<script defer src="../language/switch.js"></script>
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . "/library-nav.php"; ?>

    <main class="main-content">
        <div class="categories-content">
            <div class="breadcrumb"><a href="../dashboard.php">Dashboard</a> / Music Library / Categories</div>
            <div class="page-heading">
                <div>
                    <h2>Music Categories</h2>
                    <p>Organise the music library by genre, collection and instrument category.</p>
                </div>
                <div class="heading-actions">
                    <a class="btn btn-light" href="../dashboard.php">← Dashboard</a>
                    <a class="btn btn-gold" href="categories.php#category-form">＋ Add Category</a>
                </div>
            </div>

            <?php if ($flash): ?>
                <div class="notice <?= $escape($flash['type']) ?>" role="status"><?= $escape($flash['message']) ?></div>
            <?php endif; ?>

            <section class="category-stats" aria-label="Category summary">
                <article class="category-stat"><span class="stat-icon">▱</span><div><span>Total Categories</span><strong><?= (int) $summary['total_categories'] ?></strong></div></article>
                <article class="category-stat"><span class="stat-icon">✓</span><div><span>Active Categories</span><strong><?= (int) $summary['active_categories'] ?></strong></div></article>
                <article class="category-stat"><span class="stat-icon">Ⅱ</span><div><span>Inactive Categories</span><strong><?= (int) $summary['inactive_categories'] ?></strong></div></article>
            </section>

            <div class="category-layout">
                <section class="category-card" id="category-form">
                    <div class="category-card-head">
                        <h3><?= $editCategory ? 'Edit Category' : 'Add New Category' ?></h3>
                    </div>
                    <div class="category-card-body form-card-body">
                        <form method="POST" action="categories.php" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['categories_csrf']) ?>">
                            <input type="hidden" name="action" value="save">
                            <input type="hidden" name="category_id" value="<?= $editCategory ? (int) $editCategory['category_id'] : 0 ?>">

                            <div class="form-field">
                                <label for="category_name">Category Name <span aria-hidden="true">*</span></label>
                                <input type="text" id="category_name" name="category_name" maxlength="100" required value="<?= $escape($editCategory['category_name'] ?? '') ?>" placeholder="e.g. Hymns">
                            </div>

                            <div class="form-field">
                                <label for="description">Description</label>
                                <textarea id="description" name="description" maxlength="6000" placeholder="Briefly describe this music category..."><?= $escape($editCategory['description'] ?? '') ?></textarea>
                            </div>

                            <div class="form-field">
                                <label for="sort_order">Display Order</label>
                                <input type="number" id="sort_order" name="sort_order" min="0" max="65535" step="1" required value="<?= (int) ($editCategory['sort_order'] ?? ((int) $summary['total_categories'] + 1)) ?>">
                                <small class="form-hint">Lower numbers appear first in category lists.</small>
                            </div>

                            <div class="form-actions">
                                <button class="btn btn-gold" type="submit"><?= $editCategory ? 'Save Changes' : 'Create Category' ?></button>
                                <?php if ($editCategory): ?>
                                    <a class="btn btn-light" href="categories.php">Cancel</a>
                                <?php else: ?>
                                    <button class="btn btn-light" type="reset">Clear Form</button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="category-card">
                    <div class="category-card-head">
                        <h3>All Categories</h3>
                        <span class="count-pill"><?= count($categoryRows) ?></span>
                    </div>
                    <?php if (!$categoryRows): ?>
                        <div class="empty-state">No categories have been created yet. Use the form to add the first category.</div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="categories-table">
                                <thead>
                                    <tr>
                                        <th>Category</th>
                                        <th>Compositions</th>
                                        <th>PDF Sheets</th>
                                        <th>Order</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($categoryRows as $category): ?>
                                    <tr>
                                        <td>
                                            <span class="category-name"><?= $escape($category['category_name']) ?></span>
                                            <span class="category-slug"><?= $escape($category['category_slug']) ?></span>
                                            <?php if (!empty($category['description'])): ?>
                                                <div class="category-description"><?= $escape($category['description']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="count-pill"><?= (int) $category['composition_count'] ?></span>
                                            <?php if ((int)$category['is_active'] === 1): ?>
                                                <a href="../index.php?view=all&amp;category=<?= (int)$category['category_id'] ?>#catalogue"><span>Published</span> (<?= (int)$category['public_count'] ?>)</a>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="count-pill"><?= (int) $category['sheet_count'] ?></span></td>
                                        <td><?= (int) $category['sort_order'] ?></td>
                                        <td><span class="status-pill <?= (int) $category['is_active'] === 1 ? 'active' : 'inactive' ?>"><?= (int) $category['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                                        <td>
                                            <div class="row-actions">
                                                <a class="action-link" href="categories.php?edit=<?= (int) $category['category_id'] ?>#category-form">Edit</a>
                                                <form method="POST" action="categories.php" onsubmit="return confirm('Change the status of this category?');">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['categories_csrf']) ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="category_id" value="<?= (int) $category['category_id'] ?>">
                                                    <button class="action-link toggle" type="submit"><?= (int) $category['is_active'] === 1 ? 'Deactivate' : 'Activate' ?></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    <footer>Designed &amp; Developed by Process Faida Technology &amp; Digital Solutions.</footer>
</main>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

</body>
</html>
