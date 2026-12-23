<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$pdo = db();

$statusFilter = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = ["a.seeker_id = :s"];
$params = [':s' => $seekerId];

if ($statusFilter !== '' && array_key_exists($statusFilter, application_statuses() + ['withdrawn' => 'Withdrawn'])) {
    $where[] = "a.status = :st";
    $params[':st'] = $statusFilter;
}
if ($q !== '') {
    $where[] = "(j.job_title LIKE :q OR c.company_name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$countSql = "SELECT COUNT(*) FROM applications a
             JOIN jobs j ON j.job_id = a.job_id
             JOIN companies c ON c.company_id = j.company_id
             $whereSql";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT a.application_id, a.status, a.applied_at, a.updated_at,
               j.job_id, j.job_title, j.job_location, j.job_status, j.application_deadline,
               c.company_name, c.verification_status,
               (SELECT COUNT(*) FROM application_feedback f WHERE f.application_id = a.application_id) AS feedback_count,
               (SELECT COUNT(*) FROM interviews iv WHERE iv.application_id = a.application_id) AS interview_count
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        JOIN companies c ON c.company_id = j.company_id
        $whereSql
        ORDER BY a.applied_at DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$apps = $stmt->fetchAll();

// Status counts for summary chips
$stmt = $pdo->prepare("SELECT status, COUNT(*) AS n FROM applications WHERE seeker_id = :s GROUP BY status");
$stmt->execute([':s' => $seekerId]);
$counts = [];
foreach ($stmt->fetchAll() as $r) $counts[$r['status']] = (int) $r['n'];

$allStatuses = application_statuses() + ['withdrawn' => 'Withdrawn'];

render_area_header('seeker', 'applications', 'My Applications', $user);
?>

<div class="card">
    <h3>My applications (<?= number_format($total) ?>)</h3>

    <!-- Summary chips -->
    <div class="flex wrap gap-1 mb-3">
        <a href="<?= e(APP_URL) ?>/seeker/applications.php" class="badge <?= $statusFilter === '' ? 'badge-accent' : 'badge-soft' ?>" style="text-decoration:none;">
            All (<?= array_sum($counts) ?>)
        </a>
        <?php foreach ($allStatuses as $k => $lbl): ?>
            <?php if (!empty($counts[$k])): ?>
                <a href="<?= e(APP_URL) ?>/seeker/applications.php?status=<?= e($k) ?>"
                   class="badge badge-<?= $statusFilter === $k ? 'accent' : status_color($k) ?>"
                   style="text-decoration:none;">
                    <?= e($lbl) ?> (<?= $counts[$k] ?>)
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <form method="get" class="form-row" style="margin-bottom: 1rem;">
        <div class="form-group mb-0">
            <label class="form-label">Status</label>
            <select class="form-control" name="status">
                <option value="">All statuses</option>
                <?php foreach ($allStatuses as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $statusFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Job title or company">
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a href="<?= e(APP_URL) ?>/seeker/applications.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($apps)): ?>
        <div class="empty">
            <h3>No applications yet</h3>
            <p>Browse recommended or all jobs to apply.</p>
            <div class="flex gap-1" style="justify-content:center;">
                <a href="<?= e(APP_URL) ?>/seeker/recommended_jobs.php" class="btn btn-primary">Recommended jobs</a>
                <a href="<?= e(APP_URL) ?>/seeker/search_jobs.php" class="btn btn-ghost">Find jobs</a>
            </div>
        </div>
    <?php else: ?>
        <div class="app-list">
            <?php foreach ($apps as $a): ?>
                <a class="app-item" href="<?= e(APP_URL) ?>/seeker/application_view.php?id=<?= (int) $a['application_id'] ?>">
                    <div class="app-item-main">
                        <div class="strong"><?= e($a['job_title']) ?></div>
                        <div class="small muted">
                            <?= e($a['company_name']) ?>
                            <?php if ($a['verification_status'] === 'verified'): ?>
                                <span class="badge badge-success">Verified</span>
                            <?php endif; ?>
                            · <?= e($a['job_location'] ?: 'Unspecified') ?>
                        </div>
                        <div class="small muted">
                            Applied <?= e(time_ago($a['applied_at'])) ?>
                            · Last update <?= e(time_ago($a['updated_at'])) ?>
                            <?php if ((int) $a['feedback_count'] > 0): ?>
                                · 💬 <?= (int) $a['feedback_count'] ?> feedback
                            <?php endif; ?>
                            <?php if ((int) $a['interview_count'] > 0): ?>
                                · 📅 <?= (int) $a['interview_count'] ?> interview<?= (int) $a['interview_count'] > 1 ? 's' : '' ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="app-item-side">
                        <span class="badge badge-<?= e(status_color($a['status'])) ?>"><?= e(status_label($a['status'])) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/seeker/applications.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>