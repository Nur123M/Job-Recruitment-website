<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('company');
$company = get_company_by_user((int) $user['user_id']);
if (!$company) { flash('danger', 'Company not found.'); redirect(APP_URL . '/auth/logout.php'); }
$companyId = (int) $company['company_id'];
$errors = [];

$categories = db()->query("SELECT category_id, category_name FROM job_categories WHERE is_active=1 ORDER BY category_name")->fetchAll();
$allSkills = db()->query("SELECT skill_id, skill_name, skill_category FROM skills WHERE is_active=1 ORDER BY skill_name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) $errors[] = 'Your session expired. Please try again.';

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
    if ($description === '' || strlen($description) < 30) $errors[] = 'Job description must be at least 30 characters.';
    if ($location === '') $errors[] = 'Job location is required.';
    if (!in_array($type, ['full_time','part_time','contract','internship','remote'], true)) $errors[] = 'Invalid employment type.';
    if (!in_array($level, ['entry','mid','senior','lead'], true)) $errors[] = 'Invalid experience level.';
    if (!in_array($status, ['draft','open'], true)) $errors[] = 'Invalid job status.';
    if ($salaryMin !== '' && !is_numeric($salaryMin)) $errors[] = 'Salary min must be a number.';
    if ($salaryMax !== '' && !is_numeric($salaryMax)) $errors[] = 'Salary max must be a number.';
    if ($salaryMin !== '' && $salaryMax !== '' && (float) $salaryMin > (float) $salaryMax) $errors[] = 'Salary min cannot exceed salary max.';
    if ($deadline !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline)) $errors[] = 'Deadline must be YYYY-MM-DD.';
    if ($deadline !== '' && $deadline < date('Y-m-d')) $errors[] = 'Deadline cannot be in the past.';

    // Validate skill IDs exist
    if ($skillIds) {
        $placeholders = implode(',', array_fill(0, count($skillIds), '?'));
        $stmt = db()->prepare("SELECT COUNT(*) FROM skills WHERE skill_id IN ($placeholders) AND is_active=1");
        $stmt->execute($skillIds);
        if ((int) $stmt->fetchColumn() !== count($skillIds)) {
            $errors[] = 'One or more selected skills are invalid.';
        }
    }

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $pdo->prepare("
                INSERT INTO jobs
                    (company_id, category_id, job_title, job_description, job_requirements,
                     job_location, employment_type, experience_level,
                     salary_min, salary_max, salary_currency, application_deadline, job_status)
                VALUES
                    (:c, :cat, :t, :d, :r, :loc, :type, :lvl,
                     :smin, :smax, :cur, :dl, :st)
            ")->execute([
                ':c'    => $companyId,
                ':cat'  => $categoryId ?: null,
                ':t'    => $title,
                ':d'    => $description,
                ':r'    => $requirements,
                ':loc'  => $location,
                ':type' => $type,
                ':lvl'  => $level,
                ':smin' => $salaryMin !== '' ? (float) $salaryMin : null,
                ':smax' => $salaryMax !== '' ? (float) $salaryMax : null,
                ':cur'  => $currency ?: 'KES',
                ':dl'   => $deadline !== '' ? $deadline : null,
                ':st'   => $status,
            ]);
            $jobId = (int) $pdo->lastInsertId();

            if ($skillIds) {
                $ins = $pdo->prepare("INSERT INTO job_skills (job_id, skill_id, weight) VALUES (:j, :s, 1.0)");
                foreach (array_unique($skillIds) as $sid) {
                    $ins->execute([':j' => $jobId, ':s' => $sid]);
                }
            }

            $pdo->commit();

            if ($status === 'open') {
                refresh_recommendations_for_job($jobId);
            }

            // Notify matching seekers (basic: those with CVs containing overlapping skills)
            if ($skillIds && $status === 'open') {
                try {
                    $placeholders = implode(',', array_fill(0, count($skillIds), '?'));
                    $stmt = $pdo->prepare("
                        SELECT DISTINCT js.user_id
                        FROM cv_skills cs
                        JOIN cvs c ON c.cv_id = cs.cv_id AND c.is_active = 1
                        JOIN job_seekers js ON js.seeker_id = c.seeker_id
                        WHERE cs.skill_id IN ($placeholders)
                        LIMIT 50
                    ");
                    $stmt->execute($skillIds);
                    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                        notify_user((int) $uid, 'New job matching your skills',
                            $title . ' at ' . $company['company_name'],
                            '/job_details.php?id=' . $jobId, 'job');
                    }
                } catch (Throwable $e) { /* non-fatal */ }
            }

            flash('success', $status === 'draft' ? 'Job saved as draft.' : 'Job published successfully.');
            redirect(APP_URL . '/company/manage_jobs.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Job post failed: ' . $e->getMessage());
            $errors[] = 'Could not save the job right now. Please try again.';
        }
    }
}

