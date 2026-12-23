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
$pdo = db();

$q = trim($_GET['q'] ?? '');
$skillId = (int) ($_GET['skill_id'] ?? 0);

$where = ["j.company_id = :c"];
$params = [':c' => $companyId];
if ($q !== '') {
    $where[] = "(u.user_name LIKE :q OR u.user_email LIKE :q OR js.seeker_headline LIKE :q OR js.seeker_bio LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
if ($skillId > 0) {
    $where[] = "EXISTS (SELECT 1 FROM cv_skills cs JOIN cvs c ON c.cv_id = cs.cv_id WHERE c.seeker_id = a.seeker_id AND c.is_active = 1 AND cs.skill_id = :sk)";
    $params[':sk'] = $skillId;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$countSql = "SELECT COUNT(DISTINCT a.seeker_id) FROM applications a
             JOIN jobs j ON j.job_id = a.job_id
             JOIN job_seekers js ON js.seeker_id = a.seeker_id
             JOIN users u ON u.user_id = js.user_id
             $whereSql";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT js.seeker_id, u.user_name, u.user_email, u.user_location,
               js.seeker_headline, js.education_level, js.years_experience,
               COUNT(DISTINCT a.application_id) AS app_count,
               MAX(a.applied_at) AS last_applied
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        JOIN job_seekers js ON js.seeker_id = a.seeker_id
        JOIN users u ON u.user_id = js.user_id
        $whereSql
        GROUP BY js.seeker_id
        ORDER BY last_applied DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$candidates = $stmt->fetchAll();

$allSkills = $pdo->query("SELECT skill_id, skill_name FROM skills WHERE is_active=1 ORDER BY skill_name")->fetchAll();

render_area_header('company', 'candidates', 'Candidates', $user);
?>

<div class="card">
    <h3>Candidate pool</h3>
    <p class="small muted">People who have applied to your jobs. Tick 2–4 candidates to compare them side-by-side.</p>

    <form method="get" class="form-row" style="margin-bottom: 1rem;">
        <div class="form-group mb-0" style="flex:2;">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Name, email, headline, bio">
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Skill</label>
            <select class="form-control" name="skill_id">
                <option value="">Any skill</option>
                <?php foreach ($allSkills as $s): ?>
                    <option value="<?= (int) $s['skill_id'] ?>" <?= $skillId === (int) $s['skill_id'] ? 'selected' : '' ?>><?= e($s['skill_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button class="btn btn-primary" type="submit">Search</button>
            <a href="<?= e(APP_URL) ?>/company/candidates.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($candidates)): ?>
        <div class="empty"><h3>No candidates found</h3><p>Try adjusting the search.</p></div>
    <?php else: ?>
        <form method="get" action="<?= e(APP_URL) ?>/company/compare_candidates.php" id="compare-form">
            <div class="bulk-bar" id="compare-bar" style="display:none;">
                <span class="strong"><span id="compare-count">0</span> selected</span>
                <button type="submit" class="btn btn-primary btn-sm">Compare side by side</button>
                <button type="button" class="btn btn-ghost btn-sm" onclick="clearCompare()">Clear</button>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:36px;"><input type="checkbox" id="select-all"></th>
                            <th>Candidate</th>
                            <th>Headline</th>
                            <th>Education</th>
                            <th>Exp.</th>
                            <th>Applications</th>
                            <th>Last applied</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($candidates as $c): ?>
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="<?= (int) $c['seeker_id'] ?>" class="compare-check"></td>
                                <td>
                                    <div class="strong"><?= e($c['user_name']) ?></div>
                                    <div class="small muted"><?= e($c['user_email']) ?></div>
                                    <div class="small muted"><?= e($c['user_location'] ?: '—') ?></div>
                                </td>
                                <td><?= e($c['seeker_headline'] ?: '—') ?></td>
                                <td><?= e($c['education_level'] ?: '—') ?></td>
                                <td><?= (int) $c['years_experience'] ?> yrs</td>
                                <td><?= (int) $c['app_count'] ?></td>
                                <td><?= e(time_ago($c['last_applied'])) ?></td>
                                <td>
                                    <a href="<?= e(APP_URL) ?>/company/applications.php?q=<?= urlencode($c['user_name']) ?>" class="btn btn-ghost btn-sm">View applications</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i=1; $i<=$totalPages; $i++): $baseQs['page']=$i; $url = APP_URL . '/company/candidates.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
(function () {
    const selectAll = document.getElementById('select-all');
    const checks = document.querySelectorAll('.compare-check');
    const bar = document.getElementById('compare-bar');
    const count = document.getElementById('compare-count');
    const form = document.getElementById('compare-form');

    function updateBar() {
        const n = document.querySelectorAll('.compare-check:checked').length;
        count.textContent = n;
        bar.style.display = n > 0 ? 'flex' : 'none';
    }
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checks.forEach(c => c.checked = selectAll.checked);
            updateBar();
        });
    }
    checks.forEach(c => c.addEventListener('change', updateBar));

    form.addEventListener('submit', function (e) {
        const n = document.querySelectorAll('.compare-check:checked').length;
        if (n < 2 || n > 4) {
            e.preventDefault();
            alert('Select between 2 and 4 candidates to compare.');
        }
    });

    window.clearCompare = function () {
        if (selectAll) selectAll.checked = false;
        checks.forEach(c => c.checked = false);
        updateBar();
    };
})();
</script>

<?php render_area_footer(); ?>