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
$jobId = (int) ($_GET['id'] ?? 0);

$job = job_belongs_to_company($jobId, $companyId);
if (!$job) {
    flash('danger', 'Job not found or does not belong to your company.');
    redirect(APP_URL . '/company/manage_jobs.php');
}

$errors = [];
$categories = db()->query("SELECT category_id, category_name FROM job_categories WHERE is_active=1 ORDER BY category_name")->fetchAll();
$allSkills = db()->query("SELECT skill_id, skill_name, skill_category FROM skills WHERE is_active=1 ORDER BY skill_name")->fetchAll();

$stmt = db()->prepare("SELECT skill_id FROM job_skills WHERE job_id = :j");
$stmt->execute([':j' => $jobId]);
$currentSkillIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) $errors[] = 'Your session expired.';

    $title       = clean($_POST['job_title'] ?? '');
    $description = clean($_POST['job_description'] ?? '');
    $requirements= clean($_POST['job_requirements'] ?? '');
    $categoryId  = (int) ($_POST['category_id'] ?? 0);
    $location    = clean($_POST['job_location'] ?? '');
    $type        = clean($_POST['employment_type'] ?? 'full_time');
    $level       = clean($_POST['experience_level'] ?? 'entry');
    $salaryMin   = clean($_POST['salary_min'] ?? '');
    $salaryMax   = clean($_POST['salary_max'] ?? '');
    $currency    = clean($_POST['salary_currency'] ?? 'KES');
    $deadline    = clean($_POST['application_deadline'] ?? '');
    $status      = clean($_POST['job_status'] ?? 'open');
    $skillIds    = array_map('intval', $_POST['skill_ids'] ?? []);

    if ($title === '' || strlen($title) < 3) $errors[] = 'Job title is required.';
    if ($description === '' || strlen($description) < 30) $errors[] = 'Description must be at least 30 chars.';
    if ($location === '') $errors[] = 'Location is required.';
    if (!in_array($type, ['full_time','part_time','contract','internship','remote'], true)) $errors[] = 'Invalid type.';
    if (!in_array($level, ['entry','mid','senior','lead'], true)) $errors[] = 'Invalid level.';
    if (!in_array($status, ['draft','open','closed'], true)) $errors[] = 'Invalid status.';
    if ($salaryMin !== '' && $salaryMax !== '' && (float) $salaryMin > (float) $salaryMax) $errors[] = 'Salary min > max.';

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $pdo->prepare("
                UPDATE jobs
                SET category_id = :cat, job_title = :t, job_description = :d, job_requirements = :r,
                    job_location = :loc, employment_type = :type, experience_level = :lvl,
                    salary_min = :smin, salary_max = :smax, salary_currency = :cur,
                    application_deadline = :dl, job_status = :st
                WHERE job_id = :j AND company_id = :c
            ")->execute([
                ':cat' => $categoryId ?: null,
                ':t' => $title, ':d' => $description, ':r' => $requirements,
                ':loc' => $location, ':type' => $type, ':lvl' => $level,
                ':smin' => $salaryMin !== '' ? (float) $salaryMin : null,
                ':smax' => $salaryMax !== '' ? (float) $salaryMax : null,
                ':cur' => $currency ?: 'KES',
                ':dl' => $deadline !== '' ? $deadline : null,
                ':st' => $status,
                ':j' => $jobId, ':c' => $companyId,
            ]);

            $pdo->prepare("DELETE FROM job_skills WHERE job_id = :j")->execute([':j' => $jobId]);
            if ($skillIds) {
                $ins = $pdo->prepare("INSERT INTO job_skills (job_id, skill_id, weight) VALUES (:j, :s, 1.0)");
                foreach (array_unique($skillIds) as $sid) $ins->execute([':j' => $jobId, ':s' => $sid]);
            }

            $pdo->commit();
            if ($status === 'open') {
                refresh_recommendations_for_job($jobId);
            }
            flash('success', 'Job updated.');
            redirect(APP_URL . '/company/manage_jobs.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Job update failed: ' . $e->getMessage());
            $errors[] = 'Could not save changes.';
        }
    }
    // Re-populate from POST on error
    $job = array_merge($job, [
        'job_title' => $title, 'job_description' => $description, 'job_requirements' => $requirements,
        'category_id' => $categoryId, 'job_location' => $location, 'employment_type' => $type,
        'experience_level' => $level, 'salary_min' => $salaryMin, 'salary_max' => $salaryMax,
        'salary_currency' => $currency, 'application_deadline' => $deadline, 'job_status' => $status,
    ]);
    $currentSkillIds = $skillIds;
}

