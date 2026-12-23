<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$pdo = db();

$stmt = $pdo->prepare("
    SELECT sj.saved_at,
           j.job_id, j.job_title, j.job_location, j.employment_type, j.experience_level,
           j.job_status, j.application_deadline,
           c.company_name, c.verification_status,
           EXISTS (SELECT 1 FROM applications a WHERE a.seeker_id = sj.seeker_id AND a.job_id = j.job_id AND a.status <> 'withdrawn') AS has_applied
    FROM saved_jobs sj
    JOIN jobs j ON j.job_id = sj.job_id
    JOIN companies c ON c.company_id = j.company_id
    WHERE sj.seeker_id = :s
    ORDER BY sj.saved_at DESC
");
$stmt->execute([':s' => $seekerId]);
$saved = $stmt->fetchAll();

render_area_header('seeker', 'saved', 'Saved Jobs', $user);
?>

<div class="card">
    <h3>Saved jobs (<?= count($saved) ?>)</h3>

    <?php if (empty($saved)): ?>
        <div class="empty">
            <h3>Nothing saved yet</h3>
            <p>Save interesting jobs while browsing to come back to them later.</p>
            <a href="<?= e(APP_URL) ?>/seeker/search_jobs.php" class="btn btn-primary">Find jobs</a>
        </div>
    <?php else: ?>
        <div class="row row-3">
            <?php foreach ($saved as $j):
                $isOpen = $j['job_status'] === 'open'
                    && (empty($j['application_deadline']) || $j['application_deadline'] >= date('Y-m-d'));
            ?>
                <div class="card card-hover job-card">
                    <h3 class="job-title">
                        <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $j['job_id'] ?>"><?= e($j['job_title']) ?></a>
                    </h3>
                    <div class="job-company"><?= e($j['company_name']) ?></div>
                    <div class="job-meta">
                        <span class="badge">📍 <?= e($j['job_location'] ?: 'Unspecified') ?></span>
                        <span class="badge badge-soft"><?= e(ucwords(str_replace('_',' ', $j['employment_type']))) ?></span>
                        <?php if (!$isOpen): ?>
                            <span class="badge badge-danger">Closed</span>
                        <?php endif; ?>
                    </div>
                    <div class="job-footer">
                        <span class="small muted">Saved <?= e(time_ago($j['saved_at'])) ?></span>
                        <div class="flex gap-1 wrap">
                            <form method="post" action="<?= e(APP_URL) ?>/seeker/save_job.php" style="margin:0;">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="job_id" value="<?= (int) $j['job_id'] ?>">
                                <input type="hidden" name="redirect" value="<?= e(APP_URL) ?>/seeker/saved_jobs.php">
                                <button type="submit" class="btn btn-ghost btn-sm">Remove</button>
                            </form>
                            <?php if ((int) $j['has_applied'] === 1): ?>
                                <span class="badge badge-success">Applied</span>
                            <?php elseif ($isOpen): ?>
                                <a href="<?= e(APP_URL) ?>/seeker/apply.php?job_id=<?= (int) $j['job_id'] ?>" class="btn btn-primary btn-sm">Apply</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>