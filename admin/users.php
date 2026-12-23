<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);
    if ($action === 'deactivate' && $userId > 0) {
        $r = admin_set_user_active($userId, 0);
        flash($r['success'] ? 'success' : 'danger', $r['success'] ? 'User deactivated.' : ($r['error'] ?? 'Failed.'));
    } elseif ($action === 'activate' && $userId > 0) {
        $r = admin_set_user_active($userId, 1);
        flash($r['success'] ? 'success' : 'danger', $r['success'] ? 'User activated.' : ($r['error'] ?? 'Failed.'));
    }
    $qs = http_build_query(array_intersect_key($_GET, array_flip(['role','active','q','page'])));
    redirect(APP_URL . '/admin/users.php' . ($qs ? '?' . $qs : ''));
}

$roleFilter = $_GET['role'] ?? '';
$activeFilter = $_GET['active'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = ["1=1"];
$params = [];
if (in_array($roleFilter, ['seeker','company','admin'], true)) {
    $where[] = "u.user_role = :role"; $params[':role'] = $roleFilter;
}
if ($activeFilter === '1' || $activeFilter === '0') {
    $where[] = "u.is_active = :a"; $params[':a'] = (int) $activeFilter;
}
if ($q !== '') {
    $where[] = "(u.user_name LIKE :q OR u.user_email LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM users u $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT u.*,
               c.company_name, c.verification_status
        FROM users u
        LEFT JOIN companies c ON c.user_id = u.user_id
        $whereSql
        ORDER BY u.created_at DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

render_area_header('admin', 'users', 'Users', $user);
?>

<div class="card">
    <h3>All users (<?= number_format($total) ?>)</h3>

    <form method="get" class="form-row" style="margin-bottom:1rem;">
        <div class="form-group mb-0">
            <label class="form-label">Role</label>
            <select class="form-control" name="role">
                <option value="">All roles</option>
                <?php foreach (['seeker'=>'Seeker','company'=>'Company','admin'=>'Admin'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $roleFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Status</label>
            <select class="form-control" name="active">
                <option value="">All</option>
                <option value="1" <?= $activeFilter === '1' ? 'selected' : '' ?>>Active</option>
                <option value="0" <?= $activeFilter === '0' ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <div class="form-group mb-0" style="flex:2;">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Name, email">
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(APP_URL) ?>/admin/users.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($users)): ?>
        <div class="empty"><h3>No users match your filters</h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th>Last login</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <div class="strong"><?= e($u['user_name']) ?></div>
                                <div class="small muted"><?= e($u['user_email']) ?></div>
                                <?php if (!empty($u['company_name'])): ?>
                                    <div class="small muted"><?= e($u['company_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-soft"><?= e($u['user_role']) ?></span></td>
                            <td>
                                <?php if ((int) $u['is_active'] === 1): ?>
                                    <span class="badge badge-success">Active</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e(time_ago($u['created_at'])) ?></td>
                            <td><?= $u['last_login'] ? e(time_ago($u['last_login'])) : 'Never' ?></td>
                            <td>
                                <div class="flex gap-1 wrap">
                                    <?php if ($u['user_role'] === 'company'): ?>
                                        <a href="<?= e(APP_URL) ?>/admin/companies.php?q=<?= urlencode($u['company_name']) ?>" class="btn btn-ghost btn-sm">Company</a>
                                    <?php endif; ?>
                                    <?php if ((int) $u['is_active'] === 1 && (int) $u['user_id'] !== (int) $user['user_id']): ?>
                                        <form method="post" style="margin:0;" onsubmit="return confirm('Deactivate this user?');">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="deactivate">
                                            <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                            <button class="btn btn-danger btn-sm" type="submit">Deactivate</button>
                                        </form>
                                    <?php elseif ((int) $u['is_active'] === 0): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="activate">
                                            <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                            <button class="btn btn-primary btn-sm" type="submit">Activate</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/admin/users.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>