render_area_header('company', 'manage_jobs', 'Edit Job', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-3">
        <h3 class="mb-0">Edit: <?= e($job['job_title']) ?></h3>
        <a href="<?= e(APP_URL) ?>/company/manage_jobs.php" class="btn btn-ghost btn-sm">← Back</a>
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

        <div class="form-group">
            <label class="form-label" for="job_title">Job title *</label>
            <input class="form-control" id="job_title" name="job_title" type="text" required value="<?= e($job['job_title']) ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="category_id">Category</label>
                <select class="form-control" id="category_id" name="category_id">
                    <option value="">— None —</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['category_id'] ?>" <?= (int) $job['category_id'] === (int) $cat['category_id'] ? 'selected' : '' ?>><?= e($cat['category_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="job_location">Location *</label>
                <input class="form-control" id="job_location" name="job_location" type="text" required value="<?= e($job['job_location']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="employment_type">Employment type</label>
                <select class="form-control" id="employment_type" name="employment_type">
                    <?php foreach (['full_time'=>'Full time','part_time'=>'Part time','contract'=>'Contract','internship'=>'Internship','remote'=>'Remote'] as $v=>$l): ?>
                        <option value="<?= e($v) ?>" <?= $job['employment_type'] === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="experience_level">Experience level</label>
                <select class="form-control" id="experience_level" name="experience_level">
                    <?php foreach (['entry'=>'Entry','mid'=>'Mid','senior'=>'Senior','lead'=>'Lead'] as $v=>$l): ?>
                        <option value="<?= e($v) ?>" <?= $job['experience_level'] === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="job_description">Description *</label>
            <textarea class="form-control" id="job_description" name="job_description" rows="5" required><?= e($job['job_description']) ?></textarea>
        </div>

        <div class="form-group">
            <label class="form-label" for="job_requirements">Requirements</label>
            <textarea class="form-control" id="job_requirements" name="job_requirements" rows="4"><?= e($job['job_requirements'] ?? '') ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="salary_min">Salary min</label>
                <input class="form-control" id="salary_min" name="salary_min" type="number" value="<?= e($job['salary_min'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="salary_max">Salary max</label>
                <input class="form-control" id="salary_max" name="salary_max" type="number" value="<?= e($job['salary_max'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="salary_currency">Currency</label>
                <input class="form-control" id="salary_currency" name="salary_currency" type="text" value="<?= e($job['salary_currency'] ?? 'KES') ?>">
            </div>
        </div>

        <h4>Skills</h4>
        <?php $grouped = []; foreach ($allSkills as $s) $grouped[$s['skill_category']][] = $s; ?>
        <?php foreach (['technical','soft','language','certification','other'] as $cat): if (empty($grouped[$cat])) continue; ?>
            <div class="skill-group">
                <div class="skill-group-title"><?= e(ucfirst($cat)) ?></div>
                <div class="skill-checks">
                    <?php foreach ($grouped[$cat] as $s): ?>
                        <label class="skill-chip">
                            <input type="checkbox" name="skill_ids[]" value="<?= (int) $s['skill_id'] ?>" <?= in_array((int) $s['skill_id'], $currentSkillIds, true) ? 'checked' : '' ?>>
                            <span><?= e($s['skill_name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="application_deadline">Deadline</label>
                <input class="form-control" id="application_deadline" name="application_deadline" type="date" value="<?= e($job['application_deadline'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="job_status">Status</label>
                <select class="form-control" id="job_status" name="job_status">
                    <?php foreach (['open'=>'Open','closed'=>'Closed','draft'=>'Draft'] as $v=>$l): ?>
                        <option value="<?= e($v) ?>" <?= $job['job_status'] === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary btn-lg">Save changes</button>
            <a href="<?= e(APP_URL) ?>/company/manage_jobs.php" class="btn btn-ghost btn-lg">Cancel</a>
        </div>
    </form>
</div>

<?php render_area_footer(); ?>