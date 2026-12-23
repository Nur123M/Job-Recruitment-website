<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('company');
$company = get_company_by_user((int) $user['user_id']);
if (!$company) {
    flash('danger', 'Company profile not found. Please contact support.');
    redirect(APP_URL . '/auth/logout.php');
}
$companyId = (int) $company['company_id'];
$pdo = db();

// ---- Job counts ----
$stmt = $pdo->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = :c");
$stmt->execute([':c' => $companyId]);
$totalJobs = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = :c AND job_status = 'open' AND (application_deadline IS NULL OR application_deadline >= CURDATE())");
$stmt->execute([':c' => $companyId]);
$activeJobs = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = :c AND (job_status = 'closed' OR (application_deadline IS NOT NULL AND application_deadline < CURDATE()))");
$stmt->execute([':c' => $companyId]);
$closedJobs = (int) $stmt->fetchColumn();

// ---- Application counts ----
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    WHERE j.company_id = :c
");
$stmt->execute([':c' => $companyId]);
$totalApps = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    WHERE j.company_id = :c AND a.status = 'under_review'
");
$stmt->execute([':c' => $companyId]);
$underReview = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    WHERE j.company_id = :c AND a.status = 'shortlisted'
");
$stmt->execute([':c' => $companyId]);
$shortlisted = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    WHERE j.company_id = :c AND a.status = 'successful'
");
$stmt->execute([':c' => $companyId]);
$successful = (int) $stmt->fetchColumn();

