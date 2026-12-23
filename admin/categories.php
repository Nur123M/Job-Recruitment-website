<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();
$errors = [];

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['category_id'] ?? 0);

    if ($action === 'create') {
        $name = clean($_POST['category_name'] ?? '');
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name));
        $slug = trim($slug, '-');
        if ($name === '' || strlen($name) < 2) $errors[] = 'Category name is required.';
        if (!$errors) {
            $dup = $pdo->prepare("SELECT 1 FROM job_categories WHERE category_name = :n OR category_slug = :s LIMIT 1");
            $dup->execute([':n' => $name, ':s' => $slug]);
            if ($dup->fetchColumn()) {
                $errors[] = 'A category with this name or slug already exists.';
            } else {
                $pdo->prepare("INSERT INTO job_categories (category_name, category_slug) VALUES (:n, :s)")
                    ->execute([':n' => $name, ':s' => $slug]);
                admin_log('category_create', 'category:' . $pdo->lastInsertId(), $name);
                flash('success', 'Category created.');
                redirect(APP_URL . '/admin/categories.php');
            }
        }
    } elseif ($action === 'toggle' && $id > 0) {
        $pdo->prepare("UPDATE job_categories SET is_active = 1 - is_active WHERE category_id = :id")->execute([':id' => $id]);
        admin_log('category_toggle', 'category:' . $id);
        flash('success', 'Category updated.');
        redirect(APP_URL . '/admin/categories.php');
    } elseif ($action === 'delete' && $id > 0) {
        // Don't allow if jobs reference it — set them to NULL on delete via FK ON DELETE SET NULL
        $pdo->prepare("DELETE FROM job_categories WHERE category_id = :id")->execute([':id' => $id]);
        admin_log('category_delete', 'category:' . $id);
        flash('success', 'Category deleted.');
        redirect(APP_URL . '/admin/categories.php');
    }
}

$cats = $pdo->query("
    SELECT cat.*, (SELECT COUNT(*) FROM jobs j WHERE j.category_id = cat.category_id) AS job_count
    FROM job_categories cat
    ORDER BY cat.category_name ASC
")->fetchAll();

render_area_header('admin', 'categories', 'Job Categories', $user);
?>

<div class="card">
    <h3>Add a new category</h3>
    <?php if ($errors): ?>
        <div class="alert alert-danger"><ul style="margin:0;padding-left:1.1rem;"><?php foreach ($errors as $e): ?><li><?= e($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post" class="form-row" style="margin-bottom:1.5rem;">
        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group mb-0" style="flex:2;">
            <label class="form-label">Name</label>
            <input class="form-control" type="text" name="category_name" placeholder="e.g. Engineering" required>
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;">
            <button class="btn btn-primary" type="submit">Create category</button>
        </div>
    </form>

    <h3>All categories (<?= count($cats) ?>)</h3>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Name</th><th>Slug</th><th>Jobs</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($cats as $cat): ?>
                    <tr>
                        <td><?= e($cat['category_name']) ?></td>
                        <td><code><?= e($cat['category_slug']) ?></code></td>
                        <td><?= (int) $cat['job_count'] ?></td>
                        <td>
                            <span class="badge badge-<?= (int) $cat['is_active'] === 1 ? 'success' : 'soft' ?>">
                                <?= (int) $cat['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td>
                            <div class="flex gap-1 wrap">
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="category_id" value="<?= (int) $cat['category_id'] ?>">
                                    <button class="btn btn-ghost btn-sm"><?= (int) $cat['is_active'] === 1 ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                                <?php if ((int) $cat['job_count'] === 0): ?>
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Delete this category?');">
                                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="category_id" value="<?= (int) $cat['category_id'] ?>">
                                        <button class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_area_footer(); ?>