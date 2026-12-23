<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$seeker = get_seeker_by_user((int) $user['user_id']);
$activeCv = get_active_cv($seekerId);
$completion = profile_completion($user, $seeker, $activeCv);
save_profile_completion($seekerId, $completion['percentage']);

$pdo = db();

// Stats
$stmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE seeker_id = :s");
$stmt->execute([':s' => $seekerId]);
$totalApps = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE seeker_id = :s AND status = 'under_review'");
$stmt->execute([':s' => $seekerId]);
$underReview = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE seeker_id = :s AND status = 'shortlisted'");
$stmt->execute([':s' => $seekerId]);
$shortlisted = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE seeker_id = :s AND status = 'successful'");
$stmt->execute([':s' => $seekerId]);
$successful = (int) $stmt->fetchColumn();

// Recent applications
$stmt = $pdo->prepare("
    SELECT a.application_id, a.status, a.applied_at, a.updated_at,
           j.job_title, j.job_id, c.company_name
    FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    JOIN companies c ON c.company_id = j.company_id
    WHERE a.seeker_id = :s
    ORDER BY a.applied_at DESC
    LIMIT 5
");
$stmt->execute([':s' => $seekerId]);
$recentApps = $stmt->fetchAll();

// Recent vacancies
$recentJobs = $pdo->query("
    SELECT j.job_id, j.job_title, j.job_location, j.employment_type,
           j.created_at, c.company_name
    FROM jobs j
    JOIN companies c ON c.company_id = j.company_id
    WHERE j.job_status = 'open'
      AND (j.application_deadline IS NULL OR j.application_deadline >= CURDATE())
    ORDER BY j.created_at DESC
    LIMIT 4
")->fetchAll();

// Recommended jobs (Phase 6 fills job_recommendations; for now, quick skill-based preview
// based on CV skills if available, otherwise latest jobs)
// Recommended jobs — read from job_recommendations (auto-generated on first visit)
$recommended = [];
if ($activeCv && ($activeCv['extraction_status'] ?? '') === 'success') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM job_recommendations WHERE seeker_id = :s");
    $stmt->execute([':s' => $seekerId]);
    if ((int) $stmt->fetchColumn() === 0) {
        generate_recommendations($seekerId, 20);
    }
    $stmt = $pdo->prepare("
        SELECT r.match_score, j.job_id, j.job_title, j.job_location,
               j.employment_type, j.created_at, c.company_name
        FROM job_recommendations r
        JOIN jobs j ON j.job_id = r.job_id
        JOIN companies c ON c.company_id = j.company_id
        WHERE r.seeker_id = :s
          AND j.job_status = 'open'
          AND (j.application_deadline IS NULL OR j.application_deadline >= CURDATE())
        ORDER BY r.match_score DESC, j.created_at DESC
        LIMIT 4
    ");
    $stmt->execute([':s' => $seekerId]);
    $recommended = $stmt->fetchAll();
}

// Recent notifications (unread first)
$stmt = $pdo->prepare("
    SELECT * FROM notifications
    WHERE user_id = :u
    ORDER BY is_read ASC, created_at DESC
    LIMIT 5
");
$stmt->execute([':u' => (int) $user['user_id']]);
$notifications = $stmt->fetchAll();

render_area_header('seeker', 'dashboard', 'Dashboard', $user);
?>

<div class="dash-grid">
    <section class="dash-welcome">
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2">
                <div class="flex items-center gap-2">
                    <span class="avatar-circle"><?= e(initials($user['user_name'])) ?></span>
                    <div>
                        <h2 class="mb-0">Welcome, <?= e($user['user_name']) ?></h2>
                        <div class="muted small"><?= e($seeker['seeker_headline'] ?: 'Add a headline to stand out') ?></div>
                    </div>
                </div>
                <div class="flex gap-1 wrap">
                    <a href="<?= e(APP_URL) ?>/seeker/profile.php" class="btn btn-ghost btn-sm">Edit profile</a>
                    <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php" class="btn btn-primary btn-sm"><?= $activeCv ? 'View CV' : 'Upload CV' ?></a>
                </div>
            </div>
        </div>
    </section>

    <section class="dash-stats">
        <div class="stat-card">
            <div class="stat-card-label">Profile</div>
            <div class="stat-card-value"><?= (int) $completion['percentage'] ?>%</div>
            <div class="progress"><span style="width:<?= (int) $completion['percentage'] ?>%"></span></div>
            <a href="<?= e(APP_URL) ?>/seeker/profile.php" class="stat-card-link">Complete profile →</a>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">CV status</div>
            <?php if ($activeCv): ?>
                <div class="stat-card-value stat-card-value-sm">Uploaded</div>
                <div class="small muted"><?= e($activeCv['cv_file_name']) ?> · <?= e(time_ago($activeCv['uploaded_at'])) ?></div>
                <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php" class="stat-card-link">Manage CV →</a>
            <?php else: ?>
                <div class="stat-card-value stat-card-value-sm text-danger">Not uploaded</div>
                <div class="small muted">Upload your CV to unlock recommendations.</div>
                <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php" class="stat-card-link">Upload CV →</a>
            <?php endif; ?>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Applications</div>
            <div class="stat-card-value"><?= $totalApps ?></div>
            <div class="small muted">Submitted in total</div>
            <a href="<?= e(APP_URL) ?>/seeker/applications.php" class="stat-card-link">View all →</a>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Shortlisted</div>
            <div class="stat-card-value"><?= $shortlisted ?></div>
            <div class="small muted"><?= $underReview ?> under review · <?= $successful ?> successful</div>
        </div>
    </section>

    <section class="dash-recommended">
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Recommended for you</h3>
                <a href="<?= e(APP_URL) ?>/seeker/recommended_jobs.php" class="small">See all →</a>
            </div>
            <?php if (!$activeCv): ?>
                <div class="empty">
                    <p class="mb-2">Upload your CV and we'll start recommending jobs that fit your skills.</p>
                    <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php" class="btn btn-primary btn-sm">Upload CV</a>
                </div>
            <?php elseif (empty($recommended)): ?>
                <p class="muted small mb-0">No recommendations yet — check back soon as employers post new vacancies.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($recommended as $job): ?>
                        <a class="mini-row" href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $job['job_id'] ?>">
    <div>
        <div class="strong"><?= e($job['job_title']) ?></div>
        <div class="small muted"><?= e($job['company_name']) ?> · <?= e($job['job_location'] ?: 'Unspecified') ?></div>
    </div>
    <span class="badge badge-accent"><?= (int) round((float) $job['match_score']) ?>% match</span>
</a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="dash-recent-apps">
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Recent applications</h3>
                <a href="<?= e(APP_URL) ?>/seeker/applications.php" class="small">View all →</a>
            </div>
            <?php if (empty($recentApps)): ?>
                <p class="muted small mb-0">You haven't applied to any jobs yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($recentApps as $app): ?>
                        <a class="mini-row" href="<?= e(APP_URL) ?>/seeker/application_view.php?id=<?= (int) $app['application_id'] ?>">
    <div>
        <div class="strong"><?= e($app['job_title']) ?></div>
        <div class="small muted"><?= e($app['company_name']) ?> · applied <?= e(time_ago($app['applied_at'])) ?></div>
    </div>
    <span class="badge badge-<?= e(status_color($app['status'])) ?>"><?= e(status_label($app['status'])) ?></span>
</a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="dash-recent-jobs">
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Recent vacancies</h3>
                <a href="<?= e(APP_URL) ?>/seeker/search_jobs.php" class="small">Find jobs →</a>
            </div>
            <?php if (empty($recentJobs)): ?>
                <p class="muted small mb-0">No open vacancies yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($recentJobs as $job): ?>
                        <a class="mini-row" href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $job['job_id'] ?>">
                            <div>
                                <div class="strong"><?= e($job['job_title']) ?></div>
                                <div class="small muted"><?= e($job['company_name']) ?> · <?= e($job['job_location'] ?: 'Unspecified') ?></div>
                            </div>
                            <span class="small muted"><?= e(time_ago($job['created_at'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="dash-notifications">
        <div class="card">
            <div class="flex items-center justify-between wrap gap-2 mb-2">
                <h3 class="mb-0">Notifications</h3>
                <a href="<?= e(APP_URL) ?>/seeker/notifications.php" class="small">View all →</a>
            </div>
            <?php if (empty($notifications)): ?>
                <p class="muted small mb-0">You're all caught up.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($notifications as $n): ?>
                        <div class="mini-row <?= (int) $n['is_read'] === 0 ? 'unread' : '' ?>">
                            <div>
                                <div class="strong"><?= e($n['notification_title']) ?></div>
                                <div class="small muted"><?= e(time_ago($n['created_at'])) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php
// Helper functions for status display (local to this page — Phase 7 adds global versions)

render_area_footer();