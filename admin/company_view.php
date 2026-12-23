<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$companyId = (int) ($_GET['id'] ?? 0);
$full = admin_get_company_full($companyId);
if (!$full) {
    flash('danger', 'Company not found.');
    redirect(APP_URL . '/admin/companies.php');
}
$company = $full['company'];
$verifications = $full['verifications'];

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $notes = clean($_POST['notes'] ?? '');
    if (in_array($action, ['approve','reject','suspend','reinstate','pending'], true)) {
        $r = admin_set_company_status($companyId, $action, $notes);
        flash($r['success'] ? 'success' : 'danger',
              $r['success'] ? 'Company status updated.' : ($r['error'] ?? 'Action failed.'));
        redirect(APP_URL . '/admin/company_view.php?id=' . $companyId);
    }
}

$pdo = db();
// Company jobs
$stmt = $pdo->prepare("
    SELECT j.job_id, j.job_title, j.job_status, j.created_at, j.views_count,
           (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.job_id) AS app_count
    FROM jobs j
    WHERE j.company_id = :c
    ORDER BY j.created_at DESC
    LIMIT 10
");
$stmt->execute([':c' => $companyId]);
$jobs = $stmt->fetchAll();

// Recent apps to this company
$stmt = $pdo->prepare("
    SELECT a.application_id, a.status, a.applied_at,
           j.job_title, u.user_name AS seeker_name, u.user_email AS seeker_email
    FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    JOIN job_seekers js ON js.seeker_id = a.seeker_id
    JOIN users u ON u.user_id = js.user_id
    WHERE j.company_id = :c
    ORDER BY a.applied_at DESC
    LIMIT 8
");
$stmt->execute([':c' => $companyId]);
$apps = $stmt->fetchAll();

$logoUrl = company_logo_url($company);

render_area_header('admin', 'companies', 'Company Detail', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-2">
        <div class="flex items-center gap-2">
            <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="" class="company-logo-lg">
            <?php else: ?>
                <span class="avatar-circle" style="width:64px;height:64px;font-size:1.4rem;"><?= e(initials($company['company_name'])) ?></span>
            <?php endif; ?>
            <div>
                <h2 class="mb-0"><?= e($company['company_name']) ?></h2>
                <div class="muted small">
                    <?= e($company['company_industry'] ?: '—') ?> ·
                    <span class="badge badge-<?= $company['verification_status'] === 'verified' ? 'success' : ($company['verification_status'] === 'pending' ? 'warning' : 'danger') ?>">
                        <?= e(ucfirst($company['verification_status'])) ?>
                    </span>
                </div>
            </div>
        </div>
        <a href="<?= e(APP_URL) ?>/admin/companies.php" class="btn btn-ghost btn-sm">← All companies</a>
    </div>

    <div class="row">
        <div style="flex:1 1 320px;">
            <h4>Contact & profile</h4>
            <p class="small">
                <strong>Contact:</strong> <?= e($company['contact_name']) ?><br>
                <strong>Email:</strong> <?= e($company['company_email']) ?><br>
                <strong>Phone:</strong> <?= e($company['company_phone'] ?: '—') ?><br>
                <strong>Address:</strong> <?= e($company['company_address'] ?: '—') ?><br>
                <strong>Website:</strong> <?= $company['company_website'] ? '<a href="' . e($company['company_website']) . '" target="_blank" rel="noopener">' . e($company['company_website']) . '</a>' : '—' ?><br>
                <strong>User account:</strong>
                    <?= (int) $company['user_active'] === 1 ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-danger">Inactive</span>' ?><br>
                <strong>Last login:</strong> <?= $company['last_login'] ? e(date('M j, Y H:i', strtotime($company['last_login']))) : 'Never' ?>
            </p>
            <?php if ($company['company_description']): ?>
                <h4>Description</h4>
                <p class="small" style="white-space:pre-line;"><?= e($company['company_description']) ?></p>
            <?php endif; ?>
        </div>

        <div style="flex:1 1 320px;">
            <h4>Verification actions</h4>
            <form method="post" class="form-group">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <label class="form-label">Notes (optional)</label>
                <textarea class="form-control" name="notes" rows="2" placeholder="Reason / notes for the audit log and notification"></textarea>
            </form>
            <div class="flex gap-1 wrap">
                <?php if ($company['verification_status'] !== 'verified'): ?>
                    <form method="post" style="margin:0;">
                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="approve">
                        <button class="btn btn-primary btn-sm">Approve</button>
                    </form>
                <?php endif; ?>
                <?php if ($company['verification_status'] === 'pending'): ?>
                    <form method="post" style="margin:0;" onsubmit="return confirm('Reject this company?');">
                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="reject">
                        <button class="btn btn-danger btn-sm">Reject</button>
                    </form>
                <?php endif; ?>
                <?php if ($company['verification_status'] === 'verified'): ?>
                    <form method="post" style="margin:0;" onsubmit="return confirm('Suspend this company?');">
                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="suspend">
                        <button class="btn btn-danger btn-sm">Suspend</button>
                    </form>
                <?php endif; ?>
                <?php if (in_array($company['verification_status'], ['suspended','rejected'], true)): ?>
                    <form method="post" style="margin:0;">
                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="reinstate">
                        <button class="btn btn-primary btn-sm">Reinstate</button>
                    </form>
                <?php endif; ?>
            </div>

            <h4 class="mt-3">Verification history</h4>
            <?php if (empty($verifications)): ?>
                <p class="muted small mb-0">No history yet.</p>
            <?php else: ?>
                <ul class="small" style="list-style:none;padding:0;margin:0;">
                    <?php foreach ($verifications as $v): ?>
                        <li style="padding:.5rem 0;border-bottom:1px solid var(--border);">
                            <strong><?= e(ucfirst($v['action'])) ?></strong>
                            · <?= e(date('M j, Y H:i', strtotime($v['created_at']))) ?>
                            <?php if ($v['actor_name']): ?> · by <?= e($v['actor_name']) ?><?php endif; ?>
                            <?php if ($v['notes']): ?><br><span class="muted"><?= e($v['notes']) ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="dash-grid" style="margin-top:1.25rem;">
    <section>
        <div class="card">
            <h3>Recent jobs (<?= count($jobs) ?>)</h3>
            <?php if (empty($jobs)): ?>
                <p class="muted small mb-0">No jobs posted.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($jobs as $j): ?>
                        <div class="mini-row">
                            <div>
                                <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $j['job_id'] ?>" target="_blank" class="strong"><?= e($j['job_title']) ?></a>
                                <div class="small muted"><?= (int) $j['app_count'] ?> apps · <?= (int) $j['views_count'] ?> views · <?= e(time_ago($j['created_at'])) ?></div>
                            </div>
                            <span class="badge badge-<?= $j['job_status'] === 'open' ? 'success' : ($j['job_status'] === 'removed' ? 'danger' : 'soft') ?>"><?= e(ucfirst($j['job_status'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <a href="<?= e(APP_URL) ?>/admin/jobs.php?company_id=<?= $companyId ?>" class="small mt-2">View all jobs for this company →</a>
            <?php endif; ?>
        </div>
    </section>

    <section>
        <div class="card">
            <h3>Recent applications</h3>
            <?php if (empty($apps)): ?>
                <p class="muted small mb-0">No applications yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($apps as $a): ?>
                        <div class="mini-row">
                            <div>
                                <div class="strong"><?= e($a['seeker_name']) ?></div>
                                <div class="small muted"><?= e($a['job_title']) ?> · <?= e(time_ago($a['applied_at'])) ?></div>
                            </div>
                            <span class="badge badge-<?= e(status_color($a['status'])) ?>"><?= e(status_label($a['status'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php render_area_footer(); ?>