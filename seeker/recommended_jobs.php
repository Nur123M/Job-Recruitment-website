<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$pdo = db();

$activeCv = get_active_cv($seekerId);

// Count existing recommendations
$stmt = $pdo->prepare("SELECT COUNT(*) FROM job_recommendations WHERE seeker_id = :s");
$stmt->execute([':s' => $seekerId]);
$existingCount = (int) $stmt->fetchColumn();

// Auto-generate if CV is analyzed and we have none yet
if ($activeCv && $existingCount === 0) {
    generate_recommendations($seekerId);
}

// Manual refresh (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'refresh') {
    if (csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        $n = generate_recommendations($seekerId);
        flash($n > 0 ? 'success' : 'warning',
              $n > 0 ? "Recommendations refreshed: $n job(s) scored." : 'No open vacancies to match against yet.');
    } else {
        flash('danger', 'Session expired. Please try again.');
    }
    redirect(APP_URL . '/seeker/recommended_jobs.php');
}

// Load recommendations with job + company info
$stmt = $pdo->prepare("
    SELECT r.match_score, r.score_breakdown, r.generated_at,
           j.job_id, j.job_title, j.job_location, j.employment_type, j.experience_level,
           j.salary_min, j.salary_max, j.salary_currency, j.created_at,
           c.company_name, c.company_logo, c.verification_status,
           cat.category_name,
           EXISTS (SELECT 1 FROM saved_jobs sj WHERE sj.seeker_id = r.seeker_id AND sj.job_id = r.job_id) AS is_saved
    FROM job_recommendations r
    JOIN jobs j ON j.job_id = r.job_id
    JOIN companies c ON c.company_id = j.company_id
    LEFT JOIN job_categories cat ON cat.category_id = j.category_id
    WHERE r.seeker_id = :s
      AND j.job_status = 'open'
      AND (j.application_deadline IS NULL OR j.application_deadline >= CURDATE())
    ORDER BY r.match_score DESC, j.created_at DESC
    LIMIT 50
");
$stmt->execute([':s' => $seekerId]);
$recs = $stmt->fetchAll();

render_area_header('seeker', 'recommended', 'Recommended Jobs', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-2">
        <div>
            <h3 class="mb-0">Recommended for you</h3>
            <p class="small muted mb-0">Ranked by how well your CV fits each job. The score breakdown is shown for every match.</p>
        </div>
        <form method="post" style="margin:0;">
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="refresh">
            <button type="submit" class="btn btn-ghost btn-sm">Refresh recommendations</button>
        </form>
    </div>

    <?php if (!$activeCv): ?>
        <div class="empty">
            <h3>Upload your CV to unlock recommendations</h3>
            <p>We analyze your skills, experience and certifications, then score every open job against them.</p>
            <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php" class="btn btn-primary">Upload CV</a>
        </div>
    <?php elseif (($activeCv['extraction_status'] ?? '') !== 'success'): ?>
        <div class="alert alert-warning">
            Your CV has not been analyzed successfully yet (status: <?= e(extraction_status_label($activeCv['extraction_status'] ?? 'pending')) ?>).
            Try <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php">re-analyzing it</a> or upload a text-based PDF/DOCX.
        </div>
    <?php elseif (empty($recs)): ?>
        <div class="empty">
            <h3>No matching jobs right now</h3>
            <p>We couldn't find open vacancies matching your profile. Check back after refreshing, or browse all jobs.</p>
            <a href="<?= e(APP_URL) ?>/seeker/search_jobs.php" class="btn btn-primary">Browse all jobs</a>
        </div>
    <?php else: ?>
        <div class="rec-list">
            <?php foreach ($recs as $r):
                $breakdown = json_decode($r['score_breakdown'] ?? '{}', true) ?: [];
                $pct = (float) $r['match_score'];
                $pctClass = $pct >= 80 ? 'high' : ($pct >= 55 ? 'medium' : 'low');
                $breakdownId = 'bk' . (int) $r['job_id'];
            ?>
                <div class="rec-card">
                    <div class="rec-head">
                        <div>
                            <h4 class="rec-title">
                                <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $r['job_id'] ?>"><?= e($r['job_title']) ?></a>
                            </h4>
                            <div class="small muted">
                                <?= e($r['company_name']) ?>
                                <?php if ($r['verification_status'] === 'verified'): ?>
                                    <span class="badge badge-success">Verified</span>
                                <?php endif; ?>
                                · <?= e($r['job_location'] ?: 'Unspecified') ?>
                                · <?= e(ucwords(str_replace('_',' ', $r['employment_type']))) ?>
                                · <?= e(ucfirst($r['experience_level'])) ?>
                            </div>
                        </div>
                        <div class="rec-score rec-score-<?= $pctClass ?>" aria-label="Match score">
                            <div class="rec-score-num"><?= (int) round($pct) ?>%</div>
                            <div class="rec-score-lbl">match</div>
                        </div>
                    </div>

                    <div class="rec-actions">
                        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('<?= $breakdownId ?>').classList.toggle('hidden')">
                            Why this score?
                        </button>
                        <?php if ((int) $r['is_saved'] === 1): ?>
                            <form method="post" action="<?= e(APP_URL) ?>/seeker/save_job.php" style="margin:0;display:inline;">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="job_id" value="<?= (int) $r['job_id'] ?>">
                                <input type="hidden" name="redirect" value="<?= e(APP_URL) ?>/seeker/recommended_jobs.php">
                                <button type="submit" class="btn btn-ghost btn-sm">♥ Saved</button>
                            </form>
                        <?php else: ?>
                            <form method="post" action="<?= e(APP_URL) ?>/seeker/save_job.php" style="margin:0;display:inline;">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="job_id" value="<?= (int) $r['job_id'] ?>">
                                <input type="hidden" name="redirect" value="<?= e(APP_URL) ?>/seeker/recommended_jobs.php">
                                <button type="submit" class="btn btn-ghost btn-sm">♡ Save</button>
                            </form>
                        <?php endif; ?>
                        <a href="<?= e(APP_URL) ?>/seeker/apply.php?job_id=<?= (int) $r['job_id'] ?>" class="btn btn-primary btn-sm">Apply</a>
                    </div>

                    <div id="<?= $breakdownId ?>" class="rec-breakdown hidden">
                        <?php foreach (['skills','keywords','education','experience','certifications'] as $k): ?>
                            <?php if (!isset($breakdown[$k])) continue; $b = $breakdown[$k]; ?>
                            <div class="bk-row">
                                <span class="bk-lbl"><?= e(ucfirst($k)) ?></span>
                                <div class="bk-bar">
                                    <span style="width:<?= (int) round(($b['ratio'] ?? 0) * 100) ?>%"></span>
                                </div>
                                <span class="bk-val"><?= e($b['earned']) ?>/<?= e($b['weight']) ?></span>
                            </div>
                            <?php if (!empty($b['detail'])): ?>
                                <div class="small muted" style="margin-left: 110px;"><?= e($b['detail']) ?></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>