// ---- Funnel ----
$stmt = $pdo->prepare("
    SELECT a.status, COUNT(*) AS n
    FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    WHERE j.company_id = :c
    GROUP BY a.status
");
$stmt->execute([':c' => $companyId]);
$funnel = [];
foreach ($stmt->fetchAll() as $row) $funnel[$row['status']] = (int) $row['n'];

// ---- Recent applications ----
$stmt = $pdo->prepare("
    SELECT a.application_id, a.status, a.applied_at,
           j.job_title, j.job_id,
           u.user_name AS seeker_name, u.user_email AS seeker_email,
           js.seeker_headline
    FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    JOIN job_seekers js ON js.seeker_id = a.seeker_id
    JOIN users u ON u.user_id = js.user_id
    WHERE j.company_id = :c
    ORDER BY a.applied_at DESC
    LIMIT 6
");
$stmt->execute([':c' => $companyId]);
$recentApps = $stmt->fetchAll();

// ---- Top jobs by applications ----
$stmt = $pdo->prepare("
    SELECT j.job_id, j.job_title, j.job_status, j.views_count,
           COUNT(a.application_id) AS app_count
    FROM jobs j
    LEFT JOIN applications a ON a.job_id = j.job_id
    WHERE j.company_id = :c
    GROUP BY j.job_id
    ORDER BY app_count DESC, j.created_at DESC
    LIMIT 5
");
$stmt->execute([':c' => $companyId]);
$topJobs = $stmt->fetchAll();

// ---- Phase 8: analytics ----
$analytics = company_analytics($companyId);

render_area_header('company', 'dashboard', 'Dashboard', $user);
?>

<div class="dash-grid">
    <!-- Verification banner -->
    <?php if ($company['verification_status'] !== 'verified'): ?>
        <section style="grid-column: 1 / -1;">
            <?php if ($company['verification_status'] === 'pending'): ?>
                <div class="alert alert-warning">
                    <strong>Pending verification.</strong> You can post jobs now, but candidates will see a "Pending verification" badge until an admin approves your company.
                </div>
            <?php elseif ($company['verification_status'] === 'rejected'): ?>
                <div class="alert alert-danger">
                    <strong>Verification rejected.</strong> Please review your company details and contact support.
                </div>
            <?php else: ?>
                <div class="alert alert-danger">
                    <strong>Account <?= e($company['verification_status']) ?>.</strong> Contact support to restore access.
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- Welcome -->
    <section>
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2">
                <div class="flex items-center gap-2">
                    <?php $logoUrl = company_logo_url($company); ?>
                    <?php if ($logoUrl): ?>
                        <img src="<?= e($logoUrl) ?>" alt="" class="company-logo-sm">
                    <?php else: ?>
                        <span class="avatar-circle"><?= e(initials($company['company_name'])) ?></span>
                    <?php endif; ?>
                    <div>
                        <h2 class="mb-0"><?= e($company['company_name']) ?></h2>
                        <div class="muted small">
                            <?= e($company['company_industry'] ?: 'Company') ?>
                            <?php if ($company['verification_status'] === 'verified'): ?>
                                · <span class="badge badge-success">Verified</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="flex gap-1 wrap">
                    <a href="<?= e(APP_URL) ?>/company/profile.php" class="btn btn-ghost btn-sm">Edit profile</a>
                    <a href="<?= e(APP_URL) ?>/company/post_job.php" class="btn btn-primary btn-sm">+ Post a job</a>
                </div>
            </div>
        </div>
    </section>

    <!-- Core stats -->
    <section class="dash-stats">
        <div class="stat-card">
            <div class="stat-card-label">Total jobs</div>
            <div class="stat-card-value"><?= $totalJobs ?></div>
            <div class="small muted"><?= $activeJobs ?> active · <?= $closedJobs ?> closed</div>
            <a href="<?= e(APP_URL) ?>/company/manage_jobs.php" class="stat-card-link">Manage jobs →</a>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Applications</div>
            <div class="stat-card-value"><?= $totalApps ?></div>
            <div class="small muted"><?= $underReview ?> under review</div>
            <a href="<?= e(APP_URL) ?>/company/applications.php" class="stat-card-link">Review →</a>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Shortlisted</div>
            <div class="stat-card-value"><?= $shortlisted ?></div>
            <div class="small muted"><?= $successful ?> successful</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Active jobs</div>
            <div class="stat-card-value"><?= $activeJobs ?></div>
            <div class="small muted">Open for applications</div>
        </div>
    </section>

    <!-- Phase 8: analytics widgets -->
    <section style="grid-column: 1 / -1;">
        <div class="card">
            <h3>Recruitment analytics</h3>
            <div class="analytics-grid">
                <div class="analytics-tile">
                    <div class="analytics-lbl">Avg applications / job</div>
                    <div class="analytics-val"><?= number_format($analytics['avg_apps_per_job'], 1) ?></div>
                    <div class="small muted">across <?= $totalJobs ?> job<?= $totalJobs === 1 ? '' : 's' ?></div>
                </div>
                <div class="analytics-tile">
                    <div class="analytics-lbl">Response rate</div>
                    <div class="analytics-val"><?= (int) round($analytics['response_rate'] * 100) ?>%</div>
                    <div class="small muted">applications you've actioned</div>
                </div>
                <div class="analytics-tile">
                    <div class="analytics-lbl">Time to first application</div>
                    <div class="analytics-val">
                        <?= $analytics['time_to_first_app_days'] !== null ? number_format($analytics['time_to_first_app_days'], 1) . ' days' : '—' ?>
                    </div>
                    <div class="small muted">avg after posting</div>
                </div>
                <div class="analytics-tile">
                    <div class="analytics-lbl">Median time to hire</div>
                    <div class="analytics-val">
                        <?= $analytics['median_time_to_hire'] !== null ? number_format($analytics['median_time_to_hire'], 1) . ' days' : '—' ?>
                    </div>
                    <div class="small muted">application → successful</div>
                </div>
            </div>

            <?php if (!empty($analytics['top_skills'])): ?>
                <h4 class="mt-3">Top skills in your applicant pool</h4>
                <div class="flex wrap gap-1">
                    <?php foreach ($analytics['top_skills'] as $ts): ?>
                        <span class="badge badge-soft"><?= e($ts['skill_name']) ?> · <?= (int) $ts['cnt'] ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Funnel -->
    <section style="grid-column: 1 / -1;">
        <div class="card">
            <h3>Recruitment funnel</h3>
            <?php if ($totalApps === 0): ?>
                <p class="muted small mb-0">No applications yet. Post a job to start receiving candidates.</p>
            <?php else: ?>
                <div class="funnel">
                    <?php foreach (['submitted','under_review','shortlisted','interview_scheduled','successful','unsuccessful'] as $st):
                        $count = $funnel[$st] ?? 0;
                        $pct = $totalApps > 0 ? round(($count / $totalApps) * 100) : 0;
                    ?>
                        <div class="funnel-row">
                            <span class="funnel-label"><?= e(status_label($st)) ?></span>
                            <div class="funnel-bar">
                                <span style="width:<?= $pct ?>%"></span>
                            </div>
                            <span class="funnel-count"><?= $count ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Recent applications -->
    <section>
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Recent applications</h3>
                <a href="<?= e(APP_URL) ?>/company/applications.php" class="small">View all →</a>
            </div>
            <?php if (empty($recentApps)): ?>
                <p class="muted small mb-0">No applications yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($recentApps as $a): ?>
                        <a class="mini-row" href="<?= e(APP_URL) ?>/company/application_view.php?id=<?= (int) $a['application_id'] ?>">
                            <div>
                                <div class="strong"><?= e($a['seeker_name']) ?></div>
                                <div class="small muted">
                                    <?= e($a['job_title']) ?> · <?= e(time_ago($a['applied_at'])) ?>
                                </div>
                            </div>
                            <span class="badge badge-<?= e(status_color($a['status'])) ?>"><?= e(status_label($a['status'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Top jobs -->
    <section>
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Top jobs by applications</h3>
                <a href="<?= e(APP_URL) ?>/company/manage_jobs.php" class="small">All jobs →</a>
            </div>
            <?php if (empty($topJobs)): ?>
                <p class="muted small mb-0">You haven't posted any jobs yet.</p>
                <a href="<?= e(APP_URL) ?>/company/post_job.php" class="btn btn-primary btn-sm mt-2">Post your first job</a>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($topJobs as $j): ?>
                        <div class="mini-row">
                            <div>
                                <div class="strong"><?= e($j['job_title']) ?></div>
                                <div class="small muted">
                                    <span class="badge badge-<?= $j['job_status'] === 'open' ? 'success' : 'soft' ?>"><?= e(ucfirst($j['job_status'])) ?></span>
                                    <?= (int) $j['views_count'] ?> views
                                </div>
                            </div>
                            <span class="badge badge-accent"><?= (int) $j['app_count'] ?> apps</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php render_area_footer(); ?>