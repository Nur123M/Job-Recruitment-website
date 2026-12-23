<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('company');
$company = get_company_by_user((int) $user['user_id']);
if (!$company) redirect(APP_URL . '/auth/logout.php');
$companyId = (int) $company['company_id'];
$pdo = db();

// ---- Bulk actions (POST) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    if ($action === 'bulk_status') {
        $ids = array_map('intval', $_POST['application_ids'] ?? []);
        $newStatus = $_POST['bulk_status'] ?? '';
        $updated = bulk_update_application_status($companyId, $ids, $newStatus);
        if ($updated > 0) {
            flash('success', "Updated $updated application(s) to " . status_label($newStatus) . '.');
        } else {
            flash('warning', 'No applications were updated. Select at least one.');
        }
        $qs = http_build_query(array_intersect_key($_GET, array_flip(['job_id','status','q','page'])));
        redirect(APP_URL . '/company/applications.php' . ($qs ? '?' . $qs : ''));
    }
}

// ---- Single-row status/feedback actions (existing) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $appId = (int) ($_POST['application_id'] ?? 0);
    $app = $appId > 0 ? application_for_company($appId, $companyId) : null;
    if ($app) {
        try {
            if ($action === 'status') {
                $newStatus = $_POST['status'] ?? '';
                if (array_key_exists($newStatus, application_statuses())) {
                    $old = $app['status'];
                    $pdo->prepare("UPDATE applications SET status = :s WHERE application_id = :a")
                        ->execute([':s' => $newStatus, ':a' => $appId]);
                    notify_user((int) $app['seeker_user_id'], 'Application status updated',
                        'Your application for ' . $app['job_title'] . ' is now: ' . status_label($newStatus),
                        '/seeker/applications.php', 'application');
                    flash('success', 'Status changed from ' . status_label($old) . ' to ' . status_label($newStatus) . '.');
                }
            } elseif ($action === 'feedback') {
                $feedback = clean($_POST['feedback_text'] ?? '');
                if ($feedback !== '') {
                    $pdo->prepare("INSERT INTO application_feedback (application_id, company_id, feedback_text) VALUES (:a, :c, :f)")
                        ->execute([':a' => $appId, ':c' => $companyId, ':f' => $feedback]);
                    notify_user((int) $app['seeker_user_id'], 'New feedback on your application',
                        'Feedback from ' . $company['company_name'] . ' for ' . $app['job_title'],
                        '/seeker/applications.php', 'feedback');
                    flash('success', 'Feedback sent to applicant.');
                }
            }
        } catch (Throwable $e) {
            error_log('app action failed: ' . $e->getMessage());
            flash('danger', 'Action failed.');
        }
    }
    $qs = http_build_query(array_intersect_key($_GET, array_flip(['job_id','status','q','page'])));
    redirect(APP_URL . '/company/applications.php' . ($qs ? '?' . $qs : ''));
}

