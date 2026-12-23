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

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    }

    $name     = clean($_POST['full_name'] ?? '');
    $phone    = clean($_POST['phone'] ?? '');
    $location = clean($_POST['location'] ?? '');
    $headline = clean($_POST['headline'] ?? '');
    $bio      = clean($_POST['bio'] ?? '');
    $edu      = clean($_POST['education_level'] ?? 'none');
    $years    = clean($_POST['years_experience'] ?? '0');
    $linkedin = clean($_POST['linkedin_url'] ?? '');
    $portfolio= clean($_POST['portfolio_url'] ?? '');

    if ($name === '' || strlen($name) < 2) $errors[] = 'Full name is required.';
    if ($phone !== '' && !is_valid_phone($phone)) $errors[] = 'Phone number looks invalid.';
    if ($location === '') $errors[] = 'Location is required.';
    if (!in_array($edu, ['none','high_school','diploma','bachelor','master','phd'], true)) $errors[] = 'Invalid education level.';
    if (!ctype_digit((string) $years) || (int) $years > 60) $errors[] = 'Years of experience must be 0–60.';
    if ($linkedin !== '' && !filter_var($linkedin, FILTER_VALIDATE_URL)) $errors[] = 'LinkedIn URL looks invalid (include https://).';
    if ($portfolio !== '' && !filter_var($portfolio, FILTER_VALIDATE_URL)) $errors[] = 'Portfolio URL looks invalid (include https://).';

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $pdo->prepare("
                UPDATE users
                SET user_name = :name, user_phone = :phone, user_location = :loc
                WHERE user_id = :uid
            ")->execute([
                ':name'  => $name,
                ':phone' => $phone,
                ':loc'   => $location,
                ':uid'   => (int) $user['user_id'],
            ]);

            $pdo->prepare("
                UPDATE job_seekers
                SET seeker_headline = :h, seeker_bio = :b, seeker_location = :loc,
                    education_level = :edu, years_experience = :y,
                    linkedin_url = :li, portfolio_url = :pf
                WHERE seeker_id = :sid
            ")->execute([
                ':h'   => $headline,
                ':b'   => $bio,
                ':loc' => $location,
                ':edu' => $edu,
                ':y'   => (int) $years,
                ':li'  => $linkedin,
                ':pf'  => $portfolio,
                ':sid' => $seekerId,
            ]);

            $pdo->commit();

            // Refresh session name
            $_SESSION['user']['user_name'] = $name;

            // Recalculate completion
            $freshSeeker = get_seeker_by_user((int) $user['user_id']);
            $freshUser = array_merge($user, ['user_name' => $name, 'user_phone' => $phone, 'user_location' => $location]);
            $completion = profile_completion($freshUser, $freshSeeker, $activeCv);
            save_profile_completion($seekerId, $completion['percentage']);

            flash('success', 'Profile updated successfully.');
            redirect(APP_URL . '/seeker/profile.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Profile update failed: ' . $e->getMessage());
            $errors[] = 'Could not save your profile right now. Please try again.';
        }
    }
}

$completion = profile_completion($user, $seeker, $activeCv);

render_area_header('seeker', 'profile', 'My Profile', $user);
?>

<div class="dash-grid">
    <section class="dash-stats">
        <div class="stat-card">
            <div class="stat-card-label">Profile completion</div>
            <div class="stat-card-value"><?= (int) $completion['percentage'] ?>%</div>
            <div class="progress"><span style="width:<?= (int) $completion['percentage'] ?>%"></span></div>
        </div>
    </section>

    <section style="grid-column: 1 / -1;">
        <div class="card">
            <h3>Profile completion breakdown</h3>
            <div class="completion-list">
                <?php foreach ($completion['breakdown'] as $key => $sec): ?>
                    <div class="completion-item">
                        <div class="flex items-center justify-between">
                            <span class="strong"><?= e($sec['label']) ?></span>
                            <span class="small muted"><?= $sec['done'] ?>/<?= $sec['total'] ?> · <?= e($sec['earned']) ?>/<?= $sec['weight'] ?> pts</span>
                        </div>
                        <div class="progress"><span style="width:<?= $sec['total'] > 0 ? (int) round(($sec['done'] / $sec['total']) * 100) : 0 ?>%"></span></div>
                        <ul class="check-list">
                            <?php foreach ($sec['checks'] as $label => $ok): ?>
                                <li class="<?= $ok ? 'ok' : 'missing' ?>"><?= $ok ? '✓' : '○' ?> <?= e($label) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section style="grid-column: 1 / -1;">
        <div class="card">
            <h3>Edit profile</h3>
            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul style="margin:0;padding-left:1.1rem;">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">

                <h4>Basic information</h4>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="full_name">Full name</label>
                        <input class="form-control" id="full_name" name="full_name" type="text" required
                               value="<?= e($user['user_name']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="phone">Phone</label>
                        <input class="form-control" id="phone" name="phone" type="tel"
                               value="<?= e($user['user_phone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="location">Location</label>
                        <input class="form-control" id="location" name="location" type="text" required
                               value="<?= e($seeker['seeker_location'] ?? $user['user_location'] ?? '') ?>">
                    </div>
                </div>

                <h4>Professional</h4>
                <div class="form-group">
                    <label class="form-label" for="headline">Headline</label>
                    <input class="form-control" id="headline" name="headline" type="text"
                           maxlength="160" placeholder="e.g. Junior Full Stack Developer"
                           value="<?= e($seeker['seeker_headline'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="bio">Bio</label>
                    <textarea class="form-control" id="bio" name="bio" rows="4"
                              placeholder="A short summary of your background and what you're looking for."><?= e($seeker['seeker_bio'] ?? '') ?></textarea>
                    <div class="form-hint">At least 30 characters for full credit.</div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="education_level">Highest education</label>
                        <select class="form-control" id="education_level" name="education_level">
                            <?php
                            $eduOpts = [
                                'none'        => 'None specified',
                                'high_school' => 'High school',
                                'diploma'     => 'Diploma',
                                'bachelor'    => 'Bachelor\'s degree',
                                'master'      => 'Master\'s degree',
                                'phd'         => 'PhD',
                            ];
                            $curEdu = $seeker['education_level'] ?? 'none';
                            foreach ($eduOpts as $val => $label): ?>
                                <option value="<?= e($val) ?>" <?= $curEdu === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="years_experience">Years of experience</label>
                        <input class="form-control" id="years_experience" name="years_experience" type="number"
                               min="0" max="60" value="<?= (int) ($seeker['years_experience'] ?? 0) ?>">
                    </div>
                </div>

                <h4>Online presence</h4>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="linkedin_url">LinkedIn URL</label>
                        <input class="form-control" id="linkedin_url" name="linkedin_url" type="url"
                               placeholder="https://linkedin.com/in/yourname"
                               value="<?= e($seeker['linkedin_url'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="portfolio_url">Portfolio / GitHub URL</label>
                        <input class="form-control" id="portfolio_url" name="portfolio_url" type="url"
                               placeholder="https://github.com/yourname"
                               value="<?= e($seeker['portfolio_url'] ?? '') ?>">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg">Save changes</button>
            </form>
        </div>
    </section>
</div>

<?php render_area_footer(); ?>