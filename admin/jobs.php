<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();

// POST: status changes
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $jobId = (int) ($_POST['job_id'] ?? 0);
    $reason = clean($_POST['reason'] ?? '');
    if ($action === 'remove' && $jobId > 0) {
        $r = admin_set_job_status($jobId, 'removed', $reason);
        flash($r['success'] ? 'success' : 'danger', $r['success'] ? 'Job removed from the platform.' : ($r['error'] ?? 'Failed.'));
    } elseif ($action === 'restore' && $jobId > 0) {
        $r = admin_set_job_status($jobId, 'open', $reason);
        flash($r['success'] ? 'success' : 'danger', $r['success'] ? 'Job restored to open.' : ($r['error'] ?? 'Failed.'));
    } elseif ($action === 'close' && $jobId > 0) {
        $r = admin_set_job_status($jobId, 'closed', $reason);
        flash($r['success'] ? 'success' : 'danger', $r['success'] ? 'Job closed.' : ($r['error'] ?? 'Failed.'));
    }
    $qs = http_build_query(array_intersect_key($_GET, array_flip(['status','company_id','q','page'])));
    redirect(APP_URL . '/admin/jobs.php' . ($qs ? '?' . $qs : ''));
}

$statusFilter = $_GET['status'] ?? '';
$companyFilter = (int) ($_GET['company_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = ["1=1"];
$params = [];
if (in_array($statusFilter, ['draft','open','closed','removed'], true)) {
    $where[] = "j.job_status = :st"; $params[':st'] = $statusFilter;
}
if ($companyFilter > 0) {
    $where[] = "j.company_id = :c"; $params[':c'] = $companyFilter;
}
if ($q !== '') {
    $where[] = "(j.job_title LIKE :q OR c.company_name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM jobs j JOIN companies c ON c.company_id = j.company_id $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT j.job_id, j.job_title, j.job_status, j.job_location, j.created_at,
               c.company_id, c.company_name,
               (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.job_id) AS app_count
        FROM jobs j
        JOIN companies c ON c.company_id = j.company_id
        $whereSql
        ORDER BY j.created_at DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$jobs = $stmt->fetchAll();

$companies = $pdo->query("SELECT company_id, company_name FROM companies ORDER BY company_name")->fetchAll();

render_area_header('admin', 'jobs', 'Jobs', $user);
?>

<div class="card">
    <h3>All jobs (<?= number_format($total) ?>)</h3>

    <form method="get" class="form-row" style="margin-bottom:1rem;">
        <div class="form-group mb-0">
            <label class="form-label">Status</label>
            <select class="form-control" name="status">
                <option value="">All</option>
                <?php foreach (['open'=>'Open','closed'=>'Closed','draft'=>'Draft','removed'=>'Removed'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $statusFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Company</label>
            <select class="form-control" name="company_id">
                <option value="">All companies</option>
                <?php foreach ($companies as $co): ?>
                    <option value="<?= (int) $co['company_id'] ?>" <?= $companyFilter === (int) $co['company_id'] ? 'selected' : '' ?>><?= e($co['company_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0" style="flex:2;">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Job title, company">
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(APP_URL) ?>/admin/jobs.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($jobs)): ?>
        <div class="empty"><h3>No jobs match your filters</h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Company</th>
                        <th>Location</th>
                        <th>Apps</th>
                        <th>Status</th>
                        <th>Posted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jobs as $j): ?>
                        <tr>
                            <td>
                                <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $j['job_id'] ?>" target="_blank" class="strong">
                                    <?= e($j['job_title']) ?>
                                </a>
                            </td>
                            <td><?= e($j['company_name']) ?></td>
                            <td><?= e($j['job_location'] ?: '—') ?></td>
                            <td><?= (int) $j['app_count'] ?></td>
                            <td>
                                <span class="badge badge-<?= $j['job_status'] === 'open' ? 'success' : ($j['job_status'] === 'removed' ? 'danger' : ($j['job_status'] === 'draft' ? 'warning' : 'soft')) ?>">
                                    <?= e(ucfirst($j['job_status'])) ?>
                                </span>
                            </td>
                            <td><?= e(time_ago($j['created_at'])) ?></td>
                            <td>
                                <div class="flex gap-1 wrap">
                                    <?php if ($j['job_status'] !== 'removed'): ?>
                                        <form method="post" style="margin:0;" onsubmit="return confirm('Remove this job? It will be hidden from job seekers.');">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="job_id" value="<?= (int) $j['job_id'] ?>">
                                            <button class="btn btn-danger btn-sm" type="submit">Remove</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="job_id" value="<?= (int) $j['job_id'] ?>">
                                            <button class="btn btn-primary btn-sm" type="submit">Restore</button>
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
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/admin/jobs.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>