<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();

$statusFilter = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = ["1=1"];
$params = [];
if ($statusFilter !== '' && array_key_exists($statusFilter, application_statuses() + ['withdrawn' => 'Withdrawn'])) {
    $where[] = "a.status = :st"; $params[':st'] = $statusFilter;
}
if ($q !== '') {
    $where[] = "(u.user_name LIKE :q OR u.user_email LIKE :q OR j.job_title LIKE :q OR c.company_name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    JOIN companies c ON c.company_id = j.company_id
    JOIN job_seekers js ON js.seeker_id = a.seeker_id
    JOIN users u ON u.user_id = js.user_id
    $whereSql
");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT a.application_id, a.status, a.applied_at, a.updated_at,
               j.job_id, j.job_title, c.company_name,
               u.user_name AS seeker_name, u.user_email AS seeker_email
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        JOIN companies c ON c.company_id = j.company_id
        JOIN job_seekers js ON js.seeker_id = a.seeker_id
        JOIN users u ON u.user_id = js.user_id
        $whereSql
        ORDER BY a.applied_at DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$apps = $stmt->fetchAll();

render_area_header('admin', 'applications', 'Applications', $user);
?>

<div class="card">
    <h3>All applications (<?= number_format($total) ?>) — read-only</h3>
    <p class="small muted">Admins can view applications across the platform but do not change application statuses — that's the employer's responsibility.</p>

    <form method="get" class="form-row" style="margin-bottom:1rem;">
        <div class="form-group mb-0">
            <label class="form-label">Status</label>
            <select class="form-control" name="status">
                <option value="">All</option>
                <?php foreach (application_statuses() + ['withdrawn' => 'Withdrawn'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $statusFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0" style="flex:2;">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Applicant, email, job, company">
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(APP_URL) ?>/admin/applications.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($apps)): ?>
        <div class="empty"><h3>No applications match your filters</h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Applicant</th>
                        <th>Job</th>
                        <th>Company</th>
                        <th>Status</th>
                        <th>Applied</th>
                        <th>Last update</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($apps as $a): ?>
                        <tr>
                            <td>
                                <div class="strong"><?= e($a['seeker_name']) ?></div>
                                <div class="small muted"><?= e($a['seeker_email']) ?></div>
                            </td>
                            <td><?= e($a['job_title']) ?></td>
                            <td><?= e($a['company_name']) ?></td>
                            <td><span class="badge badge-<?= e(status_color($a['status'])) ?>"><?= e(status_label($a['status'])) ?></span></td>
                            <td><?= e(time_ago($a['applied_at'])) ?></td>
                            <td><?= e(time_ago($a['updated_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/admin/applications.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>