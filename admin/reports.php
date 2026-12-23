<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $reportId = (int) ($_POST['report_id'] ?? 0);
    if (in_array($action, ['reviewed','dismissed','action_taken'], true) && $reportId > 0) {
        $r = admin_resolve_report($reportId, $action);
        flash($r['success'] ? 'success' : 'danger', $r['success'] ? 'Report updated.' : ($r['error'] ?? 'Failed.'));
    }
    redirect(APP_URL . '/admin/reports.php');
}

$statusFilter = $_GET['status'] ?? 'open';
$where = ["1=1"];
$params = [];
if (in_array($statusFilter, ['open','reviewed','dismissed','action_taken'], true)) {
    $where[] = "r.report_status = :st"; $params[':st'] = $statusFilter;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT r.*, u.user_name AS reporter_name, u.user_email AS reporter_email
    FROM reported_items r
    LEFT JOIN users u ON u.user_id = r.reporter_user_id
    $whereSql
    ORDER BY r.created_at DESC
    LIMIT 200
");
$stmt->execute($params);
$reports = $stmt->fetchAll();

render_area_header('admin', 'reports', 'Reports', $user);
?>

<div class="card">
    <h3>Reported items</h3>

    <form method="get" class="form-row" style="margin-bottom:1rem; max-width:340px;">
        <div class="form-group mb-0">
            <label class="form-label">Status</label>
            <select class="form-control" name="status" onchange="this.form.submit()">
                <?php foreach (['open'=>'Open','reviewed'=>'Reviewed','dismissed'=>'Dismissed','action_taken'=>'Action taken'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $statusFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <?php if (empty($reports)): ?>
        <div class="empty"><h3>No reports in this status</h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Target</th>
                        <th>Reason</th>
                        <th>Reporter</th>
                        <th>Status</th>
                        <th>Reported</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $r): ?>
                        <tr>
                            <td><span class="badge badge-soft"><?= e($r['report_type']) ?></span></td>
                            <td>
                                <?php if ($r['report_type'] === 'job'): ?>
                                    <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $r['report_target_id'] ?>" target="_blank">Job #<?= (int) $r['report_target_id'] ?></a>
                                <?php else: ?>
                                    #<?= (int) $r['report_target_id'] ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($r['report_reason']) ?>
                                <?php if ($r['report_details']): ?><div class="small muted"><?= e($r['report_details']) ?></div><?php endif; ?>
                            </td>
                            <td>
                                <?= e($r['reporter_name'] ?: '—') ?>
                                <div class="small muted"><?= e($r['reporter_email'] ?: '') ?></div>
                            </td>
                            <td><span class="badge badge-<?= $r['report_status'] === 'open' ? 'danger' : ($r['report_status'] === 'action_taken' ? 'success' : 'soft') ?>"><?= e(ucfirst(str_replace('_',' ', $r['report_status']))) ?></span></td>
                            <td><?= e(time_ago($r['created_at'])) ?></td>
                            <td>
                                <div class="flex gap-1 wrap">
                                    <?php if ($r['report_status'] === 'open'): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="reviewed">
                                            <input type="hidden" name="report_id" value="<?= (int) $r['report_id'] ?>">
                                            <button class="btn btn-ghost btn-sm">Mark reviewed</button>
                                        </form>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="dismissed">
                                            <input type="hidden" name="report_id" value="<?= (int) $r['report_id'] ?>">
                                            <button class="btn btn-ghost btn-sm">Dismiss</button>
                                        </form>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="action_taken">
                                            <input type="hidden" name="report_id" value="<?= (int) $r['report_id'] ?>">
                                            <button class="btn btn-primary btn-sm">Action taken</button>
                                        </form>
                                    <?php endif; ?>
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