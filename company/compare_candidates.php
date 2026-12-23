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

$ids = array_map('intval', $_GET['ids'] ?? []);
$ids = array_values(array_filter(array_unique($ids), fn($x) => $x > 0));

if (count($ids) < 2 || count($ids) > 4) {
    flash('warning', 'Select between 2 and 4 candidates to compare.');
    redirect(APP_URL . '/company/candidates.php');
}

$data = compare_candidates_data($companyId, $ids);
if (count($data) < 2) {
    flash('warning', 'Some candidates could not be loaded. Please pick from your applicant pool.');
    redirect(APP_URL . '/company/candidates.php');
}

// Sort columns by name for stable display
ksort($data);

render_area_header('company', 'candidates', 'Compare Candidates', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-2">
        <h3 class="mb-0">Side-by-side comparison</h3>
        <a href="<?= e(APP_URL) ?>/company/candidates.php" class="btn btn-ghost btn-sm">← Back to candidates</a>
    </div>

    <div class="table-wrap">
        <table class="table compare-table">
            <thead>
                <tr>
                    <th style="width:160px;">Field</th>
                    <?php foreach ($data as $c): ?>
                        <th>
                            <div class="strong"><?= e($c['name']) ?></div>
                            <div class="small muted"><?= e($c['email']) ?></div>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="strong">Headline</td>
                    <?php foreach ($data as $c): ?>
                        <td><?= e($c['headline'] ?: '—') ?></td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Location</td>
                    <?php foreach ($data as $c): ?>
                        <td><?= e($c['location'] ?: '—') ?></td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Education (profile)</td>
                    <?php foreach ($data as $c): ?>
                        <td><?= e($c['education_level'] ?: '—') ?></td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Education (from CV)</td>
                    <?php foreach ($data as $c): ?>
                        <td>
                            <?php if (empty($c['education_from_cv'])): ?>—<?php else: ?>
                                <div class="flex wrap gap-1">
                                    <?php foreach ($c['education_from_cv'] as $lvl): ?>
                                        <span class="badge badge-soft"><?= e($lvl) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Experience (profile)</td>
                    <?php foreach ($data as $c): ?>
                        <td><?= (int) $c['years_experience'] ?> yrs</td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Experience (from CV)</td>
                    <?php foreach ($data as $c): ?>
                        <td>
                            <?php if ($c['est_years_from_cv'] === null): ?>—<?php else: ?>
                                <?= (int) $c['est_years_from_cv'] ?> yrs
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Certifications</td>
                    <?php foreach ($data as $c): ?>
                        <td>
                            <?php if (empty($c['certifications'])): ?>—
                            <?php else: ?>
                                <div class="flex wrap gap-1">
                                    <?php foreach ($c['certifications'] as $cert): ?>
                                        <span class="badge badge-accent"><?= e($cert) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Skills (from CV)</td>
                    <?php foreach ($data as $c): ?>
                        <td>
                            <?php if (empty($c['skills'])): ?>—<?php else: ?>
                                <div class="flex wrap gap-1">
                                    <?php foreach ($c['skills'] as $sk): ?>
                                        <span class="badge"><?= e($sk['skill_name']) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">Applications to you</td>
                    <?php foreach ($data as $c): ?>
                        <td>
                            <?php foreach ($c['applications'] as $ap): ?>
                                <div class="small" style="margin-bottom:.35rem;">
                                    <a href="<?= e(APP_URL) ?>/company/application_view.php?id=<?= (int) $ap['application_id'] ?>">
                                        <?= e($ap['job_title']) ?>
                                    </a>
                                    <span class="badge badge-<?= e(status_color($ap['status'])) ?>"><?= e(status_label($ap['status'])) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <td class="strong">CV</td>
                    <?php foreach ($data as $c): ?>
                        <td>
                            <?php if ($c['cv']): ?>
                                <a href="<?= e(APP_URL) ?>/company/cv_download.php?id=<?= (int) $c['cv']['cv_id'] ?>" class="btn btn-ghost btn-sm">Download CV</a>
                            <?php else: ?>
                                <span class="muted small">No CV</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<?php render_area_footer(); ?>