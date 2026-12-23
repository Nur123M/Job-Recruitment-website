<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$pdo = db();

$jobId = (int) ($_GET['job_id'] ?? $_POST['job_id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT j.*, c.company_name, c.verification_status, cat.category_name
    FROM jobs j
    JOIN companies c ON c.company_id = j.company_id
    LEFT JOIN job_categories cat ON cat.category_id = j.category_id
    WHERE j.job_id = :j LIMIT 1
");
$stmt->execute([':j' => $jobId]);
$job = $stmt->fetch();

if (!$job || $job['job_status'] !== 'open') {
    flash('danger', 'This vacancy is not available.');
    redirect(APP_URL . '/seeker/search_jobs.php');
}
$isExpired = $job['application_deadline'] && $job['application_deadline'] < date('Y-m-d');
if ($isExpired) {
    flash('danger', 'This vacancy has passed its application deadline.');
    redirect(APP_URL . '/seeker/search_jobs.php');
}
if (seeker_has_applied($seekerId, $jobId)) {
    flash('warning', 'You have already applied to this job.');
    redirect(APP_URL . '/seeker/applications.php');
}

$activeCv = get_active_cv($seekerId);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) $errors[] = 'Session expired. Please try again.';

    $coverLetter = clean($_POST['cover_letter'] ?? '');
    $cvOption    = $_POST['cv_option'] ?? 'active';   // 'active' or 'none'

    // Resolve CV id
    $cvId = null;
    if ($cvOption === 'active' && $activeCv) {
        $cvId = (int) $activeCv['cv_id'];
    }

    if (strlen($coverLetter) > 5000) $errors[] = 'Cover letter is too long (max 5000 chars).';

    if (!$errors) {
        $res = apply_to_job($seekerId, $jobId, $cvId, $coverLetter);
        if ($res['success']) {
            flash('success', 'Application submitted. Track its progress under Applications.');
            redirect(APP_URL . '/seeker/applications.php');
        } else {
            $errors[] = $res['error'] ?? 'Could not submit application.';
        }
    }
}

render_area_header('seeker', 'search', 'Apply — ' . $job['job_title'], $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-2">
        <div>
            <h3 class="mb-0"><?= e($job['job_title']) ?></h3>
            <div class="small muted">
                <?= e($job['company_name']) ?> · <?= e($job['job_location'] ?: 'Unspecified') ?>
                <?php if ($job['application_deadline']): ?>
                    · Deadline: <?= e(date('M j, Y', strtotime($job['application_deadline']))) ?>
                <?php endif; ?>
            </div>
        </div>
        <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $job['job_id'] ?>" class="btn btn-ghost btn-sm">View job details</a>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul style="margin:0;padding-left:1.1rem;">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" novalidate>
        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="job_id" value="<?= (int) $job['job_id'] ?>">

        <h4>CV to submit</h4>
        <?php if ($activeCv): ?>
            <label class="skill-chip" style="display:inline-flex;margin-bottom:.75rem;">
                <input type="radio" name="cv_option" value="active" checked>
                <span><?= e($activeCv['cv_file_name']) ?> (<?= strtoupper(e($activeCv['cv_file_type'])) ?>)</span>
            </label>
            <label class="skill-chip" style="display:inline-flex;">
                <input type="radio" name="cv_option" value="none">
                <span>Apply without a CV</span>
            </label>
            <div class="form-hint">The selected CV will be attached to your application. You can replace it later in <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php">My CV</a>.</div>
        <?php else: ?>
            <div class="alert alert-warning">
                You don't have a CV uploaded. You can still apply, but employers often prefer a CV.
                <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php">Upload one now →</a>
            </div>
            <input type="hidden" name="cv_option" value="none">
        <?php endif; ?>

        <h4 class="mt-3">Cover letter (optional)</h4>
        <div class="form-group">
            <textarea class="form-control" name="cover_letter" rows="8" maxlength="5000"
                      placeholder="Introduce yourself and explain why you're a good fit for this role."><?= e($_POST['cover_letter'] ?? '') ?></textarea>
            <div class="form-hint">Up to 5000 characters. Leave blank to apply without a cover letter.</div>
        </div>

        <div class="flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary btn-lg">Submit application</button>
            <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $job['job_id'] ?>" class="btn btn-ghost btn-lg">Cancel</a>
        </div>
    </form>
</div>

<?php render_area_footer(); ?>