// ---- Filters + pagination ----
$jobFilter = (int) ($_GET['job_id'] ?? 0);
$statusFilter = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$where = ["j.company_id = :c"];
$params = [':c' => $companyId];
if ($jobFilter > 0) { $where[] = "a.job_id = :j"; $params[':j'] = $jobFilter; }
if ($statusFilter !== '' && array_key_exists($statusFilter, application_statuses())) {
    $where[] = "a.status = :st"; $params[':st'] = $statusFilter;
}
if ($q !== '') {
    $where[] = "(u.user_name LIKE :q OR u.user_email LIKE :q OR j.job_title LIKE :q OR js.seeker_headline LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$countSql = "SELECT COUNT(*) FROM applications a
             JOIN jobs j ON j.job_id = a.job_id
             JOIN job_seekers js ON js.seeker_id = a.seeker_id
             JOIN users u ON u.user_id = js.user_id
             $whereSql";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT a.application_id, a.status, a.applied_at, a.updated_at,
               j.job_id, j.job_title,
               u.user_id AS seeker_user_id, u.user_name AS seeker_name, u.user_email AS seeker_email,
               js.seeker_headline,
               (SELECT COUNT(*) FROM application_feedback f WHERE f.application_id = a.application_id) AS feedback_count
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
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

// Jobs for filter dropdown
$stmt = $pdo->prepare("SELECT job_id, job_title FROM jobs WHERE company_id = :c ORDER BY created_at DESC");
$stmt->execute([':c' => $companyId]);
$jobOpts = $stmt->fetchAll();

render_area_header('company', 'applications', 'Applications', $user);
?>

<div class="card">
    <h3>Applications received (<?= number_format($total) ?>)</h3>

    <form method="get" class="form-row" style="margin-bottom: 1rem;">
        <div class="form-group mb-0">
            <label class="form-label">Job</label>
            <select class="form-control" name="job_id">
                <option value="">All jobs</option>
                <?php foreach ($jobOpts as $jo): ?>
                    <option value="<?= (int) $jo['job_id'] ?>" <?= $jobFilter === (int) $jo['job_id'] ? 'selected' : '' ?>><?= e($jo['job_title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Status</label>
            <select class="form-control" name="status">
                <option value="">All statuses</option>
                <?php foreach (application_statuses() as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $statusFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Name, email, job title">
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(APP_URL) ?>/company/applications.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($apps)): ?>
        <div class="empty">
            <h3>No applications match your filters</h3>
            <p>Try changing the filter or clearing them.</p>
        </div>
    <?php else: ?>
        <form method="post" id="bulk-form">
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="bulk_status">

            <div class="bulk-bar" id="bulk-bar" style="display:none;">
                <span class="strong"><span id="bulk-count">0</span> selected</span>
                <select class="form-control" name="bulk_status" style="max-width:220px;">
                    <?php foreach (application_statuses() as $v=>$l): ?>
                        <option value="<?= e($v) ?>"><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <button type="button" class="btn btn-ghost btn-sm" onclick="clearSelection()">Clear</button>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:36px;">
                                <input type="checkbox" id="select-all">
                            </th>
                            <th>Applicant</th>
                            <th>Job</th>
                            <th>Applied</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($apps as $a): ?>
                            <tr>
                                <td>
                                    <input type="checkbox" name="application_ids[]" value="<?= (int) $a['application_id'] ?>" class="bulk-check">
                                </td>
                                <td>
                                    <div class="strong"><?= e($a['seeker_name']) ?></div>
                                    <div class="small muted"><?= e($a['seeker_email']) ?></div>
                                    <?php if ($a['seeker_headline']): ?><div class="small muted"><?= e($a['seeker_headline']) ?></div><?php endif; ?>
                                </td>
                                <td><?= e($a['job_title']) ?></td>
                                <td><?= e(time_ago($a['applied_at'])) ?></td>
                                <td>
                                    <span class="badge badge-<?= e(status_color($a['status'])) ?>"><?= e(status_label($a['status'])) ?></span>
                                    <?php if ((int) $a['feedback_count'] > 0): ?>
                                        <span class="badge badge-soft">💬 <?= (int) $a['feedback_count'] ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= e(APP_URL) ?>/company/application_view.php?id=<?= (int) $a['application_id'] ?>" class="btn btn-primary btn-sm">Review</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/company/applications.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
(function () {
    const selectAll = document.getElementById('select-all');
    const checks = document.querySelectorAll('.bulk-check');
    const bar = document.getElementById('bulk-bar');
    const count = document.getElementById('bulk-count');

    function updateBar() {
        const n = document.querySelectorAll('.bulk-check:checked').length;
        count.textContent = n;
        bar.style.display = n > 0 ? 'flex' : 'none';
    }
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checks.forEach(c => c.checked = selectAll.checked);
            updateBar();
        });
    }
    checks.forEach(c => c.addEventListener('change', updateBar));

    window.clearSelection = function () {
        if (selectAll) selectAll.checked = false;
        checks.forEach(c => c.checked = false);
        updateBar();
    };
})();
</script>

<?php render_area_footer(); ?>