render_area_header('company', 'post_job', 'Post a Job', $user);
?>

<div class="card">
    <h3>Create a new vacancy</h3>
    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul style="margin:0;padding-left:1.1rem;">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" novalidate>
        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">

        <h4>Basics</h4>
        <div class="form-group">
            <label class="form-label" for="job_title">Job title *</label>
            <input class="form-control" id="job_title" name="job_title" type="text" required value="<?= e($_POST['job_title'] ?? '') ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="category_id">Category</label>
                <select class="form-control" id="category_id" name="category_id">
                    <option value="">— None —</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['category_id'] ?>" <?= (int) ($_POST['category_id'] ?? 0) === (int) $cat['category_id'] ? 'selected' : '' ?>>
                            <?= e($cat['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="job_location">Location *</label>
                <input class="form-control" id="job_location" name="job_location" type="text" required value="<?= e($_POST['job_location'] ?? '') ?>" placeholder="e.g. Nairobi, Kenya">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="employment_type">Employment type</label>
                <select class="form-control" id="employment_type" name="employment_type">
                    <?php foreach (['full_time'=>'Full time','part_time'=>'Part time','contract'=>'Contract','internship'=>'Internship','remote'=>'Remote'] as $v=>$l): ?>
                        <option value="<?= e($v) ?>" <?= ($_POST['employment_type'] ?? '') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="experience_level">Experience level</label>
                <select class="form-control" id="experience_level" name="experience_level">
                    <?php foreach (['entry'=>'Entry','mid'=>'Mid','senior'=>'Senior','lead'=>'Lead'] as $v=>$l): ?>
                        <option value="<?= e($v) ?>" <?= ($_POST['experience_level'] ?? '') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="job_description">Job description *</label>
            <textarea class="form-control" id="job_description" name="job_description" rows="5" required><?= e($_POST['job_description'] ?? '') ?></textarea>
            <div class="form-hint">Minimum 30 characters. Describe the role, responsibilities and what success looks like.</div>
        </div>

        <div class="form-group">
            <label class="form-label" for="job_requirements">Requirements (optional)</label>
            <textarea class="form-control" id="job_requirements" name="job_requirements" rows="4"><?= e($_POST['job_requirements'] ?? '') ?></textarea>
        </div>

        <h4>Compensation</h4>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="salary_min">Salary min</label>
                <input class="form-control" id="salary_min" name="salary_min" type="number" min="0" step="1000" value="<?= e($_POST['salary_min'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="salary_max">Salary max</label>
                <input class="form-control" id="salary_max" name="salary_max" type="number" min="0" step="1000" value="<?= e($_POST['salary_max'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="salary_currency">Currency</label>
                <input class="form-control" id="salary_currency" name="salary_currency" type="text" maxlength="10" value="<?= e($_POST['salary_currency'] ?? 'KES') ?>">
            </div>
        </div>

        <h4>Skills</h4>
        <p class="small muted">Select the skills you want matched. Job seekers whose CVs contain these skills will see this job as a recommendation and receive a notification.</p>
        <?php
            $selectedSkills = array_map('intval', $_POST['skill_ids'] ?? []);
            $grouped = [];
            foreach ($allSkills as $s) {
                $grouped[$s['skill_category']][] = $s;
            }
            foreach (['technical','soft','language','certification','other'] as $cat):
                if (empty($grouped[$cat])) continue;
        ?>
            <div class="skill-group">
                <div class="skill-group-title"><?= e(ucfirst($cat)) ?></div>
                <div class="skill-checks">
                    <?php foreach ($grouped[$cat] as $s): ?>
                        <label class="skill-chip">
                            <input type="checkbox" name="skill_ids[]" value="<?= (int) $s['skill_id'] ?>"
                                <?= in_array((int) $s['skill_id'], $selectedSkills, true) ? 'checked' : '' ?>>
                            <span><?= e($s['skill_name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <h4>Deadline & status</h4>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="application_deadline">Application deadline</label>
                <input class="form-control" id="application_deadline" name="application_deadline" type="date" value="<?= e($_POST['application_deadline'] ?? '') ?>">
                <div class="form-hint">Leave blank for open-until-filled.</div>
            </div>
            <div class="form-group">
                <label class="form-label" for="job_status">Publish as</label>
                <select class="form-control" id="job_status" name="job_status">
                    <option value="open" <?= ($_POST['job_status'] ?? 'open') === 'open' ? 'selected' : '' ?>>Open (visible to job seekers)</option>
                    <option value="draft" <?= ($_POST['job_status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft (hidden)</option>
                </select>
            </div>
        </div>

        <div class="flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary btn-lg">Publish job</button>
            <a href="<?= e(APP_URL) ?>/company/manage_jobs.php" class="btn btn-ghost btn-lg">Cancel</a>
        </div>
    </form>
</div>

<?php render_area_footer(); ?>