<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();
$stats = admin_stats();

// Pending company verifications (latest 8)
$pendingCompanies = $pdo->query("
    SELECT c.company_id, c.company_name, c.company_email, c.company_industry, c.created_at,
           u.user_name AS contact_name
    FROM companies c
    JOIN users u ON u.user_id = c.user_id
    WHERE c.verification_status = 'pending'
    ORDER BY c.created_at DESC
    LIMIT 8
")->fetchAll();

// Recent users (latest 6)
$recentUsers = $pdo->query("
    SELECT user_id, user_name, user_email, user_role, created_at
    FROM users
    ORDER BY created_at DESC
    LIMIT 6
")->fetchAll();

// Recent jobs (latest 6)
$recentJobs = $pdo->query("
    SELECT j.job_id, j.job_title, j.job_status, j.created_at,
           c.company_name
    FROM jobs j
    JOIN companies c ON c.company_id = j.company_id
    ORDER BY j.created_at DESC
    LIMIT 6
")->fetchAll();

// Recent activity (latest 8 admin logs)
$recentActivity = $pdo->query("
    SELECT l.*, u.user_name AS admin_name
    FROM admin_activity_logs l
    LEFT JOIN users u ON u.user_id = l.admin_user_id
    ORDER BY l.created_at DESC
    LIMIT 8
")->fetchAll();

// Open reports (latest 5)
$openReports = $pdo->query("
    SELECT * FROM reported_items
    WHERE report_status = 'open'
    ORDER BY created_at DESC
    LIMIT 5
")->fetchAll();

render_area_header('admin', 'dashboard', 'Admin Dashboard', $user);
?>

<div class="dash-grid">
    <section class="dash-stats">
        <div class="stat-card">
            <div class="stat-card-label">Job seekers</div>
            <div class="stat-card-value"><?= number_format($stats['seekers']) ?></div>
            <a href="<?= e(APP_URL) ?>/admin/users.php?role=seeker" class="stat-card-link">View seekers →</a>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Verified companies</div>
            <div class="stat-card-value"><?= number_format($stats['companies']) ?></div>
            <a href="<?= e(APP_URL) ?>/admin/companies.php" class="stat-card-link">Manage companies →</a>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Open jobs</div>
            <div class="stat-card-value"><?= number_format($stats['jobs_open']) ?></div>
            <a href="<?= e(APP_URL) ?>/admin/jobs.php" class="stat-card-link">Moderate jobs →</a>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Applications</div>
            <div class="stat-card-value"><?= number_format($stats['apps']) ?></div>
            <a href="<?= e(APP_URL) ?>/admin/applications.php" class="stat-card-link">View applications →</a>
        </div>
    </section>

    <?php if ($stats['pending_verifications'] > 0): ?>
        <section style="grid-column: 1 / -1;">
            <div class="alert alert-warning">
                <strong><?= (int) $stats['pending_verifications'] ?> company verification request<?= $stats['pending_verifications'] === 1 ? '' : 's' ?> pending.</strong>
                <a href="<?= e(APP_URL) ?>/admin/companies.php?status=pending">Review now →</a>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($stats['open_reports'] > 0): ?>
        <section style="grid-column: 1 / -1;">
            <div class="alert alert-danger">
                <strong><?= (int) $stats['open_reports'] ?> open report<?= $stats['open_reports'] === 1 ? '' : 's' ?>.</strong>
                <a href="<?= e(APP_URL) ?>/admin/reports.php">Review reports →</a>
            </div>
        </section>
    <?php endif; ?>

    <!-- Pending verification queue -->
    <section>
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Pending company verifications</h3>
                <a href="<?= e(APP_URL) ?>/admin/companies.php?status=pending" class="small">View all →</a>
            </div>
            <?php if (empty($pendingCompanies)): ?>
                <p class="muted small mb-0">No pending verification requests. 🎉</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($pendingCompanies as $c): ?>
                        <a class="mini-row" href="<?= e(APP_URL) ?>/admin/company_view.php?id=<?= (int) $c['company_id'] ?>">
                            <div>
                                <div class="strong"><?= e($c['company_name']) ?></div>
                                <div class="small muted">
                                    <?= e($c['company_email']) ?> · <?= e($c['company_industry'] ?: '—') ?>
                                    · submitted <?= e(time_ago($c['created_at'])) ?>
                                </div>
                            </div>
                            <span class="badge badge-warning">Pending</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Recent jobs -->
    <section>
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Recent job postings</h3>
                <a href="<?= e(APP_URL) ?>/admin/jobs.php" class="small">View all →</a>
            </div>
            <?php if (empty($recentJobs)): ?>
                <p class="muted small mb-0">No jobs posted yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($recentJobs as $j): ?>
                        <a class="mini-row" href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $j['job_id'] ?>" target="_blank">
                            <div>
                                <div class="strong"><?= e($j['job_title']) ?></div>
                                <div class="small muted"><?= e($j['company_name']) ?> · <?= e(time_ago($j['created_at'])) ?></div>
                            </div>
                            <span class="badge badge-<?= $j['job_status'] === 'open' ? 'success' : ($j['job_status'] === 'removed' ? 'danger' : 'soft') ?>">
                                <?= e(ucfirst($j['job_status'])) ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Recent users -->
    <section>
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Recent registrations</h3>
                <a href="<?= e(APP_URL) ?>/admin/users.php" class="small">View all →</a>
            </div>
            <?php if (empty($recentUsers)): ?>
                <p class="muted small mb-0">No users yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($recentUsers as $ru): ?>
                        <div class="mini-row">
                            <div>
                                <div class="strong"><?= e($ru['user_name']) ?></div>
                                <div class="small muted"><?= e($ru['user_email']) ?> · <?= e(time_ago($ru['created_at'])) ?></div>
                            </div>
                            <span class="badge badge-soft"><?= e($ru['user_role']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Recent activity -->
    <section>
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Recent admin activity</h3>
                <a href="<?= e(APP_URL) ?>/admin/logs.php" class="small">View logs →</a>
            </div>
            <?php if (empty($recentActivity)): ?>
                <p class="muted small mb-0">No admin actions logged yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($recentActivity as $a): ?>
                        <div class="mini-row">
                            <div>
                                <div class="strong"><?= e($a['action_type']) ?></div>
                                <div class="small muted">
                                    <?= e($a['admin_name'] ?: 'System') ?>
                                    · <?= e($a['action_target'] ?: '—') ?>
                                    · <?= e(time_ago($a['created_at'])) ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Open reports -->
    <?php if (!empty($openReports)): ?>
        <section style="grid-column: 1 / -1;">
            <div class="card">
                <div class="flex items-center justify-between wrap gap-2 mb-2">
                    <h3 class="mb-0">Open reports</h3>
                    <a href="<?= e(APP_URL) ?>/admin/reports.php" class="small">Manage reports →</a>
                </div>
                <div class="mini-list">
                    <?php foreach ($openReports as $rep): ?>
                        <div class="mini-row">
                            <div>
                                <div class="strong"><?= e(ucfirst($rep['report_type'])) ?> #<?= (int) $rep['report_target_id'] ?></div>
                                <div class="small muted"><?= e($rep['report_reason']) ?> · <?= e(time_ago($rep['created_at'])) ?></div>
                            </div>
                            <span class="badge badge-danger">Open</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>