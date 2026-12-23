<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('company');
$company = get_company_by_user((int) $user['user_id']);
if (!$company) { redirect(APP_URL . '/auth/logout.php'); }
$companyId = (int) $company['company_id'];
$pdo = db();

// Actions: close / reopen / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $jobId  = (int) ($_POST['job_id'] ?? 0);
    $job = job_belongs_to_company($jobId, $companyId);
    if (!$job) {
        flash('danger', 'Job not found or does not belong to your company.');
        redirect(APP_URL . '/company/manage_jobs.php');
    }

    try {
        if ($action === 'close') {
            $pdo->prepare("UPDATE jobs SET job_status = 'closed' WHERE job_id = :j AND company_id = :c")
                ->execute([':j' => $jobId, ':c' => $companyId]);
            flash('success', 'Job closed.');
        } elseif ($action === 'reopen') {
            $pdo->prepare("UPDATE jobs SET job_status = 'open' WHERE job_id = :j AND company_id = :c")
                ->execute([':j' => $jobId, ':c' => $companyId]);
            flash('success', 'Job reopened.');
        } elseif ($action === 'delete') {
            $pdo->prepare("DELETE FROM jobs WHERE job_id = :j AND company_id = :c")
                ->execute([':j' => $jobId, ':c' => $companyId]);
            flash('success', 'Job deleted.');
        }
    } catch (Throwable $e) {
        error_log('Job action failed: ' . $e->getMessage());
        flash('danger', 'Action failed. Please try again.');
    }
    redirect(APP_URL . '/company/manage_jobs.php');
}

// Filters
$statusFilter = $_GET['status'] ?? '';
$where = ["j.company_id = :c"];
$params = [':c' => $companyId];
if (in_array($statusFilter, ['draft','open','closed','removed'], true)) {
    $where[] = "j.job_status = :st";
    $params[':st'] = $statusFilter;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT j.*, cat.category_name,
           (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.job_id) AS app_count
    FROM jobs j
    LEFT JOIN job_categories cat ON cat.category_id = j.category_id
    $whereSql
    ORDER BY j.created_at DESC
");
$stmt->execute($params);
$jobs = $stmt->fetchAll();

render_area_header('company', 'manage_jobs', 'Manage Jobs', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-3">
        <h3 class="mb-0">Your vacancies</h3>
        <a href="<?= e(APP_URL) ?>/company/post_job.php" class="btn btn-primary btn-sm">+ Post a job</a>
    </div>

    <form method="get" class="form-row" style="max-width: 400px; margin-bottom: 1rem;">
        <div class="form-group mb-0">
            <label class="form-label" for="status">Filter by status</label>
            <select class="form-control" id="status" name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                <?php foreach (['open'=>'Open','closed'=>'Closed','draft'=>'Draft','removed'=>'Removed'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $statusFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <?php if (empty($jobs)): ?>
        <div class="empty">
            <h3>No jobs yet</h3>
            <p>Post your first vacancy to start receiving applications.</p>
            <a href="<?= e(APP_URL) ?>/company/post_job.php" class="btn btn-primary">Post a job</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Category</th>
                        <th>Location</th>
                        <th>Type</th>
                        <th>Deadline</th>
                        <th>Status</th>
                        <th>Apps</th>
                        <th>Views</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jobs as $j): ?>
                        <?php
                        $isOpen = $j['job_status'] === 'open' && (empty($j['application_deadline']) || $j['application_deadline'] >= date('Y-m-d'));
                        $statusBadge = $j['job_status'];
                        if ($j['job_status'] === 'open' && $j['application_deadline'] && $j['application_deadline'] < date('Y-m-d')) {
                            $statusBadge = 'expired';
                        }
                        ?>
                        <tr>
                            <td>
                                <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $j['job_id'] ?>" target="_blank" class="strong">
                                    <?= e($j['job_title']) ?>
                                </a>
                            </td>
                            <td><?= e($j['category_name'] ?: '—') ?></td>
                            <td><?= e($j['job_location'] ?: '—') ?></td>
                            <td><?= e(ucwords(str_replace('_',' ', $j['employment_type']))) ?></td>
                            <td><?= $j['application_deadline'] ? e(date('M j, Y', strtotime($j['application_deadline']))) : '—' ?></td>
                            <td>
                                <span class="badge badge-<?= e($statusBadge === 'expired' ? 'danger' : ($statusBadge === 'open' ? 'success' : ($statusBadge === 'draft' ? 'warning' : 'soft'))) ?>">
                                    <?= e(ucfirst($statusBadge)) ?>
                                </span>
                            </td>
                            <td><a href="<?= e(APP_URL) ?>/company/applications.php?job_id=<?= (int) $j['job_id'] ?>"><?= (int) $j['app_count'] ?></a></td>
                            <td><?= (int) $j['views_count'] ?></td>
                            <td>
                                <div class="flex gap-1 wrap">
                                    <a href="<?= e(APP_URL) ?>/company/edit_job.php?id=<?= (int) $j['job_id'] ?>" class="btn btn-ghost btn-sm">Edit</a>
                                    <?php if ($j['job_status'] === 'open'): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="close">
                                            <input type="hidden" name="job_id" value="<?= (int) $j['job_id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm">Close</button>
                                        </form>
                                    <?php elseif ($j['job_status'] === 'closed' || $j['job_status'] === 'draft'): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="reopen">
                                            <input type="hidden" name="job_id" value="<?= (int) $j['job_id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm">Reopen</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Delete this job and all its applications? This cannot be undone.');">
                                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="job_id" value="<?= (int) $j['job_id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>