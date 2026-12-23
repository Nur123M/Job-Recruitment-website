<?php
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$jobId = (int) ($_GET['id'] ?? 0);
$pdo = db();

$stmt = $pdo->prepare("
    SELECT j.*, c.company_name, c.company_logo, c.company_industry,
           c.company_description, c.company_website, c.verification_status,
           cat.category_name
    FROM jobs j
    JOIN companies c ON c.company_id = j.company_id
    LEFT JOIN job_categories cat ON cat.category_id = j.category_id
    WHERE j.job_id = :id
    LIMIT 1
");
$stmt->execute([':id' => $jobId]);
$job = $stmt->fetch();

if (!$job || $job['job_status'] === 'removed') {
    http_response_code(404);
    $pageTitle = 'Job not found';
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container"><div class="empty card"><h3>Job not found</h3><p>The vacancy you are looking for does not exist or has been removed.</p><a class="btn btn-primary" href="' . e(APP_URL) . '/jobs.php">Browse all jobs</a></div></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Increment views (best-effort)
try {
    $pdo->prepare("UPDATE jobs SET views_count = views_count + 1 WHERE job_id = :id")
        ->execute([':id' => $jobId]);
} catch (Throwable $e) { /* ignore */ }

// Required skills
$stmt = $pdo->prepare("
    SELECT s.skill_name
    FROM job_skills js
    JOIN skills s ON s.skill_id = js.skill_id
    WHERE js.job_id = :id
    ORDER BY js.weight DESC, s.skill_name ASC
");
$stmt->execute([':id' => $jobId]);
$skills = $stmt->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = $job['job_title'];

$isOpen = $job['job_status'] === 'open'
    && (empty($job['application_deadline']) || $job['application_deadline'] >= date('Y-m-d'));

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-bottom: 1.5rem;">
    <div class="container">
        <a href="<?= e(APP_URL) ?>/jobs.php" class="small">← Back to jobs</a>

        <div class="row" style="margin-top: 1.25rem; align-items: flex-start;">
            <div style="flex: 2 1 600px;">
                <div class="card">
                    <div class="flex items-center justify-between wrap gap-2">
                        <div>
                            <h1 class="mb-0"><?= e($job['job_title']) ?></h1>
                            <div class="muted mt-1"><?= e($job['company_name']) ?></div>
                        </div>
                        <?php if ($job['verification_status'] === 'verified'): ?>
                            <span class="badge badge-success">Verified employer</span>
                        <?php endif; ?>
                    </div>

                    <div class="job-meta mt-3">
                        <span class="badge">📍 <?= e($job['job_location'] ?: 'Unspecified') ?></span>
                        <span class="badge badge-soft"><?= e(ucwords(str_replace('_', ' ', $job['employment_type']))) ?></span>
                        <span class="badge badge-soft"><?= e(ucfirst($job['experience_level'])) ?></span>
                        <?php if ($job['category_name']): ?>
                            <span class="badge badge-accent"><?= e($job['category_name']) ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($job['salary_min'] || $job['salary_max']): ?>
                        <p class="strong mt-2">
                            <?= e(money($job['salary_min'] ? (float) $job['salary_min'] : null, $job['salary_currency'])) ?>
                            <?php if ($job['salary_max']): ?> – <?= e(money((float) $job['salary_max'], $job['salary_currency'])) ?><?php endif; ?>
                            <span class="muted small">(estimated)</span>
                        </p>
                    <?php endif; ?>

                    <hr style="border:none;border-top:1px solid var(--border);margin:1.5rem 0;">

                    <h3>Job description</h3>
                    <p style="white-space: pre-line;"><?= e($job['job_description']) ?></p>

                    <?php if ($job['job_requirements']): ?>
                        <h3 class="mt-3">Requirements</h3>
                        <p style="white-space: pre-line;"><?= e($job['job_requirements']) ?></p>
                    <?php endif; ?>

                    <?php if ($skills): ?>
                        <h3 class="mt-3">Skills</h3>
                        <div class="flex wrap gap-1">
                            <?php foreach ($skills as $s): ?>
                                <span class="badge"><?= e($s) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <hr style="border:none;border-top:1px solid var(--border);margin:1.5rem 0;">

                    <h3>About <?= e($job['company_name']) ?></h3>
                    <p><?= e($job['company_description'] ?: 'No company description provided.') ?></p>
                    <?php if ($job['company_website']): ?>
                        <p class="small"><a href="<?= e($job['company_website']) ?>" target="_blank" rel="noopener">Visit company website ↗</a></p>
                    <?php endif; ?>
                </div>
            </div>

            <aside style="flex: 1 1 280px;">
                <div class="card">
                    <h3>Apply for this job</h3>
                    <?php if ($isOpen): ?>
                        <p class="small muted">
                            <?php if ($job['application_deadline']): ?>
                                Deadline: <strong><?= e(date('M j, Y', strtotime($job['application_deadline']))) ?></strong>
                            <?php else: ?>
                                Open until filled
                            <?php endif; ?>
                        </p>
                        <a class="btn btn-primary btn-block" href="<?= e(APP_URL) ?>/auth/login.php">Login to apply</a>
                        <a class="btn btn-ghost btn-block mt-1" href="<?= e(APP_URL) ?>/auth/register.php">Create an account</a>
                        <p class="small muted mt-2 mb-0">You need a job seeker account to apply. Registration is free.</p>
                    <?php else: ?>
                        <p class="muted">This vacancy is closed and no longer accepting applications.</p>
                    <?php endif; ?>
                </div>

                <div class="card mt-2">
                    <h3>Job summary</h3>
                    <ul class="small" style="list-style:none;padding:0;margin:0;">
                        <li class="mb-2"><span class="muted">Posted</span><br><?= e(date('M j, Y', strtotime($job['created_at']))) ?></li>
                        <li class="mb-2"><span class="muted">Views</span><br><?= number_format((int) $job['views_count']) ?></li>
                        <li class="mb-2"><span class="muted">Category</span><br><?= e($job['category_name'] ?: 'General') ?></li>
                        <li><span class="muted">Industry</span><br><?= e($job['company_industry'] ?: '—') ?></li>
                    </ul>
                </div>
            </aside>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>