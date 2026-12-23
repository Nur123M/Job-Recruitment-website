<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$pdo = db();

$q        = trim($_GET['q'] ?? '');
$location = trim($_GET['location'] ?? '');
$category = trim($_GET['category'] ?? '');
$type     = trim($_GET['type'] ?? '');
$level    = trim($_GET['level'] ?? '');
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 12;
$offset   = ($page - 1) * $perPage;

$where  = ["j.job_status = 'open'", "(j.application_deadline IS NULL OR j.application_deadline >= CURDATE())"];
$params = [];

if ($q !== '') {
    $where[] = "(j.job_title LIKE :q OR j.job_description LIKE :q OR j.job_requirements LIKE :q OR c.company_name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
if ($location !== '') {
    $where[] = "j.job_location LIKE :loc";
    $params[':loc'] = '%' . $location . '%';
}
if ($category !== '') {
    $where[] = "cat.category_slug = :cat";
    $params[':cat'] = $category;
}
if ($type !== '') {
    $where[] = "j.employment_type = :type";
    $params[':type'] = $type;
}
if ($level !== '') {
    $where[] = "j.experience_level = :lvl";
    $params[':lvl'] = $level;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

/* ---------- count query ---------- */
$countSql = "SELECT COUNT(*) FROM jobs j
             JOIN companies c ON c.company_id = j.company_id
             LEFT JOIN job_categories cat ON cat.category_id = j.category_id
             $whereSql";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

/* ---------- main list query ----------
 * IMPORTANT: PDO with emulated prepares disabled (our config) does NOT allow
 * the same named placeholder to appear twice. So we use :s1 and :s2 for the
 * two EXISTS subqueries instead of reusing :s.
 */
$sql = "SELECT j.job_id, j.job_title, j.job_location, j.employment_type, j.experience_level,
               j.salary_min, j.salary_max, j.salary_currency, j.created_at,
               c.company_name, c.verification_status, cat.category_name,
               EXISTS (SELECT 1 FROM saved_jobs sj WHERE sj.seeker_id = :s1 AND sj.job_id = j.job_id) AS is_saved,
               EXISTS (SELECT 1 FROM applications a WHERE a.seeker_id = :s2 AND a.job_id = j.job_id AND a.status <> 'withdrawn') AS has_applied
        FROM jobs j
        JOIN companies c ON c.company_id = j.company_id
        LEFT JOIN job_categories cat ON cat.category_id = j.category_id
        $whereSql
        ORDER BY j.created_at DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);

// Bind every parameter explicitly (don't mix $params array with bindValue)
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':s1',    $seekerId, PDO::PARAM_INT);
$stmt->bindValue(':s2',    $seekerId, PDO::PARAM_INT);
$stmt->bindValue(':limit', $perPage,  PDO::PARAM_INT);
$stmt->bindValue(':offset',$offset,   PDO::PARAM_INT);
$stmt->execute();
$jobs = $stmt->fetchAll();

$categories = $pdo->query("SELECT category_id, category_name, category_slug FROM job_categories WHERE is_active=1 ORDER BY category_name")->fetchAll();

render_area_header('seeker', 'search', 'Find Jobs', $user);
?>

<div class="card">
    <h3>Search open vacancies</h3>

    <form method="get" class="form-row" style="margin-bottom: 1rem;">
        <div class="form-group mb-0" style="flex:2 1 220px;">
            <label class="form-label">Keyword</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Job title, skill, company">
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Location</label>
            <input class="form-control" type="text" name="location" value="<?= e($location) ?>" placeholder="e.g. Nairobi">
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Category</label>
            <select class="form-control" name="category">
                <option value="">All</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat['category_slug']) ?>" <?= $category === $cat['category_slug'] ? 'selected' : '' ?>><?= e($cat['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Type</label>
            <select class="form-control" name="type">
                <option value="">Any</option>
                <?php foreach (['full_time'=>'Full time','part_time'=>'Part time','contract'=>'Contract','internship'=>'Internship','remote'=>'Remote'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $type === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Level</label>
            <select class="form-control" name="level">
                <option value="">Any</option>
                <?php foreach (['entry'=>'Entry','mid'=>'Mid','senior'=>'Senior','lead'=>'Lead'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $level === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="<?= e(APP_URL) ?>/seeker/search_jobs.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>
</div>

<div class="card mt-2">
    <p class="small muted mb-2"><strong><?= number_format($total) ?></strong> open <?= $total === 1 ? 'vacancy' : 'vacancies' ?> found.</p>

    <?php if (empty($jobs)): ?>
        <div class="empty"><h3>No jobs match your search</h3><p>Try fewer filters or different keywords.</p></div>
    <?php else: ?>
        <div class="row row-3">
            <?php foreach ($jobs as $job): ?>
                <div class="card card-hover job-card">
                    <h3 class="job-title">
                        <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $job['job_id'] ?>"><?= e($job['job_title']) ?></a>
                    </h3>
                    <div class="job-company">
                        <?= e($job['company_name']) ?>
                        <?php if ($job['verification_status'] === 'verified'): ?>
                            <span class="badge badge-success">Verified</span>
                        <?php endif; ?>
                    </div>
                    <div class="job-meta">
                        <span class="badge">📍 <?= e($job['job_location'] ?: 'Unspecified') ?></span>
                        <span class="badge badge-soft"><?= e(ucwords(str_replace('_',' ', $job['employment_type']))) ?></span>
                        <span class="badge badge-soft"><?= e(ucfirst($job['experience_level'])) ?></span>
                    </div>
                    <?php if ($job['salary_min'] || $job['salary_max']): ?>
                        <div class="small muted mb-2">
                            <?= e(money($job['salary_min'] ? (float) $job['salary_min'] : null, $job['salary_currency'])) ?>
                            <?php if ($job['salary_max']): ?> – <?= e(money((float) $job['salary_max'], $job['salary_currency'])) ?><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="job-footer">
                        <span class="small muted"><?= e(time_ago($job['created_at'])) ?></span>
                        <div class="flex gap-1 wrap">
                            <?php if ((int) $job['has_applied'] === 1): ?>
                                <span class="badge badge-success">Applied</span>
                            <?php else: ?>
                                <form method="post" action="<?= e(APP_URL) ?>/seeker/save_job.php" style="margin:0;">
                                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="job_id" value="<?= (int) $job['job_id'] ?>">
                                    <input type="hidden" name="redirect" value="<?= e(APP_URL) ?>/seeker/search_jobs.php?<?= e(http_build_query($_GET)) ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm"><?= (int) $job['is_saved'] === 1 ? '♥ Saved' : '♡ Save' ?></button>
                                </form>
                                <a href="<?= e(APP_URL) ?>/seeker/apply.php?job_id=<?= (int) $job['job_id'] ?>" class="btn btn-primary btn-sm">Apply</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/seeker/search_jobs.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>