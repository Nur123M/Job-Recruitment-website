<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();

$q = trim($_GET['q'] ?? '');
$type = $_GET['type'] ?? '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = ADMIN_LOGS_PER_PAGE;
$offset = ($page - 1) * $perPage;

$where = ["1=1"];
$params = [];
if ($q !== '') {
    $where[] = "(l.action_type LIKE :q OR l.action_target LIKE :q OR l.action_details LIKE :q OR u.user_name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
if ($type !== '') {
    $where[] = "l.action_type LIKE :t"; $params[':t'] = $type . '%';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM admin_activity_logs l LEFT JOIN users u ON u.user_id = l.admin_user_id $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT l.*, u.user_name AS admin_name
        FROM admin_activity_logs l
        LEFT JOIN users u ON u.user_id = l.admin_user_id
        $whereSql
        ORDER BY l.created_at DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

render_area_header('admin', 'logs', 'Activity Logs', $user);
?>

<div class="card">
    <h3>Admin activity logs (<?= number_format($total) ?>)</h3>

    <form method="get" class="form-row" style="margin-bottom:1rem;">
        <div class="form-group mb-0">
            <label class="form-label">Action prefix</label>
            <input class="form-control" type="text" name="type" value="<?= e($type) ?>" placeholder="e.g. company_, user_, job_">
        </div>
        <div class="form-group mb-0" style="flex:2;">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Any field">
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(APP_URL) ?>/admin/logs.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($logs)): ?>
        <div class="empty"><h3>No log entries</h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Admin</th>
                        <th>Action</th>
                        <th>Target</th>
                        <th>Details</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td><?= e(date('M j, Y H:i', strtotime($l['created_at']))) ?></td>
                            <td><?= e($l['admin_name'] ?: 'System') ?></td>
                            <td><code><?= e($l['action_type']) ?></code></td>
                            <td><?= e($l['action_target'] ?: '—') ?></td>
                            <td class="small muted"><?= e($l['action_details'] ?: '') ?></td>
                            <td class="small muted"><?= e($l['ip_address'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/admin/logs.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>